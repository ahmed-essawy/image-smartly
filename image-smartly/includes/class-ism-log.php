<?php
/**
 * Upload log — tracks image operations.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Simple logging for image upload operations using wp_options.
 *
 * @since 1.0.0
 */
class Ism_Log {

	/**
	 * Option name for the upload log.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const OPTION_NAME = 'ism_upload_log';

	/**
	 * Maximum log entries to keep.
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const MAX_ENTRIES = 200;

	/**
	 * Log an upload operation.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param int    $post_id       The parent post ID.
	 * @param string $source        The source URL or 'clipboard'.
	 * @return void
	 */
	public static function log_upload( int $attachment_id, int $post_id, string $source ): void {
		$settings = Ism_Settings::get_all();

		if ( empty( $settings['log_uploads'] ) ) {
			return;
		}

		$log = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $log ) ) {
			$log = array();
		}

		$log[] = array(
			'attachment_id' => $attachment_id,
			'post_id'       => $post_id,
			'source'        => $source,
			'user_id'       => get_current_user_id(),
			'local_path'    => get_attached_file( $attachment_id ),
			'timestamp'     => current_time( 'mysql' ),
		);

		// Trim to max entries.
		if ( count( $log ) > self::MAX_ENTRIES ) {
			$log = array_slice( $log, -self::MAX_ENTRIES );
		}

		update_option( self::OPTION_NAME, $log, false );
	}

	/**
	 * Get all log entries.
	 *
	 * @since 1.0.0
	 *
	 * @param int $limit Maximum entries to return. 0 = all.
	 * @return array<int, array> Log entries, newest first.
	 */
	public static function get_log( int $limit = 0 ): array {
		$log = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $log ) ) {
			return array();
		}

		$log = array_reverse( $log );

		if ( $limit > 0 ) {
			$log = array_slice( $log, 0, $limit );
		}

		return $log;
	}

	/**
	 * Clear the upload log.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if cleared.
	 */
	public static function clear(): bool {
		return update_option( self::OPTION_NAME, array(), false );
	}
}
