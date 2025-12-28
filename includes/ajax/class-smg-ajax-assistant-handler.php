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
			'content'     => $post->post_content,
			'image_id'    => $image_id,
			'image_url'   => $image_url,
			'image_width' => $image_width,
		]);
	}

	public function optimize_content() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

		$post_id        = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		$title          = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content        = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		$image_id       = isset( $_POST['image_id'] ) ? intval( wp_unslash( $_POST['image_id'] ) ) : 0;
		$focus_keyword  = isset( $_POST['focus_keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['focus_keyword'] ) ) : '';
		$prompt_context = isset( $_POST['prompt_context'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt_context'] ) ) : '';

		if ( empty( $title ) || empty( $content ) ) {
			wp_send_json_error( [ 'message' => __( 'Title and content are required.', 'seo-magico' ) ] );
		}

		$full_content_for_ai = $title . "\n\n" . $content;
		if ( $post_id > 0 ) {
			$acf_content = smg_get_acf_content_for_post( $post_id );
			if ( ! empty( $acf_content ) ) {
				$full_content_for_ai .= "\n\n--- Additional Content ---\n\n" . $acf_content;
			}
		}

		$protected_blocks = [];
		$content_for_ai   = $full_content_for_ai;
		$protection_regex = '/<(ul|ol|figure|pre|blockquote)[\s\S]*?<\/\1>|' . get_shortcode_regex() . '/s';

		$content_for_ai = preg_replace_callback(
			$protection_regex,
			function ( $matches ) use ( &$protected_blocks ) {
				$placeholder        = "\n\n[PROTECTED_BLOCK_" . count( $protected_blocks ) . "]\n\n";
				$protected_blocks[] = $matches[0];
				return $placeholder;
			},
			$content_for_ai
		);

		$options  = get_option( 'smg_settings', [] );
		$language = $options['language'] ?? 'en';
		$model    = $options['model_selection'] ?? 'gemini-1.5-flash'; 
		$site_topic = $options['site_topic'] ?? ''; 


		$proxy_data = [
			'assist_action' => 'optimize',
			'language'      => $language,
			'user_context'  => $prompt_context,
			'focus_keyword' => $focus_keyword,
			'content_body'  => $content_for_ai,
			'site_topic'    => $site_topic, 

		];

		$json_data = smg_call_ai_proxy( 'content_assist', $proxy_data, $model );

		if ( is_wp_error( $json_data ) ) {
			wp_send_json_error( [ 'message' => $json_data->get_error_message() ] );
		}

		$improved_content = $json_data['improved_content'] ?? '';
		if ( ! empty( $protected_blocks ) ) {
			foreach ( $protected_blocks as $index => $original_block_html ) {
				$improved_content = str_replace( '[PROTECTED_BLOCK_' . $index . ']', $original_block_html, $improved_content );
			}
		}

		$allowed_html = array_merge( wp_kses_allowed_html( 'post' ), [
				'iframe' => [ 'src' => true, 'height' => true, 'width' => true, 'frameborder' => true, 'allowfullscreen' => true, 'title' => true ],
		]);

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
			'improved_content'    => wp_kses( $improved_content, $allowed_html ),
			'image_thumbnail_url' => esc_url( $image_thumbnail_url ),
		];

		smg_increment_generation_count();
		wp_send_json_success( $response_data );
	}

	public function generate_faq() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		if ( empty( $content ) ) wp_send_json_error( [ 'message' => 'Content required' ] );

		$options  = get_option( 'smg_settings', [] );
		$model    = $options['model_selection'] ?? 'gemini-1.5-flash';

		$proxy_data = [
			'assist_action' => 'faq',
			'language'      => $options['language'] ?? 'en',
			'content_body'  => $content,
		];

		$json_data = smg_call_ai_proxy( 'content_assist', $proxy_data, $model );

		if ( is_wp_error( $json_data ) ) {
			wp_send_json_error( [ 'message' => $json_data->get_error_message() ] );
		}

		$ai_title = sanitize_text_field( $json_data['title'] ?? __( 'FAQs', 'seo-magico' ) );
		$sanitized_faqs = [];
		if( !empty($json_data['faqs']) && is_array($json_data['faqs']) ){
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
				'@type' => 'Question', 'name' => $faq['question'],
				'acceptedAnswer' => [ '@type' => 'Answer', 'text' => $faq['answer'] ],
			];
		}

		smg_increment_generation_count();
		wp_send_json_success([
			'title'  => $ai_title,
			'faqs'   => $sanitized_faqs,
			'schema' => wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ),
		]);
	}

	public function suggest_keyword() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		if ( empty( trim( $content ) ) ) wp_send_json_error( [ 'message' => 'Content empty' ] );

		$options = get_option( 'smg_settings', [] );
		$model   = $options['model_selection'] ?? 'gemini-1.5-flash';

		$proxy_data = [
			'assist_action' => 'keyword',
			'language'      => $options['language'] ?? 'en',
			'content_body'  => $content,
		];

		$json_data = smg_call_ai_proxy( 'content_assist', $proxy_data, $model );

		if ( is_wp_error( $json_data ) ) {
			wp_send_json_error( [ 'message' => $json_data->get_error_message() ] );
		}

		wp_send_json_success([
			'primary_keyword'    => sanitize_text_field( $json_data['primary_keyword'] ?? '' ),
			'secondary_keywords' => array_map( 'sanitize_text_field', $json_data['secondary_keywords'] ?? [] ),
		]);
	}

	// --- LÓGICA DE GUARDADO MEJORADA (CON DEDUPLICACIÓN) ---
	public function save_post() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

		$post_id          = intval( $_POST['post_id'] ?? 0 );
		$post_title       = sanitize_text_field( $_POST['post_title'] ?? '' );
		$content_html     = wp_kses_post( $_POST['content'] ?? '' );
		$image_id         = intval( $_POST['image_id'] ?? 0 );
		
		$seo_title        = sanitize_text_field( $_POST['seo_title'] ?? '' );
		$url_slug         = sanitize_title( $_POST['url_slug'] ?? '' );
		$meta_description = sanitize_textarea_field( $_POST['meta_description'] ?? '' );
		$og_title         = sanitize_text_field( $_POST['og_title'] ?? '' );
		$og_description   = sanitize_textarea_field( $_POST['og_description'] ?? '' );
		$og_image_id      = intval( $_POST['og_image_id'] ?? 0 );
		$alt_text         = sanitize_text_field( $_POST['alt_text'] ?? '' );
		$tags_string      = sanitize_text_field( $_POST['tags'] ?? '' );
		$schema_data_json = wp_unslash( $_POST['schema_data'] ?? '' );

		if ( empty( $post_title ) ) wp_send_json_error( [ 'message' => 'Title required' ] );

		$content_to_save = $content_html;
		if ( function_exists( 'wp_html_to_blocks' ) && function_exists( 'serialize_blocks' ) ) {
			$blocks = wp_html_to_blocks( $content_html );
			if ( ! empty( $blocks ) ) $content_to_save = serialize_blocks( $blocks );
		}

		$post_data = [ 'post_title' => $post_title, 'post_content' => $content_to_save ];
		$update_result = 0;

		if ( $post_id > 0 ) {
			$post_data['ID'] = $post_id;
			$status = get_post_status( $post_id );
			if ( ! empty( $url_slug ) && 'publish' !== $status ) {
				$post_data['post_name'] = $url_slug;
			}
			$update_result = wp_update_post( $post_data, true );
		} else {
			$post_data['post_status'] = 'draft';
			$post_data['post_author'] = get_current_user_id();
			if ( ! empty( $url_slug ) ) $post_data['post_name'] = $url_slug;
			$update_result = wp_insert_post( $post_data, true );
			if ( ! is_wp_error( $update_result ) && $update_result > 0 ) $post_id = $update_result;
		}

		if ( is_wp_error( $update_result ) ) {
			wp_send_json_error( [ 'message' => 'Error saving post: ' . $update_result->get_error_message() ] );
		}

		if ( function_exists( 'smg_elementor_sync_content' ) ) smg_elementor_sync_content( (int) $post_id, (string) $content_html );

		if ( $image_id > 0 ) {
			set_post_thumbnail( $post_id, $image_id );
			if ( ! empty( $alt_text ) ) update_post_meta( $image_id, '_wp_attachment_image_alt', $alt_text );
		} else {
			delete_post_thumbnail( $post_id );
		}

		$metadata_to_save = [
			'meta_title' => $seo_title, 'meta_description' => $meta_description,
			'og_title' => $og_title ?: $seo_title, 'og_description' => $og_description ?: $meta_description,
			'twitter_title' => $og_title ?: $seo_title, 'twitter_description' => $og_description ?: $meta_description,
		];
		if ( function_exists( 'smg_save_metadata_for_post_id' ) ) smg_save_metadata_for_post_id( $post_id, $metadata_to_save );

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

		if ( function_exists( 'smg_update_link_counts_meta' ) ) smg_update_link_counts_meta( $post_id, get_post( $post_id ) );

		wp_send_json_success( [ 'edit_url' => get_edit_post_link( $post_id, 'raw' ) ] );
	}

	public function direct_save_post() {
		$this->save_post(); 
	}
	
	public function generate_smart_schema() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

		$content     = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		$schema_type = isset( $_POST['schema_type'] ) ? sanitize_key( wp_unslash( $_POST['schema_type'] ) ) : 'auto';

		$result = smg_generate_schema_for_post_content( $content, $schema_type );

		if ( is_wp_error( $result ) ) wp_send_json_error( [ 'message' => $result->get_error_message() ] );

		$schema_data = $result['schema_data'] ?? [];
		if ( is_string( $schema_data ) ) {
			$schema_data = json_decode( $schema_data, true );
		}
		// Fix Person si está disponible localmente
		if( function_exists('smg_fix_person_schema') ) {
			$schema_data = smg_fix_person_schema($schema_data);
		}

		smg_increment_generation_count();
		wp_send_json_success([
			'detected_type' => $result['detected_type'] ?? 'unknown',
			'schema'        => wp_json_encode( $schema_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ),
		]);
	}

	public function override_aioseo_og_image( $tags ) {
		if ( is_admin() || ! is_singular() ) return $tags;
		$post_id = get_queried_object_id();
		$custom_id = (int) get_post_meta( $post_id, '_smg_og_image_id', true );
		if ( ! $custom_id ) return $tags;
		$img = wp_get_attachment_image_src( $custom_id, 'full' );
		if ( ! $img ) return $tags;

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
		if ( empty( $schemas ) ) return [];

		$final_graph = [];
		$has_faq = false;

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
						$has_faq = true; // Marcamos para no agregar más
					}
				} else {
					$final_graph[] = $schema;
				}
			}
		}

		return [
			'@context' => 'https://schema.org',
			'@graph'   => $final_graph
		];
	}
}

new SMG_Ajax_Assistant_Handler();