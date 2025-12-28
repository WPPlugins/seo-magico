<?php
/**
 * Linking AJAX Handler
 *
 * @package SEO Magic
 * @since   1.0.0
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'SMG_Ajax_Linking_Handler' ) ) :

	class SMG_Ajax_Linking_Handler {

		public function __construct() {
			// Obtener sugerencias de enlaces (internos/externos)
			add_action( 'wp_ajax_smg_get_linking_suggestions', [ $this, 'get_linking_suggestions' ] );

			// Insertar un enlace en el contenido del post
			add_action( 'wp_ajax_smg_insert_link', [ $this, 'insert_link' ] );
		}

		/**
		 * Recorta comillas (rectas o tipográficas) al inicio/fin de un texto.
		 */
		private function smg_trim_quotes( $text ) {
			$text = (string) $text;
			// Quita espacios y comillas rectas y tipográficas de ambos lados
			$text = preg_replace( '/^[\s"\'“”‘’]+|[\s"\'“”‘’]+$/u', '', $text );
			return $text;
		}

		/**
		 * Restringe WP_Query a búsqueda por título usando LIKE (inyectado vía filtro).
		 *
		 * @param string   $where
		 * @param WP_Query $query
		 * @return string
		 */
		public function smg_search_by_title_only( $where, $query ) {
			global $wpdb;

			$search_term = $query->get( 'smg_search_post_title' );
			if ( ! $search_term ) {
				return $where;
			}

			// Sanitizar y construir condición de título LIKE (case-insensitive).
			$like   = '%' . $wpdb->esc_like( $search_term ) . '%';
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s", $like );

			return $where;
		}

		/**
		 * AJAX: devuelve sugerencias de enlaces (internos y externos).
		 */
		public function get_linking_suggestions() {
			// 1. Seguridad: Verificar Nonce
			// Aceptamos 'nonce' (estándar) o 'smg_nonce' (legacy del JS).
			if ( isset( $_POST['nonce'] ) ) {
				check_ajax_referer( 'smg_main_nonce', 'nonce' );
			} elseif ( isset( $_POST['smg_nonce'] ) ) {
				check_ajax_referer( 'smg_main_nonce', 'smg_nonce' );
			} else {
				wp_send_json_error( [ 'message' => __( 'Invalid or missing nonce.', 'seo-magico' ) ] );
			}

			// 2. Permisos
			if ( ! current_user_can( 'edit_posts' ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
			}

			// 3. Sanitización de Entrada
			$post_id     = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
			$raw_content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
			$raw_content = is_string( $raw_content ) ? $raw_content : '';

			// Lógica de contenido
			if ( '' !== trim( $raw_content ) ) {
				$content = $raw_content;
			} else {
				if ( $post_id <= 0 ) {
					wp_send_json_error(
						[
							'message' => __( 'Content is required to analyze links.', 'seo-magico' ),
							'reason'  => 'no_content',
						]
					);
				}
				$post = get_post( $post_id );
				if ( ! $post ) {
					wp_send_json_error( [ 'message' => __( 'Post not found.', 'seo-magico' ) ] );
				}
				$content = $post->post_content;
			}

			if ( ! trim( $content ) ) {
				wp_send_json_error(
					[
						'message' => __( 'Content is required to analyze links.', 'seo-magico' ),
						'reason'  => 'no_content',
					]
				);
			}

			// Extraer términos enlazables
			$terms_data = smg_extract_linkable_terms_from_content( $content );

			if ( is_wp_error( $terms_data ) ) {
				if ( 'quota_exceeded' === $terms_data->get_error_code() ) {
					wp_send_json_error(
						[
							'message' => $terms_data->get_error_message(),
							'reason'  => 'quota_exceeded',
						]
					);
				}
				wp_send_json_error( [ 'message' => $terms_data->get_error_message() ] );
			}

			if ( empty( $terms_data['internal'] ) && empty( $terms_data['external'] ) ) {
				wp_send_json_success( [ 'suggestions' => [] ] );
			}

			$suggestions       = [];
			$active_post_types = smg_get_active_post_types();

			// Preparar contenido para comprobación (ignorar enlaces ya hechos)
			$content_for_checking = str_ireplace( [ '<a ', '</a>' ], [ '<a-disabled ', '</a-disabled>' ], $content );

			// --- PROCESAR INTERNOS ---
			if ( ! empty( $terms_data['internal'] ) ) {
				foreach ( $terms_data['internal'] as $term ) {

					if ( false === stripos( $content_for_checking, $term ) ) {
						continue;
					}

					$args = [
						'post_type'              => $active_post_types,
						'post_status'            => 'publish',
						'posts_per_page'         => 3,
						// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
						'post__not_in'           => $post_id > 0 ? [ $post_id ] : [],
						'no_found_rows'          => true,
						'ignore_sticky_posts'    => true,
						'update_post_meta_cache' => false,
						'update_post_term_cache' => false,
						'smg_search_post_title'  => wp_strip_all_tags( $term ),
					];

					add_filter( 'posts_where', [ $this, 'smg_search_by_title_only' ], 10, 2 );
					$query = new WP_Query( $args );
					remove_filter( 'posts_where', [ $this, 'smg_search_by_title_only' ], 10, 2 );

					$targets = [];
					if ( $query->have_posts() ) {
						while ( $query->have_posts() ) {
							$query->the_post();
							$targets[] = [
								'id'    => get_the_ID(),
								'title' => get_the_title(),
								'link'  => get_permalink(),
								'type'  => 'internal',
							];
						}
					}
					wp_reset_postdata();

					if ( ! empty( $targets ) ) {
						$suggestions[] = [
							'anchor'  => $term,
							'targets' => $targets,
						];
					}
				}
			}

			// --- PROCESAR EXTERNOS ---
			if ( ! empty( $terms_data['external'] ) ) {
				foreach ( $terms_data['external'] as $suggestion_object ) {
					$anchor       = $suggestion_object['anchor'] ?? null;
					$search_query = $suggestion_object['search_query'] ?? null;

					if ( ! $anchor || ! $search_query || false === stripos( $content_for_checking, $anchor ) ) {
						continue;
					}

					$external_result = smg_find_external_link_for_topic( $search_query );

					if ( $external_result && ! is_wp_error( $external_result ) ) {
						$suggestions[] = [
							'anchor'  => $anchor,
							'targets' => [
								[
									'id'    => 0,
									'title' => $external_result['title'],
									'link'  => $external_result['link'],
									'type'  => 'external',
								],
							],
						];
					}
				}
			}

			wp_send_json_success( [ 'suggestions' => $suggestions ] );
		}

		/**
		 * AJAX: inserta un enlace en el contenido de un post.
		 */
		public function insert_link() {
			check_ajax_referer( 'smg_main_nonce', 'nonce' );

			if ( ! current_user_can( 'edit_posts' ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
			}

			$source_post_id = isset( $_POST['source_post_id'] ) ? intval( wp_unslash( $_POST['source_post_id'] ) ) : 0;
			$target_post_id = isset( $_POST['target_post_id'] ) ? intval( wp_unslash( $_POST['target_post_id'] ) ) : 0;
			$target_url     = isset( $_POST['target_url'] ) ? esc_url_raw( wp_unslash( $_POST['target_url'] ) ) : '';
			$anchor         = isset( $_POST['anchor'] ) ? wp_kses_post( wp_unslash( $_POST['anchor'] ) ) : '';
			$anchor         = $this->smg_trim_quotes( $anchor );

			if ( ! $source_post_id || ( ! $target_post_id && empty( $target_url ) ) || empty( $anchor ) ) {
				wp_send_json_error( [ 'message' => __( 'Insufficient data to create the link.', 'seo-magico' ) ] );
			}

			$source_post = get_post( $source_post_id );
			if ( ! $source_post ) {
				wp_send_json_error( [ 'message' => __( 'The source post was not found.', 'seo-magico' ) ] );
			}

			$link_url = '';
			$rel_attr = '';

			if ( ! empty( $target_url ) ) {
				$link_url = $target_url;
				$rel_attr = ' rel="noopener noreferrer nofollow"';
			} elseif ( $target_post_id ) {
				$link_url = get_permalink( $target_post_id );
				if ( ! $link_url ) {
					wp_send_json_error( [ 'message' => __( 'The target post does not have a valid link.', 'seo-magico' ) ] );
				}
			}

			$content = $source_post->post_content;

			// Construir HTML del enlace
			$link_html = sprintf( '<a href="%s"%s>%s</a>', esc_url( $link_url ), $rel_attr, '$1' );

			// Reemplazar solo la primera aparición que no esté ya enlazada
			$pattern = '/<a[^>]*>.*?<\\/a>(*SKIP)(*FAIL)|(' . preg_quote( $anchor, '/' ) . ')/iu';

			$new_content = preg_replace( $pattern, $link_html, $content, 1 );

			if ( null === $new_content || $new_content === $content ) {
				wp_send_json_error(
					[
						'message' => __( 'Could not insert the link. The phrase might already be linked or was not found in the content.', 'seo-magico' ),
					]
				);
			}

			$result = wp_update_post(
				[
					'ID'           => $source_post_id,
					'post_content' => $new_content,
				],
				true
			);

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( [ 'message' => $result->get_error_message() ] );
			}

			if ( function_exists( 'smg_update_link_counts_meta' ) ) {
				smg_update_link_counts_meta( $source_post_id, get_post( $source_post_id ) );
			}

			wp_send_json_success(
				[
					'message'     => __( 'Link inserted successfully!', 'seo-magico' ),
					'new_content' => $new_content,
				]
			);
		}
	}

endif;

new SMG_Ajax_Linking_Handler();