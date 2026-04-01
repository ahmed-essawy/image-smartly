<?php
/**
 * Admin page — settings and reports.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the admin settings page and handles settings form submissions.
 *
 * @since 1.0.0
 */
class Ism_Admin {

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_ism_save_settings', array( $this, 'handle_save_settings' ) );

		// Plugin row meta & info popup.
		add_filter( 'plugin_row_meta', array( $this, 'add_row_meta' ), 10, 2 );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 10, 3 );

		// External image notification on publish.
		add_action( 'transition_post_status', array( $this, 'notify_on_publish' ), 10, 3 );

		// Posts list column.
		$settings   = Ism_Settings::get_all();
		$post_types = (array) ( $settings['post_types'] ?? array( 'post', 'page' ) );

		foreach ( $post_types as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_column' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
		}

		// "Without Featured Image" filter dropdown on posts list.
		add_action( 'restrict_manage_posts', array( $this, 'add_featured_image_filter' ), 10, 2 );
		add_action( 'pre_get_posts', array( $this, 'filter_posts_without_featured_image' ) );
	}

	/**
	 * Register the settings page under Settings menu.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_options_page(
			__( 'Image Smartly', 'image-smartly' ),
			__( 'Image Smartly', 'image-smartly' ),
			'manage_options',
			'image-smartly',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin assets only on the plugin settings page.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook The current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		if ( 'settings_page_image-smartly' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'ism-admin-style',
			ISM_PLUGIN_URL . 'assets/ism-admin.css',
			array(),
			filemtime( ISM_PLUGIN_DIR . 'assets/ism-admin.css' )
		);

		wp_enqueue_script(
			'ism-admin-script',
			ISM_PLUGIN_URL . 'assets/ism-admin.js',
			array(),
			filemtime( ISM_PLUGIN_DIR . 'assets/ism-admin.js' ),
			true
		);

		wp_localize_script(
			'ism-admin-script',
			'ismAdmin',
			array(
				'ajax_url'   => admin_url( 'admin-ajax.php' ),
				'rest_url'   => rest_url( Ism_Rest::NAMESPACE_V1 ),
				'edit_url'   => admin_url( 'post.php?post=%d&action=edit' ),
				'nonce'      => wp_create_nonce( 'ism_ajax' ),
				'rest_nonce' => wp_create_nonce( 'wp_rest' ),
				'strings'    => array(
					'scanning'        => __( 'Scanning...', 'image-smartly' ),
					'scan_complete'   => __( 'Scan complete.', 'image-smartly' ),
					'self_hosting'    => __( 'Self-hosting images...', 'image-smartly' ),
					'self_host'       => __( 'Self-Host', 'image-smartly' ),
					'replaced'        => __( 'replaced', 'image-smartly' ),
					'failed'          => __( 'failed', 'image-smartly' ),
					'complete'        => __( 'Complete!', 'image-smartly' ),
					'error'           => __( 'An error occurred.', 'image-smartly' ),
					'confirm_delete'  => __( 'Are you sure? This cannot be undone.', 'image-smartly' ),
					'no_duplicates'   => __( 'No duplicate images found.', 'image-smartly' ),
					'keep'            => __( 'Keep', 'image-smartly' ),
					'merge_delete'    => __( 'Merge & Delete', 'image-smartly' ),
					'merge_fix'       => __( 'Merge & Fix', 'image-smartly' ),
					'fix_all'         => __( 'Fix All', 'image-smartly' ),
					'fix_selected'    => __( 'Fix Selected', 'image-smartly' ),
					'fixing'          => __( 'Fixing...', 'image-smartly' ),
					'fixed'           => __( 'Fixed!', 'image-smartly' ),
					'merging'         => __( 'Merging...', 'image-smartly' ),
					'merged'          => __( 'Merged!', 'image-smartly' ),
					'confirm_merge'   => __( 'Merge and delete this duplicate? This cannot be undone.', 'image-smartly' ),
					'confirm_fix_all' => __( 'Merge all selected duplicate groups? This cannot be undone.', 'image-smartly' ),
					'image_url'       => __( 'Image URL', 'image-smartly' ),
					'posts'           => __( 'Posts', 'image-smartly' ),
				),
			)
		);
	}

	/**
	 * Render the admin settings page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'image-smartly' ) );
		}

		include ISM_PLUGIN_DIR . 'admin/views/settings-page.php';
	}

	/**
	 * Handle settings form submission.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'image-smartly' ) );
		}

		check_admin_referer( 'ism_save_settings', 'ism_settings_nonce' );

		$input = array();

		$input['post_types'] = isset( $_POST['ism_post_types'] ) && is_array( $_POST['ism_post_types'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['ism_post_types'] ) )
			: array();

		$input['auto_alt']          = ! empty( $_POST['ism_auto_alt'] );
		$input['auto_caption']      = ! empty( $_POST['ism_auto_caption'] );
		$input['auto_description']  = ! empty( $_POST['ism_auto_description'] );
		$input['auto_filename']     = ! empty( $_POST['ism_auto_filename'] );
		$input['notify_on_publish'] = ! empty( $_POST['ism_notify_on_publish'] );
		$input['log_uploads']       = ! empty( $_POST['ism_log_uploads'] );

		$input['max_file_size']   = isset( $_POST['ism_max_file_size'] )
			? absint( wp_unslash( $_POST['ism_max_file_size'] ) )
			: 10;

		$input['default_format'] = isset( $_POST['ism_default_format'] )
			? sanitize_key( wp_unslash( $_POST['ism_default_format'] ) )
			: 'original';

		$cdn_raw = isset( $_POST['ism_cdn_whitelist'] )
			? sanitize_textarea_field( wp_unslash( $_POST['ism_cdn_whitelist'] ) )
			: '';

		$input['cdn_whitelist'] = array_filter( array_map( 'trim', explode( "\n", $cdn_raw ) ) );

		Ism_Settings::save( $input );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'image-smartly',
					'updated' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Notify the user about external images when publishing a post.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $new_status The new post status.
	 * @param string   $old_status The old post status.
	 * @param \WP_Post $post       The post object.
	 * @return void
	 */
	public function notify_on_publish( string $new_status, string $old_status, \WP_Post $post ): void {
		$settings = Ism_Settings::get_all();

		if ( empty( $settings['notify_on_publish'] ) ) {
			return;
		}

		if ( 'publish' !== $new_status ) {
			return;
		}

		$post_types = (array) ( $settings['post_types'] ?? array( 'post', 'page' ) );

		if ( ! in_array( $post->post_type, $post_types, true ) ) {
			return;
		}

		$images = Ism_Scanner::scan_post( $post->ID );

		if ( ! empty( $images ) ) {
			set_transient(
				'ism_external_notice_' . $post->ID,
				count( $images ),
				60
			);
		}
	}

	/**
	 * Add external images column to posts list table.
	 *
	 * @since 1.0.0
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_column( array $columns ): array {
		$columns['ism_external'] = '<span class="dashicons dashicons-format-image" title="' . esc_attr__( 'External Images', 'image-smartly' ) . '"></span>';
		return $columns;
	}

	/**
	 * Render the "Featured Image" filter dropdown on the posts list table.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type The current post type slug.
	 * @param string $which     The location of the extra table nav markup: 'top' or 'bottom'.
	 * @return void
	 */
	public function add_featured_image_filter( string $post_type, string $which ): void {
		if ( 'top' !== $which ) {
			return;
		}

		$settings      = Ism_Settings::get_all();
		$allowed_types = (array) ( $settings['post_types'] ?? array( 'post', 'page' ) );

		if ( ! in_array( $post_type, $allowed_types, true ) ) {
			return;
		}

		if ( ! post_type_supports( $post_type, 'thumbnail' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter selection.
		$current = isset( $_GET['ism_featured'] ) ? sanitize_key( $_GET['ism_featured'] ) : '';
		?>
		<select name="ism_featured">
			<option value=""><?php esc_html_e( 'All (Featured Image)', 'image-smartly' ); ?></option>
			<option value="without" <?php selected( $current, 'without' ); ?>><?php esc_html_e( 'Without Featured Image', 'image-smartly' ); ?></option>
			<option value="with" <?php selected( $current, 'with' ); ?>><?php esc_html_e( 'With Featured Image', 'image-smartly' ); ?></option>
		</select>
		<?php
	}

	/**
	 * Modify the posts query to filter by featured image presence.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Query $query The current query.
	 * @return void
	 */
	public function filter_posts_without_featured_image( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter on admin list.
		$filter = isset( $_GET['ism_featured'] ) ? sanitize_key( $_GET['ism_featured'] ) : '';

		if ( empty( $filter ) ) {
			return;
		}

		$meta_query = (array) $query->get( 'meta_query' );

		if ( 'without' === $filter ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => '_thumbnail_id',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_thumbnail_id',
					'value'   => '',
					'compare' => '=',
				),
			);
		} elseif ( 'with' === $filter ) {
			$meta_query[] = array(
				'key'     => '_thumbnail_id',
				'value'   => '',
				'compare' => '!=',
			);
		}

		$query->set( 'meta_query', $meta_query );
	}

	/**
	 * Render the external images column content.
	 *
	 * @since 1.0.0
	 *
	 * @param string $column  The column name.
	 * @param int    $post_id The post ID.
	 * @return void
	 */
	public function render_column( string $column, int $post_id ): void {
		if ( 'ism_external' !== $column ) {
			return;
		}

		$images = Ism_Scanner::scan_post( $post_id );
		$count  = count( $images );

		if ( $count > 0 ) {
			printf(
				'<span class="ism-external-badge" title="%s">%d</span>',
				esc_attr(
					sprintf(
						/* translators: %d: number of external images */
						_n( '%d external image', '%d external images', $count, 'image-smartly' ),
						$count
					)
				),
				(int) $count
			);
		}
	}

	/**
	 * Add "View Details" and "Donate" links to the plugin row meta.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, string> $meta Plugin row meta.
	 * @param string             $file Plugin basename being displayed.
	 * @return array<int, string> Modified row meta.
	 */
	public function add_row_meta( array $meta, string $file ): array {
		if ( ISM_PLUGIN_BASENAME !== $file ) {
			return $meta;
		}

		$meta[] = sprintf(
			'<a href="%s" class="thickbox open-plugin-details-modal" aria-label="%s">%s</a>',
			esc_url(
				admin_url( 'plugin-install.php?tab=plugin-information&plugin=image-smartly&TB_iframe=true&width=600&height=550' )
			),
			esc_attr__( 'More information about Image Smartly', 'image-smartly' ),
			esc_html__( 'View Details', 'image-smartly' )
		);

		$meta[] = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( 'https://www.paypal.com/paypalme/ahmessawy/10USD' ),
			esc_html__( 'Donate', 'image-smartly' )
		);

		return $meta;
	}

	/**
	 * Supply plugin information for the "View Details" thickbox popup.
	 *
	 * @since 1.0.0
	 *
	 * @param false|object|array<string, mixed> $result The result object or array. Default false.
	 * @param string                            $action The type of information being requested.
	 * @param object                            $args   Plugin API arguments.
	 * @return false|object The plugin information object or false for other plugins.
	 */
	public function plugin_info( $result, string $action, object $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( ! isset( $args->slug ) || 'image-smartly' !== $args->slug ) {
			return $result;
		}

		$info = (object) array(
			'name'            => 'Image Smartly',
			'slug'            => 'image-smartly',
			'version'         => ISM_VERSION,
			'author'          => '<a href="https://minicad.io">Ahmed Essawy</a>',
			'author_profile'  => 'https://minicad.io',
			'homepage'        => 'https://github.com/ahmed-essawy/image-smartly',
			'donate_link'     => 'https://www.paypal.com/paypalme/ahmessawy/10USD',
			'requires'        => '6.3',
			'tested'          => '7.0',
			'requires_php'    => '7.4',
			'downloaded'      => 0,
			'last_updated'    => gmdate( 'Y-m-d' ),
			'sections'        => array(
				'description'  => '<p>' . esc_html__( 'Image Smartly is a comprehensive image management plugin for WordPress. Self-host external images, use external URLs as featured images, paste from clipboard, batch process content images, and manage your media library smarter.', 'image-smartly' ) . '</p>'
					. '<h4>' . esc_html__( 'Key Features', 'image-smartly' ) . '</h4>'
					. '<ul>'
					. '<li>' . esc_html__( 'External URL as featured image with one-click self-hosting.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Paste images from clipboard directly as featured image.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Batch self-host all external images in post content.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Media modal tabs: upload from URL and paste from clipboard.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Auto-metadata: alt, caption, description, and filename from post data.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Media library filters for unused and broken media files.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Replace existing media attachments in-place.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'External image report with per-domain breakdown.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Full security validation: SSRF protection, MIME checks, size limits.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Developer hooks, upload logging, and dry-run mode.', 'image-smartly' ) . '</li>'
					. '</ul>',
				'installation' => '<h4>' . esc_html__( 'Installation from within WordPress', 'image-smartly' ) . '</h4>'
					. '<ol>'
					. '<li>' . esc_html__( 'Visit Plugins > Add New.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Search for Image Smartly.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Install and activate the Image Smartly plugin.', 'image-smartly' ) . '</li>'
					. '</ol>'
					. '<h4>' . esc_html__( 'Manual installation', 'image-smartly' ) . '</h4>'
					. '<ol>'
					. '<li>' . esc_html__( 'Upload the entire image-smartly folder to the /wp-content/plugins/ directory.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Visit Plugins.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Activate the Image Smartly plugin.', 'image-smartly' ) . '</li>'
					. '</ol>',
				'screenshots'  => '<ol>'
					. '<li><img src="' . esc_url( ISM_PLUGIN_URL . 'assets/images/screenshot-1.jpg' ) . '" alt="' . esc_attr__( 'Gutenberg sidebar', 'image-smartly' ) . '"><p>' . esc_html__( 'Gutenberg sidebar — external image URL input, clipboard paste zone, and content image scanner.', 'image-smartly' ) . '</p></li>'
					. '<li><img src="' . esc_url( ISM_PLUGIN_URL . 'assets/images/screenshot-2.jpg' ) . '" alt="' . esc_attr__( 'Bulk external images', 'image-smartly' ) . '"><p>' . esc_html__( 'Bulk tab — scan for external images across your site, grouped by domain with one-click self-host.', 'image-smartly' ) . '</p></li>'
					. '<li><img src="' . esc_url( ISM_PLUGIN_URL . 'assets/images/screenshot-3.jpg' ) . '" alt="' . esc_attr__( 'Duplicate images', 'image-smartly' ) . '"><p>' . esc_html__( 'Bulk tab — find and merge duplicate images with Keep selection and Fix All batch processing.', 'image-smartly' ) . '</p></li>'
					. '<li><img src="' . esc_url( ISM_PLUGIN_URL . 'assets/images/screenshot-4.jpg' ) . '" alt="' . esc_attr__( 'Upload log', 'image-smartly' ) . '"><p>' . esc_html__( 'Upload log — track every self-hosted image with source domain, post link, and attachment ID.', 'image-smartly' ) . '</p></li>'
					. '</ol>',
				'changelog'    => '<h4>v1.0.0</h4>'
					. '<h5>' . esc_html__( 'External URL as Featured Image', 'image-smartly' ) . '</h5>'
					. '<ul>'
					. '<li>' . esc_html__( 'Use any external image URL as a featured image without downloading.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'External image preview in the editor sidebar (Gutenberg + Classic Editor).', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'One-click self-host to download and set as local featured image.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Replace existing featured image from URL.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Full has_post_thumbnail() and the_post_thumbnail() theme compatibility.', 'image-smartly' ) . '</li>'
					. '</ul>'
					. '<h5>' . esc_html__( 'Self-Host External Images', 'image-smartly' ) . '</h5>'
					. '<ul>'
					. '<li>' . esc_html__( 'Download and replace external images in post content with local copies.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Batch process all external images in a single post.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Bulk self-host across multiple posts from the settings page.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Self-host all images from a specific domain in one click.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Duplicate detection — skip images already downloaded.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'URL deduplication — replaces all references across posts when self-hosting.', 'image-smartly' ) . '</li>'
					. '</ul>'
					. '<h5>' . esc_html__( 'Clipboard Paste Upload', 'image-smartly' ) . '</h5>'
					. '<ul>'
					. '<li>' . esc_html__( 'Paste images directly from clipboard (Ctrl+V) as featured image.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Paste zone in the Gutenberg sidebar and Classic Editor metabox.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Paste-to-upload on the Upload New Media page (works like drag-and-drop).', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Auto-generates SEO metadata (alt, caption, description) from post context.', 'image-smartly' ) . '</li>'
					. '</ul>'
					. '<h5>' . esc_html__( 'Media Modal Extensions', 'image-smartly' ) . '</h5>'
					. '<ul>'
					. '<li>' . esc_html__( 'From URL tab — enter an external URL to download and insert into the editor.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Paste Image tab — paste from clipboard directly in the media modal.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Works everywhere the WordPress media modal appears.', 'image-smartly' ) . '</li>'
					. '</ul>'
					. '<h5>' . esc_html__( 'Content Images Toolbar (Classic Editor)', 'image-smartly' ) . '</h5>'
					. '<ul>'
					. '<li>' . esc_html__( 'Self-Host Images toolbar button above the editor.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Badge showing count of external images detected in the post content.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Scan Only dry-run mode — preview what would be downloaded before committing.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Domain-grouped report of all external images found.', 'image-smartly' ) . '</li>'
					. '</ul>'
					. '<h5>' . esc_html__( 'Auto SEO Metadata', 'image-smartly' ) . '</h5>'
					. '<ul>'
					. '<li>' . esc_html__( 'Auto-set alt text from post title on upload.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Auto-set caption from post title.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Auto-set description from post excerpt.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Smart filename generation from post slug.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'SEO score indicator (green/yellow/red) per attachment in media library.', 'image-smartly' ) . '</li>'
					. '</ul>'
					. '<h5>' . esc_html__( 'Media Library Enhancements', 'image-smartly' ) . '</h5>'
					. '<ul>'
					. '<li>' . esc_html__( 'Replace button — swap an attachment file from a new URL.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'SEO score dot shown in attachment details sidebar.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Source URL field showing original download source.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Find duplicate images using content hash (MD5) — merge and replace references.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Find unused media — attachments not referenced in any content.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Find broken media — attachments whose files are missing from disk.', 'image-smartly' ) . '</li>'
					. '</ul>'
					. '<h5>' . esc_html__( 'Bulk Processing (Settings Page)', 'image-smartly' ) . '</h5>'
					. '<ul>'
					. '<li>' . esc_html__( 'External Images sub-tab — full-site scan grouped by domain with one-click self-host.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Duplicates sub-tab — find and merge duplicate images with Keep radio and Fix All batch.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Upload Log tab — logs every upload operation with source, post, and attachment links.', 'image-smartly' ) . '</li>'
					. '</ul>'
					. '<h5>' . esc_html__( 'Developer Features', 'image-smartly' ) . '</h5>'
					. '<ul>'
					. '<li>' . esc_html__( 'Filters: ism_before_download, ism_after_upload, ism_metadata, ism_filename.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'REST API: image-smartly/v1 namespace with scan, upload, and settings endpoints.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'AJAX + REST dual endpoints for all operations.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( '20-step security validation pipeline (SSRF, MIME, injection scan).', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'WordPress Coding Standards compliant.', 'image-smartly' ) . '</li>'
					. '<li>' . esc_html__( 'Configurable post types in settings.', 'image-smartly' ) . '</li>'
					. '</ul>',
			),
			'banners'         => array(
				'low'  => ISM_PLUGIN_URL . 'assets/images/banner-772x250.png',
				'high' => ISM_PLUGIN_URL . 'assets/images/banner-1544x500.png',
			),
		);

		return $info;
	}
}
