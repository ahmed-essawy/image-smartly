<?php
/**
 * Plugin settings manager.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages plugin settings stored in wp_options.
 *
 * @since 1.0.0
 */
class Ism_Settings {

	/**
	 * Option name in wp_options table.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const OPTION_NAME = 'ism_settings';

	/**
	 * Default settings values.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed> Default settings.
	 */
	public static function defaults(): array {
		return array(
			'post_types'        => array( 'post', 'page' ),
			'auto_alt'          => true,
			'auto_caption'      => true,
			'auto_description'  => true,
			'auto_filename'     => true,
			'max_file_size'     => 10,
			'default_format'    => 'original',
			'cdn_whitelist'     => array(),
			'notify_on_publish' => true,
			'log_uploads'       => true,
		);
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed> Plugin settings.
	 */
	public static function get_all(): array {
		$saved = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Get a single setting value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value if key not found.
	 * @return mixed Setting value.
	 */
	public static function get( string $key, $default = null ) {
		$settings = self::get_all();

		return $settings[ $key ] ?? $default;
	}

	/**
	 * Get the configured post types.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, string> Post type slugs.
	 */
	public static function get_post_types(): array {
		return (array) self::get( 'post_types', array( 'post', 'page' ) );
	}

	/**
	 * Save settings to the database.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $settings Settings to save.
	 * @return bool True if updated, false otherwise.
	 */
	public static function save( array $settings ): bool {
		$clean = self::sanitize( $settings );

		$result = update_option( self::OPTION_NAME, $clean );

		/**
		 * Fires after settings are saved.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $clean Sanitized settings that were saved.
		 */
		do_action( 'ism_settings_saved', $clean );

		return $result;
	}

	/**
	 * Sanitize settings values.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $input Raw settings input.
	 * @return array<string, mixed> Sanitized settings.
	 */
	public static function sanitize( array $input ): array {
		$defaults = self::defaults();

		$clean = array();

		$clean['post_types'] = isset( $input['post_types'] ) && is_array( $input['post_types'] )
			? array_map( 'sanitize_key', $input['post_types'] )
			: $defaults['post_types'];

		$clean['auto_alt']          = ! empty( $input['auto_alt'] );
		$clean['auto_caption']      = ! empty( $input['auto_caption'] );
		$clean['auto_description']  = ! empty( $input['auto_description'] );
		$clean['auto_filename']     = ! empty( $input['auto_filename'] );
		$clean['notify_on_publish'] = ! empty( $input['notify_on_publish'] );
		$clean['log_uploads']       = ! empty( $input['log_uploads'] );

		$clean['max_file_size'] = isset( $input['max_file_size'] )
			? absint( $input['max_file_size'] )
			: $defaults['max_file_size'];

		if ( $clean['max_file_size'] < 1 ) {
			$clean['max_file_size'] = 1;
		}

		if ( $clean['max_file_size'] > 50 ) {
			$clean['max_file_size'] = 50;
		}

		$allowed_formats         = array( 'original', 'jpg', 'png', 'webp' );
		$clean['default_format'] = isset( $input['default_format'] ) && in_array( $input['default_format'], $allowed_formats, true )
			? $input['default_format']
			: $defaults['default_format'];

		$clean['cdn_whitelist'] = array();
		if ( isset( $input['cdn_whitelist'] ) && is_array( $input['cdn_whitelist'] ) ) {
			foreach ( $input['cdn_whitelist'] as $domain ) {
				$domain = sanitize_text_field( wp_unslash( $domain ) );
				if ( ! empty( $domain ) ) {
					$clean['cdn_whitelist'][] = strtolower( $domain );
				}
			}
		}

		return $clean;
	}

	/**
	 * Delete all plugin settings from the database.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if deleted, false otherwise.
	 */
	public static function delete(): bool {
		return delete_option( self::OPTION_NAME );
	}
}
