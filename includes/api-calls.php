<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

require_once __DIR__ . '/core/model-presentation.php';
require_once __DIR__ . '/core/gemini-access.php';

if ( ! function_exists( 'smg__proxy_retry_after' ) ) {
	function smg__proxy_retry_after( $json_data, $http_code ) {
		$maximum = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
		$retry   = 0;
		if ( is_array( $json_data ) && isset( $json_data['retry_after'] ) && is_numeric( $json_data['retry_after'] ) ) {
			$retry = max( 0, min( $maximum, absint( $json_data['retry_after'] ) ) );
		}
		return 429 === (int) $http_code && 0 === $retry ? 30 : $retry;
	}
}

if ( ! function_exists( 'smg_compat_strimwidth' ) ) {
	/**
	 * Truncate text safely when the optional mbstring extension is unavailable.
	 * The fallback counts Unicode grapheme clusters; mbstring retains its exact display-width behavior.
	 *
	 * @param string $value     Text to truncate.
	 * @param int    $width     Maximum width.
	 * @param string $trimmarker Marker appended when truncation is needed.
	 * @return string Valid UTF-8 text, or an empty string if invalid input cannot be repaired safely.
	 */
	function smg_compat_strimwidth( $value, $width, $trimmarker = '' ) {
		$value      = (string) $value;
		$width      = max( 0, (int) $width );
		$trimmarker = (string) $trimmarker;

		if ( function_exists( 'mb_strimwidth' ) ) {
			return mb_strimwidth( $value, 0, $width, $trimmarker );
		}

		if ( 1 !== preg_match( '//u', $value ) ) {
			if ( function_exists( 'wp_check_invalid_utf8' ) ) {
				$value = wp_check_invalid_utf8( $value, true );
			}
			if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
				$value = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'UTF-8//IGNORE', (string) $value ) : false;
			}
			if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
				return '';
			}
		}

		if ( 1 !== preg_match( '//u', $trimmarker ) ) {
			$trimmarker = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'UTF-8//IGNORE', $trimmarker ) : '';
			if ( ! is_string( $trimmarker ) || 1 !== preg_match( '//u', $trimmarker ) ) {
				$trimmarker = '';
			}
		}

		if ( false === preg_match_all( '/\X/u', $value, $value_matches ) || false === preg_match_all( '/\X/u', $trimmarker, $marker_matches ) ) {
			return '';
		}

		$characters = $value_matches[0];
		$marker      = $marker_matches[0];
		if ( count( $characters ) <= $width ) {
			return $value;
		}

		$marker_width = count( $marker );
		if ( $marker_width >= $width ) {
			return implode( '', array_slice( $marker, 0, $width ) );
		}

		return implode( '', array_slice( $characters, 0, $width - $marker_width ) ) . $trimmarker;
	}
}

// =============================================================================
// COMMUNICATION FUNCTIONS WITH THE GOOGLE GEMINI API
// =============================================================================

function smg_test_gemini_api( $api_key ) {

  $guard = function_exists( 'smg_ai_operation_guard' ) ? smg_ai_operation_guard( 'gemini_key_test' ) : null;
  if ( is_wp_error( $guard ) ) return $guard;
  if ( function_exists( 'smg_ai_is_cancelled' ) && smg_ai_is_cancelled() ) return smg_ai_cancelled_error();
  $api_key = smg_normalize_gemini_access_key( $api_key );
  if ( ! smg_gemini_access_key_format_valid( $api_key ) ) return new WP_Error( 'invalid_api_key_format', __( 'Copy a complete Gemini API key from Google AI Studio.', 'seo-magico' ), [ 'status' => 400, 'status_code' => 400, 'retryable' => false ] );
  // Provider access can be checked on any host. QA generation remains isolated.
  return smg_vnext_generation_service_enabled() ? SMG_VNext_Client::check_gemini_key( $api_key ) : smg_check_gemini_access_direct( $api_key );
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
		$api_key      = function_exists( 'smg_get_gemini_api_key' ) ? smg_get_gemini_api_key() : '';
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
			// Outside the provisioned QA service, check Google only on an explicit test/save.
			smg_vnext_generation_service_enabled() &&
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
			$http_code  = is_array( $error_data ) ? intval( $error_data['status_code'] ?? $error_data['status'] ?? 0 ) : 0;

			if ( ! in_array( $http_code, [ 400, 401, 403 ], true ) && ! in_array( $error_code, [ 'api_test_failed', 'api_key_missing' ], true ) ) {
				$status = 'unverified';
			}

			$base_message = 'invalid' === $status
				? __( 'The saved value does not look like a valid Gemini API key.', 'seo-magico' )
				: __( 'We could not validate the saved Gemini API key yet.', 'seo-magico' );

			$detail_message = trim( (string) $result->get_error_message() );
			$message        = $detail_message ? $base_message . ' ' . $detail_message : $base_message;

			$saved_key = function_exists( 'smg_get_gemini_api_key' ) ? smg_get_gemini_api_key() : '';
			$state = is_string( $saved_key ) && hash_equals( $saved_key, $api_key )
				? smg_store_gemini_api_validation_state( $api_key, $status, $message )
				: [ 'status' => $status, 'message' => $message ];
			$state['error_code']  = sanitize_key( (string) $error_code );
			$state['http_status'] = $http_code > 0 ? $http_code : ( is_array( $error_data ) && isset( $error_data['status'] ) ? intval( $error_data['status'] ) : 503 );
			$state['retryable']   = is_array( $error_data ) && isset( $error_data['retryable'] ) ? (bool) $error_data['retryable'] : 'unverified' === $status;
			if ( is_array( $error_data ) && ! empty( $error_data['retry_after'] ) ) {
				$state['retry_after'] = absint( $error_data['retry_after'] );
			}
			return $state;
		}

		$saved_key = function_exists( 'smg_get_gemini_api_key' ) ? smg_get_gemini_api_key() : '';
		return is_string( $saved_key ) && hash_equals( $saved_key, $api_key )
			? smg_store_gemini_api_validation_state( $api_key, 'valid', smg_gemini_access_success_message() )
			: [ 'status' => 'valid', 'message' => smg_gemini_access_success_message() ];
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

/**
 * Extract a complete JSON value from a Gemini text response without making up data.
 * Accept optional code fences/prose and only repair unambiguous JSON formatting
 * issues (trailing commas or literal control characters inside quoted strings).
 * Never silently close a truncated object or fabricate missing keys.
 */
function smg_extract_json_from_response( $text ) {
	$text = preg_replace( '/^\xEF\xBB\xBF/', '', trim( (string) $text ) );
	if ( '' === $text || strlen( $text ) > 1048576 ) {
		return null;
	}

	$decode = static function ( $candidate ) {
		$decoded = json_decode( $candidate, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}

		// This is a format-only repair. Never rewrite values or invent missing JSON.
		$repaired = '';
		$in_string = false;
		$escaped = false;
		$length = strlen( $candidate );
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $candidate[ $i ];
			if ( $in_string ) {
				if ( $escaped ) {
					$repaired .= $char;
					$escaped = false;
				} elseif ( '\\' === $char ) {
					$repaired .= $char;
					$escaped = true;
				} elseif ( '"' === $char ) {
					$repaired .= $char;
					$in_string = false;
				} else {
					$ord = ord( $char );
					$repaired .= $ord < 32 ? sprintf( '\\u%04x', $ord ) : $char;
				}
				continue;
			}
			if ( '"' === $char ) {
				$in_string = true;
				$repaired .= $char;
				continue;
			}
			if ( ',' === $char ) {
				$j = $i + 1;
				while ( $j < $length && ctype_space( $candidate[ $j ] ) ) {
					$j++;
				}
				if ( $j < $length && ( '}' === $candidate[ $j ] || ']' === $candidate[ $j ] ) ) {
					continue;
				}
			}
			$repaired .= $char;
		}
		if ( $in_string || $escaped ) {
			return null;
		}
		$decoded = json_decode( $repaired, true );
		return is_array( $decoded ) ? $decoded : null;
	};

	$decoded = $decode( $text );
	if ( is_array( $decoded ) ) {
		return $decoded;
	}

	$candidates = [];
	if ( preg_match_all( '/```(?:json)?\s*([\s\S]*?)\s*```/i', $text, $fences ) ) {
		$candidates = $fences[1];
	}

	// Find complete, balanced top-level objects/arrays; braces inside JSON
	// string values must not be treated as delimiters.
	$length = strlen( $text );
	$start = -1;
	$stack = [];
	$in_string = false;
	$escaped = false;
	for ( $i = 0; $i < $length; $i++ ) {
		$char = $text[ $i ];
		if ( $start < 0 ) {
			if ( '{' === $char || '[' === $char ) {
				$start = $i;
				$stack = [ '{' === $char ? '}' : ']' ];
				$in_string = false;
				$escaped = false;
			}
			continue;
		}
		if ( $in_string ) {
			if ( $escaped ) {
				$escaped = false;
			} elseif ( '\\' === $char ) {
				$escaped = true;
			} elseif ( '"' === $char ) {
				$in_string = false;
			}
			continue;
		}
		if ( '"' === $char ) {
			$in_string = true;
		} elseif ( '{' === $char || '[' === $char ) {
			$stack[] = '{' === $char ? '}' : ']';
		} elseif ( '}' === $char || ']' === $char ) {
			if ( empty( $stack ) || $char !== array_pop( $stack ) ) {
				$start = -1;
				$stack = [];
				continue;
			}
			if ( empty( $stack ) ) {
				$candidates[] = substr( $text, $start, $i - $start + 1 );
				$start = -1;
			}
		}
	}

	foreach ( $candidates as $candidate ) {
		$decoded = $decode( trim( $candidate ) );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}
	}
	return null;
}

if ( ! function_exists( 'smg_get_recommended_gemini_model' ) ) {
	function smg_get_recommended_gemini_model() {
		return 'gemini-3.8-flash';
	}
}

if ( ! function_exists( 'smg_get_gemini_rpm_limit' ) ) {
	function smg_get_gemini_rpm_limit( $model ) {
		$model  = function_exists( 'smg_normalize_gemini_model' ) ? smg_normalize_gemini_model( $model ) : trim( (string) $model );
		$limits = [
			// Project/tier limits vary in Gemini. Keep the local guard conservative;
			// Gemini remains the source of truth and returns 429 when the project limit is lower.
			'gemini-3.8-flash'      => 5,
			'gemini-3.5-flash-lite' => 10,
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
			'gemini-3.7-flash' => 'gemini-3.8-flash',
			'gemini-3.5-flash' => 'gemini-3.6-flash',
			'gemini-3.1-flash-lite-preview' => 'gemini-3.8-flash',
			'gemini-3-flash-preview' => 'gemini-3.8-flash',
			'gemini-1.5-flash' => 'gemini-3.8-flash',
			'gemini-1.5-pro' => 'gemini-3.8-flash',
			'gemini-2.0-flash' => 'gemini-3.8-flash',
			'gemini-2.0-flash-001' => 'gemini-3.8-flash',
			'gemini-2.0-flash-lite' => 'gemini-3.5-flash-lite',
			'gemini-2.0-flash-lite-001' => 'gemini-3.5-flash-lite',
			'gemini-2.0-flash-lite-preview' => 'gemini-3.5-flash-lite',
			'gemini-2.0-flash-lite-preview-02-05' => 'gemini-3.5-flash-lite',
			'gemini-2.5-flash-preview-09-25' => 'gemini-3.8-flash',
			'gemini-2.5-flash-lite-preview-06-17' => 'gemini-3.5-flash-lite',
			'gemini-2.5-flash-lite-preview-09-2025' => 'gemini-3.5-flash-lite',
			'gemini-2.5-pro-preview-03-25' => 'gemini-3.8-flash',
			'gemini-2.5-pro-preview-05-06' => 'gemini-3.8-flash',
			'gemini-2.5-pro-preview-06-05' => 'gemini-3.8-flash',
			'gemini-3-pro-preview' => 'gemini-3.8-flash',
			'gemini-pro-latest' => 'gemini-3.8-flash',
			'gemini-flash-latest' => 'gemini-3.8-flash',
			'gemini-2.5-flash' => 'gemini-3.5-flash-lite',
			'gemini-2.5-flash-lite' => 'gemini-3.5-flash-lite',
			'gemini-2.5-pro' => 'gemini-3.8-flash',
			'gemini-3.1-pro-preview' => 'gemini-3.8-flash',
		];

		return $compat_map[ $model ] ?? $model;
	}
}

if ( ! function_exists( 'smg_get_transient_gemini_fallback_models' ) ) {
	function smg_get_transient_gemini_fallback_models() {
		// Stable Flash generations used only for transient provider failures (5xx/timeouts).
		return [ 'gemini-3.5-flash-lite' ];
	}
}

if ( ! function_exists( 'smg_get_optimize_transient_gemini_fallback_models' ) ) {
	function smg_get_optimize_transient_gemini_fallback_models() {
		/*
		 * Optimize Content needs a resilient text-only path when the recommended
		 * model is temporarily saturated. Keep this list to models already exposed
		 * by SEO Magic's supported-model registry so we never silently route to an
		 * unknown/hidden preview model. This is used only for 503/504/timeouts.
		 */
		return [ 'gemini-3.5-flash-lite' ];
	}
}

function smg_gemini_paid_model_catalog() {
    return [ 'gemini-4-neon' => 'Gemini 4 Neon', 'gemini-4-carbon' => 'Gemini 4 Carbon' ];
}
function smg_gemini_is_paid_model( $model ) {
    return is_string( $model ) && array_key_exists( $model, smg_gemini_paid_model_catalog() );
}

if ( ! function_exists( 'smg_get_available_gemini_models' ) ) {
	function smg_get_available_gemini_models() {
		// These labels describe GOOGLE API billing, not the SEO Magic Free/Pro license.
		// The free quota and individual model access depend on the user's API project.
		return [
			'gemini-4-hydrogen' => 'Gemini 4 Hydrogen',
			'gemini-3.8-flash' => __( 'Gemini 3.8 Flash (Recommended)', 'seo-magico' ),
			'gemini-3.6-flash' => __( 'Gemini 3.6 Flash', 'seo-magico' ),
			'gemini-3.5-flash-lite' => __( 'Gemini 3.5 Flash-Lite (High-volume)', 'seo-magico' ),
			'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite',
		] + smg_gemini_paid_model_catalog();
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
		$migration_key = 'smg_ai_model_catalog_migrated_20261129';

		if ( get_option( $migration_key ) ) {
			return;
		}

		$options = get_option( 'smg_settings', [] );
		if ( ! is_array( $options ) ) {
			$options = [];
		}

		$allowed = smg_get_allowed_gemini_models();
		$raw     = isset( $options['model_selection'] ) ? trim( (string) $options['model_selection'] ) : '';
		$model   = smg_normalize_gemini_model( $raw );
		$options['model_selection'] = in_array( $model, $allowed, true ) ? $model : smg_get_recommended_gemini_model();

		if ( isset( $options['action_models'] ) && is_array( $options['action_models'] ) ) {
			foreach ( $options['action_models'] as $action => $action_model ) {
				if ( '' === trim( (string) $action_model ) ) { unset( $options['action_models'][ $action ] ); continue; }
                $normalized = smg_normalize_gemini_model( $action_model );
				$options['action_models'][ $action ] = in_array( $normalized, $allowed, true ) ? $normalized : $options['model_selection'];
			}
		}

		if ( isset( $options['granular_models'] ) && is_array( $options['granular_models'] ) ) {
			foreach ( $options['granular_models'] as $index => $rule ) {
				if ( ! is_array( $rule ) || empty( $rule['model'] ) ) {
					continue;
				}
				$normalized = smg_normalize_gemini_model( $rule['model'] );
				$options['granular_models'][ $index ]['model'] = in_array( $normalized, $allowed, true ) ? $normalized : $options['model_selection'];
			}
		}

		update_option( 'smg_settings', $options );
		update_option( $migration_key, '1', false );
	}
}
add_action( 'admin_init', 'smg_maybe_migrate_recommended_gemini_model' );

if ( ! function_exists( 'smg_get_action_ai_model' ) ) {
	function smg_get_action_ai_model( $action ) {
        if ( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ) return smg_or_selected_model( $action );
		$action          = sanitize_key( (string) $action );
		$allowed_models  = smg_get_allowed_gemini_models();
		$allowed_actions = smg_get_ai_action_model_fields();

		if ( ! isset( $allowed_actions[ $action ] ) ) {
			return smg_get_default_ai_model();
		}

		$options       = get_option( 'smg_settings', [] );
		$action_models = isset( $options['action_models'] ) && is_array( $options['action_models'] ) ? $options['action_models'] : [];
		$model         = '';

		if ( isset( $action_models[ $action ] ) && '' !== trim( (string) $action_models[ $action ] ) ) {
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

if ( ! function_exists( 'smg_prepare_gemini_payload' ) ) {
	function smg_prepare_gemini_payload( $model, $payload ) {
		$model   = smg_normalize_gemini_model( $model );
		$payload = is_array( $payload ) ? $payload : [];
		$config  = isset( $payload['generationConfig'] ) && is_array( $payload['generationConfig'] ) ? $payload['generationConfig'] : [];

		// Gemini 3.x does not support candidateCount; remove both REST naming forms.
		if ( 0 === strpos( $model, 'gemini-3.' ) ) {
			unset( $config['candidateCount'], $config['candidate_count'] );
			if ( isset( $payload['generationConfig'] ) && is_array( $payload['generationConfig'] ) ) {
				$payload['generationConfig'] = $config;
			}
		}

		if ( in_array( $model, [ 'gemini-3.5-flash-lite', 'gemini-3.6-flash', 'gemini-3.8-flash' ], true ) ) {
			// Google deprecates sampling and numeric thinking-budget fields for these
			// current Gemini 3 models. Keep model defaults unless a supported level is
			// explicitly supplied; numeric budgets cannot be translated safely.
			unset(
				$config['temperature'],
				$config['topP'],
				$config['topK'],
				$config['top_p'],
				$config['top_k'],
				$config['thinkingBudget'],
				$config['thinking_budget']
			);
			if ( isset( $config['thinkingConfig'] ) && is_array( $config['thinkingConfig'] ) ) {
				unset( $config['thinkingConfig']['thinkingBudget'], $config['thinkingConfig']['thinking_budget'] );
				if ( empty( $config['thinkingConfig'] ) ) {
					unset( $config['thinkingConfig'] );
				}
			}

			if ( 'gemini-3.8-flash' === $model ) {
				// Preserve the existing 3.8-specific compatibility behavior.
				/*
				 * This plugin calls the legacy models/*:generateContent endpoint, not the
				 * newer Interactions API. For generateContent, structured JSON belongs in
				 * generationConfig.responseMimeType + generationConfig.responseSchema.
				 * Do NOT translate these fields to responseFormat: that shape belongs to a
				 * different API surface and causes Gemini 3.8 to reject application/json.
				 */
				unset( $config['responseFormat'] );
				$config['thinkingConfig'] = [ 'thinkingLevel' => 'low' ];
			}

			$payload['generationConfig'] = $config;
		}

		return $payload;
	}
}

function smg_call_gemini_api( $model, $payload, $context_for_logging = '' ) {

  $guard = function_exists( 'smg_ai_operation_guard' ) ? smg_ai_operation_guard( 'gemini_direct' ) : null;
  if ( is_wp_error( $guard ) ) return $guard;
  if ( function_exists( 'smg_ai_is_cancelled' ) && smg_ai_is_cancelled() ) return smg_ai_cancelled_error();
  return new WP_Error( 'vnext_direct_gemini_disabled', __( 'Direct Gemini calls are disabled in this isolated VNext package.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] );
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
			$text = '';
			foreach ( $candidate['content']['parts'] as $part ) {
				// Reasoning/thought parts are not the final JSON output.
				if ( ! empty( $part['thought'] ) ) {
					continue;
				}
				if ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
					$text .= $part['text'];
				}
			}
			if ( '' !== trim( $text ) ) {
				return $text;
			}
		}
		return '';
	}
}

if ( ! function_exists( 'smg_get_default_optimize_prompt_text' ) ) {
	function smg_get_default_optimize_prompt_text() {
return '';
	}
}


if ( ! function_exists( 'smg_build_direct_gemini_fallback_prompt' ) ) {
	function smg_build_direct_gemini_fallback_prompt( $task_type, $input_data ) {
return null;
	}
}

if ( ! function_exists( 'smg_is_transient_gemini_error' ) ) {
	function smg_is_transient_gemini_error( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return false;
		}

		$data   = $error->get_error_data();
		$data   = is_array( $data ) ? $data : [];
		$status = isset( $data['status'] ) ? (int) $data['status'] : ( isset( $data['status_code'] ) ? (int) $data['status_code'] : 0 );

		// Authentication, permission and quota/rate-limit errors require user action.
		if ( in_array( $status, [ 401, 403, 429 ], true ) || 'gemini_quota_exceeded' === $error->get_error_code() ) {
			return false;
		}

		if ( $status >= 500 && $status <= 599 ) {
			return true;
		}

		if ( in_array( $error->get_error_code(), [ 'provider_unavailable', 'provider_timeout', 'ai_timeout' ], true ) ) {
			return true;
		}

		$message = strtolower( (string) $error->get_error_message() );
		foreach ( [ 'high demand', 'temporarily unavailable', 'temporary unavailable', 'service unavailable', 'overloaded', 'try again later', 'timed out', 'timeout' ] as $needle ) {
			if ( false !== strpos( $message, $needle ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'smg_call_gemini_api_with_short_503_retries' ) ) {
	/**
	 * Retry a direct Gemini request only for short-lived 503/high-demand failures.
	 *
	 * This is intentionally narrower than the generic transient classifier: an
	 * interactive WordPress AJAX request must not sit through repeated 75-second
	 * network timeouts, and auth/quota/client errors must remain visible to the user.
	 * Google recommends exponential backoff for 503 UNAVAILABLE responses.
	 *
	 * @param string $model               Gemini model id.
	 * @param array  $payload             generateContent payload.
	 * @param string $context_for_logging Human-readable operation label.
	 * @param int    $max_attempts         Total attempts, including the first one.
	 * @return array|WP_Error
	 */
	function smg_call_gemini_api_with_short_503_retries( $model, $payload, $context_for_logging = '', $max_attempts = 3 ) {
return new WP_Error( 'vnext_direct_gemini_disabled', __( 'Direct Gemini retries are disabled in this isolated VNext package.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] );
	}
}

if ( ! function_exists( 'smg_call_direct_gemini_fallback' ) ) {
	function smg_call_direct_gemini_fallback( $task_type, $input_data, $model, $context_label ) {
return new WP_Error( 'vnext_direct_fallback_disabled', __( 'Direct Gemini generation is disabled in this isolated VNext package.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] );
	}
}

if ( ! function_exists( 'smg_maybe_use_direct_gemini_fallback' ) ) {
	function smg_maybe_use_direct_gemini_fallback( $task_type, $input_data, $model, $context_label, $reason_code = '', $http_code = 0, $user_message = '' ) {
return new WP_Error( 'vnext_direct_fallback_disabled', __( 'Direct Gemini generation is disabled in this isolated VNext package.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] );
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

	$elementor_text = function_exists( 'smg_elementor_metadata_text' ) ? smg_elementor_metadata_text( $post->ID ) : '';
	if ( '' !== $elementor_text ) {
		foreach ( explode( "\n", $elementor_text ) as $widget_text ) {
			if ( '' !== $widget_text && false === strpos( $post_body, $widget_text ) ) { $post_body = trim( $post_body . ' ' . $widget_text ); }
		}
	}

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
		// The Worker handles limited context; only send factual source data here.
		$content_for_analysis = 'Title: ' . $post_title;
	}

	$generation_mode = isset( $generation_args['generation_mode'] ) && 'regenerate' === sanitize_key( (string) $generation_args['generation_mode'] ) ? 'regenerate' : 'generate';
	$current_values  = isset( $generation_args['current_metadata'] ) && is_array( $generation_args['current_metadata'] ) ? $generation_args['current_metadata'] : [];
	$post_fields     = [ 'meta_title', 'meta_description', 'og_title', 'og_description', 'twitter_title', 'twitter_description' ];

	// Metadata editorial instructions, including regenerate/limited-context rules,
	// are exclusively built by the Cloudflare Metadata Worker.
	$proxy_data = [
		'content'          => $content_for_analysis,
		'language'         => $language,
		'site_name'        => $site_name,
		'site_topic'       => $site_topic,
		'content_type'     => $post->post_type,
		'content_label'    => $type_label,
		'prompt_profile'   => 'post',
		'context_quality'  => $has_useful_content ? 'full' : 'title_only',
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
		$context_file_name_info = sanitize_text_field( $file_name );
	}

	if ( ! $file_path || ! file_exists( $file_path ) ) {
		return new WP_Error( 'file_not_found', __( 'Image file not found.', 'seo-magico' ) );
	}

	$prepared_image = function_exists( 'smg_prepare_image_for_ai' )
		? smg_prepare_image_for_ai( $file_path, $attachment_id )
		: new WP_Error( 'image_preparation_unavailable', __( 'SEO Magic could not prepare this image for AI analysis.', 'seo-magico' ) );

	if ( is_wp_error( $prepared_image ) ) {
		return $prepared_image;
	}

	$image_data = $prepared_image['image_data'];
	$mime_type  = $prepared_image['mime_type'];

	$base64_image = base64_encode( $image_data );
	unset( $image_data, $prepared_image );

	$context = smg_get_image_context( $attachment_id );
	$context_prompt_part = '';
	if ( ! empty( $site_topic ) ) {
		$context_prompt_part .= "Website topic: {$site_topic}\n";
	}
	if ( ! empty( $context['post_title'] ) ) {
		$context_prompt_part .= "Related article title: {$context['post_title']}\n";
	}
	if ( ! empty( $context['seo_keywords'] ) ) {
		$context_prompt_part .= "Related article keywords: {$context['seo_keywords']}\n";
	}
	if ( ! empty( $image_title ) && 'Imagen' !== $image_title && function_exists( 'smg_is_human_readable' ) && smg_is_human_readable( $image_title ) ) {
		$safe_image_title     = str_replace( "'", "\'", $image_title );
		$context_prompt_part .= "Current image title: {$safe_image_title}\n";
	}
	if ( ! empty( $context_file_name_info ) ) {
		$context_prompt_part .= $context_file_name_info;
	}

	$generation_mode = isset( $generation_args['generation_mode'] ) ? sanitize_key( (string) $generation_args['generation_mode'] ) : 'generate';
	$image_fields    = [ 'title', 'alt_text', 'caption', 'description' ];
	$current_values  = isset( $generation_args['current_metadata'] ) && is_array( $generation_args['current_metadata'] ) ? $generation_args['current_metadata'] : [];
	// VNext service owns regeneration instructions; only current metadata is factual context.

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
	$final_title = smg_compat_strimwidth( trim( $final_title ), 100, '...' );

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
	$error_message = is_scalar( $error_message ) ? (string) $error_message : '';
	$http_code     = 0;
	if ( preg_match( '/(?:HTTP\s+|\()([1-5][0-9]{2})(?:\)|\b)/i', $error_message, $matches ) ) {
		$http_code = (int) $matches[1];
	}

	$operation  = sanitize_text_field( wp_strip_all_tags( (string) $context ) );
	$request_id = function_exists( 'smg_ai_get_request_id' ) ? smg_ai_get_request_id() : '';
	$error_type = $http_code ? 'provider_http_error' : 'provider_error';

	if ( function_exists( 'smg_ai_log_event' ) && ( ! function_exists( 'smg_ai_is_logging_enabled' ) || smg_ai_is_logging_enabled() ) ) {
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
	$safe_reason = sanitize_text_field( wp_strip_all_tags( $error_message ) );
	$safe_reason = function_exists( 'mb_substr' ) ? mb_substr( $safe_reason, 0, 300, 'UTF-8' ) : substr( $safe_reason, 0, 300 );
	$display_message = sprintf(
		/* translators: %s: Technical request ID. */
		__( 'AI request failed. Request ID: %s', 'seo-magico' ),
		$request_id ?: __( 'not available', 'seo-magico' )
	);
	if ( '' !== $safe_reason ) {
		$display_message .= ' — ' . $safe_reason;
	}

	array_unshift(
		$errors,
		[
			'message' => $display_message,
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

// Legacy production Worker URLs are deliberately absent from the isolated VNext package.

/**
 * Content Assistant v2 QA is intentionally opt-in and has no built-in URL or
 * secret. Existing released installations therefore keep their current
 * transport and production Workers unchanged until a staging endpoint is
 * explicitly configured outside the plugin.
 */
if ( ! defined( 'SMG_ASSISTANT_V2_QA_CONTRACT' ) ) {
	define( 'SMG_ASSISTANT_V2_QA_CONTRACT', 'smg-content-assist-v2-qa' );
}

if ( ! function_exists( 'smg_assistant_v2_qa_enabled' ) ) {
	function smg_assistant_v2_qa_enabled() {

  $enabled = defined( 'SMG_VNEXT_PACKAGE' ) && true === SMG_VNEXT_PACKAGE
    && class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::is_enabled();
  return $enabled && (bool) apply_filters( 'smg_assistant_v2_qa_enabled', $enabled );
	}
}

if ( ! function_exists( 'smg_assistant_single_pass_enabled' ) ) {
	function smg_assistant_single_pass_enabled() {
		if ( ! smg_assistant_v2_qa_enabled() ) return false;
        if ( SMG_VNext_Client::openrouter_selected() && SMG_VNext_Commercial_Client::configured() && SMG_VNext_Commercial_Client::connected() ) return true;
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		return in_array( $host, [ 'lofty-bisque-sparrow-52.hostingersite.com', 'verlo.com.ar', 'www.verlo.com.ar' ], true );
	}
}

if ( ! function_exists( 'smg_get_assistant_v2_qa_url' ) ) {
	function smg_get_assistant_v2_qa_url() {
return ''; // QA package uses only the authenticated VNext service map.
	}
}

if ( ! function_exists( 'smg_get_assistant_v2_qa_token' ) ) {
	function smg_get_assistant_v2_qa_token() {
return ''; // No static Assistant bearer is shipped in the QA package.
	}
}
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
 * Calls the isolated Content Assistant v2 QA Worker.
 *
 * This transport is deliberately fail-closed: when the QA flag is enabled it
 * never falls back to the legacy Assistant Worker or to distributed prompt
 * text. Production remains unchanged because the flag defaults to disabled
 * and the endpoint/token must be supplied outside the plugin.
 *
 * @param string $stage          blueprint|rewrite.
 * @param array  $input_data     Prompt-free structured input.
 * @param string $model_override Optional model name.
 * @param int    $timeout_override Optional per-call timeout in seconds.
 * @return array|WP_Error
 */
if ( ! function_exists( 'smg_call_assistant_v2_qa' ) ) {
	function smg_call_assistant_v2_qa( $stage, $input_data, $model_override = '', $timeout_override = 0, &$qa_diagnostics = null ) {
  $qa_diagnostics = null;

  $guard = function_exists( 'smg_ai_operation_guard' ) ? smg_ai_operation_guard( 'content_assist' ) : null;
  if ( is_wp_error( $guard ) ) return $guard;
  if ( function_exists( 'smg_ai_is_cancelled' ) && smg_ai_is_cancelled() ) return smg_ai_cancelled_error();
  if ( ! smg_assistant_v2_qa_enabled() ) return new WP_Error( 'vnext_qa_not_enabled', __( 'The Content Assistant service is not connected.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] );
  $stage = sanitize_key( (string) $stage );
  if ( ! in_array( $stage, [ 'blueprint', 'rewrite', 'optimize' ], true ) ) return new WP_Error( 'assistant_v2_invalid_stage', __( 'Invalid Content Assistant stage.', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] );
  $input_data = is_array( $input_data ) ? $input_data : [];
  // The operation is already encoded in $stage. Do not forward the legacy dispatch marker.
  if ( array_key_exists( 'assist_action', $input_data ) ) {
    $expected_action = 'blueprint' === $stage ? 'optimize_blueprint' : 'optimize';
    if ( $expected_action !== $input_data['assist_action'] ) return new WP_Error( 'assistant_v2_invalid_action', __( 'Invalid Content Assistant action.', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] );
    unset( $input_data['assist_action'] );
  }
  // Preserve the existing call signature when diagnostics are not requested.
  if ( func_num_args() < 5 ) return SMG_VNext_Client::request( 'assistant', $stage, $input_data, $model_override, $timeout_override );
  return SMG_VNext_Client::request( 'assistant', $stage, $input_data, $model_override, $timeout_override, $qa_diagnostics );
	}
}

/**
 * Main function to call the AI Proxy.
 */
function smg_call_ai_proxy( $task_type, $input_data, $model_override = '' ) {

  $guard = function_exists( 'smg_ai_operation_guard' ) ? smg_ai_operation_guard( $task_type ) : null;
  if ( is_wp_error( $guard ) ) return $guard;
  if ( function_exists( 'smg_ai_is_cancelled' ) && smg_ai_is_cancelled() ) return smg_ai_cancelled_error();
  if ( class_exists( 'SMG_VNext_Commercial_Client' ) && SMG_VNext_Commercial_Client::configured() && ! SMG_VNext_Commercial_Client::disconnected() && ! SMG_VNext_Commercial_Client::connected() ) {
    $connection = SMG_VNext_Commercial_Client::connect();
    if ( is_wp_error( $connection ) ) return $connection;
  }
  if ( ! defined( 'SMG_VNEXT_PACKAGE' ) || true !== SMG_VNEXT_PACKAGE || ! class_exists( 'SMG_VNext_Client' ) || ! SMG_VNext_Client::is_enabled() ) {
    return new WP_Error( 'vnext_qa_not_enabled', __( 'The SEO Magic service is not connected. Check your service connection and try again.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] );
  }
  return SMG_VNext_Client::request_legacy( $task_type, $input_data, $model_override );
	}
