<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class SMG_Ajax_Posts_Handler {

	public function __construct() {
		add_action( 'wp_ajax_smg_get_posts', [ $this, 'get_posts' ] );
		add_action( 'wp_ajax_smg_get_post_meta', [ $this, 'get_post_meta' ] );
		add_action( 'wp_ajax_smg_save_post_meta', [ $this, 'save_post_meta' ] );
		add_action( 'wp_ajax_smg_generate_from_ui', [ $this, 'generate_from_ui' ] );
		add_action( 'wp_ajax_smg_generate_in_modal', [ $this, 'generate_in_modal' ] );
	}

	public function get_posts() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission.', 'seo-magico' ) ] );
		}

		$paged       = isset( $_POST['paged'] ) ? intval( wp_unslash( $_POST['paged'] ) ) : 1;
		$search_term = isset( $_POST['search_term'] ) ? sanitize_text_field( wp_unslash( $_POST['search_term'] ) ) : '';
		$post_type   = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'all';
		$post_status = isset( $_POST['post_status'] ) ? sanitize_key( wp_unslash( $_POST['post_status'] ) ) : 'all';
		$order_by    = isset( $_POST['orderBy'] ) && in_array( wp_unslash( $_POST['orderBy'] ), [ 'title', 'coverage', 'word_count', 'internal_link_count', 'external_link_count' ], true ) ? sanitize_text_field( wp_unslash( $_POST['orderBy'] ) ) : 'title';
		$order       = isset( $_POST['order'] ) && in_array( strtoupper( wp_unslash( $_POST['order'] ) ), [ 'ASC', 'DESC' ], true ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['order'] ) ) ) : 'ASC';

		$post_types_to_query = ( 'all' === $post_type ) ? smg_get_active_post_types() : [ $post_type ];

		$allowed_statuses = [ 'publish', 'draft', 'pending', 'future', 'private' ];
		if ( 'all' === $post_status ) {
			$post_statuses_to_query = $allowed_statuses;
		} elseif ( in_array( $post_status, $allowed_statuses, true ) ) {
			$post_statuses_to_query = [ $post_status ];
		} else {
			$post_statuses_to_query = $allowed_statuses;
		}

		$query_args = [
			'post_type'      => $post_types_to_query,
			'posts_per_page' => 20,
			'post_status'    => $post_statuses_to_query,
			'paged'          => $paged,
			's'              => $search_term,
			'order'          => $order,
		];

		$base_meta_query = [
			'relation' => 'AND',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			smg_get_noindex_meta_query(),
		];

		if ( in_array( $order_by, [ 'coverage', 'word_count', 'internal_link_count', 'external_link_count' ], true ) ) {
			$query_args['orderby'] = 'meta_value_num';

			$meta_key = '_smg_coverage_score'; // Default
			switch ( $order_by ) {
				case 'word_count':
					$meta_key = '_smg_word_count';
					break;
				case 'internal_link_count':
					$meta_key = '_smg_internal_link_count';
					break;
				case 'external_link_count':
					$meta_key = '_smg_external_link_count';
					break;
			}
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$query_args['meta_key'] = $meta_key;

			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$query_args['meta_query'] = $base_meta_query;

		} else { // 'title'
			$query_args['orderby'] = 'title';
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$query_args['meta_query'] = $base_meta_query;
		}

		$posts_query = new WP_Query( $query_args );
		$data        = [];

		if ( $posts_query->have_posts() ) {
			foreach ( $posts_query->posts as $post ) {
				$data[] = [
					'id'                  => $post->ID,
					'title'               => esc_html( get_the_title( $post ) ),
					'link'                => get_edit_post_link( $post->ID ),
					'coverage'            => intval( get_post_meta( $post->ID, '_smg_coverage_score', true ) ?: 0 ),
					'word_count'          => intval( get_post_meta( $post->ID, '_smg_word_count', true ) ?: 0 ),
					'internal_link_count' => intval( get_post_meta( $post->ID, '_smg_internal_link_count', true ) ?: 0 ),
					'external_link_count' => intval( get_post_meta( $post->ID, '_smg_external_link_count', true ) ?: 0 ),
				];
			}
		}

		wp_send_json_success( [
			'posts'       => $data,
			'totalPages'  => $posts_query->max_num_pages,
			'currentPage' => $paged,
			'totalItems'  => $posts_query->found_posts,
		] );
	}

	public function get_post_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied or invalid ID.', 'seo-magico' ) ] );
		}
		wp_send_json_success( smg_get_metadata_for_post_id( $post_id ) );
	}

	public function save_post_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied or invalid ID.', 'seo-magico' ) ] );
		}
		$metadata = isset( $_POST['metadata'] ) ? wp_unslash( (array) $_POST['metadata'] ) : [];
		smg_save_metadata_for_post_id( $post_id, $metadata );
		$new_coverage = smg_calculate_coverage_for_post_id( $post_id );
		wp_send_json_success( [ 'new_coverage' => $new_coverage ] );
	}

	public function generate_from_ui() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied or invalid ID.', 'seo-magico' ) ] );
		}

		$result = smg_generate_metadata_for_post( $post_id );

		if ( is_wp_error( $result ) ) {
			if ( 'rate_limit_exceeded' === $result->get_error_code() ) {
				wp_send_json_success( [
					'status'  => 'rate_limited',
					'message' => $result->get_error_message(),
				] );
			} else {
				wp_send_json_error( [ 'message' => $result->get_error_message() ] );
			}
		} else {
			smg_save_metadata_for_post_id( $post_id, $result );
			$new_coverage = smg_calculate_coverage_for_post_id( $post_id );
			smg_increment_generation_count();
			wp_send_json_success( [
				'status'       => 'ok',
				'new_coverage' => $new_coverage,
			] );
		}
	}

	public function generate_in_modal() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id  = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		$field_id = isset( $_POST['field_id'] ) ? sanitize_key( wp_unslash( $_POST['field_id'] ) ) : 'all';

		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied or invalid ID.', 'seo-magico' ) ] );
		}

		// 1. Generar con IA (Usamos la función optimizada que hicimos antes)
		// Nota: smg_generate_metadata_for_post ignora el 2do argumento si no lo usa, pero es seguro.
		$ai_result = smg_generate_metadata_for_post( $post_id );

		if ( is_wp_error( $ai_result ) ) {
			wp_send_json_error( [ 'message' => $ai_result->get_error_message() ] );
			return;
		}

		smg_increment_generation_count();

		// 2. LÓGICA SEGURA (Tipo Multimedia)
		// No guardamos nada en la base de datos todavía. Solo devolvemos datos al navegador.

		if ( 'all' === $field_id ) {
			// Si es "Generar Todo", devolvemos el paquete completo
			wp_send_json_success( [ 'metadata' => $ai_result ] );
		} else {
			// Si es UN SOLO CAMPO, devolvemos 'new_value'
			// Esto le indica al JS que solo debe actualizar ese input específico
			if ( isset( $ai_result[ $field_id ] ) ) {
				wp_send_json_success( [ 'new_value' => $ai_result[ $field_id ] ] );
			} else {
				wp_send_json_error( [ 'message' => __( 'AI did not return the requested field.', 'seo-magico' ) ] );
			}
		}
	}
}

new SMG_Ajax_Posts_Handler();