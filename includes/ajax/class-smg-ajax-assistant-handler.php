<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class SMG_Ajax_Assistant_Handler {

	public function __construct() {
		add_filter( 'aioseo_meta_tags', [ $this, 'override_aioseo_og_image' ], 99999 );

		add_action( 'wp_ajax_smg_get_full_post_content', [ $this, 'get_full_post_content' ] );
		add_action( 'wp_ajax_smg_assistant_optimize_content', [ $this, 'optimize_content' ] );
		add_action( 'wp_ajax_smg_assistant_async_start', [ $this, 'start_async_optimize' ] );
		add_action( 'wp_ajax_smg_assistant_async_poll', [ $this, 'poll_async_optimize' ] );
		add_action( 'wp_ajax_smg_assistant_inspect_source', [ $this, 'inspect_optimize_source' ] );
		add_action( 'wp_ajax_smg_assistant_save_post', [ $this, 'save_post' ] );
		add_action( 'wp_ajax_smg_assistant_direct_save_post', [ $this, 'direct_save_post' ] );
		add_action( 'wp_ajax_smg_assistant_generate_faq', [ $this, 'generate_faq' ] );
		add_action( 'wp_ajax_smg_assistant_generate_smart_schema', [ $this, 'generate_smart_schema' ] );
		add_action( 'wp_ajax_smg_assistant_suggest_keyword', [ $this, 'suggest_keyword' ] );
	}

	private function get_requested_post_id() {
		return isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
	}

	private function require_assistant_access( $post_id = 0 ) {
		if ( $post_id > 0 ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
			}
			$post_type          = get_post_type( $post_id );
			$allowed_post_types = $this->get_allowed_assistant_post_types();
			if ( ! $post_type || ! in_array( $post_type, $allowed_post_types, true ) ) {
				smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'Products are optimized from the WooCommerce Pro tools, not from the free Content Assistant.', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] ) );
			}
			return;
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
		}
	}

	private function request_has( $key ) {
		return array_key_exists( $key, $_POST );
	}

	private function request_bool( $key ) {
		if ( ! $this->request_has( $key ) ) {
			return false;
		}

		$value = wp_unslash( $_POST[ $key ] );
		return in_array( $value, [ true, 1, '1', 'true', 'on', 'yes' ], true );
	}

	private function get_requested_future_publish_dates( $buffer_level ) {
		$date_fields = [ 'post_date', 'scheduled_date', 'scheduled_at' ];
		$raw_date    = '';

		foreach ( $date_fields as $field ) {
			if ( $this->request_has( $field ) ) {
				$raw_date = trim( (string) wp_unslash( $_POST[ $field ] ) );
				break;
			}
		}

		$error = [
			'error_code' => 'missing_future_date',
			'message'    => __( 'A future publish date is required to schedule this post.', 'seo-magico' ),
			'hint'       => __( 'Choose a future date or save the post as draft.', 'seo-magico' ),
			'retryable'  => false,
		];

		if ( '' === $raw_date ) {
			$this->send_buffered_json_error( $buffer_level, $error );
		}

		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );

		try {
			if ( is_numeric( $raw_date ) ) {
				$scheduled = ( new DateTimeImmutable( '@' . (int) $raw_date ) )->setTimezone( $timezone );
			} else {
				$scheduled = new DateTimeImmutable( $raw_date, $timezone );
			}
		} catch ( Exception $e ) {
			$this->send_buffered_json_error( $buffer_level, $error );
		}

		$now = new DateTimeImmutable( 'now', $timezone );
		if ( $scheduled <= $now ) {
			$this->send_buffered_json_error( $buffer_level, $error );
		}

		$post_date = $scheduled->format( 'Y-m-d H:i:s' );
		return [
			'post_date'     => $post_date,
			'post_date_gmt' => get_gmt_from_date( $post_date ),
		];
	}

	private function get_allowed_assistant_post_types() {
		$post_types = function_exists( 'smg_get_assistant_allowed_post_types' ) ? smg_get_assistant_allowed_post_types() : [ 'post', 'page' ];
		return array_values( array_filter( array_map( 'sanitize_key', (array) $post_types ) ) );
	}

	private function require_assistant_save_capabilities( $post_id, $post_type, $target_status ) {
		$post_type_object = get_post_type_object( $post_type );
		if ( ! $post_type_object ) {
			smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'Invalid post type.', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] ) );
		}

		$allowed_post_types = $this->get_allowed_assistant_post_types();
		if ( ! in_array( $post_type, $allowed_post_types, true ) ) {
			smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'This post type is not enabled for SEO Magic.', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] ) );
		}

		if ( $post_id > 0 ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
			}

			$current_status     = get_post_status( $post_id );
			$edit_published_cap = $post_type_object->cap->edit_published_posts ?? $post_type_object->cap->edit_posts;
			if ( 'publish' === $current_status && ! current_user_can( $edit_published_cap ) ) {
				smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'You cannot edit published content of this type.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
			}
		} else {
			if ( ! post_type_supports( $post_type, 'editor' ) || ! post_type_supports( $post_type, 'title' ) ) {
				smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'Invalid post type.', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] ) );
			}
			$create_cap = $post_type_object->cap->create_posts ?? $post_type_object->cap->edit_posts;
			if ( ! current_user_can( $create_cap ) ) {
				smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'You cannot create content of this type.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
			}
		}

		$publish_cap = $post_type_object->cap->publish_posts ?? $post_type_object->cap->edit_posts;
		if ( in_array( $target_status, [ 'publish', 'future' ], true ) && ! current_user_can( $publish_cap ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'You do not have permission to publish or schedule this content.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
		}

		if ( 'private' === $target_status ) {
			$private_cap = $post_type_object->cap->edit_private_posts ?? $publish_cap;
			if ( ! current_user_can( $private_cap ) ) {
				smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'You do not have permission to make this content private.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
			}
		}
	}

	private function start_ajax_output_buffer() {
		$buffer_level = ob_get_level();
		ob_start();
		return $buffer_level;
	}

	private function clear_ajax_output_buffer( $buffer_level ) {
		while ( ob_get_level() > $buffer_level ) {
			ob_end_clean();
		}
	}

	private function send_buffered_json_success( $buffer_level, $data ) {
		$this->clear_ajax_output_buffer( $buffer_level );
		wp_send_json_success( $data );
	}

	private function send_buffered_json_error( $buffer_level, $data, $status_code = null ) {
		$this->clear_ajax_output_buffer( $buffer_level );
		if ( null === $status_code ) {
			wp_send_json_error( $data );
			return;
		}

		wp_send_json_error( $data, $status_code );
	}

	private function get_default_optimize_prompt() {
return '';
	}

	private function build_optimize_user_context( $extra_context = '' ) {
return trim( (string) $extra_context );
	}

	private function normalize_text_for_rewrite_overlap( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/%%SMG_[A-Z0-9_:\\-]+%%/i', ' ', $text );
		$text = preg_replace( '~https?://\\S+~iu', ' ', $text );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = preg_replace( '/[^\\p{L}\\p{N}]+/u', ' ', $text );
		$text = preg_replace( '/\\s+/u', ' ', $text );
		return trim( (string) $text );
	}

	private function get_rewrite_words( $text ) {
		$normalized = $this->normalize_text_for_rewrite_overlap( $text );
		if ( '' === $normalized ) {
			return [];
		}
		$words = preg_split( '/\\s+/u', $normalized );
		return is_array( $words ) ? array_values( array_filter( $words, 'strlen' ) ) : [];
	}

	private function get_rewrite_shingles( array $words, $size ) {
		$size = max( 1, (int) $size );
		$count = count( $words );
		if ( $count < $size ) {
			return [];
		}

		$shingles = [];
		for ( $i = 0; $i <= $count - $size; $i++ ) {
			$key = implode( ' ', array_slice( $words, $i, $size ) );
			$shingles[ $key ] = true;
		}
		return $shingles;
	}

	private function calculate_rewrite_overlap( $original, $candidate ) {
		$original_words  = $this->get_rewrite_words( $original );
		$candidate_words = $this->get_rewrite_words( $candidate );
		$word_count      = count( $original_words );

		if ( $word_count < 20 || count( $candidate_words ) < 20 ) {
			return 0.0;
		}

		$balanced_overlap = static function ( $left, $right ) {
			if ( empty( $left ) || empty( $right ) ) {
				return 0.0;
			}
			$intersection = count( array_intersect_key( $left, $right ) );
			$left_ratio   = $intersection / max( 1, count( $left ) );
			$right_ratio  = $intersection / max( 1, count( $right ) );
			return ( $left_ratio + $right_ratio ) / 2;
		};

		/*
		 * Measure reused phrasing, not shared topic vocabulary. Four-word phrases
		 * catch obvious copying while seven-word phrases strongly indicate that a
		 * sentence fragment survived intact. Using the average coverage of both
		 * documents avoids the former min-denominator bias that made shorter or
		 * longer rewrites look artificially similar.
		 */
		$fourgram_overlap = $balanced_overlap(
			$this->get_rewrite_shingles( $original_words, 4 ),
			$this->get_rewrite_shingles( $candidate_words, 4 )
		);
		$sevengram_overlap = $balanced_overlap(
			$this->get_rewrite_shingles( $original_words, 7 ),
			$this->get_rewrite_shingles( $candidate_words, 7 )
		);

		return min( 1.0, ( 0.45 * $fourgram_overlap ) + ( 0.55 * $sevengram_overlap ) );
	}

	/**
	 * Numerical-only diagnostics. Never store or log article prose in error history.
	 * A surprisingly high overlap on a much longer candidate needs distinct-shingle
	 * counts to separate repeated candidate text from mismatched source selection.
	 */
	private function get_rewrite_overlap_diagnostics( $original, $candidate ) {
		$source_words    = $this->get_rewrite_words( $original );
		$candidate_words = $this->get_rewrite_words( $candidate );
		$metrics = [
			'source_words'    => count( $source_words ),
			'candidate_words' => count( $candidate_words ),
			'source_hash'     => substr( hash( 'sha256', implode( ' ', $source_words ) ), 0, 16 ),
			'candidate_hash'  => substr( hash( 'sha256', implode( ' ', $candidate_words ) ), 0, 16 ),
		];
		foreach ( [ 4, 7 ] as $size ) {
			$source = $this->get_rewrite_shingles( $source_words, $size );
			$draft  = $this->get_rewrite_shingles( $candidate_words, $size );
			$metrics[ 'source_unique_' . $size ]    = count( $source );
			$metrics[ 'candidate_unique_' . $size ] = count( $draft );
			$metrics[ 'shared_' . $size ]           = count( array_intersect_key( $source, $draft ) );
		}
		return $metrics;
	}

	private function rewrite_is_too_similar( $original, $candidate, &$overlap = null ) {
		$overlap     = $this->calculate_rewrite_overlap( $original, $candidate );
		$word_count  = count( $this->get_rewrite_words( $original ) );
		$threshold   = $word_count < 100 ? 0.55 : 0.42;

		return $word_count >= 40 && $overlap >= $threshold;
	}

	private function get_shared_rewrite_phrases( $original, $candidate, $limit = 24 ) {
		$original_words  = $this->get_rewrite_words( $original );
		$candidate_words = $this->get_rewrite_words( $candidate );
		$limit           = max( 1, min( 40, (int) $limit ) );

		if ( count( $original_words ) < 4 || count( $candidate_words ) < 4 ) {
			return [];
		}

		$shared = [];
		foreach ( [ 7, 4 ] as $size ) {
			$left  = $this->get_rewrite_shingles( $original_words, $size );
			$right = $this->get_rewrite_shingles( $candidate_words, $size );
			foreach ( array_keys( array_intersect_key( $left, $right ) ) as $phrase ) {
				$phrase = trim( (string) $phrase );
				if ( '' === $phrase ) {
					continue;
				}
				$shared[ $phrase ] = $size;
			}
		}

		uksort(
			$shared,
			static function ( $a, $b ) use ( $shared ) {
				$size_compare = ( $shared[ $b ] ?? 0 ) <=> ( $shared[ $a ] ?? 0 );
				if ( 0 !== $size_compare ) {
					return $size_compare;
				}
				return strlen( $b ) <=> strlen( $a );
			}
		);

		return array_slice( array_keys( $shared ), 0, $limit );
	}

	private function build_rewrite_retry_context( $base_context, $overlap, $attempt = 2, array $forbidden_phrases = [] ) {
return trim( (string) $base_context );
	}


	private function truncate_rewrite_brief_text( $text, $max_words = 18 ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
		if ( '' === $text ) {
			return '';
		}

		$words = preg_split( '/\s+/u', $text );
		if ( ! is_array( $words ) || count( $words ) <= $max_words ) {
			return $text;
		}

		return implode( ' ', array_slice( $words, 0, max( 1, (int) $max_words ) ) );
	}

	private function extract_rewrite_protected_literals( $html ) {
		$html     = (string) $html;
		$literals = [];

		$patterns = [
			'~<a\b[^>]*href=(?:"[^"]+"|\'[^\']+\')[^>]*>[\s\S]*?</a>~i',
			'~<code\b[^>]*>[\s\S]*?</code>~i',
			'/\[[A-Za-z][^\]\r\n]{0,300}\]/u',
			'~https?://[^\s<>"\']+~iu',
		];

		foreach ( $patterns as $pattern ) {
			if ( preg_match_all( $pattern, $html, $matches ) ) {
				foreach ( $matches[0] as $match ) {
					$match = trim( (string) $match );
					if ( '' !== $match ) {
						$literals[ $match ] = true;
					}
				}
			}
		}

		return array_keys( $literals ); // Caller validates the limit; never silently discard a protected literal.
	}

	/**
	 * Count immutable inline elements in a rewrite. Comparing multisets rather than
	 * mere presence also prevents AI from duplicating or dropping a link/shortcode.
	 * Exact matching is intentionally conservative: if an anchor or embedded item
	 * cannot be safely reconstructed, reject the draft instead of editing it.
	 */
	private function get_rewrite_immutable_fragments( $html ) {
		$patterns = [
			'~<a\b[^>]*>[\s\S]*?</a\s*>~iu',
			'~<(?:code|pre|script|style|iframe|figure|picture|table|blockquote|video|audio|details)\b[^>]*>[\s\S]*?</(?:code|pre|script|style|iframe|figure|picture|table|blockquote|video|audio|details)\s*>~iu',
			'~<(?:img|source|track|embed)\b[^>]*\/?>~iu',
			'/\[[A-Za-z][^\]\r\n]{0,300}\]/u',
			'~https?://[^\s<>"\']+~iu',
		];
		$fragments = [];
		foreach ( $patterns as $type => $pattern ) {
			if ( preg_match_all( $pattern, (string) $html, $matches ) ) {
				foreach ( $matches[0] as $match ) {
					$key = $type . ':' . (string) $match;
					$fragments[ $key ] = ( $fragments[ $key ] ?? 0 ) + 1;
				}
			}
		}
		ksort( $fragments );
		return $fragments;
	}

	private function rewrite_preserves_immutable_fragments( $original, $candidate ) {
		return $this->get_rewrite_immutable_fragments( $original ) === $this->get_rewrite_immutable_fragments( $candidate );
	}


	/**
	 * QA writer receives one opaque reference per occurrence of an inline link.
	 * Raw HTML stays on WordPress; labels are only factual context for the writer.
	 * Derive the plan from the canonical editable projection, never from AI output.
	 */
	private function build_inline_link_plan( $projection, array $block_map ) {
		$segments = $this->extract_gutenberg_assistant_segments( $projection, $block_map );
		if ( is_wp_error( $segments ) ) { return $segments; }
		$plan = [];
		$total = 0;
		foreach ( $segments as $id => $segment ) {
			$inner = (string) $segment['inner'];
			$parts = wp_html_split( $inner );
			$links = [];
			$anchor = null;
			$masked = '';
			foreach ( $parts as $part ) {
				if ( preg_match( '~^<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>$~iu', $part ) ) {
					if ( null !== $anchor || preg_match( '~/\s*>$~', $part ) ) { return $this->inline_link_error(); }
					$anchor = $part;
				} elseif ( preg_match( '~^</a\s*>$~i', $part ) ) {
					if ( null === $anchor || count( $links ) >= 20 || ++$total > 200 ) { return $this->inline_link_error(); }
					$anchor .= $part;
					$label = $this->extract_optimize_reference_text( $anchor );
					if ( '' === $label || strlen( $label ) > 1000 ) { return $this->inline_link_error(); }
					$token = 'SMG_INLINE_LINK_' . strtoupper( substr( hash( 'sha256', (string) $block_map['source_hash'] . '|' . $id . '|' . count( $links ) . '|' . $anchor ), 0, 24 ) ) . '_END';
					$links[ $token ] = [ 'html' => $anchor, 'label' => $label ];
					$masked .= $token;
					$anchor = null;
				} elseif ( null !== $anchor ) {
					$anchor .= $part;
				} else {
					$masked .= $part;
				}
			}
			if ( null !== $anchor ) { return $this->inline_link_error(); }
			if ( $links ) {
				// Reserved prefix must not collide with an actual source string.
				if ( false !== stripos( $projection, 'SMG_INLINE_LINK_' ) ) { return $this->inline_link_error(); }
				$plan[ $id ] = [ 'links' => $links, 'literals' => array_values( array_unique( array_merge( $this->extract_rewrite_protected_literals( $masked ), array_keys( $links ) ) ) ) ];
			}
		}
		return $plan;
	}

	private function inline_link_error() {
		return new WP_Error( 'provider_protected_content_changed', __( 'SEO Magic could not safely preserve an inline link. The original content was kept unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
	}

	private function apply_inline_link_plan_to_writer( array $writer, array $plan ) {
		foreach ( $writer['segments'] as &$segment ) {
			$id = (int) ( $segment['id'] ?? 0 );
			if ( ! isset( $plan[ $id ] ) ) { continue; }
			$segment['protected_literals'] = $plan[ $id ]['literals'];
			$segment['protected_inline_links'] = [];
			foreach ( $plan[ $id ]['links'] as $token => $link ) {
				$segment['protected_inline_links'][] = [ 'token' => $token, 'label' => $link['label'] ];
			}
		}
		unset( $segment );
		return $writer;
	}

	/** Restore exclusively in top-level text nodes of the expected editable leaf. */
	private function restore_inline_link_segments( array $segments, array $plan, $provider_content, array $provider_data ) {
		if ( ! $plan ) { return $segments; }
		$remaining = (string) $provider_content;
		$other_fields = $provider_data;
		unset( $other_fields['improved_content'] );
		if ( false !== stripos( (string) wp_json_encode( $other_fields ), 'SMG_INLINE_LINK_' ) ) { return $this->inline_link_error(); }
		foreach ( $plan as $id => $entry ) {
			if ( ! isset( $segments[ $id ]['inner'] ) ) { return $this->inline_link_error(); }
			$inner = (string) $segments[ $id ]['inner'];
			foreach ( $entry['links'] as $token => $link ) {
				if ( 1 !== substr_count( $provider_content, $token ) || 1 !== substr_count( $inner, $token ) ) { return $this->inline_link_error(); }
				$remaining = str_replace( $token, '', $remaining );
			}
			$parts = wp_html_split( $inner );
			$stack = [];
			$restored = [];
			foreach ( $parts as &$part ) {
				if ( '' === $part ) { continue; }
				if ( '<' === $part[0] ) {
					if ( false !== stripos( $part, 'SMG_INLINE_LINK_' ) ) { return $this->inline_link_error(); }
					// Require balanced, ordinary inline markup around the link. A marker
					// cannot be placed in a tag, comment, hidden element or another link.
					if ( preg_match( '~^</([a-z][a-z0-9]*)\s*>$~i', $part, $tag ) ) {
						if ( array_pop( $stack ) !== strtolower( $tag[1] ) ) { return $this->inline_link_error(); }
					} elseif ( preg_match( '~^<([a-z][a-z0-9]*)\b[^>]*>$~i', $part, $tag ) ) {
						$name = strtolower( $tag[1] );
						if ( ! in_array( $name, [ 'a', 'abbr', 'b', 'br', 'cite', 'code', 'del', 'em', 'i', 'ins', 'kbd', 'mark', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'u', 'var', 'wbr' ], true ) ) { return $this->inline_link_error(); }
						if ( ! in_array( $name, [ 'br', 'wbr' ], true ) ) { $stack[] = $name; }
					} else { return $this->inline_link_error(); }
					continue;
				}
				if ( false === stripos( $part, 'SMG_INLINE_LINK_' ) ) { continue; }
				if ( $stack ) { return $this->inline_link_error(); }
				foreach ( $entry['links'] as $token => $link ) {
					if ( false === strpos( $part, $token ) ) { continue; }
					// No concatenation into a word or another marker. Punctuation is OK.
					if ( 1 !== preg_match( '~(?<![\p{L}\p{M}\p{N}_])' . preg_quote( $token, '~' ) . '(?![\p{L}\p{M}\p{N}_])~u', $part ) ) { return $this->inline_link_error(); }
					$part = str_replace( $token, $link['html'], $part );
					$restored[ $token ] = true;
				}
				if ( false !== stripos( $part, 'SMG_INLINE_LINK_' ) ) { return $this->inline_link_error(); }
			}
			unset( $part );
			if ( $stack || count( $restored ) !== count( $entry['links'] ) ) { return $this->inline_link_error(); }
			$segments[ $id ]['inner'] = implode( '', $parts );
		}
		if ( false !== stripos( html_entity_decode( $remaining, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'SMG_INLINE_LINK_' ) ) { return $this->inline_link_error(); }
		return $segments;
	}

	/** A protected classic-content placeholder must survive exactly once. */
	private function rewrite_preserves_placeholders( $candidate, array $prepared_content ) {
		$fragments = array_merge( $prepared_content['protected_fragments'] ?? [], $prepared_content['persistent_fragments'] ?? [] );
		foreach ( array_keys( $fragments ) as $token ) {
			if ( 1 !== substr_count( (string) $candidate, (string) $token ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A strictly read-only, bounded context for facts outside editable rich-text
	 * leaves. These are NOT blueprint segments: Gutenberg ids must remain 1:1
	 * with the canonical editable block map.
	 */
	private function extract_optimize_reference_text( $html ) {
		$html = preg_replace( '~<(?:script|style|template|textarea)\\b[^>]*>[\\s\\S]*?</(?:script|style|template|textarea)\\s*>~i', ' ', (string) $html );
		$html = preg_replace( '/<!--[\\s\\S]*?-->/', ' ', (string) $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\\s+/u', ' ', (string) $text ) );
	}

	private function get_optimize_attribute_facts( $html ) {
		$results = [];
		if ( preg_match_all( '~<(?:img|iframe|a|source|figure|blockquote)\\b[^>]*>~i', (string) $html, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				foreach ( [ 'alt', 'title', 'cite', 'href', 'src' ] as $name ) {
					if ( preg_match( '~\\b' . $name . '\\s*=\\s*(["\\\'])(.*?)\\1~isu', $tag, $match ) && '' !== trim( $match[2] ) ) {
						$results[] = $name . ': ' . html_entity_decode( $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					}
				}
			}
		}
		return $results;
	}

	private function get_optimize_classic_reference_context( $content ) {
		$references = [];
		// Retain the quotation context even when its paragraph is also editable.
		if ( preg_match_all( '~<(blockquote|figure|table|q)\\b[^>]*>[\\s\\S]*?</\\1\\s*>~i', (string) $content, $context_blocks, PREG_SET_ORDER ) ) {
			foreach ( $context_blocks as $block ) {
				$text = $this->extract_optimize_reference_text( $block[0] );
				if ( '' !== $text ) { $references[] = [ 'type' => 'classic/' . strtolower( $block[1] ), 'text' => $text ]; }
			}
		}
		// Already itemized quoted/figure/table facts must not be repeated in
		// the residual aggregate. Remove their full spans before editable leaves.
		$uncovered = preg_replace( '~<(blockquote|figure|table|q)\\b[^>]*>[\\s\\S]*?</\\1\\s*>~i', ' ', (string) $content );
		$uncovered = preg_replace( '~<(h[1-6]|p|li)\\b[^>]*>[\\s\\S]*?</\\1\\s*>~i', ' ', $uncovered );
		$text = $this->extract_optimize_reference_text( $uncovered );
		if ( '' !== $text ) {
			$references[] = [ 'type' => 'classic/other-visible-content', 'text' => $text ];
		}
		foreach ( $this->get_optimize_attribute_facts( $content ) as $fact ) {
			$references[] = [ 'type' => 'classic/attribute', 'text' => $fact ];
		}
		return $references;
	}

	private function get_optimize_gutenberg_reference_context( $canonical_content ) {
		$references = [];
		// Quotation body can live inside an editable child paragraph. Include it
		// ONCE as supporting quote context without adding an editable segment ID.
		$quote_body = function ( array $blocks ) use ( &$quote_body ) {
			$parts = [];
			foreach ( $blocks as $child ) {
				if ( ! is_array( $child ) ) { continue; }
				$name = (string) ( $child['blockName'] ?? '' );
				if ( in_array( $name, [ 'core/paragraph', 'core/heading', 'core/list-item' ], true ) ) {
					$text = $this->extract_optimize_reference_text( (string) ( $child['innerHTML'] ?? '' ) );
					if ( '' !== $text ) { $parts[] = $text; }
				}
				if ( ! empty( $child['innerBlocks'] ) && is_array( $child['innerBlocks'] ) ) {
					$nested = $quote_body( $child['innerBlocks'] );
					if ( '' !== $nested ) { $parts[] = $nested; }
				}
			}
			return implode( ' ', $parts );
		};
		$walk = function ( array $blocks ) use ( &$walk, &$references, $quote_body ) {
			foreach ( $blocks as $block ) {
				if ( ! is_array( $block ) ) {
					continue;
				}
				$name = (string) ( $block['blockName'] ?? 'classic' );
				if ( ! $this->get_gutenberg_editable_block_parts( $block ) ) {
					$html = (string) ( $block['innerHTML'] ?? '' );
					$full_html = $html;
					// Source fragments in custom/freeform HTML already have editable IDs.
					foreach ( array_reverse( $this->get_gutenberg_editable_html_fragments( $block ) ) as $fragment ) {
						$html = substr_replace( $html, ' ', $fragment['start'], $fragment['length'] );
					}
					$text = $this->extract_optimize_reference_text( $html );
					$is_quote = in_array( $name, [ 'core/quote', 'core/pullquote' ], true );
					$quote_text = '';
					if ( $is_quote ) {
						$body = $quote_body( (array) ( $block['innerBlocks'] ?? [] ) );
						if ( '' === $body ) {
							foreach ( $this->get_gutenberg_editable_html_fragments( $block ) as $fragment ) {
								$part = $this->extract_optimize_reference_text( (string) ( $fragment['inner'] ?? '' ) );
								if ( '' !== $part ) { $body .= ( '' === $body ? '' : ' ' ) . $part; }
							}
						}
						// Keep body plus attribution in one quote record. Never duplicate
						// the citation in a second bare block/attribute record.
						$quote_text = trim( $body . ( '' !== $body && '' !== $text ? ' — ' : '' ) . $text );
						if ( '' !== $quote_text ) {
							$references[] = [ 'type' => $name . '/quotation', 'text' => $quote_text ];
						}
					} elseif ( '' !== $text ) {
						$references[] = [ 'type' => $name, 'text' => $text ];
					}
					foreach ( $this->get_optimize_attribute_facts( $full_html ) as $fact ) {
						// An embedded cite already represented in the quotation is not
						// an independent additional source fact.
						if ( $is_quote && 0 === strpos( $fact, 'cite: ' ) && false !== strpos( $quote_text, substr( $fact, 6 ) ) ) { continue; }
						$references[] = [ 'type' => $name . '/attribute', 'text' => $fact ];
					}
					foreach ( (array) ( $block['attrs'] ?? [] ) as $attr => $value ) {
						if ( in_array( $attr, [ 'alt', 'caption', 'title', 'url', 'href', 'cite' ], true ) && ( is_string( $value ) || is_numeric( $value ) ) && '' !== trim( (string) $value ) ) {
							if ( $is_quote && 'cite' === $attr && false !== strpos( $quote_text, (string) $value ) ) { continue; }
							$references[] = [ 'type' => $name . '/attribute', 'text' => $attr . ': ' . (string) $value ];
						}
					}
				}
				if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};
		$walk( parse_blocks( $canonical_content ) );
		return $references;
	}

	private function get_optimize_acf_reference_context( $post_id ) {
		if ( ! $post_id || ! function_exists( 'get_field_object' ) ) {
			return [];
		}
		$post_type = get_post_type( $post_id );
		$options = get_option( 'smg_settings', [] );
		$selected = (array) ( $options['acf_selected_fields'][ $post_type ] ?? [] );
		$references = [];
		$collect = function ( $value, $label, $depth ) use ( &$collect, &$references ) {
			if ( $depth > 5 || count( $references ) > 64 ) {
				return new WP_Error( 'optimize_source_context_overflow', __( 'Selected ACF data is too complex to rewrite safely. Original content was retained.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
			}
			if ( is_array( $value ) ) {
				foreach ( $value as $key => $child ) {
					$result = $collect( $child, $label . ' / ' . (string) $key, $depth + 1 );
					if ( is_wp_error( $result ) ) { return $result; }
				}
				return true;
			}
			if ( null === $value || '' === $value ) { return true; }
			if ( ! is_scalar( $value ) ) {
				return new WP_Error( 'optimize_source_context_unsupported', __( 'Selected ACF data could not be represented safely. Original content was retained.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
			}
			$text = is_bool( $value ) ? ( $value ? 'true' : 'false' ) : $this->extract_optimize_reference_text( (string) $value );
			if ( '' !== $text ) {
				$references[] = [ 'type' => 'selected_acf', 'text' => $label . ': ' . $text ];
			}
			return true;
		};
		foreach ( $selected as $field_name ) {
			$object = get_field_object( $field_name, $post_id, false );
			if ( ! is_array( $object ) || ! array_key_exists( 'value', $object ) ) { continue; }
			$result = $collect( $object['value'], (string) ( $object['label'] ?? $field_name ), 0 );
			if ( is_wp_error( $result ) ) { return $result; }
		}
		return $references;
	}

	private function validate_optimize_reference_context( array $references ) {
		$encoded = wp_json_encode( $references, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $encoded || count( $references ) > 64 || strlen( $encoded ) > 16000 ) {
			return new WP_Error( 'optimize_source_context_overflow', __( 'The supporting factual context is too large to rewrite safely. Original content was retained.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
		}
		return $encoded;
	}

	/** Exact numeric literals are objectively checkable; prose completeness is not. */
	private function get_optimize_numeric_facts( $text ) {
		$text = preg_replace( '~</?(?:p|div|li|h[1-6]|blockquote|td|th|tr|section|article|br|hr)\b[^>]*>~i', ' ', (string) $text );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// Numeric URL path/query IDs are protected by the literal/link guard, not
		// evidence supporting new numeric claims in article prose.
		$text = preg_replace( '~https?://[^\s<>"\']+~iu', ' ', $text );
		$values = [];
		if ( preg_match_all( '/(?<![\p{L}\p{N}])\d+(?:[.,]\d+)*(?:%|°[CF])?(?![\p{L}\p{N}])/u', $text, $matches ) ) {
			foreach ( $matches[0] as $literal ) { $values[ $literal ] = true; }
		}
		ksort( $values );
		return array_keys( $values );
	}

	private function get_optimize_blueprint_fact_text( $value ) {
		if ( is_array( $value ) ) {
			$parts = [];
			foreach ( $value as $key => $child ) {
				// Structural metadata and R30's copied immutable literals are not
				// semantic facts supplied by the analyst. In particular, an h2 tag
				// must not invent the number 2, or mask an omitted factual 2.
				if ( ! in_array( (string) $key, [ 'id', 'tag', 'protected_literals', 'source_fact_ids', 'reference_fact_ids', 'segment_id' ], true ) ) { $parts[] = $this->get_optimize_blueprint_fact_text( $child ); }
			}
			return implode( ' ', $parts );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	private function get_optimize_reference_fact_text( array $references ) {
		return implode( ' ', array_map( static function ( $reference ) {
			return is_array( $reference ) ? (string) ( $reference['text'] ?? '' ) : '';
		}, $references ) );
	}

	/** Compare exact unique numeric literals in BOTH directions, never invent more. */
	private function optimize_numeric_fact_sets_match( $source, $candidate ) {
		$expected  = $this->get_optimize_numeric_facts( $source );
		$available = $this->get_optimize_numeric_facts( $candidate );
		return [] === array_diff( $expected, $available ) && [] === array_diff( $available, $expected );
	}

	private function optimize_blueprint_keeps_numeric_facts( array $source_segments, array $blueprint, array $reference_context = [] ) {
		// Check editable provenance before the writer is called. A numeric literal
		// present in selected ACF or another read-only reference must NOT conceal
		// its omission from the factual brief of the editable source segment.
		$brief_segments = [];
		foreach ( (array) ( $blueprint['segments'] ?? [] ) as $segment ) {
			if ( ! is_array( $segment ) || ! isset( $segment['id'] ) ) { return false; }
			$id = (int) $segment['id'];
			if ( isset( $brief_segments[ $id ] ) ) { return false; }
			$brief_segments[ $id ] = $segment;
		}
		foreach ( $source_segments as $segment ) {
			$id = (int) ( $segment['id'] ?? 0 );
			if ( ! isset( $brief_segments[ $id ] ) ) { return false; }
			$expected = $this->get_optimize_numeric_facts( (string) ( $segment['text'] ?? '' ) );
			$actual = $this->get_optimize_numeric_facts( $this->get_optimize_blueprint_fact_text( $brief_segments[ $id ] ) );
			if ( [] !== array_diff( $expected, $actual ) ) { return false; }
		}
		// Still reject unsupported additions and numbers missing from references.
		// Unique-set equality is intentional; repeated numbers are not counts.
		$source = implode( ' ', array_map( static function ( $segment ) { return (string) ( $segment['text'] ?? '' ); }, $source_segments ) );
		$source .= ' ' . $this->get_optimize_reference_fact_text( $reference_context );
		return $this->optimize_numeric_fact_sets_match( $source, $this->get_optimize_blueprint_fact_text( $blueprint ) );
	}

	private function optimize_rewrite_keeps_numeric_facts( $source, $candidate, array $source_references = [], array $candidate_references = [] ) {
		// A duplicate literal in a caption/ACF must never mask loss of the same
		// numeric fact in editable prose, nor can surviving prose mask a lost
		// protected/reference fact. Enforce each provenance group independently.
		$editable_missing = array_diff( $this->get_optimize_numeric_facts( $source ), $this->get_optimize_numeric_facts( $candidate ) );
		$source_ref = $this->get_optimize_reference_fact_text( $source_references );
		$candidate_ref = $this->get_optimize_reference_fact_text( $candidate_references );
		return [] === $editable_missing
			&& $this->optimize_numeric_fact_sets_match( $source_ref, $candidate_ref )
			&& $this->optimize_numeric_fact_sets_match( $source . ' ' . $source_ref, $candidate . ' ' . $candidate_ref );
	}

	/** Allowlist numeric-only QA details; never retain prose or provider output. */
	private function sanitize_optimize_numeric_fact_diagnostic( $diagnostic ) {
		$allowed_rules = [
			'editable_source_literal_preservation',
			'reference_literal_set_equality',
			'combined_literal_set_equality',
		];
		if ( ! is_array( $diagnostic ) || ! in_array( $diagnostic['rule'] ?? '', $allowed_rules, true ) ) {
			return null;
		}

		$truncated = ! empty( $diagnostic['truncated'] );
		$sanitize_values = static function ( $values ) use ( &$truncated ) {
			$safe = [];
			foreach ( is_array( $values ) ? $values : [] as $value ) {
				if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
					$truncated = true;
					continue;
				}
				$value = (string) $value;
				if ( strlen( $value ) > 64 || ! preg_match( '/^\d+(?:[.,]\d+)*(?:%|°[CF])?$/u', $value ) ) {
					$truncated = true;
					continue;
				}
				if ( ! in_array( $value, $safe, true ) ) {
					if ( count( $safe ) >= 8 ) {
						$truncated = true;
						break;
					}
					$safe[] = $value;
				}
			}
			return $safe;
		};

		return [
			'rule'           => $diagnostic['rule'],
			'source_only'    => $sanitize_values( $diagnostic['source_only'] ?? [] ),
			'candidate_only' => $sanitize_values( $diagnostic['candidate_only'] ?? [] ),
			'truncated'      => $truncated,
		];
	}

	/** Identify the failing numeric-set comparison without retaining any text. */
	private function get_optimize_numeric_fact_diagnostic( $source, $candidate, array $source_references = [], array $candidate_references = [] ) {
		$editable_source    = $this->get_optimize_numeric_facts( $source );
		$editable_candidate = $this->get_optimize_numeric_facts( $candidate );
		$source_ref         = $this->get_optimize_reference_fact_text( $source_references );
		$candidate_ref      = $this->get_optimize_reference_fact_text( $candidate_references );
		$rule               = '';
		$source_only        = [];
		$candidate_only     = [];

		$editable_missing = array_values( array_diff( $editable_source, $editable_candidate ) );
		if ( [] !== $editable_missing ) {
			$rule           = 'editable_source_literal_preservation';
			$source_only    = $editable_missing;
			$candidate_only = array_values( array_diff( $editable_candidate, $editable_source ) );
		} else {
			$source_ref_values    = $this->get_optimize_numeric_facts( $source_ref );
			$candidate_ref_values = $this->get_optimize_numeric_facts( $candidate_ref );
			if ( ! $this->optimize_numeric_fact_sets_match( $source_ref, $candidate_ref ) ) {
				$rule           = 'reference_literal_set_equality';
				$source_only    = array_values( array_diff( $source_ref_values, $candidate_ref_values ) );
				$candidate_only = array_values( array_diff( $candidate_ref_values, $source_ref_values ) );
			} else {
				$source_all    = $this->get_optimize_numeric_facts( $source . ' ' . $source_ref );
				$candidate_all = $this->get_optimize_numeric_facts( $candidate . ' ' . $candidate_ref );
				if ( $this->optimize_numeric_fact_sets_match( $source . ' ' . $source_ref, $candidate . ' ' . $candidate_ref ) ) {
					return null;
				}
				$rule           = 'combined_literal_set_equality';
				$source_only    = array_values( array_diff( $source_all, $candidate_all ) );
				$candidate_only = array_values( array_diff( $candidate_all, $source_all ) );
			}
		}

		return $this->sanitize_optimize_numeric_fact_diagnostic( [
			'rule'           => $rule,
			'source_only'    => $source_only,
			'candidate_only' => $candidate_only,
		] );
	}

	/**
	 * R34: Stable source-unit IDs, generated independently of the AI. A source
	 * unit is a sentence-sized coverage anchor, NOT proof of semantic equality.
	 * Original wording is sent only to the analyst, never to the final writer.
	 */
	private function build_optimize_source_fact_ledger( array $source_segments, array $references ) {
		$ledger = [];
		$append = function ( $text, $prefix, $source, $segment_id = 0 ) use ( &$ledger ) {
			$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
			if ( '' === $text ) { return true; }
			// Do not split decimals or punctuation that is not followed by whitespace.
			$units = preg_split( '/(?<=[.!?。！？])\s+(?=[\p{L}\p{N}«“"¿¡])/u', $text, -1, PREG_SPLIT_NO_EMPTY );
			if ( ! is_array( $units ) ) { return false; }
			if ( count( $units ) > 16 ) { return false; }
			foreach ( $units as $index => $unit ) {
				$unit = trim( $unit );
				if ( '' === $unit ) { continue; }
				$words = preg_split( '/\s+/u', $unit, -1, PREG_SPLIT_NO_EMPTY );
				if ( ! is_array( $words ) || count( $words ) > 65 ) { return false; }
				$ledger[] = [ 'id' => $prefix . '.f' . ( $index + 1 ), 'source' => $source, 'segment_id' => $segment_id, 'text' => $unit ];
				if ( count( $ledger ) > 96 ) { return false; }
			}
			return true;
		};
		foreach ( $source_segments as $segment ) {
			$id = (int) ( $segment['id'] ?? 0 );
			if ( $id < 1 || ! $append( $segment['text'] ?? '', 's' . $id, 'editable', $id ) ) { return $this->optimize_fact_ledger_error(); }
		}
		foreach ( $references as $index => $reference ) {
			if ( ! is_array( $reference ) || ! isset( $reference['text'] ) || ! $append( $reference['text'], 'r' . ( $index + 1 ), 'reference' ) ) { return $this->optimize_fact_ledger_error(); }
		}
		$json = wp_json_encode( $ledger, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json || strlen( $json ) > 22000 || ! $ledger ) { return $this->optimize_fact_ledger_error(); }
		return $ledger;
	}

	private function optimize_fact_ledger_error() {
		return new WP_Error( 'optimize_fact_ledger_overflow', __( 'This article is too complex for a safe factual rewrite. Your original content was retained.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
	}

	/** Conservative, literal source cues. They demand a typed field, not proof of meaning. */
	private function get_optimize_source_fact_signals( $text ) {
		$text = preg_replace( '~https?://[^\s<>"\']+~iu', ' ', (string) $text );
		// English month names are proper nouns: "May is the launch month" is
		// not a modal. Keep lower-case "may" and a bounded sentence-initial
		// modal form ("May improve", "May not ...") without /i on the token.
		$has_modal_may = (bool) preg_match( '/\bmay\b/u', $text )
			|| (bool) preg_match( '/\bMay\b(?=\s+(?:not|be|have|help|cause|lead|increase|decrease|affect|require|change|result|need|improve|reduce|allow|make|produce|support|work|occur)\b)/iu', $text );
		return [
			'negation' => (bool) preg_match( '/\b(?:not|never|without|no|nunca|sin|jam[aá]s|nicht)\b/iu', $text ),
			'certainty' => $has_modal_may || (bool) preg_match( '/\b(?:might|could|possibly|perhaps|potentially|probable|posible|quiz[aá]s|quiz[aá]|puede|pueden|podr[ií]a|podr[ií]an|podemos|pod[eé]s)\b/iu', $text ),
			'condition' => (bool) preg_match( '/\b(?:if|unless|provided that|whenever|si|salvo|siempre que)\b/iu', $text ),
			'attribution' => (bool) preg_match( '/\b(?:according to|as reported by|de acuerdo con|seg[uú]n)\b/iu', $text ),
		];
	}

	/**
	 * R34.1: narrow, deterministic checks for explicitly visible factual cues.
	 * Only reject observable polarity/certainty/attribution conflicts. PHP cannot
	 * certify that a natural-language brief is semantically equivalent.
	 */
	private function optimize_fact_source_cues_valid( $source, array $entry ) {
		$source = preg_replace( '~https?://[^\s<>"\']+~iu', ' ', html_entity_decode( wp_strip_all_tags( (string) $source ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$signals = $this->get_optimize_source_fact_signals( $source );
		foreach ( $signals as $field => $present ) {
			if ( $present && '' === $entry[ $field ] ) { return false; }
		}
		$uncertain = '/\b(?:may|might|could|possibly|perhaps|potentially|possible|probable|uncertain|quiz[aá]s?|tal vez|posible|puede|podr[ií]a(?:n)?|poss[ií]vel|pode(?:m)?|k[oö]nnte)\b/iu';
		$absolute = '/\b(?:certain(?:ly)?|definitely|inevitably|always|guarantee(?:s|d)?|guaranteed|will definitely|garantiza(?:n|do)?|garantizado|siempre|sin duda|con certeza)\b/iu';
		if ( $signals['certainty'] && ( ! preg_match( $uncertain, $entry['certainty'] ) || preg_match( $absolute, $entry['certainty'] . ' ' . $entry['brief'] ) ) ) { return false; }
		if ( $signals['negation'] && ! preg_match( '/\b(?:not|never|without|no|nunca|sin|jam[aá]s|nicht|n[aã]o|sem)\b/iu', $entry['negation'] ) ) { return false; }
		if ( $signals['condition'] ) {
			$source_has_exception = (bool) preg_match( '/\b(?:unless|except if|salvo|a menos que|excepto si)\b/iu', $source );
			$condition_has_exception = (bool) preg_match( '/\b(?:unless|except if|salvo|a menos que|excepto si)\b/iu', $entry['condition'] );
			if ( $source_has_exception !== $condition_has_exception ) { return false; }
			if ( ! preg_match( '/\b(?:if|unless|provided that|whenever|si|salvo|siempre que|a menos que|when|cuando)\b/iu', $entry['condition'] ) ) { return false; }
			if ( preg_match( $absolute, $entry['condition'] ) && ! preg_match( $absolute, $source ) ) { return false; }
		}
		if ( $signals['attribution'] ) {
			// Keep a named source (or named organization) anchored to its source
			// passage. A newly named authority must not replace it silently.
			if ( ! preg_match_all( '/\b(?:according to|as reported by|de acuerdo con|seg[uú]n)\s+([^,;.!?]+)/iu', $source, $matches ) ) { return false; }
			foreach ( $matches[1] as $source_attribution ) {
				$source_attribution = trim( preg_replace( '/\s+/u', ' ', $source_attribution ) );
				if ( '' !== $source_attribution && ( function_exists( 'mb_stripos' )
					? false === mb_stripos( $entry['attribution'], $source_attribution, 0, 'UTF-8' )
					: false === stripos( $entry['attribution'], $source_attribution ) ) ) { return false; }
			}
		}
		return true;
	}

	/**
	 * Recognize affirmative absolute assurances only. A negated warning such as
	 * "does not guarantee" or "no garantiza" is not an affirmative guarantee;
	 * neither should it authorize a newly affirmative guarantee downstream.
	 * This is deliberately a narrow lexical guard, not semantic equivalence QA.
	 */
	private function get_optimize_affirmative_absolute_cues( $text ) {
		$text = preg_replace( '~https?://[^\s<>"\']+~iu', ' ', $this->extract_optimize_reference_text( (string) $text ) );
		$text = preg_replace( [
			// Common English negations may contain a contraction, article, or
			// passive auxiliary: "doesn't guarantee", "not a guarantee",
			// "cannot be guaranteed". Strip ONLY the locally negated phrase,
			// never the whole sentence, so a subsequent affirmative guarantee
			// remains detectable ("doesn't guarantee X but guarantees Y").
			'/\b(?:not|cannot|can(?:\x27|\x{2019})t|won(?:\x27|\x{2019})t|doesn(?:\x27|\x{2019})t|don(?:\x27|\x{2019})t|didn(?:\x27|\x{2019})t|isn(?:\x27|\x{2019})t|aren(?:\x27|\x{2019})t|wasn(?:\x27|\x{2019})t|weren(?:\x27|\x{2019})t|never)\s+(?:necessarily\s+)?(?:always\s+)?(?:(?:be|an?|any)\s+)?(?:guarantee(?:s|d|ing)?|guaranteed|certainly|definitely|inevitably|always)\b/iu',
			'/\b(?:no|without)\s+(?:absolute\s+)?guarantee(?:s|d)?\b/iu',
			'/\b(?:no|nunca|jam[aá]s|n[aã]o)\s+(?:se\s+)?(?:garantiza(?:n|do)?|garantizado|garantem|garantido|siempre|sempre)\b/iu',
			'/\b(?:sin|sem)\s+garant[ií]a\b/iu',
			'/\b(?:not|no|nunca|jam[aá]s|n[aã]o)\s+(?:always|siempre|sempre|certainly|definitely|inevitably)\b/iu',
		], ' ', $text );
		$cues = [
			'guarantee' => '/\b(?:guarantee(?:s|d|ing)?|garantiza(?:n|do)?|garantizado|garantem|garantido)\b/iu',
			'certainty' => '/\b(?:certainly|definitely|inevitably|sin duda|con certeza|com certeza)\b/iu',
			'always' => '/\b(?:always|siempre|sempre|under\s+any\s+circumstances|in\s+all\s+cases|in\s+every\s+case|without\s+exception|at\s+all\s+times)\b/iu',
		];
		$found = [];
		foreach ( $cues as $category => $pattern ) {
			if ( preg_match( $pattern, $text ) ) { $found[ $category ] = true; }
		}
		return $found;
	}

	/**
	 * QA-only, nonpersistent excerpt of the first rejected absolute statement.
	 * The complete provider response is never logged or returned. This excerpt
	 * is exposed only to an opted-in staging administrator in the AJAX response.
	 */
	private function get_optimize_unsupported_absolute_excerpt( array $source_ledger, $candidate ) {
		$source = '';
		foreach ( $source_ledger as $fact ) {
			if ( 'editable' === ( $fact['source'] ?? '' ) ) { $source .= ' ' . (string) ( $fact['text'] ?? '' ); }
		}
		$source_cues = $this->get_optimize_affirmative_absolute_cues( $source );
		$text = $this->extract_optimize_reference_text( (string) $candidate );
		$sentences = preg_split( '/(?<=[.!?。！？])\s+(?=[\p{L}\p{N}«“"¿¡])/u', $text, 0, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $sentences ) ) { return ''; }
		foreach ( array_slice( $sentences, 0, 96 ) as $sentence ) {
			if ( [] !== array_diff_key( $this->get_optimize_affirmative_absolute_cues( $sentence ), $source_cues ) ) {
				// Bound the value to 320 UTF-8 bytes. Preserve codepoints,
				// including when mbstring is unavailable on the hosting server.
				$excerpt = trim( $sentence );
				if ( function_exists( 'mb_strcut' ) ) { return mb_strcut( $excerpt, 0, 320, 'UTF-8' ); }
				$characters = preg_split( '//u', $excerpt, -1, PREG_SPLIT_NO_EMPTY );
				if ( ! is_array( $characters ) ) { return ''; }
				$limited = '';
				foreach ( $characters as $character ) {
					if ( strlen( $limited ) + strlen( $character ) > 320 ) { break; }
					$limited .= $character;
				}
				return $limited;
			}
		}
		return '';
	}

	/**
	 * Reject only NEW affirmative absolute assurances. This catches some
	 * overclaims, NOT arbitrary invented claims or semantic reversals.
	 */
	private function optimize_rewrite_avoids_new_absolute_claims( array $source_ledger, $candidate ) {
		$source = '';
		foreach ( $source_ledger as $fact ) {
			if ( 'editable' === ( $fact['source'] ?? '' ) ) { $source .= ' ' . (string) ( $fact['text'] ?? '' ); }
		}
		$source_cues = $this->get_optimize_affirmative_absolute_cues( $source );
		$candidate_cues = $this->get_optimize_affirmative_absolute_cues( $candidate );
		return [] === array_diff_key( $candidate_cues, $source_cues );
	}

	/** A claim may not bypass the absolute guard by living outside fact_ledger. */
	private function optimize_blueprint_claims_avoid_new_absolute_assurances( array $claims, array $source_fact_ledger, $segment_id = 0 ) {
		$eligible = [];
		foreach ( $source_fact_ledger as $fact ) {
			if ( 'editable' !== ( $fact['source'] ?? '' ) ) { continue; }
			if ( $segment_id && (int) ( $fact['segment_id'] ?? 0 ) !== (int) $segment_id ) { continue; }
			$eligible[] = $fact;
		}
		foreach ( $claims as $claim ) {
			$candidate = implode( ' ', [ $claim['subject'], $claim['relation'], $claim['object'], $claim['certainty'], $claim['attribution'] ] );
			if ( ! $this->optimize_rewrite_avoids_new_absolute_claims( $eligible, $candidate ) ) { return false; }
		}
		return true;
	}

	/** Validate the independent source IDs; no model-generated ID may replace one. */
	private function normalize_optimize_fact_ledger( $response, array $source_ledger ) {
		$error = function () { return new WP_Error( 'optimize_fact_ledger_incomplete', __( 'The factual brief could not account for every source passage. Your original content was retained.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ); };
		if ( ! is_array( $response ) || count( $response ) !== count( $source_ledger ) ) { return $error(); }
		$expected = [];
		foreach ( $source_ledger as $item ) { $expected[ $item['id'] ] = $item; }
		$normalized = [];
		foreach ( $response as $item ) {
			if ( ! is_array( $item ) || count( $item ) !== 7 || [] !== array_diff( array_keys( $item ), [ 'id', 'kind', 'brief', 'certainty', 'negation', 'condition', 'attribution' ] ) ) { return $error(); }
			$id = $item['id'];
			if ( ! is_string( $id ) || ! isset( $expected[ $id ] ) || isset( $normalized[ $id ] ) || $id !== $source_ledger[ count( $normalized ) ]['id'] ) { return $error(); }
			if ( ! in_array( $item['kind'], [ 'claim', 'example', 'warning', 'step', 'qualifier', 'reference' ], true ) ) { return $error(); }
			$entry = [ 'id' => $id, 'kind' => $item['kind'], 'source' => $expected[ $id ]['source'], 'segment_id' => $expected[ $id ]['segment_id'] ];
			foreach ( [ 'brief' => 32, 'certainty' => 12, 'negation' => 12, 'condition' => 16, 'attribution' => 16 ] as $field => $max ) {
				if ( ! is_string( $item[ $field ] ) ) { return $error(); }
				$value = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $item[ $field ] ) ) );
				$words = preg_split( '/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY );
				if ( ! is_array( $words ) || count( $words ) > $max || ( 'brief' === $field && '' === $value ) ) { return $error(); }
				$entry[ $field ] = $value;
			}
			// R34.1: a filled field is not enough. Check independently observable
			// literal cues against the canonical source unit, not model assertions.
			// This does not claim to prove semantic equivalence of a paraphrase.
			if ( ! $this->optimize_fact_source_cues_valid( $expected[ $id ]['text'], $entry ) ) { return $error(); }
			if ( ! $this->optimize_rewrite_avoids_new_absolute_claims(
				[ [ 'source' => 'editable', 'text' => $expected[ $id ]['text'] ] ],
				$entry['brief'] . ' ' . $entry['certainty'] . ' ' . $entry['condition']
			) ) { return $error(); }
			$normalized[ $id ] = $entry;
		}
		// Preserve source order, including repeated facts and procedural steps.
		$ordered = [];
		foreach ( $source_ledger as $item ) { $ordered[] = $normalized[ $item['id'] ]; }
		return $ordered;
	}

	/** Per-segment provenance cannot be satisfied by another segment or ACF. */
	private function optimize_fact_ids_match( $supplied, array $expected ) {
		return is_array( $supplied ) && array_values( $supplied ) === array_values( $expected );
	}

	/**
	 * Writer self-reported evidence is anchored to actual output. This catches
	 * missing/unknown IDs and invented quotes, but is NOT independent semantic QA.
	 */
	private function optimize_rewrite_fact_coverage_valid( $coverage, array $fact_ledger, $candidate, array $gutenberg_segments = [] ) {
		if ( ! is_array( $coverage ) || count( $coverage ) !== count( $fact_ledger ) ) { return false; }
		$seen = [];
		$text = $this->extract_optimize_reference_text( $candidate );
		foreach ( $fact_ledger as $position => $fact ) {
			$entry = $coverage[ $position ] ?? null;
			if ( ! is_array( $entry ) || count( $entry ) !== 2 || [] !== array_diff( array_keys( $entry ), [ 'id', 'evidence' ] ) || ! is_string( $entry['id'] ) || $entry['id'] !== $fact['id'] || isset( $seen[ $entry['id'] ] ) || ! is_string( $entry['evidence'] ) ) { return false; }
			$seen[ $entry['id'] ] = true;
			$evidence = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $entry['evidence'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
			if ( 'reference' === $fact['source'] ) {
				// Read-only blocks and ACF must never be manufactured as rewritten prose.
				if ( '' !== $evidence ) { return false; }
				continue;
			}
			if ( '' === $evidence || strlen( $evidence ) > 240 || count( preg_split( '/\s+/u', $evidence, -1, PREG_SPLIT_NO_EMPTY ) ) > 32 ) { return false; }
			$haystack = $text;
			if ( $gutenberg_segments && isset( $gutenberg_segments[ $fact['segment_id'] ]['inner'] ) ) {
				$haystack = $this->extract_optimize_reference_text( $gutenberg_segments[ $fact['segment_id'] ]['inner'] );
			} elseif ( $gutenberg_segments ) { return false; }
			if ( function_exists( 'mb_stripos' ) ? false === mb_stripos( $haystack, $evidence, 0, 'UTF-8' ) : false === stripos( $haystack, $evidence ) ) { return false; }
		}
		return true;
	}

	/**
	 * The analyst selects short concrete factual anchors. Check that the final
	 * visible prose retains them in the correct Gutenberg leaf. This is a
	 * literal coverage check, not a semantic equivalence or hallucination test.
	 */
	private function optimize_rewrite_required_terms_valid( array $blueprint, $candidate, array $gutenberg_segments = [] ) {
		$visible = function ( $html ) {
			// Preserve boundaries between block elements, but not inline formatting.
			$html = preg_replace( '~</(?:p|div|li|h[1-6]|blockquote)\s*>|<br\s*/?>~i', ' ', (string) $html );
			return $this->extract_optimize_reference_text( $html );
		};
		$article = $visible( $candidate );
		foreach ( (array) ( $blueprint['segments'] ?? [] ) as $segment ) {
			$terms = (array) ( $segment['required_terms'] ?? [] );
			if ( ! $terms ) { continue; }
			$text = $article;
			if ( $gutenberg_segments ) {
				$id = (int) ( $segment['id'] ?? 0 );
				if ( ! isset( $gutenberg_segments[ $id ]['inner'] ) ) { return false; }
				$text = $visible( $gutenberg_segments[ $id ]['inner'] );
			}
			foreach ( $terms as $term ) {
				if ( ! is_string( $term ) ) { return false; }
				$term = $visible( $term );
				if ( '' === $term ) { return false; }
				// Prevent e.g. "remo" being satisfied by "remoto". For scripts
				// without whitespace segmentation, use literal matching instead.
				$left = preg_match( '/^[\p{Latin}\p{Greek}\p{Cyrillic}\p{N}]/u', $term ) ? '(?<![\p{L}\p{M}\p{N}])' : '';
				$right = preg_match( '/[\p{Latin}\p{Greek}\p{Cyrillic}\p{N}]$/u', $term ) ? '(?![\p{L}\p{M}\p{N}])' : '';
				if ( 1 !== preg_match( '~' . $left . preg_quote( $term, '~' ) . $right . '~iu', $text ) ) { return false; }
			}
		}
		return true;
	}

	private function build_optimize_blueprint_source( $title, $content, $block_map = null ) {
		$segments = [];

		if ( is_array( $block_map ) ) {
			$mapped = $this->extract_gutenberg_assistant_segments( $content, $block_map );
			if ( is_wp_error( $mapped ) ) {
				return $mapped;
			}

			foreach ( $mapped as $id => $segment ) {
				$inner = (string) ( $segment['inner'] ?? '' );
				$text  = html_entity_decode( wp_strip_all_tags( $inner ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$text  = trim( preg_replace( '/\s+/u', ' ', $text ) );
				$segments[] = [
					'id'                 => (int) $id,
					'tag'                => sanitize_key( (string) ( $segment['tag'] ?? 'p' ) ),
					'text'               => $text,
					'protected_literals' => $this->extract_rewrite_protected_literals( $inner ),
				];
			}
		} else {
			$pattern = '~<(h[1-6]|p|li)\b[^>]*>([\s\S]*?)</\1\s*>~i';
			if ( preg_match_all( $pattern, (string) $content, $matches, PREG_SET_ORDER ) ) {
				$id = 0;
				foreach ( $matches as $match ) {
					$inner = (string) $match[2];
					$text  = html_entity_decode( wp_strip_all_tags( $inner ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					$text  = trim( preg_replace( '/\s+/u', ' ', $text ) );
					if ( '' === $text ) {
						continue;
					}
					++$id;
					$segments[] = [
						'id'                 => $id,
						'tag'                => strtolower( (string) $match[1] ),
						'text'               => $text,
						'protected_literals' => $this->extract_rewrite_protected_literals( $inner ),
					];
				}
			}

			if ( empty( $segments ) ) {
				$text = html_entity_decode( wp_strip_all_tags( (string) $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
				if ( '' !== $text ) {
					$segments[] = [
						'id'                 => 1,
						'tag'                => 'p',
						'text'               => $text,
						'protected_literals' => $this->extract_rewrite_protected_literals( $content ),
					];
				}
			}
		}

		if ( empty( $segments ) ) {
			return new WP_Error( 'optimize_blueprint_empty_source', __( 'SEO Magic could not build a factual rewrite source from this content.', 'seo-magico' ) );
		}

		foreach ( $segments as $segment ) {
			if ( count( $segment['protected_literals'] ) > 20 ) {
				return new WP_Error( 'optimize_source_context_overflow', __( 'There are too many protected elements in one passage to rewrite safely. Original content was retained.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
			}
		}
		return [
			'title'    => sanitize_text_field( (string) $title ),
			'segments' => $segments,
		];
	}

	/**
	 * Do not silently truncate a factual blueprint. If any segment or fact cannot
	 * be represented faithfully, keep the original article rather than rewriting
	 * from an incomplete brief. This validation intentionally precedes Gemini's
	 * final writer and has no database side effects.
	 */
	private function normalize_optimize_blueprint( $blueprint, $expected_segments, array $source_fact_ledger = [] ) {
		$invalid = function ( $code = 'optimize_blueprint_incomplete' ) {
			return new WP_Error( $code, __( 'The AI factual brief was incomplete, so SEO Magic kept your original content unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
		};
		$overflow = function () use ( $invalid ) {
			return $invalid( 'optimize_blueprint_overflow' );
		};
		if ( ! is_array( $blueprint ) || ! isset( $blueprint['segments'] ) || ! is_array( $blueprint['segments'] ) || $expected_segments < 1 || count( $blueprint['segments'] ) !== (int) $expected_segments ) {
			return $invalid();
		}
		// The factual schema is deliberately closed: extra facts at ANY level
		// must not disappear before the writer receives the blueprint.
		foreach ( array_keys( $blueprint ) as $key ) {
			if ( ! in_array( $key, [ 'article_goal', 'audience', 'tone', 'global_concepts', 'global_claims', 'examples', 'warnings', 'steps', 'qualifiers', 'segments', 'fact_ledger', 'reference_fact_ids' ], true ) ) {
				return $invalid( 'optimize_blueprint_unsupported_fact' );
			}
		}
		$normalize_phrase = function ( $value, $max_words ) use ( $overflow, $invalid ) {
			if ( ! is_scalar( $value ) ) {
				return $invalid();
			}
			$value = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) );
			if ( '' === $value ) {
				return '';
			}
			$words = preg_split( '/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY );
			if ( ! is_array( $words ) ) {
				return $invalid();
			}
			return count( $words ) > $max_words ? $overflow() : $value;
		};
		$normalize_list = function ( $raw, $max_items, $max_words, $deduplicate = true ) use ( $normalize_phrase, $overflow, $invalid ) {
			if ( ! is_array( $raw ) ) {
				return $invalid();
			}
			$values = [];
			foreach ( $raw as $item ) {
				$value = $normalize_phrase( $item, $max_words );
				if ( is_wp_error( $value ) ) {
					return $value;
				}
				if ( '' === $value ) {
					return $invalid();
				}
				$key = $deduplicate ? ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value ) ) : count( $values );
				$values[ $key ] = $value;
				if ( count( $values ) > $max_items ) {
					return $overflow();
				}
			}
			return array_values( $values );
		};
		$normalize_claims = function ( $raw, $max_items ) use ( $normalize_phrase, $overflow, $invalid ) {
			if ( ! is_array( $raw ) ) {
				return $invalid();
			}
			$out = [];
			foreach ( $raw as $claim ) {
				if ( ! is_array( $claim ) ) {
					return $invalid();
				}
				foreach ( array_keys( $claim ) as $key ) {
				if ( ! in_array( $key, [ 'subject', 'relation', 'object', 'certainty', 'attribution' ], true ) ) {
						return $invalid( 'optimize_blueprint_unsupported_fact' );
					}
				}
				$subject  = $normalize_phrase( $claim['subject'] ?? '', 3 );
				$relation = $normalize_phrase( $claim['relation'] ?? '', 2 );
				$object   = $normalize_phrase( $claim['object'] ?? '', 3 );
			$certainty = $normalize_phrase( $claim['certainty'] ?? '', 12 );
			$attribution = $normalize_phrase( $claim['attribution'] ?? '', 12 );
			foreach ( [ $subject, $relation, $object, $certainty, $attribution ] as $field ) {
					if ( is_wp_error( $field ) ) {
						return $field;
					}
			}
			if ( '' === $subject || '' === $relation || '' === $object ) {
				return $invalid();
				}
			$key = strtolower( $subject . '|' . $relation . '|' . $object . '|' . $certainty . '|' . $attribution );
			$out[ $key ] = [ 'subject' => $subject, 'relation' => $relation, 'object' => $object, 'certainty' => $certainty, 'attribution' => $attribution ];
				if ( count( $out ) > $max_items ) {
					return $overflow();
				}
			}
			return array_values( $out );
		};
		$source_fact_ids = [];
		$reference_fact_ids = [];
		foreach ( $source_fact_ledger as $fact ) {
			if ( 'editable' === $fact['source'] ) { $source_fact_ids[ $fact['segment_id'] ][] = $fact['id']; }
			else { $reference_fact_ids[] = $fact['id']; }
		}
		if ( ! $this->optimize_fact_ids_match( $blueprint['reference_fact_ids'] ?? null, $reference_fact_ids ) ) { return $invalid( 'optimize_fact_ledger_incomplete' ); }
		$fact_ledger = $this->normalize_optimize_fact_ledger( $blueprint['fact_ledger'] ?? null, $source_fact_ledger );
		if ( is_wp_error( $fact_ledger ) ) { return $fact_ledger; }
		$by_id = [];
		$expected_input_id = 1;
		foreach ( $blueprint['segments'] as $segment ) {
			if ( ! is_array( $segment ) || ! isset( $segment['id'] ) ) {
				return $invalid();
			}
			$raw_id = $segment['id'];
			// Permit JSON integer IDs and canonical decimal integer strings only.
			// Reject fractions, scientific notation, booleans and overflowing values
			// instead of silently coercing them to another source segment.
			$valid_id = is_int( $raw_id ) || ( is_string( $raw_id ) && preg_match( '/^[1-9][0-9]*$/D', $raw_id ) && (string) (int) $raw_id === $raw_id );
			if ( ! $valid_id ) {
				return $invalid();
			}
			$id = (int) $raw_id;
			// Never silently sort [2,1] into [1,2]; the returned blueprint must
			// preserve the model's original source-segment order.
			if ( $id !== $expected_input_id++ || $id > (int) $expected_segments || isset( $by_id[ $id ] ) ) {
				return $invalid();
			}
			// Explicit typed factual fields are retained, not silently folded into
			// short concept/claim triples where warnings or examples lose meaning.
			foreach ( array_keys( $segment ) as $key ) {
				if ( ! in_array( $key, [ 'id', 'purpose', 'concepts', 'claims', 'required_terms', 'examples', 'warnings', 'steps', 'qualifiers', 'source_fact_ids' ], true ) ) {
					return $invalid( 'optimize_blueprint_unsupported_fact' );
				}
			}
			if ( ! $this->optimize_fact_ids_match( $segment['source_fact_ids'] ?? null, $source_fact_ids[ $id ] ?? [] ) ) { return $invalid( 'optimize_fact_ledger_incomplete' ); }
			$purpose = $normalize_phrase( $segment['purpose'] ?? '', 3 );
			$concepts = $normalize_list( $segment['concepts'] ?? [], 10, 3 );
			$claims = $normalize_claims( $segment['claims'] ?? [], 8 );
			$terms = $normalize_list( $segment['required_terms'] ?? [], 8, 5 );
			$examples = $normalize_list( $segment['examples'] ?? [], 6, 22 );
			$warnings = $normalize_list( $segment['warnings'] ?? [], 6, 22 );
			$steps = $normalize_list( $segment['steps'] ?? [], 8, 22, false );
			$qualifiers = $normalize_list( $segment['qualifiers'] ?? [], 6, 22 );
			foreach ( [ $purpose, $concepts, $claims, $terms, $examples, $warnings, $steps, $qualifiers ] as $field ) {
				if ( is_wp_error( $field ) ) {
					return $field;
				}
			}
			if ( ! $this->optimize_blueprint_claims_avoid_new_absolute_assurances( $claims, $source_fact_ledger, $id ) ) {
				return $invalid( 'optimize_blueprint_unsupported_fact' );
			}
			if ( empty( $concepts ) && empty( $claims ) && empty( $terms ) && empty( $examples ) && empty( $warnings ) && empty( $steps ) && empty( $qualifiers ) ) {
				return $invalid();
			}
			$by_id[ $id ] = [ 'id' => $id, 'purpose' => $purpose, 'concepts' => $concepts, 'claims' => $claims, 'required_terms' => $terms, 'examples' => $examples, 'warnings' => $warnings, 'steps' => $steps, 'qualifiers' => $qualifiers, 'source_fact_ids' => $source_fact_ids[ $id ] ?? [] ];
		}
		$global_concepts = $normalize_list( $blueprint['global_concepts'] ?? [], 12, 3 );
		$global_claims = $normalize_claims( $blueprint['global_claims'] ?? [], 8 );
		$global_examples = $normalize_list( $blueprint['examples'] ?? [], 6, 22 );
		$global_warnings = $normalize_list( $blueprint['warnings'] ?? [], 6, 22 );
		$global_steps = $normalize_list( $blueprint['steps'] ?? [], 8, 22, false );
		$global_qualifiers = $normalize_list( $blueprint['qualifiers'] ?? [], 6, 22 );
		$article_goal = $normalize_phrase( $blueprint['article_goal'] ?? '', 3 );
		$audience = $normalize_phrase( $blueprint['audience'] ?? '', 3 );
		$tone = $normalize_phrase( $blueprint['tone'] ?? '', 2 );
		foreach ( [ $global_concepts, $global_claims, $global_examples, $global_warnings, $global_steps, $global_qualifiers, $article_goal, $audience, $tone ] as $field ) {
			if ( is_wp_error( $field ) ) {
				return $field;
			}
		}
		if ( ! $this->optimize_blueprint_claims_avoid_new_absolute_assurances( $global_claims, $source_fact_ledger ) ) {
			return $invalid( 'optimize_blueprint_unsupported_fact' );
		}
		return [
			'article_goal' => $article_goal,
			'audience' => $audience,
			'tone' => $tone,
			'global_concepts' => $global_concepts,
			'global_claims' => $global_claims,
			'examples' => $global_examples,
			'warnings' => $global_warnings,
			'steps' => $global_steps,
			'qualifiers' => $global_qualifiers,
			'segments' => array_values( $by_id ),
			'fact_ledger' => $fact_ledger,
			'reference_fact_ids' => $reference_fact_ids,
		];
	}


	/**
	 * Prepare the factual brief that the final writer actually sees.
	 *
	 * For normal HTML/classic content we intentionally remove source-segment identity
	 * and pool the semantic facts. Keeping one brief bucket per source paragraph was
	 * encouraging the model to reconstruct the original paragraph sequence even when
	 * it never saw the source prose. Gutenberg needs segment identity for safe block
	 * reconstruction, so that mode keeps segments.
	 */
	private function build_writer_rewrite_blueprint( array $blueprint, $preserve_segments = false ) {
		if ( $preserve_segments ) {
			$blueprint['mode'] = 'segmented';
			return $blueprint;
		}

		$concept_pool  = (array) ( $blueprint['global_concepts'] ?? [] );
		$claim_pool    = (array) ( $blueprint['global_claims'] ?? [] );
		$term_pool     = [];
		$literal_pool  = [];
		$purpose_pool  = [];
		$typed_pools   = [
			'examples' => (array) ( $blueprint['examples'] ?? [] ),
			'warnings' => (array) ( $blueprint['warnings'] ?? [] ),
			'steps' => (array) ( $blueprint['steps'] ?? [] ),
			'qualifiers' => (array) ( $blueprint['qualifiers'] ?? [] ),
		];

		foreach ( (array) ( $blueprint['segments'] ?? [] ) as $segment ) {
			if ( ! is_array( $segment ) ) {
				continue;
			}
			$concept_pool = array_merge( $concept_pool, (array) ( $segment['concepts'] ?? [] ) );
			$claim_pool   = array_merge( $claim_pool, (array) ( $segment['claims'] ?? [] ) );
			$term_pool    = array_merge( $term_pool, (array) ( $segment['required_terms'] ?? [] ) );
			$literal_pool = array_merge( $literal_pool, (array) ( $segment['protected_literals'] ?? [] ) );
			if ( '' !== trim( (string) ( $segment['purpose'] ?? '' ) ) ) {
				$purpose_pool[] = (string) $segment['purpose'];
			}
			foreach ( array_keys( $typed_pools ) as $kind ) {
				$typed_pools[ $kind ] = array_merge( $typed_pools[ $kind ], (array) ( $segment[ $kind ] ?? [] ) );
			}
		}

		$concept_pool = array_values( array_unique( array_filter( array_map( 'strval', $concept_pool ) ) ) );
		$term_pool    = array_values( array_unique( array_filter( array_map( 'strval', $term_pool ) ) ) );
		foreach ( array_keys( $typed_pools ) as $kind ) {
			// An identical repeated instruction may be a genuine separate step.
			$typed_pools[ $kind ] = 'steps' === $kind ? array_values( $typed_pools[ $kind ] ) : array_values( array_unique( $typed_pools[ $kind ] ) );
		}

		$unique_claims = [];
		foreach ( $claim_pool as $claim ) {
			if ( ! is_array( $claim ) ) {
				continue;
			}
			$subject  = trim( (string) ( $claim['subject'] ?? '' ) );
			$relation = trim( (string) ( $claim['relation'] ?? '' ) );
			$object   = trim( (string) ( $claim['object'] ?? '' ) );
			$certainty = trim( (string) ( $claim['certainty'] ?? '' ) );
			$attribution = trim( (string) ( $claim['attribution'] ?? '' ) );
			if ( '' === $subject || '' === $relation || '' === $object ) {
				continue;
			}
			$key = strtolower( $subject . '|' . $relation . '|' . $object . '|' . $certainty . '|' . $attribution );
			$unique_claims[ $key ] = [
				'subject'  => $subject,
				'relation' => $relation,
				'object'   => $object,
				'certainty' => $certainty,
				'attribution' => $attribution,
			];
		}

		// Never discard later facts just because the pooled brief hit a fixed cap.
		if ( count( $concept_pool ) > 24 || count( $unique_claims ) > 30 || count( $term_pool ) > 16 || count( $typed_pools['examples'] ) > 24 || count( $typed_pools['warnings'] ) > 24 || count( $typed_pools['steps'] ) > 32 || count( $typed_pools['qualifiers'] ) > 24 ) {
			return new WP_Error( 'optimize_blueprint_overflow', __( 'The factual brief is too dense to rewrite safely. SEO Magic kept the original content unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
		}
		return [
			'mode'           => 'pooled',
			'article_goal'   => (string) ( $blueprint['article_goal'] ?? '' ),
			'audience'       => (string) ( $blueprint['audience'] ?? '' ),
			'tone'           => (string) ( $blueprint['tone'] ?? '' ),
			'concept_pool'   => $concept_pool,
			'claim_pool'     => array_values( $unique_claims ),
			'required_terms'    => $term_pool,
			'protected_literals' => array_values( array_unique( array_filter( array_map( 'strval', $literal_pool ) ) ) ),
			'segment_purposes' => $purpose_pool,
			'fact_ledger' => (array) ( $blueprint['fact_ledger'] ?? [] ),
			'reference_fact_ids' => (array) ( $blueprint['reference_fact_ids'] ?? [] ),
			'examples'       => $typed_pools['examples'],
			'warnings'       => $typed_pools['warnings'],
			'steps'          => $typed_pools['steps'],
			'qualifiers'     => $typed_pools['qualifiers'],
		];
	}

	private function build_empty_gutenberg_rewrite_template( $content, array $tokens ) {
		$template = (string) $content;
		foreach ( $tokens as $token ) {
			$start = preg_quote( (string) ( $token['start'] ?? '' ), '~' );
			$end   = preg_quote( (string) ( $token['end'] ?? '' ), '~' );
			if ( '' === $start || '' === $end ) {
				continue;
			}
			$template = preg_replace( '~' . $start . '[\s\S]*?' . $end . '~', (string) $token['start'] . (string) $token['end'], $template, 1 );
		}
		return trim( (string) $template );
	}

	private function get_assistant_allowed_html() {
		static $allowed_html = null;

		if ( null !== $allowed_html ) {
			return $allowed_html;
		}

		$allowed_html = wp_kses_allowed_html( 'post' );
		$common_attrs = [
			'class'       => true,
			'id'          => true,
			'title'       => true,
			'style'       => true,
			'align'       => true,
			'role'        => true,
			'aria-label'  => true,
			'aria-hidden' => true,
		];

		foreach ( [ 'p', 'div', 'span', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'blockquote', 'pre' ] as $tag ) {
			$allowed_html[ $tag ] = array_merge( $allowed_html[ $tag ] ?? [], $common_attrs );
		}

		$allowed_html['a'] = array_merge(
			$allowed_html['a'] ?? [],
			$common_attrs,
			[
				'href'     => true,
				'target'   => true,
				'rel'      => true,
				'download' => true,
			]
		);

		$allowed_html['img'] = array_merge(
			$allowed_html['img'] ?? [],
			$common_attrs,
			[
				'src'           => true,
				'alt'           => true,
				'width'         => true,
				'height'        => true,
				'srcset'        => true,
				'sizes'         => true,
				'loading'       => true,
				'decoding'      => true,
				'fetchpriority' => true,
			]
		);

		$allowed_html['picture'] = $common_attrs;
		$allowed_html['figure']  = $common_attrs;
		$allowed_html['figcaption'] = $common_attrs;
		$allowed_html['summary'] = $common_attrs;
		$allowed_html['caption'] = array_merge( $allowed_html['caption'] ?? [], $common_attrs );
		$allowed_html['colgroup'] = $common_attrs;
		$allowed_html['col'] = [
			'span'  => true,
			'width' => true,
			'style' => true,
			'class' => true,
		];

		$allowed_html['source'] = array_merge(
			$common_attrs,
			[
				'src'    => true,
				'srcset' => true,
				'sizes'  => true,
				'type'   => true,
				'media'  => true,
				'width'  => true,
				'height' => true,
			]
		);

		$allowed_html['video'] = array_merge(
			$common_attrs,
			[
				'src'          => true,
				'poster'       => true,
				'width'        => true,
				'height'       => true,
				'preload'      => true,
				'controls'     => true,
				'controlslist' => true,
				'autoplay'     => true,
				'muted'        => true,
				'loop'         => true,
				'playsinline'  => true,
			]
		);

		$allowed_html['track'] = [
			'kind'    => true,
			'src'     => true,
			'srclang' => true,
			'label'   => true,
			'default' => true,
		];

		$allowed_html['iframe'] = array_merge(
			$common_attrs,
			[
				'src'             => true,
				'width'           => true,
				'height'          => true,
				'name'            => true,
				'loading'         => true,
				'allow'           => true,
				'allowfullscreen' => true,
				'referrerpolicy'  => true,
				'sandbox'         => true,
				'frameborder'     => true,
			]
		);

		$allowed_html['details'] = array_merge(
			$common_attrs,
			[
				'open' => true,
			]
		);

		$allowed_html['th'] = array_merge(
			$allowed_html['th'] ?? [],
			[
				'colspan' => true,
				'rowspan' => true,
				'scope'   => true,
			]
		);

		$allowed_html['td'] = array_merge(
			$allowed_html['td'] ?? [],
			[
				'colspan' => true,
				'rowspan' => true,
			]
		);

		return $allowed_html;
	}

	private function protect_content_fragments( $content, array $patterns, array &$fragments, $token_prefix = 'SMG_PROTECTED_BLOCK_' ) {
		foreach ( $patterns as $pattern ) {
			$content = preg_replace_callback(
				$pattern,
				function ( $matches ) use ( &$fragments, $token_prefix ) {
					$token              = '%%' . $token_prefix . count( $fragments ) . '%%';
					$fragments[ $token ] = $matches[0];
					return "\n\n{$token}\n\n";
				},
				$content
			);
		}

		return $content;
	}

	private function restore_content_fragments( $content, array $fragments ) {
		if ( empty( $fragments ) ) {
			return $content;
		}

		foreach ( $fragments as $token => $original_markup ) {
			$content = str_replace( $token, $original_markup, $content );
		}

		return $content;
	}

	private function strip_gutenberg_block_comments( $content ) {
		$content = preg_replace( '/<!--\s*\/wp:[^>]*?-->\s*/i', '', $content );
		$content = preg_replace( '/<!--\s*wp:[^>]*?-->\s*/i', '', $content );
		return $content;
	}


	private function is_gutenberg_block_content( $content ) {
		return is_string( $content )
			&& '' !== trim( $content )
			&& function_exists( 'has_blocks' )
			&& function_exists( 'parse_blocks' )
			&& function_exists( 'serialize_blocks' )
			&& has_blocks( $content );
	}

	/**
	 * Return the editable rich-text wrapper for a safe Gutenberg leaf block.
	 * Structural/container blocks are intentionally never rewritten by Content Assistant.
	 */
	private function get_gutenberg_editable_block_parts( array $block ) {
		if ( ! empty( $block['innerBlocks'] ) ) {
			return null;
		}

		$block_name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$tag        = '';

		if ( 'core/paragraph' === $block_name ) {
			$tag = 'p';
		} elseif ( 'core/list-item' === $block_name ) {
			$tag = 'li';
		} elseif ( 'core/heading' === $block_name ) {
			$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
			if ( preg_match( '/^\s*<(h[1-6])\b/i', $html, $heading_match ) ) {
				$tag = strtolower( $heading_match[1] );
			}
		}

		if ( '' === $tag ) {
			return null;
		}

		$html    = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		$pattern = '~^(\s*<' . preg_quote( $tag, '~' ) . '\b[^>]*>)([\s\S]*)(</' . preg_quote( $tag, '~' ) . '>\s*)$~i';
		if ( ! preg_match( $pattern, $html, $matches ) ) {
			return null;
		}

		// Empty layout placeholders stay untouched. TinyMCE may legitimately remove
		// empty elements, so they must never be required for the safety map.
		$plain_text  = html_entity_decode( wp_strip_all_tags( $matches[2] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$plain_inner = preg_replace( '/[\x{00A0}\s]+/u', '', (string) $plain_text );
		if ( '' === $plain_inner ) {
			return null;
		}
		if ( in_array( $tag, [ 'p', 'li' ], true ) && preg_match( "/\\b(?:do\\s+not|don['’]t|never|must\\s+not|should\\s+not)\\b/iu", $plain_text ) ) {
			// Prohibitions are safety instructions, not stylistic prose. Leave
			// them on the canonical server-side block tree rather than risk
			// changing the action or condition during a rewrite.
			return null;
		}

		return [
			'tag'    => $tag,
			'prefix' => $matches[1],
			'inner'  => $matches[2],
			'suffix' => $matches[3],
		];
	}

	/**
	 * Return editable text fragments from legacy/raw core blocks without exposing
	 * their structural HTML to TinyMCE. Offsets refer to the canonical innerHTML
	 * and are used only server-side when the text is reinserted.
	 */
	private function get_gutenberg_editable_html_fragments( array $block ) {
		if ( ! empty( $block['innerBlocks'] ) ) {
			return [];
		}

		$block_name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$supported  = [ '', 'core/freeform', 'core/html', 'core/list', 'core/quote', 'core/pullquote' ];
		if ( ! in_array( $block_name, $supported, true ) ) {
			return [];
		}

		$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		if ( '' === trim( $html ) ) {
			return [];
		}

		$pattern = '~<(p|h[1-6]|li)\b[^>]*>([\s\S]*?)</\1\s*>~i';
		if ( ! preg_match_all( $pattern, $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return [];
		}

		$protected_ranges = [];
		$protected_pattern = '~<!--[\s\S]*?-->|<(script|style|pre|code|template|textarea)\b[^>]*>[\s\S]*?</\1\s*>~i';
		if ( preg_match_all( $protected_pattern, $html, $protected_matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $protected_matches as $protected_match ) {
				$protected_ranges[] = [
					'start' => (int) $protected_match[0][1],
					'end'   => (int) $protected_match[0][1] + strlen( (string) $protected_match[0][0] ),
				];
			}
		}

		$fragments = [];
		foreach ( $matches as $match ) {
			$full        = (string) $match[0][0];
			$full_offset = (int) $match[0][1];
			$tag         = strtolower( (string) $match[1][0] );
			$inner       = (string) $match[2][0];
			$inner_start = (int) $match[2][1] - $full_offset;
			$is_protected = false;
			foreach ( $protected_ranges as $protected_range ) {
				if ( $full_offset >= $protected_range['start'] && $full_offset < $protected_range['end'] ) {
					$is_protected = true;
					break;
				}
			}
			if ( $is_protected ) {
				continue;
			}

			$plain_inner = html_entity_decode( wp_strip_all_tags( $inner ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$plain_inner = preg_replace( '/[\x{00A0}\s]+/u', '', (string) $plain_inner );
			if ( '' === $plain_inner ) {
				continue;
			}

			// A list item containing nested block-level markup is structural, not a
			// safe rich-text leaf. Its inner text remains untouched in the source.
			if ( 'li' === $tag && preg_match( '/<(?:address|article|aside|blockquote|details|div|h[1-6]|li|ol|p|pre|section|table|ul)\b/i', $inner ) ) {
				continue;
			}

			$fragments[] = [
				'tag'    => $tag,
				'start'  => $full_offset,
				'length' => strlen( $full ),
				'prefix' => substr( $full, 0, $inner_start ),
				'inner'  => $inner,
				'suffix' => substr( $full, $inner_start + strlen( $inner ) ),
			];
		}

		return $fragments;
	}

	private function render_gutenberg_html_fragment_projection( array $fragments ) {
		$projection = '';
		$list_open  = false;

		foreach ( $fragments as $fragment ) {
			$is_list_item = 'li' === $fragment['tag'];
			if ( $is_list_item && ! $list_open ) {
				$projection .= "<ul>\n";
				$list_open = true;
			} elseif ( ! $is_list_item && $list_open ) {
				$projection .= "</ul>\n";
				$list_open = false;
			}

			$projection .= '<' . $fragment['tag'] . '>' . $fragment['inner'] . '</' . $fragment['tag'] . ">\n";
		}

		if ( $list_open ) {
			$projection .= "</ul>\n";
		}

		return $projection;
	}

	private function get_gutenberg_projection_outline( $content ) {
		$outline = [];
		if ( preg_match_all( '/<(p|h[1-6]|ul|ol|li)\b/i', (string) $content, $matches ) ) {
			foreach ( $matches[1] as $tag ) {
				$outline[] = strtolower( (string) $tag );
			}
		}

		return $outline;
	}

	/**
	 * Build the editor projection and its out-of-band map from parse_blocks().
	 * TinyMCE receives only editable rich-text leaves; canonical block wrappers,
	 * attributes and non-text blocks never enter the editable HTML contract.
	 */
	private function render_gutenberg_assistant_blocks( array $blocks, array $parent_path, array &$editable ) {
		$projection = '';

		foreach ( $blocks as $block_index => $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$path  = array_merge( $parent_path, [ (int) $block_index ] );
			$block_name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			// Keep attributed quotations wholly outside the editable projection.
			// Rewriting a quote body while retaining its original cite would
			// misattribute generated wording to the cited source.
			if ( in_array( $block_name, [ 'core/quote', 'core/pullquote' ], true ) ) {
				continue;
			}

			$parts = $this->get_gutenberg_editable_block_parts( $block );
			if ( $parts ) {
				$editable[] = [
					'path' => $path,
					'mode' => 'block',
					'tag'  => $parts['tag'],
				];
				$projection .= '<' . $parts['tag'] . '>' . $parts['inner'] . '</' . $parts['tag'] . ">\n";
				continue;
			}

			$html_fragments = $this->get_gutenberg_editable_html_fragments( $block );
			if ( ! empty( $html_fragments ) ) {
				foreach ( $html_fragments as $fragment_index => $fragment ) {
					$editable[] = [
						'path'     => $path,
						'mode'     => 'fragment',
						'fragment' => (int) $fragment_index,
						'tag'      => $fragment['tag'],
					];
				}
				$projection .= $this->render_gutenberg_html_fragment_projection( $html_fragments );
				continue;
			}

			if ( empty( $block['innerBlocks'] ) || ! is_array( $block['innerBlocks'] ) ) {
				continue;
			}

			$children = $this->render_gutenberg_assistant_blocks( $block['innerBlocks'], $path, $editable );
			if ( '' === trim( $children ) ) {
				continue;
			}

			if ( 'core/list' === ( $block['blockName'] ?? '' ) ) {
				$list_tag    = ! empty( $block['attrs']['ordered'] ) ? 'ol' : 'ul';
				$projection .= '<' . $list_tag . ">\n" . $children . '</' . $list_tag . ">\n";
			} else {
				$projection .= $children;
			}
		}

		return $projection;
	}

	private function build_gutenberg_assistant_state( $content, $post_id = 0 ) {
		$editable   = [];
		$projection = $this->render_gutenberg_assistant_blocks( parse_blocks( $content ), [], $editable );
		$projection = trim( str_replace( [ "\r\n", "\r" ], "\n", $projection ) );

		return [
			'content'   => $projection,
			'block_map' => [
				'version'     => 2,
				'post_id'     => (int) $post_id,
				'source_hash' => hash( 'sha256', (string) $content ),
				'editable'    => $editable,
				'outline'     => $this->get_gutenberg_projection_outline( $projection ),
			],
		];
	}

	/**
	 * Public read-only state builder used by the initial PHP render and AJAX load.
	 */
	public function get_gutenberg_assistant_state( $content, $post_id = 0 ) {
		if ( smg_elementor_is_builder_page( $post_id ) ) return smg_elementor_assistant_state( $post_id );
		if ( ! $this->is_gutenberg_block_content( $content ) ) {
			return [
				'content'   => $this->normalize_assistant_content_for_editor( $content ),
				'block_map' => null,
			];
		}

		return $this->build_gutenberg_assistant_state( $content, $post_id );
	}

	private function get_requested_gutenberg_block_map() {
		if ( ! isset( $_POST['block_map'] ) || ! is_string( $_POST['block_map'] ) ) {
			return null;
		}

		$map = json_decode( (string) wp_unslash( $_POST['block_map'] ), true );
		return is_array( $map ) ? $map : null;
	}

	private function validate_gutenberg_assistant_map( $canonical_content, $post_id, $received_map ) {
		if ( ! is_array( $received_map ) ) {
			return new WP_Error( 'smg_block_map_missing', __( 'SEO Magic protected the Gutenberg layout because the block map was missing. Reload the post in Content Assistant and try again.', 'seo-magico' ) );
		}

		$expected_map = $this->build_gutenberg_assistant_state( $canonical_content, $post_id )['block_map'];
		$source_hash  = isset( $received_map['source_hash'] ) ? (string) $received_map['source_hash'] : '';
		$map_matches  = 2 === (int) ( $received_map['version'] ?? 0 )
			&& (int) ( $received_map['post_id'] ?? 0 ) === (int) $post_id
			&& 64 === strlen( $source_hash )
			&& hash_equals( $expected_map['source_hash'], $source_hash )
			&& wp_json_encode( $received_map['editable'] ?? null ) === wp_json_encode( $expected_map['editable'] )
			&& wp_json_encode( $received_map['outline'] ?? null ) === wp_json_encode( $expected_map['outline'] );

		if ( ! $map_matches ) {
			return new WP_Error( 'smg_block_map_mismatch', __( 'SEO Magic protected the Gutenberg layout because the source block structure changed. Reload the post in Content Assistant and try again.', 'seo-magico' ) );
		}

		return $expected_map;
	}

	private function extract_gutenberg_assistant_segments( $content, array $block_map ) {
		$content = (string) $content;

		// The projection never contains these structural/media elements. Their
		// presence means the editor structure was changed, not merely normalized.
		if ( preg_match( '/<!--\s*\/?wp:|<(?:address|article|aside|audio|blockquote|button|canvas|details|div|dl|embed|fieldset|figure|form|hr|iframe|img|nav|object|pre|section|table|video)\b/i', $content ) ) {
			return new WP_Error( 'smg_block_map_mismatch', __( 'SEO Magic protected the Gutenberg layout because the editable block structure changed. Make structural block changes in the WordPress editor, then reload Content Assistant.', 'seo-magico' ) );
		}

		if ( wp_json_encode( $this->get_gutenberg_projection_outline( $content ) ) !== wp_json_encode( $block_map['outline'] ) ) {
			return new WP_Error( 'smg_block_map_mismatch', __( 'SEO Magic protected the Gutenberg layout because the editable block structure changed. Make structural block changes in the WordPress editor, then reload Content Assistant.', 'seo-magico' ) );
		}

		$pattern = '~<(p|h[1-6]|li)\b[^>]*>([\s\S]*?)</\1\s*>~i';
		if ( ! preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
			return new WP_Error( 'smg_block_map_mismatch', __( 'SEO Magic protected the Gutenberg layout because the editable block structure changed. Make structural block changes in the WordPress editor, then reload Content Assistant.', 'seo-magico' ) );
		}

		$editable = $block_map['editable'];
		if ( count( $matches ) !== count( $editable ) ) {
			return new WP_Error( 'smg_block_map_mismatch', __( 'SEO Magic protected the Gutenberg layout because the editable block structure changed. Make structural block changes in the WordPress editor, then reload Content Assistant.', 'seo-magico' ) );
		}

		$segments = [];
		foreach ( $matches as $position => $match ) {
			$tag = strtolower( (string) $match[1] );
			if ( $tag !== (string) $editable[ $position ]['tag'] ) {
				return new WP_Error( 'smg_block_map_mismatch', __( 'SEO Magic protected the Gutenberg layout because the editable block structure changed. Make structural block changes in the WordPress editor, then reload Content Assistant.', 'seo-magico' ) );
			}

			$segments[ $position + 1 ] = [
				'tag'   => $tag,
				'inner' => $match[2],
			];
		}

		return $segments;
	}

	/**
	 * Add stable, non-HTML boundaries only for the provider round trip. These
	 * tokens never enter TinyMCE or saved post content and let the backend ignore
	 * any wrapper HTML the provider adds around otherwise valid rewritten text.
	 */
	private function build_gutenberg_ai_projection( $content, array $block_map, array &$tokens ) {
		$segments = $this->extract_gutenberg_assistant_segments( $content, $block_map );
		if ( is_wp_error( $segments ) ) {
			return $segments;
		}

		$position = 0;
		$seed     = strtoupper( substr( hash( 'sha256', (string) ( $block_map['source_hash'] ?? '' ) . '|provider-segments' ), 0, 12 ) );
		$pattern  = '~(<(p|h[1-6]|li)\b[^>]*>)([\s\S]*?)(</\2\s*>)~i';
		$result   = preg_replace_callback(
			$pattern,
			function ( $matches ) use ( &$position, &$tokens, $segments, $seed ) {
				++$position;
				if ( ! isset( $segments[ $position ] ) ) {
					return $matches[0];
				}

				$token_id = $seed . '_' . str_pad( (string) $position, 6, '0', STR_PAD_LEFT );
				$start    = '%%SMG_EDIT_' . $token_id . '_START%%';
				$end      = '%%SMG_EDIT_' . $token_id . '_END%%';
				$tokens[ $position ] = [
					'start' => $start,
					'end'   => $end,
					'tag'   => $segments[ $position ]['tag'],
				];

				return $matches[1] . $start . $matches[3] . $end . $matches[4];
			},
			(string) $content
		);

		if ( ! is_string( $result ) || $position !== count( $segments ) || count( $tokens ) !== count( $segments ) ) {
			return new WP_Error( 'smg_block_map_mismatch', __( 'SEO Magic could not prepare the protected Gutenberg text segments.', 'seo-magico' ) );
		}

		return $result;
	}

	private function response_contains_gutenberg_ai_token( $content, array $tokens ) {
		foreach ( $tokens as $token ) {
			if ( false !== strpos( (string) $content, $token['start'] ) || false !== strpos( (string) $content, $token['end'] ) ) {
				return true;
			}
		}

		return false;
	}

	private function make_gutenberg_failure_diagnostic( $code, $segment_index = null, $segment_type = null ) {
		$allowed_codes = [ 'marker_missing', 'marker_duplicate', 'marker_order', 'marker_nesting', 'structural_html', 'segment_type', 'map', 'serialization' ];
		if ( ! in_array( $code, $allowed_codes, true ) ) {
			return null;
		}

		$index = null;
		if ( is_int( $segment_index ) && $segment_index > 0 && $segment_index <= 10000 ) {
			$index = $segment_index;
		} elseif ( is_string( $segment_index ) && preg_match( '/^[1-9][0-9]{0,4}$/', $segment_index ) && (int) $segment_index <= 10000 ) {
			$index = (int) $segment_index;
		}
		$allowed_types = [ 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li' ];
		$type = is_string( $segment_type ) && in_array( strtolower( $segment_type ), $allowed_types, true )
			? strtolower( $segment_type )
			: null;

		return [ 'code' => $code, 'segment_index' => $index, 'segment_type' => $type ];
	}

	private function make_gutenberg_segment_error( $message, $diagnostic_code, $segment_index = null, $segment_type = null ) {
		return new WP_Error(
			'smg_provider_segment_mismatch',
			$message,
			[ 'qa_gutenberg_diagnostic' => $this->make_gutenberg_failure_diagnostic( $diagnostic_code, $segment_index, $segment_type ) ]
		);
	}

	private function get_gutenberg_failure_diagnostic( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return null;
		}

		$data = $error->get_error_data();
		$data = is_array( $data ) ? $data : [];
		$diagnostic = $data['qa_gutenberg_diagnostic'] ?? null;
		if ( is_array( $diagnostic ) && isset( $diagnostic['code'] ) ) {
			return $this->make_gutenberg_failure_diagnostic(
				(string) $diagnostic['code'],
				$diagnostic['segment_index'] ?? null,
				$diagnostic['segment_type'] ?? null
			);
		}

		$error_code = (string) $error->get_error_code();
		if ( in_array( $error_code, [ 'smg_block_map_missing', 'smg_block_map_mismatch' ], true ) ) {
			return $this->make_gutenberg_failure_diagnostic( 'map' );
		}
		if ( 'smg_block_serialize_failed' === $error_code ) {
			return $this->make_gutenberg_failure_diagnostic( 'serialization' );
		}

		return null;
	}

	/**
	 * Recover rewritten rich text by token ID, independent of provider wrapper
	 * tags or order. Only inline HTML between a complete matching pair is accepted.
	 */
	private function extract_gutenberg_ai_segments( $content, array $block_map, array $tokens ) {
		$content  = (string) $content;
		$editable = $block_map['editable'] ?? [];
		if ( count( $tokens ) !== count( $editable ) || empty( $tokens ) ) {
			$index = min( count( $tokens ), count( $editable ) ) + 1;
			$type = $editable[ $index - 1 ]['tag'] ?? null;
			return $this->make_gutenberg_segment_error( __( 'The AI response did not contain the complete protected Gutenberg text set.', 'seo-magico' ), 'map', $index, $type );
		}

		$segments = [];
		foreach ( $tokens as $position => $token ) {
			$start = (string) $token['start'];
			$end   = (string) $token['end'];
			$start_count = substr_count( $content, $start );
			$end_count   = substr_count( $content, $end );
			if ( 1 !== $start_count || 1 !== $end_count ) {
				$diagnostic_code = ( $start_count > 1 || $end_count > 1 ) ? 'marker_duplicate' : 'marker_missing';
				$expected_tag = (string) ( $editable[ $position - 1 ]['tag'] ?? '' );
				return $this->make_gutenberg_segment_error( __( 'The AI response did not preserve every protected Gutenberg text boundary.', 'seo-magico' ), $diagnostic_code, $position, $expected_tag );
			}

			$start_offset = strpos( $content, $start );
			$inner_start  = $start_offset + strlen( $start );
			$end_offset   = strpos( $content, $end, $inner_start );
			if ( false === $end_offset ) {
				$expected_tag = (string) ( $editable[ $position - 1 ]['tag'] ?? '' );
				return $this->make_gutenberg_segment_error( __( 'The AI response returned invalid protected Gutenberg text boundaries.', 'seo-magico' ), 'marker_order', $position, $expected_tag );
			}

			$inner = substr( $content, $inner_start, $end_offset - $inner_start );
			foreach ( $tokens as $other_position => $other_token ) {
				$other_start_offset = strpos( $inner, (string) $other_token['start'] );
				$other_end_offset   = strpos( $inner, (string) $other_token['end'] );
				$other_start_inside = false !== $other_start_offset;
				$other_end_inside   = false !== $other_end_offset;
				if ( $other_start_inside || $other_end_inside ) {
					$nested = $other_start_inside && $other_end_inside && $other_start_offset < $other_end_offset;
					$expected_tag = (string) ( $editable[ $other_position - 1 ]['tag'] ?? '' );
					return $this->make_gutenberg_segment_error(
						__( 'The AI response nested or reordered protected Gutenberg text boundaries.', 'seo-magico' ),
						$nested ? 'marker_nesting' : 'marker_order',
						$other_position,
						$expected_tag
					);
				}
			}

			// Some providers place the boundary pair outside one redundant block
			// wrapper. Unwrap that one element; reject every other structural tag.
			if ( preg_match( '~^\s*<(p|h[1-6]|li)\b[^>]*>([\s\S]*)</\1\s*>\s*$~i', $inner, $wrapper_match ) ) {
				$inner = $wrapper_match[2];
			}
			if ( preg_match( '/<!--\s*\/?wp:|<(?:address|article|aside|audio|blockquote|button|canvas|details|dialog|div|dl|embed|fieldset|figcaption|figure|footer|form|h[1-6]|header|hr|iframe|img|li|main|nav|object|ol|p|picture|pre|script|section|source|style|summary|svg|table|template|textarea|track|ul|video)\b/i', $inner ) ) {
				$expected_tag = (string) ( $editable[ $position - 1 ]['tag'] ?? '' );
				return $this->make_gutenberg_segment_error( __( 'The AI response inserted structural HTML inside protected Gutenberg text.', 'seo-magico' ), 'structural_html', $position, $expected_tag );
			}

			$expected_tag = (string) ( $editable[ $position - 1 ]['tag'] ?? '' );
			if ( '' === $expected_tag ) {
				return $this->make_gutenberg_segment_error( __( 'The AI response no longer matches the protected Gutenberg text map.', 'seo-magico' ), 'map', $position );
			}
			if ( $expected_tag !== (string) $token['tag'] ) {
				return $this->make_gutenberg_segment_error( __( 'The AI response no longer matches the protected Gutenberg text map.', 'seo-magico' ), 'segment_type', $position, $expected_tag );
			}

			$segments[ $position ] = [
				'tag'   => $expected_tag,
				'inner' => $inner,
			];
		}

		return $segments;
	}

	private function apply_gutenberg_assistant_segments( array &$blocks, array $segments, &$index, &$error, &$diagnostic = null, $preserve_unchanged = false ) {
		foreach ( $blocks as &$block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$block_name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			if ( in_array( $block_name, [ 'core/quote', 'core/pullquote' ], true ) ) {
				continue;
			}

			$parts = $this->get_gutenberg_editable_block_parts( $block );
			if ( $parts ) {
				++$index;
				if ( ! isset( $segments[ $index ] ) || $parts['tag'] !== $segments[ $index ]['tag'] ) {
					$error = true;
					$diagnostic = $this->make_gutenberg_failure_diagnostic( 'map', $index, $parts['tag'] );
					break;
				}

				if ( $preserve_unchanged && (string) $segments[$index]['inner'] === (string) $parts['inner'] ) { continue; }
				$inner = wp_kses_post( (string) $segments[ $index ]['inner'] );
				$html  = $parts['prefix'] . $inner . $parts['suffix'];
				$block['innerHTML']    = $html;
				$block['innerContent'] = [ $html ];
			} else {
				$html_fragments = $this->get_gutenberg_editable_html_fragments( $block );
				if ( ! empty( $html_fragments ) ) {
					$replacements = [];
					foreach ( $html_fragments as $fragment ) {
						++$index;
						if ( ! isset( $segments[ $index ] ) || $fragment['tag'] !== $segments[ $index ]['tag'] ) {
							$error = true;
							$diagnostic = $this->make_gutenberg_failure_diagnostic( 'map', $index, $fragment['tag'] );
							break;
						}

						if ( $preserve_unchanged && (string) $segments[$index]['inner'] === (string) $fragment['inner'] ) { continue; }
						$inner          = wp_kses_post( (string) $segments[ $index ]['inner'] );
						$replacements[] = [
							'start'  => $fragment['start'],
							'length' => $fragment['length'],
							'html'   => $fragment['prefix'] . $inner . $fragment['suffix'],
						];
					}

					if ( ! $error && ( ! $preserve_unchanged || $replacements ) ) {
						$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
						foreach ( array_reverse( $replacements ) as $replacement ) {
							$html = substr_replace( $html, $replacement['html'], $replacement['start'], $replacement['length'] );
						}
						$block['innerHTML']    = $html;
						$block['innerContent'] = [ $html ];
					}
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->apply_gutenberg_assistant_segments( $block['innerBlocks'], $segments, $index, $error, $diagnostic, $preserve_unchanged );
				if ( $error ) {
					break;
				}
			}
		}
		unset( $block );
	}

	private function serialize_gutenberg_assistant_segments( $canonical_content, array $segments, array $block_map, $preserve_unchanged = false ) {
		$blocks = parse_blocks( $canonical_content );
		$index  = 0;
		$error  = false;
		$diagnostic = null;
		$this->apply_gutenberg_assistant_segments( $blocks, $segments, $index, $error, $diagnostic, $preserve_unchanged );

		if ( $error || $index !== count( $block_map['editable'] ) || $index !== count( $segments ) ) {
			if ( ! is_array( $diagnostic ) ) {
				$next_index = $index + 1;
				$next_type  = $block_map['editable'][ $next_index - 1 ]['tag'] ?? ( $segments[ $next_index ]['tag'] ?? null );
				$diagnostic = $this->make_gutenberg_failure_diagnostic( 'map', $next_index, $next_type );
			}
			return new WP_Error( 'smg_block_map_mismatch', __( 'SEO Magic protected the Gutenberg layout because the editable block structure changed. Make structural block changes in the WordPress editor, then reload Content Assistant.', 'seo-magico' ), [ 'qa_gutenberg_diagnostic' => $diagnostic ] );
		}

		$serialized = serialize_blocks( $blocks );
		if ( ! is_string( $serialized ) || '' === trim( $serialized ) ) {
			return new WP_Error( 'smg_block_serialize_failed', __( 'SEO Magic could not safely serialize the Gutenberg content. The original post was not changed.', 'seo-magico' ), [ 'qa_gutenberg_diagnostic' => $this->make_gutenberg_failure_diagnostic( 'serialization' ) ] );
		}

		return $serialized;
	}

	/**
	 * Merge edited rich text back into the original Gutenberg tree.
	 * Container blocks, attributes, nested layouts and third-party blocks are preserved structurally;
	 * only the explicitly approved leaf innerHTML is replaced before serialize_blocks().
	 */
	private function merge_gutenberg_assistant_projection( $canonical_content, $assistant_content, $received_map, $post_id = 0 ) {
		if ( ! $this->is_gutenberg_block_content( $canonical_content ) ) {
			return new WP_Error( 'smg_not_block_content', __( 'The selected content is not a Gutenberg block document.', 'seo-magico' ) );
		}

		$block_map = $this->validate_gutenberg_assistant_map( $canonical_content, $post_id, $received_map );
		if ( is_wp_error( $block_map ) ) {
			return $block_map;
		}

		$segments = $this->extract_gutenberg_assistant_segments( $assistant_content, $block_map );
		if ( is_wp_error( $segments ) ) {
			return $segments;
		}

		return $this->serialize_gutenberg_assistant_segments( $canonical_content, $segments, $block_map );
	}

	private function get_gutenberg_optimize_context_rules() {
return ''; // VNext Worker owns generation instructions; WordPress retains the independent structural validators.
	}

	private function cleanup_placeholder_wrappers( $content ) {
		$token_pattern = '(%%SMG_PROTECTED_BLOCK_\d+%%)';

		$content = preg_replace( '/<(p|div|span)[^>]*>\s*' . $token_pattern . '\s*<\/\1>/i', '$2', $content );
		$content = preg_replace( '/(?:<br\s*\/?>\s*)+' . $token_pattern . '(?:\s*<br\s*\/?>)+/i', '$1', $content );

		return $content;
	}

	private function cleanup_assistant_html_artifacts( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return '';
		}

		$content = str_replace( [ "\r\n", "\r" ], "\n", $content );
		$content = $this->cleanup_placeholder_wrappers( $content );
		$content = preg_replace( '/\sstyle=(["\'])\s*\1/i', '', $content );
		$content = preg_replace( '/\sstyle=(["\'])\s*(?:mso-[^:]+:[^;]+;?\s*)+\1/i', '', $content );
		$content = preg_replace( '/\sclass=(["\'])\s*\1/i', '', $content );
		$content = preg_replace( '/<(p|div|span)[^>]*>(?:\s|&nbsp;|&#160;|<br\s*\/?>)*<\/\1>/i', '', $content );
		$content = preg_replace( '/(?:<br\s*\/?>\s*){3,}/i', '<br><br>', $content );
		$content = preg_replace( "/\n{3,}/", "\n\n", $content );

		return trim( $content );
	}

	private function unwrap_invalid_block_wrappers( $content ) {
		$block_tags = [ 'figure', 'picture', 'table', 'blockquote', 'pre', 'video', 'details', 'iframe', 'ul', 'ol' ];

		foreach ( $block_tags as $tag ) {
			$content = preg_replace( '/<p[^>]*>\s*(<' . $tag . '\b[\s\S]*?<\/' . $tag . '>)\s*<\/p>/i', '$1', $content );
			$content = preg_replace( '/<(div|span)[^>]*>\s*(<' . $tag . '\b[\s\S]*?<\/' . $tag . '>)\s*<\/\1>/i', '$2', $content );
		}

		return $content;
	}

	private function content_has_all_fragment_tokens( $content, array $fragments ) {
		if ( empty( $fragments ) ) {
			return true;
		}

		foreach ( array_keys( $fragments ) as $token ) {
			if ( false === strpos( $content, $token ) ) {
				return false;
			}
		}

		return true;
	}

	private function prepare_assistant_content_for_ai( $content ) {
		$content = is_string( $content ) ? $content : '';
		$content = str_replace( [ "\r\n", "\r" ], "\n", $content );

		$persistent_fragments = [];
		$protected_fragments  = [];

		$content = $this->protect_content_fragments(
			$content,
			[
				'/<!--\s*wp:[\s\S]*?\/-->/i',
			],
			$persistent_fragments,
			'SMG_PERSISTENT_BLOCK_'
		);

		$content = $this->protect_content_fragments(
			$content,
			[
				'/<(figure|picture|table|blockquote|pre|video|details|iframe)\b[^>]*>[\s\S]*?<\/\1>/i',
				'/<code\b[^>]*>[\s\S]*?<\/code>/i',
				'/<img\b[^>]*\/?>/i',
				'/<(source|track)\b[^>]*\/?>/i',
				'/' . get_shortcode_regex() . '/s',
			],
			$protected_fragments
		);

		$content = $this->strip_gutenberg_block_comments( $content );
		$content = $this->cleanup_assistant_html_artifacts( $content );

		return [
			'content_for_ai'       => trim( $content ),
			'fallback_content'     => trim( $content ),
			'protected_fragments'  => $protected_fragments,
			'persistent_fragments' => $persistent_fragments,
		];
	}

	private function finalize_assistant_content( $content, array $prepared_content ) {
		$content       = is_string( $content ) ? $content : '';
		$all_fragments = array_merge( $prepared_content['protected_fragments'] ?? [], $prepared_content['persistent_fragments'] ?? [] );

		if ( ! is_string( $content ) || '' === trim( $content ) ) {
			$content = $prepared_content['fallback_content'] ?? '';
		}

		$content = $this->cleanup_placeholder_wrappers( $content );
		$content = $this->restore_content_fragments( $content, $prepared_content['protected_fragments'] ?? [] );
		$content = $this->strip_gutenberg_block_comments( $content );
		$content = $this->cleanup_assistant_html_artifacts( $content );
		$content = $this->unwrap_invalid_block_wrappers( $content );

		if ( function_exists( 'force_balance_tags' ) ) {
			$content = force_balance_tags( $content );
		}

		$content = wp_kses( $content, $this->get_assistant_allowed_html() );
		$content = $this->restore_content_fragments( $content, $prepared_content['persistent_fragments'] ?? [] );
		$content = $this->cleanup_assistant_html_artifacts( $content );
		$content = $this->unwrap_invalid_block_wrappers( $content );

		return trim( $content );
	}

	private function normalize_assistant_content_for_save( $content ) {
		$content = is_string( $content ) ? $content : '';

		$persistent_fragments = [];
		$content              = $this->protect_content_fragments(
			$content,
			[
				'/<!--\s*wp:[\s\S]*?\/-->/i',
			],
			$persistent_fragments
		);

		$content = $this->strip_gutenberg_block_comments( $content );
		$content = $this->cleanup_assistant_html_artifacts( $content );
		$content = $this->unwrap_invalid_block_wrappers( $content );

		if ( function_exists( 'force_balance_tags' ) ) {
			$content = force_balance_tags( $content );
		}

		$content = wp_kses( $content, $this->get_assistant_allowed_html() );
		$content = $this->restore_content_fragments( $content, $persistent_fragments );
		$content = $this->cleanup_assistant_html_artifacts( $content );
		$content = $this->unwrap_invalid_block_wrappers( $content );

		return trim( $content );
	}

    /** Convert a simple semantic proposal to native core blocks without asking an AI
     * to generate Gutenberg comments. Never runs for a stored block or builder map.
     */
    private function serialize_semantic_assistant_html( $html ) {
        if ( ! function_exists( 'serialize_blocks' ) || ! is_string( $html ) || false === strpos( $html, '<h2>' ) ) return null;
        if ( ! preg_match( '~\A\s*(?:<(p|h2)>[^<>]+</\1>\s*)+\z~u', $html ) ) return null;
        preg_match_all( '~<(p|h2)>([^<>]+)</\1>~u', $html, $matches, PREG_SET_ORDER );
        if ( count( $matches ) < 2 || count( $matches ) > 12 ) return null;
        $blocks = [];
        foreach ( $matches as $match ) {
            $heading = 'h2' === $match[1];
            $inner = $heading ? '<h2 class="wp-block-heading">'.$match[2].'</h2>' : $match[0];
            $blocks[] = [ 'blockName' => $heading ? 'core/heading' : 'core/paragraph', 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => $inner, 'innerContent' => [ $inner ] ];
        }
        return serialize_blocks( $blocks );
    }

	private function normalize_assistant_content_for_editor( $content ) {
		$content = is_string( $content ) ? $content : '';

		$persistent_fragments = [];
		$content              = $this->protect_content_fragments(
			$content,
			[
				'/<!--\s*wp:[\s\S]*?\/-->/i',
			],
			$persistent_fragments
		);

		$content = $this->strip_gutenberg_block_comments( $content );
		$content = $this->cleanup_assistant_html_artifacts( $content );
		$content = $this->restore_content_fragments( $content, $persistent_fragments );

		return trim( $content );
	}

	public function get_full_post_content() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid ID.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'Post not found.', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] ) );
		}
		$this->require_assistant_access( $post_id );
		$image_id    = get_post_thumbnail_id( $post_id );
		$image_url   = '';
		$image_width = 0;
		if ( $image_id ) {
			$image_url  = wp_get_attachment_image_url( $image_id, 'thumbnail' );
			$image_meta = wp_get_attachment_metadata( $image_id );
			if ( $image_meta && isset( $image_meta['width'] ) ) {
				$image_width = $image_meta['width'];
			}
		}
		$assistant_state = $this->get_gutenberg_assistant_state( $post->post_content, $post_id );
		wp_send_json_success([
			'title'       => $post->post_title,
			'focus_keyword' => (string) get_post_meta( $post_id, '_smg_assistant_focus_keyword', true ),
			'content'     => $assistant_state['content'],
			'block_mode'  => smg_elementor_is_builder_page( $post_id ) || $this->is_gutenberg_block_content( $post->post_content ),
			'block_map'   => $assistant_state['block_map'],
			'image_id'    => $image_id,
			'image_url'   => $image_url,
			'image_width' => $image_width,
			'post_status' => $post->post_status,
			'post_type'   => $post->post_type,
		]);
	}

	/**
	 * Build content-free QA parity diagnostics. Gutenberg intentionally sends a
	 * text-only editable projection to TinyMCE; canonical block wrappers, comments
	 * and read-only quote citations remain server-side in the block map/reference
	 * context. Therefore Gutenberg parity must compare against that canonical
	 * projection, not against raw post_content words.
	 */
	private function build_optimize_source_parity_diagnostics( $source, $textarea_source, $saved_source, $post_id, $received_map ) {
		$source          = is_string( $source ) ? $source : '';
		$textarea_source = is_string( $textarea_source ) ? $textarea_source : '';
		$saved_source    = is_string( $saved_source ) ? $saved_source : '';
		$normalize_hash  = function ( $value ) {
			return substr( hash( 'sha256', implode( ' ', $this->get_rewrite_words( $value ) ) ), 0, 16 );
		};

		$is_block = $this->is_gutenberg_block_content( $saved_source );
		$data = [
			'block_mode'                  => $is_block,
			'submitted_words'             => count( $this->get_rewrite_words( $source ) ),
			'textarea_words'              => count( $this->get_rewrite_words( $textarea_source ) ),
			'saved_post_words'            => '' !== $saved_source ? count( $this->get_rewrite_words( $saved_source ) ) : null,
			'submitted_bytes'             => strlen( $source ),
			'textarea_bytes'              => strlen( $textarea_source ),
			'submitted_hash'              => $normalize_hash( $source ),
			'textarea_hash'               => $normalize_hash( $textarea_source ),
			'saved_post_hash'             => '' !== $saved_source ? $normalize_hash( $saved_source ) : null,
			'submitted_matches_saved'     => '' !== $saved_source ? hash_equals( $normalize_hash( $saved_source ), $normalize_hash( $source ) ) : null,
			'submitted_matches_textarea'  => hash_equals( $normalize_hash( $textarea_source ), $normalize_hash( $source ) ),
			'source_parity_ok'            => '' !== $saved_source ? hash_equals( $normalize_hash( $saved_source ), $normalize_hash( $source ) ) : true,
		];

		if ( smg_elementor_is_builder_page($post_id) ) {
			$checked=smg_elementor_validate_projection($post_id,$source,$received_map);
			$data['block_mode']=true;
			$data['source_parity_ok']=!is_wp_error($checked);
			return $data;
		}
		if ( ! $is_block ) {
			return $data;
		}

		$state            = $this->build_gutenberg_assistant_state( $saved_source, $post_id );
		$projection       = (string) ( $state['content'] ?? '' );
		$expected_map     = is_array( $state['block_map'] ?? null ) ? $state['block_map'] : [];
		$map_validation   = $this->validate_gutenberg_assistant_map( $saved_source, $post_id, $received_map );
		$structure_check  = is_wp_error( $map_validation )
			? $map_validation
			: $this->extract_gutenberg_assistant_segments( $source, $expected_map );
		$references       = $this->get_optimize_gutenberg_reference_context( $saved_source );
		$reference_texts  = [];
		$quote_texts      = [];

		foreach ( $references as $reference ) {
			if ( ! is_array( $reference ) || ! isset( $reference['text'] ) ) {
				continue;
			}
			$text = (string) $reference['text'];
			$reference_texts[] = $text;
			if ( false !== strpos( (string) ( $reference['type'] ?? '' ), '/quotation' ) ) {
				$quote_texts[] = $text;
			}
		}

		$projection_hash = $normalize_hash( $projection );
		$data['saved_projection_words']             = count( $this->get_rewrite_words( $projection ) );
		$data['saved_projection_hash']              = $projection_hash;
		$data['submitted_matches_saved_projection'] = hash_equals( $projection_hash, $normalize_hash( $source ) );
		$data['gutenberg_block_map_valid']          = ! is_wp_error( $map_validation );
		$data['gutenberg_projection_structure_valid'] = ! is_wp_error( $structure_check );
		$data['gutenberg_reference_count']          = count( $reference_texts );
		$data['gutenberg_reference_words']          = count( $this->get_rewrite_words( implode( ' ', $reference_texts ) ) );
		$data['gutenberg_quote_reference_count']    = count( $quote_texts );
		$data['gutenberg_quote_reference_words']    = count( $this->get_rewrite_words( implode( ' ', $quote_texts ) ) );
		$data['source_parity_ok']                   = ! is_wp_error( $map_validation ) && ! is_wp_error( $structure_check );

		return $data;
	}

	/**
	 * Read-only source parity check. No Gemini calls, content writes or prose returned.
	 * Classic content compares against saved post text. Gutenberg compares the
	 * submitted editor snapshot against its canonical editable projection and
	 * validates the out-of-band block map while separately counting protected
	 * reference context such as quote citations.
	 */
	public function inspect_optimize_source() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
		}
		$post_id = $this->get_requested_post_id();
		$this->require_assistant_access( $post_id );
		$source = isset( $_POST['content'] ) && is_string( $_POST['content'] ) ? (string) wp_unslash( $_POST['content'] ) : '';
		$textarea_source = isset( $_POST['textarea_content'] ) && is_string( $_POST['textarea_content'] ) ? (string) wp_unslash( $_POST['textarea_content'] ) : '';
		$saved = $post_id ? get_post( $post_id ) : null;
		$saved_source = $saved ? (string) $saved->post_content : '';
		$received_map = $this->get_requested_gutenberg_block_map();
		wp_send_json_success( $this->build_optimize_source_parity_diagnostics( $source, $textarea_source, $saved_source, $post_id, $received_map ) );
	}

	/**
	 * Report a Content Assistant QA failure without logging prompts, source
	 * text, API credentials, provider responses or rejected drafts.
	 * The released/default transport never enters this telemetry path.
	 *
	 * @param WP_Error $error Error from an existing fail-closed validation.
	 * @param string   $stage Fixed stage identifier (never model text).
	 * @param string   $model Selected or returned model identifier only.
	 */
	private function send_optimize_qa_failure( $error, $stage, $model ) {
		if ( ! is_wp_error( $error ) ) {
			return;
		}
		if ( function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled() && current_user_can( 'manage_options' ) ) {
			$meta = $error->get_error_data();
			$meta = is_array( $meta ) ? $meta : [];
			// Preserve the existing AJAX error mapping when the underlying error
			// does not include a status. In particular, unknown blueprint errors
			// must remain HTTP 500, rather than being silently changed to 422.
			$status = function_exists( 'smg_ai_error_status' )
				? smg_ai_error_status( $error->get_error_code(), $meta )
				: ( isset( $meta['status'] ) ? (int) $meta['status'] : 500 );
			if ( $status < 400 || $status > 599 ) {
				$status = 500;
			}
			// Forward the Worker correlation ID when present; only use the
			// WordPress request ID if the upstream error provided none.
			$request_id = isset( $meta['request_id'] ) && is_string( $meta['request_id'] )
				? substr( preg_replace( '/[^a-zA-Z0-9._-]/', '', $meta['request_id'] ), 0, 80 )
				: '';
			if ( '' === $request_id ) {
				$request_id = function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '';
			}
			$stage = substr( preg_replace( '/[^a-z0-9._-]/', '', strtolower( (string) $stage ) ), 0, 48 );
			$model = substr( preg_replace( '/[^a-zA-Z0-9._-]/', '', (string) $model ), 0, 64 );
			$code = sanitize_key( (string) $error->get_error_code() );
			$meta['status']         = $status;
			$meta['request_id']     = $request_id;
			$meta['qa_stage']       = $stage;
			$meta['qa_http_status'] = $status;
			$meta['qa_model']       = $model;
			$error->add_data( $meta, $error->get_error_code() );
			// QA-only, content-free audit event. No payloads or raw error messages.
			error_log( '[SEO Magic Assistant QA] ' . wp_json_encode( [
				'stage'       => $stage,
				'http_status' => $status,
				'error_code'  => $code,
				'request_id'  => $request_id,
				'model'       => $model,
			] ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		smg_send_ajax_error( $error );
	}

	/**
	 * Start the opt-in asynchronous QA pipeline. The request only validates and
	 * snapshots the editor state; it never calls a provider.
	 */
	public function start_async_optimize() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! function_exists( 'smg_assistant_async_optimize_enabled' ) || ! smg_assistant_async_optimize_enabled() ) {
			smg_send_ajax_error( new WP_Error( 'async_optimize_disabled', __( 'The asynchronous Optimize QA route is disabled.', 'seo-magico' ), [ 'status' => 404, 'retryable' => false ] ) );
		}
		if ( ! function_exists( 'smg_assistant_async_save_job' ) ) {
			smg_send_ajax_error( new WP_Error( 'async_optimize_unavailable', __( 'The asynchronous Optimize route is unavailable.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] ) );
		}

		$post_id = $this->get_requested_post_id();
		$this->require_assistant_access( $post_id );
		$job = $this->prepare_async_optimize_job();
		if ( is_wp_error( $job ) ) {
			smg_send_ajax_error( $job );
		}
		$job_id = smg_assistant_async_job_id();
		$active_lock = [
			'option' => smg_assistant_async_active_key( get_current_user_id(), $post_id ),
			'token'  => function_exists( 'smg_ai_generate_id' ) ? smg_ai_generate_id( 'owner' ) : wp_generate_uuid4(),
		];
		$now = time();
		$lock_payload = [
			'user_id'    => get_current_user_id(),
			'post_id'    => $post_id,
			'job_id'     => $job_id,
			'token'      => $active_lock['token'],
			'timestamp'  => $now,
			'expires_at' => $now + SMG_ASSISTANT_ASYNC_JOB_TTL,
			'ttl'        => SMG_ASSISTANT_ASYNC_JOB_TTL,
		];
		if ( function_exists( 'smg_ai_claim_option_lock' ) && ! smg_ai_claim_option_lock( $active_lock['option'], $lock_payload ) ) {
			smg_send_ajax_error( new WP_Error( 'async_job_busy', __( 'An optimization job is already active for this content.', 'seo-magico' ), [ 'status' => 409, 'retryable' => true, 'retry_after' => 5 ] ) );
		}

		$job['job_id']       = $job_id;
		$job['status']       = 'queued';
		$job['phase']        = ! empty( $job['single_pass'] ) ? 'rewrite' : 'blueprint';
		$job['created_at']   = $now;
		$job['updated_at']   = $now;
		$job['expires_at']   = $now + SMG_ASSISTANT_ASYNC_JOB_TTL;
		$job['active_lock']  = $active_lock;
		$job['request_id']   = function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '';
		$job['rewrite_attempts'] = 0;
		if ( ! smg_assistant_async_save_job( $job ) || ! smg_assistant_async_schedule_tick( $job_id, 1 ) ) {
			// Queue rollback happens before a runner exists; it is the sole
			// non-runner exception to the lock-ownership rule.
			smg_assistant_async_release_active_lock( $job, true );
			smg_send_ajax_error( new WP_Error( 'async_job_queue_failed', __( 'SEO Magic could not queue the asynchronous optimization safely.', 'seo-magico' ), [ 'status' => 503, 'retryable' => true ] ) );
		}

		wp_send_json_success( [
			'job_id' => $job_id,
			'status' => 'queued',
			'phase'  => $job['phase'],
		] );
	}

	/**
	 * Read-only job status endpoint. It never schedules work or calls a
	 * provider; only the user who created the job may read its result.
	 */
	public function poll_async_optimize() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! function_exists( 'smg_assistant_async_get_job' ) ) {
			smg_send_ajax_error( new WP_Error( 'async_optimize_unavailable', __( 'The asynchronous Optimize route is unavailable.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] ) );
		}
		$job_id = isset( $_POST['job_id'] ) && is_string( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		$job = function_exists( 'smg_assistant_async_get_job_read_only' )
			? smg_assistant_async_get_job_read_only( $job_id )
			: smg_assistant_async_get_job( $job_id );
		if ( ! is_array( $job ) ) {
			smg_send_ajax_error( new WP_Error( 'async_job_not_found', __( 'The optimization job was not found or has expired.', 'seo-magico' ), [ 'status' => 404, 'retryable' => false ] ) );
		}
		if ( absint( $job['user_id'] ?? 0 ) !== get_current_user_id() ) {
			smg_send_ajax_error( new WP_Error( 'async_job_forbidden', __( 'You are not authorized to inspect this optimization job.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
		}
		$this->require_assistant_access( absint( $job['post_id'] ?? 0 ) );
		$public_state = smg_assistant_async_public_state( $job );
		$may_view_qa_diagnostics = ! empty( $job['assistant_v2_qa'] )
			&& ! empty( $job['qa_diagnostics'] )
			&& current_user_can( 'manage_options' )
			&& function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled()
			&& function_exists( 'smg_optimize_diagnostics_enabled' ) && smg_optimize_diagnostics_enabled();
		if ( isset( $public_state['error']['qa_vnext_diagnostics'] ) && ( ! current_user_can( 'manage_options' ) || ! function_exists( 'smg_vnext_functional_qa_host' ) || ! smg_vnext_functional_qa_host() ) ) {
			unset( $public_state['error']['qa_vnext_diagnostics'] );
		}
		if ( ! $may_view_qa_diagnostics && isset( $public_state['error'] ) && is_array( $public_state['error'] ) ) {
			foreach ( [ 'qa_worker_stage', 'qa_requested_model', 'qa_model_used', 'qa_fallback_reason', 'qa_attempts', 'qa_limit_violations', 'qa_gutenberg_diagnostic', 'qa_gutenberg_failure_code', 'qa_gutenberg_segment_index', 'qa_gutenberg_segment_type', 'qa_numeric_diagnostic' ] as $diagnostic_key ) {
				unset( $public_state['error'][ $diagnostic_key ] );
			}
		}
		wp_send_json_success( $public_state );
	}

	/**
	 * Executes one server-side job phase. This method is called by the scheduled
	 * runner, never by the polling request.
	 */
	public function process_async_optimize_job( $job_id ) {
		$job = smg_assistant_async_get_job( $job_id );
		if ( ! is_array( $job ) || in_array( $job['status'] ?? '', [ 'ready', 'failed' ], true ) ) {
			return;
		}
		if ( absint( $job['expires_at'] ?? 0 ) <= time() ) {
			smg_assistant_async_fail_job( $job, 'async_job_expired', __( 'The optimization job expired before it completed.', 'seo-magico' ), 410, false );
			return;
		}
		if ( ! empty( $job['single_pass'] ) ) {
			$user_id = absint( $job['user_id'] ?? 0 );
			$post_id = absint( $job['post_id'] ?? 0 );
			$permitted = $user_id > 0 && ( $post_id > 0 ? user_can( $user_id, 'edit_post', $post_id ) && in_array( get_post_type( $post_id ), $this->get_allowed_assistant_post_types(), true ) : user_can( $user_id, 'edit_posts' ) );
			if ( ! $permitted ) {
				smg_assistant_async_fail_job( $job, 'permission_denied', __( 'Permission denied.', 'seo-magico' ), 403, false );
				return;
			}
		}
		if ( ! $this->async_job_source_is_current( $job ) ) {
			smg_assistant_async_fail_job( $job, 'async_source_changed', __( 'The source changed while Optimize was processing. The original content was kept unchanged.', 'seo-magico' ), 409, false );
			return;
		}

		$phase = (string) ( $job['phase'] ?? '' );
		if ( substr( $phase, -8 ) === '_running' ) {
			if ( absint( $job['lease_until'] ?? 0 ) > time() ) {
				return;
			}
			if ( ! empty( $job['single_pass'] ) ) {
				smg_assistant_async_fail_job( $job, 'provider_timeout', __( 'The AI provider timed out. Review the result before trying again.', 'seo-magico' ), 504, false );
				return;
			}
			$phase = substr( $phase, 0, -8 );
			$job['phase'] = $phase;
			$job['lease_until'] = 0;
		}

		if ( in_array( $phase, [ 'blueprint', 'rewrite' ], true ) ) {
			$job['phase'] = $phase . '_running';
			$job['lease_until'] = time() + ( defined( 'SMG_ASSISTANT_ASYNC_LEASE_TTL' ) ? SMG_ASSISTANT_ASYNC_LEASE_TTL : 90 );
			if ( ! smg_assistant_async_save_job( $job ) ) { return; }
			if ( function_exists( 'smg_assistant_async_schedule_recovery' ) ) {
				smg_assistant_async_schedule_recovery( $job_id, 91 );
			}
		}

		if ( 'blueprint_running' === $job['phase'] ) {
			$this->process_async_blueprint_phase( $job );
			return;
		}
		if ( 'rewrite_running' === $job['phase'] ) {
			$this->process_async_rewrite_phase( $job );
			return;
		}
		if ( 'validation' === $phase ) {
			$this->process_async_validation_phase( $job );
			return;
		}
		if ( 'preview' === $phase ) {
			$this->process_async_preview_phase( $job );
		}
	}

    /** Build a local edit plan. HTML wrappers and noneditable content never come from the model. */
    private function build_safe_edit_plan( $content, $projection, $block_map ) {
        $plan = [];
        if ( is_array( $block_map ) ) {
            $segments = $this->extract_gutenberg_assistant_segments( $projection, $block_map );
            if ( is_wp_error( $segments ) ) return $segments;
            foreach ( $segments as $id => $segment ) {
                $plan[(int) $id] = [ 'id'=>(int)$id, 'tag'=>$segment['tag'], 'text'=>$segment['inner'] ];
            }
        } else {
            // Keep protected parent regions and shortcode spans byte-for-byte.
            $protected = [];
            $patterns = [ '~<!--[\s\S]*?-->|<(figure|picture|table|blockquote|q|pre|code|video|audio|details|iframe|script|style|template|textarea|form|svg|a)\b[^>]*>[\s\S]*?</\1\s*>~i' ];
            if ( function_exists('get_shortcode_regex') ) $patterns[] = '/' . get_shortcode_regex() . '/s';
            foreach ( $patterns as $pattern ) {
                if ( preg_match_all( $pattern, $content, $found, PREG_OFFSET_CAPTURE ) ) foreach ( $found[0] as $item ) $protected[] = [ $item[1], $item[1]+strlen($item[0]) ];
            }
            if ( preg_match_all( '~<(p|h[1-6]|li)\b[^>]*>([\s\S]*?)</\1\s*>~i', $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
                foreach ( $matches as $match ) {
                    $start=$match[2][1]; $text=$match[2][0]; $end=$start+strlen($text);
                    if ( preg_match( '~<(?:p|h[1-6]|li|div|ul|ol|section|article|table|blockquote|figure|script|style|pre|code|iframe|img)\b~i', $text ) ) continue;
                    foreach ( $protected as $range ) if ( $start < $range[1] && $end > $range[0] ) continue 2;
                    $id=count($plan)+1; $plan[$id]=['id'=>$id,'tag'=>strtolower($match[1][0]),'text'=>$text,'offset'=>$start];
                }
            } elseif ( '' !== trim($content) && false === strpos($content,'<') ) {
                // Plain-text editor input can contain links or Markdown on just one line.
                // Preserve the original line endings, indentation and structural prefixes.
                // Do not try to edit inside Markdown fences, tables or quoted regions.
                $fence = null;
                if ( preg_match_all( '/[^\r\n]+/', $content, $lines, PREG_OFFSET_CAPTURE ) ) {
                    foreach ( $lines[0] as $line ) {
                        $raw = $line[0]; $start = $line[1];
                        if ( '' === trim($raw) ) continue;
                        $id = count($plan)+1;
                        // Count protected lines in the review summary but never send them as edits.
                        $plan[$id] = ['id'=>$id,'tag'=>'p','text'=>$raw,'offset'=>$start,'plain_line'=>true,'locked'=>true];
                        if ( preg_match( '/^\s*(`{3,}|~{3,})/', $raw, $marker ) ) {
                            if ( null === $fence ) $fence = $marker[1];
                            elseif ( $marker[1][0] === $fence[0] && strlen($marker[1]) >= strlen($fence) && preg_match('/^\s*(?:`{3,}|~{3,})\s*$/', $raw) ) $fence = null;
                            continue;
                        }
                        if ( null !== $fence || preg_match('/^(?: {4}|\t|\s*[>|])|^\s*[-=*]{3,}\s*$/', $raw) ) continue;
                        $tag = 'p'; $text = $raw;
                        if ( preg_match('/^(\s*)(#{1,6})[ \t]+(.+)$/u', $raw, $parts, PREG_OFFSET_CAPTURE ) ) {
                            $tag = 'h' . strlen($parts[2][0]); $text = $parts[3][0]; $start += $parts[3][1];
                            if ( preg_match('/\s#+\s*$/', $text) ) continue;
                        } elseif ( preg_match('/^\s*(?:[-+*]|[0-9]+[.)])[ \t]+(.+)$/u', $raw, $parts, PREG_OFFSET_CAPTURE ) ) {
                            $tag = 'li'; $text = $parts[1][0]; $start += $parts[1][1];
                        }
                        $end = $start + strlen($text);
                        foreach ( $protected as $range ) if ( $start < $range[1] && $end > $range[0] ) continue 2;
                        // Links, inline formatting, hard line breaks and reference definitions remain read-only.
                        if ( preg_match('~[`*_|\[\]{}<>]|https?://|www\.~iu', $text) || preg_match('/(?: {2,}|\\\\)$/', $text) ) continue;
                        $plan[$id] = ['id'=>$id,'tag'=>$tag,'text'=>$text,'offset'=>$start,'plain_line'=>true];
                    }
                }
            }
        }
        // Linked, encoded or complex leaves are read-only. In particular don't
        // split a sentence around a link, and never let the model edit markup.
        $eligible=[];
        foreach ( $plan as $id => $entry ) {
            $text=(string)$entry['text'];
            if ( ! empty($entry['locked']) || '' === trim(wp_strip_all_tags($text)) || strlen($text)>12000 || $this->get_rewrite_immutable_fragments($text) || preg_match('~(?:[<>\[\]{}]|%%SMG_|SMG_INLINE_LINK_|https?://|www\.|[\w.+-]+@[\w.-]+\.)~iu',html_entity_decode($text,ENT_QUOTES|ENT_HTML5,'UTF-8')) ) continue;
            $eligible[$id]=$entry;
        }
        if ( ! $eligible || count($eligible)>200 ) return new WP_Error('assistant_no_safe_segments',__('No editable text segments could be safely prepared. Your original content was kept unchanged.','seo-magico'),['status'=>422,'retryable'=>false]);
        return ['all'=>$plan,'eligible'=>$eligible];
    }

    /** Permit a lossless reflow only in standalone, unformatted plain prose.
     * An extra standalone heading must be explicitly quoted by the editor.
     * All original sentences, punctuation and facts remain in their original order.
     */
    private function is_single_classic_prose_paragraph(array $entry, $source) {
        return empty($entry['plain_line']) && 'p'===($entry['tag']??'') && isset($entry['offset'])
            && '<p>'===trim(substr($source,0,$entry['offset']))
            && '</p>'===trim(substr($source,$entry['offset']+strlen($entry['text'])))
            && substr($source,$entry['offset'],strlen($entry['text']))===$entry['text'];
    }

    private function safe_plain_paragraph_reflow(array $entry, $next, $source, $context) {
        $old=(string)($entry['text']??'');
        $classic=$this->is_single_classic_prose_paragraph($entry,$source);
        if (''===trim($context) || (!$classic && empty($entry['plain_line'])) || 'p'!==($entry['tag']??'') || !isset($entry['offset']) || trim($old)!==$old || !preg_match('/^\p{L}/u',$old)) return false;
        if ((!$classic && false!==strpos($source,'<')) || preg_match('~[\\\\`*_|\[\]{}<>]~u',$old) || substr($source,$entry['offset'],strlen($old))!==$old) return false;
        $prefix=substr($source,0,$entry['offset']);
        $suffix=substr($source,$entry['offset']+strlen($old));
        $gap='(?>\r\n|\n|\r)[ \t]*(?>\r\n|\n|\r)';
        if (!$classic && ''!==trim($prefix) && !preg_match('~'.$gap.'\z~D',$prefix)) return false;
        if (!$classic && ''!==trim($suffix) && !preg_match('~\A'.$gap.'~',$suffix)) return false;
        $next=str_replace(["\r\n","\r"],"\n",$next);
        $decoded=html_entity_decode($next,ENT_QUOTES|ENT_HTML5,'UTF-8');
        if (preg_match('~[\\\\`*_|\[\]{}<>]|\p{Cf}~u',$decoded)) return false;
        $parts=explode("\n\n",$decoded);
        if (count($parts)<2 || count($parts)>12) return false;
        // Compare words AND punctuation, not a lossy bag of words. Only smart
        // apostrophes and whitespace are equivalent for a formatting-only edit.
        $normalize=static function($text) {
            $text=str_replace("\u{2019}","'",html_entity_decode($text,ENT_QUOTES|ENT_HTML5,'UTF-8'));
            return trim(preg_replace('/\s+/u',' ',$text));
        };
        $context=$normalize($context);
        $body=[];$heading_count=0;
        foreach ($parts as $i=>$part) {
            if (trim($part)!==$part || false!==strpos($part,"\n") || !preg_match('/^\p{L}/u',$part)) return false;
            if (preg_match('/[.!?…]$/u',$part)) { $body[]=$part; continue; }
            // Not an invented or arbitrary heading: exact text must have been
            // supplied in quotes in the editor's explicit custom instructions.
            $heading=$normalize($part);
            if ($i===0 || $i===count($parts)-1 || ++$heading_count>1 || !preg_match('/\A[\p{L}][\p{L}\p{M} \x{2019}\x27-]{1,79}\z/u',$part)) return false;
            $quoted=false;
            foreach ([['«','»'],['“','”'],['"','"'],['「','」'],['『','』']] as $q) {
                if (preg_match('~'.preg_quote($q[0],'~').'\s*'.preg_quote($heading,'~').'\s*'.preg_quote($q[1],'~').'~u',$context)) { $quoted=true;break; }
            }
            if (!$quoted) return false;
        }
        if ($normalize(implode(' ',$body))!==$normalize($old)) return false;
        // Keep the source's native line ending convention in the proposal.
        $eol=false!==strpos($source,"\r\n")?"\r\n":(false!==strpos($source,"\r")?"\r":"\n");
        return str_replace("\n",$eol,$next);
    }

    /** Render a verified lossless reflow as local HTML, never model-supplied markup.
     * Only an isolated plain-prose document is promoted to semantic blocks.
     * Existing structured markup, Markdown, Gutenberg and Elementor remain untouched.
     */
    private function render_plain_reflow_html($source, array $plan, array $accepted, $context) {
        if (count($plan['all']) !== 1 || count($plan['eligible']) !== 1 || count($accepted) !== 1) return null;
        $entry=reset($plan['eligible']);
        $next=$accepted[$entry['id']]??'';
        if ((trim($source)!==$entry['text'] && !$this->is_single_classic_prose_paragraph($entry,$source)) || !preg_match('/[\r\n]/',$next)) return null;
        $verified=$this->safe_plain_paragraph_reflow($entry,$next,$source,$context);
        if (false===$verified) return null;
        $parts=explode("\n\n",str_replace(["\r\n","\r"],"\n",$verified));
        $html=[];
        foreach ($parts as $part) {
            $visible=html_entity_decode($part,ENT_QUOTES|ENT_HTML5,'UTF-8');
            // safe_plain_paragraph_reflow has already checked the explicitly quoted heading.
            $tag=preg_match('/[.!?…]$/u',$visible)?'p':'h2';
            $html[]='<'.$tag.'>'.htmlspecialchars($visible,ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8').'</'.$tag.'>';
        }
        return implode("\n\n",$html);
    }

    /** Accept only locally checked edits. Invalid/missing/duplicate IDs never replace source text. */
    private function validate_safe_edit_segments( array $plan, $edits, $source = '', $context = '' ) {
        if ( ! is_array($edits) || count($edits)>200 ) return new WP_Error('provider_invalid_response',__('The AI did not return usable optimized content.','seo-magico'),['status'=>422,'retryable'=>false]);
        $seen=[];$duplicates=[];$accepted=[];
        foreach ($edits as $edit) {
            if (!is_array($edit) || !is_int($edit['id']??null) || !isset($plan['eligible'][$edit['id']])) continue;
            $id=$edit['id'];
            if(isset($seen[$id])){$duplicates[$id]=true;unset($accepted[$id]);continue;}
            $seen[$id]=true;
            if (!is_string($edit['text']??null)) continue;
            $old=(string)$plan['eligible'][$id]['text'];
            $next=trim($edit['text']);
            $reflow=false;
            if (''===$next || strlen($next)>12000 || !preg_match('//u',$next) || preg_match('~[<>\[\]{}]|%%SMG_|SMG_INLINE_LINK_|https?://|www\.|[\w.+-]+@[\w.-]+\.|[\x00-\x08\x0B\x0C\x0E-\x1F]~iu',html_entity_decode($next,ENT_QUOTES|ENT_HTML5,'UTF-8'))) continue;
            // Only explicitly requested, lossless standalone prose reflow can add blank lines.
            if ( (!empty($plan['eligible'][$id]['plain_line']) || $this->is_single_classic_prose_paragraph($plan['eligible'][$id],$source)) && preg_match('/[\r\n]/', $next) ) {
                $reflow=$this->safe_plain_paragraph_reflow($plan['eligible'][$id],$next,$source,$context);
                if (false===$reflow) continue;
                $next=$reflow;
            } elseif ( ! empty($plan['eligible'][$id]['plain_line']) && ( preg_match('~[`*_|]~u', $next) || preg_match('/^\s*(?:#{1,6}(?:\s|$)|[-+]\s|[0-9]+[.)]\s|[-=]{3,}\s*$)/u', $next) || preg_match('/\\\\$/', $next) ) ) continue;
            // Provider returns visible plain text, not HTML. Encode it once.
            $next=htmlspecialchars(html_entity_decode($next,ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8');
            if (!$this->optimize_numeric_fact_sets_match($old,$next) || !$this->rewrite_preserves_immutable_fragments($old,$next)) continue;
            $before=$this->extract_optimize_reference_text($old);$after=$this->extract_optimize_reference_text($next);
            if ($before===$after && empty($reflow)) { $accepted[$id]=$old; continue; }
            $before_count=count($this->get_rewrite_words($before));$after_count=count($this->get_rewrite_words($after));
            if ($before_count>=12 && ($after_count < ceil($before_count*0.65) || $after_count > ceil($before_count*1.45))) continue;
            // Preserve observable qualifiers and negation. These checks are not semantic proof.
            if ($this->get_optimize_source_fact_signals($before)!==$this->get_optimize_source_fact_signals($after)) continue;
            if (!$this->optimize_rewrite_avoids_new_absolute_claims([['source'=>'editable','text'=>$before]],$after)) continue;
            // Retain exact leading/trailing whitespace from the stored fragment.
            preg_match('/^\s*/u',$old,$lead);preg_match('/\s*$/u',$old,$tail);
            $accepted[$id]=($lead[0]??'').$next.($tail[0]??'');
        }
        foreach ($duplicates as $id=>$_) unset($accepted[$id]);
        $changed=0;foreach($accepted as $id=>$text) if ($text!==$plan['eligible'][$id]['text']) ++$changed;
        return ['accepted'=>$accepted,'changed'=>$changed,'unchanged'=>count($plan['eligible'])-$changed,'protected'=>count($plan['all'])-count($plan['eligible'])];
    }

    /** Collapse only consecutive, standalone, byte-identical plain-text paragraphs.
     *  Structural blocks, protected lines, and conflicting editorial changes are never removed.
     *  Build patches against the original offsets rather than model-supplied positions.
     */
    private function collapse_plain_paragraph_duplicates($source, array $plan, array $accepted) {
        $entries=array_values($plan['all']);
        $patches=[];$removed=[];
        $blank_gap=static function($gap) {
            return 1===preg_match('/\A(?>\r\n|\r|\n)[ \t]*(?>\r\n|\r|\n)(?:[ \t]*(?>\r\n|\r|\n))*\z/', $gap);
        };
        $eligible=static function($entry) use ($source,$plan) {
            $id=$entry['id'];$text=$entry['text'];
            return isset($plan['eligible'][$id],$entry['offset']) && !empty($entry['plain_line'])
                && 'p'===$entry['tag'] && !empty($text) && trim($text)===$text
                && 1===preg_match('/^\p{L}/u',$text) && !preg_match('#[\\\\`*_\[\]{}<>|~]#u',$text)
                && substr($source,$entry['offset'],strlen($text))===$text;
        };
        // Never try this on HTML, Gutenberg or an Elementor projection.
        if (false!==strpos($source,'<')) return ['accepted'=>$accepted,'removed'=>$removed,'patches'=>$patches];
        for ($i=0,$n=count($entries);$i<$n;$i++) {
            $first=$entries[$i];
            if (!$eligible($first)) continue;
            $start=$first['offset'];$text=$first['text'];$end=$start+strlen($text);
            $previous=$entries[$i-1]??null;
            if ($previous) {
                $prev_end=$previous['offset']+strlen($previous['text']);
                if ($prev_end>$start || !$blank_gap(substr($source,$prev_end,$start-$prev_end))) continue;
            } elseif (''!==trim(substr($source,0,$start))) continue;
            $j=$i;
            while ($j+1<$n) {
                $next=$entries[$j+1];
                if (!$eligible($next) || $next['text']!==$text || $next['offset']<$end
                    || !$blank_gap(substr($source,$end,$next['offset']-$end))) break;
                $j++;$end=$next['offset']+strlen($text);
            }
            if ($j===$i) continue;
            $following=$entries[$j+1]??null;
            if ($following) {
                // Heading/list offsets point after the structural prefix.
                $next_start=$following['offset'];
                while ($next_start>0 && !in_array($source[$next_start-1],["\r","\n"],true)) --$next_start;
                if ($next_start<$end || !$blank_gap(substr($source,$end,$next_start-$end))) continue;
            } elseif (''!==trim(substr($source,$end))) continue;
            // If exactly one distinct valid rewrite exists, retain that version.
            // If two copies were edited differently, retain both for human review.
            $versions=[];
            for ($k=$i;$k<=$j;$k++) {
                $id=$entries[$k]['id'];$value=$accepted[$id]??$text;
                if ($value!==$text && !in_array($value,$versions,true)) $versions[]=$value;
            }
            if (count($versions)>1) {$i=$j;continue;}
            $keep=$versions[0]??$text;
            // A rewrite must still be an ordinary paragraph, not new markup.
            if (!preg_match('/^\p{L}/u',$keep) || preg_match('#[\r\n\\\\`*_\[\]{}<>|~]#u',$keep)) {$i=$j;continue;}
            $accepted[$first['id']]=$keep;
            for ($k=$i+1;$k<=$j;$k++) {
                $id=$entries[$k]['id'];$removed[$id]=true;unset($accepted[$id]);
            }
            $patches[$first['id']]=['offset'=>$start,'length'=>$end-$start,'text'=>$keep];
            $i=$j;
        }
        return ['accepted'=>$accepted,'removed'=>$removed,'patches'=>$patches];
    }

    private function validate_segment_protocol_result(array $job,array $json_data) {
        $plan=$job['safe_edit_plan'];
        $allow_reflow=''===$job['gutenberg_content'] && empty($job['elementor_map']);
        $result=$this->validate_safe_edit_segments($plan,$json_data['edits']??null,$allow_reflow?$job['content']:'',$allow_reflow?(string)($job['prompt_context']??''):'');
        if (is_wp_error($result)) return $result;
        // An explicit empty list is a legitimate editorial decision: the
        // source may already be well written. Do not confuse it with rejected
        // edits, and require a complete core SEO proposal for manual review.
        $metadata_only = false;
        if (!$result['changed']) {
            $metadata_only = isset($json_data['edits']) && [] === $json_data['edits'];
            foreach ( ['post_title','seo_title','meta_description','og_title','og_description','url_slug'] as $field ) {
                if ( ! is_string($json_data[$field] ?? null) || '' === trim(sanitize_text_field($json_data[$field])) ) {
                    $metadata_only = false;
                    break;
                }
            }
            if (!$metadata_only) return new WP_Error('assistant_no_safe_edits',__('The AI did not produce any safe text changes. Your original content was kept unchanged.','seo-magico'),['status'=>422,'retryable'=>false]);
        }
        $accepted=$result['accepted'];
        $dedup=['accepted'=>$accepted,'removed'=>[],'patches'=>[]];
        if (''===$job['gutenberg_content'] && empty($job['elementor_map'])) {
            $dedup=$this->collapse_plain_paragraph_duplicates($job['content'],$plan,$accepted);
            $accepted=$dedup['accepted'];
        }
        if (''!==$job['gutenberg_content']) {
            $provider='';
            foreach($plan['all'] as $id=>$entry){
                $token=$job['gutenberg_ai_tokens'][$id]??null;
                if(!$token)return new WP_Error('provider_invalid_block_response',__('The protected text map could not be reconstructed.','seo-magico'),['status'=>422,'retryable'=>false]);
                $provider.='<'.$entry['tag'].'>'.$token['start'].($accepted[$id]??$entry['text']).$token['end'].'</'.$entry['tag'].'>';
            }
            $candidate=$this->async_reconstruct_candidate($job,['improved_content'=>$provider]);
            if(is_wp_error($candidate))return $candidate;
        }else{
            $updated=$job['content'];
            foreach(array_reverse($plan['all'],true) as $id=>$entry){
                if (isset($dedup['removed'][$id])) continue;
                if (isset($dedup['patches'][$id])) {
                    $patch=$dedup['patches'][$id];
                    $updated=substr_replace($updated,$patch['text'],$patch['offset'],$patch['length']);
                } elseif(isset($accepted[$id])) $updated=substr_replace($updated,$accepted[$id],$entry['offset'],strlen($entry['text']));
            }
            $candidate=['improved_content'=>$updated,'source_for_overlap'=>$job['content'],'candidate_for_overlap'=>$updated,'numeric_source'=>$job['content'],'numeric_candidate'=>$updated,'candidate_references'=>array_merge($this->get_optimize_classic_reference_context($updated),(array)$job['acf_references'])];
        }
        if (!$this->optimize_rewrite_keeps_numeric_facts($candidate['numeric_source'],$candidate['numeric_candidate'],$job['reference_context'],$candidate['candidate_references']))return new WP_Error('provider_numeric_fact_changed',__('The AI omitted, changed or invented a number. The original content was kept unchanged.','seo-magico'),['status'=>422,'retryable'=>false]);
        if (!$this->rewrite_preserves_immutable_fragments($candidate['numeric_source'],$candidate['numeric_candidate']))return new WP_Error('provider_protected_content_changed',__('The AI changed protected content. The original content was kept unchanged.','seo-magico'),['status'=>422,'retryable'=>false]);
        if ($allow_reflow && !$metadata_only && !$dedup['removed']) {
            $semantic=$this->render_plain_reflow_html($job['content'],$plan,$accepted,(string)($job['prompt_context']??''));
            if (null!==$semantic) $candidate['improved_content']=$semantic;
        }
        if(!empty($job['elementor_map'])){
            $candidate['improved_content']=smg_elementor_identify_proposal($candidate['improved_content'],$job['elementor_map']);
            if(is_wp_error($candidate['improved_content']))return $candidate['improved_content'];
        }
        $metrics=$this->get_rewrite_overlap_diagnostics($candidate['source_for_overlap'],$candidate['candidate_for_overlap']);
        $job['rewrite_overlap']=$this->calculate_rewrite_overlap($candidate['source_for_overlap'],$candidate['candidate_for_overlap']);
        $job['attempt_overlaps'][]=round($job['rewrite_overlap']*100,1);
        $job['attempt_word_counts'][]=$metrics['candidate_words'];$job['attempt_hashes'][]=$metrics['candidate_hash'];$job['overlap_diagnostics']=$metrics;
        $job['candidate_content']=$metadata_only && !$dedup['removed'] ? $job['content'] : $candidate['improved_content'];$job['candidate_json']=$json_data;
        $changed=count($dedup['removed']);
        foreach($accepted as $id=>$text) if ($text!==$plan['eligible'][$id]['text']) ++$changed;
        $job['edit_summary']=['changed'=>$changed,'unchanged'=>count($plan['eligible'])-$changed,'protected'=>$result['protected']];
        if ($dedup['removed']) $job['edit_summary']['duplicates_removed']=count($dedup['removed']);
        return $job;
    }

	private function prepare_async_optimize_job() {
		$post_id       = $this->get_requested_post_id();
		$elementor_map = null;
		$is_elementor = smg_elementor_is_builder_page( $post_id );
		$title         = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content       = isset( $_POST['content'] ) ? (string) wp_unslash( $_POST['content'] ) : '';
		$received_map  = $this->get_requested_gutenberg_block_map();
		$image_id      = isset( $_POST['image_id'] ) ? intval( wp_unslash( $_POST['image_id'] ) ) : 0;
		$focus_keyword = isset( $_POST['focus_keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['focus_keyword'] ) ) : '';
		$prompt_context = isset( $_POST['prompt_context'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt_context'] ) ) : '';
		if ( ! $is_elementor && 'elementor' === ($received_map['kind'] ?? '') ) { return smg_elementor_edit_error(); }
		if ( $is_elementor ) {
			$elementor_source = smg_elementor_validate_projection( $post_id, $content, $received_map );
			if ( is_wp_error( $elementor_source ) ) { return $elementor_source; }
			$elementor_map = $elementor_source['map'];
		}
		if ( '' === $title || '' === $content ) {
			return new WP_Error( 'missing_content', __( 'Title and content are required.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
		}

		$source_hash = substr( hash( 'sha256', implode( ' ', $this->get_rewrite_words( $content ) ) ), 0, 16 );
		$expected_hash = isset( $_POST['smg_optimize_expected_source_hash'] ) && is_string( $_POST['smg_optimize_expected_source_hash'] )
			? sanitize_text_field( wp_unslash( $_POST['smg_optimize_expected_source_hash'] ) ) : '';
		if ( function_exists( 'smg_optimize_diagnostics_enabled' ) && smg_optimize_diagnostics_enabled()
			&& ( ! preg_match( '/^[a-f0-9]{16}$/', $expected_hash ) || ! hash_equals( $expected_hash, $source_hash ) ) ) {
			return new WP_Error( 'optimize_source_changed', __( 'The editor changed since the source check. Check it again before optimizing.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false ] );
		}

		$source_post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( $post_id > 0 && ! $source_post ) {
			return new WP_Error( 'post_not_found', __( 'The requested post was not found.', 'seo-magico' ), [ 'status' => 404, 'retryable' => false ] );
		}
		$gutenberg_content = '';
		$gutenberg_projection = '';
		$gutenberg_ai_map = null;
		$gutenberg_ai_tokens = [];
		$prepared_content = null;
		if ( $is_elementor || ( $source_post && $this->is_gutenberg_block_content( $source_post->post_content ) ) ) {
			$gutenberg_content = $is_elementor ? $elementor_source['virtual'] : $this->merge_gutenberg_assistant_projection( $source_post->post_content, $content, $received_map, $post_id );
			if ( is_wp_error( $gutenberg_content ) ) { return $gutenberg_content; }
			$gutenberg_ai_state = $this->build_gutenberg_assistant_state( $gutenberg_content, $post_id );
			$gutenberg_ai_map = $gutenberg_ai_state['block_map'];
			$gutenberg_projection = $gutenberg_ai_state['content'];
			if ( $is_elementor && count($gutenberg_ai_map['editable']) !== count($elementor_map['editable']) ) { return smg_elementor_edit_error('elementor_invalid_text'); }
			$content_for_ai = $this->build_gutenberg_ai_projection( $gutenberg_ai_state['content'], $gutenberg_ai_map, $gutenberg_ai_tokens );
			if ( is_wp_error( $content_for_ai ) ) { return $content_for_ai; }
		} else {
			$prepared_content = $this->prepare_assistant_content_for_ai( $content );
			$content_for_ai = $prepared_content['content_for_ai'];
		}

		$options = get_option( 'smg_settings', [] );
		$language = function_exists( 'smg_get_default_generation_language_code' ) ? smg_get_default_generation_language_code( $options ) : ( $options['language'] ?? 'en' );
		$model = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'content_assistant' ) : ( $options['model_selection'] ?? 'gemini-3.8-flash' );
		$site_topic = $options['site_topic'] ?? '';
		$assistant_v2_qa = function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled();
		if ( ! $assistant_v2_qa ) {
			return new WP_Error( 'async_optimize_requires_qa', __( 'The asynchronous Optimize route is limited to isolated QA.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] );
		}
		$reference_context = '' !== $gutenberg_content ? $this->get_optimize_gutenberg_reference_context( $gutenberg_content ) : $this->get_optimize_classic_reference_context( $content );
		$acf_references = $post_id > 0 && ! $is_elementor ? $this->get_optimize_acf_reference_context( $post_id ) : [];
		if ( is_wp_error( $acf_references ) ) { return $acf_references; }
		$reference_context = array_merge( $reference_context, $acf_references );
		$reference_context_json = $this->validate_optimize_reference_context( $reference_context );
		if ( is_wp_error( $reference_context_json ) ) { return $reference_context_json; }
		$single_pass = function_exists( 'smg_assistant_single_pass_enabled' ) && smg_assistant_single_pass_enabled();
		// In the direct contract the original protected links are sent as-is;
		// the existing immutable-fragment comparison validates them on return.
		$inline_link_plan = ! $single_pass && '' !== $gutenberg_content ? $this->build_inline_link_plan( $gutenberg_projection, $gutenberg_ai_map ) : [];
		if ( is_wp_error( $inline_link_plan ) ) { return $inline_link_plan; }
		$safe_edit_plan = null;
		if ($single_pass) {
			$safe_edit_plan=$this->build_safe_edit_plan($content,$gutenberg_projection,$gutenberg_ai_map);
			if(is_wp_error($safe_edit_plan))return $safe_edit_plan;
			$wire_segments=[];foreach($safe_edit_plan['eligible'] as $entry)$wire_segments[]=['id'=>$entry['id'],'tag'=>$entry['tag'],'text'=>$this->extract_optimize_reference_text($entry['text'])];
			$content_for_ai=wp_json_encode($wire_segments,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
			if(!is_string($content_for_ai)||strlen($content_for_ai)>100000)return $this->optimize_fact_ledger_error();
			$blueprint_source=['segments'=>[]];$source_fact_ledger=[];
		} else {
		$blueprint_source_content = '' !== $gutenberg_projection ? $gutenberg_projection : $content;
		$blueprint_source = $this->build_optimize_blueprint_source( $title, $blueprint_source_content, $gutenberg_ai_map );
		if ( is_wp_error( $blueprint_source ) ) { return $blueprint_source; }
		$source_fact_ledger = $this->build_optimize_source_fact_ledger( $blueprint_source['segments'], $reference_context );
		if ( is_wp_error( $source_fact_ledger ) ) { return $source_fact_ledger; }
		}
		$blueprint_input = $single_pass ? [] : [
			'assist_action'           => 'optimize_blueprint',
			'language'                => $language,
			'site_topic'              => $site_topic,
			'focus_keyword'           => $focus_keyword,
			'title'                   => $title,
			'user_context'            => $prompt_context,
			'source_segments_json'    => wp_json_encode( $blueprint_source['segments'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'source_reference_json'   => $reference_context_json,
			'source_fact_ledger_json' => wp_json_encode( $source_fact_ledger, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
		];
		$saved_post_hash = $source_post ? hash( 'sha256', (string) $source_post->post_content ) : '';
		$qa_source_parity = [
			'submitted_words'       => count( $this->get_rewrite_words( $content ) ),
			'saved_post_words'      => $source_post ? count( $this->get_rewrite_words( $source_post->post_content ) ) : 0,
			'submitted_hash'        => $source_hash,
			'checked_hash_matches'  => '' !== $expected_hash && hash_equals( $expected_hash, $source_hash ),
		];
		return [
			'user_id'              => get_current_user_id(),
			'post_id'              => $post_id,
			'title'                => $title,
			'content'              => $content,
			'content_for_ai'      => $content_for_ai,
			'image_id'             => $image_id,
			'focus_keyword'        => $focus_keyword,
			'prompt_context'       => $prompt_context,
			'language'             => $language,
			'site_topic'           => $site_topic,
			'model'                => $model,
            'ai_provider'          => SMG_VNext_Client::openrouter_selected() ? 'openrouter' : 'gemini',
			'assistant_v2_qa'      => true,
			'source_hash'          => $source_hash,
			'saved_post_hash'      => $saved_post_hash,
			'elementor_map'        => $elementor_map,
			'qa_source_parity'     => $qa_source_parity,
			'qa_diagnostics'       => function_exists( 'smg_optimize_diagnostics_enabled' ) && smg_optimize_diagnostics_enabled(),
			'gutenberg_content'    => $gutenberg_content,
			'gutenberg_projection' => $gutenberg_projection,
			'inline_link_plan'     => $inline_link_plan,
			'gutenberg_ai_map'     => $gutenberg_ai_map,
			'gutenberg_ai_tokens'  => $gutenberg_ai_tokens,
			'prepared_content'     => $prepared_content,
			'reference_context'    => $reference_context,
			'acf_references'       => $acf_references,
			'blueprint_source'     => $blueprint_source,
			'source_fact_ledger'   => $source_fact_ledger,
			'blueprint_input'      => $blueprint_input,
			'single_pass'         => $single_pass,
            'safe_edit_plan'      => $safe_edit_plan,
			'proxy_data'          => $single_pass ? [
				'assist_action' => 'optimize', 'content_body' => $content_for_ai,
				'post_title' => $title, 'language' => $language, 'site_topic' => $site_topic,
				'focus_keyword' => $focus_keyword, 'user_context' => $prompt_context,
				'source_word_count' => count( $this->get_rewrite_words( $content ) ),
				'source_reference_json' => $reference_context_json,
				'edit_protocol' => 'segments_v1',
			] : [],
			'rewrite_attempts'     => 0,
			'attempt_overlaps'     => [],
			'attempt_word_counts'  => [],
			'attempt_hashes'       => [],
			'forbidden_rewrite_phrases' => [],
		];
	}

	private function async_job_source_is_current( array $job ) {
		$post_id = absint( $job['post_id'] ?? 0 );
		if ( $post_id < 1 ) { return true; }
		$post = get_post( $post_id );
		if ( ! empty( $job['elementor_map'] ) ) {
			return $post && smg_elementor_is_builder_page( $post_id ) && hash_equals( (string) $job['elementor_map']['source_hash'], hash( 'sha256', (string) get_post_meta( $post_id, '_elementor_data', true ) ) );
		}
		return $post && hash_equals( (string) ( $job['saved_post_hash'] ?? '' ), hash( 'sha256', (string) $post->post_content ) );
	}

	private function async_mark_error( array $job, $error, $stage, $model ) {
		$meta = is_wp_error( $error ) ? $error->get_error_data() : [];
		$meta = is_array( $meta ) ? $meta : [];
		$status = function_exists( 'smg_ai_error_status' )
			? smg_ai_error_status( is_wp_error( $error ) ? $error->get_error_code() : 'internal_error', $meta )
			: ( isset( $meta['status'] ) ? (int) $meta['status'] : 500 );
		if ( $status < 400 || $status > 599 ) { $status = 500; }
		$code = is_wp_error( $error ) ? sanitize_key( (string) $error->get_error_code() ) : 'internal_error';
		$request_id = isset( $meta['request_id'] ) ? sanitize_text_field( (string) $meta['request_id'] ) : '';
		if ( '' === $request_id ) { $request_id = sanitize_text_field( (string) ( $job['request_id'] ?? '' ) ); }
		$payload = [
			'error_code'     => $code,
			'message'        => is_wp_error( $error ) ? sanitize_text_field( $error->get_error_message() ) : __( 'SEO Magic could not complete the asynchronous optimization.', 'seo-magico' ),
			'status'         => $status,
			'retryable'      => isset( $meta['retryable'] ) ? (bool) $meta['retryable'] : in_array( $status, [ 429, 500, 502, 503, 504 ], true ),
			'request_id'     => $request_id,
			'qa_stage'       => substr( preg_replace( '/[^a-z0-9._-]/', '', strtolower( (string) $stage ) ), 0, 48 ),
			'qa_http_status' => $status,
			'qa_model'       => substr( preg_replace( '/[^a-zA-Z0-9._-]/', '', (string) $model ), 0, 64 ),
		];
		if ( function_exists( 'smg_vnext_functional_qa_diagnostics' ) ) {
			$functional_qa = smg_vnext_functional_qa_diagnostics( $meta );
			if ( is_array( $functional_qa ) ) { $payload['qa_vnext_diagnostics'] = $functional_qa; }
		}
		if ( 'blueprint_contract_limits_after_fallback' === $code
			&& ! empty( $job['assistant_v2_qa'] ) && ! empty( $job['qa_diagnostics'] )
			&& function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled()
			&& function_exists( 'smg_ai_sanitize_qa_blueprint_diagnostics' ) ) {
			$qa_diagnostics = smg_ai_sanitize_qa_blueprint_diagnostics( $meta['qa_diagnostics'] ?? null );
			if ( is_array( $qa_diagnostics ) ) {
				$payload['qa_worker_stage']     = $qa_diagnostics['stage'];
				$payload['qa_requested_model']  = $qa_diagnostics['requested_model'];
				$payload['qa_model_used']       = $qa_diagnostics['model_used'];
				$payload['qa_fallback_reason']  = $qa_diagnostics['fallback_reason'];
				$payload['qa_attempts']         = $qa_diagnostics['attempts'];
				$payload['qa_limit_violations'] = $qa_diagnostics['limit_violations'];
			}
		}
		if ( 'rewrite.validation' === (string) $stage
			&& 'provider_invalid_block_response' === $code
			&& ! empty( $job['assistant_v2_qa'] ) && ! empty( $job['qa_diagnostics'] )
			&& function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled() ) {
			$gutenberg_diagnostic = $this->get_gutenberg_failure_diagnostic( new WP_Error( $code, '', $meta ) );
			if ( is_array( $gutenberg_diagnostic ) ) {
				$payload['qa_gutenberg_failure_code'] = $gutenberg_diagnostic['code'];
				$payload['qa_gutenberg_segment_index'] = $gutenberg_diagnostic['segment_index'];
				$payload['qa_gutenberg_segment_type'] = $gutenberg_diagnostic['segment_type'];
			}
		}
		if ( 'rewrite.validation' === (string) $stage
			&& 'provider_numeric_fact_changed' === $code
			&& ! empty( $job['assistant_v2_qa'] ) && ! empty( $job['qa_diagnostics'] )
			&& function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled()
			&& function_exists( 'smg_optimize_diagnostics_enabled' ) && smg_optimize_diagnostics_enabled() ) {
			$numeric_diagnostic = $this->sanitize_optimize_numeric_fact_diagnostic( $meta['qa_numeric_diagnostic'] ?? null );
			if ( is_array( $numeric_diagnostic ) ) {
				$payload['qa_numeric_diagnostic'] = $numeric_diagnostic;
			}
		}
		if ( ! empty( $job['qa_diagnostics'] ) && 'provider_unsupported_absolute_claim' === $code && isset( $meta['rejected_preview'] ) ) {
			$payload['rejected_preview'] = substr( (string) $meta['rejected_preview'], 0, 320 );
		}
        if ( function_exists( 'smg_ai_record_transport' ) && 'optimize.validation' === $stage ) {
            smg_ai_record_transport( $job['ai_provider'] ?? 'gemini', 'assistant', 'optimize', (string) $model, (string) ( $job['rewrite_model_used'] ?? '' ), 'validation-' . (string) $job['job_id'], $status, $code, microtime( true ), [], 'validation' );
        }
		$job['status'] = 'failed';
		$job['phase']  = 'failed';
		$job['lease_until'] = 0;
		$job['error']  = $payload;
		smg_assistant_async_release_active_lock( $job );
		smg_assistant_async_save_job( $job );
	}

	private function async_provider_call( array $job, $stage, array $input, $model ) {
        if ( ( $job['ai_provider'] ?? ( smg_or_model_id( $model ) ? 'openrouter' : 'gemini' ) ) !== ( SMG_VNext_Client::openrouter_selected() ? 'openrouter' : 'gemini' ) ) return new WP_Error( 'provider_changed', __( 'The AI provider changed. Start a new request.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false ] );
		$GLOBALS['smg_ai_request_id'] = sanitize_key( 'req-' . (string) $job['job_id'] . '-' . $stage . '-' . absint( $job['rewrite_attempts'] ?? 0 ) );
		$GLOBALS['smg_ai_operation_id'] = sanitize_key( 'op-' . (string) $job['job_id'] );
		if ( function_exists( 'smg_ai_set_resource_context' ) ) {
			smg_ai_set_resource_context( 'post', absint( $job['post_id'] ?? 0 ) );
		}
		$mock = apply_filters( 'smg_assistant_async_provider_response', null, $stage, $input, $model, $job );
		if ( null !== $mock ) {
			return $mock;
		}
		if ( ! function_exists( 'smg_call_assistant_v2_qa' ) ) {
			return new WP_Error( 'assistant_v2_qa_unavailable', __( 'The isolated Content Assistant QA client is unavailable.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] );
		}
		return smg_call_assistant_v2_qa( $stage, $input, $model, 'optimize' === $stage ? 58 : ( function_exists( 'smg_assistant_async_qa_timeout' ) ? smg_assistant_async_qa_timeout() : 45 ) );
	}

	private function process_async_blueprint_phase( array $job ) {
		$result = $this->async_provider_call( $job, 'blueprint', (array) $job['blueprint_input'], (string) $job['model'] );
		if ( is_wp_error( $result ) ) {
			$this->async_mark_error( $job, $result, 'blueprint.transport', $job['model'] );
			return;
		}
		if ( ! is_array( $result ) ) {
			$this->async_mark_error( $job, new WP_Error( 'optimize_blueprint_unavailable', __( 'SEO Magic could not prepare a factual rewrite brief.', 'seo-magico' ), [ 'status' => 502, 'retryable' => true ] ), 'blueprint.transport', $job['model'] );
			return;
		}
		$blueprint_model = isset( $result['_smg_model_used'] ) && is_string( $result['_smg_model_used'] ) ? $result['_smg_model_used'] : $job['model'];
		unset( $result['_smg_model_used'] );
		$rewrite_blueprint = $this->normalize_optimize_blueprint( $result, count( $job['blueprint_source']['segments'] ), $job['source_fact_ledger'] );
		if ( is_wp_error( $rewrite_blueprint ) ) {
			$this->async_mark_error( $job, $rewrite_blueprint, 'blueprint.normalize', $blueprint_model );
			return;
		}
		foreach ( $rewrite_blueprint['segments'] as $index => &$brief_segment ) {
			$source_segment = $job['blueprint_source']['segments'][ $index ] ?? [];
			$brief_segment['tag'] = sanitize_key( (string) ( $source_segment['tag'] ?? 'p' ) );
			$brief_segment['protected_literals'] = array_values( array_map( 'strval', (array) ( $source_segment['protected_literals'] ?? [] ) ) );
		}
		unset( $brief_segment );
		if ( ! $this->optimize_blueprint_keeps_numeric_facts( $job['blueprint_source']['segments'], $rewrite_blueprint, $job['reference_context'] ) ) {
			$this->async_mark_error( $job, new WP_Error( 'optimize_blueprint_numeric_omission', __( 'The AI factual brief omitted or invented a number. SEO Magic kept your original content unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ), 'blueprint.numeric', $blueprint_model );
			return;
		}
		$structure_template = '' !== $job['gutenberg_content']
			? $this->build_empty_gutenberg_rewrite_template( $job['content_for_ai'], $job['gutenberg_ai_tokens'] )
			: '';
		$writer_blueprint = $this->build_writer_rewrite_blueprint( $rewrite_blueprint, '' !== $job['gutenberg_content'] );
		if ( is_wp_error( $writer_blueprint ) ) {
			$this->async_mark_error( $job, $writer_blueprint, 'blueprint.writer_preparation', $blueprint_model );
			return;
		}
		if ( ! empty( $job['inline_link_plan'] ) ) {
			$writer_blueprint = $this->apply_inline_link_plan_to_writer( $writer_blueprint, $job['inline_link_plan'] );
		}
		$writer_blueprint['source_title'] = $job['title'];
		$writer_blueprint['reference_context'] = $job['reference_context'];
		if ( '' === $job['gutenberg_content'] ) {
			$protected_tokens = array_keys( array_merge( $job['prepared_content']['protected_fragments'] ?? [], $job['prepared_content']['persistent_fragments'] ?? [] ) );
			$writer_blueprint['protected_tokens'] = $protected_tokens;
		}
		$proxy_data = [
			'assist_action'      => 'optimize',
			'language'           => $job['language'],
			'user_context'       => $job['prompt_context'],
			'focus_keyword'      => $job['focus_keyword'],
			'site_topic'         => $job['site_topic'],
			'rewrite_blueprint'  => wp_json_encode( $writer_blueprint, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'structure_template' => $structure_template,
			'source_word_count'  => count( $this->get_rewrite_words( $job['content'] ) ),
		];
		$job['rewrite_blueprint'] = $rewrite_blueprint;
		$job['proxy_data'] = $proxy_data;
		$job['blueprint_model'] = $blueprint_model;
		$job['status'] = 'processing';
		$job['phase'] = 'rewrite';
		$job['lease_until'] = 0;
		smg_assistant_async_save_job( $job );
		smg_assistant_async_schedule_tick( $job['job_id'], 1 );
	}

	private function process_async_rewrite_phase( array $job ) {
		$attempt = absint( $job['rewrite_attempts'] ?? 0 ) + 1;
		if ( $attempt > ( ! empty( $job['single_pass'] ) ? 2 : 3 ) ) {
			$this->async_mark_error( $job, new WP_Error( 'async_rewrite_attempt_limit', __( 'The rewrite attempt limit was reached.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ), 'rewrite.limit', $job['model'] );
			return;
		}
		$job['rewrite_attempts'] = $attempt;
		$model = (string) $job['model'];
		$input = (array) $job['proxy_data'];
		if ( $attempt > 1 && empty( $job['single_pass'] ) ) {
			$input['retry_feedback'] = [
				'attempt'                  => $attempt,
				'previous_overlap_percent' => round( (float) ( $job['rewrite_overlap'] ?? 0 ) * 100, 1 ),
				'forbidden_phrases'        => array_slice( (array) ( $job['forbidden_rewrite_phrases'] ?? [] ), 0, 32 ),
			];
		}
		$result = $this->async_provider_call( $job, ! empty( $job['single_pass'] ) ? 'optimize' : 'rewrite', $input, $model );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$data = is_array( $data ) ? $data : [];
			$status = isset( $data['status'] ) ? (int) $data['status'] : 500;
			$retryable = isset( $data['retryable'] ) ? (bool) $data['retryable'] : in_array( $status, [ 429, 500, 502, 503, 504 ], true );
			// Only retry the local preflight that explicitly did not send a generation.
			if ( $retryable && 1 === $attempt && 'vnext_credentials_ready_retry' === $result->get_error_code() ) {
				$job['last_error'] = [ 'error_code' => $result->get_error_code(), 'status' => $status ];
				$job['phase'] = 'rewrite';
				$job['lease_until'] = 0;
				smg_assistant_async_save_job( $job );
				smg_assistant_async_schedule_tick( $job['job_id'], 1 );
				return;
			}
			$this->async_mark_error( $job, $result, ( ! empty( $job['single_pass'] ) ? 'optimize.transport' : 'rewrite.transport' ), $model );
			return;
		}
		if ( ! is_array( $result ) ) {
			$this->async_mark_error( $job, new WP_Error( 'provider_invalid_response', __( 'The AI did not return usable optimized content.', 'seo-magico' ), [ 'status' => 502, 'retryable' => true ] ), ( ! empty( $job['single_pass'] ) ? 'optimize.transport' : 'rewrite.transport' ), $model );
			return;
		}
		if ( isset( $result['_smg_model_used'] ) ) {
			$job['rewrite_model_used'] = sanitize_text_field( (string) $result['_smg_model_used'] );
			unset( $result['_smg_model_used'] );
		} else {
			$job['rewrite_model_used'] = $model;
		}
		if ( ! empty( $job['single_pass'] ) ) {
			$validated = $this->validate_single_pass_result( $job, $result );
			if ( is_wp_error( $validated ) ) { $this->async_mark_error( $job, $validated, 'optimize.validation', $model ); return; }
			$this->process_async_preview_phase( $validated );
			return;
		}
		$job['json_data'] = $result;
		$job['status'] = 'processing';
		$job['phase'] = 'validation';
		$job['lease_until'] = 0;
		smg_assistant_async_save_job( $job );
		smg_assistant_async_schedule_tick( $job['job_id'], 1 );
	}


	private function validate_elementor_provider_segments( $provider_content, $segments, array $tokens, array $map ) {
		if ( is_wp_error( $segments ) ) return $segments;
		$expected = [];
		foreach ( $tokens as $token ) { $expected[]=$token['start']; $expected[]=$token['end']; }
		preg_match_all( '/%%SMG_EDIT_[A-Z0-9_]+_(?:START|END)%%/i', $provider_content, $found );
		if ( $found[0] !== $expected || count( $segments ) !== count( $map['editable'] ) ) return smg_elementor_edit_error('elementor_invalid_text');
		$projection='';
		foreach($segments as $segment) $projection.='<p>'.$segment['inner'].'</p>';
		$checked=smg_elementor_identify_proposal($projection,$map);
		return is_wp_error($checked)?$checked:$segments;
	}
	private function async_reconstruct_candidate( array $job, array $json_data ) {
		$provider_content = isset( $json_data['improved_content'] ) && is_string( $json_data['improved_content'] ) ? $json_data['improved_content'] : '';
		if ( '' === trim( $provider_content ) ) {
			return new WP_Error( 'provider_invalid_response', __( 'The AI did not return usable optimized content.', 'seo-magico' ), [ 'status' => 502, 'retryable' => true ] );
		}
		if ( '' !== $job['gutenberg_content'] ) {
			$provider_segments = $this->extract_gutenberg_ai_segments( $provider_content, $job['gutenberg_ai_map'], $job['gutenberg_ai_tokens'] );
			if ( ! empty( $job['elementor_map'] ) ) {
				$provider_segments = $this->validate_elementor_provider_segments( $provider_content, $provider_segments, $job['gutenberg_ai_tokens'], $job['elementor_map'] );
				if ( is_wp_error( $provider_segments ) ) return $provider_segments;
			}
			if ( ! is_wp_error( $provider_segments ) ) {
				$provider_segments = $this->restore_inline_link_segments( $provider_segments, (array) ( $job['inline_link_plan'] ?? [] ), $provider_content, $json_data );
				if ( is_wp_error( $provider_segments ) ) { return $provider_segments; }
				$original_segments = $this->extract_gutenberg_assistant_segments( $job['gutenberg_projection'], $job['gutenberg_ai_map'] );
				if ( is_wp_error( $original_segments ) ) { return $original_segments; }
				foreach ( $original_segments as $segment_id => $original_segment ) {
					if ( ! isset( $provider_segments[ $segment_id ] ) || ! $this->rewrite_preserves_immutable_fragments( $original_segment['inner'], $provider_segments[ $segment_id ]['inner'] ) ) {
						return new WP_Error( 'provider_protected_content_changed', __( 'The AI changed protected Gutenberg content. The original content was kept unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
					}
				}
				$validated_map = $this->validate_gutenberg_assistant_map( $job['gutenberg_content'], $job['post_id'], $job['gutenberg_ai_map'] );
				$improved_block_content = is_wp_error( $validated_map )
					? $validated_map
					: $this->serialize_gutenberg_assistant_segments( $job['gutenberg_content'], $provider_segments, $validated_map, ! empty( $job['safe_edit_plan'] ) );
			} else {
				$improved_block_content = $provider_segments;
			}
			if ( is_wp_error( $improved_block_content ) ) {
				$error_data = [ 'status' => 422, 'retryable' => false ];
				$gutenberg_diagnostic = $this->get_gutenberg_failure_diagnostic( $improved_block_content );
				if ( is_array( $gutenberg_diagnostic ) ) {
					$error_data['qa_gutenberg_diagnostic'] = $gutenberg_diagnostic;
				}
				return new WP_Error( 'provider_invalid_block_response', __( 'The AI did not return every protected Gutenberg text segment. The original content was kept unchanged.', 'seo-magico' ), $error_data );
			}
			if ( ! empty( $job['inline_link_plan'] ) && ! $this->rewrite_preserves_immutable_fragments( $job['gutenberg_content'], $improved_block_content ) ) { return $this->inline_link_error(); }
			$improved_content = $this->build_gutenberg_assistant_state( $improved_block_content, $job['post_id'] )['content'];
			$source_for_overlap = $job['content'];
			$candidate_for_overlap = $improved_content;
			$numeric_source = $job['gutenberg_content'];
			$numeric_candidate = $improved_block_content;
		} else {
			$provider_segments = [];
			if ( ! $this->rewrite_preserves_placeholders( $provider_content, $job['prepared_content'] ) ) {
				return new WP_Error( 'provider_protected_content_changed', __( 'The AI omitted or duplicated a protected element. The original content was kept unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
			}
			$improved_content = $this->finalize_assistant_content( $provider_content, $job['prepared_content'] );
			if ( ! $this->rewrite_preserves_immutable_fragments( $job['content'], $improved_content ) ) {
				return new WP_Error( 'provider_protected_content_changed', __( 'The AI changed protected content. The original content was kept unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
			}
			$source_for_overlap = $job['content'];
			$candidate_for_overlap = $improved_content;
			$numeric_source = $job['content'];
			$numeric_candidate = $improved_content;
		}
		$candidate_references = '' !== $job['gutenberg_content']
			? $this->get_optimize_gutenberg_reference_context( $numeric_candidate )
			: $this->get_optimize_classic_reference_context( $improved_content );
		$candidate_references = array_merge( $candidate_references, (array) $job['acf_references'] );
		return compact( 'improved_content', 'source_for_overlap', 'candidate_for_overlap', 'numeric_source', 'numeric_candidate', 'candidate_references', 'provider_segments' );
	}

	/** Single generation, independent local validation; no article is written here. */
	private function validate_single_pass_result( array $job, array $json_data ) {
		if ( ! $this->async_job_source_is_current( $job ) ) {
			return new WP_Error( 'async_source_changed', __( 'The source changed while Optimize was processing. The original content was kept unchanged.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false ] );
		}
		if (!empty($job['safe_edit_plan'])) return $this->validate_segment_protocol_result($job,$json_data);
		$candidate = $this->async_reconstruct_candidate( $job, $json_data );
		if ( is_wp_error( $candidate ) ) return $candidate;
		$numeric_valid = $this->optimize_rewrite_keeps_numeric_facts( $candidate['numeric_source'], $candidate['numeric_candidate'], $job['reference_context'], $candidate['candidate_references'] );
		// In a protected builder, numeric facts must remain in their original text leaf.
		foreach ( (array) $candidate['provider_segments'] as $id => $segment ) {
			$original = $job['blueprint_source']['segments'][ (int) $id - 1 ] ?? null;
			if ( ! is_array( $original ) || (int) $original['id'] !== (int) $id || ! $this->optimize_numeric_fact_sets_match( $original['text'], $segment['inner'] ) ) { $numeric_valid = false; break; }
		}
		if ( ! $numeric_valid ) return new WP_Error( 'provider_numeric_fact_changed', __( 'The AI omitted, changed or invented a number. The original content was kept unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
		if ( ! $this->optimize_rewrite_avoids_new_absolute_claims( $job['source_fact_ledger'], $candidate['candidate_for_overlap'] ) ) return new WP_Error( 'provider_unsupported_absolute_claim', __( 'The rewrite introduced an unsupported guarantee or absolute claim. The original content was kept unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
		if ( ! $this->optimize_rewrite_fact_coverage_valid( $json_data['fact_coverage'] ?? null, $job['source_fact_ledger'], $candidate['candidate_for_overlap'], (array) $candidate['provider_segments'] ) ) return new WP_Error( 'provider_fact_coverage_incomplete', __( 'The AI did not account for every source passage. The original content was kept unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
		// No automatic rewrite solely to force lexical novelty. A careful edit of a
		// legal document may rightly retain wording; users review the proposal.
		$overlap = 0.0;
		$this->rewrite_is_too_similar( $candidate['source_for_overlap'], $candidate['candidate_for_overlap'], $overlap );
		$metrics = $this->get_rewrite_overlap_diagnostics( $candidate['source_for_overlap'], $candidate['candidate_for_overlap'] );
		$job['rewrite_overlap'] = $overlap;
		$job['attempt_overlaps'][] = round( $overlap * 100, 1 );
		$job['attempt_word_counts'][] = $metrics['candidate_words'];
		$job['attempt_hashes'][] = $metrics['candidate_hash'];
		$job['overlap_diagnostics'] = $metrics;
		if ( ! empty( $job['elementor_map'] ) ) {
			$candidate['improved_content'] = smg_elementor_identify_proposal( $candidate['improved_content'], $job['elementor_map'] );
			if ( is_wp_error( $candidate['improved_content'] ) ) return $candidate['improved_content'];
		}
		$job['candidate_content'] = $candidate['improved_content'];
		$job['candidate_json'] = $json_data;
		return $job;
	}

	private function process_async_validation_phase( array $job ) {
		$json_data = (array) ( $job['json_data'] ?? [] );
		$model = (string) ( $job['rewrite_model_used'] ?? $job['model'] );
		$candidate = $this->async_reconstruct_candidate( $job, $json_data );
		if ( is_wp_error( $candidate ) ) {
			$this->async_mark_error( $job, $candidate, 'rewrite.validation', $model );
			return;
		}
		if ( ! $this->optimize_rewrite_keeps_numeric_facts( $candidate['numeric_source'], $candidate['numeric_candidate'], $job['reference_context'], $candidate['candidate_references'] ) ) {
			$error_data = [ 'status' => 422, 'retryable' => false ];
			if ( ! empty( $job['assistant_v2_qa'] ) && ! empty( $job['qa_diagnostics'] )
				&& function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled()
				&& function_exists( 'smg_optimize_diagnostics_enabled' ) && smg_optimize_diagnostics_enabled() ) {
				$numeric_diagnostic = $this->get_optimize_numeric_fact_diagnostic( $candidate['numeric_source'], $candidate['numeric_candidate'], $job['reference_context'], $candidate['candidate_references'] );
				if ( is_array( $numeric_diagnostic ) ) {
					$error_data['qa_numeric_diagnostic'] = $numeric_diagnostic;
				}
			}
			$this->async_mark_error( $job, new WP_Error( 'provider_numeric_fact_changed', __( 'The AI omitted, changed or invented a number. The original content was kept unchanged.', 'seo-magico' ), $error_data ), 'rewrite.validation', $model );
			return;
		}
		if ( ! $this->optimize_rewrite_avoids_new_absolute_claims( $job['source_fact_ledger'], $candidate['candidate_for_overlap'] ) ) {
			$data = [ 'status' => 422, 'retryable' => false ];
			if ( ! empty( $job['qa_diagnostics'] ) ) {
				$data['rejected_preview'] = $this->get_optimize_unsupported_absolute_excerpt( $job['source_fact_ledger'], $candidate['candidate_for_overlap'] );
			}
			$this->async_mark_error( $job, new WP_Error( 'provider_unsupported_absolute_claim', __( 'The rewrite introduced an unsupported guarantee or absolute claim. The original content was kept unchanged.', 'seo-magico' ), $data ), 'rewrite.validation', $model );
			return;
		}
		if ( ! $this->optimize_rewrite_fact_coverage_valid( $json_data['fact_coverage'] ?? null, $job['rewrite_blueprint']['fact_ledger'], $candidate['candidate_for_overlap'], (array) $candidate['provider_segments'] ) ) {
			$this->async_mark_error( $job, new WP_Error( 'provider_fact_coverage_incomplete', __( 'The AI did not account for every source passage. The original content was kept unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ), 'rewrite.validation', $model );
			return;
		}
		if ( ! $this->optimize_rewrite_required_terms_valid( $job['rewrite_blueprint'], $candidate['candidate_for_overlap'], (array) $candidate['provider_segments'] ) ) {
			$this->async_mark_error( $job, new WP_Error( 'provider_required_detail_missing', __( 'The rewrite omitted a specific factual detail. Your original content was retained.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ), 'rewrite.validation', $model );
			return;
		}
		$overlap = 0.0;
		$is_too_similar = $this->rewrite_is_too_similar( $candidate['source_for_overlap'], $candidate['candidate_for_overlap'], $overlap );
		$diagnostics = $this->get_rewrite_overlap_diagnostics( $candidate['source_for_overlap'], $candidate['candidate_for_overlap'] );
		$job['rewrite_overlap'] = $overlap;
		$job['attempt_overlaps'][] = round( $overlap * 100, 1 );
		$job['attempt_word_counts'][] = $diagnostics['candidate_words'];
		$job['attempt_hashes'][] = $diagnostics['candidate_hash'];
		$job['overlap_diagnostics'] = $diagnostics;
		if ( $is_too_similar && absint( $job['rewrite_attempts'] ) < 3 ) {
			$job['forbidden_rewrite_phrases'] = array_values( array_unique( array_merge(
				(array) ( $job['forbidden_rewrite_phrases'] ?? [] ),
				$this->get_shared_rewrite_phrases( $candidate['source_for_overlap'], $candidate['candidate_for_overlap'], 24 )
			) ) );
			$job['phase'] = 'rewrite';
			$job['lease_until'] = 0;
			smg_assistant_async_save_job( $job );
			smg_assistant_async_schedule_tick( $job['job_id'], 1 );
			return;
		}
		if ( $is_too_similar ) {
			$this->async_mark_error( $job, new WP_Error( 'provider_rewrite_too_similar', __( 'SEO Magic could not produce a sufficiently different rewrite. The original content was left unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ), 'rewrite.validation', $model );
			return;
		}
		if ( ! empty( $job['elementor_map'] ) ) {
			if ( ! $this->async_job_source_is_current($job) ) { $this->async_mark_error($job,smg_elementor_edit_error(),'rewrite.validation',$model); return; }
			$candidate['improved_content'] = smg_elementor_identify_proposal($candidate['improved_content'],$job['elementor_map']);
			if ( is_wp_error($candidate['improved_content']) ) { $this->async_mark_error($job,$candidate['improved_content'],'rewrite.validation',$model); return; }
		}
		$job['candidate_content'] = $candidate['improved_content'];
		$job['candidate_json'] = $json_data;
		$job['status'] = 'processing';
		$job['phase'] = 'preview';
		$job['lease_until'] = 0;
		smg_assistant_async_save_job( $job );
		smg_assistant_async_schedule_tick( $job['job_id'], 1 );
	}

	private function build_optimize_preview_response( array $job ) {
		$json_data = (array) ( $job['candidate_json'] ?? [] );
		$image_thumbnail_url = ! empty( $job['image_id'] ) ? wp_get_attachment_image_url( absint( $job['image_id'] ), 'medium' ) : '';
		$response_data = [
			'post_title'        => sanitize_text_field( $json_data['post_title'] ?? '' ),
			'seo_title'         => sanitize_text_field( $json_data['seo_title'] ?? '' ),
			'meta_description'  => sanitize_textarea_field( $json_data['meta_description'] ?? '' ),
			'og_title'          => sanitize_text_field( $json_data['og_title'] ?? '' ),
			'og_description'    => sanitize_textarea_field( $json_data['og_description'] ?? '' ),
			'url_slug'          => sanitize_title( $json_data['url_slug'] ?? '' ),
			'suggested_tags'    => array_map( 'sanitize_text_field', is_array( $json_data['suggested_tags'] ?? null ) ? $json_data['suggested_tags'] : [] ),
			'image_alt_text'    => sanitize_text_field( $json_data['image_alt_text'] ?? '' ),
			'improved_content'  => (string) ( $job['candidate_content'] ?? '' ),
			'image_thumbnail_url'=> esc_url( $image_thumbnail_url ),
			'rewrite_attempts'   => absint( $job['rewrite_attempts'] ?? 0 ),
			'lexical_overlap_percent' => round( (float) ( $job['rewrite_overlap'] ?? 0 ) * 100, 1 ),
			'rewrite_model'      => sanitize_text_field( (string) ( $job['rewrite_model_used'] ?? $job['model'] ) ),
			'attempt_overlaps'   => array_values( (array) ( $job['attempt_overlaps'] ?? [] ) ),
			'attempt_word_counts'=> array_values( (array) ( $job['attempt_word_counts'] ?? [] ) ),
			'attempt_hashes'     => array_values( (array) ( $job['attempt_hashes'] ?? [] ) ),
		];
        if(isset($job['edit_summary'])) {
            $response_data['edit_summary']=$job['edit_summary'];
            $response_data['edit_summary_message']=sprintf(__('Text segments changed: %1$d. Editable segments kept unchanged: %2$d. Other segments kept unchanged in the edit map: %3$d. Review the proposal before saving.','seo-magico'),$job['edit_summary']['changed'],$job['edit_summary']['unchanged'],$job['edit_summary']['protected']);
            if (!empty($job['edit_summary']['duplicates_removed'])) {
                $response_data['edit_summary_message'].=' '.sprintf(__('Identical consecutive paragraphs removed: %d.','seo-magico'),$job['edit_summary']['duplicates_removed']);
            }
        }
		if ( ! empty( $job['qa_source_parity'] ) ) {
			$metrics = (array) ( $job['overlap_diagnostics'] ?? [] );
			$response_data['qa_source_parity'] = array_merge( $job['qa_source_parity'], [
				'source_words'      => $metrics['source_words'] ?? 0,
				'candidate_words'   => $metrics['candidate_words'] ?? 0,
				'source_unique4'    => $metrics['source_unique_4'] ?? 0,
				'candidate_unique4' => $metrics['candidate_unique_4'] ?? 0,
				'shared4'           => $metrics['shared_4'] ?? 0,
				'source_unique7'    => $metrics['source_unique_7'] ?? 0,
				'candidate_unique7' => $metrics['candidate_unique_7'] ?? 0,
				'shared7'           => $metrics['shared_7'] ?? 0,
				'overlap_percent'   => round( (float) ( $job['rewrite_overlap'] ?? 0 ) * 100, 1 ),
				'rewrite_attempts'  => absint( $job['rewrite_attempts'] ?? 0 ),
				'rewrite_model'     => sanitize_text_field( (string) ( $job['rewrite_model_used'] ?? $job['model'] ) ),
			] );
		}
		if ( function_exists( 'smg_add_to_generation_log' ) ) {
			smg_add_to_generation_log( absint( $job['post_id'] ?? 0 ), 'content_assist_optimize', [
				'summary' => 'Content Assistant: Optimize',
                'label' => empty( $job['post_id'] ) ? sanitize_text_field( $response_data['post_title'] ?: ( $job['title'] ?? '' ) ) : '',
				'rewrite_attempts' => absint( $job['rewrite_attempts'] ?? 0 ),
				'overlap_percent' => round( (float) ( $job['rewrite_overlap'] ?? 0 ) * 100, 1 ),
				'rewrite_model' => sanitize_text_field( (string) ( $job['rewrite_model_used'] ?? $job['model'] ) ),
				'generated_fields' => [
					'post_title' => $response_data['post_title'],
					'seo_title' => $response_data['seo_title'],
					'meta_description' => $response_data['meta_description'],
					'og_title' => $response_data['og_title'],
					'og_description' => $response_data['og_description'],
					'url_slug' => $response_data['url_slug'],
					'image_alt_text' => $response_data['image_alt_text'],
					'suggested_tags' => count( $response_data['suggested_tags'] ),
				],
			] );
		}
		if ( function_exists( 'smg_increment_generation_count' ) ) { smg_increment_generation_count(); }
		return $response_data;
	}

	private function process_async_preview_phase( array $job ) {
		if ( ! $this->async_job_source_is_current( $job ) ) {
			smg_assistant_async_fail_job( $job, 'async_source_changed', __( 'The source changed while Optimize was processing. The original content was kept unchanged.', 'seo-magico' ), 409, false );
			return;
		}
		$job['result'] = $this->build_optimize_preview_response( $job );
		$job['status'] = 'ready';
		$job['phase'] = 'preview_ready';
		$job['lease_until'] = 0;
		smg_assistant_async_release_active_lock( $job );
		smg_assistant_async_save_job( $job );
	}

	public function optimize_content() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id = $this->get_requested_post_id();
		$this->require_assistant_access( $post_id );
		// Same one-pass contract for the synchronous route (e.g. editor role).
		if ( function_exists( 'smg_assistant_single_pass_enabled' ) && smg_assistant_single_pass_enabled() ) {
			$job = $this->prepare_async_optimize_job();
			if ( is_wp_error( $job ) ) { smg_send_ajax_error( $job ); return; }
			$job['rewrite_attempts'] = 1;
			$model = (string) $job['model'];
			$result = smg_call_assistant_v2_qa( 'optimize', $job['proxy_data'], $model, 58 );
			// A credential-ready preflight did NOT send a generation; a single
			// retry is safe only in that specific case.
			if ( is_wp_error( $result ) && 'vnext_credentials_ready_retry' === $result->get_error_code() ) {
				$result = smg_call_assistant_v2_qa( 'optimize', $job['proxy_data'], $model, 58 );
			}
			if ( is_wp_error( $result ) ) { smg_send_ajax_error( $result ); return; }
			if ( ! is_array( $result ) ) { smg_send_ajax_error( new WP_Error( 'provider_invalid_response', __( 'The AI did not return usable optimized content.', 'seo-magico' ), [ 'status' => 502, 'retryable' => false ] ) ); return; }
			$job['rewrite_model_used'] = sanitize_text_field( (string) ( $result['_smg_model_used'] ?? $model ) );
			unset( $result['_smg_model_used'] );
			$validated = $this->validate_single_pass_result( $job, $result );
            if ( is_wp_error( $validated ) ) {
                if ( function_exists( 'smg_ai_record_transport' ) ) {
                    $validation_meta = (array) $validated->get_error_data();
                    smg_ai_record_transport( $job['ai_provider'] ?? 'gemini', 'assistant', 'optimize', $model, (string) $job['rewrite_model_used'], 'validation-' . smg_ai_get_request_id(), (int) ( $validation_meta['status'] ?? 422 ), $validated->get_error_code(), microtime( true ), [], 'validation' );
                }
                smg_send_ajax_error( $validated ); return;
            }
            wp_send_json_success( $this->build_optimize_preview_response( $validated ) );
			return;
		}
		$elementor_map = null;
		$is_elementor = smg_elementor_is_builder_page( $post_id );

		$title          = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content        = isset( $_POST['content'] ) ? (string) wp_unslash( $_POST['content'] ) : '';
		$received_map   = $this->get_requested_gutenberg_block_map();
		$image_id       = isset( $_POST['image_id'] ) ? intval( wp_unslash( $_POST['image_id'] ) ) : 0;
		$focus_keyword  = isset( $_POST['focus_keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['focus_keyword'] ) ) : '';
		$prompt_context = isset( $_POST['prompt_context'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt_context'] ) ) : '';

		if ( ! $is_elementor && 'elementor' === ($received_map['kind'] ?? '') ) { smg_send_ajax_error(smg_elementor_edit_error()); }
		if ( $is_elementor ) {
			$elementor_source = smg_elementor_validate_projection( $post_id, $content, $received_map );
			if ( is_wp_error( $elementor_source ) ) { smg_send_ajax_error( $elementor_source ); }
			$elementor_map = $elementor_source['map'];
		}
		if ( empty( $title ) || empty( $content ) ) {
			smg_send_ajax_error( new WP_Error( 'missing_content', __( 'Title and content are required.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ) );
		}

		// In explicit administrator QA mode, prove that Optimize uses the SAME
		// editor snapshot checked immediately beforehand. This is evaluated before
		// any Gemini request and never stores or logs full source prose.
		$qa_source_parity = [];
		if ( function_exists( 'smg_optimize_diagnostics_enabled' ) && smg_optimize_diagnostics_enabled() ) {
			$source_hash = substr( hash( 'sha256', implode( ' ', $this->get_rewrite_words( $content ) ) ), 0, 16 );
			$expected_hash = isset( $_POST['smg_optimize_expected_source_hash'] ) && is_string( $_POST['smg_optimize_expected_source_hash'] )
				? sanitize_text_field( wp_unslash( $_POST['smg_optimize_expected_source_hash'] ) ) : '';
			$saved_post = $post_id > 0 ? get_post( $post_id ) : null;
			$saved_words = $saved_post ? count( $this->get_rewrite_words( $saved_post->post_content ) ) : 0;
			$qa_source_parity = [
				'submitted_words'       => count( $this->get_rewrite_words( $content ) ),
				'saved_post_words'      => $saved_words,
				'submitted_hash'        => $source_hash,
				'checked_hash_matches' => preg_match( '/^[a-f0-9]{16}$/', $expected_hash ) && hash_equals( $expected_hash, $source_hash ),
			];
			$qa_summary = 'submitted_words=' . count( $this->get_rewrite_words( $content ) )
				. '; submitted_hash=' . $source_hash
				. '; saved_post_words=' . $saved_words
				. '; checked_hash_matches=' . ( preg_match( '/^[a-f0-9]{16}$/', $expected_hash ) && hash_equals( $expected_hash, $source_hash ) ? 'yes' : 'no' );
			if ( function_exists( 'smg_log_api_error' ) ) {
				smg_log_api_error( 'QA source parity before generation: ' . $qa_summary, 'Content Assistant • QA source parity' );
			}
			if ( ! preg_match( '/^[a-f0-9]{16}$/', $expected_hash ) || ! hash_equals( $expected_hash, $source_hash ) ) {
				smg_send_ajax_error( new WP_Error( 'optimize_source_changed', __( 'The editor changed since the source check. Check it again before optimizing.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false ] ) );
			}
		}

		$prepared_content     = null;
		$gutenberg_content    = '';
		$gutenberg_projection = '';
		$gutenberg_ai_map     = null;
		$gutenberg_ai_tokens  = [];
		$assistant_v2_qa     = function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled();
		$preservation_prompt  = $assistant_v2_qa ? $prompt_context : $this->build_optimize_user_context( $prompt_context );
		$content_for_ai       = '';

		if ( $post_id > 0 ) {
			$source_post = get_post( $post_id );
			if ( $is_elementor || ( $source_post && $this->is_gutenberg_block_content( $source_post->post_content ) ) ) {
				$gutenberg_content = $is_elementor ? $elementor_source['virtual'] : $this->merge_gutenberg_assistant_projection( $source_post->post_content, $content, $received_map, $post_id );
				if ( is_wp_error( $gutenberg_content ) ) {
					smg_send_ajax_error( $gutenberg_content );
				}
				$gutenberg_ai_state  = $this->build_gutenberg_assistant_state( $gutenberg_content, $post_id );
				$gutenberg_ai_map    = $gutenberg_ai_state['block_map'];
				$gutenberg_projection = $gutenberg_ai_state['content'];
			if ( $is_elementor && count($gutenberg_ai_map['editable']) !== count($elementor_map['editable']) ) { smg_send_ajax_error(smg_elementor_edit_error('elementor_invalid_text')); }
				$content_for_ai      = $this->build_gutenberg_ai_projection( $gutenberg_ai_state['content'], $gutenberg_ai_map, $gutenberg_ai_tokens );
				if ( is_wp_error( $content_for_ai ) ) {
					smg_send_ajax_error( $content_for_ai );
				}
				if ( ! $assistant_v2_qa ) {
					$preservation_prompt .= "\n\n" . $this->get_gutenberg_optimize_context_rules();
				}
			}
		}

		if ( '' === $content_for_ai ) {
			$prepared_content = $this->prepare_assistant_content_for_ai( $content );
			$content_for_ai   = $prepared_content['content_for_ai'];
		}

		$full_content_for_ai = $title . "\n\n" . $content_for_ai;
		$reference_context = '' !== $gutenberg_content
			? $this->get_optimize_gutenberg_reference_context( $gutenberg_content )
			: $this->get_optimize_classic_reference_context( $content );
		$acf_references = [];
		if ( $post_id > 0 && ! $is_elementor ) {
			$acf_references = $this->get_optimize_acf_reference_context( $post_id );
			if ( is_wp_error( $acf_references ) ) { smg_send_ajax_error( $acf_references ); }
			$reference_context = array_merge( $reference_context, $acf_references );
		}
		$reference_context_json = $this->validate_optimize_reference_context( $reference_context );
		if ( is_wp_error( $reference_context_json ) ) { smg_send_ajax_error( $reference_context_json ); }

		$options    = get_option( 'smg_settings', [] );
		$language   = function_exists( 'smg_get_default_generation_language_code' ) ? smg_get_default_generation_language_code( $options ) : ( $options['language'] ?? 'en' );
		$model      = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'content_assistant' ) : ( $options['model_selection'] ?? 'gemini-3.8-flash' );
		$site_topic = $options['site_topic'] ?? '';

		$proxy_data = [
			'assist_action' => 'optimize',
			'language'      => $language,
			'user_context'  => $preservation_prompt,
			'focus_keyword' => $focus_keyword,
			'content_body'  => $full_content_for_ai,
			'site_topic'    => $site_topic,
		];


		$inline_link_plan = $assistant_v2_qa && '' !== $gutenberg_content ? $this->build_inline_link_plan( $gutenberg_projection, $gutenberg_ai_map ) : [];
		if ( is_wp_error( $inline_link_plan ) ) { $this->send_optimize_qa_failure( $inline_link_plan, 'blueprint.source', $model ); }
		$blueprint_source_content = '' !== $gutenberg_projection ? $gutenberg_projection : $content;
		$blueprint_source         = $this->build_optimize_blueprint_source( $title, $blueprint_source_content, $gutenberg_ai_map );
		if ( is_wp_error( $blueprint_source ) ) {
			$this->send_optimize_qa_failure( $blueprint_source, 'blueprint.source', $model );
		}

		$source_fact_ledger = $this->build_optimize_source_fact_ledger( $blueprint_source['segments'], $reference_context );
		if ( is_wp_error( $source_fact_ledger ) ) { $this->send_optimize_qa_failure( $source_fact_ledger, 'blueprint.source_ledger', $model ); }
		$source_fact_ledger_json = wp_json_encode( $source_fact_ledger, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		$blueprint_input = [
			'assist_action'           => 'optimize_blueprint',
			'language'                => $language,
			'site_topic'              => $site_topic,
			'focus_keyword'           => $focus_keyword,
			'title'                   => $title,
			'user_context'            => $prompt_context,
			'source_segments_json'    => wp_json_encode( $blueprint_source['segments'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'source_reference_json'   => $reference_context_json,
			'source_fact_ledger_json' => $source_fact_ledger_json,
		];

		$qa_blueprint_diagnostic = null;
		$qa_rewrite_diagnostics = [];
		if ( $assistant_v2_qa ) {
			$blueprint_result = function_exists( 'smg_call_assistant_v2_qa' )
				? smg_call_assistant_v2_qa( 'blueprint', $blueprint_input, $model, 0, $qa_blueprint_diagnostic )
				: new WP_Error( 'assistant_v2_qa_unavailable', __( 'The isolated Content Assistant QA client is unavailable.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] );
		} else {
			$blueprint_result = function_exists( 'smg_call_direct_gemini_fallback' )
				? smg_call_direct_gemini_fallback(
					'content_assist',
					$blueprint_input,
					$model,
					'Content Assistant • optimize factual blueprint'
				)
				: null;
		}

		if ( ! is_array( $blueprint_result ) ) {
			if ( is_wp_error( $blueprint_result ) ) {
				$this->send_optimize_qa_failure( $blueprint_result, 'blueprint.transport', $model );
			}
			$this->send_optimize_qa_failure( new WP_Error( 'optimize_blueprint_unavailable', __( 'SEO Magic could not prepare a factual rewrite brief. Please try again.', 'seo-magico' ), [ 'status' => 502, 'retryable' => true ] ), 'blueprint.transport', $model );
		}

		$blueprint_model = isset( $blueprint_result['_smg_model_used'] ) && is_string( $blueprint_result['_smg_model_used'] ) ? $blueprint_result['_smg_model_used'] : $model;
		unset( $blueprint_result['_smg_model_used'] );
		$rewrite_blueprint = $this->normalize_optimize_blueprint( $blueprint_result, count( $blueprint_source['segments'] ), $source_fact_ledger );
		if ( is_wp_error( $rewrite_blueprint ) ) {
			$this->send_optimize_qa_failure( $rewrite_blueprint, 'blueprint.normalize', $blueprint_model );
		}

		foreach ( $rewrite_blueprint['segments'] as $index => &$brief_segment ) {
			$source_segment = $blueprint_source['segments'][ $index ] ?? [];
			$brief_segment['tag'] = sanitize_key( (string) ( $source_segment['tag'] ?? 'p' ) );
			$brief_segment['protected_literals'] = array_values( array_map( 'strval', (array) ( $source_segment['protected_literals'] ?? [] ) ) );
		}
		unset( $brief_segment );
		if ( ! $this->optimize_blueprint_keeps_numeric_facts( $blueprint_source['segments'], $rewrite_blueprint, $reference_context ) ) {
			$this->send_optimize_qa_failure( new WP_Error( 'optimize_blueprint_numeric_omission', __( 'The AI factual brief omitted or invented a number. SEO Magic kept your original content unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ), 'blueprint.numeric', $blueprint_model );
		}

		$structure_template = '' !== $gutenberg_content
			? $this->build_empty_gutenberg_rewrite_template( $content_for_ai, $gutenberg_ai_tokens )
			: '';

		$writer_blueprint = $this->build_writer_rewrite_blueprint( $rewrite_blueprint, '' !== $gutenberg_content );
		if ( is_wp_error( $writer_blueprint ) ) {
			$this->send_optimize_qa_failure( $writer_blueprint, 'blueprint.writer_preparation', $blueprint_model );
		}
		if ( $inline_link_plan ) { $writer_blueprint = $this->apply_inline_link_plan_to_writer( $writer_blueprint, $inline_link_plan ); }
		$writer_blueprint['source_title'] = $title;
		// Read-only supporting facts, not new editable Gutenberg segment IDs.
		$writer_blueprint['reference_context'] = $reference_context;
		if ( '' === $gutenberg_content ) {
			$protected_tokens = array_keys( array_merge( $prepared_content['protected_fragments'] ?? [], $prepared_content['persistent_fragments'] ?? [] ) );
			$writer_blueprint['protected_tokens'] = $protected_tokens;
		}
		$proxy_data['rewrite_blueprint']  = wp_json_encode( $writer_blueprint, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$proxy_data['structure_template'] = $structure_template;
		$proxy_data['source_word_count']  = count( $this->get_rewrite_words( $content ) );
		// The final rewrite intentionally receives the factual brief, not the source prose.
		$proxy_data['content_body']       = 'Rewrite from the supplied factual blueprint only.';
		$proxy_data['user_context']       = $prompt_context;
		// The isolated v2 writer accepts only a factual blueprint, never any
		// content_body, including the harmless legacy placeholder above.
		// Keep the original value exclusively for the unchanged legacy route.
		if ( $assistant_v2_qa ) {
			unset( $proxy_data['content_body'] );
		}

		$rewrite_attempts = 0;
		$rewrite_overlap  = 0.0;
		$json_data        = [];
		$improved_content = '';
		$rewrite_model_used = $model;
		$forbidden_rewrite_phrases = [];
		$rewrite_attempt_overlaps   = [];
		$rewrite_attempt_word_counts = [];
		$rewrite_attempt_hashes     = [];

		while ( $rewrite_attempts < 3 ) {
			$rewrite_attempts++;

			/*
			 * First pass keeps the normal proxy path. If that draft is rejected for
			 * excessive lexical overlap, the second pass deliberately bypasses the
			 * proxy and calls Gemini directly with SEO Magic's current rewrite prompt.
			 * This prevents an older proxy prompt from repeatedly producing the same
			 * sentence-by-sentence paraphrase.
			 */
			/*
			 * Optimize Content intentionally uses Gemini direct-first. The Assistant
			 * Worker has repeatedly returned 503 during QA and can retain an older
			 * rewrite prompt. Direct-first guarantees that this handler uses SEO
			 * Magic's current rewrite instructions and its short 503 retry policy.
			 */
			$retry_model = $model;
			if ( $assistant_v2_qa ) {
				$qa_rewrite_diagnostic = null;
				$json_data = function_exists( 'smg_call_assistant_v2_qa' )
					? smg_call_assistant_v2_qa( 'rewrite', $proxy_data, $retry_model, 0, $qa_rewrite_diagnostic )
					: new WP_Error( 'assistant_v2_qa_unavailable', __( 'The isolated Content Assistant QA client is unavailable.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] );
				$qa_rewrite_diagnostics[] = $qa_rewrite_diagnostic;
			} elseif ( function_exists( 'smg_call_direct_gemini_fallback' ) ) {
				$context_label = 1 === $rewrite_attempts
					? 'Content Assistant • optimize direct'
					: 'Content Assistant • optimize rewrite retry';
				$json_data = smg_call_direct_gemini_fallback(
					'content_assist',
					$proxy_data,
					$retry_model,
					$context_label
				);
			} else {
				$json_data = smg_call_ai_proxy( 'content_assist', $proxy_data, $model );
			}


			if ( is_wp_error( $json_data ) ) {
				// On the isolated QA transport, preserve the rewrite stage/model just as
				// blueprint failures already do. This changes diagnostics only; the
				// underlying WP_Error, HTTP status and retry behavior remain unchanged.
				if ( $assistant_v2_qa ) {
					$this->send_optimize_qa_failure( $json_data, 'rewrite.transport', $retry_model );
				}
				smg_send_ajax_error( $json_data );
			}

			if ( isset( $json_data['_smg_model_used'] ) ) {
				$rewrite_model_used = sanitize_text_field( (string) $json_data['_smg_model_used'] );
				unset( $json_data['_smg_model_used'] );
			}

			$provider_content = isset( $json_data['improved_content'] ) && is_string( $json_data['improved_content'] )
				? $json_data['improved_content']
				: '';
			if ( '' === trim( $provider_content ) ) {
				smg_send_ajax_error( new WP_Error( 'provider_invalid_response', __( 'The AI did not return usable optimized content. Please try again.', 'seo-magico' ), [ 'status' => 502, 'retryable' => true ] ) );
			}

			if ( '' !== $gutenberg_content ) {
				$provider_segments = $this->extract_gutenberg_ai_segments( $provider_content, $gutenberg_ai_map, $gutenberg_ai_tokens );
				if ( $is_elementor ) {
					$provider_segments = $this->validate_elementor_provider_segments( $provider_content, $provider_segments, $gutenberg_ai_tokens, $elementor_map );
					if ( is_wp_error( $provider_segments ) ) smg_send_ajax_error( $provider_segments );
				}
				if ( ! is_wp_error( $provider_segments ) ) {
					$provider_segments = $this->restore_inline_link_segments( $provider_segments, $inline_link_plan, $provider_content, $json_data );
					if ( is_wp_error( $provider_segments ) ) { $this->send_optimize_qa_failure( $provider_segments, 'rewrite.validation', $rewrite_model_used ); }
					$original_segments = $this->extract_gutenberg_assistant_segments( $gutenberg_projection, $gutenberg_ai_map );
					if ( is_wp_error( $original_segments ) ) {
						smg_send_ajax_error( $original_segments );
					}
					foreach ( $original_segments as $segment_id => $original_segment ) {
						if ( ! isset( $provider_segments[ $segment_id ] ) || ! $this->rewrite_preserves_immutable_fragments( $original_segment['inner'], $provider_segments[ $segment_id ]['inner'] ) ) {
							smg_send_ajax_error( new WP_Error( 'provider_protected_content_changed', __( 'The AI changed a protected link, shortcode or embedded element. SEO Magic discarded the rewrite and kept your original content unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => true ] ) );
						}
					}
					$validated_ai_map = $this->validate_gutenberg_assistant_map( $gutenberg_content, $post_id, $gutenberg_ai_map );
					$improved_block_content = is_wp_error( $validated_ai_map )
						? $validated_ai_map
						: $this->serialize_gutenberg_assistant_segments( $gutenberg_content, $provider_segments, $validated_ai_map );
				} else {
					// No text-only compatibility fallback: preserve inline content by
					// requiring every protected boundary to be present exactly once.
					$improved_block_content = $provider_segments;
				}
				if ( is_wp_error( $improved_block_content ) ) {
					$error_data = [
						'status'    => 502,
						'retryable' => true,
						'qa_stage'  => 'rewrite.validation',
						'qa_model'  => $rewrite_model_used,
					];
					$gutenberg_diagnostic = $this->get_gutenberg_failure_diagnostic( $improved_block_content );
					if ( is_array( $gutenberg_diagnostic ) ) {
						$error_data['qa_gutenberg_diagnostic'] = $gutenberg_diagnostic;
					}
					smg_send_ajax_error(
						new WP_Error(
							'provider_invalid_block_response',
							__( 'The AI did not return every protected Gutenberg text segment, so SEO Magic discarded the rewrite and left the post unchanged. Please try again.', 'seo-magico' ),
							$error_data
						)
					);
				}
				if ( $inline_link_plan && ! $this->rewrite_preserves_immutable_fragments( $gutenberg_content, $improved_block_content ) ) { $this->send_optimize_qa_failure( $this->inline_link_error(), 'rewrite.validation', $rewrite_model_used ); }
				$improved_content = $this->build_gutenberg_assistant_state( $improved_block_content, $post_id )['content'];
				// Compare the SAME editable projection the user actually submitted and
				// the assistant displays, not the full serialized Gutenberg post tree.
				// Non-editable/protected blocks must be preserved structurally, but their
				// unchanged words must not count as AI-copying in the similarity guard.
				$source_for_overlap = $content;
				$candidate_for_overlap = $improved_content;
			} else {
				if ( ! $this->rewrite_preserves_placeholders( $provider_content, $prepared_content ) ) {
					smg_send_ajax_error( new WP_Error( 'provider_protected_content_changed', __( 'The AI omitted or duplicated a protected element. SEO Magic discarded the rewrite and kept your original content unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => true ] ) );
				}
				$improved_content = $this->finalize_assistant_content( $provider_content, $prepared_content );
				if ( ! $this->rewrite_preserves_immutable_fragments( $content, $improved_content ) ) {
					smg_send_ajax_error( new WP_Error( 'provider_protected_content_changed', __( 'The AI changed a protected link, shortcode or embedded element. SEO Magic discarded the rewrite and kept your original content unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => true ] ) );
				}
				$source_for_overlap = $content;
				$candidate_for_overlap = $improved_content;
			}

			// Numeric checks use the COMPLETE canonical article (not the editable
			// similarity projection), candidate canonical content, and selected
			// read-only ACF facts. Recompute candidate references to avoid assuming
			// classic custom HTML or Gutenberg quote content survived unchanged.
			$numeric_source = '' !== $gutenberg_content ? $gutenberg_content : $content;
			$numeric_candidate = '' !== $gutenberg_content ? $improved_block_content : $improved_content;
			$candidate_references = '' !== $gutenberg_content
				? $this->get_optimize_gutenberg_reference_context( $improved_block_content )
				: $this->get_optimize_classic_reference_context( $improved_content );
			$candidate_references = array_merge( $candidate_references, $acf_references );
			if ( ! $this->optimize_rewrite_keeps_numeric_facts( $numeric_source, $numeric_candidate, $reference_context, $candidate_references ) ) {
				$this->send_optimize_qa_failure( new WP_Error( 'provider_numeric_fact_changed', __( 'The AI omitted, changed or invented a number. SEO Magic discarded this rewrite and kept your original content unchanged.', 'seo-magico' ), [ 'status' => 422, 'retryable' => true ] ), 'rewrite.validation', $rewrite_model_used );
			}
			if ( ! $this->optimize_rewrite_avoids_new_absolute_claims( $source_fact_ledger, $candidate_for_overlap ) ) {
				$absolute_error_data = [ 'status' => 422, 'retryable' => false ];
				if ( $assistant_v2_qa && function_exists( 'smg_optimize_diagnostics_enabled' ) && smg_optimize_diagnostics_enabled() ) {
					$absolute_error_data['rejected_preview'] = $this->get_optimize_unsupported_absolute_excerpt( $source_fact_ledger, $candidate_for_overlap );
				}
				$this->send_optimize_qa_failure( new WP_Error( 'provider_unsupported_absolute_claim', __( 'The rewrite introduced an unsupported guarantee or absolute claim. Your original content was retained.', 'seo-magico' ), $absolute_error_data ), 'rewrite.validation', $rewrite_model_used );
			}
			if ( ! $this->optimize_rewrite_fact_coverage_valid( $json_data['fact_coverage'] ?? null, $rewrite_blueprint['fact_ledger'], $candidate_for_overlap, '' !== $gutenberg_content ? (array) ( $provider_segments ?? [] ) : [] ) ) {
				$this->send_optimize_qa_failure( new WP_Error( 'provider_fact_coverage_incomplete', __( 'The AI did not account for every source passage in the rewritten text. Your original content was retained.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ), 'rewrite.validation', $rewrite_model_used );
			}
			if ( $assistant_v2_qa && ! $this->optimize_rewrite_required_terms_valid( $rewrite_blueprint, $candidate_for_overlap, '' !== $gutenberg_content ? (array) ( $provider_segments ?? [] ) : [] ) ) {
				$this->send_optimize_qa_failure( new WP_Error( 'provider_required_detail_missing', __( 'The rewrite omitted a specific factual detail. Your original content was retained.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ), 'rewrite.validation', $rewrite_model_used );
			}
			$is_too_similar = $this->rewrite_is_too_similar( $source_for_overlap, $candidate_for_overlap, $rewrite_overlap );
			$attempt_overlap    = round( $rewrite_overlap * 100, 1 );
			$overlap_diagnostics = $this->get_rewrite_overlap_diagnostics( $source_for_overlap, $candidate_for_overlap );
			$attempt_word_count = $overlap_diagnostics['candidate_words'];
			$attempt_hash       = $overlap_diagnostics['candidate_hash'];
			$rewrite_attempt_overlaps[]    = $attempt_overlap;
			$rewrite_attempt_word_counts[] = $attempt_word_count;
			$rewrite_attempt_hashes[]      = $attempt_hash;

			if ( $is_too_similar && function_exists( 'smg_log_api_error' ) ) {
				smg_log_api_error(
					'Optimize rewrite attempt ' . $rewrite_attempts
					. ' rejected: overlap=' . $attempt_overlap . '%; words=' . $attempt_word_count
					. '; candidate_hash=' . $attempt_hash
					. '; source_words=' . $overlap_diagnostics['source_words']
					. '; source_unique4=' . $overlap_diagnostics['source_unique_4']
					. '; candidate_unique4=' . $overlap_diagnostics['candidate_unique_4']
					. '; shared4=' . $overlap_diagnostics['shared_4']
					. '; source_unique7=' . $overlap_diagnostics['source_unique_7']
					. '; candidate_unique7=' . $overlap_diagnostics['candidate_unique_7']
					. '; shared7=' . $overlap_diagnostics['shared_7']
					. '; forbidden_phrases=' . count( $forbidden_rewrite_phrases ) . '.',
					'Content Assistant • optimize attempt telemetry'
				);
			}

			if ( ! $is_too_similar ) {
				break;
			}

			if ( $rewrite_attempts >= 3 ) {
				$overlap_percent = round( $rewrite_overlap * 100, 1 );
				if ( function_exists( 'smg_log_api_error' ) ) {
					smg_log_api_error(
						'Optimize Content rejected the final rewrite because lexical overlap remained at ' . $overlap_percent . '%.',
						'Content Assistant • optimize similarity guard'
					);
				}

				smg_send_ajax_error(
					new WP_Error(
						'provider_rewrite_too_similar',
						__( 'SEO Magic could not produce a sufficiently different rewrite. Your original content was left unchanged.', 'seo-magico' ),
						[
							'status'                 => 422,
							'retryable'              => true,
							'request_id'             => function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '',
							'attempt_overlaps'       => $rewrite_attempt_overlaps,
							'attempt_word_counts'    => $rewrite_attempt_word_counts,
							'attempt_hashes'         => $rewrite_attempt_hashes,
							'forbidden_phrase_count' => count( $forbidden_rewrite_phrases ),
							'overlap_percent'        => $overlap_percent,
							'overlap_diagnostics'    => $overlap_diagnostics,
							// Accessible only to the authorized editor in this AJAX response.
							// This draft is not logged, stored, offered for saving, or published.
							'rejected_preview'      => substr( (string) $improved_content, 0, 20000 ),
						]
					)
				);
			}

			$forbidden_rewrite_phrases = array_values( array_unique( array_merge(
				$forbidden_rewrite_phrases,
				$this->get_shared_rewrite_phrases( $source_for_overlap, $candidate_for_overlap, 24 )
			) ) );

			if ( $assistant_v2_qa ) {
				$proxy_data['user_context'] = $prompt_context;
				$proxy_data['retry_feedback'] = [
					'attempt'                 => $rewrite_attempts + 1,
					'previous_overlap_percent' => round( $rewrite_overlap * 100, 1 ),
					'forbidden_phrases'       => array_slice( $forbidden_rewrite_phrases, 0, 32 ),
				];
			} else {
				$proxy_data['user_context'] = $this->build_rewrite_retry_context(
					$prompt_context,
					$rewrite_overlap,
					$rewrite_attempts + 1,
					$forbidden_rewrite_phrases
				);
			}
		}

		if ( $is_elementor ) {
			if ( ! hash_equals($elementor_map['source_hash'],hash('sha256',(string)get_post_meta($post_id,'_elementor_data',true))) ) smg_send_ajax_error(smg_elementor_edit_error());
			$improved_content=smg_elementor_identify_proposal($improved_content,$elementor_map);
			if ( is_wp_error($improved_content) ) smg_send_ajax_error($improved_content);
		}
		$image_thumbnail_url = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';

		$response_data = [
			'post_title'          => sanitize_text_field( $json_data['post_title'] ?? '' ),
			'seo_title'           => sanitize_text_field( $json_data['seo_title'] ?? '' ),
			'meta_description'    => sanitize_textarea_field( $json_data['meta_description'] ?? '' ),
			'og_title'            => sanitize_text_field( $json_data['og_title'] ?? '' ),
			'og_description'      => sanitize_textarea_field( $json_data['og_description'] ?? '' ),
			'url_slug'            => sanitize_title( $json_data['url_slug'] ?? '' ),
			'suggested_tags'      => array_map( 'sanitize_text_field', $json_data['suggested_tags'] ?? [] ),
			'image_alt_text'      => sanitize_text_field( $json_data['image_alt_text'] ?? '' ),
			'improved_content'          => $improved_content,
			'image_thumbnail_url'       => esc_url( $image_thumbnail_url ),
			'rewrite_attempts'          => $rewrite_attempts,
			'lexical_overlap_percent'   => round( $rewrite_overlap * 100, 1 ),
			'rewrite_model'             => $rewrite_model_used,
			'attempt_overlaps'          => $rewrite_attempt_overlaps,
			'attempt_word_counts'       => $rewrite_attempt_word_counts,
			'attempt_hashes'            => $rewrite_attempt_hashes,
		];

		// Only expose bounded response metadata on the exact QA host to administrators.
		if ( $assistant_v2_qa && function_exists( 'smg_vnext_functional_qa_host' ) && smg_vnext_functional_qa_host() && is_admin() && current_user_can( 'manage_options' ) ) {
			$response_data['qa_vnext_phase_diagnostics'] = [ 'blueprint' => $qa_blueprint_diagnostic, 'rewrite' => $qa_rewrite_diagnostics ];
		}

		// Successful executions are not errors. Return QA-only metrics to the
		// authorized editor instead of creating fake entries in Recent AI Errors.
		if ( ! empty( $qa_source_parity ) ) {
			$response_data['qa_source_parity'] = array_merge( $qa_source_parity, [
				'source_words'     => $overlap_diagnostics['source_words'],
				'candidate_words'  => $overlap_diagnostics['candidate_words'],
				'source_unique4'   => $overlap_diagnostics['source_unique_4'],
				'candidate_unique4'=> $overlap_diagnostics['candidate_unique_4'],
				'shared4'          => $overlap_diagnostics['shared_4'],
				'source_unique7'   => $overlap_diagnostics['source_unique_7'],
				'candidate_unique7'=> $overlap_diagnostics['candidate_unique_7'],
				'shared7'          => $overlap_diagnostics['shared_7'],
				'overlap_percent'  => round( $rewrite_overlap * 100, 1 ),
				'rewrite_attempts'  => $rewrite_attempts,
				'rewrite_model'     => $rewrite_model_used,
			] );
		}

		// Log recent activity (lightweight: avoid storing full content).
		if ( function_exists( 'smg_add_to_generation_log' ) ) {
			$log_item_id = $post_id > 0 ? $post_id : 0;
			$log_data    = [
				'summary'          => 'Content Assistant: Optimize',
                'label'            => $post_id > 0 ? '' : sanitize_text_field( $response_data['post_title'] ?: $title ),
				'rewrite_attempts'  => $rewrite_attempts,
				'overlap_percent'   => round( $rewrite_overlap * 100, 1 ),
				'rewrite_model'      => $rewrite_model_used,
				'generated_fields' => [
					'post_title'       => $response_data['post_title'] ?? '',
					'seo_title'        => $response_data['seo_title'] ?? '',
					'meta_description' => $response_data['meta_description'] ?? '',
					'og_title'         => $response_data['og_title'] ?? '',
					'og_description'   => $response_data['og_description'] ?? '',
					'url_slug'         => $response_data['url_slug'] ?? '',
					'image_alt_text'   => $response_data['image_alt_text'] ?? '',
					'suggested_tags'   => is_array( $response_data['suggested_tags'] ?? null ) ? count( $response_data['suggested_tags'] ) : 0,
				],
			];
			smg_add_to_generation_log( $log_item_id, 'content_assist_optimize', $log_data );
		}

		smg_increment_generation_count();
		wp_send_json_success( $response_data );
	}

	public function generate_faq() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$this->require_assistant_access( $this->get_requested_post_id() );
		smg_require_pro_ajax( __( 'SEO Magic Pro is required to generate FAQs.', 'seo-magico' ) );
	}

	public function suggest_keyword() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$this->require_assistant_access( $this->get_requested_post_id() );
		smg_require_pro_ajax( __( 'SEO Magic Pro is required to suggest keywords from the Assistant.', 'seo-magico' ) );
	}

	// --- LÓGICA DE GUARDADO MEJORADA (CON DEDUPLICACIÓN) ---
	private function save_post_hardened( $buffer_level ) {
		try {
			$post_id       = $this->get_requested_post_id();
			$existing_post = $post_id > 0 ? get_post( $post_id ) : null;
			if ( $post_id > 0 && ! $existing_post ) {
				$this->send_buffered_json_error( $buffer_level, [ 'message' => __( 'Post not found.', 'seo-magico' ) ] );
			}

			$post_type     = $existing_post ? $existing_post->post_type : ( $this->request_has( 'post_type' ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'post' );
			$target_status = $this->request_has( 'target_status' ) ? sanitize_key( wp_unslash( $_POST['target_status'] ) ) : '';
			if ( ! in_array( $target_status, [ 'draft', 'publish', 'pending', 'private', 'future' ], true ) ) {
				$target_status = '';
			}
			if ( 0 === $post_id && '' === $target_status ) {
				$target_status = 'draft';
			}

			$this->require_assistant_save_capabilities( $post_id, $post_type, $target_status );
            $focus_keyword_to_save = null;
            if ( $this->request_has( 'focus_keyword' ) ) {
                if ( ! is_string( $_POST['focus_keyword'] ) ) $this->send_buffered_json_error( $buffer_level, [ 'message' => __( 'Invalid parameter.', 'seo-magico' ) ], 400 );
                $focus_keyword_to_save = sanitize_text_field( wp_unslash( $_POST['focus_keyword'] ) );
                if ( function_exists( 'mb_strlen' ) ? mb_strlen( $focus_keyword_to_save, 'UTF-8' ) > 200 : strlen( $focus_keyword_to_save ) > 800 ) {
                    $this->send_buffered_json_error( $buffer_level, [ 'message' => __( 'Invalid parameter.', 'seo-magico' ) ], 400 );
                }
            }
			$is_elementor = smg_elementor_is_builder_page( $post_id );
			$save_map=$this->get_requested_gutenberg_block_map();
			if ( ! $is_elementor && 'elementor' === ($save_map['kind'] ?? '') && $this->request_has('content') ) {
				$error=smg_elementor_edit_error();
				$this->send_buffered_json_error($buffer_level,['error_code'=>$error->get_error_code(),'message'=>$error->get_error_message()],409);
			}
			$future_dates = 'future' === $target_status ? $this->get_requested_future_publish_dates( $buffer_level ) : [];

			$post_data = $post_id > 0 ? [ 'ID' => $post_id ] : [
				'post_type'   => $post_type,
				'post_author' => get_current_user_id(),
				'post_status' => $target_status,
			];

			if ( ! empty( $future_dates ) ) {
				$post_data = array_merge( $post_data, $future_dates );
			}

			if ( $this->request_has( 'post_title' ) ) {
				$post_title = sanitize_text_field( wp_unslash( $_POST['post_title'] ) );
				if ( '' === $post_title ) {
					$this->send_buffered_json_error( $buffer_level, [ 'message' => __( 'Title cannot be empty.', 'seo-magico' ) ] );
				}
				$post_data['post_title'] = $post_title;
			} elseif ( 0 === $post_id ) {
				$this->send_buffered_json_error( $buffer_level, [ 'message' => __( 'Title cannot be empty.', 'seo-magico' ) ] );
			}

			$content_was_provided = $this->request_has( 'content' );
			$normalized_content   = '';
			if ( $content_was_provided ) {
				$submitted_content = (string) wp_unslash( $_POST['content'] );
				if ( $is_elementor ) {
					$elementor_result=smg_elementor_save_text($post_id,$submitted_content,$save_map);
					if ( is_wp_error($elementor_result) ) $this->send_buffered_json_error($buffer_level,['error_code'=>$elementor_result->get_error_code(),'message'=>$elementor_result->get_error_message(),'retryable'=>false],409);
				} elseif ( $existing_post && $this->is_gutenberg_block_content( $existing_post->post_content ) ) {
					$received_map    = $this->get_requested_gutenberg_block_map();
					$content_to_save = $this->merge_gutenberg_assistant_projection( $existing_post->post_content, $submitted_content, $received_map, $post_id );
					if ( is_wp_error( $content_to_save ) ) {
						$this->send_buffered_json_error(
							$buffer_level,
							[
								'error_code' => $content_to_save->get_error_code(),
								'message'    => $content_to_save->get_error_message(),
								'retryable'  => false,
							],
							409
						);
					}
					$normalized_content = $content_to_save;
				} else {
					$normalized_content = $this->normalize_assistant_content_for_save( $submitted_content );
					$content_to_save    = $normalized_content;
                    $semantic_blocks = $this->serialize_semantic_assistant_html( $normalized_content );
                    if ( null !== $semantic_blocks ) {
                        $content_to_save = $semantic_blocks;
                    } elseif ( function_exists( 'wp_html_to_blocks' ) && function_exists( 'serialize_blocks' ) ) {
						$blocks = wp_html_to_blocks( $normalized_content );
						if ( ! empty( $blocks ) ) {
							$serialized_blocks = serialize_blocks( $blocks );
							if ( is_string( $serialized_blocks ) && '' !== trim( $serialized_blocks ) ) {
								$content_to_save = $serialized_blocks;
							}
						}
					}
				}
				if ( ! $is_elementor ) $post_data['post_content'] = $content_to_save;
			}

			if ( $this->request_has( 'excerpt' ) ) {
				$post_data['post_excerpt'] = sanitize_textarea_field( wp_unslash( $_POST['excerpt'] ) );
			}

			if ( $post_id > 0 && '' !== $target_status && $target_status !== get_post_status( $post_id ) ) {
				$post_data['post_status'] = $target_status;
			}

			if ( $this->request_has( 'url_slug' ) ) {
				$url_slug = sanitize_title( wp_unslash( $_POST['url_slug'] ) );
				if ( '' !== $url_slug ) {
					$post_data['post_name'] = $url_slug;
				}
			}

			$update_result = $post_id;
			if ( $post_id > 0 && count( $post_data ) > 1 ) {
				$update_result = wp_update_post( $post_data, true );
			} elseif ( 0 === $post_id ) {
				$update_result = wp_insert_post( $post_data, true );
				if ( ! is_wp_error( $update_result ) && $update_result > 0 ) {
					$post_id = $update_result;
				}
			}

			if ( is_wp_error( $update_result ) ) {
				$this->send_buffered_json_error( $buffer_level, [ 'message' => 'Error saving post: ' . $update_result->get_error_message() ] );
			}


            // A deliberate editor save stores the focus keyword as private SEO Magic metadata.
            // Do not alter an external SEO plugin's keyphrases or clear on omitted fields.
            if ( null !== $focus_keyword_to_save ) {
                if ( '' === $focus_keyword_to_save ) {
                    delete_post_meta( $post_id, '_smg_assistant_focus_keyword' );
                } else {
                    update_post_meta( $post_id, '_smg_assistant_focus_keyword', wp_slash( $focus_keyword_to_save ) );
                }
                if ( (string) get_post_meta( $post_id, '_smg_assistant_focus_keyword', true ) !== $focus_keyword_to_save ) {
                    $this->send_buffered_json_error( $buffer_level, [ 'message' => __( 'Unexpected error while saving. Please try again.', 'seo-magico' ) ], 500 );
                }
            }
			$image_id = $this->request_has( 'image_id' ) ? intval( wp_unslash( $_POST['image_id'] ) ) : 0;
			if ( $this->request_bool( 'remove_featured_image' ) ) {
				delete_post_thumbnail( $post_id );
			} elseif ( $this->request_has( 'image_id' ) && $image_id > 0 && current_user_can( 'edit_post', $image_id ) ) {
				set_post_thumbnail( $post_id, $image_id );
			}

			if ( $this->request_has( 'alt_text' ) ) {
				$alt_text            = sanitize_text_field( wp_unslash( $_POST['alt_text'] ) );
				$alt_target_image_id = $image_id > 0 ? $image_id : get_post_thumbnail_id( $post_id );
				if ( $alt_target_image_id && '' !== $alt_text && current_user_can( 'edit_post', $alt_target_image_id ) ) {
					update_post_meta( $alt_target_image_id, '_wp_attachment_image_alt', $alt_text );
				}
			}

			if ( function_exists( 'smg_save_metadata_for_post_id' ) ) {
				$metadata_to_save = function_exists( 'smg_get_metadata_for_post_id' ) ? smg_get_metadata_for_post_id( $post_id ) : [];
				$meta_changed     = false;
				$clear_meta       = $this->request_bool( 'clear_meta' );
				$meta_map         = [
					'seo_title'           => [ 'meta_title', 'text' ],
					'meta_description'    => [ 'meta_description', 'textarea' ],
					'og_title'            => [ 'og_title', 'text' ],
					'og_description'      => [ 'og_description', 'textarea' ],
					'twitter_title'       => [ 'twitter_title', 'text' ],
					'twitter_description' => [ 'twitter_description', 'textarea' ],
				];

				if ( $clear_meta ) {
					foreach ( $meta_map as $meta_info ) {
						$metadata_to_save[ $meta_info[0] ] = '';
					}
					$meta_changed = true;
				}

				foreach ( $meta_map as $request_key => $meta_info ) {
					if ( ! $this->request_has( $request_key ) ) {
						continue;
					}
					$value = 'textarea' === $meta_info[1] ? sanitize_textarea_field( wp_unslash( $_POST[ $request_key ] ) ) : sanitize_text_field( wp_unslash( $_POST[ $request_key ] ) );
					if ( '' === $value && ! $clear_meta ) {
						continue;
					}
					$metadata_to_save[ $meta_info[0] ] = $value;
					$meta_changed = true;
				}

				if ( $meta_changed ) {
					smg_save_metadata_for_post_id( $post_id, $metadata_to_save );
				}
			}

			if ( is_object_in_taxonomy( $post_type, 'post_tag' ) ) {
				if ( $this->request_bool( 'clear_tags' ) ) {
					wp_set_post_tags( $post_id, [], false );
				} elseif ( $this->request_has( 'tags' ) ) {
					$tags_string = sanitize_text_field( wp_unslash( $_POST['tags'] ) );
					if ( '' !== trim( $tags_string ) ) {
						wp_set_post_tags( $post_id, array_map( 'trim', explode( ',', $tags_string ) ), false );
					}
				}
			}

			if ( $this->request_bool( 'clear_schema' ) ) {
				delete_post_meta( $post_id, '_smg_custom_schema' );
				delete_post_meta( $post_id, '_smg_schema_draft' );
				update_post_meta( $post_id, '_smg_schema_state', 'disabled' );
			} elseif ( $this->request_has( 'schema_data' ) ) {
				$schema_data_json = wp_unslash( $_POST['schema_data'] );
				if ( '' !== trim( (string) $schema_data_json ) ) {
					$schemas_array = json_decode( $schema_data_json, true );
					if ( is_array( $schemas_array ) && ! empty( $schemas_array ) ) {
						$final_schema = $this->smg_deduplicate_schema( $schemas_array );
						if ( function_exists( 'smg_sanitize_custom_schema_for_storage' ) ) {
							$final_schema = smg_sanitize_custom_schema_for_storage( $final_schema );
						}

						$valid_schema = (
							! function_exists( 'smg_validate_custom_schema_for_output' )
							|| smg_validate_custom_schema_for_output( $final_schema )
						);
						if ( $valid_schema && class_exists( 'SMG_Pro_Schema_Manager' ) && function_exists( 'smg_is_pro_active' ) && smg_is_pro_active() ) {
							SMG_Pro_Schema_Manager::instance()->save_draft(
								$post_id,
								$final_schema,
								'auto',
								[ __( 'Generated schema was saved as a draft. Review and approve it from SEO Magic Pro Schema before public output.', 'seo-magico' ) ]
							);
						} elseif ( $valid_schema ) {
							update_post_meta( $post_id, '_smg_custom_schema', $final_schema );
							delete_post_meta( $post_id, '_smg_schema_draft' );
							update_post_meta( $post_id, '_smg_schema_state', 'approved' );
						}
					}
				}
			}

			if ( $this->request_bool( 'clear_og_image' ) ) {
				delete_post_meta( $post_id, '_smg_og_image_id' );
			} elseif ( $this->request_has( 'og_image_id' ) ) {
				$og_image_id = intval( wp_unslash( $_POST['og_image_id'] ) );
				if ( $og_image_id > 0 && current_user_can( 'edit_post', $og_image_id ) ) {
					update_post_meta( $post_id, '_smg_og_image_id', $og_image_id );
				}
			}

			if ( function_exists( 'smg_update_link_counts_meta' ) ) {
				$post = get_post( $post_id );
				if ( $post ) {
					smg_update_link_counts_meta( $post_id, $post );
				}
			}

			$this->send_buffered_json_success(
				$buffer_level,
				[
					'edit_url'    => get_edit_post_link( $post_id, 'raw' ),
					'post_id'     => (int) $post_id,
					'post_status' => get_post_status( $post_id ),
					'post_type'   => get_post_type( $post_id ),
				]
			);
		} catch ( \Throwable $e ) {
			if ( '__wp_die__' === $e->getMessage() ) {
				throw $e;
			}
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'SEO Magic assistant save error: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			$this->send_buffered_json_error( $buffer_level, [ 'message' => __( 'Unexpected error while saving. Please try again.', 'seo-magico' ) ], 500 );
		}
	}

	public function save_post() {
		$buffer_level = $this->start_ajax_output_buffer();
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$this->save_post_hardened( $buffer_level );
	}

	public function direct_save_post() {
		$this->save_post();
	}

	public function generate_smart_schema() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$this->require_assistant_access( $this->get_requested_post_id() );
		smg_require_pro_ajax( __( 'SEO Magic Pro is required to generate Smart Schema.', 'seo-magico' ) );
	}

	public function override_aioseo_og_image( $tags ) {
		if ( is_admin() || ! is_singular() ) {
			return $tags;
		}
		$post_id   = get_queried_object_id();
		$custom_id = (int) get_post_meta( $post_id, '_smg_og_image_id', true );
		if ( ! $custom_id ) {
			return $tags;
		}
		$img = wp_get_attachment_image_src( $custom_id, 'full' );
		if ( ! $img ) {
			return $tags;
		}

		$url    = $img[0];
		$width  = $img[1] ?? 0;
		$height = $img[2] ?? 0;
		$mime   = get_post_mime_type( $custom_id ) ?: 'image/jpeg';

		$replacement = [
			[ 'tag' => 'meta', 'attrs' => [ 'property' => 'og:image', 'content' => esc_url( $url ) ] ],
			[ 'tag' => 'meta', 'attrs' => [ 'property' => 'og:image:width', 'content' => $width ? (string) $width : null ] ],
			[ 'tag' => 'meta', 'attrs' => [ 'property' => 'og:image:height', 'content' => $height ? (string) $height : null ] ],
			[ 'tag' => 'meta', 'attrs' => [ 'property' => 'og:image:type', 'content' => esc_attr( $mime ) ] ],
			[ 'tag' => 'meta', 'attrs' => [ 'name' => 'twitter:image', 'content' => esc_url( $url ) ] ],
		];

		// Lógica simple para reemplazar si es array o string
		if ( is_array( $tags ) ) {
			// (Simplificado: asume que agregamos al final para no romper la cadena)
			return array_merge( $tags, $replacement );
		}
		return $tags;
	}

	// --- NUEVA FUNCIÓN PRIVADA DE DEDUPLICACIÓN ---
	private function smg_deduplicate_schema( $schemas ) {
		if ( empty( $schemas ) ) {
			return [];
		}

		$final_graph = [];
		$has_faq     = false;

		// 1. Buscar si ya hay un grafo principal que traiga FAQs
		foreach ( $schemas as $schema ) {
			if ( isset( $schema['@graph'] ) ) {
				foreach ( $schema['@graph'] as $node ) {
					if ( isset( $node['@type'] ) && 'FAQPage' === $node['@type'] ) {
						$has_faq = true;
					}
				}
			}
		}

		// 2. Construir el nuevo grafo
		foreach ( $schemas as $schema ) {
			// Si es un grafo completo (Smart Schema), lo metemos desglosado
			if ( isset( $schema['@graph'] ) ) {
				foreach ( $schema['@graph'] as $node ) {
					$final_graph[] = $node;
				}
			}
			// Si es un nodo suelto (como un FAQPage generado por botón separado)
			else {
				if ( isset( $schema['@type'] ) && 'FAQPage' === $schema['@type'] ) {
					// Solo agregamos este FAQ suelto si el grafo principal NO tenía ya uno
					if ( ! $has_faq ) {
						$final_graph[] = $schema;
						$has_faq       = true; // Marcamos para no agregar más
					}
				} else {
					$final_graph[] = $schema;
				}
			}
		}

		return [
			'@context' => 'https://schema.org',
			'@graph'   => $final_graph,
		];
	}
}

$GLOBALS['smg_ajax_assistant_handler'] = new SMG_Ajax_Assistant_Handler();
