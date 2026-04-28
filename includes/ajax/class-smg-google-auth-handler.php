<?php
/**
 * SEO Magic Google Auth & Analysis Handler
 *
 * @package SEO_Magic
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! function_exists( 'smg_get_google_oauth_redirect_uri' ) ) {
	function smg_get_google_oauth_redirect_uri() {
		$scheme = is_ssl() ? 'https' : wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
		$scheme = in_array( $scheme, [ 'http', 'https' ], true ) ? $scheme : 'https';

		$redirect_uri = admin_url( 'admin.php?page=smg-backlink-audit', $scheme );
		$parsed_url   = wp_parse_url( $redirect_uri );

		if ( empty( $parsed_url['host'] ) ) {
			return $redirect_uri;
		}

		$current_host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		if ( '' !== $current_host ) {
			$parsed_url['host'] = $current_host;
		}

		$forwarded_proto = isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) : '';
		if ( 'https' === strtolower( $forwarded_proto ) ) {
			$parsed_url['scheme'] = 'https';
		}

		$rebuilt_url  = $parsed_url['scheme'] . '://';
		$rebuilt_url .= $parsed_url['host'];

		if ( ! empty( $parsed_url['port'] ) ) {
			$rebuilt_url .= ':' . $parsed_url['port'];
		}

		$rebuilt_url .= $parsed_url['path'] ?? '';

		if ( ! empty( $parsed_url['query'] ) ) {
			$rebuilt_url .= '?' . $parsed_url['query'];
		}

		return $rebuilt_url;
	}
}

class SMG_Google_Auth_Handler {

	public function __construct() {
		add_action( 'wp_ajax_smg_get_google_auth_url', [ $this, 'ajax_get_google_auth_url' ] );
		add_action( 'wp_ajax_smg_check_google_auth_status', [ $this, 'ajax_check_google_auth_status' ] );
		add_action( 'wp_ajax_smg_disconnect_google_account', [ $this, 'ajax_disconnect_google_account' ] );
		add_action( 'wp_ajax_smg_get_gsc_sites', [ $this, 'ajax_get_gsc_sites' ] );
		add_action( 'wp_ajax_smg_process_backlink_file', [ $this, 'ajax_process_backlink_file' ] );
		add_action( 'wp_ajax_smg_fetch_gsc_linking_domains', [ $this, 'ajax_fetch_gsc_linking_domains' ] );
		add_action( 'wp_ajax_smg_analyze_gsc_domains', [ $this, 'ajax_analyze_gsc_domains' ] );
		add_action( 'admin_init', [ $this, 'handle_oauth_callback' ] );
	}

	// --- FUNCIÓN MIGRADIA AL PROXY: ANÁLISIS DE TOXICIDAD ---
	private function _smg_get_ai_toxicity_analysis( $domain, $link_count, $title ) {
		$options        = get_option( 'smg_settings' );
		$site_topic     = $options['site_topic'] ?? 'general topics';
		$google_api_key = $options['google_search_api_key'] ?? '';
		$model          = $options['model_selection'] ?? 'gemini-3.1-flash-lite-preview'; // Usar configuración

		// 1. Safe Browsing Check (Local)
		$safe_browsing_result = $this->_smg_check_safe_browsing( $domain, $google_api_key );
		
		// 2. Preparar Datos para el Proxy
		$proxy_data = [
			'domain'             => $domain,
			'link_count'         => $link_count,
			'page_title'         => $title,
			'site_topic'         => $site_topic,
			'safe_browsing_flag' => ! $safe_browsing_result['is_safe'],
			'safe_browsing_type' => $safe_browsing_result['threat_type'] ?? '',
			'task_type'          => 'backlink_analysis' // Subtipo para el módulo Audit
		];

		// 3. Llamada al Proxy (Módulo: backlink_audit)
		// Requiere que smg_call_ai_proxy tenga la ruta '/audit' en api-calls.php
		$response_data = smg_call_ai_proxy( 'backlink_audit', $proxy_data, $model );

		// 4. Manejo de Errores y Respuesta
		if ( is_wp_error( $response_data ) ) {
			// Si falla la IA pero Safe Browsing detectó peligro, reportamos el peligro localmente
			if ( ! $safe_browsing_result['is_safe'] ) {
				return [
					'risk'           => 'High',
					'reason'         => 'Flagged by Safe Browsing (' . sanitize_text_field( $safe_browsing_result['threat_type'] ) . '). AI failed.',
					'recommendation' => 'Disavow',
				];
			}
			return [
				'risk'           => 'Error',
				'reason'         => 'AI analysis failed: ' . $response_data->get_error_message(),
				'recommendation' => 'N/A',
			];
		}

		// Respuesta Limpia desde el Proxy
		$risk           = sanitize_text_field( $response_data['risk'] ?? 'Unknown' );
		$reason         = sanitize_text_field( $response_data['reason'] ?? 'No reason provided.' );
		$recommendation = sanitize_text_field( $response_data['recommendation'] ?? 'Review' );

		// Log recent activity.
		if ( function_exists( 'smg_add_to_generation_log' ) ) {
			$log_data = [
				'summary'        => 'Backlink Audit',
				'domain'         => $domain,
				'risk'           => $risk,
				'recommendation' => $recommendation,
			];
			smg_add_to_generation_log( 0, 'backlink_audit', $log_data );
		}

		return [
			'risk'           => $risk,
			'reason'         => $reason,
			'recommendation' => $recommendation,
		];
}

	private function _smg_get_domain_title_tag( $domain ) {
		// Try HTTPS first (Secure)
		$response = wp_remote_get(
			"https://{$domain}",
			[ 'timeout' => 5, 'user-agent' => 'WordPress/SMG-Plugin-Auditor', 'sslverify' => false ]
		);

		// If HTTPS fails, try HTTP
		if ( is_wp_error( $response ) ) {
			$response = wp_remote_get( "http://{$domain}", [ 'timeout' => 5, 'user-agent' => 'WordPress/SMG-Plugin-Auditor' ] );
		}

		if ( is_wp_error( $response ) ) return 'Could not fetch title';

		$html = wp_remote_retrieve_body( $response );
		if ( preg_match( '/<title>(.*?)<\/title>/is', $html, $matches ) ) {
			$title = esc_html( trim( $matches[1] ) );
			return mb_strimwidth( $title, 0, 100, '...' );
		}
		return 'No title found';
	}

	/**
	 * AJAX handler to attempt fetching linking domains from GSC API (Search Analytics).
	 */
	public function ajax_fetch_gsc_linking_domains() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( [ 'message' => 'Permission denied.' ] );

		$site_url = isset( $_POST['site_url'] ) ? esc_url_raw( wp_unslash( $_POST['site_url'] ) ) : '';
		if ( empty( $site_url ) ) wp_send_json_error( [ 'message' => 'Site URL is required.' ] );

		$access_token = $this->get_authenticated_access_token();
		if ( is_wp_error( $access_token ) ) wp_send_json_error( [ 'message' => 'GSC Authentication Error: ' . $access_token->get_error_message() ] );

		$api_url    = 'https://www.googleapis.com/webmasters/v3/sites/' . urlencode( $site_url ) . '/searchAnalytics/query';
		$start_date = gmdate( 'Y-m-d', strtotime( '-90 days' ) );
		$end_date   = gmdate( 'Y-m-d' );

		$request_body = [
			'startDate'             => $start_date,
			'endDate'               => $end_date,
			'dimensions'            => [ 'page' ],
			'dimensionFilterGroups' => [ [ 'filters' => [ [ 'dimension' => 'query', 'operator' => 'notContains', 'expression' => '*' ] ] ] ],
			'rowLimit'              => 500,
		];

		$response = wp_remote_post(
			$api_url,
			[
				'method'  => 'POST',
				'headers' => [ 'Authorization' => 'Bearer ' . $access_token, 'Content-Type' => 'application/json' ],
				'body'    => wp_json_encode( $request_body ),
				'timeout' => 30,
			]
		);

		if ( is_wp_error( $response ) ) wp_send_json_error( [ 'message' => 'API Communication Error: ' . $response->get_error_message() ] );

		$body          = json_decode( wp_remote_retrieve_body( $response ), true );
		$response_code = wp_remote_retrieve_response_code( $response );

		if ( $response_code !== 200 || isset( $body['error'] ) ) {
			$error_msg = $body['error']['message'] ?? 'Unknown API error occurred.';
			wp_send_json_error( [ 'message' => 'GSC API Error: ' . $error_msg ] );
		}

		$domains_data  = [];
		$domain_counts = [];

		if ( isset( $body['rows'] ) && is_array( $body['rows'] ) ) {
			foreach ( $body['rows'] as $row ) {
				if ( isset( $row['keys'][0] ) ) {
					$linking_page_url = $row['keys'][0];
					$parsed_url       = wp_parse_url( $linking_page_url );
					if ( isset( $parsed_url['host'] ) ) {
						$domain = preg_replace( '/^www\./', '', $parsed_url['host'] );
						$site_host_no_www = preg_replace( '/^www\./', '', wp_parse_url( home_url(), PHP_URL_HOST ) );

						if ( strcasecmp( $domain, $site_host_no_www ) !== 0 ) {
							if ( ! isset( $domain_counts[ $domain ] ) ) $domain_counts[ $domain ] = 0;
							$domain_counts[ $domain ] += ( isset( $row['clicks'] ) ? intval( $row['clicks'] ) : 1 );
						}
					}
				}
			}
		}

		if ( empty( $domain_counts ) ) {
			wp_send_json_error( [ 'message' => 'No linking domain data found via API. Try CSV upload.' ] );
		}

		foreach ( $domain_counts as $domain => $count ) {
			$domains_data[] = [ 'domain' => $domain, 'link_count' => $count ];
		}

		usort( $domains_data, function( $a, $b ) { return $b['link_count'] <=> $a['link_count']; } );
		$domains_data = array_slice( $domains_data, 0, 100 );

		wp_send_json_success( [ 'domains' => $domains_data ] );
	}

	private function _smg_check_safe_browsing( $domain, $api_key ) {
		if ( empty( $api_key ) ) return [ 'is_safe' => true, 'threat_type' => null ];

		$api_url      = 'https://safebrowsing.googleapis.com/v4/threatMatches:find?key=' . $api_key;
		$url_to_check = 'http://' . $domain . '/';

		$request_body = [
			'client'     => [ 'clientId' => 'seo-magic-plugin', 'clientVersion' => '1.0.3' ],
			'threatInfo' => [
				'threatTypes'      => [ 'MALWARE', 'SOCIAL_ENGINEERING', 'UNWANTED_SOFTWARE', 'POTENTIALLY_HARMFUL_APPLICATION' ],
				'platformTypes'    => [ 'ANY_PLATFORM' ],
				'threatEntryTypes' => [ 'URL' ],
				'threatEntries'    => [ [ 'url' => $url_to_check ] ],
			],
		];

		$response = wp_remote_post( $api_url, [
			'method' => 'POST', 'headers' => [ 'Content-Type' => 'application/json' ], 'body' => wp_json_encode( $request_body ), 'timeout' => 15
		] );

		$result = [ 'is_safe' => true, 'threat_type' => null ];

		if ( is_wp_error( $response ) ) return $result;

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( isset( $body['matches'] ) && ! empty( $body['matches'] ) ) {
			$result['is_safe']     = false;
			$result['threat_type'] = $body['matches'][0]['threatType'] ?? 'UNKNOWN';
		}
		return $result;
	}

	public function ajax_analyze_gsc_domains() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( [ 'message' => 'Permission denied.' ] );

		$domains_input = isset( $_POST['domains'] ) ? wp_unslash( (array) $_POST['domains'] ) : [];
		if ( empty( $domains_input ) ) wp_send_json_error( [ 'message' => 'No domains provided.' ] );

		$results = [];
		$count   = 0;
		$limit   = 100;

		foreach ( $domains_input as $domain_info ) {
			if ( $count >= $limit ) break;
			if ( empty( $domain_info['domain'] ) ) continue;

			$domain     = sanitize_text_field( $domain_info['domain'] );
			$link_count = isset( $domain_info['link_count'] ) ? intval( $domain_info['link_count'] ) : 0;
			$title      = $this->_smg_get_domain_title_tag( $domain );
			
			// Análisis vía Proxy
			$ai_analysis = $this->_smg_get_ai_toxicity_analysis( $domain, $link_count, $title );

			$results[] = [
				'domain'         => $domain,
				'link_count'     => $link_count,
				'title'          => $title,
				'risk'           => $ai_analysis['risk'],
				'reason'         => $ai_analysis['reason'],
				'recommendation' => $ai_analysis['recommendation'],
			];
			$count++;
		}

		wp_send_json_success( [ 'domains' => $results ] );
	}

	public function ajax_process_backlink_file() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( [ 'message' => 'Permission denied.' ] );

		if ( ! isset( $_FILES['backlink_file']['tmp_name'] ) ) wp_send_json_error( [ 'message' => 'No file uploaded.' ] );

		$file_content = file_get_contents( $_FILES['backlink_file']['tmp_name'] );
		if ( false === $file_content ) wp_send_json_error( [ 'message' => 'Could not read file.' ] );

		$lines = array_filter( explode( "\n", $file_content ) );
		$results = [];
		$is_header = true;
		$count = 0;

		foreach ( $lines as $line ) {
			if ( $count >= 200 ) break;
			$data = str_getcsv( trim( $line ) );
			if ( $is_header ) { $is_header = false; continue; }
			
			if ( ! empty( $data[0] ) ) {
				$domain      = sanitize_text_field( $data[0] );
				$link_count  = isset( $data[1] ) ? intval( $data[1] ) : 0;
				$title       = $this->_smg_get_domain_title_tag( $domain );
				
				// Análisis vía Proxy
				$ai_analysis = $this->_smg_get_ai_toxicity_analysis( $domain, $link_count, $title );

				$results[] = [
					'domain'         => $domain,
					'link_count'     => $link_count,
					'title'          => $title,
					'risk'           => $ai_analysis['risk'],
					'reason'         => $ai_analysis['reason'],
					'recommendation' => $ai_analysis['recommendation'],
				];
				$count++;
			}
		}
		wp_send_json_success( [ 'domains' => $results ] );
	}

	public static function smg_is_connected() {
		return (bool) get_option( 'smg_google_oauth_tokens' );
	}

	public function ajax_check_google_auth_status() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();
		wp_send_json_success( [ 'is_connected' => self::smg_is_connected() ] );
	}

	private function get_authenticated_access_token() {
		$tokens = get_option( 'smg_google_oauth_tokens' );
		if ( ! $tokens ) return new WP_Error( 'not_connected', 'Google account is not connected.' );
		
		if ( time() >= $tokens['expires_at'] ) {
			$options = get_option( 'smg_settings' );
			$client_id = $options['google_oauth_client_id'] ?? '';
			$client_secret = $options['google_oauth_client_secret'] ?? '';

			if ( empty( $client_id ) || empty( $client_secret ) || empty( $tokens['refresh_token'] ) ) {
				return new WP_Error( 'refresh_failed', 'Missing credentials.' );
			}

			$response = wp_remote_post( 'https://oauth2.googleapis.com/token', [
				'body' => [
					'client_id' => $client_id, 'client_secret' => $client_secret,
					'refresh_token' => $tokens['refresh_token'], 'grant_type' => 'refresh_token',
				]
			] );

			if ( is_wp_error( $response ) ) return $response;
			$new_tokens = json_decode( wp_remote_retrieve_body( $response ), true );
			
			if ( isset( $new_tokens['error'] ) ) return new WP_Error( 'refresh_failed', 'Failed to refresh token.' );

			$tokens['access_token'] = $new_tokens['access_token'];
			$tokens['expires_at']   = time() + intval( $new_tokens['expires_in'] );
			update_option( 'smg_google_oauth_tokens', $tokens, 'no' );
		}
		return $tokens['access_token'];
	}

	public function ajax_get_gsc_sites() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( [ 'message' => 'Permission denied.' ] );

		$access_token = $this->get_authenticated_access_token();
		if ( is_wp_error( $access_token ) ) wp_send_json_error( [ 'message' => $access_token->get_error_message() ] );

		$response = wp_remote_get( 'https://www.googleapis.com/webmasters/v3/sites', [
			'headers' => [ 'Authorization' => 'Bearer ' . $access_token ]
		] );

		if ( is_wp_error( $response ) ) wp_send_json_error( [ 'message' => $response->get_error_message() ] );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['siteEntry'] ) ) wp_send_json_error( [ 'message' => 'No sites found.' ] );

		$sites = array_map( function( $site ) { return $site['siteUrl']; }, $body['siteEntry'] );
		wp_send_json_success( [ 'sites' => $sites ] );
	}

	public function ajax_get_google_auth_url() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();
		
		$options = get_option( 'smg_settings' );
		$client_id = $options['google_oauth_client_id'] ?? '';
		if ( empty( $client_id ) ) wp_send_json_error( [ 'message' => 'Client ID missing.' ] );
		$redirect_uri = smg_get_google_oauth_redirect_uri();

		$params = [
			'client_id' => $client_id, 'redirect_uri' => $redirect_uri,
			'response_type' => 'code', 'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
			'access_type' => 'offline', 'prompt' => 'consent', 'state' => wp_create_nonce( 'smg_google_oauth_nonce' )
		];
		wp_send_json_success( [ 'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( $params ) ] );
	}

	public function handle_oauth_callback() {
		if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'smg-backlink-audit' || ! isset( $_GET['code'] ) ) return;
		if ( ! wp_verify_nonce( $_GET['state'] ?? '', 'smg_google_oauth_nonce' ) ) wp_die( 'Invalid nonce.' );

		$options = get_option( 'smg_settings' );
		$redirect_uri = smg_get_google_oauth_redirect_uri();
		$response = wp_remote_post( 'https://oauth2.googleapis.com/token', [
			'body' => [
				'code' => $_GET['code'], 'client_id' => $options['google_oauth_client_id'],
				'client_secret' => $options['google_oauth_client_secret'],
				'redirect_uri' => $redirect_uri, 'grant_type' => 'authorization_code'
			]
		] );

		if ( ! is_wp_error( $response ) ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( isset( $data['access_token'] ) ) {
				update_option( 'smg_google_oauth_tokens', [
					'access_token' => $data['access_token'], 'refresh_token' => $data['refresh_token'],
					'expires_at' => time() + intval( $data['expires_in'] )
				], 'no' );
				wp_safe_redirect( admin_url( 'admin.php?page=smg-backlink-audit&smg_auth_success=1' ) );
				exit;
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=smg-backlink-audit&smg_auth_error=1' ) );
		exit;
	}

	public function ajax_disconnect_google_account() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();
		delete_option( 'smg_google_oauth_tokens' );
		wp_send_json_success( [ 'message' => 'Disconnected.' ] );
	}
}

new SMG_Google_Auth_Handler();
