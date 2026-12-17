<?php
/**
 * VNext transport for commercial and isolated QA packages.
 * Installation credentials are stored only
 * as AES-GCM sealed state in a non-autoload option, never as plaintext.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/SMG_VNext_Preview_Client.php';
require_once __DIR__ . '/SMG_VNext_Commercial_Client.php';

if ( ! class_exists( 'SMG_VNext_Client' ) ) {
	final class SMG_VNext_Client {
		const CONTRACT = 'smg.vnext.v1';
		const MAX_REQUEST_BYTES = 7340032;
		const MAX_RESPONSE_BYTES = 1048576;
		const OPTION_NAME = 'smg_vnext_installation';
		const RENEWAL_DIAGNOSTIC = 'smg_vnext_renewal_diagnostic';
		const RENEWAL_LOCK = 'smg_vnext_renewal_lock';
		const SERVICES = [ 'metadata', 'media', 'assistant', 'audit', 'linking', 'schema', 'woo' ];

        public static function openrouter_qa_ready() {
            if ( defined( 'SMG_OPENROUTER_QA_ENABLED' ) && false === SMG_OPENROUTER_QA_ENABLED ) return false;
            $origin = self::site_origin();
            // Release installations use the signed commercial session. Preview and QA retain their existing origin restrictions.
            if ( SMG_VNext_Commercial_Client::configured() ) return SMG_VNext_Commercial_Client::connected() && ! SMG_VNext_Commercial_Client::disconnected();
            if ( in_array( $origin, [ 'https://verlo.com.ar', 'https://www.verlo.com.ar' ], true ) ) return SMG_VNext_Preview_Client::connected();
            return 'https://lofty-bisque-sparrow-52.hostingersite.com' === $origin && self::is_registry_enabled() && self::is_enabled();
        }

        public static function openrouter_selected() {
            return 'openrouter' === get_option( 'smg_ai_active_provider', 'gemini' );
        }

		public static function is_enabled() {
			if ( SMG_VNext_Commercial_Client::configured() ) return SMG_VNext_Commercial_Client::connected();
			if ( SMG_VNext_Preview_Client::connected() ) return true;
			if ( ! self::is_registry_enabled() || ! defined( 'SMG_VNEXT_QA_ENABLED' ) || true !== SMG_VNEXT_QA_ENABLED ) {
				return false;
			}
			return '' !== self::endpoint( 'metadata', 'generate' );
		}

		/**
		 * Registry-only setup is deliberately independent of generation routing.
		 * The access secret must be provisioned server-side (for example wp-config.php)
		 * and is never exposed to admin markup or browser requests.
		 */
		public static function is_registry_enabled() {
			if ( defined( 'SMG_VNEXT_RELEASE_PACKAGE' ) && SMG_VNEXT_RELEASE_PACKAGE === true ) return false;
			if ( ! defined( 'SMG_VNEXT_QA_REGISTRY_ENABLED' ) || true !== SMG_VNEXT_QA_REGISTRY_ENABLED
				|| ! defined( 'SMG_VNEXT_QA_REGISTRY_ACCESS_SECRET' ) || ! is_string( SMG_VNEXT_QA_REGISTRY_ACCESS_SECRET ) ) {
				return false;
			}
			$secret = SMG_VNEXT_QA_REGISTRY_ACCESS_SECRET;
			$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
			return 'lofty-bisque-sparrow-52.hostingersite.com' === $host
				&& strlen( $secret ) >= 32 && strlen( $secret ) <= 256 && ! preg_match( '/[\r\n]/', $secret )
				&& '' !== self::registry_endpoint( 'register' );
		}

		/** Local, fail-closed UI authorization from the encrypted Registry session.
		 * Does not refresh, call an issuer, or generate content on page load.
		 * Workers independently enforce the signed token for each request.
		 */
		private static function pro_qa_configured() {
			if ( ! defined( 'SMG_VNEXT_PACKAGE' ) || true !== SMG_VNEXT_PACKAGE
				|| ! defined( 'SMG_PRO_VNEXT_PACKAGE' ) || true !== SMG_PRO_VNEXT_PACKAGE
				|| ! self::is_enabled() || 'https://lofty-bisque-sparrow-52.hostingersite.com' !== self::site_origin()
				|| ! defined( 'SMG_VNEXT_QA_SYNTHETIC_LICENSE_KEY' ) || ! is_string( SMG_VNEXT_QA_SYNTHETIC_LICENSE_KEY )
				|| strlen( trim( SMG_VNEXT_QA_SYNTHETIC_LICENSE_KEY ) ) < 12 || strlen( trim( SMG_VNEXT_QA_SYNTHETIC_LICENSE_KEY ) ) > 512
				|| preg_match( '/[\x00-\x1f\x7f]/', SMG_VNEXT_QA_SYNTHETIC_LICENSE_KEY ) ) return false;
			return true;
		}

		private static function pro_session_expected( $state ) {
			if ( ! defined( 'SMG_PRO_VNEXT_PACKAGE' ) || true !== SMG_PRO_VNEXT_PACKAGE || ! self::is_enabled() || 'https://lofty-bisque-sparrow-52.hostingersite.com' !== self::site_origin() ) return false;
			if ( defined( 'SMG_VNEXT_QA_SYNTHETIC_LICENSE_KEY' ) ) return true;
			foreach ( self::SERVICES as $service ) if ( 'pro' === ( $state['services'][ $service ]['tier'] ?? '' ) ) return true;
			return false;
		}

		public static function has_active_pro_entitlement() {
			if ( SMG_VNext_Commercial_Client::configured() ) return SMG_VNext_Commercial_Client::has_pro();
			if ( ! self::pro_qa_configured() ) return false;
			$state = self::load_state();
			if ( 'active' !== ( $state['status'] ?? '' ) || self::site_origin() !== ( $state['origin'] ?? '' )
				|| ! is_string( $state['installation_id'] ?? null ) || ! preg_match( '/^[A-Za-z0-9._:-]{12,128}$/D', $state['installation_id'] )
				|| ! is_string( $state['registration_fingerprint'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $state['registration_fingerprint'] )
				|| ! is_array( $state['services'] ?? null ) ) return false;
			$now = time();
			foreach ( self::SERVICES as $service ) {
				$item = $state['services'][ $service ] ?? null;
				if ( ! is_array( $item ) || 'pro' !== ( $item['tier'] ?? '' ) || ! self::has_valid_session( $item )
					|| ! is_string( $item['access_token'] ?? null ) || ! preg_match( '/^[A-Za-z0-9._-]{40,4096}$/D', $item['access_token'] )
					|| ! is_int( $item['expires_at'] ?? null ) || $item['expires_at'] > $now + 900
					|| ! is_int( $item['refresh_expires_at'] ?? null ) || $item['refresh_expires_at'] <= $now
					|| ! is_string( $item['refresh_secret'] ?? null ) || '' === $item['refresh_secret'] ) return false;
			}
			return true;
		}

		public static function request_legacy( $task_type, $input_data, $model = '' ) {
			$input_data = is_array( $input_data ) ? $input_data : [];
			$service    = '';
			$operation  = '';
			switch ( $task_type ) {
				case 'post_metadata':
					$service = 'metadata';
					$operation = 'post_metadata';
					break;
				case 'image_metadata':
					$service = 'media';
					$operation = 'image_metadata';
					break;
				case 'woo_product':
					$service = 'woo';
					$operation = sanitize_key( (string) ( $input_data['woo_action'] ?? '' ) );
					unset( $input_data['woo_action'] );
					break;
				case 'content_assist':
					$service = 'assistant';
					$action = sanitize_key( (string) ( $input_data['assist_action'] ?? '' ) );
					unset( $input_data['assist_action'] );
					$operation = 'optimize_blueprint' === $action ? 'blueprint' : ( 'optimize' === $action && ! empty( $input_data['rewrite_blueprint'] ) ? 'rewrite' : $action );
					if ( 'rewrite' === $operation ) {
						unset( $input_data['content_body'] );
					}
					break;
				case 'schema_gen':
				case 'schema_generation':
					$service = 'schema';
					$operation = 'schema_gen';
					break;
				case 'auto_link_terms':
					$service = 'linking';
					$operation = 'auto_link_terms';
					break;
				case 'backlink_audit':
				case 'backlink_analysis':
				case 'backlink_strategy':
				case 'health_advice':
					$service = 'audit';
					$operation = $task_type;
					break;
				default:
					return self::error( 'invalid_task_type', 400, false );
			}
			// Legacy callers carry UI-only labels and retired prompt metadata. The
			// VNext wire contract is intentionally narrower: project only fields
			// explicitly accepted by this service/operation before serialization.
			$contract_fields = self::allowed_fields( $service, $operation );
			if ( ! $contract_fields ) {
				return self::error( 'invalid_vnext_operation', 400, false );
			}
			$input_data = array_intersect_key( $input_data, array_fill_keys( $contract_fields, true ) );
			return self::request( $service, $operation, $input_data, $model );
		}

		public static function request( $service, $operation, $input_data, $model = '', $timeout_override = 0, &$qa_diagnostics = null ) {
			$qa_diagnostics = null;
			$request_started = microtime( true );
			$single_pass = 'assistant' === $service && 'optimize' === $operation && function_exists( 'smg_assistant_single_pass_enabled' ) && smg_assistant_single_pass_enabled();
			$max_budget = $single_pass ? 58 : 34;
			$transport_budget = (int) $timeout_override > 0 ? max( 5, min( $max_budget, (int) $timeout_override ) ) : $max_budget;
			if ( SMG_VNext_Commercial_Client::configured() && ! SMG_VNext_Commercial_Client::disconnected() && ! SMG_VNext_Commercial_Client::connected() && current_user_can( 'manage_options' ) && SMG_VNext_Commercial_Client::has_configured_ai_key() ) {
				$connection = SMG_VNext_Commercial_Client::connect();
				if ( is_wp_error( $connection ) ) return $connection;
			}
			if ( ! self::is_enabled() ) {
				return self::error( 'vnext_qa_not_enabled', 503, false );
			}
			$services = [ 'metadata', 'media', 'assistant', 'audit', 'linking', 'schema', 'woo' ];
			if ( ! in_array( $service, $services, true ) || ! is_array( $input_data ) || ! is_string( $operation ) ) {
				return self::error( 'invalid_vnext_request', 400, false );
			}
			$allowed_fields = self::allowed_fields( $service, $operation );
			if ( ! $allowed_fields || array_diff( array_keys( $input_data ), $allowed_fields ) ) {
				return self::error( 'invalid_vnext_input_fields', 400, false );
			}
			$url   = self::endpoint( $service, 'generate' );
            $openrouter = self::openrouter_selected();
            if ( $openrouter && ! self::openrouter_qa_ready() ) return self::error( 'provider_openrouter_not_enabled', 503, false );
			$key   = SMG_VNext_Preview_Client::configured() ? ( function_exists( 'smg_get_gemini_api_key' ) ? trim( (string) smg_get_gemini_api_key() ) : '' ) : self::gemini_key();
			if ( SMG_VNext_Preview_Client::configured() && ! smg_gemini_access_key_format_valid( $key ) ) $key = '';
            if ( $openrouter ) {
                $key = smg_or_saved_key();
                if ( ! is_string( $key ) || ! preg_match( '/^sk-or-v1-[A-Za-z0-9_-]{20,180}$/D', $key ) ) return self::error( 'provider_credential_required', 401, false );
            }
			if ( '' === $url ) return self::error( 'vnext_qa_not_provisioned', 503, false );
			if ( '' === $key ) {
				return new WP_Error( 'missing_api_key', __( 'Enter your Gemini API key in SEO Magic settings before generating content.', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] );
			}
			$token_result = self::access_token_result( $service );
			$token = (string) ( $token_result['token'] ?? '' );
			if ( '' === $token ) return is_wp_error( $token_result['error'] ?? null ) ? $token_result['error'] : self::error( 'vnext_qa_not_provisioned', 503, false );
			// A slow credential refresh must not consume the generation stage budget.
			// Credentials are now cached; the bounded caller retry can start afresh.
			$preparation_seconds = microtime( true ) - $request_started;
			if ( $preparation_seconds > max( 1, $transport_budget - ( $single_pass ? 50 : 31 ) ) ) return self::error( 'vnext_credentials_ready_retry', 503, true, '', [ 'retry_after' => 1 ] );
			$or_action = 'media' === $service ? 'image' : ( 'assistant' === $service && 'faq' !== $operation ? 'content_assistant' : 'meta' );
            if ( in_array( $service, [ 'metadata', 'media' ], true ) && function_exists( 'smg_get_action_ai_model' ) ) {
                $model = smg_get_action_ai_model( 'media' === $service ? 'image' : 'meta' );
            }
            $model_in_request = $openrouter ? smg_or_request_model( $model, $or_action ) : self::safe_model( $model );
            if ( $openrouter && '' === $model_in_request ) return self::error( 'provider_model_not_allowed', 400, false );
            $provider_name = $openrouter ? 'openrouter' : 'gemini';
            if ( ! $openrouter && ! array_key_exists( $model_in_request, smg_get_available_gemini_models() ) ) return new WP_Error( 'unsupported_model', __( 'Select an available model', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] );
			if ( ! $openrouter && SMG_VNext_Preview_Client::configured() && ! in_array( $model_in_request, smg_get_allowed_gemini_models(), true ) ) return self::error( 'preview_model_not_allowed', 400, false );
			$payload = [ 'contract' => self::CONTRACT, 'service' => $service, 'operation' => $operation, 'model' => $model_in_request, 'input_data' => $input_data ];
			$body = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( ! is_string( $body ) || strlen( $body ) > self::MAX_REQUEST_BYTES ) {
				return self::error( 'request_too_large', 413, false );
			}
			$request_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : self::uuid();
			// Record every outbound attempt before the blocking call, including media.
			smg_ai_record_transport( $provider_name, $service, $operation, $model_in_request, '', $request_id, 0, 'request_started', $request_started, [], 'transport.pending' );
			$response = wp_remote_post( $url, [
				'body' => $body,
				'headers' => array_merge( SMG_VNext_Commercial_Client::configured() ? [] : ( SMG_VNext_Preview_Client::configured() ? SMG_VNext_Preview_Client::headers() : [ 'X-SMG-QA-Access' => SMG_VNEXT_QA_REGISTRY_ACCESS_SECRET ] ), [
					'Content-Type' => 'application/json; charset=utf-8',
					'Accept' => 'application/json',
					'Authorization' => 'Bearer ' . $token,
					'X-SMG-Site-Origin' => self::site_origin(),
					( $openrouter ? 'X-SMG-OpenRouter-Key' : 'X-SMG-Gemini-Key' ) => $key,
                    'X-SMG-AI-Provider' => $openrouter ? 'openrouter' : 'gemini',
                    'X-SMG-Paid-Model-Consent' => ( $openrouter ? smg_or_paid_model_id( $model_in_request ) : smg_gemini_is_paid_model( $model_in_request ) ) ? $model_in_request : '',
					'X-SMG-Request-Id' => $request_id,
				] ),
				'timeout' => max( 1, $transport_budget - $preparation_seconds ),
				'limit_response_size' => self::MAX_RESPONSE_BYTES + 1,
				'redirection' => 0,
				'sslverify' => true,
				'blocking' => true,
			] );
			if ( is_wp_error( $response ) ) {
                smg_ai_record_transport( $provider_name, $service, $operation, $model_in_request, '', $request_id, 0, 'vnext_transport_error', $request_started );
				return self::error( 'vnext_transport_error', 503, true, $request_id, [
					'vnext_service'          => $service,
					'vnext_response_received' => false,
					'vnext_http_status'      => 0,
					'model_in_request'       => $model_in_request,
					'vnext_stage'            => 'transport',
				] );
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			$http_status = 100 <= $status && 599 >= $status ? $status : 0;
			$raw = (string) wp_remote_retrieve_body( $response );
			if ( strlen( $raw ) > self::MAX_RESPONSE_BYTES ) {
				smg_ai_record_transport( $provider_name, $service, $operation, $model_in_request, '', $request_id, $http_status, 'vnext_response_too_large', $request_started, [], 'response' );
				return self::error( 'vnext_response_too_large', 502, false, $request_id, [
					'vnext_service'          => $service,
					'vnext_response_received' => true,
					'vnext_http_status'      => $http_status,
					'model_in_request'       => $model_in_request,
					'vnext_stage'            => 'response',
				] );
			}
			$json = json_decode( $raw, true );
			if ( $status < 200 || $status >= 300 || ! is_array( $json ) || empty( $json['success'] ) || ( $json['contract'] ?? '' ) !== self::CONTRACT || ! array_key_exists( 'data', $json ) ) {
				$code = is_array( $json ) && isset( $json['error_code'] ) && preg_match( '/^[a-z0-9_]{3,64}$/', (string) $json['error_code'] ) ? (string) $json['error_code'] : 'vnext_request_failed';
				$retryable = is_array( $json ) && array_key_exists( 'retryable', $json ) ? (bool) $json['retryable'] : in_array( $status, [ 429, 500, 502, 503, 504 ], true );
				$diagnostics = self::safe_diagnostics( $json );
				$diagnostics['vnext_service'] = $service;
				$diagnostics['vnext_response_received'] = true;
				$diagnostics['vnext_http_status'] = $http_status;
				$diagnostics['model_in_request'] = $model_in_request;
				if ( function_exists( 'wp_remote_retrieve_header' ) ) {
					$header = trim( (string) wp_remote_retrieve_header( $response, 'retry-after' ) );
					$delay = ctype_digit( $header ) ? (int) $header : ( '' !== $header && false !== strtotime( $header ) ? max( 0, strtotime( $header ) - time() ) : 0 );
					if ( $delay > 0 ) $diagnostics['retry_after'] = max( (int) ( $diagnostics['retry_after'] ?? 0 ), min( DAY_IN_SECONDS, $delay ) );
				}
                smg_ai_record_transport( $provider_name, $service, $operation, $model_in_request, $diagnostics['model_used'] ?? '', $request_id, $http_status, $code, $request_started, $diagnostics['attempts'] ?? [], $diagnostics['stage'] ?? '', $diagnostics['validation_issue'] ?? '' );
				return self::error( $code, $status >= 400 && $status <= 599 ? $status : 502, $retryable, isset( $json['request_id'] ) ? (string) $json['request_id'] : $request_id, $diagnostics );
			}
            $safe = self::safe_diagnostics( $json );
            smg_ai_record_transport( $provider_name, $service, $operation, $model_in_request, $safe['model_used'] ?? '', $request_id, $http_status, 'success', $request_started, $safe['attempts'] ?? [] );
			$data = $json['data'];
			if ( 'woo' === $service && is_string( $data ) ) {
				$data = [ 'raw_text' => $data ];
			}
			if ( is_array( $data ) && isset( $json['model_used'] ) && ( self::model_allowed( $json['model_used'] ) || ( $openrouter && self::safe_openrouter_model_id( $json['model_used'] ) ) ) ) {
				$data['_smg_model_used'] = $json['model_used'];
			}
			if ( in_array( $service, [ 'woo', 'assistant' ], true ) ) {
				$qa_diagnostics = self::qa_success_diagnostics( $service, $json, $http_status, $request_id, $model_in_request );
			}
			return $data;
		}

		// Separate out parameter: never alter the returned provider content or save diagnostics in product data.
		private static function woo_success_diagnostics( $json, $http_status, $request_id, $model_in_request ) {
			return self::qa_success_diagnostics( 'woo', $json, $http_status, $request_id, $model_in_request );
		}

		private static function qa_success_diagnostics( $service, $json, $http_status, $request_id, $model_in_request ) {
			if ( ! in_array( $service, [ 'woo', 'assistant' ], true ) ) return null;
			if ( ! function_exists( 'smg_vnext_functional_qa_host' ) || ! smg_vnext_functional_qa_host() || ! is_admin() || ! current_user_can( 'manage_options' ) || ! function_exists( 'smg_vnext_functional_qa_diagnostics' ) ) return null;
			$data = self::safe_diagnostics( $json );
			$data['vnext_service'] = $service;
			$data['vnext_http_status'] = $http_status;
			$data['vnext_stage'] = 'response';
			$data['model_in_request'] = $model_in_request;
			$diagnostic = smg_vnext_functional_qa_diagnostics( $data );
			if ( ! is_array( $diagnostic ) ) return null;
			$id = $json['request_id'] ?? '';
			$diagnostic['request_id'] = is_string( $id ) && preg_match( '/^[a-f0-9-]{36}$/iD', $id ) ? $id : ( preg_match( '/^[a-f0-9-]{36}$/iD', $request_id ) ? $request_id : '' );
			return $diagnostic;
		}

		/**
		 * Validate a candidate Gemini key through the isolated Metadata Worker.
		 * The key is sent only in a request header and is never persisted here.
		 */
		public static function check_gemini_key( $candidate_key ) {
			if ( SMG_VNext_Commercial_Client::configured() || SMG_VNext_Preview_Client::configured() ) return smg_check_gemini_access_direct( $candidate_key );
			$candidate_key = trim( (string) $candidate_key );
			if ( strlen( $candidate_key ) < 20 || strlen( $candidate_key ) > 512 || preg_match( '/[\r\n]/', $candidate_key ) ) {
				return self::error( 'invalid_api_key_format', 400, false );
			}
			if ( ! self::is_enabled() ) return self::error( 'vnext_qa_not_enabled', 503, false );
			$endpoint = self::endpoint( 'metadata', 'provider-check' );
			$token_result = self::access_token_result( 'metadata' );
			$token = (string) ( $token_result['token'] ?? '' );
			if ( '' === $endpoint || '' === $token ) return is_wp_error( $token_result['error'] ?? null ) ? $token_result['error'] : self::error( 'vnext_qa_not_provisioned', 503, false );
			$request_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : self::uuid();
			$body = wp_json_encode( [ 'contract' => self::CONTRACT, 'service' => 'metadata' ] );
			$response = wp_remote_post( $endpoint, [
				'body' => $body,
				'headers' => [
					'Content-Type' => 'application/json; charset=utf-8',
					'Accept' => 'application/json',
					'Authorization' => 'Bearer ' . $token,
					'X-SMG-Site-Origin' => self::site_origin(),
					'X-SMG-QA-Access' => SMG_VNEXT_QA_REGISTRY_ACCESS_SECRET,
					'X-SMG-Gemini-Key' => $candidate_key,
					'X-SMG-Request-Id' => $request_id,
				],
				'timeout' => 8,
				'redirection' => 0,
				'sslverify' => true,
				'blocking' => true,
			] );
			if ( is_wp_error( $response ) ) return self::error( 'provider_check_unavailable', 503, true, $request_id );
			$status = (int) wp_remote_retrieve_response_code( $response );
			$raw = (string) wp_remote_retrieve_body( $response );
			$json = strlen( $raw ) <= 8192 ? json_decode( $raw, true ) : null;
			if ( 200 !== $status || ! is_array( $json ) || empty( $json['success'] ) || ( $json['contract'] ?? '' ) !== self::CONTRACT || true !== ( $json['valid'] ?? false ) ) {
				$code = is_array( $json ) && preg_match( '/^[a-z0-9_]{3,64}$/', (string) ( $json['error_code'] ?? '' ) ) ? (string) $json['error_code'] : ( 401 === $status || 403 === $status ? 'provider_key_rejected' : 'provider_check_unavailable' );
				return self::error( $code, $status >= 400 && $status <= 599 ? $status : 502, in_array( $status, [ 429, 500, 502, 503, 504 ], true ), isset( $json['request_id'] ) ? (string) $json['request_id'] : $request_id );
			}
			return [ 'valid' => true, 'latency_ms' => max( 0, min( 30000, (int) ( $json['latency_ms'] ?? 0 ) ) ), 'request_id' => preg_match( '/^[a-f0-9-]{36}$/i', (string) ( $json['request_id'] ?? '' ) ) ? $json['request_id'] : $request_id ];
		}

		private static function endpoint( $service, $route = 'generate' ) {
			$routes = [ 'generate' => '/v1/generate', 'provider-check' => '/v1/provider-check' ];
			if ( SMG_VNext_Commercial_Client::configured() ) return in_array( $service, self::SERVICES, true ) && 'generate' === $route ? SMG_VNext_Commercial_Client::BASE . '/generate' : '';
			if ( SMG_VNext_Preview_Client::configured() ) return in_array( $service, self::SERVICES, true ) && 'generate' === $route ? SMG_VNext_Preview_Client::BASE . '/v1/generate' : '';
			if ( ! in_array( $service, self::SERVICES, true ) || ! isset( $routes[ $route ] ) ) return '';
			$registration_url = self::registry_endpoint( 'register' );
			$suffix = '/v1/install/register';
			if ( '' === $registration_url || substr( $registration_url, -strlen( $suffix ) ) !== $suffix ) return '';
			$base = substr( $registration_url, 0, -strlen( $suffix ) );
			return $base . $routes[ $route ];
		}

		private static function allowed_fields( $service, $operation ) {
			$fields = [
				'metadata' => [ 'post_metadata' => [ 'content', 'language', 'site_topic', 'prompt_profile', 'content_type', 'generation_mode', 'current_metadata' ] ],
				'media' => [ 'image_metadata' => [ 'image_data', 'mime_type', 'language', 'context_text', 'generation_mode', 'current_metadata' ] ],
				'assistant' => [
					'blueprint' => [ 'source_segments_json', 'source_fact_ledger_json', 'source_reference_json', 'language', 'site_topic', 'title', 'focus_keyword', 'user_context' ],
					'rewrite' => [ 'rewrite_blueprint', 'structure_template', 'language', 'site_topic', 'focus_keyword', 'user_context', 'source_word_count', 'retry_feedback' ],
					'optimize' => [ 'content_body', 'language', 'site_topic', 'focus_keyword', 'user_context', 'rewrite_blueprint', 'structure_template', 'source_word_count', 'post_title', 'source_reference_json', 'source_fact_ledger_json', 'edit_protocol' ],
					'faq' => [ 'content_body', 'language', 'site_topic' ], 'keyword' => [ 'content_body', 'language', 'site_topic' ],
				],
				'audit' => [
					'backlink_analysis' => [ 'domain', 'link_count', 'page_title', 'site_topic', 'language', 'safe_browsing_flag', 'safe_browsing_type' ],
					'backlink_audit' => [ 'domain', 'link_count', 'page_title', 'site_topic', 'language', 'safe_browsing_flag', 'safe_browsing_type' ],
					'backlink_strategy' => [ 'site_url', 'site_topic', 'language' ], 'health_advice' => [ 'issue_name', 'issue_desc', 'language' ],
				],
				'linking' => [ 'auto_link_terms' => [ 'summary', 'content', 'language', 'site_topic' ] ],
				'schema' => [ 'schema_gen' => [ 'content_body', 'language', 'schema_type' ], 'schema_generation' => [ 'content_body', 'language', 'schema_type' ] ],
				'woo' => [
					'title' => [ 'context', 'language', 'tone', 'keyword' ], 'description' => [ 'context', 'language', 'tone', 'audience', 'keywords', 'word_count' ],
					'short_desc' => [ 'context', 'language' ], 'tags' => [ 'context', 'language' ],
				],
			];
			return $fields[ $service ][ $operation ] ?? [];
		}

		private static function token( $service ) {
			return self::access_token( $service );
		}

		private static function site_origin() {
			$parts = wp_parse_url( home_url( '/' ) );
			if ( ! is_array( $parts ) || 'https' !== strtolower( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) || isset( $parts['port'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) return '';
			return 'https://' . strtolower( (string) $parts['host'] );
		}

		private static function has_valid_session( $service_state ) {
			return is_array( $service_state )
				&& ! empty( $service_state['access_token'] )
				&& (int) ( $service_state['expires_at'] ?? 0 ) > time() + 30;
		}

		/**
		 * Return a token together with a sanitized refresh error for diagnostics.
		 * Generation callers still receive only a string through access_token().
		 */
		private static function access_token_result( $service ) {
			if ( SMG_VNext_Commercial_Client::configured() ) {
				$token = SMG_VNext_Commercial_Client::token( $service );
				return is_wp_error( $token ) ? [ 'token' => '', 'error' => $token ] : [ 'token' => $token, 'error' => null ];
			}
			if ( SMG_VNext_Preview_Client::configured() ) {
				$token = SMG_VNext_Preview_Client::token( $service );
				return is_wp_error( $token ) ? [ 'token' => '', 'error' => $token ] : [ 'token' => $token, 'error' => null ];
			}
			if ( ! in_array( $service, self::SERVICES, true ) ) return [ 'token' => '', 'error' => self::error( 'invalid_service', 400, false ) ];
			$state = self::load_state();
			$origin = self::site_origin();
			$service_state = $state['services'][ $service ] ?? [];
			if ( empty( $state['installation_id'] ) || empty( $state['origin'] ) || $state['origin'] !== $origin || empty( $service_state['refresh_secret'] ) ) {
				return [ 'token' => '', 'error' => self::error( 'vnext_installation_not_registered', 401, false ) ];
			}
			if ( self::pro_session_expected( $state ) ) {
				if ( ! self::has_active_pro_entitlement() ) {
					$result = self::renew_pro_session( false );
					if ( is_wp_error( $result ) ) return [ 'token' => '', 'error' => $result ];
				}
				$state = self::load_state();
				$service_state = $state['services'][ $service ] ?? [];
				if ( ! self::has_active_pro_entitlement() ) return [ 'token' => '', 'error' => self::error( 'pro_session_incomplete', 403, false ) ];
				return [ 'token' => (string) $service_state['access_token'], 'error' => null ];
			}
			if ( self::has_valid_session( $service_state ) ) return [ 'token' => (string) $service_state['access_token'], 'error' => null ];
			$payload = [
				'installation_id'          => $state['installation_id'],
				'site_origin'              => $origin,
				'service'                  => $service,
				'refresh_hash'             => hash( 'sha256', (string) $service_state['refresh_secret'] ),
				'registration_fingerprint' => (string) ( $state['registration_fingerprint'] ?? '' ),
			];
			$request_started_at = time();
			$response = self::post_registry_request( 'refresh', $payload );
			$expires_in = is_array( $response ) ? (int) ( $response['expires_in'] ?? 0 ) : 0;
			if ( is_wp_error( $response ) ) return [ 'token' => '', 'error' => $response ];
			if ( ! in_array( $response['tier'] ?? null, [ 'free', 'pro' ], true ) || ( $response['service'] ?? '' ) !== $service || empty( $response['access_token'] ) || ! preg_match( '/^[A-Za-z0-9._-]{40,4096}$/', (string) $response['access_token'] ) || $expires_in < 5 || $expires_in > 900 || (int) ( $response['refresh_expires_at'] ?? 0 ) <= time() ) {
				return [ 'token' => '', 'error' => self::error( 'registry_refresh_invalid_response', 502, false ) ];
			}
			$state['services'][ $service ]['access_token'] = (string) $response['access_token'];
			// Base expiry on request start, not response receipt, so network latency
			// cannot extend a Pro token beyond the signed license expiry.
			$state['services'][ $service ]['expires_at'] = $request_started_at + $expires_in;
			$state['services'][ $service ]['refresh_expires_at'] = (int) $response['refresh_expires_at'];
			$state['services'][ $service ]['tier'] = $response['tier'];
			if ( ! self::save_state( $state ) ) return [ 'token' => '', 'error' => self::error( 'registry_refresh_persist_failed', 503, false ) ];
			return [ 'token' => (string) $response['access_token'], 'error' => null ];
		}

		private static function access_token( $service ) {
			$result = self::access_token_result( $service );
			return (string) ( $result['token'] ?? '' );
		}

		private static function pro_attestation( $service, $installation_id, $origin ) {
			if ( ! function_exists( 'apply_filters' ) ) return '';
			$value = apply_filters( 'smg_vnext_pro_entitlement_attestation', '', $service, $installation_id, $origin );
			return is_string( $value ) && strlen( $value ) <= 8192 ? $value : '';
		}

		private static function registry_endpoint( $action ) {
			if ( ! defined( 'SMG_VNEXT_QA_REGISTRY_ENDPOINT' ) || ! in_array( $action, [ 'register', 'refresh', 'revoke' ], true ) ) return '';
			$url   = (string) SMG_VNEXT_QA_REGISTRY_ENDPOINT;
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || 'https' !== strtolower( $parts['scheme'] ?? '' ) || '/v1/install' !== ( $parts['path'] ?? '' ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) return '';
			if ( 'smg-vnext-registry-qa.seo-magico-click.workers.dev' !== strtolower( (string) ( $parts['host'] ?? '' ) ) ) return '';
			return rtrim( $url, '/' ) . '/' . $action;
		}

		private static function post_registry_request( $action, $payload, &$diagnostic = null ) {
			$diagnostic = [ 'http' => 0, 'request_id' => '' ];
			$url = self::registry_endpoint( $action );
			if ( ! self::is_registry_enabled() || '' === $url ) return self::error( 'vnext_registry_not_configured', 503, false );
			$body = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( ! is_string( $body ) || strlen( $body ) > 16384 ) return self::error( 'registration_payload_invalid', 400, false );
			$request_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : self::uuid();
			$diagnostic['request_id'] = preg_match( '/^[a-f0-9-]{36}$/iD', $request_id ) ? $request_id : '';
			$response = wp_remote_post( $url, [
				'body' => $body,
				'headers' => [ 'Content-Type' => 'application/json; charset=utf-8', 'Accept' => 'application/json', 'X-SMG-Site-Origin' => self::site_origin(), 'X-SMG-QA-Access' => SMG_VNEXT_QA_REGISTRY_ACCESS_SECRET, 'X-SMG-Request-Id' => $request_id ],
				'timeout' => 12, 'limit_response_size' => 32769, 'redirection' => 0, 'sslverify' => true, 'blocking' => true,
			] );
			if ( is_wp_error( $response ) ) return self::error( 'registration_transport_error', 503, true, $request_id );
			$status = (int) wp_remote_retrieve_response_code( $response );
			$diagnostic['http'] = $status >= 100 && $status <= 599 ? $status : 0;
			$raw = (string) wp_remote_retrieve_body( $response );
			if ( strlen( $raw ) > 32768 ) return self::error( 'registration_response_too_large', 502, false, $request_id );
			$json = json_decode( $raw, true );
			if ( $status < 200 || $status >= 300 || ! is_array( $json ) || empty( $json['success'] ) ) {
				$code = is_array( $json ) && preg_match( '/^[a-z0-9_]{3,64}$/', (string) ( $json['error_code'] ?? '' ) ) ? (string) $json['error_code'] : 'registration_failed';
				return self::error( $code, $status >= 400 && $status <= 599 ? $status : 502, in_array( $status, [ 429, 500, 502, 503, 504 ], true ), isset( $json['request_id'] ) ? (string) $json['request_id'] : $request_id );
			}
			return $json;
		}

		private static function registry_probe_url( $path ) {
			$allowed = [ '/health', '/__qa/auth-probe', '/__qa/pro-entitlement-probe' ];
			return in_array( $path, $allowed, true ) ? 'https://smg-vnext-registry-qa.seo-magico-click.workers.dev' . $path : '';
		}

		private static function post_registry_probe( $path, $payload ) {
			$url = self::registry_probe_url( $path );
			if ( ! self::is_registry_enabled() || '' === $url ) return self::error( 'vnext_registry_not_configured', 503, false );
			$body = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( ! is_string( $body ) || strlen( $body ) > 8192 ) return self::error( 'registration_payload_invalid', 400, false );
			$request_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : self::uuid();
			$response = wp_remote_post( $url, [
				'body' => $body,
				'headers' => [ 'Content-Type' => 'application/json; charset=utf-8', 'Accept' => 'application/json', 'X-SMG-Site-Origin' => self::site_origin(), 'X-SMG-QA-Access' => SMG_VNEXT_QA_REGISTRY_ACCESS_SECRET, 'X-SMG-Request-Id' => $request_id ],
				'timeout' => 8, 'redirection' => 0, 'sslverify' => true, 'blocking' => true,
			] );
			if ( is_wp_error( $response ) ) return self::error( 'registry_probe_unavailable', 503, true, $request_id );
			$status = (int) wp_remote_retrieve_response_code( $response );
			$raw = (string) wp_remote_retrieve_body( $response );
			$json = strlen( $raw ) <= 8192 ? json_decode( $raw, true ) : null;
			if ( 200 !== $status || ! is_array( $json ) || empty( $json['success'] ) ) {
				$code = is_array( $json ) && preg_match( '/^[a-z0-9_]{3,64}$/', (string) ( $json['error_code'] ?? '' ) ) ? (string) $json['error_code'] : 'registry_probe_failed';
				return self::error( $code, $status >= 400 && $status <= 599 ? $status : 502, in_array( $status, [ 429, 500, 502, 503, 504 ], true ), isset( $json['request_id'] ) ? (string) $json['request_id'] : $request_id );
			}
			return $json;
		}

		/** Check Registry and all private service bindings without calling Gemini. */
		public static function check_registry_health() {
			$url = self::registry_probe_url( '/health' );
			if ( ! self::is_registry_enabled() || '' === $url ) return self::error( 'vnext_registry_not_configured', 503, false );
			$response = wp_remote_get( $url, [
				'headers' => [ 'Accept' => 'application/json', 'X-SMG-Site-Origin' => self::site_origin(), 'X-SMG-QA-Access' => SMG_VNEXT_QA_REGISTRY_ACCESS_SECRET ],
				'timeout' => 8, 'redirection' => 0, 'sslverify' => true, 'blocking' => true,
			] );
			if ( is_wp_error( $response ) ) return self::error( 'registry_health_unavailable', 503, true );
			$status = (int) wp_remote_retrieve_response_code( $response );
			$raw = (string) wp_remote_retrieve_body( $response );
			$json = strlen( $raw ) <= 16384 ? json_decode( $raw, true ) : null;
			if ( 200 !== $status || ! is_array( $json ) || ! in_array( $json['status'] ?? '', [ 'ready', 'degraded' ], true ) || ( $json['service'] ?? '' ) !== 'registry' || ( $json['contract'] ?? '' ) !== self::CONTRACT || ! preg_match( '/^[0-9A-Za-z._-]{1,64}$/', (string) ( $json['version'] ?? '' ) ) || ! is_array( $json['services'] ?? null ) ) {
				return self::error( 'registry_health_invalid', $status >= 400 && $status <= 599 ? $status : 502, false );
			}
			$services = [];
			foreach ( $json['services'] as $item ) {
				if ( ! is_array( $item ) || ! in_array( $item['service'] ?? '', self::SERVICES, true ) || ! in_array( $item['status'] ?? '', [ 'ready', 'unavailable' ], true ) ) return self::error( 'registry_health_invalid', 502, false );
				$service = (string) $item['service'];
				if ( isset( $services[ $service ] ) ) return self::error( 'registry_health_invalid', 502, false );
				$services[ $service ] = [ 'status' => (string) $item['status'], 'version' => preg_match( '/^[0-9A-Za-z._-]{1,64}$/', (string) ( $item['version'] ?? '' ) ) ? (string) $item['version'] : '' ];
			}
			if ( count( $services ) !== count( self::SERVICES ) ) return self::error( 'registry_health_invalid', 502, false );
			return [ 'status' => (string) $json['status'], 'version' => (string) $json['version'], 'services' => $services ];
		}

		/** Exercise a private service's auth/contract guard using its intentionally invalid QA payload. */
		public static function probe_service_auth( $service ) {
			$service = sanitize_key( (string) $service );
			if ( ! self::is_registry_enabled() || ! in_array( $service, self::SERVICES, true ) ) return self::error( 'vnext_registry_not_configured', 503, false );
			$token_result = self::access_token_result( $service );
			$token = (string) ( $token_result['token'] ?? '' );
			if ( '' === $token ) return $token_result['error'] instanceof WP_Error ? $token_result['error'] : self::error( 'vnext_service_not_registered', 401, false );
			$result = self::post_registry_probe( '/__qa/auth-probe', [ 'service' => $service, 'site_origin' => self::site_origin(), 'access_token' => $token ] );
			if ( is_wp_error( $result ) ) return $result;
			if ( ( $result['service'] ?? '' ) !== $service || true !== ( $result['authorized'] ?? false ) || 400 !== (int) ( $result['status'] ?? 0 ) || 'invalid_contract' !== ( $result['error_code'] ?? '' ) ) return self::error( 'service_auth_probe_failed', 502, false );
			return [ 'service' => $service, 'authorized' => true, 'http_status' => 400, 'error_code' => 'invalid_contract' ];
		}

		/** Verify that a Free-scoped Woo token cannot pass the Pro entitlement guard. */
		public static function probe_free_pro_denial() {
			if ( ! self::is_registry_enabled() ) return self::error( 'vnext_registry_not_configured', 503, false );
			$token_result = self::access_token_result( 'woo' );
			$token = (string) ( $token_result['token'] ?? '' );
			if ( '' === $token ) return $token_result['error'] instanceof WP_Error ? $token_result['error'] : self::error( 'vnext_service_not_registered', 401, false );
			$result = self::post_registry_probe( '/__qa/pro-entitlement-probe', [ 'site_origin' => self::site_origin(), 'access_token' => $token ] );
			if ( is_wp_error( $result ) ) return $result;
			if ( true !== ( $result['free_token_rejected'] ?? false ) || 403 !== (int) ( $result['status'] ?? 0 ) || 'pro_entitlement_required' !== ( $result['error_code'] ?? '' ) ) return self::error( 'free_pro_guard_probe_failed', 502, false );
			return [ 'authorized' => false, 'http_status' => 403, 'error_code' => 'pro_entitlement_required' ];
		}

		private static function state_key() {
			if ( ! function_exists( 'wp_salt' ) || ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_decrypt' ) ) return '';
			$material = (string) wp_salt( 'auth' ) . '|' . (string) wp_salt( 'secure_auth' );
			return strlen( $material ) >= 64 ? hash( 'sha256', $material, true ) : '';
		}

		private static function load_state() {
			$record = get_option( self::OPTION_NAME, [] );
			$key = self::state_key();
			if ( ! $key || ! is_array( $record ) || empty( $record['sealed'] ) ) return [];
			$packed = base64_decode( strtr( (string) $record['sealed'], '-_', '+/' ), true );
			if ( ! is_string( $packed ) || strlen( $packed ) < 29 ) return [];
			$iv = substr( $packed, 0, 12 ); $tag = substr( $packed, 12, 16 ); $ciphertext = substr( $packed, 28 );
			$plain = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::OPTION_NAME );
			$state = is_string( $plain ) ? json_decode( $plain, true ) : null;
			return is_array( $state ) ? $state : [];
		}

		private static function save_state( $state ) {
			$key = self::state_key();
			if ( ! $key || ! is_array( $state ) || ! function_exists( 'openssl_encrypt' ) ) return false;
			$iv = random_bytes( 12 ); $tag = '';
			$plain = wp_json_encode( $state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			$ciphertext = is_string( $plain ) ? openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::OPTION_NAME ) : false;
			if ( ! is_string( $ciphertext ) || 16 !== strlen( $tag ) ) return false;
			$sealed = rtrim( strtr( base64_encode( $iv . $tag . $ciphertext ), '+/', '-_' ), '=' );
			$record = [ 'sealed' => $sealed ];
			if ( get_option( self::OPTION_NAME, null ) === null ) return add_option( self::OPTION_NAME, $record, '', false );
			return update_option( self::OPTION_NAME, $record, false );
		}

		public static function admin_menu() {
			add_options_page( __( 'SEO Magic VNext QA', 'seo-magico' ), __( 'SEO Magic VNext QA', 'seo-magico' ), 'manage_options', 'smg-vnext-qa', [ __CLASS__, 'render_admin_page' ] );
		}

		public static function render_admin_page() {
			if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You do not have permission to access this page.', 'seo-magico' ) );
			$state = self::load_state();
			$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			$notice = isset( $_GET['smg_vnext_state'] ) ? sanitize_key( wp_unslash( $_GET['smg_vnext_state'] ) ) : '';
			$notice_service = isset( $_GET['smg_vnext_service'] ) ? sanitize_key( wp_unslash( $_GET['smg_vnext_service'] ) ) : '';
			$notice_code = isset( $_GET['smg_vnext_code'] ) ? sanitize_key( wp_unslash( $_GET['smg_vnext_code'] ) ) : '';
			$health_summary = isset( $_GET['smg_vnext_health_summary'] ) ? sanitize_text_field( wp_unslash( $_GET['smg_vnext_health_summary'] ) ) : '';
			echo '<div class="wrap"><h1>' . esc_html__( 'SEO Magic VNext QA connection', 'seo-magico' ) . '</h1>';
			echo '<p>' . esc_html__( 'This opt-in page connects this WordPress installation to isolated QA Workers only. It does not enable production routing.', 'seo-magico' ) . '</p>';
			if ( $notice ) {
				$is_error = in_array( $notice, [ 'error', 'health_fail', 'probe_fail', 'pro_guard_fail', 'pro_upgrade_fail', 'refresh_fail', 'refresh_partial' ], true );
				echo '<div class="notice notice-' . ( $is_error ? 'error' : 'success' ) . '"><p>' . esc_html( self::notice_text( $notice ) );
				if ( in_array( $notice, [ 'refresh_fail', 'refresh_partial', 'pro_upgrade_fail' ], true ) && $notice_code ) echo ' ' . esc_html( 'Registry code: ' . $notice_code . '.' );
				if ( in_array( $notice, [ 'probe_pass', 'probe_fail' ], true ) && in_array( $notice_service, self::SERVICES, true ) ) echo ' ' . esc_html( ucfirst( $notice_service ) . ( 'probe_pass' === $notice ? ' auth/contract guard passed.' : ' probe failed (' . ( $notice_code ?: 'unknown' ) . ').' ) );
				if ( in_array( $notice, [ 'pro_guard_pass', 'pro_guard_fail' ], true ) ) echo ' ' . esc_html( 'pro_guard_pass' === $notice ? 'Free access was denied Pro-only operation as expected.' : 'Free-to-Pro denial probe failed (' . ( $notice_code ?: 'unknown' ) . ').' );
				if ( in_array( $notice, [ 'health_ready', 'health_degraded' ], true ) && $health_summary ) echo ' ' . esc_html( $health_summary );
				echo '</p></div>';
			}
			if ( ! self::is_registry_enabled() ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'The isolated QA Registry is not provisioned for this server. No registration or generation request can be sent.', 'seo-magico' ) . '</p></div>';
			} else {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="smg_vnext_check_health">';
				wp_nonce_field( 'smg_vnext_check_health' ); submit_button( __( 'Check Registry and private Worker health (no Gemini)', 'seo-magico' ), 'secondary' ); echo '</form>';
				if ( empty( $state['installation_id'] ) ) {
					echo '<p>' . esc_html__( 'No installation is registered. An administrator can connect all seven Free services in one step. No DNS changes, account, or Pro license are required.', 'seo-magico' ) . '</p>';
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="smg_vnext_begin_registration">';
					wp_nonce_field( 'smg_vnext_begin_registration' ); submit_button( __( 'Connect Free services', 'seo-magico' ) ); echo '</form>';
				} else {
					echo '<p><strong>' . esc_html__( 'Site:', 'seo-magico' ) . '</strong> ' . esc_html( $host ) . '</p>';
					echo '<p><strong>' . esc_html__( 'Registration record:', 'seo-magico' ) . '</strong> ' . esc_html( sanitize_text_field( $state['status'] ?? 'pending' ) ) . '</p>';
					$active = array_filter( $state['services'] ?? [], function ( $item ) { return self::has_valid_session( $item ); } );
					$session_status = 7 === count( $active ) ? __( 'valid', 'seo-magico' ) : ( $active ? __( 'partial; refresh required', 'seo-magico' ) : __( 'expired or unavailable', 'seo-magico' ) );
					echo '<p><strong>' . esc_html__( 'Session credentials:', 'seo-magico' ) . '</strong> ' . esc_html( $session_status . ' (' . count( $active ) . '/' . count( self::SERVICES ) . ')' ) . '</p>';
					if ( $active ) {
						echo '<h2>' . esc_html__( 'Registered services', 'seo-magico' ) . '</h2><ul>';
						foreach ( self::SERVICES as $service ) {
							$service_state = $state['services'][ $service ] ?? [];
							$service_active = self::has_valid_session( $service_state );
							$service_label = $service_active ? ( $service_state['tier'] ?? 'free' ) : ( ! empty( $service_state['access_token'] ) ? __( 'refresh required', 'seo-magico' ) : __( 'not registered', 'seo-magico' ) );
							echo '<li>' . esc_html( $service . ': ' . $service_label );
							if ( $service_active ) {
								echo ' <form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="smg_vnext_probe_service"><input type="hidden" name="service" value="' . esc_attr( $service ) . '">';
								wp_nonce_field( 'smg_vnext_probe_service' ); submit_button( __( 'Verify auth (no Gemini)', 'seo-magico' ), 'secondary small', 'submit', false ); echo '</form>';
							}
							echo '</li>';
						}
						echo '</ul>';
					}
					if ( 7 !== count( $active ) ) {
						$can_refresh = ! empty( $state['installation_id'] ) && ( $state['origin'] ?? '' ) === self::site_origin() && preg_match( '/^[a-f0-9]{64}$/', (string) ( $state['registration_fingerprint'] ?? '' ) );
						$retry_action = $can_refresh ? 'smg_vnext_refresh_registration' : 'smg_vnext_begin_registration';
						$retry_nonce  = $can_refresh ? 'smg_vnext_refresh_registration' : 'smg_vnext_begin_registration';
						echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $retry_action ) . '">';
						wp_nonce_field( $retry_nonce ); submit_button( $can_refresh ? __( 'Refresh session credentials', 'seo-magico' ) : ( $active ? __( 'Retry incomplete service setup', 'seo-magico' ) : __( 'Retry service connection', 'seo-magico' ) ) ); echo '</form>';
					}
					if ( self::has_valid_session( $state['services']['woo'] ?? [] ) ) {
						echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="smg_vnext_probe_free_pro_denial">';
						wp_nonce_field( 'smg_vnext_probe_free_pro_denial' ); submit_button( __( 'Verify Free is denied Pro operations (no Gemini)', 'seo-magico' ), 'secondary' ); echo '</form>';
					}
					if ( defined( 'SMG_PRO_VNEXT_PACKAGE' ) && true === SMG_PRO_VNEXT_PACKAGE
						&& 'active' === ( $state['status'] ?? '' ) && self::site_origin() === ( $state['origin'] ?? '' )
						&& preg_match( '/^[a-f0-9]{64}$/D', (string) ( $state['registration_fingerprint'] ?? '' ) ) ) {
						echo '<p>' . esc_html( self::has_active_pro_entitlement() ? __( 'QA Pro session active. Renew before it expires if needed.', 'seo-magico' ) : __( 'QA Pro session unavailable or expired. Renew the signed entitlement to unlock Pro features.', 'seo-magico' ) ) . '</p>';
						echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="smg_vnext_upgrade_pro_entitlement">';
						wp_nonce_field( 'smg_vnext_upgrade_pro_entitlement' ); submit_button( __( 'Renew / upgrade QA session with signed Pro entitlement (no Gemini)', 'seo-magico' ), 'secondary' ); echo '</form>';
					}
					if ( preg_match( '/^[a-f0-9]{64}$/', (string) ( $state['registration_fingerprint'] ?? '' ) ) ) {
						echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="smg_vnext_revoke_installation">';
						wp_nonce_field( 'smg_vnext_revoke_installation' ); submit_button( __( 'Revoke / cancel this registration', 'seo-magico' ), 'delete' ); echo '</form>';
					}
				}
			}
			$diag = get_option( self::RENEWAL_DIAGNOSTIC, [] );
			if ( is_array( $diag ) && isset( $diag['at'], $diag['result'] ) ) {
				echo '<h2>' . esc_html__( 'Last signed Pro renewal (no credentials)', 'seo-magico' ) . '</h2><p>' . esc_html( gmdate( 'Y-m-d H:i:s', (int) $diag['at'] ) . ' UTC — ' . ( 'success' === $diag['result'] ? 'success' : self::renewal_code( $diag['result'] ) ) . ' — issuer: ' . self::renewal_code( $diag['issuer'] ?? '' ) ) . '</p>';
				$id = $diag['registry']['request_id'] ?? '';
				if ( is_string( $id ) && preg_match( '/^[a-f0-9-]{36}$/iD', $id ) ) echo '<p>' . esc_html( 'Registry HTTP ' . (int) ( $diag['registry']['http'] ?? 0 ) . ' — request ID: ' . $id ) . '</p>';
				echo '<ul>';
				foreach ( self::SERVICES as $service ) {
					$row = $diag['services'][ $service ] ?? [];
					if ( ! is_array( $row ) || ! in_array( $row['tier'] ?? '', [ 'pro', 'free', 'missing', 'invalid' ], true ) ) continue;
					echo '<li>' . esc_html( $service . ': ' . $row['tier'] . ' / ' . ( 'accepted' === ( $row['result'] ?? '' ) ? 'accepted' : self::renewal_code( $row['result'] ?? '' ) ) ) . '</li>';
				}
				echo '</ul>';
			}
			if ( in_array( $notice, [ 'health_ready', 'health_degraded' ], true ) && $health_summary ) echo '<p><strong>' . esc_html__( 'Service results:', 'seo-magico' ) . '</strong> ' . esc_html( $health_summary ) . '</p>';
			echo '<p>' . esc_html__( 'Credentials are encrypted in this WordPress database using the site authentication salts. Changing those salts requires registering again. The declared site address is an installation label, not proof of domain ownership. Requests are limited and can be revoked; manual editing remains available without a Gemini key or Pro license. QA auth/health probes do not send Gemini content or keys.', 'seo-magico' ) . '</p></div>';
		}

		public static function begin_registration() {
			self::require_admin_action( 'smg_vnext_begin_registration' );
			$existing = self::load_state();
			if ( ! self::is_registry_enabled() || ! self::state_key() ) self::redirect_admin( 'error' );
			$origin = self::site_origin();
			$parts = wp_parse_url( $origin );
			if ( ! $origin || ! is_array( $parts ) || empty( $parts['host'] ) ) self::redirect_admin( 'error' );
			$services = is_array( $existing['services'] ?? null ) ? $existing['services'] : [];
			$pending = ! empty( $existing['installation_id'] ) && ( $existing['origin'] ?? '' ) === $origin && in_array( $existing['status'] ?? '', [ 'registering', 'registration_pending', 'partial' ], true );
			if ( ! $pending ) {
				$existing_active = array_filter( $services, static function ( $item ) { return ! empty( $item['access_token'] ); } );
				if ( $existing_active ) self::redirect_admin( 'error' );
				$installation_id = self::uuid();
				$services = [];
				foreach ( self::SERVICES as $service ) $services[ $service ] = [ 'refresh_secret' => self::base64url( random_bytes( 32 ) ), 'access_token' => '', 'expires_at' => 0, 'tier' => 'free' ];
				$state = [ 'installation_id' => $installation_id, 'origin' => $origin, 'registration_fingerprint' => '', 'status' => 'registering', 'services' => $services ];
				if ( ! self::save_state( $state ) ) self::redirect_admin( 'error' );
			} else {
				$installation_id = (string) $existing['installation_id'];
				$state = $existing;
			}
			$refresh_hashes = [];
			foreach ( self::SERVICES as $service ) {
				if ( empty( $services[ $service ]['refresh_secret'] ) ) self::redirect_admin( 'error' );
				$refresh_hashes[ $service ] = hash( 'sha256', (string) $services[ $service ]['refresh_secret'] );
			}
			$payload = [ 'installation_id' => $installation_id, 'site_origin' => $origin, 'refresh_hashes' => $refresh_hashes ];
			$attestation = self::pro_attestation( 'all', $installation_id, $origin );
			if ( self::pro_session_expected( $state ) && '' === $attestation ) self::redirect_admin( 'error' );
			if ( '' !== $attestation ) $payload['pro_attestation'] = $attestation;
			$request_started_at = time();
			$result = self::post_registry_request( 'register', $payload );
			if ( is_wp_error( $result ) || ! is_array( $result['services'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/', (string) ( $result['registration_fingerprint'] ?? '' ) ) ) {
				$state['status'] = 'registration_pending';
				$state['registration_error'] = is_wp_error( $result ) ? $result->get_error_code() : 'registration_response_invalid';
				self::save_state( $state );
				self::redirect_admin( 'error' );
			}
			$state['registration_fingerprint'] = (string) $result['registration_fingerprint'];
			$registered = 0;
			foreach ( self::SERVICES as $service ) {
				$item = $result['services'][ $service ] ?? [];
				$expires_in = (int) ( $item['expires_in'] ?? 0 );
				if ( empty( $item['success'] ) || ! preg_match( '/^[A-Za-z0-9._-]{40,4096}$/', (string) ( $item['access_token'] ?? '' ) ) || $expires_in < 5 || $expires_in > 900 || (int) ( $item['refresh_expires_at'] ?? 0 ) <= time() || ! in_array( $item['tier'] ?? '', [ 'free', 'pro' ], true ) ) {
					$state['services'][ $service ]['registration_error'] = sanitize_key( (string) ( $item['error_code'] ?? 'service_incomplete' ) );
					continue;
				}
				$state['services'][ $service ]['access_token'] = (string) $item['access_token'];
				$state['services'][ $service ]['expires_at'] = $request_started_at + $expires_in;
				$state['services'][ $service ]['refresh_expires_at'] = (int) $item['refresh_expires_at'];
				$state['services'][ $service ]['tier'] = $item['tier'];
				unset( $state['services'][ $service ]['registration_error'] );
				$registered++;
			}
			$state['status'] = 7 === $registered ? 'active' : ( $registered ? 'partial' : 'registration_pending' );
			$state['domain_identity_verified'] = false;
			self::save_state( $state );
			self::redirect_admin( 7 === $registered ? 'registered' : ( $registered ? 'partial' : 'error' ) );
		}

		/** Refresh the existing installation without creating a duplicate Registry record. */
		public static function refresh_registration() {
			self::require_admin_action( 'smg_vnext_refresh_registration' );
			if ( self::pro_session_expected( self::load_state() ) ) {
				$result = self::renew_pro_session( true );
				self::redirect_admin( is_wp_error( $result ) ? 'refresh_fail' : 'refresh_success', is_wp_error( $result ) ? [ 'smg_vnext_code' => $result->get_error_code() ] : [] );
			}
			$state  = self::load_state();
			$origin = self::site_origin();
			if ( ! self::is_registry_enabled() || ! self::state_key() || empty( $state['installation_id'] ) || ( $state['origin'] ?? '' ) !== $origin || ! preg_match( '/^[a-f0-9]{64}$/', (string) ( $state['registration_fingerprint'] ?? '' ) ) ) {
				self::redirect_admin( 'refresh_fail', [ 'smg_vnext_code' => 'registration_state_invalid' ] );
			}

			$first_error = '';
			foreach ( self::SERVICES as $service ) {
				$result = self::access_token_result( $service );
				if ( empty( $result['token'] ) && is_wp_error( $result['error'] ?? null ) && '' === $first_error ) $first_error = sanitize_key( $result['error']->get_error_code() );
			}
			$state  = self::load_state();
			$active = array_filter( $state['services'] ?? [], function ( $item ) { return self::has_valid_session( $item ); } );
			if ( count( $active ) === count( self::SERVICES ) ) {
				$state['status'] = 'active';
				self::save_state( $state );
				self::redirect_admin( 'refresh_success' );
			}
			$state['status'] = 'active';
			self::save_state( $state );
			self::redirect_admin( count( $active ) ? 'refresh_partial' : 'refresh_fail', [ 'smg_vnext_code' => $first_error ?: 'registration_refresh_failed' ] );
		}

		/**
		 * Re-provision the same QA installation with a signed Pro entitlement.
		 * This is idempotent: it reuses the existing installation ID, refresh
		 * hashes and Registry fingerprint, and never revokes or creates a second
		 * installation. It is intentionally available only through the QA client.
		 */
		public static function upgrade_pro_entitlement() {
			self::require_admin_action( 'smg_vnext_upgrade_pro_entitlement' );
			$result = self::renew_pro_session( true );
			self::redirect_admin( is_wp_error( $result ) ? 'pro_upgrade_fail' : 'pro_upgrade_success', is_wp_error( $result ) ? [ 'smg_vnext_code' => $result->get_error_code() ] : [] );
		}

		private static function renewal_lock() {
			if ( ! function_exists( 'smg_ai_claim_option_lock' ) || ! function_exists( 'smg_ai_release_lock_record' ) ) return null;
			$record = [ 'option' => self::RENEWAL_LOCK, 'token' => self::uuid(), 'expires_at' => time() + 90 ];
			return smg_ai_claim_option_lock( self::RENEWAL_LOCK, $record ) ? $record : null;
		}

		/** One signed proof and one idempotent registration; never synthesize a Pro tier. */
		public static function renew_pro_session( $force = false ) {
			if ( ! self::pro_qa_configured() ) return self::error( 'pro_qa_not_configured', 403, false );
			$lock = self::renewal_lock();
			if ( ! $lock ) return self::error( 'pro_renewal_busy', 409, true );
			try {
				wp_cache_delete( self::OPTION_NAME, 'options' );
				wp_cache_delete( self::RENEWAL_DIAGNOSTIC, 'options' );
				$state = self::load_state();
				if ( ! $force && self::has_active_pro_entitlement() ) {
					$min_expiry = min( array_map( static function ( $service ) use ( $state ) { return $state['services'][ $service ]['expires_at']; }, self::SERVICES ) );
					if ( $min_expiry > time() + 90 ) return true;
				}
				$origin = self::site_origin();
				if ( ! self::state_key() || 'active' !== ( $state['status'] ?? '' ) || ( $state['origin'] ?? '' ) !== $origin || ! preg_match( '/^[A-Za-z0-9._:-]{12,128}$/D', (string) ( $state['installation_id'] ?? '' ) ) || ! preg_match( '/^[a-f0-9]{64}$/D', (string) ( $state['registration_fingerprint'] ?? '' ) ) ) return self::error( 'registration_state_invalid', 400, false );
				$hashes = [];
				foreach ( self::SERVICES as $service ) {
					$item = $state['services'][ $service ] ?? [];
					if ( ! is_string( $item['refresh_secret'] ?? null ) || '' === $item['refresh_secret'] || (int) ( $item['refresh_expires_at'] ?? 0 ) <= time() ) return self::error( 'refresh_secret_unavailable', 401, false );
					$hashes[ $service ] = hash( 'sha256', $item['refresh_secret'] );
				}
				$prior = get_option( self::RENEWAL_DIAGNOSTIC, [] );
				if ( ! $force && (int) ( $prior['next_attempt_at'] ?? 0 ) > time() ) return self::error( 'pro_renewal_cooldown', 503, true );
				$diag = [ 'at' => time(), 'next_attempt_at' => time() + 300, 'issuer' => 'not_requested', 'registry' => [ 'http' => 0, 'request_id' => '' ], 'services' => [], 'result' => 'in_progress' ];
				// Save the bounded attempt marker before the network; no tokens or body.
				if ( ! update_option( self::RENEWAL_DIAGNOSTIC, $diag, false ) ) return self::error( 'pro_diagnostic_persist_failed', 503, false );
				$issuer_code = 'bridge_unavailable';
				$proof = function_exists( 'smg_vnext_cpum_pro_attestation' ) ? smg_vnext_cpum_pro_attestation( '', 'all', $state['installation_id'], $origin, $issuer_code ) : '';
				$diag['issuer'] = self::renewal_code( $issuer_code );
				if ( ! is_string( $proof ) || '' === $proof || strlen( $proof ) > 8192 ) {
					if ( 'attestation_rate_limited' === $diag['issuer'] ) $diag['next_attempt_at'] = time() + 3600;
					return self::renewal_failure( $diag, 'pro_attestation_unavailable', 503 );
				}
				$started = time();
				$result = self::post_registry_request( 'register', [ 'installation_id' => $state['installation_id'], 'site_origin' => $origin, 'refresh_hashes' => $hashes, 'pro_attestation' => $proof ], $diag['registry'] );
				if ( is_wp_error( $result ) ) {
					$status = (int) ( $diag['registry']['http'] ?? 0 );
					return self::renewal_failure( $diag, $result->get_error_code(), $status >= 400 && $status <= 599 ? $status : 503 );
				}
				if ( 'active' !== ( $result['status'] ?? '' ) || $state['installation_id'] !== ( $result['installation_id'] ?? '' ) || $origin !== ( $result['site_origin'] ?? '' ) || $state['registration_fingerprint'] !== ( $result['registration_fingerprint'] ?? '' ) || ! is_array( $result['services'] ?? null ) || count( $result['services'] ) !== count( self::SERVICES ) ) {
					$envelope_valid = false;
				} else { $envelope_valid = true; }
				$complete = $envelope_valid;
				$service_results = is_array( $result['services'] ?? null ) ? $result['services'] : [];
				foreach ( self::SERVICES as $service ) {
					$item = $service_results[ $service ] ?? [];
					$item = is_array( $item ) ? $item : [];
					$tier = ! array_key_exists( 'tier', $item ) ? 'missing' : ( in_array( $item['tier'], [ 'free', 'pro' ], true ) ? $item['tier'] : 'invalid' );
					$expires = $item['expires_in'] ?? null;
					$refresh_expires = $item['refresh_expires_at'] ?? null;
					$valid = true === ( $item['success'] ?? false ) && 'pro' === $tier && is_string( $item['access_token'] ?? null ) && preg_match( '/^[A-Za-z0-9._-]{40,4096}$/D', $item['access_token'] ) && is_int( $expires ) && $expires >= 5 && $expires <= 900 && $started + $expires > time() + 30 && is_int( $refresh_expires ) && $refresh_expires > time();
					$diag['services'][ $service ] = [ 'tier' => $tier, 'result' => $valid ? 'accepted' : self::renewal_code( $item['error_code'] ?? 'pro_service_incomplete' ) ];
					if ( ! $valid ) { $complete = false; continue; }
					$state['services'][ $service ]['access_token'] = $item['access_token'];
					$state['services'][ $service ]['expires_at'] = $started + $expires;
					$state['services'][ $service ]['refresh_expires_at'] = $refresh_expires;
					$state['services'][ $service ]['tier'] = 'pro';
				}
				if ( ! $complete ) return self::renewal_failure( $diag, 'pro_batch_incomplete', 502 );
				if ( ! function_exists( 'smg_ai_read_option_direct' ) || smg_ai_read_option_direct( self::RENEWAL_LOCK ) !== $lock || $lock['expires_at'] <= time() || ! self::save_state( $state ) ) return self::renewal_failure( $diag, 'pro_state_persist_failed', 503 );
				$diag['result'] = 'success'; $diag['next_attempt_at'] = time() + 60;
				update_option( self::RENEWAL_DIAGNOSTIC, $diag, false );
				return true;
			} finally { smg_ai_release_lock_record( $lock ); }
		}

		private static function renewal_code( $code ) {
			// Codes only, never arbitrary issuer messages or response bodies.
			$known = [ 'bridge_unavailable', 'qa_context_rejected', 'qa_endpoint_rejected', 'qa_access_secret_invalid', 'qa_license_not_configured', 'qa_license_format_invalid', 'qa_request_invalid', 'qa_issuer_transport_failed', 'qa_issuer_response_invalid', 'qa_issuer_rejected', 'invalid_request', 'cpum_validator_unavailable', 'cpum_product_unavailable', 'pro_entitlement_unverified', 'pro_entitlement_expired', 'pro_site_activation_unverified', 'attestation_signer_unavailable', 'attestation_sign_failed', 'attestation_rate_limited', 'smg_cpum_qa_forbidden', 'rest_no_route', 'request_too_large', 'attestation_received', 'registration_failed', 'registration_transport_error', 'registration_response_too_large', 'registration_payload_invalid', 'vnext_registry_not_configured', 'registration_invalid', 'registration_conflict', 'registration_rate_limited', 'installation_revoked', 'installation_conflict', 'installation_unauthorized', 'refresh_credential_expired', 'registry_unauthorized', 'registry_not_configured', 'service_not_provisioned', 'service_binding_unavailable', 'pro_service_incomplete', 'pro_attestation_unavailable', 'pro_batch_incomplete', 'pro_state_persist_failed' ];
			return is_string( $code ) && in_array( $code, $known, true ) ? $code : 'unknown';
		}

		private static function renewal_failure( $diag, $code, $status ) {
			$diag['result'] = self::renewal_code( $code );
			update_option( self::RENEWAL_DIAGNOSTIC, $diag, false );
			return self::error( $diag['result'], $status, false, $diag['registry']['request_id'] );
		}

		/** QA-only on-demand renewal before Pro menus or plugin AJAX guards run. No cron or frontend renewal. */
		public static function maybe_renew_pro_session() {
			static $attempted = false;
			if ( $attempted ) return;
			if ( ! self::pro_qa_configured() || ! current_user_can( 'manage_options' ) ) return;
			$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
			$ajax = function_exists( 'wp_doing_ajax' ) && wp_doing_ajax();
			if ( $ajax ? 0 !== strpos( $action, 'smg_' ) : ( 'seo-magico' !== $page && 0 !== strpos( $page, 'smg-' ) && ! in_array( $GLOBALS['pagenow'] ?? '', [ 'post.php', 'post-new.php', 'upload.php' ], true ) ) ) return;
			if ( 'smg-vnext-qa' === $page || 0 === strpos( $action, 'smg_vnext_' ) ) return;
			$state = self::load_state();
			if ( 'active' !== ( $state['status'] ?? '' ) ) return;
			if ( self::has_active_pro_entitlement() ) {
				$min_expiry = min( array_map( static function ( $service ) use ( $state ) { return $state['services'][ $service ]['expires_at']; }, self::SERVICES ) );
				if ( $min_expiry > time() + 90 ) return;
			}
			$attempted = true;
			self::renew_pro_session( false );
		}

		public static function revoke_installation() {
			self::require_admin_action( 'smg_vnext_revoke_installation' );
			$lock = self::renewal_lock();
			if ( ! $lock ) self::redirect_admin( 'error' );
			$ok = false;
			try {
				wp_cache_delete( self::OPTION_NAME, 'options' );
				$state = self::load_state();
				$hashes = [];
				foreach ( self::SERVICES as $service ) {
					if ( empty( $state['services'][ $service ]['refresh_secret'] ) ) break;
					$hashes[ $service ] = hash( 'sha256', (string) $state['services'][ $service ]['refresh_secret'] );
				}
				if ( ! empty( $state['installation_id'] ) && count( $hashes ) === count( self::SERVICES ) ) {
					$result = self::post_registry_request( 'revoke', [ 'installation_id' => $state['installation_id'], 'site_origin' => $state['origin'], 'refresh_hashes' => $hashes, 'registration_fingerprint' => (string) ( $state['registration_fingerprint'] ?? '' ) ] );
					$ok = ! is_wp_error( $result ) && ! empty( $result['revoked'] );
					if ( $ok ) { delete_option( self::OPTION_NAME ); delete_option( self::RENEWAL_DIAGNOSTIC ); }
					else { $state['status'] = 'revocation_pending'; self::save_state( $state ); }
				}
			} finally { smg_ai_release_lock_record( $lock ); }
			self::redirect_admin( $ok ? 'revoked' : 'error' );
		}

		public static function handle_registry_health() {
			self::require_admin_action( 'smg_vnext_check_health' );
			$result = self::check_registry_health();
			if ( is_wp_error( $result ) ) self::redirect_admin( 'health_fail', [ 'smg_vnext_code' => $result->get_error_code() ] );
			$summary = [];
			foreach ( self::SERVICES as $service ) {
				$item = $result['services'][ $service ] ?? [];
				$summary[] = $service . ':' . ( $item['status'] ?? 'unavailable' ) . ( ! empty( $item['version'] ) ? ':' . $item['version'] : '' );
			}
			$state = 'ready' === $result['status'] ? 'health_ready' : 'health_degraded';
			self::redirect_admin( $state, [ 'smg_vnext_health_summary' => implode( ', ', $summary ) ] );
		}

		public static function handle_service_auth_probe() {
			self::require_admin_action( 'smg_vnext_probe_service' );
			$service = isset( $_POST['service'] ) ? sanitize_key( wp_unslash( $_POST['service'] ) ) : '';
			if ( ! in_array( $service, self::SERVICES, true ) ) self::redirect_admin( 'probe_fail', [ 'smg_vnext_service' => 'unknown', 'smg_vnext_code' => 'invalid_service' ] );
			$result = self::probe_service_auth( $service );
			self::redirect_admin( is_wp_error( $result ) ? 'probe_fail' : 'probe_pass', [ 'smg_vnext_service' => $service, 'smg_vnext_code' => is_wp_error( $result ) ? $result->get_error_code() : 'invalid_contract' ] );
		}

		public static function handle_free_pro_probe() {
			self::require_admin_action( 'smg_vnext_probe_free_pro_denial' );
			$result = self::probe_free_pro_denial();
			self::redirect_admin( is_wp_error( $result ) ? 'pro_guard_fail' : 'pro_guard_pass', [ 'smg_vnext_code' => is_wp_error( $result ) ? $result->get_error_code() : 'pro_entitlement_required' ] );
		}

		private static function require_admin_action( $nonce_action ) {
			if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Permission denied.', 'seo-magico' ), '', [ 'response' => 403 ] );
			check_admin_referer( $nonce_action );
		}

		private static function redirect_admin( $state, $extra = [] ) {
			$allowed = [ 'smg_vnext_service', 'smg_vnext_code', 'smg_vnext_health_summary' ];
			$query = [ 'page' => 'smg-vnext-qa', 'smg_vnext_state' => sanitize_key( $state ) ];
			foreach ( is_array( $extra ) ? $extra : [] as $key => $value ) {
				if ( in_array( $key, $allowed, true ) && is_scalar( $value ) ) $query[ $key ] = 'smg_vnext_health_summary' === $key ? sanitize_text_field( (string) $value ) : sanitize_key( (string) $value );
			}
			wp_safe_redirect( add_query_arg( $query, admin_url( 'options-general.php' ) ) );
			exit;
		}

		private static function notice_text( $state ) {
			$messages = [
				'registered' => __( 'All seven QA services are connected. Free access does not require a Pro license.', 'seo-magico' ),
				'partial' => __( 'Some services connected. Retry to safely finish the remaining services; the same installation credentials will be reused.', 'seo-magico' ),
				'revoked' => __( 'The installation credentials were revoked.', 'seo-magico' ),
				'error' => __( 'The operation did not complete. Check the isolated QA registry configuration and connectivity. No Gemini request was made.', 'seo-magico' ),
				'health_ready' => __( 'Registry and all private Worker health checks are ready.', 'seo-magico' ),
				'health_degraded' => __( 'Registry responded, but one or more private Worker health checks are unavailable.', 'seo-magico' ),
				'health_fail' => __( 'Registry health could not be verified. No Gemini request was made.', 'seo-magico' ),
				'probe_pass' => __( 'The QA auth probe passed; the private service rejected the deliberately invalid contract before generation.', 'seo-magico' ),
				'probe_fail' => __( 'The QA auth probe did not verify. No Gemini request was made.', 'seo-magico' ),
				'pro_guard_pass' => __( 'The Free token was rejected by the Pro entitlement guard as expected; no Gemini request was made.', 'seo-magico' ),
				'pro_guard_fail' => __( 'The Free-to-Pro entitlement probe did not verify. No Gemini request was made.', 'seo-magico' ),
				'pro_upgrade_success' => __( 'The signed QA Pro entitlement was accepted for this existing installation. All seven session credentials are Pro-scoped; no Gemini request was made.', 'seo-magico' ),
				'pro_upgrade_fail' => __( 'The signed QA Pro entitlement could not be applied. No Gemini request was made.', 'seo-magico' ),
				'refresh_success' => __( 'Session credentials were refreshed for all seven QA services. No Gemini request was made.', 'seo-magico' ),
				'refresh_partial' => __( 'Some session credentials were refreshed. The Registry returned a controlled error for one or more services; no Gemini request was made.', 'seo-magico' ),
				'refresh_fail' => __( 'Session refresh failed. The existing installation record was preserved; no duplicate registration was created and no Gemini request was made.', 'seo-magico' ),
			];
			return $messages[ $state ] ?? __( 'Registration status updated.', 'seo-magico' );
		}

		private static function base64url( $bytes ) {
			return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
		}

		private static function gemini_key() {
			$key = function_exists( 'smg_get_gemini_api_key' ) ? smg_get_gemini_api_key() : '';
			if ( '' === trim( (string) $key ) ) {
				$options = get_option( 'smg_settings', [] );
				$key = is_array( $options ) ? (string) ( $options['google_api_key'] ?? '' ) : '';
			}
			$key = trim( (string) $key );
			return strlen( $key ) >= 20 && strlen( $key ) <= 512 && ! preg_match( '/[\r\n]/', $key ) ? $key : '';
		}

		private static function safe_model( $model ) {
			$model = trim( (string) $model );
			$model = function_exists( 'smg_normalize_gemini_model' ) ? smg_normalize_gemini_model( $model ) : $model;
			return self::model_allowed( $model ) ? $model : 'gemini-3.8-flash';
		}

		private static function model_allowed( $model ) {
			return in_array( (string) $model, ( function_exists( 'smg_get_allowed_gemini_models' ) ? smg_get_allowed_gemini_models() : [ 'gemini-3.8-flash', 'gemini-3.6-flash', 'gemini-3.5-flash-lite' ] ), true );
		}

        private static function safe_openrouter_model_id( $id ) {
            return is_string( $id ) && strlen( $id ) <= 180 && preg_match( '#^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._:-]*$#iD', $id );
        }

		private static function safe_diagnostics( $json ) {
			$out = [];
			if ( isset( $json['retry_after'] ) && is_numeric( $json['retry_after'] ) ) {
				$out['retry_after'] = max( 0, min( DAY_IN_SECONDS, (int) $json['retry_after'] ) );
			}
			foreach ( [ 'stage', 'model_requested', 'model_used' ] as $key ) {
				if ( isset( $json[ $key ] ) && ( 'stage' === $key ? preg_match( '/^[a-z0-9_.-]{1,64}$/', (string) $json[ $key ] ) : ( self::model_allowed( $json[ $key ] ) || self::safe_openrouter_model_id( $json[ $key ] ) ) ) ) {
					$out[ $key ] = (string) $json[ $key ];
				}
			}
			if ( isset( $json['attempts'] ) && is_array( $json['attempts'] ) ) {
				$out['attempts'] = [];
				foreach ( array_slice( $json['attempts'], 0, 2 ) as $attempt ) {
					if ( ! is_array( $attempt ) || ! ( self::model_allowed( $attempt['model'] ?? '' ) || self::safe_openrouter_model_id( $attempt['model'] ?? '' ) ) ) continue;
					$out['attempts'][] = [ 'model' => $attempt['model'], 'http' => max( 0, min( 599, (int) ( $attempt['http'] ?? 0 ) ) ), 'classification' => preg_match( '/^[a-z_]{2,40}$/', (string) ( $attempt['classification'] ?? '' ) ) ? $attempt['classification'] : 'provider_error' ];
				}
			}
			$validation_issues = [ 'rewrite_envelope_invalid', 'rewrite_blueprint_invalid', 'rewrite_coverage_count', 'rewrite_coverage_duplicate', 'rewrite_coverage_ids_or_order', 'rewrite_reference_evidence_nonempty', 'rewrite_evidence_empty', 'rewrite_evidence_too_long', 'rewrite_evidence_not_found', 'rewrite_inline_link_invalid', 'woo_transactional_cta', 'woo_description_too_long', 'schema_requested_type_mismatch', 'service_result_invalid', 'field_meta_description_length' ];
			if ( isset( $json['validation_issue'] ) && is_string( $json['validation_issue'] ) && ( in_array( $json['validation_issue'], $validation_issues, true ) || preg_match( '/^field_result(?:_[a-z0-9_]+)?_(?:enum|type|length|missing|extra|count)$/D', $json['validation_issue'] ) && strlen( $json['validation_issue'] ) <= 100 ) ) {
				$out['validation_issue'] = $json['validation_issue'];
			}
			// Strict second-layer schema filter: the provider's original message and
			// response body must never reach WordPress or the browser.
			if ( isset( $json['provider_diagnostic'] ) && is_array( $json['provider_diagnostic'] ) ) {
				$raw = $json['provider_diagnostic'];
				$allowed_statuses = [ 'unknown', 'INVALID_ARGUMENT', 'FAILED_PRECONDITION', 'UNAUTHENTICATED', 'PERMISSION_DENIED', 'NOT_FOUND', 'RESOURCE_EXHAUSTED', 'UNAVAILABLE', 'DEADLINE_EXCEEDED', 'INTERNAL', 'CANCELLED' ];
				$allowed_reasons = [ 'unknown', 'api_key_invalid', 'api_key_expired', 'api_key_service_blocked', 'service_disabled', 'model_not_found', 'model_not_supported', 'field_violation', 'region_billing_precondition', 'invalid_argument', 'failed_precondition', 'unauthenticated', 'permission_denied', 'not_found', 'model_unavailable', 'generation_config_field_invalid', 'schema_rejected', 'unauthenticated_http_status', 'permission_denied_http_status' ];
				$allowed_groups = [ 'unknown', 'multiple', 'model', 'output_schema', 'generation_config', 'request_body' ];
				$allowed_fields = [ 'unknown', 'multiple', 'generationConfig.responseFormat.text.schema', 'generationConfig.responseFormat', 'generationConfig.responseSchema', 'generationConfig.responseMimeType', 'generationConfig.maxOutputTokens', 'generationConfig.thinkingConfig', 'contents.parts', 'contents', 'model' ];
				$allowed_evidence = [ 'unparseable_response', 'insufficient_data', 'inconsistent_error_envelope', 'http_status', 'error_info_reason', 'bad_request_field_violation', 'allowlisted_message_pattern', 'provider_status' ];
				$choose = static function ( $value, $allowed ) {
					return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : 'unknown';
				};
				$http = isset( $raw['http_status'] ) && is_int( $raw['http_status'] ) ? $raw['http_status'] : 0;
				$out['provider_diagnostic'] = [
					'http_status' => $http >= 400 && $http <= 599 ? $http : 0,
					'status' => $choose( $raw['status'] ?? '', $allowed_statuses ),
					'reason_code' => $choose( $raw['reason_code'] ?? '', $allowed_reasons ),
					'field_group' => $choose( $raw['field_group'] ?? '', $allowed_groups ),
					'field_id' => $choose( $raw['field_id'] ?? '', $allowed_fields ),
					'evidence' => $choose( $raw['evidence'] ?? '', $allowed_evidence ),
				];
			}
			return $out;
		}

		private static function error( $code, $status, $retryable, $request_id = '', $diagnostics = [] ) {
			$data = array_merge( [ 'status' => (int) $status, 'retryable' => (bool) $retryable, 'request_id' => preg_match( '/^[a-f0-9-]{36}$/i', (string) $request_id ) ? (string) $request_id : '' ], is_array( $diagnostics ) ? $diagnostics : [] );
			$messages = [
                'provider_model_not_allowed' => __( 'Select an available model', 'seo-magico' ),
                'provider_model_unavailable' => __( 'The model is unavailable or incompatible. Choose another model.', 'seo-magico' ),
                'provider_contract_violation' => __( 'The AI response did not meet the required format. Try another model.', 'seo-magico' ),
                'provider_invalid_json' => __( 'The AI response did not meet the required format. Try another model.', 'seo-magico' ),
                'provider_response_incomplete' => __( 'The AI response was incomplete. Try another model.', 'seo-magico' ),
				'provider_daily_quota_exhausted' => __( 'The daily Gemini quota is exhausted. Cancel the batch and choose another available model, or wait until the quota resets.', 'seo-magico' ),
				'gemini_quota_exceeded' => __( 'The Gemini quota has been reached. Check your quota or choose another available model.', 'seo-magico' ),
				'provider_response_truncated' => __( 'Gemini returned an incomplete response. No draft was saved. Try a shorter text or another available model.', 'seo-magico' ),
				'provider_unavailable' => __( 'Gemini is temporarily unavailable. Try again later.', 'seo-magico' ),
				'provider_rate_limited' => __( 'Gemini is rate limiting requests. Wait before starting a new request.', 'seo-magico' ),
				'provider_timeout' => __( 'The AI provider timed out. Review the result before trying again.', 'seo-magico' ),
				'vnext_transport_error' => __( 'SEO Magic could not reach the AI service. Review the result before trying again.', 'seo-magico' ),
			];
            if ( self::openrouter_selected() ) {
                $messages = array_merge( $messages, [
                    'provider_daily_quota_exhausted' => __( 'OpenRouter daily free quota is exhausted. Wait for the reset or choose another AI provider in Settings.', 'seo-magico' ),
                    'provider_openrouter_not_enabled' => __( 'OpenRouter generation is not enabled on this installation.', 'seo-magico' ),
                    'provider_model_not_allowed' => __( 'Select an available model', 'seo-magico' ),
                    'provider_model_unavailable' => __( 'The model is unavailable or incompatible. Choose another model.', 'seo-magico' ),
                    'provider_credential_required' => __( 'OpenRouter rejected the key. Check it and try again. Your saved key was not replaced.', 'seo-magico' ),
                    'provider_api_key_invalid' => __( 'OpenRouter rejected the key. Check it and try again. Your saved key was not replaced.', 'seo-magico' ),
                    'provider_unavailable' => __( 'OpenRouter is temporarily unavailable. Try again later.', 'seo-magico' ),
                    'provider_rate_limited' => __( 'OpenRouter is rate limiting requests. Wait before starting a new request.', 'seo-magico' ),
                    'provider_response_truncated' => __( 'The AI response was incomplete. No draft was saved.', 'seo-magico' ),
                    'provider_insufficient_credits' => __( 'OpenRouter rejected the request because of your credit limit. Check your OpenRouter account.', 'seo-magico' ),
                ] );
            }
			if ( in_array( $code, [ 'provider_daily_quota_exhausted', 'gemini_quota_exceeded', 'provider_response_truncated' ], true ) ) $data['retryable'] = false;
			return new WP_Error( sanitize_key( (string) $code ), $messages[$code] ?? __( 'The VNext AI service could not complete this request. No content was changed. Please try again later.', 'seo-magico' ), $data );
		}

		private static function uuid() {
			return wp_generate_uuid4();
		}
	}
}

if ( function_exists( 'add_action' ) && ( ! defined( 'SMG_VNEXT_RELEASE_PACKAGE' ) || SMG_VNEXT_RELEASE_PACKAGE !== true ) ) {
	add_action( 'admin_menu', [ 'SMG_VNext_Client', 'maybe_renew_pro_session' ], 0 );
	add_action( 'admin_init', [ 'SMG_VNext_Client', 'maybe_renew_pro_session' ], 0 );
	add_action( 'admin_menu', [ 'SMG_VNext_Client', 'admin_menu' ] );
	add_action( 'admin_post_smg_vnext_begin_registration', [ 'SMG_VNext_Client', 'begin_registration' ] );
	add_action( 'admin_post_smg_vnext_refresh_registration', [ 'SMG_VNext_Client', 'refresh_registration' ] );
	add_action( 'admin_post_smg_vnext_upgrade_pro_entitlement', [ 'SMG_VNext_Client', 'upgrade_pro_entitlement' ] );
	add_action( 'admin_post_smg_vnext_revoke_installation', [ 'SMG_VNext_Client', 'revoke_installation' ] );
	add_action( 'admin_post_smg_vnext_check_health', [ 'SMG_VNext_Client', 'handle_registry_health' ] );
	add_action( 'admin_post_smg_vnext_probe_service', [ 'SMG_VNext_Client', 'handle_service_auth_probe' ] );
	add_action( 'admin_post_smg_vnext_probe_free_pro_denial', [ 'SMG_VNext_Client', 'handle_free_pro_probe' ] );
}
