<?php
/**
 * Post meta registration for external thumbnail URLs.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and manages custom post meta for Image Smartly.
 *
 * @since 1.0.0
 */
class Ism_Meta {

	/**
	 * Meta key for external thumbnail URL.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const EXTERNAL_THUMB_KEY = '_ism_external_thumbnail';

	/**
	 * Meta key for original external URL (undo support).
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const ORIGINAL_URL_KEY = '_ism_original_external_url';

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
	}

	/**
	 * Register post meta for REST API access (block editor support).
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_meta(): void {
		$settings   = Ism_Settings::get_all();
		$post_types = (array) ( $settings['post_types'] ?? array( 'post', 'page' ) );

		foreach ( $post_types as $post_type ) {
			register_post_meta(
				$post_type,
				self::EXTERNAL_THUMB_KEY,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'esc_url_raw',
					'auth_callback'     => static function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);

			register_post_meta(
				$post_type,
				self::ORIGINAL_URL_KEY,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'esc_url_raw',
					'auth_callback'     => static function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}
}
