<?php
/**
 * Media modal extensions — "From URL" and "Paste Image" tabs.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extends the WordPress media modal with custom tabs for uploading from URL
 * and pasting from clipboard.
 *
 * @since 1.0.0
 */
class Ism_Media_Modal {

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Enqueue media modal extension scripts on pages that have the media uploader.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook The current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		// Load on post edit screens and the media library.
		$allowed_hooks = array( 'post.php', 'post-new.php', 'upload.php', 'media-new.php' );

		if ( ! in_array( $hook, $allowed_hooks, true ) ) {
			return;
		}

		// Ensure the media scripts are loaded.
		wp_enqueue_media();

		wp_enqueue_script(
			'ism-media-modal',
			ISM_PLUGIN_URL . 'assets/ism-media.js',
			array( 'media-views' ),
			filemtime( ISM_PLUGIN_DIR . 'assets/ism-media.js' ),
			true
		);

		wp_localize_script(
			'ism-media-modal',
			'ismMedia',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'ism_ajax' ),
				'post_id'  => get_the_ID() ? get_the_ID() : 0,
				'strings'  => array(
					'fromUrlTitle'    => __( 'From URL', 'image-smartly' ),
					'fromUrlButton'   => __( 'Upload to Library', 'image-smartly' ),
					'pasteTitle'      => __( 'Paste Image', 'image-smartly' ),
					'pasteButton'     => __( 'Upload Pasted Image', 'image-smartly' ),
					'urlPlaceholder'  => __( 'Enter image URL...', 'image-smartly' ),
					'multiPlaceholder' => __( 'Enter image URLs (one per line)...', 'image-smartly' ),
					'pasteHere'       => __( 'Click here and press Ctrl+V to paste an image', 'image-smartly' ),
					'uploading'       => __( 'Uploading...', 'image-smartly' ),
					'success'         => __( 'Uploaded successfully!', 'image-smartly' ),
					'error'           => __( 'Upload failed.', 'image-smartly' ),
					'invalidUrl'      => __( 'Please enter a valid URL.', 'image-smartly' ),
					'noImage'         => __( 'No image found in clipboard.', 'image-smartly' ),
				),
			)
		);
	}
}
