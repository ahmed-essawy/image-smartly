<?php
/**
 * Content images — editor toolbar button for self-hosting external images.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the "Self-Host Images" button above the editor area.
 *
 * @since 1.0.0
 */
class Ism_Content_Images {

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		// Classic editor: add toolbar above editor.
		add_action( 'edit_form_after_title', array( $this, 'render_classic_toolbar' ) );
	}

	/**
	 * Render the self-host toolbar above the Classic Editor content area.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post The current post object.
	 * @return void
	 */
	public function render_classic_toolbar( \WP_Post $post ): void {
		$screen = get_current_screen();

		if ( null === $screen || $screen->is_block_editor() ) {
			return;
		}

		$settings   = Ism_Settings::get_all();
		$post_types = (array) ( $settings['post_types'] ?? array( 'post', 'page' ) );

		if ( ! in_array( $post->post_type, $post_types, true ) ) {
			return;
		}

		$images = Ism_Scanner::scan_post( $post->ID );
		$count  = count( $images );

		?>
		<div id="ism-content-toolbar" class="ism-content-toolbar">
			<button type="button" class="button ism-self-host-content-btn" data-post-id="<?php echo (int) $post->ID; ?>">
				<span class="dashicons dashicons-cloud-upload"></span>
				<?php esc_html_e( 'Self-Host Images', 'image-smartly' ); ?>
				<?php if ( $count > 0 ) : ?>
					<span class="ism-badge"><?php echo (int) $count; ?></span>
				<?php endif; ?>
			</button>
			<button type="button" class="button ism-dry-run-btn" data-post-id="<?php echo (int) $post->ID; ?>">
				<span class="dashicons dashicons-search"></span>
				<?php esc_html_e( 'Scan Only', 'image-smartly' ); ?>
			</button>
			<span class="ism-toolbar-status"></span>
		</div>
		<?php
	}
}
