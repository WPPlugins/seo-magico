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
		add_action( 'wp_ajax_smg_get_archive_meta', [ $this, 'get_archive_meta' ] );
		add_action( 'wp_ajax_smg_save_archive_meta', [ $this, 'save_archive_meta' ] );
		add_action( 'wp_ajax_smg_generate_archive_from_ui', [ $this, 'generate_archive_from_ui' ] );
		add_action( 'wp_ajax_smg_generate_archive_in_modal', [ $this, 'generate_archive_in_modal' ] );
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
		$context     = isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'metadata';
		$order_by    = isset( $_POST['orderBy'] ) && in_array( wp_unslash( $_POST['orderBy'] ), [ 'title', 'coverage', 'word_count', 'internal_link_count', 'external_link_count' ], true ) ? sanitize_text_field( wp_unslash( $_POST['orderBy'] ) ) : 'title';
		$order       = isset( $_POST['order'] ) && in_array( strtoupper( wp_unslash( $_POST['order'] ) ), [ 'ASC', 'DESC' ], true ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['order'] ) ) ) : 'ASC';

		$items = $this->get_metadata_items( $post_type, $post_status, $search_term, $order_by, $order, $context );

		$total_items = count( $items );
		$total_pages = max( 1, (int) ceil( $total_items / 20 ) );
		$paged       = min( max( 1, $paged ), $total_pages );
		$items       = array_slice( $items, ( $paged - 1 ) * 20, 20 );

		wp_send_json_success( [
			'posts'       => $items,
			'totalPages'  => $total_pages,
			'currentPage' => $paged,
			'totalItems'  => $total_items,
		] );
	}

	private function get_metadata_items( $post_type, $post_status, $search_term, $order_by, $order, $context = 'metadata' ) {
		$items                 = [];
		$is_assistant_context  = 'assistant' === $context;
		$active_post_types     = $is_assistant_context && function_exists( 'smg_get_assistant_allowed_post_types' )
			? smg_get_assistant_allowed_post_types()
			: smg_get_active_post_types();
		$archive_filter_values = [ 'all', 'archives', 'archive_all', 'archive_category', 'archive_post_tag', 'archive_taxonomies', 'archive_authors' ];
		$include_posts         = 'all' === $post_type || in_array( $post_type, $active_post_types, true );
		$include_archives      = ! $is_assistant_context && in_array( $post_type, $archive_filter_values, true );

		if ( $include_posts ) {
			$post_types_to_query = ( 'all' === $post_type ) ? $active_post_types : [ $post_type ];
			$allowed_statuses    = [ 'publish', 'draft', 'pending', 'future', 'private' ];
			if ( 'all' === $post_status ) {
				$post_statuses_to_query = $allowed_statuses;
			} elseif ( in_array( $post_status, $allowed_statuses, true ) ) {
				$post_statuses_to_query = [ $post_status ];
			} else {
				$post_statuses_to_query = $allowed_statuses;
			}

			$posts = get_posts( [
				'post_type'      => $post_types_to_query,
				'posts_per_page' => -1,
				'post_status'    => $post_statuses_to_query,
				's'              => $search_term,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => [ smg_get_noindex_meta_query() ],
			] );

			foreach ( $posts as $post ) {
				$post_edit_link = get_edit_post_link( $post->ID, 'raw' );
				$coverage_score = function_exists( 'smg_get_display_coverage_for_post_id' )
					? smg_get_display_coverage_for_post_id( $post->ID )
					: intval( get_post_meta( $post->ID, '_smg_coverage_score', true ) ?: 0 );
				$items[] = [
					'id'                  => (int) $post->ID,
					'uid'                 => 'post-' . (int) $post->ID,
					'item_type'           => 'post',
					'post_type'           => sanitize_key( $post->post_type ),
					'archive_type'        => '',
					'taxonomy'            => '',
					'title'               => esc_html( get_the_title( $post ) ),
					'link'                => esc_url_raw( $post_edit_link ),
					'edit_url'            => esc_url_raw( $post_edit_link ),
					'coverage'            => $coverage_score,
					'word_count'          => intval( get_post_meta( $post->ID, '_smg_word_count', true ) ?: 0 ),
					'internal_link_count' => intval( get_post_meta( $post->ID, '_smg_internal_link_count', true ) ?: 0 ),
					'external_link_count' => intval( get_post_meta( $post->ID, '_smg_external_link_count', true ) ?: 0 ),
				];
			}
		}

		if ( $include_archives ) {
			$archive_filter = ( 'all' === $post_type ) ? 'archives' : $post_type;
			$items          = array_merge( $items, smg_get_archive_items_for_admin( $archive_filter, $search_term ) );
		}

		usort(
			$items,
			function ( $a, $b ) use ( $order_by, $order ) {
				$a_value = $a[ $order_by ] ?? ( 'coverage' === $order_by ? 0 : '' );
				$b_value = $b[ $order_by ] ?? ( 'coverage' === $order_by ? 0 : '' );

				if ( in_array( $order_by, [ 'coverage', 'word_count', 'internal_link_count', 'external_link_count' ], true ) ) {
					$result = intval( $a_value ) <=> intval( $b_value );
				} else {
					$result = strcasecmp( wp_strip_all_tags( (string) $a_value ), wp_strip_all_tags( (string) $b_value ) );
				}

				return 'DESC' === $order ? -$result : $result;
			}
		);

		return $items;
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
			} elseif ( 'no_content' === $result->get_error_code() ) {
				wp_send_json_success( [
					'status'  => 'needs_content',
					'label'   => __( 'Needs content', 'seo-magico' ),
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

	public function get_archive_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
		}

		$archive_id   = isset( $_POST['archive_id'] ) ? intval( wp_unslash( $_POST['archive_id'] ) ) : 0;
		$archive_type = isset( $_POST['archive_type'] ) ? sanitize_key( wp_unslash( $_POST['archive_type'] ) ) : '';

		if ( ! $archive_id || ! in_array( $archive_type, [ 'term', 'author' ], true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid archive item.', 'seo-magico' ) ] );
		}

		wp_send_json_success( smg_get_metadata_for_archive_item( $archive_id, $archive_type ) );
	}

	public function save_archive_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
		}

		$archive_id   = isset( $_POST['archive_id'] ) ? intval( wp_unslash( $_POST['archive_id'] ) ) : 0;
		$archive_type = isset( $_POST['archive_type'] ) ? sanitize_key( wp_unslash( $_POST['archive_type'] ) ) : '';
		$metadata     = isset( $_POST['metadata'] ) ? wp_unslash( (array) $_POST['metadata'] ) : [];

		if ( ! $archive_id || ! in_array( $archive_type, [ 'term', 'author' ], true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid archive item.', 'seo-magico' ) ] );
		}

		$new_coverage = smg_save_metadata_for_archive_item( $archive_id, $archive_type, $metadata );
		wp_send_json_success( [ 'new_coverage' => $new_coverage ] );
	}

	public function generate_archive_from_ui() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
		}

		$archive_id   = isset( $_POST['archive_id'] ) ? intval( wp_unslash( $_POST['archive_id'] ) ) : 0;
		$archive_type = isset( $_POST['archive_type'] ) ? sanitize_key( wp_unslash( $_POST['archive_type'] ) ) : '';

		if ( ! $archive_id || ! in_array( $archive_type, [ 'term', 'author' ], true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid archive item.', 'seo-magico' ) ] );
		}

		$result = smg_generate_metadata_for_archive_item( $archive_id, $archive_type );
		if ( is_wp_error( $result ) ) {
			if ( 'smg_insufficient_archive_context' === $result->get_error_code() ) {
				wp_send_json_success( [
					'status'  => 'needs_content',
					'label'   => __( 'Needs content', 'seo-magico' ),
					'message' => $result->get_error_message(),
				] );
			}

			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		$new_coverage = smg_save_metadata_for_archive_item( $archive_id, $archive_type, $result );
		smg_increment_generation_count();

		wp_send_json_success( [
			'status'       => 'ok',
			'new_coverage' => $new_coverage,
		] );
	}

	public function generate_archive_in_modal() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
		}

		$archive_id   = isset( $_POST['archive_id'] ) ? intval( wp_unslash( $_POST['archive_id'] ) ) : 0;
		$archive_type = isset( $_POST['archive_type'] ) ? sanitize_key( wp_unslash( $_POST['archive_type'] ) ) : '';
		$field_id     = isset( $_POST['field_id'] ) ? sanitize_key( wp_unslash( $_POST['field_id'] ) ) : 'all';

		if ( ! $archive_id || ! in_array( $archive_type, [ 'term', 'author' ], true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid archive item.', 'seo-magico' ) ] );
		}

		$result = smg_generate_metadata_for_archive_item( $archive_id, $archive_type );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		smg_increment_generation_count();

		if ( 'all' === $field_id ) {
			wp_send_json_success( [ 'metadata' => $result ] );
		}

		if ( isset( $result[ $field_id ] ) ) {
			wp_send_json_success( [ 'new_value' => $result[ $field_id ] ] );
		}

		wp_send_json_error( [ 'message' => __( 'AI did not return the requested field.', 'seo-magico' ) ] );
	}
}

new SMG_Ajax_Posts_Handler();
