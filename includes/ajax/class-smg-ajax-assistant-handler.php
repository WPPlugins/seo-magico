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

	/**
	 * AJAX handler to get the full content of a post for the assistant editor.
	 */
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

		wp_send_json_success(
			[
				'title'       => $post->post_title,
				'content'     => $post->post_content,
				'image_id'    => $image_id,
				'image_url'   => $image_url,
				'image_width' => $image_width,
			]
		);
	}


	/**
	 * AJAX handler to optimize post content using the AI.
	 */
	public function optimize_content() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'seo-magico' ) ] );
		}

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
				$full_content_for_ai .= "\n\n--- Additional Content from Custom Fields ---\n\n" . $acf_content;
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
		$model    = 'gemini-2.5-pro';

		$prompt = "You are an expert SEO copywriter. You will receive HTML content with placeholders like `[PROTECTED_BLOCK_X]`. These placeholders represent complex, non-editable content (like instructions, images, or videos) and MUST be preserved exactly as they are, in their original position.

**Your Task:**
1.  **Rewrite the Text:** ONLY rewrite the paragraphs (`<p>`) and headings (`<h2>`, `<h3>`) that are NOT placeholders. If you write a block of text longer than 300 words, you MUST insert a relevant `<h3>` subheading to break it up.
2.  **Improve Introduction:** Create a new, strong, emotional introduction optimized for SEO and Google Discover.
3.  **Add E-E-A-T Content:** Add one new, brief paragraph with an interesting fact or origin story related to the main topic to demonstrate expertise.
4.  **Improve Headings:** Analyze the heading structure. Ensure there are no `<h2>` or `<h3>` headings with identical text. Include the focus keyword or its semantic variations in at least one or two subheadings, but only if it fits naturally.
5.  **Improve Readability & Flow (CRITICAL SEO RULES):**
    - **Paragraph Length:** NO paragraph should be longer than 150 words. This is a strict rule.
    - **Sentence Length:** This is a critical rule. **NO MORE than 25%** of sentences can be over 20 words. Actively check your writing to ensure you meet this strict technical SEO requirement.
    - **Active Voice:** Write primarily in the active voice. The final text must contain **LESS than 10%** passive voice sentences.
    - **Transition Words:** Actively use transition words (like 'however', 'therefore', 'in addition', 'consequently') to create a logical flow between ideas.
    - **Sentence Variety:** Vary sentence structure and STRICTLY avoid starting three consecutive sentences with the same word.
6.  **Improve Conclusion:** Write a new, personalized, and emotional closing paragraph with a natural call-to-action.
7.  **Preserve Placeholders:** Ensure the `[PROTECTED_BLOCK_X]` placeholders are present in your final output in their correct order and location.

**JSON Output Format (Your entire response MUST be only this JSON):**
{
  \"post_title\": \"(A new, engaging H1 title for the post)\",
  \"seo_title\": \"(An SEO title for search engines, STRICTLY between 50 and 60 characters)\",
  \"meta_description\": \"(An SEO meta description, 120-160 chars)\",
  \"og_title\": \"(A title for social media, 60-70 chars)\",
  \"og_description\": \"(A description for social media, 110-140 chars)\",
  \"url_slug\": \"(A keyword-rich URL slug)\",
  \"suggested_tags\": [\"tag1\", \"tag2\", \"tag3\"],
  \"image_alt_text\": \"(An alt text for the featured image)\",
  \"improved_content\": \"(The full, improved HTML content, including the preserved placeholders)\"
}

**CONTEXT:**
- Target Language: {$language}.
- **Keyword Strategy:** Your primary goal is HUMAN readability and natural language. The focus keyword, '{$focus_keyword}', must be included in the SEO title, the main H1 heading, and within the first paragraph. After that, use it sparingly. Prioritize semantic variations and synonyms throughout the text. **Do not force the keyword where it doesn't belong; natural flow is more important than keyword density.**
- User Instructions: {$prompt_context}

**CONTENT TO PROCESS (with protected blocks):**
{$content_for_ai}
";

		$payload = [
			'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
			'generationConfig' => [ 'response_mime_type' => 'application/json' ],
		];

		$api_response = smg_call_gemini_api( $model, $payload, "Content Assistant: {$title}" );

		if ( is_wp_error( $api_response ) ) {
			wp_send_json_error( [ 'message' => $api_response->get_error_message() ] );
		}

		$generated_text = $api_response['candidates'][0]['content']['parts'][0]['text'] ?? '';
		$json_data      = smg_extract_json_from_response( $generated_text );

		if ( null === $json_data || ! isset( $json_data['improved_content'] ) ) {
			wp_send_json_error( [ 'message' => __( 'The AI response was not valid or was incomplete.', 'seo-magico' ) ] );
			return;
		}

		if ( isset( $json_data['seo_title'] ) ) {
			$seo_title = $json_data['seo_title'];
			if ( mb_strlen( $seo_title ) > 60 ) {
				$seo_title  = mb_substr( $seo_title, 0, 60 );
				$last_space = mb_strrpos( $seo_title, ' ' );
				if ( false !== $last_space ) {
					$seo_title = mb_substr( $seo_title, 0, $last_space );
				}
				$json_data['seo_title'] = $seo_title;
			}
		}

		$improved_content = $json_data['improved_content'];

		if ( ! empty( $protected_blocks ) ) {
			foreach ( $protected_blocks as $index => $original_block_html ) {
				$improved_content = str_replace( '[PROTECTED_BLOCK_' . $index . ']', $original_block_html, $improved_content );
			}
		}

		$allowed_html = array_merge(
			wp_kses_allowed_html( 'post' ),
			[
				'iframe' => [
					'src'             => true,
					'height'          => true,
					'width'           => true,
					'frameborder'     => true,
					'allowfullscreen' => true,
					'title'           => true,
					'feature'         => true,
				],
			]
		);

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

	/**
	 * AJAX handler to save the post from the assistant after optimization.
	 */
	/**
	 * AJAX handler to save the post from the assistant after optimization.
	 */
	public function save_post() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to save posts.', 'seo-magico' ) ] );
		}

		$post_id          = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		$post_title       = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
		$content_html     = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		$image_id         = isset( $_POST['image_id'] ) ? intval( wp_unslash( $_POST['image_id'] ) ) : 0;
		$seo_title        = isset( $_POST['seo_title'] ) ? sanitize_text_field( wp_unslash( $_POST['seo_title'] ) ) : '';
		$url_slug         = isset( $_POST['url_slug'] ) ? sanitize_title( wp_unslash( $_POST['url_slug'] ) ) : '';
		$meta_description = isset( $_POST['meta_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['meta_description'] ) ) : '';
		$og_title         = isset( $_POST['og_title'] ) ? sanitize_text_field( wp_unslash( $_POST['og_title'] ) ) : '';
		$og_description   = isset( $_POST['og_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['og_description'] ) ) : '';
		$og_image_id      = isset( $_POST['og_image_id'] ) ? intval( wp_unslash( $_POST['og_image_id'] ) ) : 0;
		$alt_text         = isset( $_POST['alt_text'] ) ? sanitize_text_field( wp_unslash( $_POST['alt_text'] ) ) : '';
		$tags_string      = isset( $_POST['tags'] ) ? sanitize_text_field( wp_unslash( $_POST['tags'] ) ) : '';
		$schema_data_json = isset( $_POST['schema_data'] ) ? wp_unslash( $_POST['schema_data'] ) : '';

		if ( empty( $post_title ) ) {
			wp_send_json_error( [ 'message' => __( 'Title cannot be empty.', 'seo-magico' ) ] );
		}
        
        // --- ELIMINADO EL BLOQUEO DE ID === 0 AQUÍ ---

		$content_to_save = '';
		if ( function_exists( 'wp_html_to_blocks' ) && function_exists( 'serialize_blocks' ) ) {
			$blocks = wp_html_to_blocks( $content_html );
			if ( ! empty( $blocks ) ) {
				$content_to_save = serialize_blocks( $blocks );
			} else {
				$content_to_save = $content_html;
			}
		} else {
			 $content_to_save = $content_html;
		}

		$post_data = [
			'post_title'   => $post_title,
			'post_content' => $content_to_save,
		];

        // --- LÓGICA MODIFICADA PARA CREAR O ACTUALIZAR ---
        $update_result = 0;

        if ( $post_id > 0 ) {
            // Actualizar existente
            $post_data['ID'] = $post_id;
            $status = get_post_status( $post_id );
    
            if ( ! empty( $url_slug ) ) {
                if ( 'publish' !== $status ) {
                    $post_data['post_name'] = sanitize_title( $url_slug );
                }
            }
            $update_result = wp_update_post( $post_data, true );

        } else {
            // Crear nuevo borrador (ID es 0)
            $post_data['post_status'] = 'draft';
            $post_data['post_author'] = get_current_user_id();
            
            if ( ! empty( $url_slug ) ) {
                $post_data['post_name'] = sanitize_title( $url_slug );
            }

            $update_result = wp_insert_post( $post_data, true );

            // Si se creó con éxito, actualizamos $post_id para que el resto del código funcione
            if ( ! is_wp_error( $update_result ) && $update_result > 0 ) {
                $post_id = $update_result;
            }
        }
        // --------------------------------------------------

		if ( is_wp_error( $update_result ) ) {
			wp_send_json_error( [ 'message' => 'Error saving post: ' . $update_result->get_error_message() ] );
			return;
		}

		if ( function_exists( 'smg_elementor_sync_content' ) ) {
			smg_elementor_sync_content( (int) $post_id, (string) $content_html );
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
			$tags_array = array_map( 'trim', explode( ',', $tags_string ) );
			wp_set_post_tags( $post_id, $tags_array, false );
		} else {
			wp_set_post_tags( $post_id, [], false );
		}

		if ( ! empty( $schema_data_json ) ) {
			$schemas_array = json_decode( $schema_data_json, true );
			if ( is_array( $schemas_array ) && ! empty( $schemas_array ) ) {
				if ( 1 === count( $schemas_array ) && isset( $schemas_array[0]['@type'] ) ) {
					$fixed_schema = function_exists( 'smg_fix_person_schema' ) ? smg_fix_person_schema( $schemas_array[0] ) : $schemas_array[0];
					update_post_meta( $post_id, '_smg_custom_schema', $fixed_schema );
				} else {
					$fixed_graph  = array_map(
						function ( $item ) {
							return function_exists( 'smg_fix_person_schema' ) ? smg_fix_person_schema( $item ) : $item;
						},
						$schemas_array
					);
					$final_schema = [
						'@context' => 'https://schema.org',
						'@graph'   => $fixed_graph,
					];
					update_post_meta( $post_id, '_smg_custom_schema', $final_schema );
				}
			} else {
				 delete_post_meta( $post_id, '_smg_custom_schema' );
			}
		} else {
			delete_post_meta( $post_id, '_smg_custom_schema' );
		}

		if ( $og_image_id > 0 ) {
			update_post_meta( $post_id, '_smg_og_image_id', $og_image_id );
			delete_post_meta( $post_id, '_aioseo_og_image_custom_url' );
			update_post_meta( $post_id, '_aioseo_og_image_type', 'default' );
		} else {
			delete_post_meta( $post_id, '_smg_og_image_id' );
			update_post_meta( $post_id, '_aioseo_og_image_type', 'default' );
			delete_post_meta( $post_id, '_aioseo_og_image_custom_url' );
		}

		if ( function_exists( 'smg_update_link_counts_meta' ) ) {
			smg_update_link_counts_meta( $post_id, get_post( $post_id ) );
		}

		$edit_url = get_edit_post_link( $post_id, 'raw' );
		wp_send_json_success( [ 'edit_url' => $edit_url ] );
		wp_die();
	}

	/**
	 * AJAX handler to save post directly from the assistant without optimization.
	 */
	public function direct_save_post() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to save posts.', 'seo-magico' ) ] );
		}

		$post_id          = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
		$post_title       = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
		$content_html     = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		$image_id         = isset( $_POST['image_id'] ) ? intval( wp_unslash( $_POST['image_id'] ) ) : 0;
		$schema_data_json = isset( $_POST['schema_data'] ) ? wp_unslash( $_POST['schema_data'] ) : '';

		if ( empty( $post_title ) ) {
			wp_send_json_error( [ 'message' => __( 'Title cannot be empty.', 'seo-magico' ) ] );
		}

		$content_to_save = '';
		if ( function_exists( 'wp_html_to_blocks' ) && function_exists( 'serialize_blocks' ) ) {
			$blocks = wp_html_to_blocks( $content_html );
			if ( ! empty( $blocks ) ) {
				$content_to_save = serialize_blocks( $blocks );
			} else {
				$content_to_save = $content_html;
			}
		} else {
			 $content_to_save = $content_html;
		}

		$post_data = [
			'post_title'   => $post_title,
			'post_content' => $content_to_save,
			'post_author'  => get_current_user_id(),
		];

		$current_status = $post_id > 0 ? get_post_status( $post_id ) : 'draft';
		$result_id      = 0;

		if ( $post_id > 0 ) {
			$post_data['ID'] = $post_id;
			if ( $current_status && 'auto-draft' !== $current_status ) {
				$post_data['post_status'] = $current_status;
			} else {
				$post_data['post_status'] = 'draft';
			}
			$result_id = wp_update_post( $post_data, true );
		} else {
			$post_data['post_status'] = 'draft';
			$result_id                = wp_insert_post( $post_data, true );
		}

		if ( is_wp_error( $result_id ) ) {
			wp_send_json_error( [ 'message' => $result_id->get_error_message() ] );
		}

		if ( function_exists( 'smg_elementor_sync_content' ) ) {
			smg_elementor_sync_content( (int) $result_id, (string) $content_html );
		}

		if ( $image_id > 0 ) {
			set_post_thumbnail( $result_id, $image_id );
		} else {
			delete_post_thumbnail( $result_id );
		}

		if ( ! empty( $schema_data_json ) ) {
			$schemas_array = json_decode( $schema_data_json, true );
			if ( is_array( $schemas_array ) && ! empty( $schemas_array ) ) {
				if ( 1 === count( $schemas_array ) && isset( $schemas_array[0]['@type'] ) ) {
					 $fixed_schema = function_exists( 'smg_fix_person_schema' ) ? smg_fix_person_schema( $schemas_array[0] ) : $schemas_array[0];
					update_post_meta( $result_id, '_smg_custom_schema', $fixed_schema );
				} else {
					$fixed_graph  = array_map(
						function ( $item ) {
							return function_exists( 'smg_fix_person_schema' ) ? smg_fix_person_schema( $item ) : $item;
						},
						$schemas_array
					);
					$final_schema = [
						'@context' => 'https://schema.org',
						'@graph'   => $fixed_graph,
					];
					update_post_meta( $result_id, '_smg_custom_schema', $final_schema );
				}
			} else {
				 delete_post_meta( $result_id, '_smg_custom_schema' );
			}
		} else {
			delete_post_meta( $result_id, '_smg_custom_schema' );
		}

		if ( function_exists( 'smg_update_link_counts_meta' ) ) {
			smg_update_link_counts_meta( $result_id, get_post( $result_id ) );
		}

		$edit_url = get_edit_post_link( $result_id, 'raw' );
		wp_send_json_success( [ 'edit_url' => $edit_url ] );
	}

	/**
	 * AJAX handler to generate FAQ schema.
	 */
	public function generate_faq() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'seo-magico' ) ] );
		}

		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		if ( empty( $content ) ) {
			wp_send_json_error( [ 'message' => __( 'Content is required to generate FAQs.', 'seo-magico' ) ] );
		}

		$options  = get_option( 'smg_settings', [] );
		$language = $options['language'] ?? 'en';

		$model = $options['model_selection'] ?? 'gemini-2.0-flash';

		$prompt = "You are an SEO expert creating 'Frequently Asked Questions' (FAQ) sections. Based on the following content, generate 3 relevant questions with concise and helpful answers. The final language must be '{$language}'.
        Return a single valid JSON object with two keys:
        1. 'title': A creative and engaging title for this FAQ section (e.g., \"Your Questions Answered\", \"The Inside Scoop\", \"Key Things to Know\").
        2. 'faqs': An array of objects, where each object has two keys: 'question' and 'answer'.

        Content to analyze:
        " . wp_strip_all_tags( $content ) . "

        IMPORTANT: Your response must ONLY be the JSON object, without explanations or markdown formatting.";

		$payload = [
			'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
			'generationConfig' => [ 'response_mime_type' => 'application/json' ],
		];

		$api_response = smg_call_gemini_api( $model, $payload, 'FAQ Generator' );

		if ( is_wp_error( $api_response ) ) {
			wp_send_json_error( [ 'message' => $api_response->get_error_message() ] );
		}

		$generated_text = $api_response['candidates'][0]['content']['parts'][0]['text'] ?? '';
		$json_data      = smg_extract_json_from_response( $generated_text );

		if ( null === $json_data || ! isset( $json_data['faqs'] ) || ! is_array( $json_data['faqs'] ) || ! isset( $json_data['title'] ) || ! is_string( $json_data['title'] ) ) {
			wp_send_json_error( [ 'message' => __( 'The AI response was not in the expected FAQ format (missing title or faqs).', 'seo-magico' ) ] );
			return;
		}
		$ai_title = sanitize_text_field( $json_data['title'] );

		$sanitized_faqs = [];
		foreach ( $json_data['faqs'] as $faq ) {
			if ( ! empty( $faq['question'] ) && ! empty( $faq['answer'] ) ) {
				$sanitized_faqs[] = [
					'question' => sanitize_text_field( $faq['question'] ),
					'answer'   => sanitize_textarea_field( $faq['answer'] ),
				];
			}
		}

		if ( empty( $sanitized_faqs ) ) {
			wp_send_json_error( [ 'message' => __( 'Could not generate valid FAQs from the response.', 'seo-magico' ) ] );
			return;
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

		smg_increment_generation_count();

		wp_send_json_success(
			[
				'title'  => $ai_title,
				'faqs'   => $sanitized_faqs,
				'schema' => wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ),
			]
		);
	}

	/**
	 * AJAX handler to generate smart schema (Article, Recipe, etc.).
	 */
	public function generate_smart_schema() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) || ! smg_is_pro_version_active() ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission for this action.', 'seo-magico' ) ] );
		}

		$content     = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		$schema_type = isset( $_POST['schema_type'] ) ? sanitize_key( wp_unslash( $_POST['schema_type'] ) ) : 'auto';

		if ( empty( trim( $content ) ) ) {
			wp_send_json_error( [ 'message' => __( 'Content cannot be empty to generate a schema.', 'seo-magico' ) ] );
		}

		$result = smg_generate_schema_for_post_content( $content, $schema_type );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		// --- Normalización robusta de schema_data (string o array) ---
		if ( isset( $result['schema_data'] ) ) {
			$raw = $result['schema_data'];

			if ( is_string( $raw ) ) {
				$decoded = json_decode( $raw, true );
				if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) {
					$decoded               = smg_fix_person_schema( $decoded );
					$result['schema_data'] = wp_json_encode(
						$decoded,
						JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
					);
				}
			} elseif ( is_array( $raw ) ) {
				$result['schema_data'] = smg_fix_person_schema( $raw );
			}
		}

		smg_increment_generation_count();

		wp_send_json_success(
			[
				'detected_type' => isset( $result['detected_type'] ) ? $result['detected_type'] : 'unknown',
				'schema'        => is_string( $result['schema_data'] )
				? $result['schema_data']
				: wp_json_encode( $result['schema_data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			]
		);
	}


	/**
	 * AJAX handler to suggest a focus keyword.
	 */
	public function suggest_keyword() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission for this action.', 'seo-magico' ) ] );
		}

		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		if ( empty( trim( $content ) ) ) {
			wp_send_json_error( [ 'message' => __( 'Content cannot be empty.', 'seo-magico' ) ] );
		}

		$model = 'gemini-2.0-flash';

		$options  = get_option( 'smg_settings', [] );
		$language = $options['language'] ?? 'en';

		$content_summary = mb_substr( wp_strip_all_tags( $content ), 0, 4000 );

		$prompt = "Analyze the following text and determine the main topic. The text is in '{$language}', so all generated keywords MUST be in '{$language}'.
        Return a single valid JSON object with two keys:
        1. `primary_keyword`: The main target keyword (2-4 words).
        2. `secondary_keywords`: An array of 3-5 related LSI keywords, synonyms, or long-tail questions (e.g., \"what is...\", \"best...\", \"...biography\"). The examples MUST also be in '{$language}'.

        Text to analyze:
        `{$content_summary}`

        IMPORTANT: Your response must be ONLY the JSON object.";

		$payload = [
			'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
			'generationConfig' => [ 'response_mime_type' => 'application/json' ],
		];

		$api_response = smg_call_gemini_api( $model, $payload, 'Keyword Suggestion' );

		if ( is_wp_error( $api_response ) ) {
			wp_send_json_error( [ 'message' => $api_response->get_error_message() ] );
		}

		$generated_text = $api_response['candidates'][0]['content']['parts'][0]['text'] ?? '';
		$json_data      = smg_extract_json_from_response( $generated_text );

		if ( null === $json_data || ! isset( $json_data['primary_keyword'] ) || ! isset( $json_data['secondary_keywords'] ) ) {
			wp_send_json_error( [ 'message' => __( 'The AI could not determine a keyword set.', 'seo-magico' ) ] );
		}

		wp_send_json_success(
			[
				'primary_keyword'    => sanitize_text_field( $json_data['primary_keyword'] ),
				'secondary_keywords' => array_map( 'sanitize_text_field', $json_data['secondary_keywords'] ),
			]
		);
	}


	/**
	 * Sobrescribe/inyecta metatags OG/Twitter de AIOSEO con imagen personalizada del plugin (_smg_og_image_id).
	 */
	public function override_aioseo_og_image( $tags ) {
		if ( is_admin() || ! is_singular() ) {
			return $tags;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return $tags;
		}
		$custom_id = (int) get_post_meta( $post_id, '_smg_og_image_id', true );
		if ( ! $custom_id ) {
			return $tags;
		}
		$img = wp_get_attachment_image_src( $custom_id, 'full' );
		if ( ! $img || empty( $img[0] ) ) {
			return $tags;
		}
		$url    = $img[0];
		$width  = isset( $img[1] ) ? (int) $img[1] : 0;
		$height = isset( $img[2] ) ? (int) $img[2] : 0;
		$mime   = get_post_mime_type( $custom_id );
		if ( ! $mime ) {
			$mime = 'image/jpeg'; }

		$replacement = [
			[
				'tag'   => 'meta',
				'attrs' => [
					'property' => 'og:image',
					'content'  => esc_url( $url ),
				],
			],
			[
				'tag'   => 'meta',
				'attrs' => [
					'property' => 'og:image:width',
					'content'  => $width ? (string) $width : null,
				],
			],
			[
				'tag'   => 'meta',
				'attrs' => [
					'property' => 'og:image:height',
					'content'  => $height ? (string) $height : null,
				],
			],
			[
				'tag'   => 'meta',
				'attrs' => [
					'property' => 'og:image:type',
					'content'  => esc_attr( $mime ),
				],
			],
			[
				'tag'   => 'meta',
				'attrs' => [
					'name'    => 'twitter:image',
					'content' => esc_url( $url ),
				],
			],
		];
		$replacement = array_values(
			array_filter(
				$replacement,
				function ( $t ) {
					return ! empty( $t['attrs']['content'] );
				}
			)
		);

		// Si AIOSEO pasa string HTML
		if ( is_string( $tags ) ) {
			$pattern = '/<meta[^>]+(?:property|name)=(["\'])(og:image(?::(?:width|height|type))?|twitter:image)\1[^>]*>\s*/i';
			$tags    = preg_replace( $pattern, '', $tags );
			$tags   .= "\n" . $this->smg_render_meta_tags_html( $replacement ) . "\n";
			return $tags;
		}

		// Si AIOSEO pasa array de tags
		if ( is_array( $tags ) ) {
			$keys_to_remove = [ 'og:image', 'og:image:width', 'og:image:height', 'og:image:type', 'twitter:image' ];
			$filtered       = array_filter(
				$tags,
				function ( $t ) use ( $keys_to_remove ) {
					if ( ! is_array( $t ) || empty( $t['attrs'] ) || ! is_array( $t['attrs'] ) ) {
						return true;
					}
					$key = '';
					if ( isset( $t['attrs']['property'] ) ) {
						$key = strtolower( (string) $t['attrs']['property'] );
					} elseif ( isset( $t['attrs']['name'] ) ) {
						$key = strtolower( (string) $t['attrs']['name'] );
					}
					return ! in_array( $key, $keys_to_remove, true );
				}
			);
			return array_merge( array_values( $filtered ), $replacement );
		}
		return $tags;
	}

	private function smg_render_meta_tags_html( array $arr ) : string {
		$out = [];
		foreach ( $arr as $t ) {
			$tag   = isset( $t['tag'] ) ? $t['tag'] : 'meta';
			$attrs = isset( $t['attrs'] ) && is_array( $t['attrs'] ) ? $t['attrs'] : [];
			$parts = [];
			foreach ( $attrs as $k => $v ) {
				if ( null === $v || '' === $v ) {
					continue; }
				$parts[] = sprintf( '%s="%s"', esc_attr( $k ), esc_attr( $v ) );
			}
			if ( ! empty( $parts ) ) {
				$out[] = sprintf( '<%s %s />', esc_attr( $tag ), implode( ' ', $parts ) );
			}
		}
		return implode( "\n", $out );
	}

}

new SMG_Ajax_Assistant_Handler();