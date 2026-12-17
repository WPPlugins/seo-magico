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
		if ( null === $existing ) {
			return smg_ai_insert_option_lock( $option_name, $payload );
		}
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

if ( ! function_exists( 'smg_vnext_metadata_diagnostics_enabled' ) ) {
	function smg_vnext_metadata_diagnostics_enabled() {
		if ( ! defined( 'SMG_VNEXT_PACKAGE' ) || true !== SMG_VNEXT_PACKAGE
			|| ! defined( 'SMG_VNEXT_QA_ENABLED' ) || true !== SMG_VNEXT_QA_ENABLED
			|| ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' )
			|| ! function_exists( 'is_admin' ) || ! is_admin() ) {
			return false;
		}

		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$action = isset( $_POST['action'] ) && is_string( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		$field  = isset( $_POST['field_id'] ) && is_string( $_POST['field_id'] ) ? sanitize_key( wp_unslash( $_POST['field_id'] ) ) : '';

		return 'lofty-bisque-sparrow-52.hostingersite.com' === strtolower( (string) $host )
			&& ( in_array( $action, [ 'smg_generate_from_ui', 'smg_generate_archive_from_ui' ], true )
				|| ( in_array( $action, [ 'smg_generate_in_modal', 'smg_generate_archive_in_modal' ], true )
					&& in_array( $field, [ '', 'all', 'meta_title', 'meta_description', 'og_title', 'og_description', 'twitter_title', 'twitter_description' ], true ) ) );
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

/**
 * Show Optimize diagnostic data only to administrators on explicitly diagnostic
 * installations. Ordinary editors should never receive rejected draft content
 * or internal overlap metrics through the AJAX response.
 */
if ( ! function_exists( 'smg_optimize_diagnostics_enabled' ) ) {
	function smg_optimize_diagnostics_enabled() {
		if ( defined( 'SMG_VNEXT_RELEASE_PACKAGE' ) && SMG_VNEXT_RELEASE_PACKAGE === true ) return false;
		// Explicit per-request opt-in only. Never leak rejected drafts to ordinary users,
		// including when WP_DEBUG happens to be enabled on the server.
		if ( ! current_user_can( 'manage_options' ) || ! is_admin() ) {
			return false;
		}
		$action = isset( $_POST['action'] ) && is_string( $_POST['action'] )
			? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		return in_array( $action, [ 'smg_assistant_optimize_content', 'smg_assistant_async_start', 'smg_assistant_async_poll' ], true )
			&& isset( $_POST['smg_optimize_qa_diagnostics'] )
			&& is_string( $_POST['smg_optimize_qa_diagnostics'] )
			&& '1' === wp_unslash( $_POST['smg_optimize_qa_diagnostics'] );
	}
}

if ( ! function_exists( 'smg_ai_sanitize_qa_blueprint_diagnostics' ) ) {
	/**
	 * Accept only the fixed, content-free diagnostic schema for the isolated
	 * blueprint-limits-after-fallback failure. Never forward arbitrary Worker data.
	 */
	function smg_ai_sanitize_qa_blueprint_diagnostics( $raw ) {
		if ( ! is_array( $raw ) || 'blueprint' !== ( $raw['stage'] ?? '' ) ) {
			return null;
		}
		$model = static function ( $value ) {
			$value = is_string( $value ) ? $value : '';
			return preg_match( '/^gemini-[a-z0-9._-]{1,56}$/i', $value ) ? $value : '';
		};
		$token = static function ( $value, $max = 80 ) {
			$value = is_string( $value ) ? $value : '';
			return preg_match( '/^[a-z0-9_-]{1,' . (int) $max . '}$/i', $value ) ? $value : '';
		};
		$status = static function ( $value ) {
			return is_int( $value ) && $value >= 100 && $value <= 599 ? $value : null;
		};
		$classifications = [
			'provider_response_received', 'network_error', 'timeout', 'transient_http_error',
			'provider_http_error', 'truncated_output', 'invalid_provider_envelope',
			'provider_response_rejected', 'provider_failure', 'contract_rejected_limits',
		];
		$requested_model = $model( $raw['requested_model'] ?? '' );
		$model_used      = $model( $raw['model_used'] ?? '' );
		if ( '' === $requested_model || '' === $model_used || ! isset( $raw['attempts'] ) || ! is_array( $raw['attempts'] ) || 2 !== count( $raw['attempts'] ) ) {
			return null;
		}
		$attempts = [];
		foreach ( array_values( $raw['attempts'] ) as $attempt ) {
			if ( ! is_array( $attempt ) ) { return null; }
			$attempt_model = $model( $attempt['model'] ?? '' );
			$class         = $token( $attempt['classification'] ?? '', 40 );
			$error_code    = '' === ( $attempt['error_code'] ?? '' ) ? '' : $token( $attempt['error_code'], 80 );
			if ( '' === $attempt_model || '' === $class || ! in_array( $class, $classifications, true ) || ( '' !== ( $attempt['error_code'] ?? '' ) && '' === $error_code ) ) {
				return null;
			}
			$attempts[] = [
				'model'          => $attempt_model,
				'http_status'    => $status( $attempt['http_status'] ?? null ),
				'worker_status'  => $status( $attempt['worker_status'] ?? null ),
				'classification' => $class,
				'error_code'     => $error_code,
			];
		}
		if ( $requested_model !== $attempts[0]['model'] || $model_used !== $attempts[1]['model']
			|| 'contract_rejected_limits' !== $attempts[1]['classification']
			|| 'blueprint_contract_limits_after_fallback' !== $attempts[1]['error_code'] ) {
			return null;
		}
		$fallback = $raw['fallback_reason'] ?? null;
		if ( ! is_array( $fallback ) || 'primary_transient_failure' !== ( $fallback['code'] ?? '' )
			|| $attempts[0]['classification'] !== ( $fallback['classification'] ?? '' )
			|| $attempts[0]['error_code'] !== ( $fallback['error_code'] ?? '' )
			|| $attempts[0]['http_status'] !== $status( $fallback['http_status'] ?? null )
			|| $attempts[0]['worker_status'] !== $status( $fallback['worker_status'] ?? null ) ) {
			return null;
		}
		$fallback_reason = [
			'code'           => 'primary_transient_failure',
			'classification' => $attempts[0]['classification'],
			'error_code'     => $attempts[0]['error_code'],
			'http_status'    => $attempts[0]['http_status'],
			'worker_status'  => $attempts[0]['worker_status'],
		];
		$field_pattern = '/^(?:article_goal|audience|tone|global_concepts|global_claims|examples|warnings|steps|qualifiers)(?:\[\d+\])?(?:\.(?:subject|relation|object|certainty|attribution))?$|^fact_ledger\[\d+\]\.(?:brief|certainty|negation|condition|attribution)$|^segments\[\d+\]\.(?:purpose|concepts|claims|required_terms|examples|warnings|steps|qualifiers)(?:\[\d+\])?(?:\.(?:subject|relation|object|certainty|attribution))?$/';
		$limits = [];
		if ( isset( $raw['limit_violations'] ) && is_array( $raw['limit_violations'] ) ) {
			foreach ( array_slice( array_values( $raw['limit_violations'] ), 0, 24 ) as $limit ) {
				if ( ! is_array( $limit ) || ! is_string( $limit['id'] ?? null )
					|| ! is_string( $limit['field'] ?? null ) || ! preg_match( $field_pattern, $limit['field'] )
					|| ! is_int( $limit['observed'] ?? null ) || ! is_int( $limit['maximum'] ?? null )
					|| $limit['observed'] < 0 || $limit['observed'] > 100000 || $limit['maximum'] < 0 || $limit['maximum'] > 10000
					|| $limit['observed'] <= $limit['maximum'] ) {
					return null;
				}
				$schema_field = preg_replace( '/\[\d+\]/', '[*]', $limit['field'] );
				$expected_ids = [ $schema_field . '.max_words', $schema_field . '.max_items', $schema_field . '.max_unique_items' ];
				if ( ! in_array( $limit['id'], $expected_ids, true ) ) { return null; }
				$limits[] = [
					'id'       => $limit['id'],
					'field'    => $limit['field'],
					'observed' => $limit['observed'],
					'maximum'  => $limit['maximum'],
				];
			}
		}
		if ( empty( $limits ) ) { return null; }
		return [
			'stage'            => 'blueprint',
			'requested_model'  => $requested_model,
			'model_used'       => $model_used,
			'fallback_reason'  => $fallback_reason,
			'attempts'         => $attempts,
			'limit_violations' => $limits,
		];
	}
}

if ( ! function_exists( 'smg_vnext_functional_qa_host' ) ) {
	function smg_vnext_functional_qa_host() {
		return defined( 'SMG_VNEXT_PACKAGE' ) && true === SMG_VNEXT_PACKAGE
			&& defined( 'SMG_VNEXT_QA_ENABLED' ) && true === SMG_VNEXT_QA_ENABLED
			&& 'lofty-bisque-sparrow-52.hostingersite.com' === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	}
}

if ( ! function_exists( 'smg_vnext_functional_qa_diagnostics' ) ) {
	function smg_vnext_functional_qa_diagnostics( $data ) {
		if ( ! smg_vnext_functional_qa_host() || ! is_array( $data ) || ! in_array( $data['vnext_service'] ?? '', [ 'assistant', 'woo' ], true ) ) { return null; }
		$issues = [ 'rewrite_envelope_invalid', 'rewrite_blueprint_invalid', 'rewrite_coverage_count', 'rewrite_coverage_duplicate', 'rewrite_coverage_ids_or_order', 'rewrite_reference_evidence_nonempty', 'rewrite_evidence_empty', 'rewrite_evidence_too_long', 'rewrite_evidence_not_found', 'rewrite_inline_link_invalid', 'woo_transactional_cta', 'woo_description_too_long' ];
		$models = smg_get_allowed_gemini_models();
		$model = static function ( $value ) use ( $models ) { return is_string( $value ) && in_array( $value, $models, true ) ? $value : ''; };
		$stages = [ 'provider', 'response.validation', 'request.processing', 'transport', 'response' ];
		$classes = [ 'timeout', 'rate_limit', 'daily_quota', 'provider_unavailable', 'provider_server_error', 'provider_rejected_request', 'provider_error', 'empty_response', 'invalid_json', 'malformed_json', 'response_limit', 'success', 'truncated' ];
		$http = static function ( $value ) { return is_int( $value ) && $value >= 100 && $value <= 599 ? $value : 0; };
		$attempts = null;
		if ( isset( $data['attempts'] ) && is_array( $data['attempts'] ) ) {
			$attempts = [];
			foreach ( array_slice( $data['attempts'], 0, 2 ) as $attempt ) {
				if ( ! is_array( $attempt ) || '' === $model( $attempt['model'] ?? '' ) ) { continue; }
				$attempts[] = [ 'model' => $model( $attempt['model'] ), 'http' => $http( $attempt['http'] ?? 0 ), 'classification' => in_array( $attempt['classification'] ?? '', $classes, true ) ? $attempt['classification'] : 'provider_error' ];
			}
		}
		$stage = $data['stage'] ?? $data['vnext_stage'] ?? '';
		return [ 'service' => $data['vnext_service'], 'stage' => in_array( $stage, $stages, true ) ? $stage : '',
			'http' => $http( $data['vnext_http_status'] ?? 0 ), 'model_requested' => $model( $data['model_requested'] ?? $data['model_in_request'] ?? '' ), 'model_used' => $model( $data['model_used'] ?? '' ),
			'validation_issue' => in_array( $data['validation_issue'] ?? '', $issues, true ) ? $data['validation_issue'] : '', 'attempts' => $attempts ];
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
		$retry_after = isset( $data['retry_after'] ) ? absint( $data['retry_after'] ) : ( 409 === $status ? 5 : 0 );
		$request_id  = ! empty( $data['request_id'] ) ? sanitize_text_field( $data['request_id'] ) : smg_ai_get_request_id();

		$payload = smg_ai_error_payload(
			$code,
			$message,
			[
				'retryable'  => $retryable,
				'retry_after' => $retry_after,
				'request_id' => $request_id,
			]
		);

		foreach ( [ 'model_requested', 'model_used' ] as $model_field ) {
			if ( isset( $data[$model_field] ) && is_string( $data[$model_field] ) && preg_match( '/^[A-Za-z0-9._:\/-]{1,180}$/D', $data[$model_field] ) ) { $payload[$model_field] = $data[$model_field]; }
		}
		if ( isset( $data['validation_issue'] ) && is_string( $data['validation_issue'] ) && strlen( $data['validation_issue'] ) <= 100 && preg_match( '/^(?:field_[a-z0-9_]+|service_result_invalid|schema_requested_type_mismatch)$/D', $data['validation_issue'] ) ) {
			$payload['validation_issue'] = $data['validation_issue'];
		}
		// Retain only bounded machine-readable causes of unconfirmed media operations.
		if ( 'bulk_outcome_unknown' === $code && ! empty( $data['cause_code'] ) ) {
			$payload['cause_code'] = substr( sanitize_key( $data['cause_code'] ), 0, 64 );
			$payload['cause_http'] = max( 0, min( 599, (int) ( $data['cause_http'] ?? 0 ) ) );
		}
		// Content-free diagnostics only in the isolated QA administrator's AJAX response.
		if ( current_user_can( 'manage_options' ) && is_admin() ) {
			$functional_qa = smg_vnext_functional_qa_diagnostics( $data );
			if ( is_array( $functional_qa ) ) { $payload['qa_vnext_diagnostics'] = $functional_qa; }
		}

		// Metadata diagnostics are limited to metadata generation QA actions and
		// administrators on the exact Lofty staging host. Only fixed, allowlisted
		// fields cross to the browser; provider bodies, prompts and credentials do not.
		if ( smg_vnext_metadata_diagnostics_enabled() ) {
			$allowed_models = smg_get_allowed_gemini_models();
			$settings = get_option( 'smg_settings', [] );
			$configured_model = function_exists( 'smg_get_action_ai_model' )
				? (string) smg_get_action_ai_model( 'meta' )
				: ( is_array( $settings ) ? (string) ( $settings['model_selection'] ?? '' ) : '' );
			if ( function_exists( 'smg_normalize_gemini_model' ) ) {
				$configured_model = smg_normalize_gemini_model( $configured_model );
			}
			$configured_model = in_array( $configured_model, $allowed_models, true ) ? $configured_model : '';

			$safe_model = static function( $candidate ) use ( $allowed_models ) {
				$candidate = is_string( $candidate ) ? $candidate : '';
				return in_array( $candidate, $allowed_models, true ) ? $candidate : '';
			};
			$attempts = [];
			if ( isset( $data['attempts'] ) && is_array( $data['attempts'] ) ) {
				foreach ( array_slice( $data['attempts'], 0, 2 ) as $attempt ) {
					if ( ! is_array( $attempt ) ) {
						continue;
					}
					$attempt_class = isset( $attempt['classification'] ) && is_string( $attempt['classification'] )
						&& preg_match( '/^[a-z_]{2,40}$/', $attempt['classification'] ) ? $attempt['classification'] : 'provider_error';
					$attempt_http = isset( $attempt['http'] ) && is_numeric( $attempt['http'] ) ? (int) $attempt['http'] : 0;
					$attempts[] = [
						'model'          => $safe_model( $attempt['model'] ?? '' ),
						'http_status'   => 100 <= $attempt_http && 599 >= $attempt_http ? $attempt_http : 0,
						'classification' => $attempt_class,
					];
				}
			}

			$vnext_http_status = 0;
			if ( ! empty( $data['vnext_response_received'] ) && isset( $data['vnext_http_status'] ) ) {
				$candidate_status = (int) $data['vnext_http_status'];
				$vnext_http_status = 100 <= $candidate_status && 599 >= $candidate_status ? $candidate_status : 0;
			}
			$worker_stage = isset( $data['stage'] ) && is_string( $data['stage'] )
				&& preg_match( '/^[a-z0-9._-]{1,64}$/', $data['stage'] ) ? $data['stage'] : '';
			$vnext_stage = isset( $data['vnext_stage'] ) && in_array( $data['vnext_stage'], [ 'transport', 'response' ], true )
				? $data['vnext_stage'] : '';

			$next_action = 'review_qa_logs';
			if ( in_array( $code, [ 'missing_api_key', 'api_key_missing', 'provider_key_rejected', 'invalid_provider_credential' ], true ) ) {
				$next_action = 'check_api_key';
			} elseif ( 429 === $status || ! empty( $data['retry_after'] ) || in_array( $code, [ 'provider_rate_limited', 'provider_daily_quota_exhausted', 'gemini_quota_exceeded' ], true ) ) {
				$next_action = 'wait_then_retry';
			} elseif ( in_array( $code, [ 'vnext_transport_error', 'provider_timeout', 'provider_transport_error', 'provider_unavailable', 'provider_server_error' ], true ) ) {
				$next_action = 'check_service';
			} elseif ( in_array( $code, [ 'unsupported_model', 'invalid_model' ], true ) ) {
				$next_action = 'check_model';
			}

			$payload['qa_diagnostics'] = [
				'service'                   => 'metadata',
				'error_code'                => $code,
				'vnext_http_status'         => $vnext_http_status,
				'vnext_stage'               => $vnext_stage,
				'worker_stage'              => $worker_stage,
				'configured_model'          => $configured_model,
				'model_in_request'          => $safe_model( $data['model_in_request'] ?? '' ),
				'model_requested_by_worker' => $safe_model( $data['model_requested'] ?? '' ),
				'model_used_by_provider'    => $safe_model( $data['model_used'] ?? '' ),
				'provider_attempts'         => $attempts,
				'provider_attempt_count'    => isset( $data['attempts'] ) && is_array( $data['attempts'] ) ? count( $attempts ) : null,
				'provider_diagnostic'       => isset( $data['provider_diagnostic'] ) && is_array( $data['provider_diagnostic'] ) ? $data['provider_diagnostic'] : null,
				'retry_after'               => isset( $payload['retry_after'] ) ? (int) $payload['retry_after'] : 0,
				'request_id'                => preg_match( '/^[a-f0-9-]{36}$/i', (string) $payload['request_id'] ) ? $payload['request_id'] : '',
				'next_action'               => $next_action,
			];
		}

		// Limited, opt-in diagnostics for the authorized Content Assistant editor.
		// Never attach drafts to unrelated errors or persist rejected content in logs.
		if ( 'provider_rewrite_too_similar' === $code && smg_optimize_diagnostics_enabled() ) {
			$payload['overlap_percent'] = isset( $data['overlap_percent'] ) ? round( (float) $data['overlap_percent'], 1 ) : 0;
			if ( isset( $data['overlap_diagnostics'] ) && is_array( $data['overlap_diagnostics'] ) ) {
				$payload['overlap_diagnostics'] = [];
				foreach ( $data['overlap_diagnostics'] as $metric => $value ) {
					if ( in_array( $metric, [ 'source_hash', 'candidate_hash' ], true ) ) {
						$payload['overlap_diagnostics'][ $metric ] = substr( preg_replace( '/[^a-f0-9]/', '', (string) $value ), 0, 16 );
					} elseif ( is_numeric( $value ) ) {
						$payload['overlap_diagnostics'][ sanitize_key( $metric ) ] = (int) $value;
					}
				}
			}
			$payload['rejected_preview'] = isset( $data['rejected_preview'] ) ? substr( (string) $data['rejected_preview'], 0, 20000 ) : '';
		}
		// Only the explicitly opted-in administrator on the isolated Assistant
		// QA route may inspect the SINGLE offending statement when an absolute
		// claim fails. Never log this fragment or expose the full provider output.
		if ( 'provider_unsupported_absolute_claim' === $code
			&& function_exists( 'smg_assistant_v2_qa_enabled' )
			&& smg_assistant_v2_qa_enabled()
			&& smg_optimize_diagnostics_enabled()
			&& isset( $data['rejected_preview'] )
			&& is_string( $data['rejected_preview'] ) ) {
			$payload['rejected_preview'] = substr( $data['rejected_preview'], 0, 320 );
		}
		// Only the opted-in administrator on an isolated QA transport may inspect
		// stage/status/model. Never include the full source, prompts or model output.
		if ( function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled() && smg_optimize_diagnostics_enabled() ) {
			if ( isset( $data['qa_stage'] ) ) {
				$payload['qa_stage'] = substr( preg_replace( '/[^a-z0-9._-]/', '', strtolower( (string) $data['qa_stage'] ) ), 0, 48 );
				$payload['qa_http_status'] = $status;
				$payload['qa_model'] = substr( preg_replace( '/[^a-zA-Z0-9._-]/', '', (string) ( $data['qa_model'] ?? '' ) ), 0, 64 );
			}
		}
		if ( 'blueprint_contract_limits_after_fallback' === $code
			&& function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled()
			&& smg_optimize_diagnostics_enabled()
			&& function_exists( 'smg_ai_sanitize_qa_blueprint_diagnostics' ) ) {
			$diagnostics = smg_ai_sanitize_qa_blueprint_diagnostics( $data['qa_diagnostics'] ?? null );
			if ( is_array( $diagnostics ) ) {
				$payload['qa_worker_stage']     = $diagnostics['stage'];
				$payload['qa_requested_model']  = $diagnostics['requested_model'];
				$payload['qa_model_used']       = $diagnostics['model_used'];
				$payload['qa_fallback_reason']  = $diagnostics['fallback_reason'];
				$payload['qa_attempts']         = $diagnostics['attempts'];
				$payload['qa_limit_violations'] = $diagnostics['limit_violations'];
			}
		}

		return [
			'status'  => $status,
			'payload' => $payload,
		];
	}
}

if ( ! function_exists( 'smg_send_ajax_error' ) ) {
	function smg_send_ajax_error( $error, $status_code = 0 ) {
		$normalized = smg_ai_normalize_error( $error );
		$status     = $status_code ? (int) $status_code : (int) $normalized['status'];
		if ( function_exists( 'smg_log_api_error' ) ) {
			$code = sanitize_key( $normalized['payload']['error_code'] ?? 'internal_error' );
			if ( preg_match( '/^(?:provider_|vnext_|gemini_|proxy_|ai_timeout)/', $code ) || in_array( $code, [ 'invalid_response', 'empty_response' ], true ) ) {
				smg_log_api_error( 'HTTP ' . $status . ' ' . $code, 'AI request' );
			}
		}
		// wp_send_json_error terminates this request. Release only its own locks now,
		// rather than depending on a later shutdown callback after the response.
		smg_ai_release_current_operation( 'error_response' );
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

if ( ! function_exists( 'smg_assistant_async_qa_timeout' ) ) {
	/**
	 * Bound one isolated QA provider call below the known interactive edge
	 * deadline. This is intentionally separate from the legacy synchronous
	 * timeout and is only used by the opt-in async QA job runner.
	 */
	function smg_assistant_async_qa_timeout() {
		$timeout = (int) apply_filters( 'smg_assistant_async_qa_timeout', 45 );
		return max( 10, min( 50, $timeout ) );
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
			'smg_assistant_async_start',
			'smg_assistant_async_poll',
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
		add_action( 'wp_ajax_smg_ai_queue_status', 'smg_ai_ajax_queue_status', 0 );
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

/** Read only this user's lock. Never release a live request from another process. */
function smg_ai_ajax_queue_status() {
    if ( ! wp_verify_nonce( smg_ai_request_value( 'nonce' ), 'smg_ai_ops_nonce' ) || ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'upload_files' ) && ! current_user_can( 'manage_woocommerce' ) ) ) {
        wp_send_json_error( [], 403 );
    }
    $user_id = get_current_user_id();
    if ( $user_id <= 0 ) wp_send_json_error( [], 403 );
    $lock = smg_ai_read_option_direct( smg_ai_option_name( 'user', (string) $user_id ) );
    $remaining = is_array( $lock ) && (int) ( $lock['user_id'] ?? 0 ) === $user_id ? max( 0, (int) ( $lock['expires_at'] ?? 0 ) - time() ) : 0;
    wp_send_json_success( [ 'busy' => $remaining > 0, 'remaining' => min( 600, $remaining ) ] );
}
