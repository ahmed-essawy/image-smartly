<?php
/**
 * Featured image panel — external URL, self-host, paste, and drag-and-drop.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enhances the featured image metabox with external URL support,
 * self-host button, clipboard paste, and drag-and-drop.
 *
 * @since 1.0.0
 */
class Ism_Featured_Image {

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_filter( 'admin_post_thumbnail_html', array( $this, 'enhance_featured_image_panel' ), 10, 3 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic_assets' ) );
		add_action( 'admin_notices', array( $this, 'show_external_image_notice' ) );
	}

	/**
	 * Enhance the Classic Editor featured image panel with Image Smartly controls.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content      The current featured image HTML.
	 * @param int    $post_id      The post ID.
	 * @param int    $thumbnail_id The thumbnail attachment ID.
	 * @return string Enhanced HTML.
	 */
	public function enhance_featured_image_panel( string $content, int $post_id, int $thumbnail_id ): string {
		$external_url = get_post_meta( $post_id, Ism_Meta::EXTERNAL_THUMB_KEY, true );

		ob_start();
		include ISM_PLUGIN_DIR . 'admin/views/featured-image-panel.php';
		$panel = ob_get_clean();

		return $content . $panel;
	}

	/**
	 * Enqueue Gutenberg editor assets.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$screen = get_current_screen();

		if ( null === $screen || ! $screen->is_block_editor() ) {
			return;
		}

		$settings   = Ism_Settings::get_all();
		$post_types = (array) ( $settings['post_types'] ?? array( 'post', 'page' ) );

		if ( ! in_array( $screen->post_type, $post_types, true ) ) {
			return;
		}

		wp_enqueue_style(
			'ism-editor-style',
			ISM_PLUGIN_URL . 'assets/ism-admin.css',
			array(),
			filemtime( ISM_PLUGIN_DIR . 'assets/ism-admin.css' )
		);

		wp_enqueue_script(
			'ism-editor-script',
			ISM_PLUGIN_URL . 'assets/ism-editor.js',
			array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n', 'wp-api-fetch' ),
			filemtime( ISM_PLUGIN_DIR . 'assets/ism-editor.js' ),
			true
		);

		wp_localize_script(
			'ism-editor-script',
			'ismEditor',
			array(
				'metaKey'     => Ism_Meta::EXTERNAL_THUMB_KEY,
				'originalKey' => Ism_Meta::ORIGINAL_URL_KEY,
				'restUrl'     => rest_url( Ism_Rest::NAMESPACE_V1 ),
				'nonce'       => wp_create_nonce( 'ism_ajax' ),
				'restNonce'   => wp_create_nonce( 'wp_rest' ),
				'strings'     => array(
					'panelTitle'        => __( 'Image Smartly', 'image-smartly' ),
					'externalUrlLabel'  => __( 'External Image URL', 'image-smartly' ),
					'externalUrlHelp'   => __( 'Enter an external image URL to use as featured image.', 'image-smartly' ),
					'setExternal'       => __( 'Set External Image', 'image-smartly' ),
					'selfHost'          => __( 'Self-Host', 'image-smartly' ),
					'selfHostImages'    => __( 'Self-Host Images', 'image-smartly' ),
					'pasteHint'         => __( 'Press Ctrl+V to paste a screenshot', 'image-smartly' ),
					'replace'           => __( 'Replace', 'image-smartly' ),
					'uploading'         => __( 'Uploading...', 'image-smartly' ),
					'success'           => __( 'Done!', 'image-smartly' ),
					'error'             => __( 'Error occurred.', 'image-smartly' ),
					'scanOnly'          => __( 'Scan Only', 'image-smartly' ),
					'externalFound'     => __( 'external images found', 'image-smartly' ),
					'noExternal'        => __( 'No external images found.', 'image-smartly' ),
					'dropOrPaste'       => __( 'Drop image URL here or paste screenshot (Ctrl+V)', 'image-smartly' ),
				),
			)
		);
	}

	/**
	 * Enqueue Classic Editor assets on post edit screens.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook The current admin page hook.
	 * @return void
	 */
	public function enqueue_classic_assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( null === $screen ) {
			return;
		}

		// Don't load on block editor — that uses its own JS.
		if ( $screen->is_block_editor() ) {
			return;
		}

		$settings   = Ism_Settings::get_all();
		$post_types = (array) ( $settings['post_types'] ?? array( 'post', 'page' ) );

		if ( ! in_array( $screen->post_type, $post_types, true ) ) {
			return;
		}

		wp_enqueue_style(
			'ism-admin-style',
			ISM_PLUGIN_URL . 'assets/ism-admin.css',
			array(),
			filemtime( ISM_PLUGIN_DIR . 'assets/ism-admin.css' )
		);

		wp_enqueue_script(
			'ism-classic-script',
			ISM_PLUGIN_URL . 'assets/ism-admin.js',
			array(),
			filemtime( ISM_PLUGIN_DIR . 'assets/ism-admin.js' ),
			true
		);

		wp_localize_script(
			'ism-classic-script',
			'ismClassic',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'ism_ajax' ),
				'post_id'  => get_the_ID(),
				'strings'  => array(
					'selfHost'        => __( 'Self-Host', 'image-smartly' ),
					'selfHostImages'  => __( 'Self-Host Images', 'image-smartly' ),
					'pasteHint'       => __( 'Press Ctrl+V to paste a screenshot', 'image-smartly' ),
					'uploading'       => __( 'Uploading...', 'image-smartly' ),
					'success'         => __( 'Done!', 'image-smartly' ),
					'error'           => __( 'Error', 'image-smartly' ),
					'externalFound'   => __( 'external images found', 'image-smartly' ),
					'noExternal'      => __( 'No external images found.', 'image-smartly' ),
					'enterUrl'        => __( 'Enter external image URL:', 'image-smartly' ),
					'replace'         => __( 'Replace', 'image-smartly' ),
					'scanOnly'        => __( 'Scan Only', 'image-smartly' ),
					'dropOrPaste'     => __( 'Drop image URL here or paste screenshot (Ctrl+V)', 'image-smartly' ),
				),
			)
		);
	}

	/**
	 * Show admin notice about external images after publish.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function show_external_image_notice(): void {
		$screen = get_current_screen();

		if ( null === $screen || 'post' !== $screen->base ) {
			return;
		}

		$post_id = get_the_ID();

		if ( ! $post_id ) {
			return;
		}

		$count = get_transient( 'ism_external_notice_' . $post_id );

		if ( false === $count ) {
			return;
		}

		delete_transient( 'ism_external_notice_' . $post_id );

		printf(
			'<div class="notice notice-info is-dismissible"><p>%s <a href="#" class="ism-self-host-all" data-post-id="%d">%s</a></p></div>',
			sprintf(
				/* translators: %d: number of external images */
				esc_html( _n(
					'This post has %d external image.',
					'This post has %d external images.',
					(int) $count,
					'image-smartly'
				) ),
				(int) $count
			),
			(int) $post_id,
			esc_html__( 'Self-Host them?', 'image-smartly' )
		);
	}

	/**
	 * Check if a post has a missing featured image and show a nudge.
	 *
	 * This is handled via JavaScript in the editor for better UX.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function check_missing_featured_image(): void {
		// Implemented in ism-editor.js / ism-admin.js via DOM inspection.
	}
}
