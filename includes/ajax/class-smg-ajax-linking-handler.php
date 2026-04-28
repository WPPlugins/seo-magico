<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class SMG_Ajax_Linking_Handler {

	private function normalize_link_terms_response( $terms_data ) {
		$normalized = [
			'internal' => [],
			'external' => [],
		];

		if ( ! is_array( $terms_data ) ) {
			return $normalized;
		}

		if ( isset( $terms_data['internal'] ) && is_array( $terms_data['internal'] ) ) {
			$normalized['internal'] = $terms_data['internal'];
		} elseif ( isset( $terms_data['internal_links'] ) && is_array( $terms_data['internal_links'] ) ) {
			$normalized['internal'] = $terms_data['internal_links'];
		}

		if ( isset( $terms_data['external'] ) && is_array( $terms_data['external'] ) ) {
			$normalized['external'] = $terms_data['external'];
		} elseif ( isset( $terms_data['external_links'] ) && is_array( $terms_data['external_links'] ) ) {
			$normalized['external'] = $terms_data['external_links'];
		}

		return $normalized;
	}

	public function __construct() {
		add_action( 'wp_ajax_smg_get_linking_suggestions', [ $this, 'get_linking_suggestions' ] );
		add_action( 'wp_ajax_smg_insert_link', [ $this, 'insert_link' ] );
	}

	private function get_request_data() {
		$data      = is_array( $_POST ) ? wp_unslash( $_POST ) : [];
		$raw_input = file_get_contents( 'php://input' );

		if ( ! is_string( $raw_input ) || '' === trim( $raw_input ) ) {
			return $data;
		}

		$json = json_decode( $raw_input, true );
		if ( is_array( $json ) ) {
			return array_merge( $data, $json );
		}

		parse_str( $raw_input, $parsed_str );
		if ( is_array( $parsed_str ) ) {
			return array_merge( $data, $parsed_str );
		}

		return $data;
	}

	private function verify_request_nonce( $data ) {
		$nonce = '';

		if ( ! empty( $data['nonce'] ) && is_string( $data['nonce'] ) ) {
			$nonce = $data['nonce'];
		} elseif ( ! empty( $data['smg_nonce'] ) && is_string( $data['smg_nonce'] ) ) {
			$nonce = $data['smg_nonce'];
		}

		$nonce          = sanitize_text_field( $nonce );
		$is_valid_nonce = (
			wp_verify_nonce( $nonce, 'smg_main_nonce' ) ||
			wp_verify_nonce( $nonce, 'smg_link_assistant_nonce' )
		);

		if ( empty( $nonce ) || ! $is_valid_nonce ) {
			wp_send_json_error( [ 'message' => __( 'Invalid nonce.', 'seo-magico' ) ] );
		}
	}

	private function require_editor_access( $post_id ) {
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
		}
	}

	private function replace_first_plain_text_occurrence( $content, $anchor, $replacement_html ) {
		$tokens = preg_split( '/(<a\b[^>]*>.*?<\/a>|<[^>]+>)/is', $content, -1, PREG_SPLIT_DELIM_CAPTURE );

		if ( ! is_array( $tokens ) ) {
			return $content;
		}

		$safe_anchor = preg_quote( $anchor, '/' );
		$replaced    = false;

		foreach ( $tokens as $index => $token ) {
			if ( '' === $token || '<' === substr( $token, 0, 1 ) ) {
				continue;
			}

			$updated_token = preg_replace( '/\b' . $safe_anchor . '\b/u', $replacement_html, $token, 1, $count );
			if ( 0 === (int) $count ) {
				$updated_token = preg_replace( '/' . $safe_anchor . '/u', $replacement_html, $token, 1, $count );
			}

			if ( null !== $updated_token && 0 < (int) $count ) {
				$tokens[ $index ] = $updated_token;
				$replaced         = true;
				break;
			}
		}

		return $replaced ? implode( '', $tokens ) : $content;
	}

	private function normalize_anchor_text( $text ) {
		$charset = get_bloginfo( 'charset' );
		$charset = $charset ? $charset : 'UTF-8';
		$text    = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, $charset );
		$text    = preg_replace( '/\s+/u', ' ', $text );

		return trim( (string) $text );
	}

	private function get_anchor_map_key( $anchor ) {
		$anchor = $this->normalize_anchor_text( $anchor );

		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $anchor, 'UTF-8' );
		}

		return strtolower( $anchor );
	}

	private function build_title_variants( $title ) {
		$title    = $this->normalize_anchor_text( $title );
		$variants = [];

		if ( '' !== $title ) {
			$variants[] = $title;
		}

		$segments = preg_split( '/[\|\:\-\/]+/u', $title );
		if ( is_array( $segments ) ) {
			foreach ( $segments as $segment ) {
				$segment = $this->normalize_anchor_text( $segment );
				if ( '' !== $segment ) {
					$variants[] = $segment;
				}
			}
		}

		$unique_variants = [];
		foreach ( $variants as $variant ) {
			$word_count = preg_split( '/\s+/u', $variant );
			$word_count = is_array( $word_count ) ? count( array_filter( $word_count ) ) : 0;

			if ( strlen( $variant ) < 4 ) {
				continue;
			}

			if ( $word_count < 2 && strlen( $variant ) < 8 ) {
				continue;
			}

			$unique_variants[ $this->get_anchor_map_key( $variant ) ] = $variant;
		}

		$final_variants = array_values( $unique_variants );
		usort(
			$final_variants,
			static function( $left, $right ) {
				return strlen( $right ) <=> strlen( $left );
			}
		);

		return $final_variants;
	}

	private function add_target_to_suggestion_map( array &$suggestion_map, $anchor, array $target ) {
		$anchor = $this->normalize_anchor_text( $anchor );
		if ( '' === $anchor || empty( $target['link'] ) ) {
			return;
		}

		$map_key = $this->get_anchor_map_key( $anchor );
		if ( ! isset( $suggestion_map[ $map_key ] ) ) {
			$suggestion_map[ $map_key ] = [
				'anchor'  => $anchor,
				'targets' => [],
			];
		}

		foreach ( $suggestion_map[ $map_key ]['targets'] as $existing_target ) {
			if (
				( $existing_target['id'] ?? 0 ) === ( $target['id'] ?? 0 ) &&
				( $existing_target['link'] ?? '' ) === ( $target['link'] ?? '' )
			) {
				return;
			}
		}

		if ( count( $suggestion_map[ $map_key ]['targets'] ) >= 5 ) {
			return;
		}

		$suggestion_map[ $map_key ]['targets'][] = $target;
	}

	private function suggestion_map_to_list( array $suggestion_map ) {
		$suggestions = array_values( $suggestion_map );

		usort(
			$suggestions,
			static function( $left, $right ) {
				return strlen( $right['anchor'] ?? '' ) <=> strlen( $left['anchor'] ?? '' );
			}
		);

		return $suggestions;
	}

	private function get_local_internal_suggestions( $content, $post_id, array $active_post_types ) {
		$content_without_links = preg_replace( '/<a\b[^>]*>.*?<\/a>/is', ' ', (string) $content );
		$content_text          = $this->normalize_anchor_text( $content_without_links );

		if ( '' === $content_text ) {
			return [];
		}

		$query = new WP_Query(
			[
				'post_type'           => $active_post_types,
				'post_status'         => 'publish',
				'posts_per_page'      => 200,
				'post__not_in'        => $post_id > 0 ? [ $post_id ] : [],
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
				'orderby'             => 'modified',
				'order'               => 'DESC',
				'fields'              => 'ids',
			]
		);

		$suggestion_map = [];

		foreach ( $query->posts as $candidate_post_id ) {
			$title = get_the_title( $candidate_post_id );
			if ( '' === trim( (string) $title ) ) {
				continue;
			}

			foreach ( $this->build_title_variants( $title ) as $anchor ) {
				if ( false === stripos( $content_text, $anchor ) ) {
					continue;
				}

				$this->add_target_to_suggestion_map(
					$suggestion_map,
					$anchor,
					[
						'id'    => $candidate_post_id,
						'title' => $title,
						'link'  => get_permalink( $candidate_post_id ),
						'type'  => 'internal',
					]
				);
				break;
			}

			if ( count( $suggestion_map ) >= 12 ) {
				break;
			}
		}

		wp_reset_postdata();

		return $this->suggestion_map_to_list( $suggestion_map );
	}

	private function merge_suggestions( array $base_suggestions, array $additional_suggestions ) {
		$suggestion_map = [];

		foreach ( $base_suggestions as $suggestion ) {
			if ( empty( $suggestion['anchor'] ) || empty( $suggestion['targets'] ) || ! is_array( $suggestion['targets'] ) ) {
				continue;
			}

			foreach ( $suggestion['targets'] as $target ) {
				$this->add_target_to_suggestion_map( $suggestion_map, $suggestion['anchor'], $target );
			}
		}

		foreach ( $additional_suggestions as $suggestion ) {
			if ( empty( $suggestion['anchor'] ) || empty( $suggestion['targets'] ) || ! is_array( $suggestion['targets'] ) ) {
				continue;
			}

			foreach ( $suggestion['targets'] as $target ) {
				$this->add_target_to_suggestion_map( $suggestion_map, $suggestion['anchor'], $target );
			}
		}

		return $this->suggestion_map_to_list( $suggestion_map );
	}

	public function get_linking_suggestions() {
		$data = $this->get_request_data();
		$this->verify_request_nonce( $data );

		$post_id = intval( $data['post_id'] ?? 0 );
		if ( $post_id > 0 ) {
			$this->require_editor_access( $post_id );
		} elseif ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
		}

		$raw_content = isset( $data['content'] ) ? wp_kses_post( $data['content'] ) : '';
		$content     = '';

		if ( ! empty( $raw_content ) ) {
			$content = $raw_content;
		} elseif ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post ) {
				$content = $post->post_content;
			}
		}

		if ( empty( trim( $content ) ) ) {
			wp_send_json_error( [ 'message' => 'No content.', 'reason' => 'no_content' ] );
		}

		$options  = get_option( 'smg_settings', [] );
		$model    = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'interlinking' ) : ( $options['model_selection'] ?? 'gemini-3.1-flash-lite-preview' );
		$warnings = [];
		$active_post_types = $this->smg_get_active_post_types();
		$prefer_local      = ! empty( $data['prefer_local'] );

		if ( $prefer_local ) {
			$local_internal_suggestions = $this->get_local_internal_suggestions( $content, $post_id, $active_post_types );
			wp_send_json_success(
				[
					'suggestions' => $local_internal_suggestions,
				]
			);
		}

		$proxy_data = [
			'content'    => $content,
			'language'   => $options['language'] ?? 'en',
			'site_topic' => $options['site_topic'] ?? '',
		];

		$terms_data                  = smg_call_ai_proxy( 'auto_link_terms', $proxy_data, $model );
		$use_local_internal_fallback = false;

		if ( is_wp_error( $terms_data ) ) {
			$use_local_internal_fallback = true;
			$warnings[] = __( 'AI suggestions are temporarily unavailable. Showing internal suggestions from your existing content when possible.', 'seo-magico' );
			$terms_data = [
				'internal' => [],
				'external' => [],
			];
		} else {
			$terms_data = $this->normalize_link_terms_response( $terms_data );
			if ( empty( $terms_data['internal'] ) ) {
				$use_local_internal_fallback = true;
			}
		}

		$suggestions       = [];
		$content_check     = preg_replace( '/<a\b[^>]*>.*?<\/a>/is', '', $content );
		$content_check     = is_string( $content_check ) ? $content_check : $content;

		if ( ! empty( $terms_data['internal'] ) ) {
			foreach ( $terms_data['internal'] as $item ) {
				$anchor = $item['anchor'] ?? '';
				$search = $item['search_term'] ?? $anchor;
				if ( ! $anchor || false === stripos( $content_check, $anchor ) ) {
					continue;
				}

				$query = new WP_Query(
					[
						'post_type'      => $active_post_types,
						'post_status'    => 'publish',
						'posts_per_page' => 5,
						'post__not_in'   => $post_id > 0 ? [ $post_id ] : [],
						's'              => $search,
					]
				);

				$targets = [];
				foreach ( $query->posts as $suggested_post ) {
					$targets[] = [
						'id'    => $suggested_post->ID,
						'title' => $suggested_post->post_title,
						'link'  => get_permalink( $suggested_post->ID ),
						'type'  => 'internal',
					];
				}

				if ( ! empty( $targets ) ) {
					$suggestions[] = [
						'anchor'  => $anchor,
						'targets' => $targets,
					];
				}
			}
		}

		if ( $use_local_internal_fallback ) {
			$local_internal_suggestions = $this->get_local_internal_suggestions( $content, $post_id, $active_post_types );
			if ( ! empty( $local_internal_suggestions ) ) {
				$suggestions = $this->merge_suggestions( $suggestions, $local_internal_suggestions );
			}
		}

		if ( ! empty( $terms_data['external'] ) ) {
			foreach ( $terms_data['external'] as $item ) {
				$anchor = $item['anchor'] ?? '';
				$query  = $item['search_query'] ?? $anchor;
				if ( ! $anchor || false === stripos( $content_check, $anchor ) ) {
					continue;
				}

				if ( function_exists( 'smg_find_external_link_for_topic' ) ) {
					$res = smg_find_external_link_for_topic( $query );
					if ( is_wp_error( $res ) ) {
						$warnings[] = $res->get_error_message();
						continue;
					}

					if ( $res && ! empty( $res['link'] ) ) {
						$suggestions[] = [
							'anchor'  => $anchor,
							'targets' => [
								[
									'id'    => 0,
									'title' => $res['title'],
									'link'  => $res['link'],
									'type'  => 'external',
								],
							],
						];
					}
				}
			}
		}

		if ( function_exists( 'smg_add_to_generation_log' ) ) {
			$internal_count = 0;
			$external_count = 0;

			foreach ( $suggestions as $suggestion ) {
				if ( empty( $suggestion['targets'] ) || ! is_array( $suggestion['targets'] ) ) {
					continue;
				}

				foreach ( $suggestion['targets'] as $target ) {
					if ( ( $target['type'] ?? '' ) === 'external' ) {
						++$external_count;
					} else {
						++$internal_count;
					}
				}
			}

			$log_data = [
				'summary'          => 'Auto-Linking Suggestions',
				'suggestions'      => count( $suggestions ),
				'internal_targets' => $internal_count,
				'external_targets' => $external_count,
			];
			smg_add_to_generation_log( $post_id > 0 ? $post_id : 0, 'auto_link_terms', $log_data );
		}

		$response_data = [ 'suggestions' => $suggestions ];
		if ( ! empty( $warnings ) ) {
			$response_data['warning'] = implode( ' ', array_unique( array_filter( array_map( 'sanitize_text_field', $warnings ) ) ) );
		}

		wp_send_json_success( $response_data );
	}

	/**
	 * AJAX: Inserts the selected link into the source post content.
	 */
	public function insert_link() {
		$data = $this->get_request_data();
		$this->verify_request_nonce( $data );

		$source_post_id = 0;
		if ( ! empty( $data['source_post_id'] ) ) {
			$source_post_id = intval( $data['source_post_id'] );
		} elseif ( ! empty( $data['post_id'] ) ) {
			$source_post_id = intval( $data['post_id'] );
		}

		$this->require_editor_access( $source_post_id );

		$anchor = '';
		if ( ! empty( $data['anchor'] ) ) {
			$anchor = trim( wp_strip_all_tags( $data['anchor'] ) );
		} elseif ( ! empty( $data['text'] ) ) {
			$anchor = trim( wp_strip_all_tags( $data['text'] ) );
		}

		$url = '';
		if ( ! empty( $data['target_url'] ) ) {
			$url = esc_url_raw( $data['target_url'] );
		} elseif ( ! empty( $data['url'] ) ) {
			$url = esc_url_raw( $data['url'] );
		} elseif ( ! empty( $data['link'] ) ) {
			$url = esc_url_raw( $data['link'] );
		}

		if ( empty( $url ) && ! empty( $data['target_post_id'] ) ) {
			$target_id = intval( $data['target_post_id'] );
			if ( $target_id > 0 && get_post( $target_id ) ) {
				$url = get_permalink( $target_id );
			}
		}

		if ( ! $source_post_id || empty( $anchor ) || empty( $url ) ) {
			wp_send_json_error(
				[
					'message'       => 'Missing data. Need: source_post_id, anchor, target_url (or target_post_id).',
					'received_keys' => array_keys( $data ),
					'debug_vals'    => [
						'pid' => $source_post_id,
						'anc' => $anchor,
						'url' => $url,
					],
				]
			);
		}

		$post = get_post( $source_post_id );
		if ( ! $post ) {
			wp_send_json_error( [ 'message' => 'Source Post not found' ] );
		}

		$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$target_host = wp_parse_url( $url, PHP_URL_HOST );
		$is_internal = ! empty( $site_host ) && ! empty( $target_host ) && strtolower( $site_host ) === strtolower( $target_host );
		$target_attr = $is_internal ? '' : ' target="_blank" rel="noopener noreferrer nofollow"';
		$link_html   = '<a href="' . esc_url( $url ) . '"' . $target_attr . '>' . esc_html( $anchor ) . '</a>';
		$new_content = $this->replace_first_plain_text_occurrence( $post->post_content, $anchor, $link_html );

		if ( $new_content === $post->post_content ) {
			wp_send_json_error( [ 'message' => 'Could not find anchor text in content.' ] );
		}

		$updated = wp_update_post(
			[
				'ID'           => $source_post_id,
				'post_content' => $new_content,
			],
			true
		);

		if ( is_wp_error( $updated ) ) {
			wp_send_json_error( [ 'message' => 'DB Error: ' . $updated->get_error_message() ] );
		}

		wp_send_json_success(
			[
				'message' => 'Link inserted!',
				'url'     => $url,
			]
		);
	}

	private function smg_get_active_post_types() {
		$options = get_option( 'smg_settings', [] );
		$types   = isset( $options['post_types_to_scan'] ) ? $options['post_types_to_scan'] : [ 'post', 'page' ];
		return is_array( $types ) ? $types : [ 'post', 'page' ];
	}
}

new SMG_Ajax_Linking_Handler();
