<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! defined( 'WPINC' ) ) { die; }

// =============================================================================
// COMMUNICATION FUNCTIONS WITH THE GOOGLE GEMINI API
// =============================================================================

/**
 * Performs a test call to the Gemini API to verify the key and connectivity.
 * @param string $api_key The API key to test.
 * @return array|WP_Error An array with the result on success or a WP_Error object on failure.
 */
function seom_test_gemini_api($api_key) {
    if (empty($api_key)) {
        return new WP_Error('api_key_missing', __('An API key was not provided for the test.', 'seo-magico'));
    }

    $start_time = microtime(true);
    $url = "https://generativelanguage.googleapis.com/v1beta/models?key=" . $api_key;
    $args = ['method' => 'GET', 'timeout' => 15];

    $response = wp_remote_get($url, $args);
    $end_time = microtime(true);
    $latency = round(($end_time - $start_time) * 1000);

    if (is_wp_error($response)) {
        return $response;
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);

    if ($response_code !== 200) {
        $error_message = $data['error']['message'] ?? __('Unexpected API response.', 'seo-magico');
        return new WP_Error('api_test_failed', $error_message, ['status_code' => $response_code]);
    }

    return [
        'status' => 'success',
        'latency' => $latency,
        'message' => __('Connection with the Gemini API was successful.', 'seo-magico')
    ];
}

function seom_gemini_rate_limiter() {
    $lock_key = 'seom_gemini_lock';
    $max_attempts = 5; 

    for ($attempt = 0; $attempt < $max_attempts; $attempt++) {
        if (add_option($lock_key, time(), '', 'no')) {
            $limit = 13;
            $transient_name = 'seom_gemini_rpm_count';
            $current_count = get_transient($transient_name);
            $error = null;

            if ($current_count === false) {
                set_transient($transient_name, 1, 60);
            } elseif ($current_count >= $limit) {
                $error = new WP_Error('rate_limit_exceeded', __('Requests per minute limit reached. Waiting to retry...', 'seo-magico'));
            } else {
                set_transient($transient_name, $current_count + 1, 60);
            }

            delete_option($lock_key);
            return $error ?: true;
        }
        usleep(200000); 
    }
    return new WP_Error('rate_limit_lock_timeout', __('Could not obtain a lock to check the rate limit. The system may be busy.', 'seo-magico'));
}


function seom_extract_json_from_response($text) {
    $pattern = '/```json\s*([\s\S]*?)\s*```/';
    preg_match($pattern, $text, $matches);

    if (isset($matches[1])) {
        $json_string = $matches[1];
    } else {
        $start_pos = strpos($text, '{');
        $end_pos = strrpos($text, '}');
        if ($start_pos === false || $end_pos === false) { return null; }
        $json_string = substr($text, $start_pos, $end_pos - $start_pos + 1);
    }

    return json_decode($json_string, true);
}

function seom_get_seconds_until_pdt_midnight() {
    try {
        $pdt_tz = new DateTimeZone('America/Los_Angeles');
        $now = new DateTime('now', $pdt_tz);
        $midnight = new DateTime('tomorrow', $pdt_tz);
        
        return $midnight->getTimestamp() - $now->getTimestamp();
    } catch (Exception $e) {
        // Fallback to 24 hours in case of a timezone error
        return DAY_IN_SECONDS;
    }
}

function seom_call_gemini_api($model, $payload, $context_for_logging = '') {
    $api_key = get_option('seom_gemini_api_key');
    if (empty($api_key)) { return new WP_Error('api_credentials_missing', __('The Gemini API key is not configured.', 'seo-magico')); }

    $rate_check = seom_gemini_rate_limiter();
    if (is_wp_error($rate_check)) {
        if ($rate_check->get_error_code() !== 'rate_limit_exceeded') {
             seom_log_api_error($rate_check->get_error_message(), $context_for_logging);
        }
        return $rate_check; 
    }

    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";
    $args = [
        'headers' => ['Content-Type' => 'application/json'], 
        'body' => wp_json_encode($payload), 
        'method' => 'POST', 
        'timeout' => 25
    ];

    $max_retries = 3;
    $last_error = null;

    for ($attempt = 0; $attempt < $max_retries; $attempt++) {
        $response = wp_remote_post($url, $args);

        if (is_wp_error($response)) {
            $last_error = $response;
            if ($attempt < $max_retries - 1) {
                sleep(pow(2, $attempt)); 
                continue;
            } else {
                seom_log_api_error(__('API connection error: ', 'seo-magico') . $response->get_error_message(), $context_for_logging);
                return $response;
            }
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $response_data = json_decode($body, true);
        
        // --- Autopause when quota is exhausted (HTTP 429 with quota message)
        if ( $response_code == 429 ) {
            $msg = isset($response_data['error']['message']) ? $response_data['error']['message'] : '';
            $typ = isset($response_data['error']['status']) ? $response_data['error']['status'] : '';
            $code_str = isset($response_data['error']['code']) ? $response_data['error']['code'] : '';

            $is_quota = ( stripos($msg, 'insufficient') !== false && stripos($msg, 'quota') !== false )
                        || stripos($msg, 'exceeded your current quota') !== false
                        || stripos($typ, 'RESOURCE_EXHAUSTED') !== false
                        || stripos($typ, 'INSUFFICIENT_QUOTA') !== false;

            if ( $is_quota ) {
                $pause_seconds = function_exists('seom_get_seconds_until_pdt_midnight')
                    ? seom_get_seconds_until_pdt_midnight()
                    : DAY_IN_SECONDS;
                $until_ts = time() + $pause_seconds;
                update_option('seom_autopilot_paused_until', $until_ts, false);
                return new WP_Error('insufficient_quota', $msg ? $msg : 'Insufficient quota');
            }
        }
    $last_error = new WP_Error($response_code, $response_data['error']['message'] ?? __('Unknown API error.', 'seo-magico'));

        if ($response_code === 200) {
            if (isset($response_data['error'])) {
                $error_message = $response_data['error']['message'] ?? __('Unknown error in 200 API response.', 'seo-magico');
                seom_log_api_error($error_message, $context_for_logging);
                return new WP_Error('gemini_api_error', $error_message);
            }
            
            $model_type = strpos($model, 'pro') !== false ? 'pro' : 'flash';
            $daily_count_transient = "seom_{$model_type}_requests_today";
            $today_count = get_transient($daily_count_transient) ?: 0;
            
            // Calculate seconds until PDT midnight for precise daily reset
            $expiration = seom_get_seconds_until_pdt_midnight();
            set_transient($daily_count_transient, $today_count + 1, $expiration);

            return $response_data;
        }

        if (in_array($response_code, [400, 401, 403, 404])) {
            /* translators: %d is the HTTP error code. */
            $error_message = $response_data['error']['message'] ?? sprintf(__('Client error (%d). Will not retry.', 'seo-magico'), $response_code);
            seom_log_api_error($error_message, $context_for_logging);
            return new WP_Error('gemini_client_error', $error_message);
        }

        if ($attempt < $max_retries - 1) {
            sleep(pow(2, $attempt));
        }
    }
    
    $final_error_message = is_wp_error($last_error) 
        ? $last_error->get_error_message()
        : sprintf(
            /* translators: %d is the number of retries. */
            __('API failed after %d attempts.', 'seo-magico'),
            $max_retries
        );
    $final_error_code = is_wp_error($last_error) ? $last_error->get_error_code() : 'unknown_error';

    /* translators: %1$d is the number of retries, %2$s is the error message. */
    seom_log_api_error(sprintf(__('Failed after %1$d attempts: %2$s', 'seo-magico'), $max_retries, $final_error_message), $context_for_logging);
    return new WP_Error('gemini_persistent_error', $final_error_message, ['code' => $final_error_code]);
}


function seom_generate_metadata_for_post($post_id) {
    $options = get_option('seom_settings');
    $language = $options['language'] ?? 'en';
    $model = $options['model_selection'] ?? 'gemini-2.0-flash';
    $site_topic = $options['site_topic'] ?? ''; // <-- LEEMOS EL NUEVO CAMPO
    
    $post = get_post($post_id);
    if(!$post) { return new WP_Error('invalid_post', __('Could not find the post.', 'seo-magico')); }

    $content = get_the_title($post_id) . ". " . wp_strip_all_tags($post->post_content);
    if (empty(trim($content))) { return new WP_Error('no_content', __('No content found to analyze.', 'seo-magico')); }
    
    $content_summary = mb_substr($content, 0, 8000);

    // <-- CONSTRUIMOS LA PARTE DEL PROMPT CON EL CONTEXTO DEL SITIO
    $site_context_prompt = '';
    if (!empty($site_topic)) {
        $site_context_prompt = "You are a world-class SEO expert for websites about '{$site_topic}'. ";
    } else {
        $site_context_prompt = "You are a world-class SEO expert. ";
    }

    $rules_text = "STRICT character rules and JSON keys:\n- meta_title: 50-60 characters.\n- meta_description: 120-160 characters.\n- og_title: 60-70 characters.\n- og_description: 110-140 characters.\n- twitter_title: Max 70 characters.\n- twitter_description: 110-120 characters.\n\n";
    $base_prompt = "{$site_context_prompt}Analyze the following text and return a valid JSON object with 6 keys: 'meta_title', 'meta_description', 'og_title', 'og_description', 'twitter_title', 'twitter_description'. The final language for all values must be '{$language}'.\n\nText to analyze: `{$content_summary}`\n\n{$rules_text}IMPORTANT: Your entire response must be ONLY the JSON object, starting with { and ending with }. Do not include any other text, explanations, or markdown formatting like ```json.";

    $payload = [
        'contents' => [['parts' => [['text' => $base_prompt]]]],
        'generationConfig' => ['response_mime_type' => 'application/json']
    ];
    
    $response_data = seom_call_gemini_api($model, $payload, "Post ID: {$post_id}");
    if (is_wp_error($response_data)) { return $response_data; }
    
    $generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if (empty($generated_text)) { return new WP_Error('empty_response', __('The AI returned an empty response.', 'seo-magico')); }

    $json_data = seom_extract_json_from_response($generated_text);
    if ($json_data === null) { return new WP_Error('api_json_error', __('The AI response was not valid JSON.', 'seo-magico')); }
    
    $final_data = [
        'meta_title'        => seom_clean_ai_label($json_data['meta_title'] ?? ''),
        'meta_description'  => seom_clean_ai_label($json_data['meta_description'] ?? ''),
        'og_title'          => seom_clean_ai_label($json_data['og_title'] ?? ''),
        'og_description'    => seom_clean_ai_label($json_data['og_description'] ?? ''),
        'twitter_title'     => seom_clean_ai_label($json_data['twitter_title'] ?? ''),
        'twitter_description' => seom_clean_ai_label($json_data['twitter_description'] ?? '')
    ];

    seom_add_to_generation_log($post_id, 'post', $final_data);

    return $final_data;
}


function seom_generate_metadata_for_image($attachment_id) {
    $options = get_option('seom_settings');
    $language = $options['language'] ?? 'en';
    $model = $options['model_selection'] ?? 'gemini-2.0-flash';
    $site_topic = $options['site_topic'] ?? ''; // <-- LEEMOS EL NUEVO CAMPO
    
    $image_path = get_attached_file($attachment_id);
    if (!$image_path || !file_exists($image_path)) { return new WP_Error('file_not_found', __('Image file not found.', 'seo-magico')); }
    
    $image_data = file_get_contents($image_path);
    if (empty($image_data)) { return new WP_Error('empty_image_data', __('Could not read image data.', 'seo-magico')); }

    $mime_type = mime_content_type($image_path);
    if(!$mime_type) { $mime_type = 'image/jpeg'; }
    $base64_image = base64_encode($image_data);

    $context = seom_get_image_context($attachment_id);
    $context_prompt_part = "";
    // <-- INYECTAMOS EL CONTEXTO DEL SITIO JUNTO CON EL DEL POST
    if (!empty($site_topic)) { $context_prompt_part .= " The website's main topic is '{$site_topic}'."; }
    if (!empty($context['post_title'])) { $context_prompt_part .= " The image is used in an article titled '{$context['post_title']}'."; }
    if (!empty($context['seo_keywords'])) { $context_prompt_part .= " The article's main keywords are '{$context['seo_keywords']}'. Use them as inspiration if relevant."; }

    $prompt = "You are an expert in web accessibility (WCAG) and image SEO. Analyze the following image.{$context_prompt_part} Your goal is to generate a valid JSON object with 4 keys: 'title', 'alt_text', 'caption', and 'description'. The final language for all values must be '{$language}'.\n\nIMPORTANT: Your entire response must be ONLY the JSON object, without explanations or markdown formatting.";

    $payload = [
        'contents' => [[ 'parts' => [ ['text' => $prompt], [ 'inline_data' => [ 'mime_type' => $mime_type, 'data' => $base64_image ]]]]],
        'generationConfig' => ['response_mime_type' => 'application/json']
    ];

    $response_data = seom_call_gemini_api($model, $payload, "Attachment ID: {$attachment_id}");
    if (is_wp_error($response_data)) { return $response_data; }

    $generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if (empty($generated_text)) { return new WP_Error('empty_response', __('The AI returned an empty response.', 'seo-magico')); }

    $json_data = seom_extract_json_from_response($generated_text);
    if ($json_data === null) { return new WP_Error('api_json_error', __('The AI response was not valid JSON.', 'seo-magico')); }
    
    $final_data = [
        'title'       => $json_data['title'] ?? '',
        'alt_text'    => $json_data['alt_text'] ?? '',
        'caption'     => $json_data['caption'] ?? '',
        'description' => $json_data['description'] ?? '',
    ];
    
    seom_add_to_generation_log($attachment_id, 'image', $final_data);
    
    return $final_data;
}

function seom_log_api_error($error_message, $context = '') {
    $errors = get_transient('seom_api_errors');
    if (!is_array($errors)) {
        $errors = [];
    }

    array_unshift($errors, [
        'message' => $error_message,
        'context' => $context,
        'time'    => current_time('mysql'),
    ]);

    $errors = array_slice($errors, 0, 10);
    set_transient('seom_api_errors', $errors, DAY_IN_SECONDS);
}