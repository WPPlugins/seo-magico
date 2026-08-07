<?php
/**
 * Shared AI operation coordination, locking and AJAX error helpers.
 *
 * @package SEO_Magic
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'SMG_AI_Operation_Guard' ) ) {
	class SMG_AI_Operation_Guard {
		private $active = false;

		public function __construct( $operation ) {
			$result = smg_ai_enter_operation( $operation );
			if ( is_wp_error( $result ) ) {
				$this->active = $result;
				return;
			}
			$this->active = true;
		}

		public function get_error() {
			return is_wp_error( $this->active ) ? $this->active : null;
		}

		public function __destruct() {
			if ( true === $this->active ) {
				smg_ai_leave_operation();
			}
		}
	}
}

if ( ! function_exists( 'smg_ai_generate_id' ) ) {
	function smg_ai_generate_id( $prefix = 'smg' ) {
		$uuid = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( '', true );
		return sanitize_key( $prefix . '-' . $uuid );
	}
}

if ( ! function_exists( 'smg_ai_request_value' ) ) {
	function smg_ai_request_value( $key, $default = '' ) {
		if ( ! isset( $_REQUEST[ $key ] ) || is_array( $_REQUEST[ $key ] ) ) {
			return $default;
		}
		return sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) );
	}
}

if ( ! function_exists( 'smg_ai_get_request_id' ) ) {
	function smg_ai_get_request_id() {
		if ( ! empty( $GLOBALS['smg_ai_request_id'] ) ) {
			return $GLOBALS['smg_ai_request_id'];
		}

		$request_id = smg_ai_request_value( 'request_id' );
		if ( '' === $request_id ) {
			$request_id = smg_ai_generate_id( 'req' );
		}

		$GLOBALS['smg_ai_request_id'] = substr( sanitize_key( $request_id ), 0, 80 );
		return $GLOBALS['smg_ai_request_id'];
	}
}

if ( ! function_exists( 'smg_ai_get_operation_id' ) ) {
	function smg_ai_get_operation_id() {
		if ( ! empty( $GLOBALS['smg_ai_operation_id'] ) ) {
			return $GLOBALS['smg_ai_operation_id'];
		}

		$operation_id = smg_ai_request_value( 'operation_id' );
		if ( '' === $operation_id ) {
			$operation_id = smg_ai_generate_id( 'op' );
		}

		$GLOBALS['smg_ai_operation_id'] = substr( sanitize_key( $operation_id ), 0, 100 );
		return $GLOBALS['smg_ai_operation_id'];
	}
}

if ( ! function_exists( 'smg_ai_get_resource_id' ) ) {
	function smg_ai_get_resource_id() {
		$keys = [ 'post_id', 'product_id', 'attachment_id', 'archive_id', 'item_id' ];
		foreach ( $keys as $key ) {
			$value = smg_ai_request_value( $key );
			if ( '' !== $value && 0 < absint( $value ) ) {
				$prefix = ( 'archive_id' === $key ) ? 'archive-' . smg_ai_request_value( 'archive_type', 'item' ) : str_replace( '_id', '', $key );
				return sanitize_key( $prefix ) . '-' . absint( $value );
			}
		}

		if ( ! empty( $GLOBALS['smg_ai_resource_context'] ) ) {
			return sanitize_key( $GLOBALS['smg_ai_resource_context'] );
		}

		return 'site';
	}
}

if ( ! function_exists( 'smg_ai_set_resource_context' ) ) {
	function smg_ai_set_resource_context( $resource_type, $resource_id ) {
		$resource_type = sanitize_key( $resource_type );
		$resource_id   = absint( $resource_id );
		if ( $resource_type && $resource_id ) {
			$GLOBALS['smg_ai_resource_context'] = $resource_type . '-' . $resource_id;
		}
	}
}

if ( ! function_exists( 'smg_ai_get_operation_name' ) ) {
	function smg_ai_get_operation_name( $fallback = 'ai_request' ) {
		$requested = smg_ai_request_value( 'smg_ai_operation' );
		if ( '' !== $requested ) {
			return substr( sanitize_key( $requested ), 0, 80 );
		}

		$action = smg_ai_request_value( 'action' );
		if ( '' !== $action ) {
			return substr( sanitize_key( $action ), 0, 80 );
		}

		return substr( sanitize_key( $fallback ), 0, 80 );
	}
}

if ( ! function_exists( 'smg_ai_get_lock_ttl' ) ) {
	function smg_ai_get_lock_ttl( $operation ) {
		$ttl = (int) apply_filters( 'smg_ai_lock_ttl', 180, $operation );
		return max( 30, min( 600, $ttl ) );
	}
}

if ( ! function_exists( 'smg_ai_get_global_limit' ) ) {
	function smg_ai_get_global_limit() {
		$limit = (int) apply_filters( 'smg_ai_global_concurrency_limit', 2 );
		return max( 1, min( 20, $limit ) );
	}
}

if ( ! function_exists( 'smg_ai_option_name' ) ) {
	function smg_ai_option_name( $scope, $identity ) {
		return 'smg_ai_lock_' . sanitize_key( $scope ) . '_' . substr( hash( 'sha256', (string) $identity ), 0, 32 );
	}
}

if ( ! function_exists( 'smg_ai_is_expired_lock' ) ) {
	function smg_ai_is_expired_lock( $value ) {
		return ! is_array( $value ) || empty( $value['expires_at'] ) || (int) $value['expires_at'] <= time();
	}
}

if ( ! function_exists( 'smg_ai_read_option_direct' ) ) {
	function smg_ai_read_option_direct( $option_name ) {
		global $wpdb;
		$option_name = sanitize_key( (string) $option_name );
		if ( '' === $option_name || ! isset( $wpdb ) || empty( $wpdb->options ) ) {
			return null;
		}

		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $option_name ) );
		if ( null === $raw ) {
			wp_cache_delete( $option_name, 'options' );
			return null;
		}

		return maybe_unserialize( $raw );
	}
}

if ( ! function_exists( 'smg_ai_delete_option_if_value' ) ) {
	function smg_ai_delete_option_if_value( $option_name, $expected_value ) {
		global $wpdb;
		$option_name = sanitize_key( (string) $option_name );
		if ( '' === $option_name || ! isset( $wpdb ) || empty( $wpdb->options ) ) {
			return false;
		}

		$deleted = (bool) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
				$option_name,
				maybe_serialize( $expected_value )
			)
		);
		wp_cache_delete( $option_name, 'options' );
		return $deleted;
	}
}

if ( ! function_exists( 'smg_ai_insert_option_lock' ) ) {
	function smg_ai_insert_option_lock( $option_name, $payload ) {
		global $wpdb;
		$option_name = sanitize_key( (string) $option_name );
		if ( '' === $option_name || ! isset( $wpdb ) || empty( $wpdb->options ) ) {
			return false;
		}

		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)",
				$option_name,
				maybe_serialize( $payload ),
				'no'
			)
		);
		wp_cache_delete( $option_name, 'options' );
		return 1 === (int) $inserted;
	}
}

if ( ! function_exists( 'smg_ai_claim_option_lock' ) ) {
	function smg_ai_claim_option_lock( $option_name, $payload ) {
		$option_name = sanitize_key( (string) $option_name );
		if ( '' === $option_name ) {
			return false;
		}

		if ( smg_ai_insert_option_lock( $option_name, $payload ) ) {
			return true;
		}

		$existing = smg_ai_read_option_direct( $option_name );
		if ( smg_ai_is_expired_lock( $existing ) && smg_ai_delete_option_if_value( $option_name, $existing ) ) {
			return smg_ai_insert_option_lock( $option_name, $payload );
		}

		return false;
	}
}

if ( ! function_exists( 'smg_ai_release_lock_record' ) ) {
	function smg_ai_release_lock_record( $record ) {
		if ( empty( $record['option'] ) || empty( $record['token'] ) ) {
			return;
		}

		$current = smg_ai_read_option_direct( $record['option'] );
		if ( is_array( $current ) && ! empty( $current['token'] ) && hash_equals( (string) $current['token'], (string) $record['token'] ) ) {
			smg_ai_delete_option_if_value( $record['option'], $current );
		}
	}
}

if ( ! function_exists( 'smg_ai_error_payload' ) ) {
	function smg_ai_error_payload( $error_code, $message, $args = [] ) {
		$defaults = [
			'retryable'  => false,
			'retry_after' => 0,
			'request_id' => smg_ai_get_request_id(),
		];
		$args = wp_parse_args( is_array( $args ) ? $args : [], $defaults );

		$payload = [
			'error_code' => sanitize_key( $error_code ),
			'message'    => sanitize_text_field( $message ),
			'retryable'  => (bool) $args['retryable'],
			'request_id' => sanitize_text_field( $args['request_id'] ),
		];

		if ( 0 < (int) $args['retry_after'] ) {
			$payload['retry_after'] = (int) $args['retry_after'];
		}

		return $payload;
	}
}

if ( ! function_exists( 'smg_ai_error_status' ) ) {
	function smg_ai_error_status( $error_code, $error_data = [] ) {
		if ( is_array( $error_data ) && ! empty( $error_data['status'] ) ) {
			return (int) $error_data['status'];
		}

		$map = [
			'invalid_request'             => 400,
			'invalid_parameter'           => 400,
			'invalid_argument'            => 400,
			'invalid_post'                => 400,
			'invalid_term'                => 400,
			'invalid_author'              => 400,
			'invalid_archive_type'        => 400,
			'invalid_task_type'           => 400,
			'missing_api_key'             => 400,
			'api_key_missing'             => 400,
			'nonce_invalid'               => 403,
			'permission_denied'           => 403,
			'pro_required'                => 403,
			'license_inactive'            => 403,
			'ai_resource_busy'            => 409,
			'ai_user_busy'                => 409,
			'operation_cancelled'         => 409,
			'no_content'                  => 422,
			'missing_content'             => 422,
			'empty_content'               => 422,
			'file_not_found'              => 422,
			'empty_image_data'            => 422,
			'invalid_image_type'           => 422,
			'image_preparation_unavailable' => 422,
			'image_conversion_unavailable'  => 422,
			'image_resize_failed'            => 422,
			'image_conversion_failed'        => 422,
			'image_temp_file_failed'         => 500,
			'image_payload_too_large'        => 413,
			'smg_insufficient_archive_context' => 422,
			'ai_global_limit'             => 429,
			'rate_limit_exceeded'         => 429,
			'rate_limit_lock_timeout'     => 429,
			'gemini_quota_exceeded'       => 429,
			'provider_rate_limited'       => 429,
			'invalid_response'            => 502,
			'gemini_empty_response'       => 502,
			'smg_empty_ai_archive_response' => 502,
			'provider_invalid_response'   => 502,
			'empty_response'              => 502,
			'proxy_connection_error'      => 503,
			'provider_unavailable'        => 503,
			'ai_timeout'                  => 504,
			'provider_timeout'            => 504,
		];

		return isset( $map[ $error_code ] ) ? $map[ $error_code ] : 500;
	}
}

if ( ! function_exists( 'smg_ai_normalize_error' ) ) {
	function smg_ai_normalize_error( $error, $fallback_code = 'internal_error', $fallback_message = '' ) {
		if ( is_wp_error( $error ) ) {
			$code    = sanitize_key( $error->get_error_code() ?: $fallback_code );
			$message = $error->get_error_message();
			$data    = $error->get_error_data();
			$data    = is_array( $data ) ? $data : [];
		} elseif ( is_array( $error ) ) {
			$code    = sanitize_key( $error['error_code'] ?? $fallback_code );
			$message = (string) ( $error['message'] ?? $fallback_message );
			$data    = $error;
		} else {
			$code    = sanitize_key( $fallback_code );
			$message = is_string( $error ) && '' !== trim( $error ) ? $error : $fallback_message;
			$data    = [];
		}

		if ( '' === trim( $message ) ) {
			$message = __( 'SEO Magic could not complete the request.', 'seo-magico' );
		}

		$status      = smg_ai_error_status( $code, $data );
		$retryable   = isset( $data['retryable'] ) ? (bool) $data['retryable'] : in_array( $status, [ 409, 429, 502, 503, 504 ], true );
		$retry_after = isset( $data['retry_after'] ) ? absint( $data['retry_after'] ) : ( in_array( $status, [ 409, 429 ], true ) ? 5 : 0 );
		$request_id  = ! empty( $data['request_id'] ) ? sanitize_text_field( $data['request_id'] ) : smg_ai_get_request_id();

		return [
			'status'  => $status,
			'payload' => smg_ai_error_payload(
				$code,
				$message,
				[
					'retryable'  => $retryable,
					'retry_after' => $retry_after,
					'request_id' => $request_id,
				]
			),
		];
	}
}

if ( ! function_exists( 'smg_send_ajax_error' ) ) {
	function smg_send_ajax_error( $error, $status_code = 0 ) {
		$normalized = smg_ai_normalize_error( $error );
		$status     = $status_code ? (int) $status_code : (int) $normalized['status'];
		wp_send_json_error( $normalized['payload'], $status );
	}
}

if ( ! function_exists( 'smg_ai_is_logging_enabled' ) ) {
	function smg_ai_is_logging_enabled() {
		$debug_log = defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		$diagnostic = 'yes' === get_option( 'smg_diagnostics_enabled', 'no' );
		return (bool) apply_filters( 'smg_ai_logging_enabled', $debug_log || $diagnostic );
	}
}

if ( ! function_exists( 'smg_ai_log_event' ) ) {
	function smg_ai_log_event( $event, $context = [] ) {
		if ( ! smg_ai_is_logging_enabled() ) {
			return;
		}

		$allowed = [ 'operation', 'user_id', 'resource_id', 'duration_ms', 'http_code', 'error_type', 'lock_state', 'request_id' ];
		$safe    = [];
		foreach ( $allowed as $key ) {
			if ( isset( $context[ $key ] ) && ! is_array( $context[ $key ] ) && ! is_object( $context[ $key ] ) ) {
				$safe[ $key ] = sanitize_text_field( (string) $context[ $key ] );
			}
		}
		$safe['memory_mb'] = round( memory_get_usage( true ) / 1048576, 2 );
		$safe['event']     = sanitize_key( $event );
		$safe['request_id'] = $safe['request_id'] ?? smg_ai_get_request_id();

		error_log( '[SEO Magic AI] ' . wp_json_encode( $safe ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

if ( ! function_exists( 'smg_ai_acquire_lock_set' ) ) {
	function smg_ai_acquire_lock_set( $operation ) {
		$user_id      = get_current_user_id();
		$resource_id  = smg_ai_get_resource_id();
		$request_id   = smg_ai_get_request_id();
		$operation_id = smg_ai_get_operation_id();
		$ttl          = smg_ai_get_lock_ttl( $operation );
		$token        = smg_ai_generate_id( 'owner' );
		$now          = time();
		$payload      = [
			'user_id'      => (int) $user_id,
			'resource_id'  => $resource_id,
			'operation'    => $operation,
			'token'        => $token,
			'timestamp'    => $now,
			'expires_at'   => $now + $ttl,
			'ttl'          => $ttl,
			'request_id'   => $request_id,
			'operation_id' => $operation_id,
		];
		$locks = [];

		$resource_option = smg_ai_option_name( 'resource', $resource_id );
		if ( ! smg_ai_claim_option_lock( $resource_option, $payload ) ) {
			return new WP_Error(
				'ai_resource_busy',
				__( 'SEO Magic is already processing this content. Please wait for it to finish.', 'seo-magico' ),
				[ 'status' => 409, 'retryable' => true, 'retry_after' => 5, 'request_id' => $request_id ]
			);
		}
		$locks[] = [ 'option' => $resource_option, 'token' => $token ];

		$user_identity = 0 < $user_id ? (string) $user_id : 'system';
		$user_option   = smg_ai_option_name( 'user', $user_identity );
		if ( ! smg_ai_claim_option_lock( $user_option, $payload ) ) {
			foreach ( array_reverse( $locks ) as $record ) {
				smg_ai_release_lock_record( $record );
			}
			return new WP_Error(
				'ai_user_busy',
				__( 'SEO Magic is already processing another request. Please wait for it to finish.', 'seo-magico' ),
				[ 'status' => 409, 'retryable' => true, 'retry_after' => 5, 'request_id' => $request_id ]
			);
		}
		$locks[] = [ 'option' => $user_option, 'token' => $token ];

		$slot_claimed = false;
		$limit        = smg_ai_get_global_limit();
		for ( $slot = 1; $slot <= $limit; $slot++ ) {
			$slot_option = 'smg_ai_lock_slot_' . $slot;
			if ( smg_ai_claim_option_lock( $slot_option, $payload ) ) {
				$locks[]     = [ 'option' => $slot_option, 'token' => $token ];
				$slot_claimed = true;
				break;
			}
		}

		if ( ! $slot_claimed ) {
			foreach ( array_reverse( $locks ) as $record ) {
				smg_ai_release_lock_record( $record );
			}
			return new WP_Error(
				'ai_global_limit',
				__( 'SEO Magic has reached the site-wide AI request limit. Please try again shortly.', 'seo-magico' ),
				[ 'status' => 429, 'retryable' => true, 'retry_after' => 10, 'request_id' => $request_id ]
			);
		}

		return [
			'locks'        => $locks,
			'payload'      => $payload,
			'started_at'   => microtime( true ),
			'released'     => false,
		];
	}
}

if ( ! function_exists( 'smg_ai_release_current_operation' ) ) {
	function smg_ai_release_current_operation( $lock_state = 'released' ) {
		$context = isset( $GLOBALS['smg_ai_operation_context'] ) && is_array( $GLOBALS['smg_ai_operation_context'] ) ? $GLOBALS['smg_ai_operation_context'] : [];
		if ( empty( $context ) || ! empty( $context['released'] ) ) {
			return;
		}

		foreach ( array_reverse( $context['locks'] ) as $record ) {
			smg_ai_release_lock_record( $record );
		}

		if ( array_key_exists( 'ignore_user_abort_previous', $context ) && function_exists( 'ignore_user_abort' ) ) {
			ignore_user_abort( (bool) $context['ignore_user_abort_previous'] );
		}

		$duration = isset( $context['started_at'] ) ? (int) round( ( microtime( true ) - $context['started_at'] ) * 1000 ) : 0;
		smg_ai_log_event(
			'lock_released',
			[
				'operation'   => $context['payload']['operation'] ?? '',
				'user_id'     => $context['payload']['user_id'] ?? 0,
				'resource_id' => $context['payload']['resource_id'] ?? '',
				'duration_ms' => $duration,
				'lock_state'  => $lock_state,
				'request_id'  => $context['payload']['request_id'] ?? '',
			]
		);

		$context['released'] = true;
		$GLOBALS['smg_ai_operation_context'] = $context;
		$GLOBALS['smg_ai_operation_depth']   = 0;
	}
}

if ( ! function_exists( 'smg_ai_is_fatal_error_type' ) ) {
	function smg_ai_is_fatal_error_type( $type ) {
		return in_array( (int) $type, [ E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ], true );
	}
}

if ( ! function_exists( 'smg_ai_emit_fatal_json' ) ) {
	function smg_ai_emit_fatal_json( $message = '' ) {
		if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() || headers_sent() ) {
			return;
		}

		while ( ob_get_level() > 0 ) {
			@ob_end_clean(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$status  = 500;
		$payload = smg_ai_error_payload(
			'internal_error',
			$message ? $message : __( 'SEO Magic encountered an internal error while processing the AI request.', 'seo-magico' ),
			[ 'retryable' => false, 'request_id' => smg_ai_get_request_id() ]
		);
		status_header( $status );
		header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset', 'UTF-8' ) );
		echo wp_json_encode( [ 'success' => false, 'data' => $payload ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

if ( ! function_exists( 'smg_ai_unhandled_exception_handler' ) ) {
	function smg_ai_unhandled_exception_handler( $throwable ) {
		smg_ai_log_event(
			'unhandled_exception',
			[
				'operation'  => smg_ai_get_operation_name(),
				'user_id'    => get_current_user_id(),
				'resource_id'=> smg_ai_get_resource_id(),
				'error_type' => is_object( $throwable ) ? get_class( $throwable ) : 'throwable',
				'lock_state' => 'exception',
				'request_id' => smg_ai_get_request_id(),
			]
		);
		smg_ai_release_current_operation( 'exception' );
		smg_ai_emit_fatal_json();
		exit;
	}
}

if ( ! function_exists( 'smg_ai_shutdown_release' ) ) {
	function smg_ai_shutdown_release() {
		$last_error = error_get_last();
		$is_fatal   = is_array( $last_error ) && smg_ai_is_fatal_error_type( $last_error['type'] ?? 0 );
		smg_ai_release_current_operation( $is_fatal ? 'fatal' : 'shutdown' );
		if ( $is_fatal ) {
			smg_ai_log_event(
				'fatal_error',
				[
					'operation'  => smg_ai_get_operation_name(),
					'user_id'    => get_current_user_id(),
					'resource_id'=> smg_ai_get_resource_id(),
					'error_type' => 'php_fatal',
					'lock_state' => 'fatal',
					'request_id' => smg_ai_get_request_id(),
				]
			);
			smg_ai_emit_fatal_json();
		}
	}
}

if ( ! function_exists( 'smg_ai_enter_operation' ) ) {
	function smg_ai_enter_operation( $fallback_operation = 'ai_request' ) {
		if ( ! empty( $GLOBALS['smg_ai_operation_context'] ) && empty( $GLOBALS['smg_ai_operation_context']['released'] ) ) {
			$GLOBALS['smg_ai_operation_depth'] = isset( $GLOBALS['smg_ai_operation_depth'] ) ? (int) $GLOBALS['smg_ai_operation_depth'] + 1 : 2;
			return true;
		}

		$operation = smg_ai_get_operation_name( $fallback_operation );
		$context   = smg_ai_acquire_lock_set( $operation );
		if ( is_wp_error( $context ) ) {
			smg_ai_log_event(
				'lock_denied',
				[
					'operation'   => $operation,
					'user_id'     => get_current_user_id(),
					'resource_id' => smg_ai_get_resource_id(),
					'error_type'  => $context->get_error_code(),
					'lock_state'  => 'denied',
					'request_id'  => smg_ai_get_request_id(),
				]
			);
			return $context;
		}

		if ( function_exists( 'ignore_user_abort' ) ) {
			$context['ignore_user_abort_previous'] = ignore_user_abort( true );
		}

		$GLOBALS['smg_ai_operation_context'] = $context;
		$GLOBALS['smg_ai_operation_depth']   = 1;

		if ( empty( $GLOBALS['smg_ai_shutdown_registered'] ) ) {
			register_shutdown_function( 'smg_ai_shutdown_release' );
			$GLOBALS['smg_ai_shutdown_registered'] = true;
		}

		smg_ai_log_event(
			'lock_acquired',
			[
				'operation'   => $context['payload']['operation'],
				'user_id'     => $context['payload']['user_id'],
				'resource_id' => $context['payload']['resource_id'],
				'lock_state'  => 'acquired',
				'request_id'  => $context['payload']['request_id'],
			]
		);

		return true;
	}
}

if ( ! function_exists( 'smg_ai_leave_operation' ) ) {
	function smg_ai_leave_operation() {
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return;
		}

		$depth = isset( $GLOBALS['smg_ai_operation_depth'] ) ? (int) $GLOBALS['smg_ai_operation_depth'] : 0;
		$depth = max( 0, $depth - 1 );
		$GLOBALS['smg_ai_operation_depth'] = $depth;
		if ( 0 === $depth ) {
			smg_ai_release_current_operation();
		}
	}
}

if ( ! function_exists( 'smg_ai_operation_guard' ) ) {
	function smg_ai_operation_guard( $operation ) {
		$guard = new SMG_AI_Operation_Guard( $operation );
		$error = $guard->get_error();
		return $error ? $error : $guard;
	}
}

if ( ! function_exists( 'smg_ai_cancel_option_name' ) ) {
	function smg_ai_cancel_option_name( $operation_id ) {
		return 'smg_ai_cancel_' . substr( hash( 'sha256', (string) $operation_id ), 0, 32 );
	}
}

if ( ! function_exists( 'smg_ai_mark_cancelled' ) ) {
	function smg_ai_mark_cancelled( $operation_id ) {
		$operation_id = substr( sanitize_key( $operation_id ), 0, 100 );
		if ( '' === $operation_id ) {
			return false;
		}
		$option_name = smg_ai_cancel_option_name( $operation_id );
		update_option(
			$option_name,
			[
				'operation_id' => $operation_id,
				'user_id'      => get_current_user_id(),
				'expires_at'   => time() + 300,
			],
			'no'
		);
		wp_cache_delete( $option_name, 'options' );
		return true;
	}
}

if ( ! function_exists( 'smg_ai_cancel_token_is_marked' ) ) {
	function smg_ai_cancel_token_is_marked( $token_id ) {
		$token_id = substr( sanitize_key( $token_id ), 0, 100 );
		if ( '' === $token_id ) {
			return false;
		}

		$option = smg_ai_cancel_option_name( $token_id );
		$value  = function_exists( 'smg_ai_read_option_direct' ) ? smg_ai_read_option_direct( $option ) : get_option( $option, null );
		if ( ! is_array( $value ) ) {
			return false;
		}
		if ( empty( $value['expires_at'] ) || (int) $value['expires_at'] <= time() ) {
			if ( function_exists( 'smg_ai_delete_option_if_value' ) ) {
				smg_ai_delete_option_if_value( $option, $value );
			} else {
				delete_option( $option );
			}
			return false;
		}

		$current_user_id = get_current_user_id();
		if ( ! empty( $value['user_id'] ) && 0 < $current_user_id && (int) $value['user_id'] !== (int) $current_user_id ) {
			return false;
		}

		return true;
	}
}

if ( ! function_exists( 'smg_ai_is_cancelled' ) ) {
	function smg_ai_is_cancelled( $operation_id = '' ) {
		$operation_id = $operation_id ? sanitize_key( $operation_id ) : smg_ai_get_operation_id();
		if ( smg_ai_cancel_token_is_marked( $operation_id ) ) {
			return true;
		}

		$bulk_job_id = smg_ai_request_value( 'bulk_job_id' );
		return '' !== $bulk_job_id && smg_ai_cancel_token_is_marked( $bulk_job_id );
	}
}

if ( ! function_exists( 'smg_ai_cancelled_error' ) ) {
	function smg_ai_cancelled_error() {
		return new WP_Error(
			'operation_cancelled',
			__( 'The SEO Magic operation was cancelled.', 'seo-magico' ),
			[ 'status' => 409, 'retryable' => false, 'request_id' => smg_ai_get_request_id() ]
		);
	}
}

if ( ! function_exists( 'smg_ai_is_timeout_error' ) ) {
	function smg_ai_is_timeout_error( $error ) {
		$message = is_wp_error( $error ) ? $error->get_error_message() : (string) $error;
		$message = strtolower( $message );
		return false !== strpos( $message, 'timed out' ) || false !== strpos( $message, 'timeout' ) || false !== strpos( $message, 'curl error 28' );
	}
}

if ( ! function_exists( 'smg_ai_http_timeout' ) ) {
	function smg_ai_http_timeout( $service = 'proxy' ) {
		$defaults = [
			'proxy'         => 65,
			'gemini'        => 65,
			'google_search' => 8,
			'license'       => 25,
			'gemini_test'  => 15,
		];
		$timeout = isset( $defaults[ $service ] ) ? $defaults[ $service ] : 30;
		return max( 5, min( 120, (int) apply_filters( 'smg_ai_http_timeout', $timeout, $service ) ) );
	}
}

if ( ! function_exists( 'smg_ai_disable_wp_fatal_handler_for_ai_ajax' ) ) {
	function smg_ai_disable_wp_fatal_handler_for_ai_ajax( $should_handle, $error ) {
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() && is_array( $error ) && smg_ai_is_fatal_error_type( $error['type'] ?? 0 ) ) {
			return false;
		}
		return $should_handle;
	}
}

if ( ! function_exists( 'smg_ai_ajax_nonce_guard' ) ) {
	function smg_ai_ajax_nonce_guard() {
		$hook   = current_filter();
		$action = 0 === strpos( $hook, 'wp_ajax_' ) ? substr( $hook, 8 ) : smg_ai_request_value( 'action' );
		$nonce  = smg_ai_request_value( 'nonce' );

		$woo_actions   = [ 'smg_woo_generate_title', 'smg_woo_generate_description', 'smg_woo_generate_short_desc', 'smg_woo_suggest_tags' ];
		$editor_actions = function_exists( 'smg_get_editor_scoped_ajax_actions' ) ? smg_get_editor_scoped_ajax_actions() : [ 'smg_get_linking_suggestions', 'smg_insert_link' ];
		$valid          = false;

		if ( in_array( $action, $woo_actions, true ) ) {
			$valid = wp_verify_nonce( $nonce, 'smg_woo_nonce' );
		} elseif ( in_array( $action, $editor_actions, true ) ) {
			// Link Assistant works both on the admin-only Assistant page and in
			// the post editor, where users receive only the editor-scoped nonce.
			$valid = wp_verify_nonce( $nonce, 'smg_main_nonce' ) || wp_verify_nonce( $nonce, 'smg_link_assistant_nonce' );
		} else {
			// Never accept an editor nonce for general admin AI endpoints.
			$valid = wp_verify_nonce( $nonce, 'smg_main_nonce' );
		}

		if ( ! $valid ) {
			smg_send_ajax_error(
				new WP_Error(
					'nonce_invalid',
					__( 'Security check failed. Refresh the page and try again.', 'seo-magico' ),
					[ 'status' => 403, 'retryable' => false, 'request_id' => smg_ai_get_request_id() ]
				)
			);
		}

		if ( function_exists( 'set_exception_handler' ) ) {
			set_exception_handler( 'smg_ai_unhandled_exception_handler' );
		}
		add_filter( 'wp_should_handle_php_error', 'smg_ai_disable_wp_fatal_handler_for_ai_ajax', 0, 2 );

		$entered = smg_ai_enter_operation( $action ?: 'ai_request' );
		if ( is_wp_error( $entered ) ) {
			smg_send_ajax_error( $entered );
		}

		if ( smg_ai_is_cancelled() ) {
			smg_send_ajax_error( smg_ai_cancelled_error() );
		}
	}
}

if ( ! function_exists( 'smg_ai_register_ajax_guards' ) ) {
	function smg_ai_register_ajax_guards() {
		$actions = [
			'smg_generate_from_ui',
			'smg_generate_in_modal',
			'smg_generate_archive_from_ui',
			'smg_generate_archive_in_modal',
			'smg_generate_image_seo',
			'smg_generate_image_fields_for_modal',
			'smg_generate_single_image_field',
			'smg_assistant_optimize_content',
			'smg_assistant_generate_faq',
			'smg_assistant_generate_smart_schema',
			'smg_assistant_suggest_keyword',
			'smg_get_linking_suggestions',
			'smg_pro_schema_generate',
			'smg_woo_generate_title',
			'smg_woo_generate_description',
			'smg_woo_generate_short_desc',
			'smg_woo_suggest_tags',
			'smg_analyze_gsc_domains',
			'smg_test_api_connection',
		];

		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_' . $action, 'smg_ai_ajax_nonce_guard', 0 );
		}
		add_action( 'wp_ajax_smg_cancel_ai_operation', 'smg_ai_ajax_cancel_operation', 0 );
	}
}
add_action( 'init', 'smg_ai_register_ajax_guards', 1 );

if ( ! function_exists( 'smg_ai_ajax_cancel_operation' ) ) {
	function smg_ai_ajax_cancel_operation() {
		$nonce = smg_ai_request_value( 'nonce' );
		if ( ! wp_verify_nonce( $nonce, 'smg_ai_ops_nonce' ) ) {
			smg_send_ajax_error( new WP_Error( 'nonce_invalid', __( 'Security check failed.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}

		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'upload_files' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}

		$operation_id = smg_ai_request_value( 'operation_id' );
		$job_id       = smg_ai_request_value( 'job_id' );
		$marked       = false;

		foreach ( array_unique( array_filter( [ $operation_id, $job_id ] ) ) as $token_id ) {
			$marked = smg_ai_mark_cancelled( $token_id ) || $marked;
		}

		if ( ! $marked ) {
			smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'A valid operation or job ID is required.', 'seo-magico' ), [ 'status' => 400 ] ) );
		}

		wp_send_json_success(
			[
				'operation_id' => $operation_id,
				'job_id'       => $job_id,
				'request_id'   => smg_ai_get_request_id(),
				'cancelled'    => true,
			]
		);
	}
}
