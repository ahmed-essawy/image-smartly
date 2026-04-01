<?php
/**
 * Media library enhancements — replace, unused filter, broken filter, SEO score.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enhances the WordPress media library with replace button, filter controls,
 * and SEO score indicators.
 *
 * @since 1.0.0
 */
class Ism_Media_Library {

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_replacement_field' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_seo_score_field' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_source_url_field' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_duplicates_field' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_media_library_assets' ) );
	}

	/**
	 * Add a "Replace" field to attachment edit screens.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $form_fields Existing form fields.
	 * @param \WP_Post $post        The attachment post object.
	 * @return array Modified form fields.
	 */
	public function add_replacement_field( array $form_fields, \WP_Post $post ): array {
		if ( 0 !== strpos( $post->post_mime_type, 'image/' ) ) {
			return $form_fields;
		}

		$form_fields['ism_replace'] = array(
			'label' => __( 'Replace Image', 'image-smartly' ),
			'input' => 'html',
			'html'  => sprintf(
				'<input type="url" id="ism-replace-url-%1$d" class="ism-replace-url" placeholder="%2$s" style="width:70%%;margin-right:5px;" />'
				. '<button type="button" class="button ism-replace-btn" data-attachment-id="%1$d">%3$s</button>'
				. '<span class="ism-replace-status" id="ism-replace-status-%1$d"></span>',
				(int) $post->ID,
				esc_attr__( 'Enter new image URL...', 'image-smartly' ),
				esc_html__( 'Replace', 'image-smartly' )
			),
			'helps' => __( 'Replace this image with one from a URL. The old file will be deleted.', 'image-smartly' ),
		);

		return $form_fields;
	}

	/**
	 * Add an SEO score indicator to attachment edit screens.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $form_fields Existing form fields.
	 * @param \WP_Post $post        The attachment post object.
	 * @return array Modified form fields.
	 */
	public function add_seo_score_field( array $form_fields, \WP_Post $post ): array {
		if ( 0 !== strpos( $post->post_mime_type, 'image/' ) ) {
			return $form_fields;
		}

		$score = Ism_Scanner::get_seo_score( $post->ID );

		$colors = array(
			'green'  => '#46b450',
			'yellow' => '#ffb900',
			'red'    => '#dc3232',
		);

		$color = $colors[ $score['score'] ] ?? '#dc3232';

		$parts = array();
		if ( $score['alt'] ) {
			$parts[] = '&#10003; ' . __( 'Alt', 'image-smartly' );
		} else {
			$parts[] = '&#10007; ' . __( 'Alt', 'image-smartly' );
		}
		if ( $score['caption'] ) {
			$parts[] = '&#10003; ' . __( 'Caption', 'image-smartly' );
		} else {
			$parts[] = '&#10007; ' . __( 'Caption', 'image-smartly' );
		}
		if ( $score['description'] ) {
			$parts[] = '&#10003; ' . __( 'Description', 'image-smartly' );
		} else {
			$parts[] = '&#10007; ' . __( 'Description', 'image-smartly' );
		}

		$form_fields['ism_seo_score'] = array(
			'label' => __( 'SEO Score', 'image-smartly' ),
			'input' => 'html',
			'html'  => sprintf(
				'<span class="ism-seo-dot" style="display:inline-block;width:12px;height:12px;border-radius:50%%;background:%s;margin-right:8px;vertical-align:middle;"></span><span style="vertical-align:middle;">%s</span>',
				esc_attr( $color ),
				wp_kses( implode( ' &middot; ', $parts ), array() )
			),
		);

		return $form_fields;
	}

	/**
	 * Add the source URL field if the image was uploaded via Image Smartly.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $form_fields Existing form fields.
	 * @param \WP_Post $post        The attachment post object.
	 * @return array Modified form fields.
	 */
	public function add_source_url_field( array $form_fields, \WP_Post $post ): array {
		$source_url = get_post_meta( $post->ID, '_ism_source_url', true );

		if ( empty( $source_url ) ) {
			return $form_fields;
		}

		$display = 'clipboard' === $source_url
			? esc_html__( 'Clipboard paste', 'image-smartly' )
			: sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( $source_url ), esc_html( $source_url ) );

		$form_fields['ism_source'] = array(
			'label' => __( 'Source', 'image-smartly' ),
			'input' => 'html',
			'html'  => '<span class="ism-source-url">' . $display . '</span>',
			'helps' => __( 'Originally uploaded via Image Smartly.', 'image-smartly' ),
		);

		return $form_fields;
	}

	/**
	 * Add a "Duplicates" field when the attachment has duplicate images.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $form_fields Existing form fields.
	 * @param \WP_Post $post        The attachment post object.
	 * @return array Modified form fields.
	 */
	public function add_duplicates_field( array $form_fields, \WP_Post $post ): array {
		if ( 0 !== strpos( $post->post_mime_type, 'image/' ) ) {
			return $form_fields;
		}

		$duplicates = Ism_Scanner::find_duplicates( $post->ID );

		if ( empty( $duplicates ) ) {
			return $form_fields;
		}

		$html = '<div class="ism-duplicates-list" data-keep-id="' . (int) $post->ID . '">';

		foreach ( $duplicates as $dup ) {
			$thumb = wp_get_attachment_image_url( $dup['id'], 'thumbnail' );
			$html .= sprintf(
				'<div class="ism-duplicate-item" data-delete-id="%1$d">'
				. '<img src="%2$s" alt="%3$s" class="ism-duplicate-thumb" width="40" height="40" />'
				. '<span class="ism-duplicate-info">#%1$d — %3$s</span>'
				. '<button type="button" class="button button-small ism-merge-btn" data-keep-id="%4$d" data-delete-id="%1$d">%5$s</button>'
				. '<span class="ism-merge-status"></span>'
				. '</div>',
				(int) $dup['id'],
				esc_url( $thumb ? $thumb : '' ),
				esc_attr( $dup['title'] ),
				(int) $post->ID,
				esc_html__( 'Merge & Delete', 'image-smartly' )
			);
		}

		$html .= '</div>';

		$form_fields['ism_duplicates'] = array(
			'label' => __( 'Duplicates', 'image-smartly' ),
			'input' => 'html',
			'html'  => $html,
			'helps' => __( 'Merge deletes the duplicate file and replaces its URL in all posts with this image.', 'image-smartly' ),
		);

		return $form_fields;
	}

	/**
	 * Enqueue assets on the media library page.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook The current admin page hook.
	 * @return void
	 */
	public function enqueue_media_library_assets( string $hook ): void {
		if ( 'upload.php' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'ism-admin-style',
			ISM_PLUGIN_URL . 'assets/ism-admin.css',
			array(),
			filemtime( ISM_PLUGIN_DIR . 'assets/ism-admin.css' )
		);

		wp_enqueue_script(
			'ism-media-library',
			ISM_PLUGIN_URL . 'assets/ism-admin.js',
			array(),
			filemtime( ISM_PLUGIN_DIR . 'assets/ism-admin.js' ),
			true
		);

		wp_localize_script(
			'ism-media-library',
			'ismMediaLib',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'ism_ajax' ),
				'strings'  => array(
					'filterUnused'    => __( 'Unused Media', 'image-smartly' ),
					'filterBroken'    => __( 'Broken Media', 'image-smartly' ),
					'scanning'        => __( 'Scanning...', 'image-smartly' ),
					'replacing'       => __( 'Replacing...', 'image-smartly' ),
					'replaced'        => __( 'Replaced!', 'image-smartly' ),
					'merging'         => __( 'Merging...', 'image-smartly' ),
					'merged'          => __( 'Merged!', 'image-smartly' ),
					'confirm_merge'   => __( 'Merge and delete this duplicate? This cannot be undone.', 'image-smartly' ),
					'error'           => __( 'Error', 'image-smartly' ),
				),
			)
		);
	}
}
