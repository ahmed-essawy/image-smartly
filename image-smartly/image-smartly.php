<?php
/**
 * Plugin Name:       Image Smartly
 * Plugin URI:        https://github.com/ahmed-essawy/image-smartly
 * Description:       Smart image management for WordPress — self-host external images, upload from URL or clipboard, auto-set SEO metadata, and keep your media library clean.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Tested up to:      7.0
 * Requires PHP:      7.4
 * Author:            Ahmed Essawy
 * Author URI:        https://minicad.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       image-smartly
 * Domain Path:       /languages
 *
 * @package ImageSmartly
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin version constant.
 *
 * @since 1.0.0
 * @var string
 */
define( 'ISM_VERSION', '1.0.0' );

/**
 * Plugin file path constant.
 *
 * @since 1.0.0
 * @var string
 */
define( 'ISM_PLUGIN_FILE', __FILE__ );

/**
 * Plugin directory path constant.
 *
 * @since 1.0.0
 * @var string
 */
define( 'ISM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Plugin directory URL constant.
 *
 * @since 1.0.0
 * @var string
 */
define( 'ISM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Plugin basename constant.
 *
 * @since 1.0.0
 * @var string
 */
define( 'ISM_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Include core classes.
require_once ISM_PLUGIN_DIR . 'includes/class-ism-settings.php';
require_once ISM_PLUGIN_DIR . 'includes/class-ism-validator.php';
require_once ISM_PLUGIN_DIR . 'includes/class-ism-uploader.php';
require_once ISM_PLUGIN_DIR . 'includes/class-ism-meta.php';
require_once ISM_PLUGIN_DIR . 'includes/class-ism-scanner.php';
require_once ISM_PLUGIN_DIR . 'includes/class-ism-log.php';
require_once ISM_PLUGIN_DIR . 'includes/class-ism-rest.php';

// Include admin classes.
require_once ISM_PLUGIN_DIR . 'admin/class-ism-admin.php';
require_once ISM_PLUGIN_DIR . 'admin/class-ism-ajax.php';
require_once ISM_PLUGIN_DIR . 'admin/class-ism-featured-image.php';
require_once ISM_PLUGIN_DIR . 'admin/class-ism-content-images.php';
require_once ISM_PLUGIN_DIR . 'admin/class-ism-media-modal.php';
require_once ISM_PLUGIN_DIR . 'admin/class-ism-media-library.php';

register_activation_hook( __FILE__, 'ism_activate' );

/**
 * Activation handler — set default settings.
 *
 * @since 1.0.0
 *
 * @return void
 */
function ism_activate(): void {
	if ( false === get_option( Ism_Settings::OPTION_NAME ) ) {
		update_option( Ism_Settings::OPTION_NAME, Ism_Settings::defaults() );
	}

	/**
	 * Fires after plugin activation.
	 *
	 * @since 1.0.0
	 */
	do_action( 'ism_activated' );
}

/**
 * Boot the admin interface and all editor integrations.
 *
 * @since 1.0.0
 *
 * @return void
 */
function ism_boot_admin(): void {
	if ( ! is_admin() ) {
		return;
	}

	$admin = new Ism_Admin();
	$admin->init();

	$ajax = new Ism_Ajax();
	$ajax->init();

	$featured = new Ism_Featured_Image();
	$featured->init();

	$content = new Ism_Content_Images();
	$content->init();

	$media_modal = new Ism_Media_Modal();
	$media_modal->init();

	$media_library = new Ism_Media_Library();
	$media_library->init();
}
add_action( 'plugins_loaded', 'ism_boot_admin' );

/**
 * Boot REST API endpoints.
 *
 * @since 1.0.0
 *
 * @return void
 */
function ism_boot_rest(): void {
	$rest = new Ism_Rest();
	$rest->init();
}
add_action( 'plugins_loaded', 'ism_boot_rest' );

/**
 * Boot the meta registration for external thumbnail URL.
 *
 * @since 1.0.0
 *
 * @return void
 */
function ism_boot_meta(): void {
	$meta = new Ism_Meta();
	$meta->init();
}
add_action( 'plugins_loaded', 'ism_boot_meta' );

/**
 * Filter the post thumbnail HTML to display external URLs.
 *
 * @since 1.0.0
 *
 * @param string $html              The post thumbnail HTML.
 * @param int    $post_id           The post ID.
 * @param int    $post_thumbnail_id The post thumbnail ID (0 if external).
 * @param string $size              Requested image size.
 * @param string $attr              Query string or array of attributes.
 * @return string Filtered HTML.
 */
function ism_filter_post_thumbnail_html( string $html, int $post_id, int $post_thumbnail_id, $size, $attr ): string {
	if ( ! empty( $html ) ) {
		return $html;
	}

	$external_url = get_post_meta( $post_id, Ism_Meta::EXTERNAL_THUMB_KEY, true );

	if ( empty( $external_url ) ) {
		return $html;
	}

	$post  = get_post( $post_id );
	$alt   = $post ? esc_attr( $post->post_title ) : '';
	$class = 'attachment-' . esc_attr( $size ) . ' size-' . esc_attr( $size ) . ' ism-external-thumbnail';

	return sprintf(
		'<img src="%s" class="%s" alt="%s" loading="lazy" />',
		esc_url( $external_url ),
		esc_attr( $class ),
		$alt
	);
}
add_filter( 'post_thumbnail_html', 'ism_filter_post_thumbnail_html', 10, 5 );

/**
 * Make has_post_thumbnail() return true for posts with an external thumbnail.
 *
 * @since 1.0.0
 *
 * @param mixed  $value   The meta value.
 * @param int    $post_id The post ID.
 * @param string $key     The meta key.
 * @param bool   $single  Whether to return a single value.
 * @return mixed Filtered value.
 */
function ism_filter_has_post_thumbnail( $value, int $post_id, string $key, bool $single ) {
	if ( '_thumbnail_id' !== $key ) {
		return $value;
	}

	// Only intervene if no real thumbnail is set.
	if ( ! empty( $value ) ) {
		return $value;
	}

	// Prevent infinite loop by removing filter temporarily.
	remove_filter( 'get_post_metadata', 'ism_filter_has_post_thumbnail', 10 );
	$real_thumb = get_post_meta( $post_id, '_thumbnail_id', true );
	add_filter( 'get_post_metadata', 'ism_filter_has_post_thumbnail', 10, 4 );

	if ( ! empty( $real_thumb ) ) {
		return $value;
	}

	$external_url = get_post_meta( $post_id, Ism_Meta::EXTERNAL_THUMB_KEY, true );

	if ( ! empty( $external_url ) ) {
		// Return a truthy value so has_post_thumbnail() returns true.
		// Use -1 as a sentinel value that won't match a real attachment.
		if ( $single ) {
			return '-1';
		}
		return array( '-1' );
	}

	return $value;
}
add_filter( 'get_post_metadata', 'ism_filter_has_post_thumbnail', 10, 4 );

/**
 * Add settings link to plugins list.
 *
 * @since 1.0.0
 *
 * @param array $links Plugin action links.
 * @return array Modified action links.
 */
function ism_plugin_action_links( array $links ): array {
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'options-general.php?page=image-smartly' ) ),
		esc_html__( 'Settings', 'image-smartly' )
	);

	array_unshift( $links, $settings_link );

	return $links;
}
add_filter( 'plugin_action_links_' . ISM_PLUGIN_BASENAME, 'ism_plugin_action_links' );
