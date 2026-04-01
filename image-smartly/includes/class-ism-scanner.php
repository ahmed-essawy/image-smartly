<?php
/**
 * Content scanner — finds external images in post content.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scans post content for external image URLs and provides reporting utilities.
 *
 * @since 1.0.0
 */
class Ism_Scanner {

	/**
	 * Scan post content for external image URLs.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id The post ID to scan.
	 * @return array<int, array{url: string, in_content: bool}> Array of external image data.
	 */
	public static function scan_post( int $post_id ): array {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return array();
		}

		$external = array();
		$site_url = strtolower( (string) wp_parse_url( get_site_url(), PHP_URL_HOST ) );
		$settings = Ism_Settings::get_all();
		$cdn_list = (array) ( $settings['cdn_whitelist'] ?? array() );

		// Parse content images using DOMDocument for safe HTML parsing.
		$content = $post->post_content;

		if ( empty( $content ) ) {
			return $external;
		}

		$doc = new \DOMDocument();

		// Suppress HTML5 warnings.
		libxml_use_internal_errors( true );
		$doc->loadHTML(
			'<html><head><meta charset="UTF-8"></head><body>' . $content . '</body></html>',
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);
		libxml_clear_errors();

		$images = $doc->getElementsByTagName( 'img' );

		foreach ( $images as $img ) {
			$src = $img->getAttribute( 'src' );

			if ( empty( $src ) ) {
				continue;
			}

			if ( self::is_external_url( $src, $site_url, $cdn_list ) ) {
				$external[] = array(
					'url'        => $src,
					'in_content' => true,
				);
			}
		}

		return $external;
	}

	/**
	 * Replace a URL in post content, handling both raw and HTML-encoded (`&amp;`) forms.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content The post content.
	 * @param string $old_url The URL to find.
	 * @param string $new_url The replacement URL.
	 * @return string Modified content.
	 */
	public static function replace_url_in_content( string $content, string $old_url, string $new_url ): string {
		$encoded_old = str_replace( '&', '&amp;', $old_url );
		$encoded_new = str_replace( '&', '&amp;', $new_url );

		$content = str_replace( $encoded_old, $encoded_new, $content );
		$content = str_replace( $old_url, $new_url, $content );

		return $content;
	}

	/**
	 * Get all post IDs that should be scanned, based on configured post types.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, string> $statuses Post statuses to include. Default: ['publish'].
	 * @return array<int, int> Array of post IDs.
	 */
	public static function get_scannable_post_ids( array $statuses = array( 'publish' ) ): array {
		return get_posts(
			array(
				'post_type'      => Ism_Settings::get_post_types(),
				'post_status'    => $statuses,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
	}

	/**
	 * Count posts with external images across all configured post types.
	 *
	 * @since 1.0.0
	 *
	 * @return array{total_posts: int, total_images: int, by_domain: array<string, int>, domain_items: array<string, array<string, array<int, int>>>} Report data.
	 */
	public static function generate_report(): array {
		$report = array(
			'total_posts'  => 0,
			'total_images' => 0,
			'by_domain'    => array(),
			'domain_items' => array(),
		);

		$posts = self::get_scannable_post_ids();

		foreach ( $posts as $post_id ) {
			$images = self::scan_post( $post_id );

			if ( ! empty( $images ) ) {
				++$report['total_posts'];
				$report['total_images'] += count( $images );

				foreach ( $images as $image ) {
					$host = strtolower( (string) wp_parse_url( $image['url'], PHP_URL_HOST ) );
					if ( ! empty( $host ) ) {
						if ( ! isset( $report['by_domain'][ $host ] ) ) {
							$report['by_domain'][ $host ] = 0;
						}
						++$report['by_domain'][ $host ];

						$url = $image['url'];
						if ( ! isset( $report['domain_items'][ $host ][ $url ] ) ) {
							$report['domain_items'][ $host ][ $url ] = array();
						}
						if ( ! in_array( $post_id, $report['domain_items'][ $host ][ $url ], true ) ) {
							$report['domain_items'][ $host ][ $url ][] = $post_id;
						}
					}
				}
			}
		}

		arsort( $report['by_domain'] );

		return $report;
	}

	/**
	 * Check if a URL is external (not local, not whitelisted CDN).
	 *
	 * @since 1.0.0
	 *
	 * @param string        $url       The URL to check.
	 * @param string        $site_host The site hostname (lowercase).
	 * @param array<string> $cdn_list  Whitelisted CDN domains.
	 * @return bool True if the URL is external.
	 */
	public static function is_external_url( string $url, string $site_host, array $cdn_list = array() ): bool {
		// Skip data URIs and relative URLs.
		if ( 0 === strpos( $url, 'data:' ) || 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			return false;
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		if ( empty( $host ) ) {
			return false;
		}

		// Same domain = local.
		if ( $host === $site_host ) {
			return false;
		}

		// Check www variant.
		if ( 'www.' . $host === $site_host || $host === 'www.' . $site_host ) {
			return false;
		}

		// CDN whitelist — if the domain is whitelisted, treat it as local.
		foreach ( $cdn_list as $cdn_domain ) {
			if ( $host === strtolower( $cdn_domain ) || substr( $host, -strlen( '.' . $cdn_domain ) ) === '.' . strtolower( $cdn_domain ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get the SEO score for an attachment's metadata completeness.
	 *
	 * @since 1.0.0
	 *
	 * @param int $attachment_id The attachment ID.
	 * @return array{score: string, alt: bool, caption: bool, description: bool} SEO score data.
	 */
	public static function get_seo_score( int $attachment_id ): array {
		$attachment = get_post( $attachment_id );

		$has_alt         = ! empty( get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		$has_caption     = $attachment && ! empty( $attachment->post_excerpt );
		$has_description = $attachment && ! empty( $attachment->post_content );

		$filled = (int) $has_alt + (int) $has_caption + (int) $has_description;

		if ( 3 === $filled ) {
			$score = 'green';
		} elseif ( $filled > 0 ) {
			$score = 'yellow';
		} else {
			$score = 'red';
		}

		return array(
			'score'       => $score,
			'alt'         => $has_alt,
			'caption'     => $has_caption,
			'description' => $has_description,
		);
	}

	/**
	 * Find unused media attachments (not used as featured image or in content).
	 *
	 * @since 1.0.0
	 *
	 * @param int $page     Page number (1-based).
	 * @param int $per_page Items per page.
	 * @return array{items: array<int>, total: int} Unused attachment IDs and total count.
	 */
	public static function find_unused_media( int $page = 1, int $per_page = 20 ): array {
		global $wpdb;

		// Get all image attachment IDs.
		$image_like = $wpdb->esc_like( 'image/' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Complex query for unused media detection.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID)
				FROM {$wpdb->posts} p
				WHERE p.post_type = 'attachment'
				AND p.post_mime_type LIKE %s
				AND p.ID NOT IN (
					SELECT DISTINCT meta_value FROM {$wpdb->postmeta}
					WHERE meta_key = '_thumbnail_id' AND meta_value > 0
				)",
				$image_like
			)
		);

		$offset = ( $page - 1 ) * $per_page;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Complex query for unused media detection.
		$unused_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID
				FROM {$wpdb->posts} p
				WHERE p.post_type = 'attachment'
				AND p.post_mime_type LIKE %s
				AND p.ID NOT IN (
					SELECT DISTINCT meta_value FROM {$wpdb->postmeta}
					WHERE meta_key = '_thumbnail_id' AND meta_value > 0
				)
				ORDER BY p.ID DESC
				LIMIT %d OFFSET %d",
				$image_like,
				$per_page,
				$offset
			)
		);

		// Further filter: check if used in post_content.
		$truly_unused = array();

		foreach ( $unused_ids as $attachment_id ) {
			$attachment_id = (int) $attachment_id;
			$url           = wp_get_attachment_url( $attachment_id );

			if ( ! $url ) {
				$truly_unused[] = $attachment_id;
				continue;
			}

			$filename = basename( $url );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Searching post content for media usage.
			$found = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					WHERE post_type NOT IN ('attachment', 'revision')
					AND post_status = 'publish'
					AND post_content LIKE %s
					LIMIT 1",
					'%' . $wpdb->esc_like( $filename ) . '%'
				)
			);

			if ( ! $found ) {
				$truly_unused[] = $attachment_id;
			}
		}

		return array(
			'items' => $truly_unused,
			'total' => $total,
		);
	}

	/**
	 * Find broken media attachments (file missing from disk).
	 *
	 * @since 1.0.0
	 *
	 * @param int $page     Page number (1-based).
	 * @param int $per_page Items per page.
	 * @return array{items: array<int>, total: int} Broken attachment IDs and total count.
	 */
	public static function find_broken_media( int $page = 1, int $per_page = 20 ): array {
		$offset = ( $page - 1 ) * $per_page;

		$attachments = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => 100,
				'offset'         => 0,
				'fields'         => 'ids',
			)
		);

		$broken = array();

		foreach ( $attachments as $attachment_id ) {
			$file = get_attached_file( $attachment_id );

			if ( ! $file || ! file_exists( $file ) ) {
				$broken[] = $attachment_id;
			}
		}

		$total = count( $broken );
		$items = array_slice( $broken, $offset, $per_page );

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Find duplicate attachments for a given attachment ID.
	 *
	 * Duplicates are other image attachments whose file resolves to the same
	 * base filename (stripped of WordPress size suffixes like -150x150).
	 *
	 * @since 1.0.0
	 *
	 * @param int $attachment_id The attachment to find duplicates for.
	 * @return array<int, array{id: int, url: string, title: string}> List of duplicate attachments.
	 */
	public static function find_duplicates( int $attachment_id ): array {
		global $wpdb;

		$file = get_attached_file( $attachment_id );

		if ( ! $file ) {
			return array();
		}

		// Get the base filename without extension.
		$info      = pathinfo( $file );
		$basename  = $info['filename'] ?? '';
		$extension = $info['extension'] ?? '';

		if ( empty( $basename ) ) {
			return array();
		}

		// Strip any WordPress size suffix (e.g., -150x150, -1024x768, -scaled).
		$base_clean = preg_replace( '/-\d+x\d+$/', '', $basename );
		$base_clean = preg_replace( '/-scaled$/', '', $base_clean );

		// Search for attachments with similar filenames in _wp_attached_file meta.
		$like_pattern = '%' . $wpdb->esc_like( $base_clean ) . '%';

		$image_like = $wpdb->esc_like( 'image/' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time duplicate lookup.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, pm.meta_value AS file_path
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wp_attached_file'
				WHERE p.post_type = 'attachment'
				AND p.post_mime_type LIKE %s
				AND p.ID != %d
				AND pm.meta_value LIKE %s
				ORDER BY p.ID ASC",
				$image_like,
				$attachment_id,
				$like_pattern
			)
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$duplicates = array();

		foreach ( $rows as $row ) {
			$row_info     = pathinfo( $row->file_path );
			$row_basename = $row_info['filename'] ?? '';
			$row_ext      = $row_info['extension'] ?? '';

			// Strip size suffix for comparison.
			$row_clean = preg_replace( '/-\d+x\d+$/', '', $row_basename );
			$row_clean = preg_replace( '/-scaled$/', '', $row_clean );

			// Must match the same base name and extension.
			if ( $row_clean === $base_clean && strtolower( $row_ext ) === strtolower( $extension ) ) {
				$dup_post = get_post( (int) $row->ID );
				if ( $dup_post ) {
					$duplicates[] = array(
						'id'    => (int) $row->ID,
						'url'   => wp_get_attachment_url( (int) $row->ID ) ?: '',
						'title' => $dup_post->post_title,
					);
				}
			}
		}

		return $duplicates;
	}

	/**
	 * Find all duplicate image groups across the entire media library.
	 *
	 * Uses file content hashing (MD5) for reliable detection of identical images
	 * regardless of filename. Falls back to filename matching for renamed copies.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{ids: int[], base: string}> List of duplicate groups.
	 */
	public static function find_all_duplicates(): array {
		global $wpdb;

		// Get all image attachments.
		$image_like = $wpdb->esc_like( 'image/' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Full library scan for duplicates.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, pm.meta_value AS file_path
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wp_attached_file'
				WHERE p.post_type = 'attachment'
				AND p.post_mime_type LIKE %s
				ORDER BY p.ID ASC",
				$image_like
			)
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$upload_dir = wp_get_upload_dir();
		$base_dir   = trailingslashit( $upload_dir['basedir'] );

		// Group by file content hash.
		$hash_groups = array();

		foreach ( $rows as $row ) {
			$full_path = $base_dir . $row->file_path;

			if ( ! file_exists( $full_path ) ) {
				continue;
			}

			$hash = md5_file( $full_path );

			if ( false === $hash ) {
				continue;
			}

			if ( ! isset( $hash_groups[ $hash ] ) ) {
				$hash_groups[ $hash ] = array();
			}

			$hash_groups[ $hash ][] = (int) $row->ID;
		}

		// Filter to only groups with 2+ items.
		$result = array();

		foreach ( $hash_groups as $hash => $ids ) {
			if ( count( $ids ) < 2 ) {
				continue;
			}

			$items = array();
			foreach ( $ids as $id ) {
				$post = get_post( $id );
				if ( ! $post ) {
					continue;
				}
				$items[] = array(
					'id'        => $id,
					'url'       => wp_get_attachment_url( $id ) ?: '',
					'title'     => $post->post_title,
					'thumbnail' => wp_get_attachment_image_url( $id, 'thumbnail' ) ?: '',
				);
			}

			if ( count( $items ) >= 2 ) {
				// Use the first item's filename as the group label.
				$first_url = $items[0]['url'];
				$label     = basename( $first_url );

				$result[] = array(
					'base'  => $label,
					'items' => $items,
				);
			}
		}

		// Add post references for each duplicate attachment.
		$all_ids = array();
		foreach ( $result as $group ) {
			foreach ( $group['items'] as $item ) {
				$all_ids[] = $item['id'];
			}
		}

		if ( ! empty( $all_ids ) ) {
			$post_refs = self::find_attachment_posts( $all_ids );

			foreach ( $result as &$group ) {
				foreach ( $group['items'] as &$item ) {
					$item['post_ids'] = isset( $post_refs[ $item['id'] ] ) ? array_values( $post_refs[ $item['id'] ] ) : array();
				}
			}
			unset( $group, $item );
		}

		return $result;
	}

	/**
	 * Find posts that reference the given attachment IDs.
	 *
	 * Checks post_parent, featured image meta, and wp-image-{ID} class in content.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, int> $attachment_ids Attachment IDs to look up.
	 * @return array<int, array<int, int>> Map of attachment_id => array of post IDs.
	 */
	private static function find_attachment_posts( array $attachment_ids ): array {
		global $wpdb;

		$refs = array();
		foreach ( $attachment_ids as $id ) {
			$refs[ $id ] = array();
		}

		$id_placeholders = implode( ',', array_fill( 0, count( $attachment_ids ), '%d' ) );

		// 1. post_parent — the post this attachment was uploaded to.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic placeholders generated safely via array_fill.
		$parents = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_parent FROM {$wpdb->posts} WHERE ID IN ({$id_placeholders}) AND post_parent > 0",
				...$attachment_ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		foreach ( $parents as $row ) {
			$refs[ (int) $row->ID ][] = (int) $row->post_parent;
		}

		// 2. Featured image references (_thumbnail_id meta).
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Batch lookup for scanner.
		$featured = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value IN ({$id_placeholders})",
				...$attachment_ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		foreach ( $featured as $row ) {
			$att_id  = (int) $row->meta_value;
			$post_id = (int) $row->post_id;
			if ( ! in_array( $post_id, $refs[ $att_id ], true ) ) {
				$refs[ $att_id ][] = $post_id;
			}
		}

		// 3. Content references — search for wp-image-{ID} class in post content.
		$post_types        = Ism_Settings::get_post_types();
		$type_placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

		foreach ( $attachment_ids as $att_id ) {
			$all_args = array_merge( $post_types, array( '%wp-image-' . $att_id . '%' ) );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- On-demand scanner.
			$content_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					WHERE post_type IN ({$type_placeholders})
					AND post_status IN ('publish','draft','pending','private','future')
					AND post_content LIKE %s",
					...$all_args
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

			foreach ( $content_ids as $post_id ) {
				$post_id = (int) $post_id;
				if ( ! in_array( $post_id, $refs[ $att_id ], true ) ) {
					$refs[ $att_id ][] = $post_id;
				}
			}
		}

		return $refs;
	}
}
