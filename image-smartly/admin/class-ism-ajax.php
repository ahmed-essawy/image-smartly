<?php
/**
 * AJAX handlers for Image Smartly.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles all AJAX operations for image downloading, uploading, and scanning.
 *
 * @since 1.0.0
 */
class Ism_Ajax {

	/**
	 * AJAX nonce action name.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const NONCE_ACTION = 'ism_ajax';

	/**
	 * Register AJAX hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_ajax_ism_self_host_featured', array( $this, 'handle_self_host_featured' ) );
		add_action( 'wp_ajax_ism_self_host_content', array( $this, 'handle_self_host_content' ) );
		add_action( 'wp_ajax_ism_upload_clipboard', array( $this, 'handle_upload_clipboard' ) );
		add_action( 'wp_ajax_ism_download_from_url', array( $this, 'handle_download_from_url' ) );
		add_action( 'wp_ajax_ism_set_external_url', array( $this, 'handle_set_external_url' ) );
		add_action( 'wp_ajax_ism_scan_content', array( $this, 'handle_scan_content' ) );
		add_action( 'wp_ajax_ism_self_host_single', array( $this, 'handle_self_host_single' ) );
		add_action( 'wp_ajax_ism_replace_media', array( $this, 'handle_replace_media' ) );
		add_action( 'wp_ajax_ism_find_unused', array( $this, 'handle_find_unused' ) );
		add_action( 'wp_ajax_ism_find_broken', array( $this, 'handle_find_broken' ) );
		add_action( 'wp_ajax_ism_bulk_self_host', array( $this, 'handle_bulk_self_host' ) );
		add_action( 'wp_ajax_ism_dry_run', array( $this, 'handle_dry_run' ) );
		add_action( 'wp_ajax_ism_self_host_domain', array( $this, 'handle_self_host_domain' ) );
		add_action( 'wp_ajax_ism_scan_domain', array( $this, 'handle_scan_domain' ) );
		add_action( 'wp_ajax_ism_self_host_url', array( $this, 'handle_self_host_url' ) );
		add_action( 'wp_ajax_ism_merge_duplicates', array( $this, 'handle_merge_duplicates' ) );
		add_action( 'wp_ajax_ism_find_all_duplicates', array( $this, 'handle_find_all_duplicates' ) );
	}

	/**
	 * Verify AJAX request nonce and user capability.
	 *
	 * @since 1.0.0
	 *
	 * @param string $capability Required capability. Default 'upload_files'.
	 * @return void Sends JSON error and terminates if invalid.
	 */
	private function verify_request( string $capability = 'upload_files' ): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Security check failed. Please reload the page.', 'image-smartly' ) ),
				403
			);
		}

		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'image-smartly' ) ),
				403
			);
		}
	}

	/**
	 * Self-host the external featured image and set it as the real thumbnail.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_self_host_featured(): void {
		$this->verify_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;

		if ( 0 === $post_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post ID.', 'image-smartly' ) ) );
		}

		$external_url = get_post_meta( $post_id, Ism_Meta::EXTERNAL_THUMB_KEY, true );

		if ( empty( $external_url ) ) {
			wp_send_json_error( array( 'message' => __( 'No external featured image URL found.', 'image-smartly' ) ) );
		}

		$attachment_id = Ism_Uploader::download_from_url( $external_url, $post_id, 0 );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
		}

		// Set as featured image.
		set_post_thumbnail( $post_id, $attachment_id );

		// Store original URL for potential undo.
		update_post_meta( $post_id, Ism_Meta::ORIGINAL_URL_KEY, $external_url );

		// Clear the external thumbnail meta.
		delete_post_meta( $post_id, Ism_Meta::EXTERNAL_THUMB_KEY );

		wp_send_json_success(
			array(
				'message'       => __( 'Featured image self-hosted successfully!', 'image-smartly' ),
				'attachment_id' => $attachment_id,
				'url'           => wp_get_attachment_url( $attachment_id ),
				'thumbnail'     => wp_get_attachment_image_url( $attachment_id, 'post-thumbnail' ),
			)
		);
	}

	/**
	 * Batch self-host all external images in post content.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_self_host_content(): void {
		$this->verify_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;

		if ( 0 === $post_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post ID.', 'image-smartly' ) ) );
		}

		$post = get_post( $post_id );

		if ( ! $post ) {
			wp_send_json_error( array( 'message' => __( 'Post not found.', 'image-smartly' ) ) );
		}

		$images = Ism_Scanner::scan_post( $post_id );

		if ( empty( $images ) ) {
			wp_send_json_error( array( 'message' => __( 'No external images found in content.', 'image-smartly' ) ) );
		}

		$content   = $post->post_content;
		$succeeded = 0;
		$failed    = 0;
		$results   = array();

		foreach ( $images as $index => $image ) {
			$attachment_id = Ism_Uploader::download_from_url( $image['url'], $post_id, $index + 1 );

			if ( is_wp_error( $attachment_id ) ) {
				++$failed;
				$results[] = array(
					'url'     => $image['url'],
					'status'  => 'failed',
					'message' => $attachment_id->get_error_message(),
				);
				continue;
			}

			$new_url = wp_get_attachment_url( $attachment_id );

			if ( $new_url ) {
				$content = Ism_Scanner::replace_url_in_content( $content, $image['url'], $new_url );
				++$succeeded;
				$results[] = array(
					'url'    => $image['url'],
					'status' => 'success',
					'new_url' => $new_url,
				);
			}
		}

		// Update post content with local URLs.
		if ( $succeeded > 0 ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $content,
				)
			);
		}

		wp_send_json_success(
			array(
				'message'   => sprintf(
					/* translators: 1: number succeeded, 2: number failed */
					__( '%1$d images uploaded, %2$d failed.', 'image-smartly' ),
					$succeeded,
					$failed
				),
				'succeeded' => $succeeded,
				'failed'    => $failed,
				'results'   => $results,
			)
		);
	}

	/**
	 * Upload a clipboard image (base64 blob).
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_upload_clipboard(): void {
		$this->verify_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$data    = isset( $_POST['data'] ) ? sanitize_text_field( wp_unslash( $_POST['data'] ) ) : '';
		$mime    = isset( $_POST['mime'] ) ? sanitize_mime_type( wp_unslash( $_POST['mime'] ) ) : '';
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$index   = isset( $_POST['index'] ) ? absint( wp_unslash( $_POST['index'] ) ) : 0;
		$set_featured = ! empty( $_POST['set_featured'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( empty( $data ) || empty( $mime ) ) {
			wp_send_json_error( array( 'message' => __( 'No image data received.', 'image-smartly' ) ) );
		}

		$attachment_id = Ism_Uploader::upload_from_blob( $data, $mime, $post_id, $index );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
		}

		if ( $set_featured && $post_id > 0 ) {
			set_post_thumbnail( $post_id, $attachment_id );
			delete_post_meta( $post_id, Ism_Meta::EXTERNAL_THUMB_KEY );
		}

		wp_send_json_success(
			array(
				'message'       => __( 'Pasted image saved and set as featured.', 'image-smartly' ),
				'attachment_id' => $attachment_id,
				'url'           => wp_get_attachment_url( $attachment_id ),
				'thumbnail'     => wp_get_attachment_image_url( $attachment_id, 'thumbnail' ),
			)
		);
	}

	/**
	 * Download an image from URL and add to media library.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_download_from_url(): void {
		$this->verify_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$url     = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$index   = isset( $_POST['index'] ) ? absint( wp_unslash( $_POST['index'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( empty( $url ) ) {
			wp_send_json_error( array( 'message' => __( 'No URL provided.', 'image-smartly' ) ) );
		}

		$attachment_id = Ism_Uploader::download_from_url( $url, $post_id, $index );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'message'       => __( 'Image downloaded and uploaded!', 'image-smartly' ),
				'attachment_id' => $attachment_id,
				'url'           => wp_get_attachment_url( $attachment_id ),
				'thumbnail'     => wp_get_attachment_image_url( $attachment_id, 'thumbnail' ),
			)
		);
	}

	/**
	 * Set an external URL as the featured image.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_set_external_url(): void {
		$this->verify_request( 'edit_posts' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$url     = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( empty( $url ) || 0 === $post_id ) {
			wp_send_json_error( array( 'message' => __( 'URL and post ID are required.', 'image-smartly' ) ) );
		}

		update_post_meta( $post_id, Ism_Meta::EXTERNAL_THUMB_KEY, $url );

		wp_send_json_success(
			array(
				'message' => __( 'External featured image set!', 'image-smartly' ),
				'url'     => $url,
			)
		);
	}

	/**
	 * Scan post content for external images.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_scan_content(): void {
		$this->verify_request( 'edit_posts' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;

		if ( 0 === $post_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post ID.', 'image-smartly' ) ) );
		}

		$images = Ism_Scanner::scan_post( $post_id );

		wp_send_json_success(
			array(
				'count'  => count( $images ),
				'images' => $images,
			)
		);
	}

	/**
	 * Self-host a single external image from content (right-click action).
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_self_host_single(): void {
		$this->verify_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$url     = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$index   = isset( $_POST['index'] ) ? absint( wp_unslash( $_POST['index'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( empty( $url ) || 0 === $post_id ) {
			wp_send_json_error( array( 'message' => __( 'URL and post ID are required.', 'image-smartly' ) ) );
		}

		$attachment_id = Ism_Uploader::download_from_url( $url, $post_id, $index );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
		}

		$new_url = wp_get_attachment_url( $attachment_id );

		wp_send_json_success(
			array(
				'message'       => __( 'Image self-hosted!', 'image-smartly' ),
				'attachment_id' => $attachment_id,
				'old_url'       => $url,
				'new_url'       => $new_url,
			)
		);
	}

	/**
	 * Replace an existing media attachment with a new image from URL.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_replace_media(): void {
		$this->verify_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		$url           = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 0 === $attachment_id || empty( $url ) ) {
			wp_send_json_error( array( 'message' => __( 'Attachment ID and URL are required.', 'image-smartly' ) ) );
		}

		$attachment = get_post( $attachment_id );

		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Attachment not found.', 'image-smartly' ) ) );
		}

		// Validate the URL.
		$valid = Ism_Validator::validate_url( $url );
		if ( is_wp_error( $valid ) ) {
			wp_send_json_error( array( 'message' => $valid->get_error_message() ) );
		}

		// Download the new image.
		$tmp_file = download_url( $url, 30 );

		if ( is_wp_error( $tmp_file ) ) {
			wp_send_json_error( array( 'message' => $tmp_file->get_error_message() ) );
		}

		$settings  = Ism_Settings::get_all();
		$max_size  = (int) ( $settings['max_file_size'] ?? 10 );

		$file_valid = Ism_Validator::validate_file( $tmp_file, $max_size );

		if ( is_wp_error( $file_valid ) ) {
			@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Cleaning up temp file.
			wp_send_json_error( array( 'message' => $file_valid->get_error_message() ) );
		}

		// Get the current attached file path and replace it.
		$old_file = get_attached_file( $attachment_id );

		if ( $old_file && file_exists( $old_file ) ) {
			wp_delete_file( $old_file );
		}

		// Move the new file into place.
		$upload_dir = wp_upload_dir();
		$extension  = Ism_Validator::detect_format( $tmp_file, '' );
		$filename   = sanitize_file_name( basename( $old_file ? $old_file : 'replaced-image.' . $extension ) );
		$new_path   = trailingslashit( $upload_dir['path'] ) . $filename;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Moving temp file to uploads.
		if ( ! rename( $tmp_file, $new_path ) ) {
			@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Cleaning up temp file.
			wp_send_json_error( array( 'message' => __( 'Could not move file to uploads directory.', 'image-smartly' ) ) );
		}

		// Update the attachment metadata.
		update_attached_file( $attachment_id, $new_path );
		$attach_data = wp_generate_attachment_metadata( $attachment_id, $new_path );
		wp_update_attachment_metadata( $attachment_id, $attach_data );

		// Store source URL.
		update_post_meta( $attachment_id, '_ism_source_url', esc_url_raw( $url ) );

		wp_send_json_success(
			array(
				'message'   => __( 'Media replaced successfully!', 'image-smartly' ),
				'url'       => wp_get_attachment_url( $attachment_id ),
				'thumbnail' => wp_get_attachment_image_url( $attachment_id, 'thumbnail' ),
			)
		);
	}

	/**
	 * Find unused media attachments.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_find_unused(): void {
		$this->verify_request( 'manage_options' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$page     = isset( $_POST['page'] ) ? absint( wp_unslash( $_POST['page'] ) ) : 1;
		$per_page = isset( $_POST['per_page'] ) ? absint( wp_unslash( $_POST['per_page'] ) ) : 20;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = Ism_Scanner::find_unused_media( $page, $per_page );

		wp_send_json_success( $result );
	}

	/**
	 * Find broken media attachments (missing files).
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_find_broken(): void {
		$this->verify_request( 'manage_options' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$page     = isset( $_POST['page'] ) ? absint( wp_unslash( $_POST['page'] ) ) : 1;
		$per_page = isset( $_POST['per_page'] ) ? absint( wp_unslash( $_POST['per_page'] ) ) : 20;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = Ism_Scanner::find_broken_media( $page, $per_page );

		wp_send_json_success( $result );
	}

	/**
	 * Bulk self-host all images for selected posts.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_bulk_self_host(): void {
		$this->verify_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$post_ids = isset( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] )
			? array_map( 'absint', wp_unslash( $_POST['post_ids'] ) )
			: array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( empty( $post_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No posts selected.', 'image-smartly' ) ) );
		}

		$total_succeeded = 0;
		$total_failed    = 0;

		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post ) {
				continue;
			}

			$images = Ism_Scanner::scan_post( $post_id );

			if ( empty( $images ) ) {
				continue;
			}

			$content = $post->post_content;

			foreach ( $images as $index => $image ) {
				$attachment_id = Ism_Uploader::download_from_url( $image['url'], $post_id, $index + 1 );

				if ( is_wp_error( $attachment_id ) ) {
					++$total_failed;
					continue;
				}

				$new_url = wp_get_attachment_url( $attachment_id );

				if ( $new_url ) {
					$content = Ism_Scanner::replace_url_in_content( $content, $image['url'], $new_url );
					++$total_succeeded;
				}
			}

			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $content,
				)
			);
		}

		wp_send_json_success(
			array(
				'message'   => sprintf(
					/* translators: 1: number succeeded, 2: number failed */
					__( '%1$d images self-hosted, %2$d failed.', 'image-smartly' ),
					$total_succeeded,
					$total_failed
				),
				'succeeded' => $total_succeeded,
				'failed'    => $total_failed,
			)
		);
	}

	/**
	 * Dry run — show what would be downloaded without actually downloading.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_dry_run(): void {
		$this->verify_request( 'edit_posts' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;

		if ( 0 === $post_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post ID.', 'image-smartly' ) ) );
		}

		$images  = Ism_Scanner::scan_post( $post_id );
		$preview = array();

		foreach ( $images as $index => $image ) {
			$post      = get_post( $post_id );
			$extension = pathinfo( wp_parse_url( $image['url'], PHP_URL_PATH ) ?? '', PATHINFO_EXTENSION );

			if ( empty( $extension ) || ! Ism_Validator::is_allowed_extension( $extension ) ) {
				$extension = 'jpg';
			}

			$preview[] = array(
				'url'           => $image['url'],
				'would_save_as' => Ism_Uploader::generate_filename( $post_id, $index + 1, $extension ),
				'alt'           => $post ? $post->post_title : '',
				'caption'       => $post ? $post->post_title : '',
				'description'   => $post ? $post->post_excerpt : '',
			);
		}

		wp_send_json_success(
			array(
				'count'   => count( $preview ),
				'preview' => $preview,
			)
		);
	}

	/**
	 * Self-host all images from a specific domain.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_self_host_domain(): void {
		$this->verify_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$domain = isset( $_POST['domain'] ) ? sanitize_text_field( wp_unslash( $_POST['domain'] ) ) : '';

		if ( empty( $domain ) ) {
			wp_send_json_error( array( 'message' => __( 'No domain specified.', 'image-smartly' ) ) );
		}

		$posts = Ism_Scanner::get_scannable_post_ids();

		$total_succeeded = 0;
		$total_failed    = 0;

		foreach ( $posts as $post_id ) {
			$images = Ism_Scanner::scan_post( $post_id );

			if ( empty( $images ) ) {
				continue;
			}

			$post    = get_post( $post_id );
			$content = $post->post_content;
			$changed = false;

			foreach ( $images as $index => $image ) {
				$image_host = strtolower( (string) wp_parse_url( $image['url'], PHP_URL_HOST ) );

				if ( $image_host !== strtolower( $domain ) ) {
					continue;
				}

				$attachment_id = Ism_Uploader::download_from_url( $image['url'], $post_id, $index + 1 );

				if ( is_wp_error( $attachment_id ) ) {
					++$total_failed;
					continue;
				}

				$new_url = wp_get_attachment_url( $attachment_id );

				if ( $new_url ) {
					$content = Ism_Scanner::replace_url_in_content( $content, $image['url'], $new_url );
					++$total_succeeded;
					$changed = true;
				}
			}

			if ( $changed ) {
				wp_update_post(
					array(
						'ID'           => $post_id,
						'post_content' => $content,
					)
				);
			}
		}

		wp_send_json_success(
			array(
				'message'   => sprintf(
					/* translators: 1: number succeeded, 2: number failed, 3: domain name */
					__( '%1$d images from %3$s self-hosted, %2$d failed.', 'image-smartly' ),
					$total_succeeded,
					$total_failed,
					$domain
				),
				'succeeded' => $total_succeeded,
				'failed'    => $total_failed,
			)
		);
	}

	/**
	 * Scan all posts and return a list of external images from a specific domain.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_scan_domain(): void {
		$this->verify_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$domain = isset( $_POST['domain'] ) ? sanitize_text_field( wp_unslash( $_POST['domain'] ) ) : '';

		if ( empty( $domain ) ) {
			wp_send_json_error( array( 'message' => __( 'No domain specified.', 'image-smartly' ) ) );
		}

		$posts = Ism_Scanner::get_scannable_post_ids();

		$items = array();

		foreach ( $posts as $post_id ) {
			$images = Ism_Scanner::scan_post( $post_id );

			foreach ( $images as $image ) {
				$image_host = strtolower( (string) wp_parse_url( $image['url'], PHP_URL_HOST ) );

				if ( $image_host === strtolower( $domain ) ) {
					$items[] = array(
						'url'     => $image['url'],
						'post_id' => $post_id,
					);
				}
			}
		}

		wp_send_json_success(
			array(
				'total' => count( $items ),
				'items' => $items,
			)
		);
	}

	/**
	 * Self-host a single URL and replace it in all posts that reference it.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_self_host_url(): void {
		$this->verify_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$url     = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( empty( $url ) || 0 === $post_id ) {
			wp_send_json_error( array( 'message' => __( 'URL and post ID are required.', 'image-smartly' ) ) );
		}

		$attachment_id = Ism_Uploader::download_from_url( $url, $post_id );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
		}

		$new_url = wp_get_attachment_url( $attachment_id );

		// Replace in ALL posts that contain this URL.
		$updated_posts = 0;

		if ( $new_url ) {
			$all_posts = Ism_Scanner::get_scannable_post_ids();

			foreach ( $all_posts as $pid ) {
				$content = get_post_field( 'post_content', $pid );

				if ( false === strpos( $content, $url ) && false === strpos( $content, str_replace( '&', '&amp;', $url ) ) ) {
					continue;
				}

				$new_content = Ism_Scanner::replace_url_in_content( $content, $url, $new_url );

				if ( $new_content !== $content ) {
					wp_update_post(
						array(
							'ID'           => $pid,
							'post_content' => $new_content,
						)
					);
					++$updated_posts;
				}
			}
		}

		wp_send_json_success(
			array(
				'new_url'       => $new_url,
				'old_url'       => $url,
				'post_id'       => $post_id,
				'updated_posts' => $updated_posts,
			)
		);
	}

	/**
	 * Merge duplicate images: keep one, delete the other,
	 * and replace all references in post content.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_merge_duplicates(): void {
		$this->verify_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in $this->verify_request().
		$keep_id   = isset( $_POST['keep_id'] ) ? absint( wp_unslash( $_POST['keep_id'] ) ) : 0;
		$delete_id = isset( $_POST['delete_id'] ) ? absint( wp_unslash( $_POST['delete_id'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 0 === $keep_id || 0 === $delete_id ) {
			wp_send_json_error( array( 'message' => __( 'Both attachment IDs are required.', 'image-smartly' ) ) );
		}

		if ( $keep_id === $delete_id ) {
			wp_send_json_error( array( 'message' => __( 'Cannot merge an image with itself.', 'image-smartly' ) ) );
		}

		$keep_post   = get_post( $keep_id );
		$delete_post = get_post( $delete_id );

		if ( ! $keep_post || 'attachment' !== $keep_post->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Keep attachment not found.', 'image-smartly' ) ) );
		}

		if ( ! $delete_post || 'attachment' !== $delete_post->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Delete attachment not found.', 'image-smartly' ) ) );
		}

		$keep_url   = wp_get_attachment_url( $keep_id );
		$delete_url = wp_get_attachment_url( $delete_id );

		if ( ! $keep_url || ! $delete_url ) {
			wp_send_json_error( array( 'message' => __( 'Could not resolve attachment URLs.', 'image-smartly' ) ) );
		}

		// Collect all size URLs of the deleted attachment for replacement.
		$delete_meta = wp_get_attachment_metadata( $delete_id );
		$keep_meta   = wp_get_attachment_metadata( $keep_id );

		$replacements = array();

		// Map full-size URL.
		$replacements[ $delete_url ] = $keep_url;

		// Map intermediate size URLs.
		if ( ! empty( $delete_meta['sizes'] ) && is_array( $delete_meta['sizes'] ) ) {
			$delete_base_url = trailingslashit( dirname( $delete_url ) );
			$keep_base_url   = trailingslashit( dirname( $keep_url ) );

			foreach ( $delete_meta['sizes'] as $size => $size_data ) {
				$old_size_url = $delete_base_url . $size_data['file'];

				// Try to find matching size in the keep attachment.
				if ( ! empty( $keep_meta['sizes'][ $size ]['file'] ) ) {
					$new_size_url = $keep_base_url . $keep_meta['sizes'][ $size ]['file'];
				} else {
					// Fall back to the full-size URL of the kept image.
					$new_size_url = $keep_url;
				}

				$replacements[ $old_size_url ] = $new_size_url;
			}
		}

		// Replace URLs in all post content.
		$posts = Ism_Scanner::get_scannable_post_ids( array( 'publish', 'draft', 'pending', 'private' ) );

		$updated_posts = 0;

		foreach ( $posts as $pid ) {
			$content  = get_post_field( 'post_content', $pid );
			$original = $content;

			foreach ( $replacements as $old_url => $new_url ) {
				$content = Ism_Scanner::replace_url_in_content( $content, $old_url, $new_url );
			}

			if ( $content !== $original ) {
				wp_update_post(
					array(
						'ID'           => $pid,
						'post_content' => $content,
					)
				);
				++$updated_posts;
			}
		}

		// Also update featured image references.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk meta update for merge.
		$wpdb->update(
			$wpdb->postmeta,
			array( 'meta_value' => $keep_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			array(
				'meta_key'   => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $delete_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		// Delete the duplicate attachment.
		wp_delete_attachment( $delete_id, true );

		wp_send_json_success(
			array(
				'message'       => sprintf(
					/* translators: 1: deleted attachment ID, 2: kept attachment ID, 3: number of updated posts */
					__( 'Merged #%1$d into #%2$d. Updated %3$d posts.', 'image-smartly' ),
					$delete_id,
					$keep_id,
					$updated_posts
				),
				'keep_id'       => $keep_id,
				'deleted_id'    => $delete_id,
				'updated_posts' => $updated_posts,
			)
		);
	}

	/**
	 * Find all duplicate image groups in the media library.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_find_all_duplicates(): void {
		$this->verify_request( 'manage_options' );

		$groups = Ism_Scanner::find_all_duplicates();

		wp_send_json_success(
			array(
				'groups'      => $groups,
				'total_groups' => count( $groups ),
			)
		);
	}
}
