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

	private function require_metadata_provider() {
		if ( smg_get_metadata_provider() ) {
			return;
		}

		$message = __( 'Warning: More than one active SEO plugin detected. It is recommended to use only one to avoid conflicts.', 'seo-magico' ) . ' ' . __( 'Choose the SEO plugin where the data will be saved. Only active plugins are selectable.', 'seo-magico' );

		smg_send_ajax_error( new WP_Error( 'seo_integration_required', $message, [ 'status' => 409 ] ) );
	}

	public function get_posts() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission.', 'seo-magico' ) ], 403 );
		}

		$paged       = isset( $_POST['paged'] ) ? max( 1, intval( wp_unslash( $_POST['paged'] ) ) ) : 1;
		$search_term = isset( $_POST['search_term'] ) ? sanitize_text_field( wp_unslash( $_POST['search_term'] ) ) : '';
		$post_type   = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'all';
		$post_status = isset( $_POST['post_status'] ) ? sanitize_key( wp_unslash( $_POST['post_status'] ) ) : 'all';
		$context     = isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'metadata';
		$order_by    = isset( $_POST['orderBy'] ) && in_array( wp_unslash( $_POST['orderBy'] ), [ 'title', 'coverage', 'word_count', 'internal_link_count', 'external_link_count' ], true ) ? sanitize_key( wp_unslash( $_POST['orderBy'] ) ) : 'title';
		$order       = isset( $_POST['order'] ) && in_array( strtoupper( wp_unslash( $_POST['order'] ) ), [ 'ASC', 'DESC' ], true ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['order'] ) ) ) : 'ASC';

		$page = $this->get_metadata_page( $post_type, $post_status, $search_term, $order_by, $order, $context, $paged, 20 );

		wp_send_json_success(
			[
				'posts'       => $page['items'],
				'totalPages'  => $page['total_pages'],
				'currentPage' => $page['current_page'],
				'totalItems'  => $page['total_items'],
			]
		);
	}

	private function get_metadata_page( $post_type, $post_status, $search_term, $order_by, $order, $context, $paged, $per_page ) {
		$is_assistant_context  = 'assistant' === $context;
		$active_post_types     = $is_assistant_context && function_exists( 'smg_get_assistant_allowed_post_types' )
			? smg_get_assistant_allowed_post_types()
			: smg_get_active_post_types();
		$active_post_types     = array_values( array_filter( array_map( 'sanitize_key', (array) $active_post_types ), 'post_type_exists' ) );
		$archive_filter_values = [ 'all', 'archives', 'archive_all', 'archive_category', 'archive_post_tag', 'archive_taxonomies', 'archive_authors' ];
		$include_posts         = 'all' === $post_type || in_array( $post_type, $active_post_types, true );
		$include_archives      = ! $is_assistant_context && 'linking' !== $context && in_array( $post_type, $archive_filter_values, true );
		$archive_items         = [];

		if ( $include_archives ) {
			$archive_filter = ( 'all' === $post_type ) ? 'archives' : $post_type;
			$archive_items  = smg_get_archive_items_for_admin( $archive_filter, $search_term );
			$this->sort_items( $archive_items, $order_by, $order );
		}

		if ( ! $include_posts ) {
			$total_items = count( $archive_items );
			$total_pages = max( 1, (int) ceil( $total_items / $per_page ) );
			$paged       = min( max( 1, $paged ), $total_pages );
			return [
				'items'        => array_slice( $archive_items, ( $paged - 1 ) * $per_page, $per_page ),
				'total_items'  => $total_items,
				'total_pages'  => $total_pages,
				'current_page' => $paged,
			];
		}

		$post_types_to_query = ( 'all' === $post_type ) ? $active_post_types : [ $post_type ];
		$allowed_statuses    = [ 'publish', 'draft', 'pending', 'future', 'private' ];
		$post_statuses       = 'all' === $post_status ? $allowed_statuses : ( in_array( $post_status, $allowed_statuses, true ) ? [ $post_status ] : $allowed_statuses );
		$numeric_meta_keys   = [
			'coverage'            => '_smg_coverage_score',
			'word_count'          => '_smg_word_count',
			'internal_link_count' => '_smg_internal_link_count',
			'external_link_count' => '_smg_external_link_count',
		];

		$post_offset = ( $paged - 1 ) * $per_page;
		$query_args = [
			'post_type'           => $post_types_to_query,
			'post_status'         => $post_statuses,
			'posts_per_page'      => $per_page,
			'paged'               => $include_archives ? 1 : $paged,
			's'                   => $search_term,
			'order'               => $order,
			'orderby'             => 'title' === $order_by ? 'title' : 'ID',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'          => [ smg_get_noindex_meta_query() ],
		];

		if ( $include_archives ) {
			$query_args['offset'] = $post_offset;
		}

		$clauses_filter = null;
		if ( isset( $numeric_meta_keys[ $order_by ] ) ) {
			$meta_key = $numeric_meta_keys[ $order_by ];
			$clauses_filter = static function( $clauses, $query ) use ( $meta_key, $order ) {
				global $wpdb;
				if ( ! $query->get( 'smg_admin_metadata_query' ) ) {
					return $clauses;
				}
				$alias = 'smg_order_meta';
				$clauses['join'] .= $wpdb->prepare(
					" LEFT JOIN {$wpdb->postmeta} AS {$alias} ON ({$wpdb->posts}.ID = {$alias}.post_id AND {$alias}.meta_key = %s)",
					$meta_key
				);
				$clauses['groupby'] = "{$wpdb->posts}.ID";
				$direction          = 'DESC' === $order ? 'DESC' : 'ASC';
				$clauses['orderby'] = "COALESCE(CAST({$alias}.meta_value AS SIGNED), 0) {$direction}, {$wpdb->posts}.post_title ASC";
				return $clauses;
			};
			$query_args['smg_admin_metadata_query'] = 1;
			add_filter( 'posts_clauses', $clauses_filter, 10, 2 );
		}

		$prioritize_incomplete_all = $include_archives
			&& 'all' === $post_type
			&& 'coverage' === $order_by
			&& 'ASC' === $order;

		if ( $prioritize_incomplete_all ) {
			$incomplete_archives = [];
			$complete_archives   = [];

			foreach ( $archive_items as $archive_item ) {
				if ( intval( $archive_item['coverage'] ?? 0 ) < 100 ) {
					$incomplete_archives[] = $archive_item;
				} else {
					$complete_archives[] = $archive_item;
				}
			}

			// Count matching posts without loading the full catalog. The final page is
			// assembled as: incomplete archives, posts ordered by coverage, complete archives.
			// This keeps every item needing attention ahead of fully completed items while
			// preserving database pagination for large post/product catalogs.
			$count_args                   = $query_args;
			$count_args['posts_per_page'] = 1;
			$count_args['paged']          = 1;
			$count_args['offset']         = 0;
			$count_args['no_found_rows']  = false;

			if ( $clauses_filter ) {
				add_filter( 'posts_clauses', $clauses_filter, 10, 2 );
			}
			$count_query = new WP_Query( $count_args );
			if ( $clauses_filter ) {
				remove_filter( 'posts_clauses', $clauses_filter, 10 );
			}

			$post_count  = (int) $count_query->found_posts;
			$total_items = count( $incomplete_archives ) + $post_count + count( $complete_archives );
			$total_pages = max( 1, (int) ceil( $total_items / $per_page ) );
			$paged       = min( max( 1, $paged ), $total_pages );
			$cursor      = ( $paged - 1 ) * $per_page;
			$remaining   = $per_page;
			$items       = [];

			$append_archive_segment = static function( $segment ) use ( &$cursor, &$remaining, &$items ) {
				$segment_count = count( $segment );
				if ( 0 === $remaining || 0 === $segment_count ) {
					return;
				}
				if ( $cursor >= $segment_count ) {
					$cursor -= $segment_count;
					return;
				}
				$slice     = array_slice( $segment, $cursor, $remaining );
				$items     = array_merge( $items, $slice );
				$remaining -= count( $slice );
				$cursor    = 0;
			};

			$append_archive_segment( $incomplete_archives );

			if ( $remaining > 0 ) {
				if ( $cursor >= $post_count ) {
					$cursor -= $post_count;
				} elseif ( $post_count > 0 ) {
					$page_args                   = $query_args;
					$page_args['posts_per_page'] = $remaining;
					$page_args['paged']          = 1;
					$page_args['offset']         = $cursor;
					$page_args['no_found_rows']  = true;

					if ( $clauses_filter ) {
						add_filter( 'posts_clauses', $clauses_filter, 10, 2 );
					}
					$page_query = new WP_Query( $page_args );
					if ( $clauses_filter ) {
						remove_filter( 'posts_clauses', $clauses_filter, 10 );
					}

					foreach ( $page_query->posts as $post ) {
						$items[] = $this->format_post_item( $post );
					}
					$remaining -= count( $page_query->posts );
					$cursor     = 0;
				}
			}

			$append_archive_segment( $complete_archives );

			return [
				'items'        => $items,
				'total_items'  => $total_items,
				'total_pages'  => $total_pages,
				'current_page' => $paged,
			];
		}

		$query = new WP_Query( $query_args );
		if ( $clauses_filter ) {
			remove_filter( 'posts_clauses', $clauses_filter, 10 );
		}

		$post_items = [];
		foreach ( $query->posts as $post ) {
			$post_items[] = $this->format_post_item( $post );
		}

		$total_items = (int) $query->found_posts + count( $archive_items );
		$total_pages = max( 1, (int) ceil( $total_items / $per_page ) );
		$paged       = min( max( 1, $paged ), $total_pages );

		if ( $include_archives ) {
			// Keep the All view scalable: posts are paged by the database, then the
			// final page is filled with archives after the post result set ends.
			$items          = $post_items;
			$remaining      = max( 0, $per_page - count( $items ) );
			$archive_offset = max( 0, $post_offset - (int) $query->found_posts );
			if ( $remaining > 0 && ! empty( $archive_items ) ) {
				$items = array_merge( $items, array_slice( $archive_items, $archive_offset, $remaining ) );
			}
		} else {
			$items = $post_items;
		}

		return [
			'items'        => $items,
			'total_items'  => $total_items,
			'total_pages'  => $total_pages,
			'current_page' => $paged,
		];
	}

	private function format_post_item( $post ) {
		$post_edit_link = get_edit_post_link( $post->ID, 'raw' );
		$coverage_score = function_exists( 'smg_get_display_coverage_for_post_id' )
			? smg_get_display_coverage_for_post_id( $post->ID )
			: intval( get_post_meta( $post->ID, '_smg_coverage_score', true ) ?: 0 );

		return [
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

	private function sort_items( &$items, $order_by, $order ) {
		usort(
			$items,
			static function( $a, $b ) use ( $order_by, $order ) {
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
	}

	public function get_post_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$this->require_metadata_provider();
		wp_send_json_success( smg_get_metadata_for_post_id( $post_id ) );
	}

	public function save_post_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$this->require_metadata_provider();
		$metadata = isset( $_POST['metadata'] ) ? wp_unslash( (array) $_POST['metadata'] ) : [];
		smg_save_metadata_for_post_id( $post_id, $metadata );
		if ( 'standalone' === smg_get_metadata_provider() ) {
			$saved = smg_get_metadata_for_post_id( $post_id );
			foreach ( $metadata as $field => $value ) {
				if ( array_key_exists( $field, $saved ) && ( ! is_string( $value ) || $saved[ $field ] !== sanitize_textarea_field( $value ) ) ) {
					smg_send_ajax_error( new WP_Error( 'metadata_save_mismatch', __( 'The metadata could not be verified after saving. Reopen the editor and try again.', 'seo-magico' ), [ 'status' => 500 ] ) );
					return;
				}
			}
		}
		$new_coverage = smg_calculate_coverage_for_post_id( $post_id );
		wp_send_json_success( [ 'new_coverage' => $new_coverage ] );
	}

	public function generate_from_ui() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$this->require_metadata_provider();

		$result = smg_generate_metadata_for_post( $post_id );

		if ( is_wp_error( $result ) ) {
			if ( 'rate_limit_exceeded' === $result->get_error_code() ) {
				$result = new WP_Error( 'provider_rate_limited', $result->get_error_message(), [ 'status' => 429, 'retryable' => true, 'retry_after' => max( 0, min( DAY_IN_SECONDS, (int) ( ( (array) $result->get_error_data() )['retry_after'] ?? 0 ) ) ) ] );
			} elseif ( 'no_content' === $result->get_error_code() ) {
				$result = new WP_Error( 'no_content', $result->get_error_message(), [ 'status' => 422, 'retryable' => false ] );
			}
			smg_send_ajax_error( $result );
		} else {
			smg_save_metadata_for_post_id( $post_id, $result );
			$new_coverage = smg_calculate_coverage_for_post_id( $post_id );
			smg_increment_generation_count();
			smg_ai_release_current_operation( 'success_response' );
			wp_send_json_success( [
				'status'       => 'ok',
				'new_coverage' => $new_coverage,
			] );
		}
	}

	public function generate_in_modal() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id         = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		$field_id        = isset( $_POST['field_id'] ) ? sanitize_key( wp_unslash( $_POST['field_id'] ) ) : 'all';
		$fields          = [ 'meta_title', 'meta_description', 'og_title', 'og_description', 'twitter_title', 'twitter_description' ];
		$generation_mode = isset( $_POST['generation_mode'] ) ? sanitize_key( wp_unslash( $_POST['generation_mode'] ) ) : 'generate';
		$generation_mode = 'regenerate' === $generation_mode ? 'regenerate' : 'generate';
		$current_meta    = isset( $_POST['current_metadata'] ) ? wp_unslash( (array) $_POST['current_metadata'] ) : [];
		$current_meta    = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_meta, $fields ) : [];

		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$this->require_metadata_provider();

		// 1. Generar con IA (Usamos la función optimizada que hicimos antes)
		// Nota: smg_generate_metadata_for_post ignora el 2do argumento si no lo usa, pero es seguro.
		$ai_result = smg_generate_metadata_for_post( $post_id, [ 'generation_mode' => $generation_mode, 'current_metadata' => $current_meta ] );

		if ( is_wp_error( $ai_result ) ) {
			smg_send_ajax_error( $ai_result );
			return;
		}

		smg_increment_generation_count();

		// 2. LÓGICA SEGURA (Tipo Multimedia)
		// No guardamos nada en la base de datos todavía. Solo devolvemos datos al navegador.

		if ( 'all' === $field_id ) {
			$same_suggestion = 'regenerate' === $generation_mode && function_exists( 'smg_metadata_values_are_same' ) && smg_metadata_values_are_same( $ai_result, $current_meta, $fields );
			wp_send_json_success( [
				'metadata'        => $ai_result,
				'generation_mode' => $generation_mode,
				'same_suggestion'=> $same_suggestion,
				'message'        => $same_suggestion ? __( 'The AI returned the same suggestion. You can try again or edit the fields manually.', 'seo-magico' ) : '',
			] );
		} else {
			// Si es UN SOLO CAMPO, devolvemos 'new_value'
			// Esto le indica al JS que solo debe actualizar ese input específico
			if ( isset( $ai_result[ $field_id ] ) ) {
				wp_send_json_success( [ 'new_value' => $ai_result[ $field_id ] ] );
			} else {
				smg_send_ajax_error( new WP_Error( 'provider_invalid_response', __( 'AI did not return the requested field.', 'seo-magico' ), [ 'status' => 502, 'retryable' => true ] ) );
			}
		}
	}

	public function get_archive_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}

		$archive_id   = isset( $_POST['archive_id'] ) ? intval( wp_unslash( $_POST['archive_id'] ) ) : 0;
		$archive_type = isset( $_POST['archive_type'] ) ? sanitize_key( wp_unslash( $_POST['archive_type'] ) ) : '';

		if ( ! $archive_id || ! in_array( $archive_type, [ 'term', 'author' ], true ) ) {
			smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'Invalid archive item.', 'seo-magico' ), [ 'status' => 400 ] ) );
		}

		wp_send_json_success( smg_get_metadata_for_archive_item( $archive_id, $archive_type ) );
	}

	public function save_archive_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}

		$archive_id   = isset( $_POST['archive_id'] ) ? intval( wp_unslash( $_POST['archive_id'] ) ) : 0;
		$archive_type = isset( $_POST['archive_type'] ) ? sanitize_key( wp_unslash( $_POST['archive_type'] ) ) : '';
		$metadata     = isset( $_POST['metadata'] ) ? wp_unslash( (array) $_POST['metadata'] ) : [];

		if ( ! $archive_id || ! in_array( $archive_type, [ 'term', 'author' ], true ) ) {
			smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'Invalid archive item.', 'seo-magico' ), [ 'status' => 400 ] ) );
		}

		$new_coverage = smg_save_metadata_for_archive_item( $archive_id, $archive_type, $metadata );
		if ( is_wp_error( $new_coverage ) ) {
			smg_send_ajax_error( $new_coverage );
		}

		wp_send_json_success( [
			'new_coverage' => $new_coverage,
			'metadata'     => smg_get_metadata_for_archive_item( $archive_id, $archive_type ),
		] );
	}

	public function generate_archive_from_ui() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}

		$archive_id   = isset( $_POST['archive_id'] ) ? intval( wp_unslash( $_POST['archive_id'] ) ) : 0;
		$archive_type = isset( $_POST['archive_type'] ) ? sanitize_key( wp_unslash( $_POST['archive_type'] ) ) : '';

		if ( ! $archive_id || ! in_array( $archive_type, [ 'term', 'author' ], true ) ) {
			smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'Invalid archive item.', 'seo-magico' ), [ 'status' => 400 ] ) );
		}

		$result = smg_generate_metadata_for_archive_item( $archive_id, $archive_type );
		if ( is_wp_error( $result ) ) {
			if ( 'smg_insufficient_archive_context' === $result->get_error_code() ) {
				$result = new WP_Error( 'no_content', $result->get_error_message(), [ 'status' => 422, 'retryable' => false ] );
			}
			smg_send_ajax_error( $result );
		}

		$new_coverage = smg_save_metadata_for_archive_item( $archive_id, $archive_type, $result );
		if ( is_wp_error( $new_coverage ) ) {
			smg_send_ajax_error( $new_coverage );
		}

		smg_increment_generation_count();

		smg_ai_release_current_operation( 'success_response' );

		wp_send_json_success( [
			'status'       => 'ok',
			'new_coverage' => $new_coverage,
		] );
	}

	public function generate_archive_in_modal() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}

		$archive_id      = isset( $_POST['archive_id'] ) ? intval( wp_unslash( $_POST['archive_id'] ) ) : 0;
		$archive_type    = isset( $_POST['archive_type'] ) ? sanitize_key( wp_unslash( $_POST['archive_type'] ) ) : '';
		$field_id        = isset( $_POST['field_id'] ) ? sanitize_key( wp_unslash( $_POST['field_id'] ) ) : 'all';
		$fields          = [ 'meta_description' ];
		$generation_mode = isset( $_POST['generation_mode'] ) ? sanitize_key( wp_unslash( $_POST['generation_mode'] ) ) : 'generate';
		$generation_mode = 'regenerate' === $generation_mode ? 'regenerate' : 'generate';
		$current_meta    = isset( $_POST['current_metadata'] ) ? wp_unslash( (array) $_POST['current_metadata'] ) : [];
		$current_meta    = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_meta, $fields ) : [];

		if ( ! $archive_id || ! in_array( $archive_type, [ 'term', 'author' ], true ) ) {
			smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'Invalid archive item.', 'seo-magico' ), [ 'status' => 400 ] ) );
		}

		$result = smg_generate_metadata_for_archive_item( $archive_id, $archive_type, [ 'generation_mode' => $generation_mode, 'current_metadata' => $current_meta ] );
		if ( is_wp_error( $result ) ) {
			smg_send_ajax_error( $result );
		}

		/*
		 * Archive metadata has a single managed field. Persist the generated value
		 * immediately so generating from the modal cannot leave categories, tags,
		 * taxonomies or authors at 0% when the user closes the editor.
		 */
		$new_coverage = smg_save_metadata_for_archive_item( $archive_id, $archive_type, $result );
		if ( is_wp_error( $new_coverage ) ) {
			smg_send_ajax_error( $new_coverage );
		}

		$stored_metadata = smg_get_metadata_for_archive_item( $archive_id, $archive_type );
		smg_increment_generation_count();

		if ( 'all' === $field_id ) {
			$same_suggestion = 'regenerate' === $generation_mode && function_exists( 'smg_metadata_values_are_same' ) && smg_metadata_values_are_same( $stored_metadata, $current_meta, $fields );
			wp_send_json_success( [
				'metadata'        => $stored_metadata,
				'new_coverage'    => $new_coverage,
				'saved'           => true,
				'generation_mode' => $generation_mode,
				'same_suggestion' => $same_suggestion,
				'message'         => $same_suggestion ? __( 'The AI returned the same suggestion. You can try again or edit the fields manually.', 'seo-magico' ) : '',
			] );
		}

		if ( isset( $stored_metadata[ $field_id ] ) ) {
			wp_send_json_success( [
				'new_value'    => $stored_metadata[ $field_id ],
				'new_coverage' => $new_coverage,
				'saved'        => true,
			] );
		}

		smg_send_ajax_error( new WP_Error( 'provider_invalid_response', __( 'AI did not return the requested field.', 'seo-magico' ), [ 'status' => 502, 'retryable' => true ] ) );
	}
}

new SMG_Ajax_Posts_Handler();
