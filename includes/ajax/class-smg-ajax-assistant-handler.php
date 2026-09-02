<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class SMG_Ajax_Assistant_Handler {

	public function __construct() {
		add_filter( 'aioseo_meta_tags', [ $this, 'override_aioseo_og_image' ], 99999 );

		add_action( 'wp_ajax_smg_get_full_post_content', [ $this, 'get_full_post_content' ] );
		add_action( 'wp_ajax_smg_assistant_optimize_content', [ $this, 'optimize_content' ] );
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
		return <<<'SMGOPT'
You are an SEO content assistant.

GOAL:
- Improve and optimize the provided content so it is clearer, more useful, better structured, and ready to publish.

CORE RULES:
- Do not invent facts, quotes, statistics, names, sources, products, or claims that are not supported by the provided content.
- Preserve the meaning of the original content unless the user explicitly asks for a rewrite with a different angle.
- Preserve all important details that are already present in the content.
- Preserve all original links that already exist in the content.
- Preserve shortcodes, media embeds, code blocks, tables, and delicate markup.
- Preserve every placeholder token exactly as provided.
- Do not remove, rename, wrap, reorder, or translate placeholder tokens.

OUTPUT EXPECTATIONS:
- Improve grammar, clarity, flow, readability, and SEO.
- Organize the content with clean HTML that is ready to publish.
- Keep headings, paragraphs, and lists natural and easy to scan.
- Avoid fluff, repetition, and generic filler.
- Keep the tone aligned with the user instructions and the source content.
- When helpful, strengthen the introduction and conclusion.
- When helpful, improve titles, metadata, slug, tags, and image alt text based only on the provided content.

FINAL CHECKS:
- Make sure the content remains faithful to the source material.
- Make sure no important sections were accidentally removed.
- Make sure the result is valid, clean, publication-ready HTML.
SMGOPT;
	}

	private function build_optimize_user_context( $extra_context = '' ) {
		$parts   = [];
		$parts[] = $this->get_default_optimize_prompt();
		$parts[] = "TECHNICAL EDITOR RULES:
- Preserve all placeholder tokens exactly as they were sent.
- Do not remove, change, wrap, or reorder placeholder tokens.
- Keep shortcodes, images, embeds, tables, code blocks, and delicate media intact.
- You may rewrite normal text, headings, paragraphs, and lists when useful to improve the content.
- improved_content must be returned as clean, publication-ready HTML.";

		$extra_context = trim( (string) $extra_context );
		if ( '' !== $extra_context ) {
			$parts[] = "ADDITIONAL USER INSTRUCTIONS:
" . $extra_context;
		}

		return trim( implode( "

", $parts ) );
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

	private function protect_content_fragments( $content, array $patterns, array &$fragments ) {
		foreach ( $patterns as $pattern ) {
			$content = preg_replace_callback(
				$pattern,
				function ( $matches ) use ( &$fragments ) {
					$token              = '%%SMG_PROTECTED_BLOCK_' . count( $fragments ) . '%%';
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
		$plain_inner = html_entity_decode( wp_strip_all_tags( $matches[2] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$plain_inner = preg_replace( '/[\x{00A0}\s]+/u', '', (string) $plain_inner );
		if ( '' === $plain_inner ) {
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

	/**
	 * Recover rewritten rich text by token ID, independent of provider wrapper
	 * tags or order. Only inline HTML between a complete matching pair is accepted.
	 */
	private function extract_gutenberg_ai_segments( $content, array $block_map, array $tokens ) {
		$content  = (string) $content;
		$editable = $block_map['editable'] ?? [];
		if ( count( $tokens ) !== count( $editable ) || empty( $tokens ) ) {
			return new WP_Error( 'smg_provider_segment_mismatch', __( 'The AI response did not contain the complete protected Gutenberg text set.', 'seo-magico' ) );
		}

		$segments = [];
		foreach ( $tokens as $position => $token ) {
			$start = (string) $token['start'];
			$end   = (string) $token['end'];
			if ( 1 !== substr_count( $content, $start ) || 1 !== substr_count( $content, $end ) ) {
				return new WP_Error( 'smg_provider_segment_mismatch', __( 'The AI response did not preserve every protected Gutenberg text boundary.', 'seo-magico' ) );
			}

			$start_offset = strpos( $content, $start );
			$inner_start  = $start_offset + strlen( $start );
			$end_offset   = strpos( $content, $end, $inner_start );
			if ( false === $end_offset ) {
				return new WP_Error( 'smg_provider_segment_mismatch', __( 'The AI response returned invalid protected Gutenberg text boundaries.', 'seo-magico' ) );
			}

			$inner = substr( $content, $inner_start, $end_offset - $inner_start );
			foreach ( $tokens as $other_token ) {
				if ( false !== strpos( $inner, $other_token['start'] ) || false !== strpos( $inner, $other_token['end'] ) ) {
					return new WP_Error( 'smg_provider_segment_mismatch', __( 'The AI response nested or reordered protected Gutenberg text boundaries.', 'seo-magico' ) );
				}
			}

			// Some providers place the boundary pair outside one redundant block
			// wrapper. Unwrap that one element; reject every other structural tag.
			if ( preg_match( '~^\s*<(p|h[1-6]|li)\b[^>]*>([\s\S]*)</\1\s*>\s*$~i', $inner, $wrapper_match ) ) {
				$inner = $wrapper_match[2];
			}
			if ( preg_match( '/<!--\s*\/?wp:|<(?:address|article|aside|audio|blockquote|button|canvas|details|dialog|div|dl|embed|fieldset|figcaption|figure|footer|form|h[1-6]|header|hr|iframe|img|li|main|nav|object|ol|p|picture|pre|script|section|source|style|summary|svg|table|template|textarea|track|ul|video)\b/i', $inner ) ) {
				return new WP_Error( 'smg_provider_segment_mismatch', __( 'The AI response inserted structural HTML inside protected Gutenberg text.', 'seo-magico' ) );
			}

			$expected_tag = (string) ( $editable[ $position - 1 ]['tag'] ?? '' );
			if ( '' === $expected_tag || $expected_tag !== (string) $token['tag'] ) {
				return new WP_Error( 'smg_provider_segment_mismatch', __( 'The AI response no longer matches the protected Gutenberg text map.', 'seo-magico' ) );
			}

			$segments[ $position ] = [
				'tag'   => $expected_tag,
				'inner' => $inner,
			];
		}

		return $segments;
	}

	private function apply_gutenberg_assistant_segments( array &$blocks, array $segments, &$index, &$error ) {
		foreach ( $blocks as &$block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$parts = $this->get_gutenberg_editable_block_parts( $block );
			if ( $parts ) {
				++$index;
				if ( ! isset( $segments[ $index ] ) || $parts['tag'] !== $segments[ $index ]['tag'] ) {
					$error = true;
					break;
				}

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
							break;
						}

						$inner          = wp_kses_post( (string) $segments[ $index ]['inner'] );
						$replacements[] = [
							'start'  => $fragment['start'],
							'length' => $fragment['length'],
							'html'   => $fragment['prefix'] . $inner . $fragment['suffix'],
						];
					}

					if ( ! $error ) {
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
				$this->apply_gutenberg_assistant_segments( $block['innerBlocks'], $segments, $index, $error );
				if ( $error ) {
					break;
				}
			}
		}
		unset( $block );
	}

	private function serialize_gutenberg_assistant_segments( $canonical_content, array $segments, array $block_map ) {
		$blocks = parse_blocks( $canonical_content );
		$index  = 0;
		$error  = false;
		$this->apply_gutenberg_assistant_segments( $blocks, $segments, $index, $error );

		if ( $error || $index !== count( $block_map['editable'] ) || $index !== count( $segments ) ) {
			return new WP_Error( 'smg_block_map_mismatch', __( 'SEO Magic protected the Gutenberg layout because the editable block structure changed. Make structural block changes in the WordPress editor, then reload Content Assistant.', 'seo-magico' ) );
		}

		$serialized = serialize_blocks( $blocks );
		if ( ! is_string( $serialized ) || '' === trim( $serialized ) ) {
			return new WP_Error( 'smg_block_serialize_failed', __( 'SEO Magic could not safely serialize the Gutenberg content. The original post was not changed.', 'seo-magico' ) );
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
		return "GUTENBERG SAFE TEXT MODE:\n"
			. "- The supplied HTML is a text-only projection of editable Gutenberg paragraphs, headings and list items.\n"
			. "- Every editable text value is enclosed by a unique %%SMG_EDIT_*_START%% and matching %%SMG_EDIT_*_END%% boundary.\n"
			. "- Return every boundary pair exactly once and unchanged. Rewrite only the text and inline formatting between its matching START and END values.\n"
			. "- Never move text from one boundary pair to another, and never nest, delete, duplicate or reorder boundary tokens.\n"
			. "- Do not add, delete, split, merge, wrap, reorder or rename block-level elements.\n"
			. "- Do not add images, embeds, buttons, tables, layout containers or other structural HTML.\n"
			. "- improved_content must contain the complete protected text set; WordPress ignores provider wrapper HTML and reinserts each identified text value into the original server-side block tree.";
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
			$persistent_fragments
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
			'content'     => $assistant_state['content'],
			'block_mode'  => $this->is_gutenberg_block_content( $post->post_content ),
			'block_map'   => $assistant_state['block_map'],
			'image_id'    => $image_id,
			'image_url'   => $image_url,
			'image_width' => $image_width,
			'post_status' => $post->post_status,
		]);
	}

	public function optimize_content() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$post_id = $this->get_requested_post_id();
		$this->require_assistant_access( $post_id );

		$title          = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content        = isset( $_POST['content'] ) ? (string) wp_unslash( $_POST['content'] ) : '';
		$received_map   = $this->get_requested_gutenberg_block_map();
		$image_id       = isset( $_POST['image_id'] ) ? intval( wp_unslash( $_POST['image_id'] ) ) : 0;
		$focus_keyword  = isset( $_POST['focus_keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['focus_keyword'] ) ) : '';
		$prompt_context = isset( $_POST['prompt_context'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt_context'] ) ) : '';

		if ( empty( $title ) || empty( $content ) ) {
			smg_send_ajax_error( new WP_Error( 'missing_content', __( 'Title and content are required.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] ) );
		}

		$prepared_content     = null;
		$gutenberg_content    = '';
		$gutenberg_ai_map     = null;
		$gutenberg_ai_tokens  = [];
		$preservation_prompt  = $this->build_optimize_user_context( $prompt_context );
		$content_for_ai       = '';

		if ( $post_id > 0 ) {
			$source_post = get_post( $post_id );
			if ( $source_post && $this->is_gutenberg_block_content( $source_post->post_content ) ) {
				$gutenberg_content = $this->merge_gutenberg_assistant_projection( $source_post->post_content, $content, $received_map, $post_id );
				if ( is_wp_error( $gutenberg_content ) ) {
					smg_send_ajax_error( $gutenberg_content );
				}
				$gutenberg_ai_state  = $this->build_gutenberg_assistant_state( $gutenberg_content, $post_id );
				$gutenberg_ai_map    = $gutenberg_ai_state['block_map'];
				$content_for_ai      = $this->build_gutenberg_ai_projection( $gutenberg_ai_state['content'], $gutenberg_ai_map, $gutenberg_ai_tokens );
				if ( is_wp_error( $content_for_ai ) ) {
					smg_send_ajax_error( $content_for_ai );
				}
				$preservation_prompt .= "\n\n" . $this->get_gutenberg_optimize_context_rules();
			}
		}

		if ( '' === $content_for_ai ) {
			$prepared_content = $this->prepare_assistant_content_for_ai( $content );
			$content_for_ai   = $prepared_content['content_for_ai'];
		}

		$full_content_for_ai = $title . "\n\n" . $content_for_ai;
		if ( $post_id > 0 ) {
			$acf_content = smg_get_acf_content_for_post( $post_id );
			if ( ! empty( $acf_content ) ) {
				$full_content_for_ai .= "\n\n--- Additional Content ---\n\n" . $acf_content;
			}
		}

		$options    = get_option( 'smg_settings', [] );
		$language   = function_exists( 'smg_get_default_generation_language_code' ) ? smg_get_default_generation_language_code( $options ) : ( $options['language'] ?? 'en' );
		$model      = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'content_assistant' ) : ( $options['model_selection'] ?? 'gemini-3.1-flash-lite-preview' );
		$site_topic = $options['site_topic'] ?? '';

		$proxy_data = [
			'assist_action' => 'optimize',
			'language'      => $language,
			'user_context'  => $preservation_prompt,
			'focus_keyword' => $focus_keyword,
			'content_body'  => $full_content_for_ai,
			'site_topic'    => $site_topic,
		];

		$json_data = smg_call_ai_proxy( 'content_assist', $proxy_data, $model );

		if ( is_wp_error( $json_data ) ) {
			smg_send_ajax_error( $json_data );
		}

		$provider_content = isset( $json_data['improved_content'] ) && is_string( $json_data['improved_content'] )
			? $json_data['improved_content']
			: '';
		if ( '' === trim( $provider_content ) ) {
			smg_send_ajax_error( new WP_Error( 'provider_invalid_response', __( 'The AI did not return usable optimized content. Please try again.', 'seo-magico' ), [ 'status' => 502, 'retryable' => true ] ) );
		}

		if ( '' !== $gutenberg_content ) {
			$provider_segments = $this->extract_gutenberg_ai_segments( $provider_content, $gutenberg_ai_map, $gutenberg_ai_tokens );
			if ( ! is_wp_error( $provider_segments ) ) {
				$validated_ai_map = $this->validate_gutenberg_assistant_map( $gutenberg_content, $post_id, $gutenberg_ai_map );
				$improved_block_content = is_wp_error( $validated_ai_map )
					? $validated_ai_map
					: $this->serialize_gutenberg_assistant_segments( $gutenberg_content, $provider_segments, $validated_ai_map );
			} elseif ( ! $this->response_contains_gutenberg_ai_token( $provider_content, $gutenberg_ai_tokens ) ) {
				// Compatibility fallback for a provider that removed every boundary
				// but still returned the former exact text-only HTML contract.
				$improved_block_content = $this->merge_gutenberg_assistant_projection( $gutenberg_content, $provider_content, $gutenberg_ai_map, $post_id );
			} else {
				$improved_block_content = $provider_segments;
			}
			if ( is_wp_error( $improved_block_content ) ) {
				smg_send_ajax_error(
					new WP_Error(
						'provider_invalid_block_response',
						__( 'The AI did not return every protected Gutenberg text segment, so SEO Magic discarded the rewrite and left the post unchanged. Please try again.', 'seo-magico' ),
						[ 'status' => 502, 'retryable' => true ]
					)
				);
			}
			$improved_content = $this->build_gutenberg_assistant_state( $improved_block_content, $post_id )['content'];
		} else {
			$improved_content = $this->finalize_assistant_content( $provider_content, $prepared_content );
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
			'improved_content'    => $improved_content,
			'image_thumbnail_url' => esc_url( $image_thumbnail_url ),
		];

		// Log recent activity (lightweight: avoid storing full content).
		if ( function_exists( 'smg_add_to_generation_log' ) ) {
			$log_item_id = $post_id > 0 ? $post_id : 0;
			$log_data    = [
				'summary'          => 'Content Assistant: Optimize',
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
				if ( $existing_post && $this->is_gutenberg_block_content( $existing_post->post_content ) ) {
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
					if ( function_exists( 'wp_html_to_blocks' ) && function_exists( 'serialize_blocks' ) ) {
						$blocks = wp_html_to_blocks( $normalized_content );
						if ( ! empty( $blocks ) ) {
							$serialized_blocks = serialize_blocks( $blocks );
							if ( is_string( $serialized_blocks ) && '' !== trim( $serialized_blocks ) ) {
								$content_to_save = $serialized_blocks;
							}
						}
					}
				}
				$post_data['post_content'] = $content_to_save;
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

			if ( $content_was_provided && function_exists( 'smg_elementor_sync_content' ) ) {
				smg_elementor_sync_content( (int) $post_id, (string) $normalized_content );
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
