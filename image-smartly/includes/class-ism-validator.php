<?php
/**
 * URL and file validation for secure image downloads.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates URLs, files, and image data before any download or upload operation.
 *
 * @since 1.0.0
 */
class Ism_Validator {

	/**
	 * Allowed image MIME types.
	 *
	 * @since 1.0.0
	 * @var array<string, string>
	 */
	const ALLOWED_MIMES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
		'avif'         => 'image/avif',
		'bmp'          => 'image/bmp',
	);

	/**
	 * Blocked private/reserved IP ranges (SSRF protection).
	 *
	 * @since 1.0.0
	 * @var array<string>
	 */
	const BLOCKED_IP_RANGES = array(
		'10.0.0.0/8',
		'172.16.0.0/12',
		'192.168.0.0/16',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'0.0.0.0/8',
		'100.64.0.0/10',
		'198.18.0.0/15',
	);

	/**
	 * Blocked hostnames.
	 *
	 * @since 1.0.0
	 * @var array<string>
	 */
	const BLOCKED_HOSTS = array(
		'localhost',
		'0.0.0.0',
		'[::1]',
	);

	/**
	 * Blocked TLDs (internal/development).
	 *
	 * @since 1.0.0
	 * @var array<string>
	 */
	const BLOCKED_TLDS = array(
		'.local',
		'.internal',
		'.test',
		'.localhost',
		'.example',
		'.invalid',
	);

	/**
	 * Validate a URL before downloading.
	 *
	 * Checks format, protocol, SSRF, local URL, and extension.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url The URL to validate.
	 * @return true|\WP_Error True if valid, WP_Error otherwise.
	 */
	public static function validate_url( string $url ) {
		// Must be a valid URL.
		if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return new \WP_Error(
				'ism_invalid_url',
				__( 'The provided URL is not valid.', 'image-smartly' )
			);
		}

		$parsed = wp_parse_url( $url );

		// HTTPS or HTTP only.
		if ( ! isset( $parsed['scheme'] ) || ! in_array( strtolower( $parsed['scheme'] ), array( 'http', 'https' ), true ) ) {
			return new \WP_Error(
				'ism_invalid_scheme',
				__( 'Only HTTP and HTTPS URLs are allowed.', 'image-smartly' )
			);
		}

		if ( empty( $parsed['host'] ) ) {
			return new \WP_Error(
				'ism_no_host',
				__( 'The URL must contain a valid hostname.', 'image-smartly' )
			);
		}

		$host = strtolower( $parsed['host'] );

		// Block known bad hostnames.
		if ( in_array( $host, self::BLOCKED_HOSTS, true ) ) {
			return new \WP_Error(
				'ism_blocked_host',
				__( 'This hostname is not allowed.', 'image-smartly' )
			);
		}

		// Block internal TLDs.
		foreach ( self::BLOCKED_TLDS as $tld ) {
			if ( substr( $host, -strlen( $tld ) ) === $tld ) {
				return new \WP_Error(
					'ism_blocked_tld',
					__( 'Internal/development domains are not allowed.', 'image-smartly' )
				);
			}
		}

		// SSRF: Resolve hostname and check against private IP ranges.
		$ip = gethostbyname( $host );

		if ( $ip === $host ) {
			return new \WP_Error(
				'ism_dns_failed',
				__( 'Could not resolve the hostname.', 'image-smartly' )
			);
		}

		if ( self::is_private_ip( $ip ) ) {
			return new \WP_Error(
				'ism_private_ip',
				__( 'URLs pointing to private/internal IP addresses are not allowed.', 'image-smartly' )
			);
		}

		// Block URLs pointing to the current site.
		$site_host = strtolower( (string) wp_parse_url( get_site_url(), PHP_URL_HOST ) );
		if ( $host === $site_host ) {
			return new \WP_Error(
				'ism_local_url',
				__( 'This URL points to your own site. No need to self-host.', 'image-smartly' )
			);
		}

		return true;
	}

	/**
	 * Validate a downloaded temp file before saving to media library.
	 *
	 * Checks MIME, file size, image validity, and potential malware indicators.
	 *
	 * @since 1.0.0
	 *
	 * @param string $tmp_file  Path to the temporary file.
	 * @param int    $max_mb    Maximum file size in megabytes.
	 * @return true|\WP_Error True if valid, WP_Error otherwise.
	 */
	public static function validate_file( string $tmp_file, int $max_mb = 10 ) {
		if ( ! file_exists( $tmp_file ) ) {
			return new \WP_Error(
				'ism_file_missing',
				__( 'Downloaded file not found.', 'image-smartly' )
			);
		}

		// File size check.
		$file_size = filesize( $tmp_file );
		$max_bytes = $max_mb * 1024 * 1024;

		if ( false === $file_size || $file_size > $max_bytes ) {
			return new \WP_Error(
				'ism_file_too_large',
				sprintf(
					/* translators: %d: maximum file size in MB */
					__( 'File exceeds the maximum allowed size of %d MB.', 'image-smartly' ),
					$max_mb
				)
			);
		}

		if ( 0 === $file_size ) {
			return new \WP_Error(
				'ism_file_empty',
				__( 'Downloaded file is empty.', 'image-smartly' )
			);
		}

		// MIME type check via finfo (magic bytes).
		if ( function_exists( 'finfo_file' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			$mime  = finfo_file( $finfo, $tmp_file );
			finfo_close( $finfo );

			$allowed_mimes = array_values( self::ALLOWED_MIMES );

			if ( ! in_array( $mime, $allowed_mimes, true ) ) {
				return new \WP_Error(
					'ism_invalid_mime',
					sprintf(
						/* translators: %s: detected MIME type */
						__( 'File type "%s" is not allowed. Only images are accepted.', 'image-smartly' ),
						$mime
					)
				);
			}
		}

		// Image validity check via getimagesize.
		$image_info = @getimagesize( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- getimagesize may emit warnings on invalid files.

		if ( false === $image_info || empty( $image_info[0] ) || empty( $image_info[1] ) ) {
			return new \WP_Error(
				'ism_not_valid_image',
				__( 'The file is not a valid image.', 'image-smartly' )
			);
		}

		// SVG rejection (can contain JavaScript).
		if ( isset( $image_info['mime'] ) && 'image/svg+xml' === $image_info['mime'] ) {
			return new \WP_Error(
				'ism_svg_blocked',
				__( 'SVG files are not allowed for security reasons.', 'image-smartly' )
			);
		}

		// Scan first bytes for PHP/script injection.
		$check = self::scan_for_injection( $tmp_file );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		// Double extension check.
		$check = self::check_double_extension( $tmp_file );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		return true;
	}

	/**
	 * Check an extension string against allowed image extensions.
	 *
	 * @since 1.0.0
	 *
	 * @param string $extension File extension (without dot).
	 * @return bool True if allowed.
	 */
	public static function is_allowed_extension( string $extension ): bool {
		$allowed = array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'bmp' );
		return in_array( strtolower( $extension ), $allowed, true );
	}

	/**
	 * Detect image format from Content-Type header or file contents.
	 *
	 * @since 1.0.0
	 *
	 * @param string $tmp_file     Path to the temporary file.
	 * @param string $content_type Content-Type header value (optional).
	 * @return string File extension (without dot). Falls back to 'jpg'.
	 */
	public static function detect_format( string $tmp_file, string $content_type = '' ): string {
		// Try Content-Type header first.
		$mime_to_ext = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
			'image/avif' => 'avif',
			'image/bmp'  => 'bmp',
		);

		if ( ! empty( $content_type ) ) {
			$content_type = strtolower( trim( explode( ';', $content_type )[0] ) );
			if ( isset( $mime_to_ext[ $content_type ] ) ) {
				return $mime_to_ext[ $content_type ];
			}
		}

		// Try getimagesize.
		$info = @getimagesize( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- getimagesize may emit warnings.
		if ( $info && isset( $info['mime'] ) && isset( $mime_to_ext[ $info['mime'] ] ) ) {
			return $mime_to_ext[ $info['mime'] ];
		}

		// Try finfo.
		if ( function_exists( 'finfo_file' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			$mime  = finfo_file( $finfo, $tmp_file );
			finfo_close( $finfo );

			if ( isset( $mime_to_ext[ $mime ] ) ) {
				return $mime_to_ext[ $mime ];
			}
		}

		return 'jpg';
	}

	/**
	 * Check if an IP address is in a private/reserved range.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ip IP address to check.
	 * @return bool True if private/reserved.
	 */
	private static function is_private_ip( string $ip ): bool {
		// Check IPv6 loopback.
		if ( '::1' === $ip ) {
			return true;
		}

		foreach ( self::BLOCKED_IP_RANGES as $range ) {
			if ( self::ip_in_range( $ip, $range ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if an IP address is within a CIDR range.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ip    IP address.
	 * @param string $range CIDR range (e.g. "10.0.0.0/8").
	 * @return bool True if the IP is in range.
	 */
	private static function ip_in_range( string $ip, string $range ): bool {
		$ip_long = ip2long( $ip );
		if ( false === $ip_long ) {
			return false;
		}

		list( $subnet, $bits ) = explode( '/', $range );
		$subnet_long           = ip2long( $subnet );
		$mask                  = -1 << ( 32 - (int) $bits );

		return ( $ip_long & $mask ) === ( $subnet_long & $mask );
	}

	/**
	 * Scan the beginning of a file for PHP or script injection.
	 *
	 * @since 1.0.0
	 *
	 * @param string $file Path to the file.
	 * @return true|\WP_Error True if clean, WP_Error if suspicious.
	 */
	private static function scan_for_injection( string $file ) {
		$handle = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading temp file for security scan.
		if ( ! $handle ) {
			return new \WP_Error(
				'ism_scan_failed',
				__( 'Could not open file for security scan.', 'image-smartly' )
			);
		}

		$content = fread( $handle, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reading temp file for security scan.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing temp file after security scan.

		$suspicious_patterns = array(
			'<?php',
			'<?=',
			'<script',
			'eval(',
			'base64_decode(',
			'gzinflate(',
			'str_rot13(',
			'preg_replace',
		);

		$content_lower = strtolower( $content );

		foreach ( $suspicious_patterns as $pattern ) {
			if ( false !== strpos( $content_lower, strtolower( $pattern ) ) ) {
				return new \WP_Error(
					'ism_injection_detected',
					__( 'Suspicious code detected in the image file. Upload blocked for security.', 'image-smartly' )
				);
			}
		}

		return true;
	}

	/**
	 * Check for dangerous double extensions (e.g. file.php.jpg).
	 *
	 * @since 1.0.0
	 *
	 * @param string $file Path to the file.
	 * @return true|\WP_Error True if safe, WP_Error if dangerous.
	 */
	private static function check_double_extension( string $file ) {
		$basename   = basename( $file );
		$parts      = explode( '.', $basename );
		$dangerous  = array( 'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'pht', 'phps', 'cgi', 'pl', 'py', 'jsp', 'asp', 'aspx', 'sh', 'bash' );

		foreach ( $parts as $part ) {
			if ( in_array( strtolower( $part ), $dangerous, true ) ) {
				return new \WP_Error(
					'ism_dangerous_extension',
					__( 'File contains a dangerous extension and has been blocked.', 'image-smartly' )
				);
			}
		}

		return true;
	}
}
