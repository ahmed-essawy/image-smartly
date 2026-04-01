<?php
/**
 * Settings page view.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings   = Ism_Settings::get_all();
$post_types = get_post_types( array( 'public' => true ), 'objects' );
$tab        = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab selection does not perform actions.
?>

<div class="wrap ism-settings-wrap">
	<h1>
		<span class="dashicons dashicons-format-image" style="font-size: 28px; margin-right: 8px; vertical-align: middle;"></span>
		<?php esc_html_e( 'Image Smartly', 'image-smartly' ); ?>
	</h1>

	<nav class="nav-tab-wrapper">
		<a href="<?php echo esc_url( admin_url( 'options-general.php?page=image-smartly&tab=settings' ) ); ?>"
		   class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'Settings', 'image-smartly' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'options-general.php?page=image-smartly&tab=bulk' ) ); ?>"
		   class="nav-tab <?php echo 'bulk' === $tab ? 'nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'Bulk', 'image-smartly' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'options-general.php?page=image-smartly&tab=log' ) ); ?>"
		   class="nav-tab <?php echo 'log' === $tab ? 'nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'Log', 'image-smartly' ); ?>
		</a>
	</nav>

	<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only check. ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( 'Settings saved.', 'image-smartly' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( 'settings' === $tab ) : ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ism_save_settings" />
			<?php wp_nonce_field( 'ism_save_settings', 'ism_settings_nonce' ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Post Types', 'image-smartly' ); ?></th>
					<td>
						<?php foreach ( $post_types as $pt ) : ?>
							<label style="display:block; margin-bottom: 4px;">
								<input type="checkbox"
									name="ism_post_types[]"
									value="<?php echo esc_attr( $pt->name ); ?>"
									<?php checked( in_array( $pt->name, (array) $settings['post_types'], true ) ); ?> />
								<?php echo esc_html( $pt->labels->singular_name ); ?>
							</label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Which post types should Image Smartly work on.', 'image-smartly' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Auto-Metadata', 'image-smartly' ); ?></th>
					<td>
						<fieldset>
							<label>
								<input type="checkbox" name="ism_auto_alt" value="1" <?php checked( $settings['auto_alt'] ); ?> />
								<?php esc_html_e( 'Alt text = Post title', 'image-smartly' ); ?>
							</label><br />
							<label>
								<input type="checkbox" name="ism_auto_caption" value="1" <?php checked( $settings['auto_caption'] ); ?> />
								<?php esc_html_e( 'Caption = Post title', 'image-smartly' ); ?>
							</label><br />
							<label>
								<input type="checkbox" name="ism_auto_description" value="1" <?php checked( $settings['auto_description'] ); ?> />
								<?php esc_html_e( 'Description = Post excerpt', 'image-smartly' ); ?>
							</label><br />
							<label>
								<input type="checkbox" name="ism_auto_filename" value="1" <?php checked( $settings['auto_filename'] ); ?> />
								<?php esc_html_e( 'Filename = Post slug', 'image-smartly' ); ?>
							</label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Automatically set image metadata based on the parent post.', 'image-smartly' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="ism_max_file_size"><?php esc_html_e( 'Max File Size (MB)', 'image-smartly' ); ?></label>
					</th>
					<td>
						<input type="number" id="ism_max_file_size" name="ism_max_file_size"
							value="<?php echo (int) $settings['max_file_size']; ?>"
							min="1" max="50" step="1" class="small-text" />
						<p class="description"><?php esc_html_e( 'Maximum file size for downloaded images.', 'image-smartly' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="ism_default_format"><?php esc_html_e( 'Default Format', 'image-smartly' ); ?></label>
					</th>
					<td>
						<select id="ism_default_format" name="ism_default_format">
							<option value="original" <?php selected( $settings['default_format'], 'original' ); ?>>
								<?php esc_html_e( 'Keep Original', 'image-smartly' ); ?>
							</option>
							<option value="jpg" <?php selected( $settings['default_format'], 'jpg' ); ?>>JPEG</option>
							<option value="png" <?php selected( $settings['default_format'], 'png' ); ?>>PNG</option>
							<option value="webp" <?php selected( $settings['default_format'], 'webp' ); ?>>WebP</option>
						</select>
						<p class="description"><?php esc_html_e( 'Fallback format when the original format cannot be detected.', 'image-smartly' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="ism_cdn_whitelist"><?php esc_html_e( 'CDN Whitelist', 'image-smartly' ); ?></label>
					</th>
					<td>
						<textarea id="ism_cdn_whitelist" name="ism_cdn_whitelist" rows="4" class="large-text code"
							placeholder="cdn.example.com&#10;images.example.com"><?php echo esc_textarea( implode( "\n", (array) $settings['cdn_whitelist'] ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One domain per line. Images from these domains will not be flagged as external.', 'image-smartly' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Behavior', 'image-smartly' ); ?></th>
					<td>
						<fieldset>
							<label>
								<input type="checkbox" name="ism_notify_on_publish" value="1" <?php checked( $settings['notify_on_publish'] ); ?> />
								<?php esc_html_e( 'Show notice about external images when publishing', 'image-smartly' ); ?>
							</label><br />
							<label>
								<input type="checkbox" name="ism_log_uploads" value="1" <?php checked( $settings['log_uploads'] ); ?> />
								<?php esc_html_e( 'Log all image uploads', 'image-smartly' ); ?>
							</label>
						</fieldset>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>

	<?php elseif ( 'bulk' === $tab ) : ?>

		<div class="ism-bulk-section">
			<nav class="ism-bulk-nav">
				<a href="#" class="ism-bulk-tab ism-bulk-tab-active" data-panel="external-images">
					<span class="dashicons dashicons-images-alt2"></span>
					<?php esc_html_e( 'External Images', 'image-smartly' ); ?>
				</a>
				<a href="#" class="ism-bulk-tab" data-panel="duplicates">
					<span class="dashicons dashicons-controls-repeat"></span>
					<?php esc_html_e( 'Duplicates', 'image-smartly' ); ?>
				</a>
			</nav>

			<!-- External Images Panel -->
			<div id="ism-panel-external-images" class="ism-bulk-panel ism-bulk-panel-active">
				<div class="ism-panel-header">
					<div class="ism-panel-header-text">
						<h2><?php esc_html_e( 'External Images', 'image-smartly' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Scan your site for external images in post content and self-host them.', 'image-smartly' ); ?></p>
					</div>
					<button type="button" class="button button-primary button-hero" id="ism-generate-report">
						<span class="dashicons dashicons-search"></span>
						<?php esc_html_e( 'Scan', 'image-smartly' ); ?>
					</button>
				</div>

				<div id="ism-report-results" class="ism-report-results" style="display:none;">
					<div class="ism-report-cards">
						<div class="ism-report-card">
							<span class="dashicons dashicons-admin-post ism-card-icon"></span>
							<span class="ism-card-number" id="ism-report-posts">0</span>
							<span class="ism-card-label"><?php esc_html_e( 'Posts with External Images', 'image-smartly' ); ?></span>
						</div>
						<div class="ism-report-card">
							<span class="dashicons dashicons-format-image ism-card-icon"></span>
							<span class="ism-card-number" id="ism-report-images">0</span>
							<span class="ism-card-label"><?php esc_html_e( 'Total External Images', 'image-smartly' ); ?></span>
						</div>
					</div>

					<h3><?php esc_html_e( 'By Domain', 'image-smartly' ); ?></h3>
					<table class="widefat striped" id="ism-report-domains">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Domain', 'image-smartly' ); ?></th>
								<th><?php esc_html_e( 'Images', 'image-smartly' ); ?></th>
								<th><?php esc_html_e( 'Action', 'image-smartly' ); ?></th>
								<th><?php esc_html_e( 'Errors', 'image-smartly' ); ?></th>
							</tr>
						</thead>
						<tbody></tbody>
					</table>
				</div>
			</div>

			<!-- Duplicates Panel -->
			<div id="ism-panel-duplicates" class="ism-bulk-panel">
				<div class="ism-panel-header">
					<div class="ism-panel-header-text">
						<h2><?php esc_html_e( 'Duplicate Images', 'image-smartly' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Scan your media library for duplicate images. Merge keeps one copy and replaces all references in posts.', 'image-smartly' ); ?></p>
					</div>
					<button type="button" class="button button-primary button-hero" id="ism-find-duplicates">
						<span class="dashicons dashicons-search"></span>
						<?php esc_html_e( 'Scan', 'image-smartly' ); ?>
					</button>
				</div>

				<div id="ism-duplicates-results" style="display:none;">
					<div class="ism-dup-toolbar">
						<label class="ism-dup-select-all-label">
							<input type="checkbox" id="ism-dup-select-all" />
							<?php esc_html_e( 'Select All', 'image-smartly' ); ?>
						</label>
						<span class="ism-dup-toolbar-spacer"></span>
						<span class="ism-duplicates-summary">
							<?php
							printf(
								/* translators: %s: number of duplicate groups placeholder */
								esc_html__( 'Found %s duplicate groups.', 'image-smartly' ),
								'<strong id="ism-duplicates-count">0</strong>'
							);
							?>
						</span>
						<button type="button" class="button button-primary" id="ism-fix-selected" disabled>
							<?php esc_html_e( 'Fix All', 'image-smartly' ); ?>
						</button>
					</div>
					<div id="ism-duplicates-list"></div>
				</div>
			</div>
		</div>

	<?php elseif ( 'log' === $tab ) : ?>

		<div class="ism-log-section">
			<h2><?php esc_html_e( 'Upload Log', 'image-smartly' ); ?></h2>

			<?php
			$log = Ism_Log::get_log( 50 );

			if ( empty( $log ) ) :
				?>
				<p><?php esc_html_e( 'No uploads logged yet.', 'image-smartly' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Date', 'image-smartly' ); ?></th>
							<th><?php esc_html_e( 'Source', 'image-smartly' ); ?></th>
							<th><?php esc_html_e( 'Post', 'image-smartly' ); ?></th>
							<th><?php esc_html_e( 'Attachment', 'image-smartly' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $log as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( $entry['timestamp'] ?? '' ); ?></td>
								<td>
									<?php
									if ( 'clipboard' === ( $entry['source'] ?? '' ) ) {
										esc_html_e( 'Clipboard', 'image-smartly' );
									} else {
										echo esc_html( wp_parse_url( $entry['source'] ?? '', PHP_URL_HOST ) ?: $entry['source'] ?? '' );
									}
									?>
								</td>
								<td>
									<?php
									$log_post = get_post( $entry['post_id'] ?? 0 );
									if ( $log_post ) {
										printf(
											'<a href="%s">%s</a>',
											esc_url( get_edit_post_link( $log_post->ID ) ?? '' ),
											esc_html( $log_post->post_title )
										);
									} else {
										echo '—';
									}
									?>
								</td>
								<td>
									<?php
									if ( ! empty( $entry['attachment_id'] ) && get_post( $entry['attachment_id'] ) ) {
										printf(
											'<a href="%s">#%d</a>',
											esc_url( get_edit_post_link( $entry['attachment_id'] ) ?? '' ),
											(int) $entry['attachment_id']
										);
									} else {
										echo '—';
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

	<?php endif; ?>
</div>
