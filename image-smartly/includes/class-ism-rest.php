<?php
/**
 * REST API endpoints for Image Smartly.
 *
 * @package ImageSmartly
 * @since   1.0.0
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers REST API routes for image operations.
 *
 * @since 1.0.0
 */
class Ism_Rest {

	/**
	 * REST namespace.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const NAMESPACE_V1 = 'image-smartly/v1';

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST API routes.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE_V1,
			'/scan/(?P<post_id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'scan_post' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'args'                => array(
					'post_id' => array(
						'required'          => true,
						'validate_callback' => static function ( $value ) {
							return is_numeric( $value ) && (int) $value > 0;
						},
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/self-host',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'self_host' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
				'args'                => array(
					'url'     => array(
						'required'          => true,
						'sanitize_callback' => 'esc_url_raw',
					),
					'post_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'index'   => array(
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/upload-clipboard',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'upload_clipboard' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
				'args'                => array(
					'data'         => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'mime'         => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_mime_type',
					),
					'post_id'      => array(
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'index'        => array(
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'set_featured' => array(
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/set-external-thumbnail',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_external_thumbnail' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'args'                => array(
					'url'       => array(
						'required'          => true,
						'sanitize_callback' => 'esc_url_raw',
					),
					'post_id'   => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'self_host' => array(
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/self-host-content',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'self_host_content' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
				'args'                => array(
					'post_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/revert',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'revert_image' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
				'args'                => array(
					'attachment_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'original_url'  => array(
						'required'          => true,
						'sanitize_callback' => 'esc_url_raw',
					),
					'post_id'       => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/report',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_report' ),
				'permission_callback' => array( $this, 'check_manage_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_manage_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => array( $this, 'check_manage_permission' ),
				),
			)
		);
	}

	/**
	 * Scan a post for external images.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response The response.
	 */
	public function scan_post( \WP_REST_Request $request ): \WP_REST_Response {
		$post_id = (int) $request->get_param( 'post_id' );
		$images  = Ism_Scanner::scan_post( $post_id );

		return rest_ensure_response(
			array(
				'post_id' => $post_id,
				'count'   => count( $images ),
				'images'  => $images,
			)
		);
	}

	/**
	 * Batch self-host all external images in post content.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response The response.
	 */
	public function self_host_content( \WP_REST_Request $request ): \WP_REST_Response {
		$post_id = (int) $request->get_param( 'post_id' );
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return rest_ensure_response(
				new \WP_Error( 'not_found', __( 'Post not found.', 'image-smartly' ), array( 'status' => 404 ) )
			);
		}

		$images = Ism_Scanner::scan_post( $post_id );

		if ( empty( $images ) ) {
			return rest_ensure_response(
				array(
					'message'   => __( 'No external images found in content.', 'image-smartly' ),
					'succeeded' => 0,
					'failed'    => 0,
					'results'   => array(),
				)
			);
		}

		$content   = $post->post_content;
		$succeeded = 0;
		$failed    = 0;
		$results   = array();

		foreach ( $images as $index => $image ) {
			$attachment_id = Ism_Uploader::download_from_url( $image['url'], $post_id, $index + 1 );

			if ( is_wp_error( $attachment_id ) ) {
				++$failed;
				$results[] = array(
					'url'     => $image['url'],
					'status'  => 'failed',
					'message' => $attachment_id->get_error_message(),
				);
				continue;
			}

			$new_url = wp_get_attachment_url( $attachment_id );

			if ( $new_url ) {
				$content = Ism_Scanner::replace_url_in_content( $content, $image['url'], $new_url );
				++$succeeded;
				$results[] = array(
					'url'     => $image['url'],
					'status'  => 'success',
					'new_url' => $new_url,
				);
			}
		}

		if ( $succeeded > 0 ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $content,
				)
			);
		}

		return rest_ensure_response(
			array(
				'message'   => sprintf(
					/* translators: 1: number succeeded, 2: number failed */
					__( '%1$d images uploaded, %2$d failed.', 'image-smartly' ),
					$succeeded,
					$failed
				),
				'succeeded' => $succeeded,
				'failed'    => $failed,
				'results'   => $results,
			)
		);
	}

	/**
	 * Self-host an external image.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response|\WP_Error The response.
	 */
	public function self_host( \WP_REST_Request $request ) {
		$url     = $request->get_param( 'url' );
		$post_id = (int) $request->get_param( 'post_id' );
		$index   = (int) $request->get_param( 'index' );

		$attachment_id = Ism_Uploader::download_from_url( $url, $post_id, $index );

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		$new_url = wp_get_attachment_url( $attachment_id );

		return rest_ensure_response(
			array(
				'attachment_id' => $attachment_id,
				'url'           => $new_url,
				'thumbnail'     => wp_get_attachment_image_url( $attachment_id, 'thumbnail' ),
			)
		);
	}

	/**
	 * Upload a clipboard image.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response|\WP_Error The response.
	 */
	public function upload_clipboard( \WP_REST_Request $request ) {
		$data         = $request->get_param( 'data' );
		$mime         = $request->get_param( 'mime' );
		$post_id      = (int) $request->get_param( 'post_id' );
		$index        = (int) $request->get_param( 'index' );
		$set_featured = (bool) $request->get_param( 'set_featured' );

		$attachment_id = Ism_Uploader::upload_from_blob( $data, $mime, $post_id, $index );

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		if ( $set_featured && $post_id > 0 ) {
			set_post_thumbnail( $post_id, $attachment_id );
			delete_post_meta( $post_id, Ism_Meta::EXTERNAL_THUMB_KEY );
		}

		return rest_ensure_response(
			array(
				'message'       => __( 'Pasted image saved and set as featured.', 'image-smartly' ),
				'attachment_id' => $attachment_id,
				'url'           => wp_get_attachment_url( $attachment_id ),
				'thumbnail'     => wp_get_attachment_image_url( $attachment_id, 'thumbnail' ),
			)
		);
	}

	/**
	 * Set an external thumbnail URL for a post, optionally self-hosting it.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response|\WP_Error The response.
	 */
	public function set_external_thumbnail( \WP_REST_Request $request ) {
		$url       = $request->get_param( 'url' );
		$post_id   = (int) $request->get_param( 'post_id' );
		$self_host = (bool) $request->get_param( 'self_host' );

		if ( $self_host ) {
			$attachment_id = Ism_Uploader::download_from_url( $url, $post_id, 0 );

			if ( is_wp_error( $attachment_id ) ) {
				return $attachment_id;
			}

			set_post_thumbnail( $post_id, $attachment_id );
			update_post_meta( $post_id, Ism_Meta::ORIGINAL_URL_KEY, esc_url_raw( $url ) );
			delete_post_meta( $post_id, Ism_Meta::EXTERNAL_THUMB_KEY );

			return rest_ensure_response(
				array(
					'message'       => __( 'Featured image self-hosted successfully!', 'image-smartly' ),
					'post_id'       => $post_id,
					'attachment_id' => $attachment_id,
					'url'           => wp_get_attachment_url( $attachment_id ),
					'thumbnail'     => wp_get_attachment_image_url( $attachment_id, 'post-thumbnail' ),
				)
			);
		}

		update_post_meta( $post_id, Ism_Meta::EXTERNAL_THUMB_KEY, esc_url_raw( $url ) );

		return rest_ensure_response(
			array(
				'message' => __( 'External featured image set.', 'image-smartly' ),
				'post_id' => $post_id,
				'url'     => $url,
			)
		);
	}

	/**
	 * Get the external images report.
	 *
	 * @since 1.0.0
	 *
	 * @return \WP_REST_Response The response.
	 */
	public function get_report(): \WP_REST_Response {
		$report = Ism_Scanner::generate_report();
		return rest_ensure_response( $report );
	}

	/**
	 * Get plugin settings.
	 *
	 * @since 1.0.0
	 *
	 * @return \WP_REST_Response The response.
	 */
	public function get_settings(): \WP_REST_Response {
		return rest_ensure_response( Ism_Settings::get_all() );
	}

	/**
	 * Save plugin settings.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response The response.
	 */
	public function save_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params();
		Ism_Settings::save( $params );

		return rest_ensure_response(
			array(
				'saved'    => true,
				'settings' => Ism_Settings::get_all(),
			)
		);
	}

	/**
	 * Revert a self-hosted image: delete attachment and restore the original external URL.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response|\WP_Error The response.
	 */
	public function revert_image( \WP_REST_Request $request ) {
		$attachment_id = (int) $request->get_param( 'attachment_id' );
		$original_url  = $request->get_param( 'original_url' );
		$post_id       = (int) $request->get_param( 'post_id' );

		$attachment = get_post( $attachment_id );

		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			return new \WP_Error(
				'ism_invalid_attachment',
				__( 'Attachment not found.', 'image-smartly' ),
				array( 'status' => 404 )
			);
		}

		$hosted_url = wp_get_attachment_url( $attachment_id );

		// Delete the attachment from media library.
		wp_delete_attachment( $attachment_id, true );

		return rest_ensure_response(
			array(
				'message'      => __( 'Image reverted to external URL.', 'image-smartly' ),
				'original_url' => $original_url,
				'deleted_url'  => $hosted_url,
			)
		);
	}

	/**
	 * Permission callback — user can edit posts.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if authorized.
	 */
	public function check_edit_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Permission callback — user can upload files.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if authorized.
	 */
	public function check_upload_permission(): bool {
		return current_user_can( 'upload_files' );
	}

	/**
	 * Permission callback — user can manage options.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if authorized.
	 */
	public function check_manage_permission(): bool {
		return current_user_can( 'manage_options' );
	}
}
