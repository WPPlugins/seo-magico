<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class SMG_Ajax_Media_Handler {

	public function __construct() {
		add_action( 'wp_ajax_smg_get_media', [ $this, 'get_media' ] );
		add_action( 'wp_ajax_smg_generate_image_seo', [ $this, 'generate_image_seo' ] );
		add_action( 'wp_ajax_smg_get_image_meta', [ $this, 'get_image_meta' ] );
		add_action( 'wp_ajax_smg_save_image_meta', [ $this, 'save_image_meta' ] );
		add_action( 'wp_ajax_smg_generate_image_fields_for_modal', [ $this, 'generate_image_fields_for_modal' ] );
		add_action( 'wp_ajax_smg_generate_single_image_field', [ $this, 'generate_single_image_field' ] );
	}


	/**
	 * AJAX handler to get a paginated and sortable list of media items.
	 */
	public function get_media() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'You do not have permission to perform this action.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
		}

		$paged           = isset( $_POST['paged'] ) ? intval( wp_unslash( $_POST['paged'] ) ) : 1;
		$order_by        = isset( $_POST['orderBy'] ) && in_array( wp_unslash( $_POST['orderBy'] ), [ 'title', 'coverage' ], true ) ? sanitize_key( wp_unslash( $_POST['orderBy'] ) ) : 'coverage';
		$order_unslashed = isset( $_POST['order'] ) ? wp_unslash( $_POST['order'] ) : 'ASC';
		$order           = in_array( strtoupper( $order_unslashed ), [ 'ASC', 'DESC' ], true ) ? strtoupper( $order_unslashed ) : 'ASC';
		$search_term     = isset( $_POST['search_term'] ) ? sanitize_text_field( wp_unslash( $_POST['search_term'] ) ) : '';

		$query_images_args = [
			'post_type'      => 'attachment',
			'post_mime_type' => smg_get_raster_image_mime_types(),
			'post_status'    => 'inherit',
			'posts_per_page' => 20,
			'paged'          => $paged,
		];

		if ( ! empty( $search_term ) ) {
			$query_images_args['s'] = $search_term;
		}

		if ( 'coverage' === $order_by ) {
			$query_images_args['orderby'] = 'meta_value_num';
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$query_images_args['meta_key'] = '_smg_coverage_score';
			$query_images_args['order']    = $order;
		} else {
			$query_images_args['orderby'] = 'title'; // WordPress busca en título por defecto con 's'
			$query_images_args['order']   = $order;
		}

		$query_images = new WP_Query( $query_images_args );
		$data         = [];

		if ( $query_images->have_posts() ) {
			while ( $query_images->have_posts() ) {
				$query_images->the_post();
				$attachment_id = get_the_ID();

				$path = get_attached_file( $attachment_id );
				if ( ! $path || ! file_exists( $path ) ) {
					continue; // Skip if file is missing
				}

				$score  = get_post_meta( $attachment_id, '_smg_coverage_score', true );
				$data[] = [
					'id'             => $attachment_id,
					'title'          => get_the_title(),
					'thumbnail_html' => wp_get_attachment_image( $attachment_id, 'thumbnail', false, [ 'class' => 'smg-media-table-thumbnail' ] ),
					'filename'       => basename( $path ),
					'coverage'       => ( '' !== $score ) ? intval( $score ) : 0,
				];
			}
		}
		wp_reset_postdata();

		wp_send_json_success(
			[
				'images'      => $data,
				'totalPages'  => $query_images->max_num_pages,
				'currentPage' => $paged,
				'totalItems'  => $query_images->found_posts,
			]
		);
	}

	/**
	 * AJAX handler to generate all SEO fields for an image.
	 */
	public function generate_image_seo() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$attachment_id = isset( $_POST['attachment_id'] ) ? intval( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid attachment ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}

		$fields           = [ 'title', 'alt_text', 'caption', 'description' ];
		$attachment_post  = get_post( $attachment_id );
		$current_metadata = [
			'title'       => $attachment_post instanceof WP_Post ? $attachment_post->post_title : '',
			'alt_text'    => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'caption'     => $attachment_post instanceof WP_Post ? $attachment_post->post_excerpt : '',
			'description' => $attachment_post instanceof WP_Post ? $attachment_post->post_content : '',
		];
		$current_metadata = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_metadata, $fields ) : $current_metadata;

		$generation_mode = 'regenerate';
		foreach ( $fields as $field ) {
			if ( '' === trim( (string) ( $current_metadata[ $field ] ?? '' ) ) ) {
				$generation_mode = 'generate';
				break;
			}
		}

		$result = smg_generate_metadata_for_image(
			$attachment_id,
			[
				'generation_mode'  => $generation_mode,
				'current_metadata' => $current_metadata,
			]
		);

		if ( is_wp_error( $result ) ) {
			if ( 'rate_limit_exceeded' === $result->get_error_code() ) {
				$result = new WP_Error( 'provider_rate_limited', $result->get_error_message(), [ 'status' => 429, 'retryable' => true, 'retry_after' => 60 ] );
			}
			smg_send_ajax_error( $result );
		} else {
			$same_suggestion = 'regenerate' === $generation_mode && function_exists( 'smg_metadata_values_are_same' ) && smg_metadata_values_are_same( $result, $current_metadata, $fields );
			$new_coverage    = smg_save_metadata_for_image_id( $attachment_id, $result );
			smg_increment_generation_count();
			wp_send_json_success(
				[
					'status'           => 'ok',
					'message'          => $same_suggestion ? __( 'The AI returned the same suggestion. You can try again or edit the fields manually.', 'seo-magico' ) : __( 'Image metadata generated successfully.', 'seo-magico' ),
					'title'            => $result['title'],
					'new_coverage'     => $new_coverage,
					'generation_mode'  => $generation_mode,
					'same_suggestion' => $same_suggestion,
				]
			);
		}
	}

	/**
	 * AJAX handler to get all metadata for a single image (for the modal).
	 */
	public function get_image_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$attachment_id = isset( $_POST['attachment_id'] ) ? intval( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid attachment ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$attachment_post = get_post( $attachment_id );
		$thumbnail_url   = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
		$metadata        = [
			'title'         => $attachment_post->post_title,
			'alt_text'      => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'caption'       => $attachment_post->post_excerpt,
			'description'   => $attachment_post->post_content,
			'thumbnail_url' => $thumbnail_url,
		];
		wp_send_json_success( $metadata );
	}

	/**
	 * AJAX handler to save all metadata for a single image (from the modal).
	 */
	public function save_image_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$attachment_id = isset( $_POST['attachment_id'] ) ? intval( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid attachment ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$metadata     = isset( $_POST['metadata'] ) ? wp_unslash( (array) $_POST['metadata'] ) : [];
		$new_coverage = smg_save_metadata_for_image_id( $attachment_id, $metadata );
		$new_title    = get_the_title( $attachment_id );
		wp_send_json_success(
			[
				'new_coverage' => $new_coverage,
				'new_title'    => $new_title,
			]
		);
	}

	/**
	 * AJAX handler to generate all fields for an image within the modal.
	 */
	public function generate_image_fields_for_modal() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$attachment_id = isset( $_POST['attachment_id'] ) ? intval( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid attachment ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$fields          = [ 'title', 'alt_text', 'caption', 'description' ];
		$generation_mode = isset( $_POST['generation_mode'] ) ? sanitize_key( wp_unslash( $_POST['generation_mode'] ) ) : 'generate';
		$generation_mode = 'regenerate' === $generation_mode ? 'regenerate' : 'generate';
		$current_meta    = isset( $_POST['current_metadata'] ) ? wp_unslash( (array) $_POST['current_metadata'] ) : [];
		$current_meta    = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_meta, $fields ) : [];

		$result = smg_generate_metadata_for_image(
			$attachment_id,
			[
				'generation_mode'  => $generation_mode,
				'current_metadata' => $current_meta,
			]
		);
		if ( is_wp_error( $result ) ) {
			smg_send_ajax_error( $result );
		} else {
			smg_increment_generation_count();
			$same_suggestion = 'regenerate' === $generation_mode && function_exists( 'smg_metadata_values_are_same' ) && smg_metadata_values_are_same( $result, $current_meta, $fields );
			wp_send_json_success( array_merge( $result, [
				'generation_mode'  => $generation_mode,
				'same_suggestion' => $same_suggestion,
				'message'         => $same_suggestion ? __( 'The AI returned the same suggestion. You can try again or edit the fields manually.', 'seo-magico' ) : '',
			] ) );
		}
	}

	/**
	 * AJAX handler to generate a single field for an image within the modal.
	 */
	public function generate_single_image_field() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$attachment_id = isset( $_POST['attachment_id'] ) ? intval( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		$field_id      = isset( $_POST['field_id'] ) ? sanitize_key( wp_unslash( $_POST['field_id'] ) ) : '';
		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) || empty( $field_id ) ) {
			smg_send_ajax_error( new WP_Error( 'invalid_request', __( 'Insufficient data or permissions denied.', 'seo-magico' ), [ 'status' => 400 ] ) );
		}
		$generated_data = smg_generate_metadata_for_image( $attachment_id );
		if ( is_wp_error( $generated_data ) ) {
			smg_send_ajax_error( $generated_data );
		} else {
			if ( isset( $generated_data[ $field_id ] ) ) {
				smg_increment_generation_count();
				wp_send_json_success( [ 'new_value' => $generated_data[ $field_id ] ] );
			} else {
				smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'The requested field is invalid.', 'seo-magico' ), [ 'status' => 400 ] ) );
			}
		}
	}
}

new SMG_Ajax_Media_Handler();