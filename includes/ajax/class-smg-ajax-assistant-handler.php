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
		if ( smg_is_pro_version_active() ) {
			add_action( 'wp_ajax_smg_assistant_suggest_keyword', [ $this, 'suggest_keyword' ] );
		}
	}

	private function get_requested_post_id() {
		return isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
	}

	private function require_assistant_access( $post_id = 0 ) {
		if ( $post_id > 0 ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
			}
			return;
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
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

	private function normalize_text_for_compare( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = strtolower( $text );
		$text = preg_replace( '/\s+/', ' ', $text );
		return trim( (string) $text );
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
			wp_send_json_error( [ 'message' => __( 'Permission denied or invalid ID.', 'seo-magico' ) ] );
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			wp_send_json_error( [ 'message' => __( 'Post not found.', 'seo-magico' ) ] );
		}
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
		wp_send_json_success([
			'title'       => $post->post_title,
			'content'     => $this->normalize_assistant_content_for_editor( $post->post_content ),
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
		$image_id       = isset( $_POST['image_id'] ) ? intval( wp_unslash( $_POST['image_id'] ) ) : 0;
		$focus_keyword  = isset( $_POST['focus_keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['focus_keyword'] ) ) : '';
		$prompt_context = isset( $_POST['prompt_context'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt_context'] ) ) : '';

		if ( empty( $title ) || empty( $content ) ) {
			wp_send_json_error( [ 'message' => __( 'Title and content are required.', 'seo-magico' ) ] );
		}

		$prepared_content    = $this->prepare_assistant_content_for_ai( $content );
		$preservation_prompt = $this->build_optimize_user_context( $prompt_context );
		$full_content_for_ai = $title . "\n\n" . $prepared_content['content_for_ai'];
		if ( $post_id > 0 ) {
			$acf_content = smg_get_acf_content_for_post( $post_id );
			if ( ! empty( $acf_content ) ) {
				$full_content_for_ai .= "\n\n--- Additional Content ---\n\n" . $acf_content;
			}
		}

		$options    = get_option( 'smg_settings', [] );
		$language   = $options['language'] ?? 'en';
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
			wp_send_json_error( [ 'message' => $json_data->get_error_message() ] );
		}

		$improved_content = $this->finalize_assistant_content( $json_data['improved_content'] ?? '', $prepared_content );
		$original_compare = $this->normalize_text_for_compare( $content );
		$improved_compare = $this->normalize_text_for_compare( $improved_content );

		if ( '' === $improved_compare || $improved_compare === $original_compare ) {
			$proxy_data['user_context'] .= "\n\nREINTENTO OBLIGATORIO: La respuesta anterior salió vacía o demasiado parecida al original. Debes devolver una versión realmente modificada según las instrucciones de optimización, sin devolver una copia casi idéntica del texto base.";
			$json_retry = smg_call_ai_proxy( 'content_assist', $proxy_data, $model );

			if ( ! is_wp_error( $json_retry ) ) {
				$retry_content = $this->finalize_assistant_content( $json_retry['improved_content'] ?? '', $prepared_content );
				$retry_compare = $this->normalize_text_for_compare( $retry_content );
				if ( '' !== $retry_compare && $retry_compare !== $original_compare ) {
					$json_data = $json_retry;
					$improved_content = $retry_content;
					$improved_compare = $retry_compare;
				}
			}
		}

		if ( '' === $improved_compare || $improved_compare === $original_compare ) {
			wp_send_json_error( [ 'message' => __( 'The AI returned content too similar to the original. Please try again.', 'seo-magico' ) ] );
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

		$content = isset( $_POST['content'] ) ? $this->normalize_assistant_content_for_editor( wp_unslash( $_POST['content'] ) ) : '';
		if ( empty( $content ) ) wp_send_json_error( [ 'message' => 'Content required' ] );

		$options = get_option( 'smg_settings', [] );
		$model   = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'faq' ) : ( $options['model_selection'] ?? 'gemini-3.1-flash-lite-preview' );

		$proxy_data = [
			'assist_action' => 'faq',
			'language'      => $options['language'] ?? 'en',
			'content_body'  => $content,
		];

		$json_data = smg_call_ai_proxy( 'content_assist', $proxy_data, $model );

		if ( is_wp_error( $json_data ) ) {
			wp_send_json_error( [ 'message' => $json_data->get_error_message() ] );
		}

		$ai_title       = sanitize_text_field( $json_data['title'] ?? __( 'FAQs', 'seo-magico' ) );
		$sanitized_faqs = [];
		if ( ! empty( $json_data['faqs'] ) && is_array( $json_data['faqs'] ) ) {
			foreach ( $json_data['faqs'] as $faq ) {
				$sanitized_faqs[] = [
					'question' => sanitize_text_field( $faq['question'] ),
					'answer'   => sanitize_textarea_field( $faq['answer'] ),
				];
			}
		}

		$schema = [
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => [],
		];
		foreach ( $sanitized_faqs as $faq ) {
			$schema['mainEntity'][] = [
				'@type'          => 'Question',
				'name'           => $faq['question'],
				'acceptedAnswer' => [
					'@type' => 'Answer',
					'text'  => $faq['answer'],
				],
			];
		}

		// Log recent activity.
		$log_post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( function_exists( 'smg_add_to_generation_log' ) ) {
			$log_data = [
				'summary'   => 'Content Assistant: FAQ',
				'title'     => $ai_title,
				'faq_count' => is_array( $sanitized_faqs ) ? count( $sanitized_faqs ) : 0,
			];
			smg_add_to_generation_log( $log_post_id, 'content_assist_faq', $log_data );
		}

		smg_increment_generation_count();
		wp_send_json_success(
			[
				'title'  => $ai_title,
				'faqs'   => $sanitized_faqs,
				'schema' => wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ),
			]
		);
	}

	public function suggest_keyword() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$this->require_assistant_access( $this->get_requested_post_id() );

		$content = isset( $_POST['content'] ) ? $this->normalize_assistant_content_for_editor( wp_unslash( $_POST['content'] ) ) : '';
		if ( empty( trim( $content ) ) ) wp_send_json_error( [ 'message' => 'Content empty' ] );

		$options = get_option( 'smg_settings', [] );
		$model   = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'content_assistant' ) : ( $options['model_selection'] ?? 'gemini-3.1-flash-lite-preview' );

		$proxy_data = [
			'assist_action' => 'keyword',
			'language'      => $options['language'] ?? 'en',
			'content_body'  => $content,
		];

		$json_data = smg_call_ai_proxy( 'content_assist', $proxy_data, $model );

		if ( is_wp_error( $json_data ) ) {
			wp_send_json_error( [ 'message' => $json_data->get_error_message() ] );
		}

		// Log recent activity.
		$log_post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( function_exists( 'smg_add_to_generation_log' ) ) {
			$log_data = [
				'summary'         => 'Content Assistant: Keyword Suggestion',
				'primary_keyword' => sanitize_text_field( $json_data['primary_keyword'] ?? '' ),
				'secondary_count' => is_array( $json_data['secondary_keywords'] ?? null ) ? count( $json_data['secondary_keywords'] ) : 0,
			];
			smg_add_to_generation_log( $log_post_id, 'content_assist_keyword', $log_data );
		}

		wp_send_json_success(
			[
				'primary_keyword'    => sanitize_text_field( $json_data['primary_keyword'] ?? '' ),
				'secondary_keywords' => array_map( 'sanitize_text_field', $json_data['secondary_keywords'] ?? [] ),
			]
		);
	}

	// --- LÓGICA DE GUARDADO MEJORADA (CON DEDUPLICACIÓN) ---
	public function save_post() {
		$buffer_level = $this->start_ajax_output_buffer();
		check_ajax_referer( 'smg_main_nonce', 'nonce' );

		try {
			$post_id = $this->get_requested_post_id();
			$this->require_assistant_access( $post_id );

		$post_title       = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
		$content_html     = isset( $_POST['content'] ) ? (string) wp_unslash( $_POST['content'] ) : '';
		$image_id         = isset( $_POST['image_id'] ) ? intval( wp_unslash( $_POST['image_id'] ) ) : 0;
		$target_status    = isset( $_POST['target_status'] ) ? sanitize_key( wp_unslash( $_POST['target_status'] ) ) : '';

		$seo_title        = isset( $_POST['seo_title'] ) ? sanitize_text_field( wp_unslash( $_POST['seo_title'] ) ) : '';
		$url_slug         = isset( $_POST['url_slug'] ) ? sanitize_title( wp_unslash( $_POST['url_slug'] ) ) : '';
		$meta_description = isset( $_POST['meta_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['meta_description'] ) ) : '';
		$og_title         = isset( $_POST['og_title'] ) ? sanitize_text_field( wp_unslash( $_POST['og_title'] ) ) : '';
		$og_description   = isset( $_POST['og_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['og_description'] ) ) : '';
		$og_image_id      = isset( $_POST['og_image_id'] ) ? intval( wp_unslash( $_POST['og_image_id'] ) ) : 0;
		$alt_text         = isset( $_POST['alt_text'] ) ? sanitize_text_field( wp_unslash( $_POST['alt_text'] ) ) : '';
		$tags_string      = isset( $_POST['tags'] ) ? sanitize_text_field( wp_unslash( $_POST['tags'] ) ) : '';
		$schema_data_json = isset( $_POST['schema_data'] ) ? wp_unslash( $_POST['schema_data'] ) : '';

		if ( ! in_array( $target_status, [ 'draft', 'publish', 'pending', 'private', 'future' ], true ) ) {
			$target_status = '';
		}

		if ( empty( $post_title ) ) {
			$this->send_buffered_json_error( $buffer_level, [ 'message' => __( 'Title cannot be empty.', 'seo-magico' ) ] );
		}

		$normalized_content = $this->normalize_assistant_content_for_save( $content_html );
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

		$post_data     = [ 'post_title' => $post_title, 'post_content' => $content_to_save ];
		$update_result = 0;

		if ( $post_id > 0 ) {
			$post_data['ID'] = $post_id;
			$status          = get_post_status( $post_id );
			if ( ! empty( $target_status ) && $target_status !== $status ) {
				$post_data['post_status'] = $target_status;
			}
			if ( ! empty( $url_slug ) && 'publish' !== $status ) {
				$post_data['post_name'] = $url_slug;
			}
			$update_result = wp_update_post( $post_data, true );
		} else {
			$post_data['post_status'] = $target_status ? $target_status : 'draft';
			$post_data['post_author'] = get_current_user_id();
			if ( ! empty( $url_slug ) ) {
				$post_data['post_name'] = $url_slug;
			}
			$update_result = wp_insert_post( $post_data, true );
			if ( ! is_wp_error( $update_result ) && $update_result > 0 ) {
				$post_id = $update_result;
			}
		}

		if ( is_wp_error( $update_result ) ) {
			$this->send_buffered_json_error( $buffer_level, [ 'message' => 'Error saving post: ' . $update_result->get_error_message() ] );
		}

		if ( function_exists( 'smg_elementor_sync_content' ) ) {
			smg_elementor_sync_content( (int) $post_id, (string) $normalized_content );
		}

		if ( $image_id > 0 ) {
			set_post_thumbnail( $post_id, $image_id );
			if ( ! empty( $alt_text ) ) {
				update_post_meta( $image_id, '_wp_attachment_image_alt', $alt_text );
			}
		} else {
			delete_post_thumbnail( $post_id );
		}

		$metadata_to_save = [
			'meta_title'          => $seo_title,
			'meta_description'    => $meta_description,
			'og_title'            => $og_title ?: $seo_title,
			'og_description'      => $og_description ?: $meta_description,
			'twitter_title'       => $og_title ?: $seo_title,
			'twitter_description' => $og_description ?: $meta_description,
		];
		if ( function_exists( 'smg_save_metadata_for_post_id' ) ) {
			smg_save_metadata_for_post_id( $post_id, $metadata_to_save );
		}

		if ( ! empty( $tags_string ) ) {
			wp_set_post_tags( $post_id, array_map( 'trim', explode( ',', $tags_string ) ), false );
		} else {
			wp_set_post_tags( $post_id, [], false );
		}

		// --- DEDUPLICACIÓN DE SCHEMA ---
		if ( ! empty( $schema_data_json ) ) {
			$schemas_array = json_decode( $schema_data_json, true );
			if ( is_array( $schemas_array ) && ! empty( $schemas_array ) ) {
				// Usamos la nueva función inteligente para fusionar
				$final_schema = $this->smg_deduplicate_schema( $schemas_array );
				update_post_meta( $post_id, '_smg_custom_schema', $final_schema );
			} else {
				delete_post_meta( $post_id, '_smg_custom_schema' );
			}
		} else {
			delete_post_meta( $post_id, '_smg_custom_schema' );
		}

		if ( $og_image_id > 0 ) {
			update_post_meta( $post_id, '_smg_og_image_id', $og_image_id );
		} else {
			delete_post_meta( $post_id, '_smg_og_image_id' );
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
			$this->send_buffered_json_error( $buffer_level, [ 'message' => $e->getMessage() ], 500 );
		}
	}

	public function direct_save_post() {
		$this->save_post();
	}

	public function generate_smart_schema() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$this->require_assistant_access( $this->get_requested_post_id() );

		$content     = isset( $_POST['content'] ) ? $this->normalize_assistant_content_for_editor( wp_unslash( $_POST['content'] ) ) : '';
		$schema_type = isset( $_POST['schema_type'] ) ? sanitize_text_field( wp_unslash( $_POST['schema_type'] ) ) : 'auto';

		$result = smg_generate_schema_for_post_content( $content, $schema_type );

		if ( is_wp_error( $result ) ) wp_send_json_error( [ 'message' => $result->get_error_message() ] );

		$schema_data = $result['schema_data'] ?? [];
		if ( is_string( $schema_data ) ) {
			$schema_data = json_decode( $schema_data, true );
		}
		// Fix Person si está disponible localmente
		if ( function_exists( 'smg_fix_person_schema' ) ) {
			$schema_data = smg_fix_person_schema( $schema_data );
		}

		// Log recent activity.
		$log_post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( function_exists( 'smg_add_to_generation_log' ) ) {
			$log_data = [
				'summary'       => 'Smart Schema',
				'detected_type' => sanitize_text_field( $result['detected_type'] ?? '' ),
			];
			smg_add_to_generation_log( $log_post_id, 'smart_schema', $log_data );
		}

		smg_increment_generation_count();
		wp_send_json_success(
			[
				'detected_type' => $result['detected_type'] ?? 'unknown',
				'schema'        => wp_json_encode( $schema_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ),
			]
		);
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

new SMG_Ajax_Assistant_Handler();
