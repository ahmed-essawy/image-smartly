<?php
/**
 * Image Smartly — Uninstall
 *
 * Fired when the plugin is deleted via the WordPress admin.
 * Cleans up all options and post meta created by the plugin.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare(strict_types=1);

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete plugin options.
delete_option( 'ism_settings' );
delete_option( 'ism_upload_log' );

// Delete post meta across all posts.
global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup requires direct queries.
$wpdb->delete( $wpdb->postmeta, [ 'meta_key' => '_ism_external_thumbnail' ] );  // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
$wpdb->delete( $wpdb->postmeta, [ 'meta_key' => '_ism_original_external_url' ] );  // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
$wpdb->delete( $wpdb->postmeta, [ 'meta_key' => '_ism_source_url' ] );  // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key

// Delete transients.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		'%_transient_ism_%',
		'%_transient_timeout_ism_%'
	)
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
