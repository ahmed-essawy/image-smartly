<?php
/**
 * Featured image panel — Classic Editor enhancement.
 *
 * @package ImageSmartly
 * @since   1.0.0
 *
 * @var string $external_url External thumbnail URL.
 * @var int    $post_id      The post ID.
 * @var int    $thumbnail_id The thumbnail attachment ID.
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="ism-featured-panel" data-post-id="<?php echo (int) $post_id; ?>">

	<?php if ( ! empty( $external_url ) ) : ?>
		<div class="ism-external-preview">
			<p class="ism-external-label">
				<span class="dashicons dashicons-admin-links"></span>
				<?php esc_html_e( 'External image:', 'image-smartly' ); ?>
			</p>
			<img src="<?php echo esc_url( $external_url ); ?>" alt="" class="ism-external-thumb" />
			<p class="ism-external-url-display"><?php echo esc_html( $external_url ); ?></p>
			<button type="button" class="button button-primary ism-self-host-featured-btn" data-post-id="<?php echo (int) $post_id; ?>">
				<span class="dashicons dashicons-cloud-upload"></span>
				<?php esc_html_e( 'Self-Host', 'image-smartly' ); ?>
			</button>
		</div>
	<?php endif; ?>

	<div class="ism-featured-actions">
		<div class="ism-url-input-row">
			<input type="url"
				id="ism-external-url-input"
				class="ism-external-url-input"
				placeholder="<?php esc_attr_e( 'Enter external image URL...', 'image-smartly' ); ?>"
				value="<?php echo esc_attr( $external_url ); ?>" />
			<button type="button" class="button ism-set-external-btn" data-post-id="<?php echo (int) $post_id; ?>">
				<?php esc_html_e( 'Set', 'image-smartly' ); ?>
			</button>
		</div>

		<div class="ism-paste-zone" id="ism-paste-zone" tabindex="0">
			<span class="dashicons dashicons-clipboard"></span>
			<span class="ism-paste-text">
				<?php esc_html_e( 'Drop image URL here or paste screenshot (Ctrl+V)', 'image-smartly' ); ?>
			</span>
		</div>

		<span class="ism-featured-status"></span>
	</div>

	<?php if ( ! empty( $thumbnail_id ) && $thumbnail_id > 0 ) : ?>
		<div class="ism-replace-featured">
			<button type="button" class="button ism-replace-featured-btn" data-post-id="<?php echo (int) $post_id; ?>">
				<span class="dashicons dashicons-update"></span>
				<?php esc_html_e( 'Replace', 'image-smartly' ); ?>
			</button>
		</div>
	<?php endif; ?>
</div>
