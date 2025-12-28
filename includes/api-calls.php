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
        return new WP_Error(
            'missing_api_key',
            __( 'Gemini API key is not configured. Please go to SEO Magic → Settings and add your key.', 'seo-magico' )
        );
    }

    // Compat: si algún ajuste viejo sigue usando 2.0-flash, redirigimos a 2.5-flash.
    if ( 'gemini-2.0-flash' === $model ) {
        $model = 'gemini-2.5-flash';
    }

    $url      = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";
    $args     = array(
        'headers' => array(
            'Content-Type' => 'application/json; charset=utf-8',
        ),
        'body'    => wp_json_encode( $payload ),
        'timeout' => 90,
    );
    $response = wp_remote_post( $url, $args );

    if ( is_wp_error( $response ) ) {
        smg_log_api_error( $response->get_error_message(), $context_for_logging );
        return new WP_Error(
            'gemini_http_error',
            __( 'Error connecting to Gemini API. Please check your API key and server configuration.', 'seo-magico' )
        );
    }

    $response_code = wp_remote_retrieve_response_code( $response );
    $body          = wp_remote_retrieve_body( $response );
    $response_data = json_decode( $body, true );

    if ( 200 === $response_code ) {
        // Guardar conteo local de uso (para el widget de escritorio).
        smg_update_local_quota_counters( $model );
        return $response_data;
    }

    // --- NUEVO: manejar 429 / RESOURCE_EXHAUSTED como cuota agotada ---
    $error_status  = isset( $response_data['error']['status'] ) ? $response_data['error']['status'] : '';
    $raw_message   = isset( $response_data['error']['message'] ) ? $response_data['error']['message'] : '';

    if ( 429 === $response_code || 'RESOURCE_EXHAUSTED' === $error_status ) {
        $friendly_message = __(
            'Your daily free Gemini API quota appears to be exhausted for the current model. Please wait until the quota resets or enable billing in your Google Cloud project before sending more requests.',
            'seo-magico'
        );

        smg_log_api_error(
            'Gemini quota exhausted: ' . ( $raw_message ? $raw_message : $friendly_message ),
            $context_for_logging
        );

        return new WP_Error( 'gemini_quota_exceeded', $friendly_message );
    }
    // --- FIN BLOQUE NUEVO ---

    /* translators: %d: The HTTP status code. */
    $generic_message = sprintf( __( 'Gemini API error (%d).', 'seo-magico' ), $response_code );
    $final_message   = $raw_message ? $raw_message : $generic_message;

    smg_log_api_error( $final_message, $context_for_logging );

    return new WP_Error( 'gemini_client_error', $final_message );
}


function smg_generate_metadata_for_post( $post_or_id ) {
	// 1. Obtener Post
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

	// 2. Preparar Datos (Sin Prompt)
	$options    = get_option( 'smg_settings' );
	$language   = $options['language'] ?? 'en';
	$model      = $options['model_selection'] ?? 'gemini-1.5-flash'; // Tu default corregido
	$site_topic = $options['site_topic'] ?? '';

	$content_for_analysis = $post->post_title . '. ' . strip_shortcodes( $post->post_content );
	$acf_content          = smg_get_acf_content_for_post( $post->ID );
	if ( ! empty( $acf_content ) ) {
		$content_for_analysis .= "\n\n" . $acf_content;
	}

	if ( empty( trim( $content_for_analysis ) ) ) {
		return new WP_Error( 'no_content', 'No content to analyze.' );
	}

	// 3. Empaquetar para el Proxy
	$proxy_data = [
		'content'    => $content_for_analysis,
		'language'   => $language,
		'site_topic' => $site_topic,
	];

	// 4. Llamada al Proxy Modular (post_metadata)
	$json_data = smg_call_ai_proxy( 'post_metadata', $proxy_data, $model );

	if ( is_wp_error( $json_data ) ) {
		return $json_data;
	}

	// 5. Procesar Respuesta
	$final_data = [
		'post_title'          => sanitize_text_field( $json_data['post_title'] ?? $post->post_title ),
		'meta_title'          => smg_clean_ai_label( $json_data['meta_title'] ?? '' ),
		'meta_description'    => smg_clean_ai_label( $json_data['meta_description'] ?? '' ),
		'og_title'            => smg_clean_ai_label( $json_data['og_title'] ?? '' ),
		'og_description'      => smg_clean_ai_label( $json_data['og_description'] ?? '' ),
		'twitter_title'       => smg_clean_ai_label( $json_data['twitter_title'] ?? '' ),
		'twitter_description' => smg_clean_ai_label( $json_data['twitter_description'] ?? '' ),
		'url_slug'            => sanitize_title( $json_data['url_slug'] ?? '' ),
		'suggested_tags'      => isset( $json_data['suggested_tags'] ) && is_array( $json_data['suggested_tags'] ) ? array_map('sanitize_text_field', $json_data['suggested_tags']) : [],
	];

	if ( $post_id > 0 ) {
		smg_add_to_generation_log( $post_id, 'post_metadata', $final_data );
	}

	return $final_data;
}



function smg_generate_metadata_for_image( $attachment_id ) {
	$options    = get_option( 'smg_settings' );
	$language   = $options['language'] ?? 'en';
    // Aquí el plugin lee TU configuración (2.5 o la que sea) y se la pasa a la variable $model
	$model      = $options['model_selection'] ?? 'gemini-1.5-flash'; 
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
		$mime_map  = [ 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' ];
		$mime_type = $mime_map[ $extension ] ?? 'image/jpeg';
	}

	// Redimensionar si es muy grande (>3MB) para que viaje rápido al proxy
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

	// DATOS PARA EL PROXY (Sin prompt)
	$proxy_data = [
		'image_data'   => $base64_image,
		'mime_type'    => $mime_type,
		'context_text' => $context_prompt_part,
		'language'     => $language,
	];

	// Llamada al Proxy Modular usando el modelo seleccionado ($model)
	$json_data = smg_call_ai_proxy( 'image_metadata', $proxy_data, $model );

	unset( $base64_image );

	if ( is_wp_error( $json_data ) ) {
		return $json_data;
	}

	// Procesar respuesta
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


function smg_generate_schema_for_post_content( $post_content, $requested_type = 'auto' ) {
	if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
		return new WP_Error( 'pro_only', __( 'This feature requires the PRO version.', 'seo-magico' ) );
	}

	$options  = get_option( 'smg_settings' );
    // Usamos el modelo configurado por el usuario
	$model    = $options['model_selection'] ?? 'gemini-1.5-flash';

	if ( empty( trim( $post_content ) ) ) {
		return new WP_Error( 'no_content', __( 'No content provided.', 'seo-magico' ) );
	}

	// 1. Preparar datos para el Proxy (SIN PROMPT)
	$proxy_data = [
		'content_body' => $post_content, 
		'schema_type'  => $requested_type,
		'language'     => $options['language'] ?? 'en',
	];

	// 2. Llamar al Proxy (Tarea: schema_gen)
	$json_data = smg_call_ai_proxy( 'schema_gen', $proxy_data, $model );

	if ( is_wp_error( $json_data ) ) {
		return $json_data;
	}

	// 3. Devolver resultado limpio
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

/**
 * GOOGLE CLOUD PROXY URLS
 */
define( 'SMG_PROXY_URL_METADATA',  'https://smg-proxy-metadata-446789924120.us-central1.run.app' );
define( 'SMG_PROXY_URL_MEDIA',     'https://smg-proxy-media-446789924120.us-central1.run.app' );
define( 'SMG_PROXY_URL_WOO',       'https://smg-proxy-woo-446789924120.us-central1.run.app' );
define( 'SMG_PROXY_URL_ASSISTANT', 'https://smg-proxy-assistant-446789924120.us-central1.run.app' );
define( 'SMG_PROXY_URL_SCHEMA',    'https://smg-proxy-schema-446789924120.us-central1.run.app' );
define( 'SMG_PROXY_URL_LINKING',   'https://smg-proxy-linking-446789924120.us-central1.run.app' );
define( 'SMG_PROXY_URL_AUDIT',     'https://smg-proxy-audit-446789924120.us-central1.run.app' );

/**
 * Main function to call the AI Proxy.
 */
function smg_call_ai_proxy( $task_type, $input_data, $model_override = '' ) {
    
    // 1. GET API KEY
    $api_key = get_option( 'smg_gemini_api_key' );

    if ( empty( $api_key ) ) {
        $options = get_option( 'smg_settings' );
        if ( is_array( $options ) && ! empty( $options['smg_gemini_api_key'] ) ) {
            $api_key = $options['smg_gemini_api_key'];
        } elseif ( is_array( $options ) && ! empty( $options['google_api_key'] ) ) {
            $api_key = $options['google_api_key'];
        }
    }

    $api_key = trim( (string) $api_key );

    if ( empty( $api_key ) ) {
        return new WP_Error( 'missing_api_key', __( 'Error: Google Gemini API Key is missing in settings.', 'seo-magico' ) );
    }

    // 2. MODEL SELECTION
    $options = get_option( 'smg_settings' );
    $model   = $model_override;
    if ( empty( $model ) ) {
        $model = isset( $options['model_selection'] ) ? $options['model_selection'] : 'gemini-1.5-flash';
    }

    // 3. ROUTER: SELECT PROXY URL
    $proxy_url = '';

    switch ( $task_type ) {
        case 'post_metadata':
            $proxy_url = SMG_PROXY_URL_METADATA;
            break;

        case 'image_metadata':
            $proxy_url = SMG_PROXY_URL_MEDIA;
            break;

        case 'woo_product': 
            $proxy_url = SMG_PROXY_URL_WOO;
            break;

        case 'content_assist':
            $proxy_url = SMG_PROXY_URL_ASSISTANT;
            break;

        case 'schema_gen':
        case 'schema_generation':
            $proxy_url = SMG_PROXY_URL_SCHEMA;
            break;

        case 'auto_link_terms':
            $proxy_url = SMG_PROXY_URL_LINKING;
            break;

        // --- CORRECCIÓN AQUÍ: Agregamos backlink_audit ---
        case 'backlink_audit':    // <--- ESTE ES EL QUE FALTABA
        case 'backlink_analysis':
        case 'backlink_strategy':
        case 'health_advice':
        case 'audit_task':
            $proxy_url = SMG_PROXY_URL_AUDIT;
            break;

        default:
            // Fallback inteligente
            if ( isset( $input_data['woo_action'] ) ) {
                $proxy_url = SMG_PROXY_URL_WOO;
            } elseif ( isset( $input_data['assist_action'] ) ) {
                $proxy_url = SMG_PROXY_URL_ASSISTANT;
            } else {
                return new WP_Error( 'invalid_task_type', 'Unknown task type: ' . $task_type );
            }
            break;
    }

    // 4. PREPARE PAYLOAD
    $body = [
        'user_api_key' => $api_key,
        'model'        => $model,
        'task_type'    => $task_type,
        'input_data'   => $input_data
    ];

    // 5. SEND REQUEST
    $response = wp_remote_post( $proxy_url, [
        'body'    => json_encode( $body ),
        'headers' => [ 'Content-Type' => 'application/json' ],
        'timeout' => 90,
        'blocking' => true,
    ]);

    // 6. HANDLE ERRORS
    if ( is_wp_error( $response ) ) {
        return new WP_Error( 'connection_error', $response->get_error_message() );
    }

    $http_code = wp_remote_retrieve_response_code( $response );
    $body_res  = wp_remote_retrieve_body( $response );
    $json_data = json_decode( $body_res, true );

    if ( $http_code !== 200 ) {
        $msg = isset( $json_data['message'] ) ? $json_data['message'] : 'Google Cloud Error (' . $http_code . ')';
        return new WP_Error( 'proxy_error', $msg );
    }

    if ( ! is_array( $json_data ) || ! isset( $json_data['success'] ) ) {
        return new WP_Error( 'invalid_response', 'Invalid JSON response from Proxy' );
    }

    if ( $json_data['success'] === true ) {
        return $json_data['data'];
    } else {
        return new WP_Error( 'ai_error', isset($json_data['message']) ? $json_data['message'] : 'Unknown AI error' );
    }
}