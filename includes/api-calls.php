<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// =============================================================================
// COMMUNICATION FUNCTIONS WITH THE GOOGLE GEMINI API
// =============================================================================

function smg_test_gemini_api( $api_key ) {
	if ( empty( $api_key ) ) {
		return new WP_Error( 'api_key_missing', __( 'An API key was not provided for the test.', 'seo-magico' ) );
	}
	$start_time = microtime( true );
	$url        = 'https://generativelanguage.googleapis.com/v1beta/models?key=' . $api_key;
	$args       = [
		'method'  => 'GET',
		'timeout' => 15,
	];
	$response   = wp_remote_get( $url, $args );
	$end_time   = microtime( true );
	$latency    = round( ( $end_time - $start_time ) * 1000 );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$response_code = wp_remote_retrieve_response_code( $response );
	$body          = wp_remote_retrieve_body( $response );
	$data          = json_decode( $body, true );
	if ( 200 !== $response_code ) {
		$error_message = $data['error']['message'] ?? __( 'Unexpected API response.', 'seo-magico' );
		return new WP_Error( 'api_test_failed', $error_message, [ 'status_code' => $response_code ] );
	}
	return [
		'status'  => 'success',
		'latency' => $latency,
		'message' => __( 'Connection with the Gemini API was successful.', 'seo-magico' ),
	];
}

function smg_gemini_rate_limiter( $model ) {
	// Determine limit and transient name based on model
	$is_pro_model = ( strpos( $model, 'pro' ) !== false );

	// Use the 12 RPM limit for Flash
	$limit = $is_pro_model ? 2 : 12; // 2 RPM for Pro, 12 RPM for Flash

	$transient_name = $is_pro_model ? 'smg_gemini_rpm_pro_count' : 'smg_gemini_rpm_flash_count';
	$lock_key       = 'smg_gemini_lock_' . ( $is_pro_model ? 'pro' : 'flash' );

	$max_attempts           = 5;
	$wait_time_microseconds = 200000; // 0.2 seconds

	for ( $attempt = 0; $attempt < $max_attempts; $attempt++ ) {
		if ( add_option( $lock_key, time(), '', 'no' ) ) {
			$current_count = get_transient( $transient_name );
			$error         = null;

			if ( false === $current_count ) {
				set_transient( $transient_name, 1, 60 );
			} elseif ( $current_count >= $limit ) {
				$error = new WP_Error(
					'rate_limit_exceeded',
					sprintf(
						/* translators: 1: The RPM limit. 2: The AI model name. */
						__( 'Requests per minute limit (%1$d RPM) reached for model %2$s. Waiting to retry...', 'seo-magico' ),
						$limit,
						$model
					)
				);
			} else {
				set_transient( $transient_name, $current_count + 1, 60 );
			}

			delete_option( $lock_key );
			return $error ?: true;
		}
		usleep( $wait_time_microseconds );
	}

	return new WP_Error(
		'rate_limit_lock_timeout',
		sprintf(
			/* translators: %s: The AI model name. */
			__( 'Could not obtain a lock for %s model to check the rate limit. The system may be busy.', 'seo-magico' ),
			$model
		)
	);
}

function smg_extract_json_from_response( $text ) {
	$pattern = '/```json\s*([\s\S]*?)\s*```/';
	preg_match( $pattern, $text, $matches );
	if ( isset( $matches[1] ) ) {
		$json_string = $matches[1];
	} else {
		$start_pos = strpos( $text, '{' );
		$end_pos   = strrpos( $text, '}' );
		if ( false === $start_pos || false === $end_pos ) {
			return null;
		}
		$json_string = substr( $text, $start_pos, $end_pos - $start_pos + 1 );
	}
	return json_decode( $json_string, true );
}

function smg_call_gemini_api( $model, $payload, $context_for_logging = '' ) {
	$api_key = get_option( 'smg_gemini_api_key' );
	if ( empty( $api_key ) ) {
		return new WP_Error( 'api_credentials_missing', __( 'The Gemini API key is not configured.', 'seo-magico' ) );
	}

	$rate_check = smg_gemini_rate_limiter( $model );
	if ( is_wp_error( $rate_check ) ) {
		if ( 'rate_limit_exceeded' !== $rate_check->get_error_code() ) {
			smg_log_to_file( $rate_check->get_error_message(), 'Rate Limiter Error' );
		}
		return $rate_check;
	}

	$url  = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";
	$args = [
		'headers' => [ 'Content-Type' => 'application/json' ],
		'body'    => wp_json_encode( $payload ),
		'method'  => 'POST',
		'timeout' => 300,
	];

	$response = wp_remote_post( $url, $args );

	if ( is_wp_error( $response ) ) {
		smg_log_api_error( $response->get_error_message(), $context_for_logging );
		return $response;
	}

	$response_code = wp_remote_retrieve_response_code( $response );
	$body          = wp_remote_retrieve_body( $response );
	$response_data = json_decode( $body, true );

	if ( 200 === $response_code ) {
		if ( empty( $response_data['candidates'] ) ) {
			$finish_reason = $response_data['promptFeedback']['blockReason'] ?? 'NO_RESPONSE';
			/* translators: %s: The reason provided by the API. */
			$error_message = sprintf( __( 'The AI returned an empty or blocked response. (Reason: %s)', 'seo-magico' ), esc_html( $finish_reason ) );
			smg_log_api_error( $error_message, $context_for_logging );
			return new WP_Error( 'gemini_empty_response', $error_message );
		}

		$model_type              = strpos( $model, 'pro' ) !== false ? 'pro' : 'flash';
		$daily_count_option_name = "smg_{$model_type}_requests_today";

		try {
			$pacific_time     = new DateTime( 'now', new DateTimeZone( 'America/Los_Angeles' ) );
			$current_date_pdt = $pacific_time->format( 'Y-m-d' );
		} catch ( Exception $e ) {
			$current_date_pdt = gmdate( 'Y-m-d' );
		}

		$option_data = get_option( $daily_count_option_name, [] );
		$new_count   = 1;

		if ( is_array( $option_data ) && isset( $option_data['date'] ) && $option_data['date'] === $current_date_pdt ) {
			$new_count = ( isset( $option_data['count'] ) ? intval( $option_data['count'] ) : 0 ) + 1;
		}

		update_option( $daily_count_option_name, [
			'date'  => $current_date_pdt,
			'count' => $new_count,
		], 'no' );

		return $response_data;
	} else {
		/* translators: %d: The HTTP status code. */
		$error_message = $response_data['error']['message'] ?? sprintf( __( 'Client error (%d).', 'seo-magico' ), $response_code );
		smg_log_api_error( $error_message, $context_for_logging );
		return new WP_Error( 'gemini_client_error', $error_message );
	}
}

function smg_generate_metadata_for_post( $post_or_id ) {
	if ( is_object( $post_or_id ) ) {
		$post    = $post_or_id;
		$post_id = $post->ID ?? 0;
	} elseif ( is_numeric( $post_or_id ) ) {
		$post_id = $post_or_id;
		$post    = get_post( $post_id );
	} else {
		return new WP_Error( 'invalid_argument', 'Invalid argument passed.' );
	}
	if ( ! $post ) {
		return new WP_Error( 'invalid_post', 'Could not find the post.' );
	}

	$options    = get_option( 'smg_settings' );
	$language   = $options['language'] ?? 'en';
	$model      = $options['model_selection'] ?? 'gemini-2.5-flash';
	$site_topic = $options['site_topic'] ?? '';

	$content_for_analysis = $post->post_title . '. ' . strip_shortcodes( $post->post_content );
	$acf_content          = smg_get_acf_content_for_post( $post->ID );
	if ( ! empty( $acf_content ) ) {
		$content_for_analysis .= "\n\n" . $acf_content;
	}

	if ( empty( trim( $content_for_analysis ) ) ) {
		return new WP_Error( 'no_content', 'No content to analyze.' );
	}
	$content_summary     = mb_substr( wp_strip_all_tags( $content_for_analysis ), 0, 8000 );
	$site_context_prompt = ! empty( $site_topic ) ? "You are an expert copywriter for websites about '{$site_topic}'. " : 'You are an expert copywriter. ';
	$rules_text          = "Analyze text and return a JSON object with 9 keys. Rules: `post_title` (engaging H1, 6-10 words, use emotional/power words), `meta_title` (SEO-focused, 50-60 chars, keywords), `meta_description` (120-160 chars), `og_title` (60-70 chars), `og_description` (110-140 chars), `twitter_title` (max 70 chars), `twitter_description` (110-120 chars), `url_slug` (3-5 words), `suggested_tags` (array of 3-5 strings). Language: {$language}.";
	$base_prompt         = "{$site_context_prompt}\n\n{$rules_text}\n\nText to analyze: `{$content_summary}`\n\nIMPORTANT: Your entire response must be ONLY the JSON object.";

	$payload = [
		'contents'         => [ [ 'parts' => [ [ 'text' => $base_prompt ] ] ] ],
		'generationConfig' => [ 'response_mime_type' => 'application/json' ],
	];

	$response_data = smg_call_gemini_api( $model, $payload, "Post Metadata: {$post_id}" );
	if ( is_wp_error( $response_data ) ) {
		return $response_data;
	}
	$generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
	if ( empty( $generated_text ) ) {
		return new WP_Error( 'empty_response', 'AI returned empty response for metadata.' );
	}
	$json_data = smg_extract_json_from_response( $generated_text );
	if ( null === $json_data ) {
		return new WP_Error( 'api_json_error', 'AI response for metadata was not valid JSON.' );
	}
	$final_data = [
		'post_title'          => $json_data['post_title'] ?? $post->post_title,
		'meta_title'          => smg_clean_ai_label( $json_data['meta_title'] ?? '' ),
		'meta_description'    => smg_clean_ai_label( $json_data['meta_description'] ?? '' ),
		'og_title'            => smg_clean_ai_label( $json_data['og_title'] ?? '' ),
		'og_description'      => smg_clean_ai_label( $json_data['og_description'] ?? '' ),
		'twitter_title'       => smg_clean_ai_label( $json_data['twitter_title'] ?? '' ),
		'twitter_description' => smg_clean_ai_label( $json_data['twitter_description'] ?? '' ),
		'url_slug'            => sanitize_title( $json_data['url_slug'] ?? '' ),
		'suggested_tags'      => isset( $json_data['suggested_tags'] ) && is_array( $json_data['suggested_tags'] ) ? $json_data['suggested_tags'] : [],
	];
	if ( $post_id > 0 ) {
		smg_add_to_generation_log( $post_id, 'post_metadata', $final_data );
	}
	return $final_data;
}

function smg_improve_post_content( $post ) {
	$options      = get_option( 'smg_settings' );
	$language     = $options['language'] ?? 'en-US';
	$site_topic   = $options['site_topic'] ?? 'general topics';
	$model        = 'gemini-2.5-pro';
	$full_content = strip_shortcodes( $post->post_content );
	$prompt       = "You are an expert SEO copywriter for a website about '{$site_topic}'. Your tone is human and friendly. Return an improved version of the received HTML content in a JSON object with a single key: `improved_content`.
    STRICT RULES:
    1. CRITICAL: Do NOT delete, summarize, or remove any part of the original content, especially instructions, steps, lists, or technical details. The full original content must be present.
    2. Replace the introduction with a stronger, emotional, SEO-optimized version for Google Discover.
    3. Demonstrate expertise (E-E-A-T) using specific terminology.
    4. If a known character/topic is mentioned, add a new paragraph about their origin/curiosities.
    5. Replace the closing with a new, personalized, emotional paragraph with a CTA.
    6. Technical Details: Correct spelling/grammar, ensure descending heading order, use <strong>/<em> tags but NO inline CSS, language must be {$language}, and ensure words from the title '{$post->post_title}' are in the content.
    Original HTML Content: `{$full_content}`
    IMPORTANT: Your entire response must be ONLY the JSON object.";
	$payload      = [
		'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
		'generationConfig' => [ 'response_mime_type' => 'application/json' ],
	];
	$response_data = smg_call_gemini_api( $model, $payload, "Content Improvement: {$post->ID}" );
	if ( is_wp_error( $response_data ) ) {
		return $response_data;
	}
	$generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
	if ( empty( $generated_text ) ) {
		return new WP_Error( 'empty_response', 'AI returned empty response for content improvement.' );
	}
	$json_data = smg_extract_json_from_response( $generated_text );
	if ( null === $json_data || ! isset( $json_data['improved_content'] ) ) {
		return new WP_Error( 'api_json_error', 'AI response for content improvement was not valid JSON.' );
	}
	if ( isset( $post->ID ) && $post->ID > 0 ) {
		smg_add_to_generation_log( $post->ID, 'content_improvement', [ 'summary' => 'Content was rewritten.' ] );
	}
	return $json_data['improved_content'];
}

function smg_generate_metadata_for_image( $attachment_id ) {
	$options    = get_option( 'smg_settings' );
	$language   = $options['language'] ?? 'en';
	$model      = $options['model_selection'] ?? 'gemini-2.5-flash';
	$site_topic = $options['site_topic'] ?? '';

	$image_title = get_the_title( $attachment_id );
	$file_path   = get_attached_file( $attachment_id );
	$file_name   = pathinfo( $file_path, PATHINFO_FILENAME );

	$context_file_name_info = '';
	if ( ! empty( $file_name ) && function_exists( 'smg_is_human_readable' ) && smg_is_human_readable( $file_name ) ) {
		$context_file_name_info = " The original filename is '{$file_name}'. Use this as a strong hint for names or specific subjects found within the image.";
	}

	if ( ! $file_path || ! file_exists( $file_path ) ) {
		return new WP_Error( 'file_not_found', __( 'Image file not found.', 'seo-magico' ) );
	}

	$image_data = file_get_contents( $file_path );
	if ( empty( $image_data ) ) {
		return new WP_Error( 'empty_image_data', __( 'Could not read image data.', 'seo-magico' ) );
	}

	$mime_type = mime_content_type( $file_path );
	if ( ! $mime_type || strpos( $mime_type, 'image/' ) !== 0 ) {
		$extension = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
		$mime_map  = [
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'webp' => 'image/webp',
			'gif'  => 'image/gif',
		];
		$mime_type = $mime_map[ $extension ] ?? 'image/jpeg';
	}

	$max_payload_size = 3 * 1024 * 1024;
	if ( strlen( $image_data ) > $max_payload_size ) {
		$editor = wp_get_image_editor( $file_path );
		if ( ! is_wp_error( $editor ) ) {
			$editor->set_quality( 70 );
			$temp_filename = tempnam( get_temp_dir(), 'smg_img_' ) . '.' . pathinfo( $file_path, PATHINFO_EXTENSION );
			$saved         = $editor->save( $temp_filename );
			if ( ! is_wp_error( $saved ) && file_exists( $temp_filename ) ) {
				$resized_data = file_get_contents( $temp_filename );
				wp_delete_file( $temp_filename );
				if ( $resized_data && strlen( $resized_data ) < strlen( $image_data ) ) {
					$image_data = $resized_data;
				}
			}
		}
	}

	$base64_image = base64_encode( $image_data );
	unset( $image_data );

	$context = smg_get_image_context( $attachment_id );
	$context_prompt_part = '';
	if ( ! empty( $site_topic ) ) {
		$context_prompt_part .= " The website's main topic is '{$site_topic}'.";
	}
	if ( ! empty( $context['post_title'] ) ) {
		$context_prompt_part .= " The image is used in an article titled '{$context['post_title']}'.";
	}
	if ( ! empty( $context['seo_keywords'] ) ) {
		$context_prompt_part .= " The article's main keywords are '{$context['seo_keywords']}'. Use them as inspiration if relevant.";
	}

	if ( ! empty( $image_title ) && 'Imagen' !== $image_title && function_exists( 'smg_is_human_readable' ) && smg_is_human_readable( $image_title ) ) {
		$safe_image_title     = str_replace( "'", "\'", $image_title );
		$context_prompt_part .= " The current WordPress image title is '{$safe_image_title}'. Consider this as a primary hint for the image subject.";
	}

	if ( ! empty( $context_file_name_info ) ) {
		$context_prompt_part .= $context_file_name_info;
	}

	$prompt = "You are an expert in web accessibility (WCAG) and image SEO. Analyze the following image.{$context_prompt_part} Your goal is to generate a valid JSON object with 4 keys: 'title', 'alt_text', 'caption', and 'description'.
    Rules for values:
    - title: A concise, descriptive title for the image file itself. Base it primarily on the visual content. If existing readable WordPress title or filename provide specific names or subjects, strongly consider them. Do not use generic or random strings from filename/title if they are not descriptive.
    - alt_text: Describe the image content accurately for visually impaired users. Be specific. If it's a person, name them if known from context (readable WordPress title, original filename).
    - caption: (Required if possible) A brief caption suitable for display below the image. Add context, credit, or a relevant detail if possible. If you genuinely cannot generate a suitable caption, then leave it empty \"\".
    - description: A more detailed description, perhaps explaining the image's relevance or providing more detail than the alt text. Can be empty \"\".
    The final language for all values must be '{$language}'.\n\nIMPORTANT: Your entire response must be ONLY the JSON object, without explanations or markdown formatting.";

	$payload = [
		'contents'         => [
			[
				'parts' => [
					[ 'text' => $prompt ],
					[
						'inline_data' => [
							'mime_type' => $mime_type,
							'data'      => $base64_image,
						],
					],
				],
			],
		],
		'generationConfig' => [ 'response_mime_type' => 'application/json' ],
	];
	unset( $base64_image );

	$response_data = smg_call_gemini_api( $model, $payload, "Attachment ID: {$attachment_id}" );

	if ( is_wp_error( $response_data ) ) {
		return $response_data;
	}

	$generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
	if ( empty( $generated_text ) ) {
		return new WP_Error( 'empty_response', __( 'The AI returned an empty response.', 'seo-magico' ) );
	}

	$json_data = smg_extract_json_from_response( $generated_text );
	if ( null === $json_data ) {
		return new WP_Error( 'api_json_error', __( 'The AI response was not valid JSON.', 'seo-magico' ) );
	}

	$final_title = $json_data['title'] ?? '';

	if ( empty( trim( $final_title ) ) || ( function_exists( 'smg_is_human_readable' ) && ! smg_is_human_readable( $final_title ) ) ) {
		if ( ! empty( trim( $image_title ) ) && function_exists( 'smg_is_human_readable' ) && smg_is_human_readable( $image_title ) ) {
			$final_title = $image_title;
		} elseif ( ! empty( trim( $file_name ) ) && function_exists( 'smg_is_human_readable' ) && smg_is_human_readable( $file_name ) ) {
			$final_title = str_replace( [ '-', '_' ], ' ', $file_name );
			$final_title = ucwords( $final_title );
		} else {
			$final_title = ( $json_data['alt_text'] ?? __( 'Image', 'seo-magico' ) ) . ' ' . $attachment_id;
		}
	}
	$final_title = mb_strimwidth( trim( $final_title ), 0, 100, '...' );

	$final_caption = $json_data['caption'] ?? '';
	if ( empty( trim( $final_caption ) ) && ! empty( trim( $final_title ) ) ) {
		$final_caption = $final_title;
	}

	$final_data = [
		'title'       => $final_title,
		'alt_text'    => $json_data['alt_text'] ?? '',
		'caption'     => $final_caption,
		'description' => $json_data['description'] ?? '',
	];

	smg_add_to_generation_log( $attachment_id, 'image', $final_data );
	return $final_data;
}

function smg_generate_faq_for_post_content( $post_content ) {
	if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
		return new WP_Error( 'pro_only', __( 'This feature requires the PRO version.', 'seo-magico' ) );
	}

	$options    = get_option( 'smg_settings' );
	$language   = $options['language'] ?? 'en-US';
	$model      = 'gemini-2.5-pro';
	if ( empty( trim( $post_content ) ) ) {
		return new WP_Error( 'no_content', __( 'No content provided to generate FAQs.', 'seo-magico' ) );
	}
	$content_summary = mb_substr( wp_strip_all_tags( $post_content ), 0, 8000 );
	$prompt          = "You are a helpful content assistant. Analyze the following text and generate between 3 to 5 relevant frequently asked questions (FAQs) with concise answers. Return a valid JSON object with a single key 'faqs'. The value of 'faqs' should be an array of objects, where each object has two keys: 'question' and 'answer'. The language for all questions and answers must be '{$language}'.\n\nText to analyze:\n`{$content_summary}`\n\nIMPORTANT: Your entire response must be ONLY the JSON object, starting with { and ending with }.";
	$payload         = [
		'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
		'generationConfig' => [ 'response_mime_type' => 'application/json' ],
	];
	$response_data   = smg_call_gemini_api( $model, $payload, 'FAQ Generation' );
	if ( is_wp_error( $response_data ) ) {
		return $response_data;
	}
	$generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
	if ( empty( $generated_text ) ) {
		return new WP_Error( 'empty_response', __( 'The AI returned an empty response for FAQs.', 'seo-magico' ) );
	}
	$json_data = smg_extract_json_from_response( $generated_text );
	if ( null === $json_data || ! isset( $json_data['faqs'] ) || ! is_array( $json_data['faqs'] ) ) {
		return new WP_Error( 'api_json_error', __( 'The AI response for FAQs was not valid JSON.', 'seo-magico' ) );
	}
	return $json_data['faqs'];
}

function smg_log_api_error( $error_message, $context = '' ) {
	$errors = get_transient( 'smg_api_errors' );
	if ( ! is_array( $errors ) ) {
		$errors = [];
	}
	array_unshift( $errors, [
		'message' => $error_message,
		'context' => $context,
		'time'    => current_time( 'mysql' ),
	] );
	$errors = array_slice( $errors, 0, 10 );
	set_transient( 'smg_api_errors', $errors, DAY_IN_SECONDS );
}


/**
 * Asks the AI to identify key phrases in the content suitable for internal linking.
 *
 * @param string $content The post content to analyze.
 * @return array|WP_Error An array of phrases on success, or a WP_Error on failure.
 */
function smg_get_internal_link_opportunities( $content ) {
	if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
		return new WP_Error( 'pro_only', __( 'This feature requires the PRO version.', 'seo-magico' ) );
	}

	$model           = 'gemini-2.5-pro';
	$allowed_tags    = '<strong><em><b><i><span>';
	$content_summary = strip_tags( $content, $allowed_tags );
	$content_summary = mb_substr( $content_summary, 0, 8000 );

	$prompt = "You are an SEO expert. Analyze the following text and identify 3 to 5 key phrases or concepts that are excellent opportunities for creating internal links to other relevant articles.
    Return a valid JSON object with a single key: `phrases`. The value of `phrases` should be an array of strings.

    Text to analyze:
    `{$content_summary}`

    IMPORTANT: Your entire response must be ONLY the JSON object.";

	$payload = [
		'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
		'generationConfig' => [ 'response_mime_type' => 'application/json' ],
	];

	$response_data = smg_call_gemini_api( $model, $payload, 'Internal Link Opportunities' );
	if ( is_wp_error( $response_data ) ) {
		return $response_data;
	}

	$generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
	if ( empty( $generated_text ) ) {
		return new WP_Error( 'empty_response', __( 'The AI returned an empty response for link opportunities.', 'seo-magico' ) );
	}

	$json_data = smg_extract_json_from_response( $generated_text );
	if ( null === $json_data || ! isset( $json_data['phrases'] ) || ! is_array( $json_data['phrases'] ) ) {
		return new WP_Error( 'api_json_error', __( 'The AI response for link opportunities was not valid JSON.', 'seo-magico' ) );
	}

	return $json_data['phrases'];
}


function smg_extract_linkable_terms_from_content( $content ) {
	if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
		return new WP_Error( 'pro_only', __( 'This feature requires the PRO version.', 'seo-magico' ) );
	}

	$model           = 'gemini-2.5-pro';
	$content_summary = mb_substr( wp_strip_all_tags( $content ), 0, 8000 );

	$options    = get_option( 'smg_settings' );
	$language   = $options['language'] ?? 'es';
	$site_topic = ! empty( $options['site_topic'] ) ? $options['site_topic'] : 'general topics';

	// Global Prompt
	$prompt = "You are a world-class SEO expert and digital librarian, specializing in E-E-A-T. Analyze the following text in '{$language}', from a website about '{$site_topic}'.

    Your task is to identify link opportunities and return a valid JSON object with two keys:
    1.  `internal_terms`: An array of 5-7 specific, high-value named entities and technical terms (1-4 words) from the text, suitable for **internal links**.
    2.  `external_suggestions`: An array of 1 or 2 objects for **external links**. For each object, provide:
        - `anchor`: The exact, most relevant phrase from the text that should be linked.
        - `search_query`: A highly specific Google search query designed to find the single most authoritative and definitive source (the \"E-A-T\" source) for the anchor.

    **CRITICAL INSTRUCTIONS for `search_query` generation:**
    a. First, identify if the `anchor` is an ENTITY (a specific person, organization, place, brand) or a CONCEPT (a general idea, topic, term).
    b. Generate the search query following this strict order of priority to find the *best E-A-T source*:
        1.  **Official Social Media:** If the anchor is a PERSON (public figure, author, chef, actor), your FIRST priority is to find their *most relevant* OFFICIAL social media profile (e.g., Instagram, X, LinkedIn, etc.). Generate queries like `\"[anchor] official instagram\"` or `\"[anchor] cuenta oficial X\"`.
        2.  **Official Website:** If it's an ENTITY (person, organization, brand) and social media isn't primary, your NEXT priority is to find its official website. Generate queries like `\"[anchor] sitio web oficial\"` or `\"[anchor] official site\"`.
        3.  **Authoritative Database / Source:** If it's a CONCEPT (like 'SEO', 'cocina molecular') or an ENTITY without an official site (like a movie or historical event), search for the most authoritative *general* database (like Wikipedia) OR a *topic-specific* database relevant to the site's topic `{$site_topic}`. E.g., `\"qué es [anchor] wikipedia\"` or `\"[anchor] IMDB\"` (if site_topic is movies) or `\"[anchor] WebMD\"` (if site_topic is health).
    c. **AVOID:** Do NOT generate queries that point to general blogs, fan sites, or news articles, *unless* it's a very specific, high-authority news source for a recent event.
    d. The query must be contextualized using the site's main topic ('{$site_topic}').

    Strict Rules:
    - The language for the search queries must be '{$language}'.
    - Do not suggest generic phrases.

    Text to analyze:
    `{$content_summary}`

    IMPORTANT: Your response must be ONLY the JSON object.";

	$payload = [
		'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
		'generationConfig' => [ 'response_mime_type' => 'application/json' ],
	];

	$response_data = smg_call_gemini_api( $model, $payload, 'Extract Linkable Terms' );

	if ( is_wp_error( $response_data ) ) {
		return $response_data;
	}

	$generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
	$json_data      = smg_extract_json_from_response( $generated_text );

	if ( null === $json_data || ( ! isset( $json_data['internal_terms'] ) && ! isset( $json_data['external_suggestions'] ) ) ) {
		return new WP_Error( 'api_json_error', __( 'The AI could not extract valid terms with the new structure.', 'seo-magico' ) );
	}

	$internal = isset( $json_data['internal_terms'] ) && is_array( $json_data['internal_terms'] ) ? array_unique( $json_data['internal_terms'] ) : [];
	$external = isset( $json_data['external_suggestions'] ) && is_array( $json_data['external_suggestions'] ) ? $json_data['external_suggestions'] : [];

	return [
		'internal' => $internal,
		'external' => $external,
	];
}



function smg_find_external_link_for_topic( $topic ) {
	$options   = get_option( 'smg_settings' );
	$api_key   = $options['google_search_api_key'] ?? '';
	$engine_id = $options['google_search_engine_id'] ?? '';

	if ( empty( $api_key ) || empty( $engine_id ) ) {
		return new WP_Error( 'api_config_missing', 'Google Search API Key or Engine ID is not configured.' );
	}

	$url = add_query_arg( [
		'key' => $api_key,
		'cx'  => $engine_id,
		'q'   => $topic,
		'num' => 1,
	], 'https://www.googleapis.com/customsearch/v1' );

	$response = wp_remote_get( $url, [ 'timeout' => 20 ] );

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$response_code = wp_remote_retrieve_response_code( $response );
	$raw_body      = wp_remote_retrieve_body( $response );
	$data          = json_decode( $raw_body, true );

	if ( 200 === $response_code && isset( $data['items'] ) && ! empty( $data['items'][0]['link'] ) ) {
		return [
			'link'  => esc_url_raw( $data['items'][0]['link'] ),
			'title' => sanitize_text_field( $data['items'][0]['title'] ),
		];
	}

	if ( isset( $data['error'] ) ) {
		return new WP_Error( 'google_search_error', $data['error']['message'] ?? 'Unknown Google Search API error' );
	}

	if ( 200 !== $response_code ) {
		 return new WP_Error( 'google_search_http_error', 'API returned status code ' . $response_code );
	}

	return null;
}



/**
 * Uses AI to find the most semantically relevant target post from a list of candidates.
 *
 * @param string $anchor_phrase The suggested anchor phrase.
 * @param string $source_content_summary A summary of the original post for context.
 * @param array  $candidate_posts An array of candidate posts, each with 'id' and 'title'.
 * @return int The ID of the best matching post, or 0 if none are suitable.
 */
function smg_find_best_internal_link_target_with_ai( $anchor_phrase, $source_content_summary, $candidate_posts ) {
	if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() || empty( $candidate_posts ) ) {
		return 0;
	}

	$model = 'gemini-2.5-pro';

	$candidate_list_text = '';
	foreach ( $candidate_posts as $candidate ) {
		$candidate_list_text .= 'ID: ' . $candidate['id'] . ', Title: ' . $candidate['title'] . "\n";
	}

	$prompt = "You are an SEO and website architecture expert, specializing in creating a coherent internal linking network. Your task is to act as a relevance judge.

    Context:
    - The anchor phrase to be linked is: \"{$anchor_phrase}\"
    - This phrase comes from an article whose content is about: \"{$source_content_summary}...\"

    Task:
    From the following list of candidate articles, choose the ONE that is the most relevant and logically connected destination for the anchor phrase, considering the context of the original article. For example, if the phrase is 'magic ring' and the original article is about crochet, a candidate about 'crochet techniques' is perfect, while one about 'Harry Potter' is incorrect.

    Candidates:
    {$candidate_list_text}

    Respond with a valid JSON object with a single key: `best_match_id`. The value should be the ID number of the best candidate. If NONE of the candidates are semantically relevant, the value should be 0.

    IMPORTANT: Your response must be ONLY the JSON object.";

	$payload = [
		'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
		'generationConfig' => [ 'response_mime_type' => 'application/json' ],
	];

	$response_data = smg_call_gemini_api( $model, $payload, 'Find Best Link Target' );

	if ( is_wp_error( $response_data ) ) {
		return 0;
	}

	$generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
	$json_data      = smg_extract_json_from_response( $generated_text );

	if ( null === $json_data || ! isset( $json_data['best_match_id'] ) ) {
		return 0;
	}

	return intval( $json_data['best_match_id'] );
}

/**
 * Asks the AI to analyze content, detect its type, and generate the appropriate Schema.org markup.
 *
 * @param string $post_content The full content of the post to analyze.
 * @param string $requested_type The specific schema type to generate, or 'auto' to detect.
 * @return array|WP_Error An array containing the schema on success, or a WP_Error on failure.
 */
function smg_generate_schema_for_post_content( $post_content, $requested_type = 'auto' ) {
	if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
		return new WP_Error( 'pro_only', __( 'This feature requires the PRO version.', 'seo-magico' ) );
	}

	$options  = get_option( 'smg_settings' );
	$language = $options['language'] ?? 'en-US';
	$model    = 'gemini-2.5-pro';

	if ( empty( trim( $post_content ) ) ) {
		return new WP_Error( 'no_content', __( 'No content provided to generate a schema.', 'seo-magico' ) );
	}

	$content_summary = mb_substr( wp_strip_all_tags( $post_content ), 0, 8000 );

	$prompt_task = '';
	if ( 'auto' === $requested_type ) {
		$prompt_task = "1. **Detect Content Type:** First, determine the most appropriate Schema.org type for this content. Supported types are: `Article`, `Recipe`, `Person` (for biographies), and `FAQPage`. If none of these fit well, default to `Article`.
    2. **Generate Schema:** Based on the detected type, generate the corresponding JSON-LD Schema.org object.";
	} else {
		$type        = sanitize_key( $requested_type );
		$prompt_task = "1. **Generate Schema:** Generate a `{$type}` Schema.org JSON-LD object based on the provided text.
    2. **Detect Content Type:** Set the `detected_type` key in your response to `{$type}`.";
	}

	$recipe_rules = '';
	if ( 'auto' === $requested_type || 'Recipe' === $requested_type ) {
		$recipe_rules = "
    **CRITICAL RULE FOR `Recipe`:**
    - If generating a `Recipe` schema, you MUST use the `skill` property (e.g., `\"skill\": \"Beginner\"`) to define difficulty.
    - DO NOT use `suitableForSkill`.";
	}

	$prompt = "You are an SEO expert specializing in Schema.org markup. Your task is to analyze the following text and perform two steps:
    {$prompt_task}

    **CRITICAL RULES:**
    1. If a property can have multiple values, always return a JSON array `[...]` under a single property key.
    2. For `Person`, DO NOT use `knownFor`. Use `subjectOf` (array of CreativeWork like `TVSeries` or `Movie`). If the work title is given as plain text, wrap it as a `CreativeWork` with a `name`.
    3. Do not put `@language` inside the `Person` object.
    4. CRITICAL: DO NOT use the `award` property.
    5. CRITICAL: For works (`subjectOf`), do NOT use specific types like `MusicVideo`. Use the generic type `CreativeWork` instead.
    {$recipe_rules}

    Return a single, valid JSON object with two top-level keys:
    - `detected_type`: A string with the name of the schema type you identified (e.g., \"Recipe\").
    - `schema_data`: The complete JSON-LD schema object.

    The language for all generated text within the schema must be '{$language}'.

    Text to analyze:
    `{$content_summary}`

    IMPORTANT: Your entire response must be ONLY the JSON object, starting with { and ending with }. Do not include explanations or markdown formatting.";

	$payload = [
		'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
		'generationConfig' => [ 'response_mime_type' => 'application/json' ],
	];

	$response_data = smg_call_gemini_api( $model, $payload, 'Smart Schema Generation' );
	if ( is_wp_error( $response_data ) ) {
		return $response_data;
	}

	$generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
	if ( empty( $generated_text ) ) {
		return new WP_Error( 'empty_response', __( 'The AI returned an empty response for the schema.', 'seo-magico' ) );
	}

	$json_data = smg_extract_json_from_response( $generated_text );
	if ( null === $json_data || ! isset( $json_data['detected_type'] ) || ! isset( $json_data['schema_data'] ) ) {
		return new WP_Error( 'api_json_error', __( 'The AI response for the schema was not valid JSON or was incomplete.', 'seo-magico' ) );
	}

	return $json_data;
}

/**
 * Calls the Google PageSpeed Insights API to analyze a URL.
 *
 * @param string $url_to_analyze The URL to analyze (usually the site's homepage).
 * @param string $strategy 'desktop' or 'mobile'.
 * @return array|WP_Error An array with key metrics on success, or WP_Error on failure.
 */
function smg_get_pagespeed_insights( $url_to_analyze, $strategy = 'desktop' ) {
	$options = get_option( 'smg_settings' );
	$api_key = $options['google_search_api_key'] ?? '';

	$probe = wp_remote_get( 'https://www.googleapis.com/generate_204', [ 'timeout' => 10 ] );
	if ( is_wp_error( $probe ) ) {
		return new WP_Error( 'connectivity_probe_failed', 'Outbound connectivity blocked: ' . $probe->get_error_message() );
	}

	if ( empty( $api_key ) ) {
		return new WP_Error( 'api_key_missing', 'Google API Key is missing from settings.' );
	}
	if ( ! in_array( $strategy, [ 'desktop', 'mobile' ], true ) ) {
		$strategy = 'desktop';
	}

	$base = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';
	// Do NOT use urlencode on 'url'; add_query_arg already encodes.
	$api_url = add_query_arg( [
		'url'      => $url_to_analyze,
		'strategy' => $strategy,
		'key'      => $api_key,
	], $base );

	// Valid categories (lowercase, hyphenated)
	foreach ( [ 'performance', 'seo', 'accessibility', 'best-practices' ] as $cat ) {
		$api_url .= '&category=' . rawurlencode( $cat );
	}

	// Register hook to force IPv4 ONLY for this request
	add_action( 'http_api_curl', 'smg__force_ipv4_for_googleapis', 10, 3 );

	$args = [
		'timeout'     => 60,
		'redirection' => 3,
		'httpversion' => '1.1',
		'sslverify'   => true,
		'headers'     => [ 'Accept' => 'application/json' ],
	];

	$attempts     = 0;
	$max_attempts = 3;
	$response     = null;
	while ( $attempts < $max_attempts ) {
		$attempts++;
		$response = wp_remote_get( $api_url, $args );

		if ( ! is_wp_error( $response ) ) {
			break;
		}
		$msg = $response->get_error_message();
		if ( strpos( $msg, 'cURL error 28' ) !== false || strpos( strtolower( $msg ), 'timed out' ) !== false ) {
			// small backoff: 300ms, 600ms
			usleep( 300000 * $attempts );
			continue;
		} else {
			break;
		}
	}

	// Remove hook after this request
	remove_action( 'http_api_curl', 'smg__force_ipv4_for_googleapis', 10 );
	if ( is_wp_error( $response ) ) {
		// Return the exact cURL/DNS/SSL message
		return new WP_Error( 'pagespeed_http_error', 'Connection failed: ' . $response->get_error_message() );
	}

	$code = wp_remote_retrieve_response_code( $response );
	$body = wp_remote_retrieve_body( $response );

	if ( 200 !== $code ) {
		return new WP_Error( 'pagespeed_bad_status', 'HTTP ' . $code . ' – ' . substr( $body, 0, 400 ) );
	}

	$data = json_decode( $body, true );
	if ( ! is_array( $data ) || empty( $data['lighthouseResult']['categories'] ) ) {
		return new WP_Error( 'pagespeed_invalid_json', 'Invalid PSI response.' );
	}

	$cats = $data['lighthouseResult']['categories'];
	return [
		'scores'   => [
			'PERFORMANCE'    => isset( $cats['performance']['score'] ) ? round( $cats['performance']['score'] * 100 ) : null,
			'SEO'            => isset( $cats['seo']['score'] ) ? round( $cats['seo']['score'] * 100 ) : null,
			'ACCESSIBILITY'  => isset( $cats['accessibility']['score'] ) ? round( $cats['accessibility']['score'] * 100 ) : null,
			'BEST_PRACTICES' => isset( $cats['best-practices']['score'] ) ? round( $cats['best-practices']['score'] * 100 ) : null,
		],
		'raw_json' => $data,
	];
}

if ( ! function_exists( 'smg_fallback_external_link' ) ) {
	function smg_fallback_external_link( $anchor, $search_query ) {
		// Normalize anchor without quotes
		$clean = trim( $anchor, "\"' \t\n\r\0\x0B" );

		// Case 1: Netflix (official site)
		if ( stripos( $clean, 'Netflix' ) !== false ) {
			return [
				'link'  => 'https://www.netflix.com/',
				'title' => 'Netflix (official site)',
			];
		}

		// Case 2: Official page on Netflix (search within Netflix)
		if ( stripos( $search_query, 'página oficial en Netflix' ) !== false ) {
			$q = rawurlencode( $clean );
			return [
				'link'  => "https://www.netflix.com/search?q={$q}",
				'title' => "Search on Netflix: {$clean}",
			];
		}

		// Case 3 (last resort): Wikipedia in Spanish
		if ( preg_match( '/^[\p{L}0-9 .,\-"\']+$/u', $clean ) ) {
			$q = rawurlencode( $clean );
			return [
				'link'  => "https://es.wikipedia.org/wiki/{$q}",
				'title' => "{$clean} — Wikipedia",
			];
		}

		// No fallback applicable
		return null;
	}
}



/**
 * Force IPv4 for googleapis PageSpeed calls only (avoids flaky IPv6 routes).
 */
if ( ! function_exists( 'smg__force_ipv4_for_googleapis' ) ) {
	function smg__force_ipv4_for_googleapis( $handle, $r, $url ) {
		if ( strpos( $url, 'googleapis.com/pagespeedonline' ) !== false ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
			if ( defined( 'CURLOPT_IPRESOLVE' ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
				curl_setopt( $handle, CURLOPT_IPRESOLVE, 1 ); // CURL_IPRESOLVE_V4
			}
		}
	}
}