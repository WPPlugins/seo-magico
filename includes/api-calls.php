<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// =============================================================================
// COMMUNICATION FUNCTIONS WITH THE GOOGLE GEMINI API
// =============================================================================

function smg_test_gemini_api( $api_key ) {
	$smg_ai_guard = function_exists( 'smg_ai_operation_guard' ) ? smg_ai_operation_guard( 'gemini_key_test' ) : null;
	if ( is_wp_error( $smg_ai_guard ) ) {
		return $smg_ai_guard;
	}

	$api_key = trim( (string) $api_key );
	if ( empty( $api_key ) ) {
		return new WP_Error( 'api_key_missing', __( 'An API key was not provided for the test.', 'seo-magico' ), [ 'status' => 400, 'status_code' => 400, 'retryable' => false ] );
	}
	if ( function_exists( 'smg_ai_is_cancelled' ) && smg_ai_is_cancelled() ) {
		return smg_ai_cancelled_error();
	}

	$start_time = microtime( true );
	$url        = 'https://generativelanguage.googleapis.com/v1beta/models?key=' . rawurlencode( $api_key );
	$args       = [
		'method'  => 'GET',
		'timeout' => function_exists( 'smg_ai_http_timeout' ) ? smg_ai_http_timeout( 'gemini_test' ) : 15,
	];
	$response   = wp_remote_get( $url, $args );
	$latency    = round( ( microtime( true ) - $start_time ) * 1000 );

	if ( function_exists( 'smg_ai_is_cancelled' ) && smg_ai_is_cancelled() ) {
		return smg_ai_cancelled_error();
	}
	if ( is_wp_error( $response ) ) {
		$is_timeout = function_exists( 'smg_ai_is_timeout_error' ) && smg_ai_is_timeout_error( $response );
		return new WP_Error(
			$is_timeout ? 'provider_timeout' : 'provider_unavailable',
			$is_timeout ? __( 'The Gemini connection test timed out. Please try again manually.', 'seo-magico' ) : __( 'Gemini could not be reached. Please try again.', 'seo-magico' ),
			[ 'status' => $is_timeout ? 504 : 503, 'status_code' => $is_timeout ? 504 : 503, 'retryable' => true ]
		);
	}

	$response_code = (int) wp_remote_retrieve_response_code( $response );
	$body          = (string) wp_remote_retrieve_body( $response );
	$data          = json_decode( $body, true );
	if ( 200 !== $response_code ) {
		$error_message = is_array( $data ) && ! empty( $data['error']['message'] )
			? sanitize_text_field( (string) $data['error']['message'] )
			: __( 'Unexpected API response.', 'seo-magico' );
		$error_code = 429 === $response_code ? 'provider_rate_limited' : ( $response_code >= 500 ? 'provider_unavailable' : 'api_test_failed' );
		$status     = in_array( $response_code, [ 400, 401, 403, 404, 429, 500, 502, 503, 504 ], true ) ? $response_code : ( $response_code >= 500 ? 503 : 400 );
		return new WP_Error( $error_code, $error_message, [ 'status' => $status, 'status_code' => $response_code, 'retryable' => in_array( $status, [ 429, 500, 502, 503, 504 ], true ), 'retry_after' => 429 === $status ? 30 : 0 ] );
	}
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'provider_invalid_response', __( 'Gemini returned invalid JSON during the connection test.', 'seo-magico' ), [ 'status' => 502, 'status_code' => 502, 'retryable' => true ] );
	}

	return [
		'status'  => 'success',
		'latency' => $latency,
		'message' => __( 'Connection with the Gemini API was successful.', 'seo-magico' ),
	];
}

if ( ! function_exists( 'smg_get_gemini_api_key_fingerprint' ) ) {
	function smg_get_gemini_api_key_fingerprint( $api_key ) {
		$api_key = trim( (string) $api_key );

		if ( '' === $api_key ) {
			return '';
		}

		return hash( 'sha256', $api_key );
	}
}

if ( ! function_exists( 'smg_store_gemini_api_validation_state' ) ) {
	function smg_store_gemini_api_validation_state( $api_key, $status, $message ) {
		$allowed_statuses = [ 'missing', 'valid', 'invalid', 'unverified' ];
		$status           = sanitize_key( (string) $status );
		$message          = sanitize_text_field( (string) $message );

		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			$status = 'unverified';
		}

		$state = [
			'status'     => $status,
			'message'    => $message,
			'key_hash'   => smg_get_gemini_api_key_fingerprint( $api_key ),
			'checked_at' => time(),
		];

		if ( 'missing' === $status ) {
			$state['checked_at'] = 0;
		}

		update_option( 'smg_gemini_api_validation', $state, 'no' );

		return $state;
	}
}

if ( ! function_exists( 'smg_get_gemini_api_validation_state' ) ) {
	function smg_get_gemini_api_validation_state() {
		$api_key      = trim( (string) get_option( 'smg_gemini_api_key', '' ) );
		if ( '' === $api_key ) {
			$options = get_option( 'smg_settings', [] );
			if ( is_array( $options ) && ! empty( $options['smg_gemini_api_key'] ) ) {
				$api_key = trim( (string) $options['smg_gemini_api_key'] );
			}
		}
		$stored_state = get_option( 'smg_gemini_api_validation', [] );
		$stored_state = is_array( $stored_state ) ? $stored_state : [];

		if ( '' === $api_key ) {
			return [
				'status'     => 'missing',
				'message'    => __( 'Add your Google Gemini API key to activate SEO Magic.', 'seo-magico' ),
				'key_hash'   => '',
				'checked_at' => 0,
			];
		}

		$current_hash = smg_get_gemini_api_key_fingerprint( $api_key );
		$key_hash     = sanitize_text_field( (string) ( $stored_state['key_hash'] ?? '' ) );
		$status       = sanitize_key( (string) ( $stored_state['status'] ?? '' ) );
		$message      = sanitize_text_field( (string) ( $stored_state['message'] ?? '' ) );
		$checked_at   = isset( $stored_state['checked_at'] ) ? intval( $stored_state['checked_at'] ) : 0;

		$hash_matches = (
			'' !== $key_hash &&
			'' !== $current_hash &&
			hash_equals( $key_hash, $current_hash )
		);

		$should_attempt_validation = false;
		if ( ! $hash_matches ) {
			$should_attempt_validation = true;
		} elseif ( 'unverified' === $status && ( $checked_at <= 0 || ( time() - $checked_at ) > ( 5 * MINUTE_IN_SECONDS ) ) ) {
			$should_attempt_validation = true;
		}

		if (
			$should_attempt_validation &&
			is_admin() &&
			current_user_can( 'manage_options' ) &&
			( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() )
		) {
			$recheck_transient = 'smg_gemini_recheck_' . substr( md5( $current_hash ), 0, 12 );

			if ( false === get_transient( $recheck_transient ) ) {
				set_transient( $recheck_transient, 1, 5 * MINUTE_IN_SECONDS );
				return smg_validate_and_store_gemini_api_key( $api_key );
			}
		}

		if ( $hash_matches ) {
			return [
				'status'     => in_array( $status, [ 'valid', 'invalid', 'unverified' ], true ) ? $status : 'unverified',
				'message'    => $message,
				'key_hash'   => $key_hash,
				'checked_at' => $checked_at,
			];
		}

		return [
			'status'     => 'unverified',
			'message'    => __( 'The saved Gemini API key has not been validated yet. SEO Magic will stay locked until a valid Gemini API key is confirmed.', 'seo-magico' ),
			'key_hash'   => $current_hash,
			'checked_at' => $checked_at,
		];
	}
}

if ( ! function_exists( 'smg_validate_and_store_gemini_api_key' ) ) {
	function smg_validate_and_store_gemini_api_key( $api_key ) {
		$api_key = trim( (string) $api_key );

		if ( '' === $api_key ) {
			return smg_store_gemini_api_validation_state(
				'',
				'missing',
				__( 'Add your Google Gemini API key to activate SEO Magic.', 'seo-magico' )
			);
		}

		$result = smg_test_gemini_api( $api_key );

		if ( is_wp_error( $result ) ) {
			$error_code = $result->get_error_code();
			$error_data = $result->get_error_data();
			$status     = 'invalid';
			$http_code  = is_array( $error_data ) && isset( $error_data['status_code'] ) ? intval( $error_data['status_code'] ) : 0;

			if ( ! in_array( $http_code, [ 400, 401, 403 ], true ) && ! in_array( $error_code, [ 'api_test_failed', 'api_key_missing' ], true ) ) {
				$status = 'unverified';
			}

			$base_message = 'invalid' === $status
				? __( 'The saved value does not look like a valid Gemini API key.', 'seo-magico' )
				: __( 'We could not validate the saved Gemini API key yet.', 'seo-magico' );

			$detail_message = trim( (string) $result->get_error_message() );
			$message        = $detail_message ? $base_message . ' ' . $detail_message : $base_message;

			$state = smg_store_gemini_api_validation_state( $api_key, $status, $message );
			$state['error_code']  = sanitize_key( (string) $error_code );
			$state['http_status'] = $http_code > 0 ? $http_code : ( is_array( $error_data ) && isset( $error_data['status'] ) ? intval( $error_data['status'] ) : 503 );
			$state['retryable']   = is_array( $error_data ) && isset( $error_data['retryable'] ) ? (bool) $error_data['retryable'] : 'unverified' === $status;
			if ( is_array( $error_data ) && ! empty( $error_data['retry_after'] ) ) {
				$state['retry_after'] = absint( $error_data['retry_after'] );
			}
			return $state;
		}

		return smg_store_gemini_api_validation_state(
			$api_key,
			'valid',
			__( 'Gemini API key validated successfully. SEO Magic is ready to use.', 'seo-magico' )
		);
	}
}

function smg_gemini_rate_limiter( $model ) {
	$model = function_exists( 'smg_normalize_gemini_model' ) ? smg_normalize_gemini_model( $model ) : trim( (string) $model );
	$limit = function_exists( 'smg_get_gemini_rpm_limit' ) ? smg_get_gemini_rpm_limit( $model ) : 5;

	$transient_name = 'smg_gemini_rpm_' . md5( $model ) . '_count';
	$lock_key       = 'smg_gemini_lock_' . md5( $model );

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
						__( 'Requests per minute limit (%1$d RPM) reached for model %2$s. Please wait a few seconds and try again.', 'seo-magico' ),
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

if ( ! function_exists( 'smg_get_recommended_gemini_model' ) ) {
	function smg_get_recommended_gemini_model() {
		return 'gemini-3.1-flash-lite-preview';
	}
}

if ( ! function_exists( 'smg_get_gemini_rpm_limit' ) ) {
	function smg_get_gemini_rpm_limit( $model ) {
		$model  = function_exists( 'smg_normalize_gemini_model' ) ? smg_normalize_gemini_model( $model ) : trim( (string) $model );
		$limits = [
			'gemini-3.1-flash-lite-preview' => 15,
			'gemini-2.5-flash-lite'         => 10,
			'gemini-3-flash-preview'        => 5,
			'gemini-2.5-flash'              => 5,
			'gemini-2.5-pro'                => 2,
			'gemini-3.1-pro-preview'        => 2,
		];

		return isset( $limits[ $model ] ) ? (int) $limits[ $model ] : 5;
	}
}

if ( ! function_exists( 'smg_normalize_gemini_model' ) ) {
	function smg_normalize_gemini_model( $model ) {
		$model = trim( (string) $model );

		if ( '' === $model ) {
			return smg_get_recommended_gemini_model();
		}

		$compat_map = [
			'gemini-1.5-flash'                       => 'gemini-3.1-flash-lite-preview',
			'gemini-1.5-pro'                         => 'gemini-2.5-pro',
			'gemini-2.0-flash'                       => 'gemini-3.1-flash-lite-preview',
			'gemini-2.0-flash-001'                   => 'gemini-3.1-flash-lite-preview',
			'gemini-2.0-flash-lite'                  => 'gemini-2.5-flash-lite',
			'gemini-2.0-flash-lite-001'              => 'gemini-2.5-flash-lite',
			'gemini-2.0-flash-lite-preview'          => 'gemini-2.5-flash-lite',
			'gemini-2.0-flash-lite-preview-02-05'    => 'gemini-2.5-flash-lite',
			'gemini-2.5-flash-preview-09-25'         => 'gemini-3.1-flash-lite-preview',
			'gemini-2.5-flash-lite-preview-06-17'    => 'gemini-2.5-flash-lite',
			'gemini-2.5-flash-lite-preview-09-2025'  => 'gemini-2.5-flash-lite',
			'gemini-2.5-pro-preview-03-25'           => 'gemini-2.5-pro',
			'gemini-2.5-pro-preview-05-06'           => 'gemini-2.5-pro',
			'gemini-2.5-pro-preview-06-05'           => 'gemini-2.5-pro',
			'gemini-3-pro-preview'                   => 'gemini-3.1-pro-preview',
			'gemini-pro-latest'                      => 'gemini-3.1-pro-preview',
			'gemini-flash-latest'                    => 'gemini-3-flash-preview',
		];

		return $compat_map[ $model ] ?? $model;
	}
}

if ( ! function_exists( 'smg_get_available_gemini_models' ) ) {
	function smg_get_available_gemini_models() {
		return [
			'gemini-3.1-flash-lite-preview' => __( 'Gemini 3.1 Flash-Lite Preview (Recommended - Free tier / High daily quota)', 'seo-magico' ),
			'gemini-3-flash-preview'        => __( 'Gemini 3 Flash Preview (Better quality - Lower free daily quota)', 'seo-magico' ),
			'gemini-2.5-flash'              => __( 'Gemini 2.5 Flash (Stable fallback)', 'seo-magico' ),
			'gemini-2.5-flash-lite'         => __( 'Gemini 2.5 Flash-Lite (Stable budget fallback)', 'seo-magico' ),
			'gemini-2.5-pro'                => __( 'Gemini 2.5 Pro (Higher quality, may require billing)', 'seo-magico' ),
			'gemini-3.1-pro-preview'        => __( 'Gemini 3.1 Pro Preview (Billing required)', 'seo-magico' ),
		];
	}
}

if ( ! function_exists( 'smg_get_allowed_gemini_models' ) ) {
	function smg_get_allowed_gemini_models() {
		return array_keys( smg_get_available_gemini_models() );
	}
}

if ( ! function_exists( 'smg_get_ai_action_model_fields' ) ) {
	function smg_get_ai_action_model_fields() {
		return [
			'content_assistant' => __( 'Content Assistant', 'seo-magico' ),
			'meta'              => __( 'Meta', 'seo-magico' ),
			'image'             => __( 'Image', 'seo-magico' ),
			'faq'               => __( 'FAQ', 'seo-magico' ),
			'schema'            => __( 'Schema', 'seo-magico' ),
			'interlinking'      => __( 'Interlinking', 'seo-magico' ),
		];
	}
}

if ( ! function_exists( 'smg_get_default_ai_model' ) ) {
	function smg_get_default_ai_model() {
		$options        = get_option( 'smg_settings', [] );
		$allowed_models = smg_get_allowed_gemini_models();
		$model          = smg_normalize_gemini_model( $options['model_selection'] ?? smg_get_recommended_gemini_model() );

		if ( ! in_array( $model, $allowed_models, true ) ) {
			$model = smg_get_recommended_gemini_model();
		}

		return $model;
	}
}

if ( ! function_exists( 'smg_maybe_migrate_recommended_gemini_model' ) ) {
	function smg_maybe_migrate_recommended_gemini_model() {
		$migration_key = 'smg_ai_model_default_migrated_20260428';

		if ( get_option( $migration_key ) ) {
			return;
		}

		$options = get_option( 'smg_settings', [] );
		if ( ! is_array( $options ) ) {
			$options = [];
		}

		$raw_model     = isset( $options['model_selection'] ) ? trim( (string) $options['model_selection'] ) : '';
		$current_model = '' !== $raw_model ? smg_normalize_gemini_model( $raw_model ) : '';
		$old_defaults  = [
			'',
			'gemini-1.5-flash',
			'gemini-2.0-flash',
			'gemini-2.0-flash-001',
			'gemini-2.5-flash',
		];

		if ( in_array( $raw_model, $old_defaults, true ) || in_array( $current_model, $old_defaults, true ) ) {
			$options['model_selection'] = smg_get_recommended_gemini_model();
			update_option( 'smg_settings', $options );
		}

		update_option( $migration_key, '1', false );
	}
}
add_action( 'admin_init', 'smg_maybe_migrate_recommended_gemini_model' );

if ( ! function_exists( 'smg_get_action_ai_model' ) ) {
	function smg_get_action_ai_model( $action ) {
		$action          = sanitize_key( (string) $action );
		$allowed_models  = smg_get_allowed_gemini_models();
		$allowed_actions = smg_get_ai_action_model_fields();

		if ( ! isset( $allowed_actions[ $action ] ) ) {
			return smg_get_default_ai_model();
		}

		$options       = get_option( 'smg_settings', [] );
		$action_models = isset( $options['action_models'] ) && is_array( $options['action_models'] ) ? $options['action_models'] : [];
		$model         = '';

		if ( isset( $action_models[ $action ] ) ) {
			$model = smg_normalize_gemini_model( $action_models[ $action ] );
		}

		if ( ! in_array( $model, $allowed_models, true ) ) {
			$model = smg_get_default_ai_model();
		}

		return $model;
	}
}

if ( ! function_exists( 'smg_resolve_ai_model_for_task' ) ) {
	function smg_resolve_ai_model_for_task( $task_type, $input_data = [] ) {
		switch ( $task_type ) {
			case 'post_metadata':
				return smg_get_action_ai_model( 'meta' );
			case 'image_metadata':
				return smg_get_action_ai_model( 'image' );
			case 'schema_gen':
			case 'schema_generation':
				return smg_get_action_ai_model( 'schema' );
			case 'auto_link_terms':
				return smg_get_action_ai_model( 'interlinking' );
			case 'content_assist':
				$assist_action = is_array( $input_data ) ? sanitize_key( (string) ( $input_data['assist_action'] ?? '' ) ) : '';
				if ( 'faq' === $assist_action ) {
					return smg_get_action_ai_model( 'faq' );
				}
				return smg_get_action_ai_model( 'content_assistant' );
		}

		return smg_get_default_ai_model();
	}
}

function smg_call_gemini_api( $model, $payload, $context_for_logging = '' ) {
	$smg_ai_guard = function_exists( 'smg_ai_operation_guard' ) ? smg_ai_operation_guard( 'gemini_direct' ) : null;
	if ( is_wp_error( $smg_ai_guard ) ) {
		return $smg_ai_guard;
	}
	if ( function_exists( 'smg_ai_is_cancelled' ) && smg_ai_is_cancelled() ) {
		return smg_ai_cancelled_error();
	}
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
        return new WP_Error(
            'missing_api_key',
            __( 'Gemini API key is not configured. Please go to SEO Magic → Settings and add your key.', 'seo-magico' )
        );
    }

    $model = smg_normalize_gemini_model( $model );

    $url      = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";
    $args     = array(
        'headers' => array(
            'Content-Type' => 'application/json; charset=utf-8',
        ),
        'body'    => wp_json_encode( $payload ),
        'timeout' => function_exists( 'smg_ai_http_timeout' ) ? smg_ai_http_timeout( 'gemini' ) : 75,
    );
    $response = wp_remote_post( $url, $args );

    if ( is_wp_error( $response ) ) {
        smg_log_api_error( $response->get_error_message(), $context_for_logging );
        $is_timeout = function_exists( 'smg_ai_is_timeout_error' ) && smg_ai_is_timeout_error( $response );
        return new WP_Error(
            $is_timeout ? 'ai_timeout' : 'provider_unavailable',
            $is_timeout
                ? __( 'The Gemini request timed out. Please try again manually.', 'seo-magico' )
                : __( 'Error connecting to Gemini API. Please check your API key and server configuration.', 'seo-magico' ),
            [
                'status'     => $is_timeout ? 504 : 503,
                'retryable'  => true,
                'request_id' => function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '',
            ]
        );
    }

    if ( function_exists( 'smg_ai_is_cancelled' ) && smg_ai_is_cancelled() ) {
        return smg_ai_cancelled_error();
    }

    $response_code = wp_remote_retrieve_response_code( $response );
    $body          = wp_remote_retrieve_body( $response );
    $response_data = json_decode( $body, true );

	if ( 200 === $response_code ) {
		if ( ! is_array( $response_data ) ) {
			return new WP_Error(
				'provider_invalid_response',
				__( 'Gemini returned invalid JSON. Please try again.', 'seo-magico' ),
				[ 'status' => 502, 'retryable' => true, 'request_id' => function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '' ]
			);
		}
		// Legacy compatibility: quota tracking is optional in this dormant path.
		if ( function_exists( 'smg_update_local_quota_counters' ) ) {
			smg_update_local_quota_counters( $model );
		}
		return $response_data;
	}

    // --- NUEVO: manejar 429 / RESOURCE_EXHAUSTED como cuota agotada ---
    $error_status  = isset( $response_data['error']['status'] ) ? $response_data['error']['status'] : '';
    $raw_message   = isset( $response_data['error']['message'] ) ? $response_data['error']['message'] : '';

    if ( 429 === $response_code || 'RESOURCE_EXHAUSTED' === $error_status ) {
        $final_message = $raw_message
            ? $raw_message
            : __(
                'Gemini returned a quota or rate-limit error. Please wait a bit and try again.',
                'seo-magico'
            );

        smg_log_api_error(
            'Gemini quota exhausted: ' . $final_message,
            $context_for_logging
        );

        return new WP_Error( 'gemini_quota_exceeded', $final_message, [ 'status' => 429, 'retryable' => true, 'retry_after' => 30, 'request_id' => function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '' ] );
    }
    // --- FIN BLOQUE NUEVO ---

    /* translators: %d: The HTTP status code. */
    $generic_message = sprintf( __( 'Gemini API error (%d).', 'seo-magico' ), $response_code );
    $final_message   = $raw_message ? $raw_message : $generic_message;

    smg_log_api_error( $final_message, $context_for_logging );

    return new WP_Error( 'gemini_client_error', $final_message, [ 'status' => ( 403 === (int) $response_code ? 403 : ( (int) $response_code >= 500 ? 503 : 400 ) ), 'retryable' => (int) $response_code >= 500, 'request_id' => function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '' ] );
}

if ( ! function_exists( 'smg_extract_text_from_gemini_response' ) ) {
	function smg_extract_text_from_gemini_response( $response_data ) {
		if ( empty( $response_data['candidates'] ) || ! is_array( $response_data['candidates'] ) ) {
			return '';
		}

		foreach ( $response_data['candidates'] as $candidate ) {
			if ( empty( $candidate['content']['parts'] ) || ! is_array( $candidate['content']['parts'] ) ) {
				continue;
			}

			foreach ( $candidate['content']['parts'] as $part ) {
				if ( isset( $part['text'] ) && is_string( $part['text'] ) && '' !== trim( $part['text'] ) ) {
					return $part['text'];
				}
			}
		}

		return '';
	}
}

if ( ! function_exists( 'smg_get_default_optimize_prompt_text' ) ) {
	function smg_get_default_optimize_prompt_text() {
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
}


if ( ! function_exists( 'smg_build_direct_gemini_fallback_prompt' ) ) {
	function smg_build_direct_gemini_fallback_prompt( $task_type, $input_data ) {
		$task_type = (string) $task_type;
		$input_data = is_array( $input_data ) ? $input_data : [];

		if ( 'auto_link_terms' === $task_type ) {
			$content    = trim( (string) ( $input_data['content'] ?? '' ) );
			$language   = sanitize_text_field( (string) ( $input_data['language'] ?? 'en' ) );
			$site_topic = sanitize_text_field( (string) ( $input_data['site_topic'] ?? '' ) );

			if ( '' === $content ) {
				return new WP_Error( 'missing_content', __( 'Content is required to analyze links.', 'seo-magico' ) );
			}

			return "You are an SEO linking assistant.\n"
				. "Analyze the content and suggest link opportunities.\n"
				. "Return JSON only using this exact shape:\n"
				. "{\"internal\":[{\"anchor\":\"\",\"search_term\":\"\"}],\"external\":[{\"anchor\":\"\",\"search_query\":\"\"}]}\n"
				. "Rules:\n"
				. "- Use only anchor phrases that already appear verbatim in the content.\n"
				. "- Keep anchors natural and specific.\n"
				. "- Suggest up to 8 internal and up to 4 external opportunities.\n"
				. "- Leave arrays empty when nothing useful exists.\n"
				. "- Do not include explanations or markdown.\n"
				. "Language: {$language}\n"
				. "Site topic: {$site_topic}\n"
				. "Content:\n{$content}";
		}

	if ( 'content_assist' === $task_type ) {
		$assist_action = sanitize_key( (string) ( $input_data['assist_action'] ?? '' ) );
		$language      = sanitize_text_field( (string) ( $input_data['language'] ?? 'en' ) );
		$content_body  = trim( (string) ( $input_data['content_body'] ?? '' ) );
			$site_topic    = sanitize_text_field( (string) ( $input_data['site_topic'] ?? '' ) );

			if ( '' === $content_body ) {
				return new WP_Error( 'missing_content', __( 'Content cannot be empty.', 'seo-magico' ) );
			}

			if ( 'keyword' === $assist_action ) {
				return "You are an SEO keyword assistant.\n"
					. "Return JSON only using this exact shape:\n"
					. "{\"primary_keyword\":\"\",\"secondary_keywords\":[]}\n"
					. "Rules:\n"
					. "- Pick one main focus keyword of 2 to 5 words.\n"
					. "- Add up to 6 related secondary keywords.\n"
					. "- Base everything on the content only.\n"
					. "- Do not include explanations or markdown.\n"
					. "Language: {$language}\n"
					. "Site topic: {$site_topic}\n"
					. "Content:\n{$content_body}";
			}

			if ( 'faq' === $assist_action ) {
				return "You are an SEO FAQ assistant.\n"
					. "Return JSON only using this exact shape:\n"
					. "{\"title\":\"FAQs\",\"faqs\":[{\"question\":\"\",\"answer\":\"\"}]}\n"
					. "Rules:\n"
					. "- Create 3 to 5 useful FAQs.\n"
					. "- Keep answers concise, accurate, and based only on the content.\n"
					. "- Do not include explanations or markdown.\n"
					. "Language: {$language}\n"
					. "Site topic: {$site_topic}\n"
					. "Content:\n{$content_body}";
			}

			if ( 'optimize' === $assist_action ) {
				$user_context  = sanitize_textarea_field( (string) ( $input_data['user_context'] ?? '' ) );
				$focus_keyword = sanitize_text_field( (string) ( $input_data['focus_keyword'] ?? '' ) );
				$fixed_prompt  = smg_get_default_optimize_prompt_text();

				return "You are an SEO content assistant.\n"
					. "Return JSON only using this exact shape:\n"
					. "{\"post_title\":\"\",\"seo_title\":\"\",\"meta_description\":\"\",\"og_title\":\"\",\"og_description\":\"\",\"url_slug\":\"\",\"suggested_tags\":[],\"image_alt_text\":\"\",\"improved_content\":\"\"}\n"
					. "Rules:\n"
					. "- Follow the fixed optimization prompt below as the main instruction set.\n"
					. "- Preserve every placeholder token exactly as written.\n"
					. "- Do not remove, reorder, or wrap placeholder tokens.\n"
					. "- Preserve shortcodes, media, code blocks, tables and other delicate embedded markup.\n"
					. "- Return improved_content as HTML.\n"
					. "- Use up to 8 suggested tags.\n"
					. "- Do not include explanations or markdown outside the JSON.\n"
					. "Language: {$language}\n"
					. "Site topic: {$site_topic}\n"
					. "Focus keyword: {$focus_keyword}\n\n"
					. "Fixed prompt:\n{$fixed_prompt}\n\n"
					. "Additional instructions: {$user_context}\n"
					. "Content:\n{$content_body}";
			}
		}

		if ( 'schema_gen' === $task_type || 'schema_generation' === $task_type ) {
			$language      = sanitize_text_field( (string) ( $input_data['language'] ?? 'en' ) );
			$content_body  = trim( (string) ( $input_data['content_body'] ?? '' ) );
			$schema_type   = sanitize_text_field( (string) ( $input_data['schema_type'] ?? 'auto' ) );

			if ( '' === $content_body ) {
				return new WP_Error( 'missing_content', __( 'Content cannot be empty.', 'seo-magico' ) );
			}

			return "You are an SEO schema generator.\n"
				. "Analyze the content and return JSON only using this exact shape:\n"
				. "{\"detected_type\":\"\",\"schema_data\":{}}\n"
				. "Rules:\n"
				. "- schema_data must be valid JSON-LD.\n"
				. "- schema_data must include \"@context\":\"https://schema.org\".\n"
				. "- If schema_type is not auto, use that type unless the content makes it impossible.\n"
				. "- detected_type must be the final schema type name.\n"
				. "- Do not include markdown, explanations, or code fences.\n"
				. "- Do not invent unsupported fields when the content does not justify them.\n"
				. "Language: {$language}\n"
				. "Requested schema type: {$schema_type}\n"
				. "Content:\n{$content_body}";
		}

		return null;
	}
}

if ( ! function_exists( 'smg_call_direct_gemini_fallback' ) ) {
	function smg_call_direct_gemini_fallback( $task_type, $input_data, $model, $context_label ) {
		$prompt = smg_build_direct_gemini_fallback_prompt( $task_type, $input_data );

		if ( null === $prompt ) {
			return null;
		}

		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}

		$payload = [
			'contents'         => [
				[
					'parts' => [
						[ 'text' => $prompt ],
					],
				],
			],
			'generationConfig' => [
				'temperature'      => 0.2,
				'responseMimeType' => 'application/json',
			],
		];

		$response_data = smg_call_gemini_api( $model, $payload, $context_label . ' - direct fallback' );

		if ( is_wp_error( $response_data ) ) {
			return $response_data;
		}

		$response_text = smg_extract_text_from_gemini_response( $response_data );
		if ( '' === trim( $response_text ) ) {
			return new WP_Error( 'gemini_empty_response', __( 'The AI returned an empty response.', 'seo-magico' ) );
		}

		$json_data = json_decode( $response_text, true );
		if ( ! is_array( $json_data ) ) {
			$json_data = smg_extract_json_from_response( $response_text );
		}

		if ( ! is_array( $json_data ) ) {
			return new WP_Error( 'invalid_response', __( 'The AI response was not valid JSON.', 'seo-magico' ) );
		}

		return $json_data;
	}
}

if ( ! function_exists( 'smg_maybe_use_direct_gemini_fallback' ) ) {
	function smg_maybe_use_direct_gemini_fallback( $task_type, $input_data, $model, $context_label, $reason_code = '', $http_code = 0, $user_message = '' ) {
		// The plugin must surface the proxy/Gemini error from the selected proxy path.
		// Auto-falling back to direct Gemini can hide the real upstream error and send
		// the request through a different path than the user configured.
		return null;
	}
}


function smg_generate_metadata_for_post( $post_or_id, $generation_args = [] ) {
	// 1. Obtener Post
	if ( is_object( $post_or_id ) ) {
		$post    = $post_or_id;
		$post_id = $post->ID ?? 0;
	} elseif ( is_numeric( $post_or_id ) ) {
		$post_id = $post_or_id;
		$post    = get_post( $post_id );
	} else {
		return new WP_Error( 'invalid_argument', __( 'Invalid argument passed.', 'seo-magico' ) );
	}

	if ( ! $post ) {
		return new WP_Error( 'invalid_post', __( 'Could not find the post.', 'seo-magico' ) );
	}

	if ( function_exists( 'smg_ai_set_resource_context' ) && 0 < (int) $post_id ) {
		smg_ai_set_resource_context( 'post', $post_id );
	}

	// 2. Preparar Datos (Sin Prompt)
	$options    = get_option( 'smg_settings', [] );
	$options    = is_array( $options ) ? $options : [];
	$language   = function_exists( 'smg_get_default_generation_language_code' ) ? smg_get_default_generation_language_code( $options ) : ( $options['language'] ?? 'en' );
	$model      = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'meta' ) : ( $options['model_selection'] ?? smg_get_recommended_gemini_model() );
	$site_topic = $options['site_topic'] ?? '';
	$site_name  = get_bloginfo( 'name' );
	$post_type  = get_post_type_object( $post->post_type );
	$type_label = $post_type && ! empty( $post_type->labels->singular_name ) ? $post_type->labels->singular_name : $post->post_type;

	$content_for_analysis = $post->post_title . '. ' . strip_shortcodes( $post->post_content );
	$acf_content          = smg_get_acf_content_for_post( $post->ID );
	if ( ! empty( $acf_content ) ) {
		$content_for_analysis .= "\n\n" . $acf_content;
	}

	$post_body    = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ), true ) ) );
	$post_excerpt = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( (string) $post->post_excerpt ), true ) ) );

	$post_title    = trim( wp_strip_all_tags( get_the_title( $post ) ) );
	$content_parts = [ $post_title ];
	if ( '' !== $post_excerpt ) {
		$content_parts[] = 'Excerpt: ' . $post_excerpt;
	}
	if ( '' !== $post_body ) {
		$content_parts[] = $post_body;
	}
	if ( ! empty( $acf_content ) ) {
		$content_parts[] = $acf_content;
	}

	$content_for_analysis = implode( "\n\n", array_filter( $content_parts, static function( $part ) {
		return '' !== trim( (string) $part );
	} ) );

	$has_title          = '' !== $post_title && 0 !== strcasecmp( $post_title, 'Auto Draft' );
	$has_useful_content = '' !== $post_body || '' !== $post_excerpt || ! empty( $acf_content );
	if ( ! $has_useful_content && ! $has_title ) {
		return new WP_Error(
			'no_content',
			sprintf(
				/* translators: %s: Post title. */
				__( 'SEO Magic needs more content before generating metadata for "%s". Add post content, an excerpt, or configured ACF text fields, then try again. No Gemini request was sent.', 'seo-magico' ),
				get_the_title( $post )
			)
		);
	}

	if ( ! $has_useful_content && $has_title ) {
		$content_for_analysis = implode( "\n", array_filter( [
			'Limited context: only the title and site context are available.',
			'Create cautious SEO metadata based only on confirmed information.',
			'Do not invent product details, prices, stock, offers, brands, ratings, reviews, guarantees, author claims, locations, or technical specifications.',
			'If this is a product, do not invent benefits or specifications that are not present in the title.',
			'Site name: ' . $site_name,
			'Site topic: ' . $site_topic,
			'Content type: ' . $type_label,
			'Title: ' . $post_title,
		], static function( $part ) {
			return '' !== trim( (string) $part );
		} ) );
	}

	$generation_mode = isset( $generation_args['generation_mode'] ) ? sanitize_key( (string) $generation_args['generation_mode'] ) : 'generate';
	$current_values  = isset( $generation_args['current_metadata'] ) && is_array( $generation_args['current_metadata'] ) ? $generation_args['current_metadata'] : [];
	$post_fields     = [ 'meta_title', 'meta_description', 'og_title', 'og_description', 'twitter_title', 'twitter_description' ];
	if ( 'regenerate' === $generation_mode && function_exists( 'smg_build_regeneration_instruction' ) ) {
		$content_for_analysis .= "\n\n" . smg_build_regeneration_instruction( $current_values, $post_fields );
	}

	// 3. Empaquetar para el Proxy
	$proxy_data = [
		'content'          => $content_for_analysis,
		'language'         => $language,
		'site_topic'       => $site_topic,
		'generation_mode'  => $generation_mode,
		'current_metadata' => function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_values, $post_fields ) : [],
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



function smg_generate_metadata_for_image( $attachment_id, $generation_args = [] ) {
	$attachment_id = absint( $attachment_id );
	if ( function_exists( 'smg_ai_set_resource_context' ) && 0 < $attachment_id ) {
		smg_ai_set_resource_context( 'attachment', $attachment_id );
	}

	$options    = get_option( 'smg_settings', [] );
	$options    = is_array( $options ) ? $options : [];
	$language   = function_exists( 'smg_get_default_generation_language_code' ) ? smg_get_default_generation_language_code( $options ) : ( $options['language'] ?? 'en' );
    // Aquí el plugin lee TU configuración (2.5 o la que sea) y se la pasa a la variable $model
	$model      = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'image' ) : ( $options['model_selection'] ?? smg_get_recommended_gemini_model() ); 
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

	$generation_mode = isset( $generation_args['generation_mode'] ) ? sanitize_key( (string) $generation_args['generation_mode'] ) : 'generate';
	$image_fields    = [ 'title', 'alt_text', 'caption', 'description' ];
	$current_values  = isset( $generation_args['current_metadata'] ) && is_array( $generation_args['current_metadata'] ) ? $generation_args['current_metadata'] : [];
	if ( 'regenerate' === $generation_mode && function_exists( 'smg_build_regeneration_instruction' ) ) {
		$context_prompt_part .= "\n\n" . smg_build_regeneration_instruction( $current_values, $image_fields );
	}

	// DATOS PARA EL PROXY (Sin prompt)
	$proxy_data = [
		'image_data'       => $base64_image,
		'mime_type'        => $mime_type,
		'context_text'     => $context_prompt_part,
		'language'         => $language,
		'generation_mode'  => $generation_mode,
		'current_metadata' => function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_values, $image_fields ) : [],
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
	if ( function_exists( 'smg_ai_is_logging_enabled' ) && ! smg_ai_is_logging_enabled() ) {
		return;
	}

	$error_message = is_scalar( $error_message ) ? (string) $error_message : '';
	$http_code     = 0;
	if ( preg_match( '/(?:HTTP\s+|\()([1-5][0-9]{2})(?:\)|\b)/i', $error_message, $matches ) ) {
		$http_code = (int) $matches[1];
	}

	$operation  = sanitize_text_field( wp_strip_all_tags( (string) $context ) );
	$request_id = function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '';
	$error_type = $http_code ? 'provider_http_error' : 'provider_error';

	if ( function_exists( 'smg_ai_log_event' ) ) {
		smg_ai_log_event(
			'provider_error',
			[
				'operation'   => $operation,
				'user_id'     => get_current_user_id(),
				'resource_id' => function_exists( 'smg_ai_get_resource_id' ) ? smg_ai_get_resource_id() : '',
				'http_code'   => $http_code,
				'error_type'  => $error_type,
				'lock_state'  => 'active',
				'request_id'  => $request_id,
			]
		);
	}

	$errors = get_transient( 'smg_api_errors' );
	$errors = is_array( $errors ) ? $errors : [];
	array_unshift(
		$errors,
		[
			'message' => sprintf(
				/* translators: %s: Technical request ID. */
				__( 'AI request failed. Request ID: %s', 'seo-magico' ),
				$request_id ?: __( 'not available', 'seo-magico' )
			),
			'context' => $operation,
			'time'    => current_time( 'mysql' ),
		]
	);
	set_transient( 'smg_api_errors', array_slice( $errors, 0, 10 ), DAY_IN_SECONDS );
}

if ( ! function_exists( 'smg_get_google_search_error_message' ) ) {
	function smg_get_google_search_error_message( $raw_message = '', $response_code = 0 ) {
		$message = is_string( $raw_message ) ? trim( wp_strip_all_tags( $raw_message ) ) : '';
		$message_lc = function_exists( 'mb_strtolower' ) ? mb_strtolower( $message, 'UTF-8' ) : strtolower( $message );

		if ( '' === $message ) {
			if ( 403 === (int) $response_code ) {
				return __( 'External links are unavailable because your Google project cannot use the Custom Search JSON API yet. Enable the Custom Search JSON API in Google Cloud Console for the same API key used here, then try again.', 'seo-magico' );
			}

			return __( 'External links are currently unavailable because Google Custom Search did not return a usable response.', 'seo-magico' );
		}

		if ( false !== strpos( $message_lc, 'custom search json api' ) || false !== strpos( $message_lc, 'access to custom search' ) ) {
			return __( 'External links are unavailable because your Google project does not have access to the Custom Search JSON API. Enable the Custom Search JSON API in Google Cloud Console for this API key, then try again.', 'seo-magico' );
		}

		if ( false !== strpos( $message_lc, 'api key not valid' ) || false !== strpos( $message_lc, 'invalid api key' ) ) {
			return __( 'External links are unavailable because the Google Search API key is invalid. Check the key in SEO Magic settings and confirm it belongs to the Google project with Custom Search JSON API enabled.', 'seo-magico' );
		}

		if ( false !== strpos( $message_lc, 'referer' ) || false !== strpos( $message_lc, 'ip address' ) || false !== strpos( $message_lc, 'requestor' ) ) {
			return __( 'External links are unavailable because your Google Search API key restrictions are blocking this request. Review the key restrictions in Google Cloud Console and allow this site to use Custom Search JSON API.', 'seo-magico' );
		}

		if ( false !== strpos( $message_lc, 'cx' ) || false !== strpos( $message_lc, 'programmable search engine' ) ) {
			return __( 'External links are unavailable because the Programmable Search Engine ID is invalid or does not match your Google project. Check the Engine ID in SEO Magic settings and try again.', 'seo-magico' );
		}

		return sanitize_text_field( $message );
	}
}






function smg_find_external_link_for_topic( $topic ) {
	return new WP_Error( 'pro_required', __( 'SEO Magic Pro is required to suggest external links.', 'seo-magico' ) );
}



function smg_generate_schema_for_post_content( $post_content, $requested_type = 'auto' ) {
	return new WP_Error( 'pro_required', __( 'SEO Magic Pro is required to generate Smart Schema.', 'seo-magico' ) );
}

/**
 * Calls the Google PageSpeed Insights API to analyze a URL.
 * @param string $url_to_analyze The URL to analyze (usually the site's homepage).
 * @param string $strategy 'desktop' or 'mobile'.
 * @return array|WP_Error An array with key metrics on success, or WP_Error on failure.
 */
function smg_get_pagespeed_insights( $url_to_analyze, $strategy = 'desktop' ) {
	return new WP_Error( 'pro_required', __( 'SEO Magic Pro is required to run PageSpeed analysis.', 'seo-magico' ) );
}

if ( ! function_exists( 'smg_fallback_external_link' ) ) {
	function smg_fallback_external_link( $anchor, $search_query ) {
		return null;
	}
}



/**
 * Force IPv4 for googleapis PageSpeed calls only (avoids flaky IPv6 routes). */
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
define( 'SMG_PROXY_URL_METADATA',  'https://smg-proxy-metadata.seo-magico-click.workers.dev/' );
define( 'SMG_PROXY_URL_MEDIA',     'https://smg-proxy-media.seo-magico-click.workers.dev/' );
define( 'SMG_PROXY_URL_WOO',       'https://smg-proxy-woo.seo-magico-click.workers.dev/' );
define( 'SMG_PROXY_URL_ASSISTANT', 'https://smg-proxy-assistant.seo-magico-click.workers.dev' );
define( 'SMG_PROXY_URL_SCHEMA',    'https://smg-proxy-schema.seo-magico-click.workers.dev/' );
define( 'SMG_PROXY_URL_LINKING',   'https://smg-proxy-linking.seo-magico-click.workers.dev/' );
define( 'SMG_PROXY_URL_AUDIT',     'https://smg-proxy-audit.seo-magico-click.workers.dev/' );
/**
 * Proxy helpers (user-friendly, translatable messages + safe log snippets).
 */
if ( ! function_exists( 'smg__proxy_body_snippet_for_logs' ) ) {
	function smg__proxy_body_snippet_for_logs( $body ) {
		$body = (string) $body;
		$data = json_decode( $body, true );
		$parts = [ 'bytes=' . strlen( $body ) ];
		if ( is_array( $data ) ) {
			if ( ! empty( $data['error_code'] ) ) {
				$parts[] = 'error_code=' . sanitize_key( (string) $data['error_code'] );
			}
			if ( ! empty( $data['request_id'] ) ) {
				$parts[] = 'request_id=' . sanitize_text_field( (string) $data['request_id'] );
			}
			$parts[] = 'json=valid';
		} else {
			$parts[] = 'json=invalid';
		}
		return implode( ' ', $parts );
	}
}

if ( ! function_exists( 'smg__proxy_user_message' ) ) {
	function smg__proxy_user_message( $http_code, $json_data, $raw_body ) {

		$http_code = (int) $http_code;

		$error_code = '';
		$message    = '';

		if ( is_array( $json_data ) ) {
			if ( ! empty( $json_data['error_code'] ) ) {
				$error_code = sanitize_key( (string) $json_data['error_code'] );
			}
			if ( ! empty( $json_data['message'] ) ) {
				$message = (string) $json_data['message'];
			} elseif ( ! empty( $json_data['error']['message'] ) ) {
				$message = (string) $json_data['error']['message'];
			}
		}

		$msg_lc = strtolower( (string) $message );

		// 1) Stable proxy error codes (preferred)
		switch ( $error_code ) {
			case 'missing_api_key':
				return __( 'Missing Gemini API key. Please add it in SEO Magic → Settings.', 'seo-magico' );
			case 'invalid_api_key':
				return __( 'Your Gemini API key is invalid. Please update it in SEO Magic → Settings.', 'seo-magico' );
			case 'permission_denied':
				return __( 'Permission denied. Your API key cannot access the selected model.', 'seo-magico' );
			case 'rate_limited':
				return '' !== trim( $message ) ? sanitize_text_field( $message ) : __( 'Rate limit reached. Please wait a few seconds and try again.', 'seo-magico' );
			case 'upstream_unavailable':
				return __( 'Gemini is temporarily unavailable. Please try again later.', 'seo-magico' );
			case 'upstream_timeout':
				return __( 'The request timed out. Please try again or use a faster model.', 'seo-magico' );
			case 'invalid_model':
				return __( 'The selected model is not available. Please choose another model.', 'seo-magico' );
			case 'invalid_model_response':
				return __( 'The AI returned an invalid response. Please retry.', 'seo-magico' );
		}

		// 2) Pattern-based detection (works with older proxies)
		if ( $msg_lc ) {
			if ( strpos( $msg_lc, 'api key not valid' ) !== false || strpos( $msg_lc, 'api_key_invalid' ) !== false || strpos( $msg_lc, 'invalid api key' ) !== false ) {
				return __( 'Your Gemini API key is invalid. Please update it in SEO Magic → Settings.', 'seo-magico' );
			}
			if ( strpos( $msg_lc, 'permission' ) !== false && strpos( $msg_lc, 'denied' ) !== false ) {
				return __( 'Permission denied. Your API key cannot access the selected model.', 'seo-magico' );
			}
			if ( strpos( $msg_lc, 'resource_exhausted' ) !== false || strpos( $msg_lc, 'quota' ) !== false || strpos( $msg_lc, 'rate limit' ) !== false ) {
				return '' !== trim( $message ) ? sanitize_text_field( $message ) : __( 'Rate limit reached. Please wait a few seconds and try again.', 'seo-magico' );
			}
			if ( strpos( $msg_lc, 'timeout' ) !== false || strpos( $msg_lc, 'deadline_exceeded' ) !== false ) {
				return __( 'The request timed out. Please try again or use a faster model.', 'seo-magico' );
			}
			if ( strpos( $msg_lc, 'model' ) !== false && ( strpos( $msg_lc, 'not found' ) !== false || strpos( $msg_lc, 'unknown' ) !== false || strpos( $msg_lc, 'invalid model' ) !== false ) ) {
				return __( 'The selected model is not available. Please choose another model.', 'seo-magico' );
			}
		}

		// 3) Fallback by HTTP status
		switch ( $http_code ) {
			case 400:
				return __( 'Invalid request. Please check your settings and try again.', 'seo-magico' );
			case 401:
				return __( 'Authentication failed. Please check your Gemini API key.', 'seo-magico' );
			case 403:
				return __( 'Permission denied. Your API key cannot access this resource.', 'seo-magico' );
			case 413:
				return __( 'Request too large. Please reduce the content or image size and try again.', 'seo-magico' );
			case 429:
				return '' !== trim( $message ) ? sanitize_text_field( $message ) : __( 'Rate limit reached. Please wait a few seconds and try again.', 'seo-magico' );
			case 500:
				return __( 'Proxy internal error. Please try again.', 'seo-magico' );
			case 502:
				return __( 'Invalid response from the AI service. Please retry.', 'seo-magico' );
			case 503:
				return __( 'Service temporarily unavailable. Please try again later.', 'seo-magico' );
			case 504:
				return __( 'The request timed out. Please try again later.', 'seo-magico' );
		}

		// 4) Final fallback
		return __( 'Unexpected error from the AI proxy. Please try again.', 'seo-magico' );
	}
}


if ( ! function_exists( 'smg__proxy_request_id' ) ) {
	function smg__proxy_request_id( $json_data ) {
		if ( is_array( $json_data ) && ! empty( $json_data['request_id'] ) ) {
			return sanitize_text_field( (string) $json_data['request_id'] );
		}

		return '';
	}
}

if ( ! function_exists( 'smg__append_request_id_to_message' ) ) {
	function smg__append_request_id_to_message( $message, $request_id ) {
		if ( '' === $request_id ) {
			return $message;
		}

		return sprintf(
			/* translators: 1: error message, 2: support request id. */
			__( '%1$s Request ID: %2$s', 'seo-magico' ),
			$message,
			$request_id
		);
	}
}


/**
 * Main function to call the AI Proxy.
 */
function smg_call_ai_proxy( $task_type, $input_data, $model_override = '' ) {
	$smg_ai_guard = function_exists( 'smg_ai_operation_guard' ) ? smg_ai_operation_guard( $task_type ) : null;
	if ( is_wp_error( $smg_ai_guard ) ) {
		return $smg_ai_guard;
	}
	if ( function_exists( 'smg_ai_is_cancelled' ) && smg_ai_is_cancelled() ) {
		return smg_ai_cancelled_error();
	}
    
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

    // Build a friendly context label for logging (used in the Dashboard Error Log).
    $context_label = '';
    switch ( $task_type ) {
        case 'post_metadata':
            $context_label = __( 'Metadata (Posts)', 'seo-magico' );
            break;
        case 'image_metadata':
            $context_label = __( 'Multimedia (Images)', 'seo-magico' );
            break;
        case 'woo_product':
            $context_label = __( 'WooCommerce', 'seo-magico' );
            break;
        case 'content_assist':
            $context_label = __( 'Content Assistant', 'seo-magico' );
            break;
        case 'schema_gen':
        case 'schema_generation':
            $context_label = __( 'Smart Schema', 'seo-magico' );
            break;
        case 'auto_link_terms':
            $context_label = __( 'Auto Linking', 'seo-magico' );
            break;
        case 'backlink_audit':
        case 'backlink_analysis':
        case 'backlink_strategy':
        case 'health_advice':
        case 'audit_task':
            $context_label = __( 'Audit / Backlinks', 'seo-magico' );
            break;
        default:
            $context_label = __( 'AI Request', 'seo-magico' );
            break;
    }

    // Add extra hint when available.
    if ( is_array( $input_data ) ) {
        if ( ! empty( $input_data['woo_action'] ) ) {
            $context_label .= ' • ' . sanitize_text_field( $input_data['woo_action'] );
        } elseif ( ! empty( $input_data['assist_action'] ) ) {
            $context_label .= ' • ' . sanitize_text_field( $input_data['assist_action'] );
        }
    }

    if ( empty( $api_key ) ) {
        if ( function_exists( 'smg_log_api_error' ) ) {
            smg_log_api_error( __( 'Gemini API key is missing in settings.', 'seo-magico' ), $context_label );
        }
        return new WP_Error( 'missing_api_key', __( 'Error: Google Gemini API Key is missing in settings.', 'seo-magico' ) );
    }

    // 2. MODEL SELECTION
    $model = $model_override;
    if ( empty( $model ) ) {
        $model = function_exists( 'smg_resolve_ai_model_for_task' ) ? smg_resolve_ai_model_for_task( $task_type, $input_data ) : smg_get_recommended_gemini_model();
    }

    $model = smg_normalize_gemini_model( $model );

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
                return new WP_Error( 'invalid_task_type', sprintf( __( 'Unknown task type: %s', 'seo-magico' ), $task_type ) );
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
    $response = wp_remote_post(
        $proxy_url,
        [
            'body'        => wp_json_encode( $body ),
            'headers'     => [
                'Content-Type' => 'application/json; charset=utf-8',
                'Accept'       => 'application/json',
            ],
            'timeout'     => function_exists( 'smg_ai_http_timeout' ) ? smg_ai_http_timeout( 'proxy' ) : 75,
            'redirection' => 5,
            'httpversion' => '1.1',
            'sslverify'   => true,
            'blocking'    => true,
        ]
    );

    // 6. HANDLE TRANSPORT ERRORS (DNS/SSL/Timeout)
    if ( function_exists( 'smg_ai_is_cancelled' ) && smg_ai_is_cancelled() ) {
        return smg_ai_cancelled_error();
    }
    if ( is_wp_error( $response ) ) {
        if ( function_exists( 'smg_log_api_error' ) ) {
            smg_log_api_error(
                'Proxy request failed: ' . $response->get_error_message() . ' | URL: ' . $proxy_url,
                $context_label
            );
        }

		$fallback_result = smg_maybe_use_direct_gemini_fallback(
			$task_type,
			$input_data,
			$model,
			$context_label,
			'proxy_connection_error',
			0,
			$response->get_error_message()
		);
		if ( null !== $fallback_result ) {
			return $fallback_result;
		}

        $is_timeout = function_exists( 'smg_ai_is_timeout_error' ) && smg_ai_is_timeout_error( $response );
        return new WP_Error(
            $is_timeout ? 'provider_timeout' : 'provider_unavailable',
            $is_timeout
                ? __( 'The AI request timed out. Please try again manually.', 'seo-magico' )
                : __( 'The AI service is temporarily unavailable. Please try again.', 'seo-magico' ),
            [
                'status'     => $is_timeout ? 504 : 503,
                'retryable'  => true,
                'request_id' => function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '',
            ]
        );
    }

    $http_code = (int) wp_remote_retrieve_response_code( $response );
    $body_res  = (string) wp_remote_retrieve_body( $response );

    // Attempt to decode JSON (proxy should return JSON)
    $json_data = json_decode( $body_res, true );

    // If we cannot even get an HTTP code, treat as connection error
    if ( $http_code <= 0 ) {
        if ( function_exists( 'smg_log_api_error' ) ) {
            smg_log_api_error( 'Proxy HTTP 0 (no response code). URL: ' . $proxy_url, $context_label );
        }

		$fallback_result = smg_maybe_use_direct_gemini_fallback(
			$task_type,
			$input_data,
			$model,
			$context_label,
			'proxy_connection_error',
			$http_code,
			''
		);
		if ( null !== $fallback_result ) {
			return $fallback_result;
		}

        return new WP_Error(
            'provider_unavailable',
            __( 'The AI service did not return a valid HTTP response. Please try again.', 'seo-magico' ),
            [ 'status' => 503, 'retryable' => true, 'request_id' => function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '' ]
        );
    }

    // 7. NON-200 HTTP STATUS: Return a friendly, translatable message
    if ( 200 !== $http_code ) {
        $user_msg = smg__proxy_user_message( $http_code, $json_data, $body_res );
        $request_id = smg__proxy_request_id( $json_data );
        $user_msg = smg__append_request_id_to_message( $user_msg, $request_id );

        if ( function_exists( 'smg_log_api_error' ) ) {
            $raw_snip = smg__proxy_body_snippet_for_logs( $body_res );
            smg_log_api_error(
                'Proxy HTTP ' . $http_code . ': ' . $user_msg . ' | URL: ' . $proxy_url . ' | Body: ' . $raw_snip,
                $context_label
            );
        }

		$fallback_result = smg_maybe_use_direct_gemini_fallback(
			$task_type,
			$input_data,
			$model,
			$context_label,
			'proxy_http_error',
			$http_code,
			$user_msg
		);
		if ( null !== $fallback_result ) {
			return $fallback_result;
		}

        $mapped_code = 429 === $http_code ? 'provider_rate_limited' : ( 504 === $http_code ? 'provider_timeout' : ( 502 === $http_code ? 'provider_invalid_response' : ( $http_code >= 500 ? 'provider_unavailable' : 'proxy_http_error' ) ) );
        $mapped_status = in_array( $http_code, [ 400, 403, 404, 409, 422, 429, 500, 502, 503, 504 ], true ) ? $http_code : ( $http_code >= 500 ? 503 : 400 );
        return new WP_Error( $mapped_code, $user_msg, [ 'status' => $mapped_status, 'retryable' => in_array( $mapped_status, [ 429, 500, 502, 503, 504 ], true ), 'retry_after' => 429 === $mapped_status ? 30 : 0, 'request_id' => $request_id ?: ( function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '' ) ] );
    }

    // 8. VALIDATE JSON SHAPE
    if ( ! is_array( $json_data ) || ! isset( $json_data['success'] ) ) {
        if ( function_exists( 'smg_log_api_error' ) ) {
            $raw_snip = smg__proxy_body_snippet_for_logs( $body_res );
            smg_log_api_error(
                __( 'Invalid JSON response from Proxy.', 'seo-magico' ) . ' | URL: ' . $proxy_url . ' | Body: ' . $raw_snip,
                $context_label
            );
        }

		$fallback_result = smg_maybe_use_direct_gemini_fallback(
			$task_type,
			$input_data,
			$model,
			$context_label,
			'invalid_response',
			$http_code,
			$body_res
		);
		if ( null !== $fallback_result ) {
			return $fallback_result;
		}

        return new WP_Error(
            'provider_invalid_response',
            __( 'Invalid response from the proxy. Please try again.', 'seo-magico' ),
            [ 'status' => 502, 'retryable' => true, 'request_id' => function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '' ]
        );
    }

    // 9. SUCCESS
    if ( true === $json_data['success'] ) {
        if ( ! array_key_exists( 'data', $json_data ) || null === $json_data['data'] || '' === $json_data['data'] ) {
            return new WP_Error(
                'empty_response',
                __( 'The AI service returned an empty response. Please try again.', 'seo-magico' ),
                [ 'status' => 502, 'retryable' => true, 'request_id' => function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '' ]
            );
        }
        return $json_data['data'];
    }

    // 10. AI/PROXY-LEVEL ERROR (success=false but HTTP 200)
    $user_msg = smg__proxy_user_message( 200, $json_data, $body_res );
    $request_id = smg__proxy_request_id( $json_data );
    $user_msg = smg__append_request_id_to_message( $user_msg, $request_id );

    if ( function_exists( 'smg_log_api_error' ) ) {
        smg_log_api_error( 'AI error: ' . $user_msg . ' | URL: ' . $proxy_url, $context_label );
    }

	$fallback_result = smg_maybe_use_direct_gemini_fallback(
		$task_type,
		$input_data,
		$model,
		$context_label,
		'ai_error',
		200,
		$user_msg
	);
	if ( null !== $fallback_result ) {
		return $fallback_result;
	}

    return new WP_Error( 'provider_error', $user_msg, [ 'status' => 502, 'retryable' => true, 'request_id' => $request_id ?: ( function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '' ) ] );

}
