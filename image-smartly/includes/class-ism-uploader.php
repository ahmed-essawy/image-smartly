<?php
/**
 * Core image uploader — downloads, uploads, and applies metadata.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles downloading external images and uploading them to the WordPress media library
 * with automatically generated metadata.
 *
 * @since 1.0.0
 */
class Ism_Uploader {

	/**
	 * Download an image from a URL and add it to the media library.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url     The external image URL.
	 * @param int    $post_id The parent post ID (0 for no parent).
	 * @param int    $index   Image index for slug-based naming (0 = featured, 1+ = content).
	 * @return int|\WP_Error Attachment ID on success, WP_Error on failure.
	 */
	public static function download_from_url( string $url, int $post_id = 0, int $index = 0 ) {
		/**
		 * Filters the URL before downloading.
		 *
		 * @since 1.0.0
		 *
		 * @param string $url     The external image URL.
		 * @param int    $post_id The parent post ID.
		 * @param int    $index   The image index.
		 */
		$url = apply_filters( 'ism_before_download', $url, $post_id, $index );

		// Check for duplicate.
		$existing = self::find_existing_by_source_url( $url );
		if ( $existing ) {
			return $existing;
		}

		// Validate URL.
		$valid = Ism_Validator::validate_url( $url );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		// Download to temp file.
		$tmp_file = download_url( $url, 30 );

		if ( is_wp_error( $tmp_file ) ) {
			return new \WP_Error(
				'ism_download_failed',
				sprintf(
					/* translators: %s: error message */
					__( 'Failed to download image: %s', 'image-smartly' ),
					$tmp_file->get_error_message()
				)
			);
		}

		// Validate the downloaded file.
		$settings  = Ism_Settings::get_all();
		$max_size  = (int) ( $settings['max_file_size'] ?? 10 );
		$file_valid = Ism_Validator::validate_file( $tmp_file, $max_size );

		if ( is_wp_error( $file_valid ) ) {
			@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Cleaning up temp file.
			return $file_valid;
		}

		// Detect format.
		$response_headers = wp_remote_head( $url, array( 'timeout' => 10 ) );
		$content_type     = '';
		if ( ! is_wp_error( $response_headers ) ) {
			$content_type = wp_remote_retrieve_header( $response_headers, 'content-type' );
		}

		$extension = Ism_Validator::detect_format( $tmp_file, $content_type );
		$filename  = self::generate_filename( $post_id, $index, $extension );

		// Prepare file array for media_handle_sideload.
		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $tmp_file,
		);

		$attachment_id = media_handle_sideload( $file_array, $post_id );

		if ( is_wp_error( $attachment_id ) ) {
			@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Cleaning up temp file on failure.
			return $attachment_id;
		}

		// Apply auto-metadata.
		self::apply_metadata( $attachment_id, $post_id );

		// Store source URL for duplicate detection and tracking.
		update_post_meta( $attachment_id, '_ism_source_url', esc_url_raw( $url ) );

		// Log the upload.
		Ism_Log::log_upload( $attachment_id, $post_id, $url );

		/**
		 * Fires after an image is uploaded to the media library.
		 *
		 * @since 1.0.0
		 *
		 * @param int    $attachment_id The new attachment ID.
		 * @param int    $post_id       The parent post ID.
		 * @param string $url           The original external URL.
		 */
		do_action( 'ism_after_upload', $attachment_id, $post_id, $url );

		return $attachment_id;
	}

	/**
	 * Upload a base64-encoded image blob (from clipboard) to the media library.
	 *
	 * @since 1.0.0
	 *
	 * @param string $data    Base64-encoded image data.
	 * @param string $mime    MIME type (e.g. 'image/png').
	 * @param int    $post_id The parent post ID (0 for no parent).
	 * @param int    $index   Image index for naming.
	 * @return int|\WP_Error Attachment ID on success, WP_Error on failure.
	 */
	public static function upload_from_blob( string $data, string $mime, int $post_id = 0, int $index = 0 ) {
		$decoded = base64_decode( $data, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding clipboard image data.

		if ( false === $decoded || empty( $decoded ) ) {
			return new \WP_Error(
				'ism_invalid_blob',
				__( 'Invalid image data received from clipboard.', 'image-smartly' )
			);
		}

		// Write to temp file.
		$tmp_dir  = get_temp_dir();
		$tmp_file = wp_tempnam( 'ism_clipboard_', $tmp_dir );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing temp clipboard data.
		$written = file_put_contents( $tmp_file, $decoded );

		if ( false === $written ) {
			return new \WP_Error(
				'ism_write_failed',
				__( 'Could not write clipboard data to temporary file.', 'image-smartly' )
			);
		}

		// Validate the file.
		$settings  = Ism_Settings::get_all();
		$max_size  = (int) ( $settings['max_file_size'] ?? 10 );
		$file_valid = Ism_Validator::validate_file( $tmp_file, $max_size );

		if ( is_wp_error( $file_valid ) ) {
			@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Cleaning up temp file.
			return $file_valid;
		}

		$extension = Ism_Validator::detect_format( $tmp_file, $mime );
		$filename  = self::generate_filename( $post_id, $index, $extension );

		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $tmp_file,
		);

		$attachment_id = media_handle_sideload( $file_array, $post_id );

		if ( is_wp_error( $attachment_id ) ) {
			@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Cleaning up temp file on failure.
			return $attachment_id;
		}

		// Apply auto-metadata.
		self::apply_metadata( $attachment_id, $post_id );

		// Store source.
		update_post_meta( $attachment_id, '_ism_source_url', 'clipboard' );

		// Log the upload.
		Ism_Log::log_upload( $attachment_id, $post_id, 'clipboard' );

		/**
		 * Fires after a clipboard image is uploaded.
		 *
		 * @since 1.0.0
		 *
		 * @param int $attachment_id The new attachment ID.
		 * @param int $post_id       The parent post ID.
		 */
		do_action( 'ism_after_clipboard_upload', $attachment_id, $post_id );

		return $attachment_id;
	}

	/**
	 * Apply auto-metadata to an uploaded attachment based on the parent post.
	 *
	 * @since 1.0.0
	 *
	 * @param int $attachment_id The attachment post ID.
	 * @param int $post_id       The parent post ID.
	 * @return void
	 */
	public static function apply_metadata( int $attachment_id, int $post_id ): void {
		if ( 0 === $post_id ) {
			return;
		}

		$post = get_post( $post_id );

		if ( ! $post ) {
			return;
		}

		$settings = Ism_Settings::get_all();

		/**
		 * Filters the metadata applied to uploaded images.
		 *
		 * @since 1.0.0
		 *
		 * @param array    $metadata      The metadata array with keys: alt, caption, description.
		 * @param int      $attachment_id The attachment ID.
		 * @param \WP_Post $post          The parent post object.
		 */
		$metadata = apply_filters(
			'ism_metadata',
			array(
				'alt'         => $post->post_title,
				'caption'     => $post->post_title,
				'description' => $post->post_excerpt,
			),
			$attachment_id,
			$post
		);

		// Alt text.
		if ( ! empty( $settings['auto_alt'] ) && ! empty( $metadata['alt'] ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $metadata['alt'] ) );
		}

		// Caption (post_excerpt) and description (post_content) on the attachment.
		$update = array( 'ID' => $attachment_id );

		if ( ! empty( $settings['auto_caption'] ) && ! empty( $metadata['caption'] ) ) {
			$update['post_excerpt'] = sanitize_text_field( $metadata['caption'] );
		}

		if ( ! empty( $settings['auto_description'] ) && ! empty( $metadata['description'] ) ) {
			$update['post_content'] = sanitize_textarea_field( $metadata['description'] );
		}

		if ( count( $update ) > 1 ) {
			wp_update_post( $update );
		}
	}

	/**
	 * Generate a slug-based filename for the uploaded image.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $post_id   The parent post ID.
	 * @param int    $index     Image index (0 = featured/no suffix, 1+ = content with suffix).
	 * @param string $extension File extension (without dot).
	 * @return string The generated filename.
	 */
	public static function generate_filename( int $post_id, int $index, string $extension ): string {
		$settings = Ism_Settings::get_all();

		if ( empty( $settings['auto_filename'] ) || 0 === $post_id ) {
			return 'image-' . wp_generate_password( 8, false ) . '.' . $extension;
		}

		$post = get_post( $post_id );

		if ( ! $post || empty( $post->post_name ) ) {
			return 'image-' . wp_generate_password( 8, false ) . '.' . $extension;
		}

		/**
		 * Filters the generated filename.
		 *
		 * @since 1.0.0
		 *
		 * @param string   $filename  The generated filename.
		 * @param \WP_Post $post      The parent post.
		 * @param int      $index     The image index.
		 * @param string   $extension The file extension.
		 */
		$slug = sanitize_file_name( $post->post_name );

		if ( 0 === $index ) {
			$filename = $slug . '.' . $extension;
		} else {
			$filename = $slug . '-' . $index . '.' . $extension;
		}

		return apply_filters( 'ism_filename', $filename, $post, $index, $extension );
	}

	/**
	 * Check if an image from this source URL was already downloaded.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url The source URL.
	 * @return int|false Attachment ID if found, false otherwise.
	 */
	public static function find_existing_by_source_url( string $url ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time lookup for duplicate detection.
		$attachment_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_ism_source_url' AND meta_value = %s LIMIT 1",
				esc_url_raw( $url )
			)
		);

		if ( $attachment_id ) {
			// Verify the attachment still exists.
			if ( get_post( (int) $attachment_id ) ) {
				return (int) $attachment_id;
			}
		}

		return false;
	}
}
