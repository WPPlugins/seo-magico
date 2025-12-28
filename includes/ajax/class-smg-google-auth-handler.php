<?php
/**
 * SEO Magic Google Auth & Analysis Handler
 *
 * @package SEO_Magic
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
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

	private function _smg_get_ai_toxicity_analysis( $domain, $link_count, $title ) {
		$options        = get_option( 'smg_settings' );
		$site_topic     = $options['site_topic'] ?? 'general topics';
		$google_api_key = $options['google_search_api_key'] ?? '';
		$model          = 'gemini-2.0-flash';

		// Safe Browsing Check
		$safe_browsing_result  = $this->_smg_check_safe_browsing( $domain, $google_api_key );
		$safe_browsing_context = '';
		if ( ! $safe_browsing_result['is_safe'] ) {
			$safe_browsing_context = " CRITICAL CONTEXT: Google Safe Browsing has flagged this domain for '{$safe_browsing_result['threat_type']}'. This MUST result in a 'High' risk assessment.";
		}

		$prompt = "You are a senior SEO toxic backlink auditor. For each domain that links to a website focused on '{$site_topic}', you must return a JSON object with 'risk', 'reason', and 'recommendation'.{$safe_browsing_context}

        Evaluation Criteria:
        1.  **Whitelist:** Major trusted sites (.edu, .gov, google.com, wikipedia.org, pinterest.com, wordpress.org, apple.com, microsoft.com) or known social networks (any .social domain, threads.net) -> risk='Low', recommendation='Keep', reason='High-authority domain.'.
        2.  **Irrelevant/Spam Topic:** Title contains spam keywords (casino, adult, loans, crypto) and is irrelevant to '{$site_topic}' -> risk='High', recommendation='Disavow'.
        3.  **Suspicious Domain/TLD:** Domain name seems auto-generated or has a suspicious TLD (.xyz, .click, .top, .shop) and title is irrelevant -> risk='High', recommendation='Disavow'.
        4.  **Sitewide Pattern:** Link count > 1000 from a non-whitelisted site -> risk='Medium', recommendation='Review Carefully', reason='Potential sitewide link.'.
        5.  **General Irrelevance:** Legitimate-looking site but on a completely unrelated topic -> risk='Medium', recommendation='Review Carefully'.
        6.  **Default/Uncertain:** If none of the above rules clearly apply, classify as medium risk -> risk='Medium', recommendation='Review Carefully'.
        7.  **Safe Browsing Flag:** If Google Safe Browsing flagged the domain (provided context), it MUST be 'High' risk. Reason should state 'Flagged by Safe Browsing ({$safe_browsing_result['threat_type']})'. Recommendation MUST be 'Disavow'.

        Analyze this backlink:
        - Domain: {$domain}
        - Page Title: {$title}
        - Link Count: {$link_count}

        Output STRICTLY as a single JSON object, no text before or after.";

		$payload       = [
			'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
			'generationConfig' => [ 'response_mime_type' => 'application/json' ],
		];
		$response_data = smg_call_gemini_api( $model, $payload, 'Backlink Advanced Analysis + SB Check' );

		// Default error response
		$default_error_result = [
			'risk'           => 'Error',
			'reason'         => 'AI analysis failed.',
			'recommendation' => 'N/A',
		];

		if ( is_wp_error( $response_data ) ) {
			// If AI fails but Safe Browsing found a threat, report that threat
			if ( ! $safe_browsing_result['is_safe'] ) {
				return [
					'risk'           => 'High',
					'reason'         => 'Flagged by Safe Browsing (' . sanitize_text_field( $safe_browsing_result['threat_type'] ) . '). AI analysis failed.',
					'recommendation' => 'Disavow',
				];
			}
			return $default_error_result;
		}

		$generated_text = $response_data['candidates'][0]['content']['parts'][0]['text'] ?? '';
		$json_data      = smg_extract_json_from_response( $generated_text );

		if ( $json_data === null || ! isset( $json_data['risk'] ) ) {
			// If AI response is invalid but Safe Browsing found a threat, report that threat
			if ( ! $safe_browsing_result['is_safe'] ) {
				return [
					'risk'           => 'High',
					'reason'         => 'Flagged by Safe Browsing (' . sanitize_text_field( $safe_browsing_result['threat_type'] ) . '). Invalid AI response.',
					'recommendation' => 'Disavow',
				];
			}
			return [
				'risk'           => 'Error',
				'reason'         => 'Invalid AI response.',
				'recommendation' => 'N/A',
			];
		}

		// Sanitize the result from AI
		$result = [
			'risk'           => sanitize_text_field( $json_data['risk'] ?? 'Unknown' ),
			'reason'         => sanitize_text_field( $json_data['reason'] ?? 'No reason provided.' ),
			'recommendation' => sanitize_text_field( $json_data['recommendation'] ?? 'Review' ),
		];

		// Final override: If Safe Browsing flagged it, ensure it's High risk / Disavow
		if ( ! $safe_browsing_result['is_safe'] ) {
			$result['risk'] = 'High';
			if ( strpos( $result['reason'], 'Safe Browsing' ) === false ) {
				$result['reason'] = 'Flagged by Safe Browsing (' . sanitize_text_field( $safe_browsing_result['threat_type'] ) . '). ' . $result['reason'];
			}
			$result['recommendation'] = 'Disavow';
		}

		return $result;
	}

	private function _smg_get_domain_title_tag( $domain ) {
		// Try HTTPS first (Secure)
		$response = wp_remote_get(
			"https://{$domain}",
			[
				'timeout'    => 5,
				'user-agent' => 'WordPress/SMG-Plugin-Auditor',
				// sslverify defaults to true, which is required for WP Repo
			]
		);

		// If HTTPS fails, try HTTP
		if ( is_wp_error( $response ) ) {
			$response = wp_remote_get(
				"http://{$domain}",
				[
					'timeout'    => 5,
					'user-agent' => 'WordPress/SMG-Plugin-Auditor',
				]
			);
		}

		if ( is_wp_error( $response ) ) {
			return 'Could not fetch title';
		}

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
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Permission denied.' ] );
		}

		$site_url = isset( $_POST['site_url'] ) ? esc_url_raw( wp_unslash( $_POST['site_url'] ) ) : '';
		if ( empty( $site_url ) ) {
			wp_send_json_error( [ 'message' => 'Site URL is required.' ] );
		}

		$access_token = $this->get_authenticated_access_token();
		if ( is_wp_error( $access_token ) ) {
			wp_send_json_error( [ 'message' => 'GSC Authentication Error: ' . $access_token->get_error_message() ] );
		}

		$api_url    = 'https://www.googleapis.com/webmasters/v3/sites/' . urlencode( $site_url ) . '/searchAnalytics/query';
		$start_date = gmdate( 'Y-m-d', strtotime( '-90 days' ) );
		$end_date   = gmdate( 'Y-m-d' );

		$request_body = [
			'startDate'             => $start_date,
			'endDate'               => $end_date,
			'dimensions'            => [ 'page' ],
			'dimensionFilterGroups' => [
				[
					'filters' => [
						[
							'dimension'  => 'query',
							'operator'   => 'notContains',
							'expression' => '*',
						],
					],
				],
			],
			'rowLimit'              => 500,
		];

		$response = wp_remote_post(
			$api_url,
			[
				'method'  => 'POST',
				'headers' => [
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type'  => 'application/json',
				],
				'body'    => wp_json_encode( $request_body ),
				'timeout' => 30,
			]
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( [ 'message' => 'API Communication Error: ' . $response->get_error_message() ] );
		}

		$body          = json_decode( wp_remote_retrieve_body( $response ), true );
		$response_code = wp_remote_retrieve_response_code( $response );

		if ( $response_code !== 200 || isset( $body['error'] ) ) {
			$error_msg = $body['error']['message'] ?? 'Unknown API error occurred.';
			if ( strpos( $error_msg, 'User does not have sufficient permission' ) !== false ) {
				$error_msg = 'Permission denied. Please ensure the connected Google account has access to the selected property in Google Search Console.';
			}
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
						$domain = $parsed_url['host'];
						$domain = preg_replace( '/^www\./', '', $domain );

						$site_host        = wp_parse_url( home_url(), PHP_URL_HOST );
						$site_host_no_www = preg_replace( '/^www\./', '', $site_host );

						if ( strcasecmp( $domain, $site_host_no_www ) !== 0 ) {
							if ( ! isset( $domain_counts[ $domain ] ) ) {
								$domain_counts[ $domain ] = 0;
							}
							$domain_counts[ $domain ] += ( isset( $row['clicks'] ) ? intval( $row['clicks'] ) : 1 );
						}
					}
				}
			}
		}

		if ( empty( $domain_counts ) ) {
			wp_send_json_error( [ 'message' => 'No linking domain data was found using the API for this property. This method may not be reliable. Please try the CSV export/upload method from Google Search Console.' ] );
		}

		foreach ( $domain_counts as $domain => $count ) {
			$domains_data[] = [
				'domain'     => $domain,
				'link_count' => $count,
			];
		}

		usort(
			$domains_data,
			function( $a, $b ) {
				return $b['link_count'] <=> $a['link_count'];
			}
		);

		$domains_data = array_slice( $domains_data, 0, 100 );

		wp_send_json_success( [ 'domains' => $domains_data ] );
	}

	/**
	 * Checks a domain against the Google Safe Browsing API (Lookup API v4).
	 *
	 * @param string $domain The domain to check.
	 * @param string $api_key The Google API Key (Search API Key).
	 * @return array ['is_safe' => bool, 'threat_type' => string|null]
	 */
	private function _smg_check_safe_browsing( $domain, $api_key ) {
		if ( empty( $api_key ) ) {
			return [
				'is_safe'     => true,
				'threat_type' => null,
			];
		}

		$api_url      = 'https://safebrowsing.googleapis.com/v4/threatMatches:find?key=' . $api_key;
		$url_to_check = 'http://' . $domain . '/';

		$request_body = [
			'client'     => [
				'clientId'      => 'seo-magic-plugin',
				'clientVersion' => '1.0.3',
			],
			'threatInfo' => [
				'threatTypes'      => [ 'MALWARE', 'SOCIAL_ENGINEERING', 'UNWANTED_SOFTWARE', 'POTENTIALLY_HARMFUL_APPLICATION' ],
				'platformTypes'    => [ 'ANY_PLATFORM' ],
				'threatEntryTypes' => [ 'URL' ],
				'threatEntries'    => [
					[ 'url' => $url_to_check ],
				],
			],
		];

		$response = wp_remote_post(
			$api_url,
			[
				'method'  => 'POST',
				'headers' => [ 'Content-Type' => 'application/json' ],
				'body'    => wp_json_encode( $request_body ),
				'timeout' => 15,
			]
		);

		$result = [
			'is_safe'     => true,
			'threat_type' => null,
		];

		if ( is_wp_error( $response ) ) {
			return $result;
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$body          = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $response_code === 200 && isset( $body['matches'] ) && ! empty( $body['matches'] ) ) {
			$result['is_safe']     = false;
			$result['threat_type'] = $body['matches'][0]['threatType'] ?? 'UNKNOWN';
		}

		return $result;
	}

	/**
	 * AJAX handler to analyze a list of domains (typically fetched from GSC API).
	 */
	public function ajax_analyze_gsc_domains() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
		}

		$domains_input = isset( $_POST['domains'] ) ? wp_unslash( (array) $_POST['domains'] ) : [];
		if ( empty( $domains_input ) ) {
			wp_send_json_error( [ 'message' => __( 'No domains provided for analysis.', 'seo-magico' ) ] );
		}

		$sanitized_domains = [];
		foreach ( $domains_input as $domain_info ) {
			if ( is_array( $domain_info ) && ! empty( $domain_info['domain'] ) ) {
				$sanitized_domains[] = [
					'domain'     => sanitize_text_field( $domain_info['domain'] ),
					'link_count' => isset( $domain_info['link_count'] ) ? intval( $domain_info['link_count'] ) : 0,
				];
			}
		}

		if ( empty( $sanitized_domains ) ) {
			wp_send_json_error( [ 'message' => __( 'No valid domains provided for analysis.', 'seo-magico' ) ] );
		}

		$results = [];
		$count   = 0;
		$limit   = 100;

		foreach ( $sanitized_domains as $domain_info ) {
			if ( $count >= $limit ) {
				break;
			}

			$domain     = $domain_info['domain'];
			$link_count = $domain_info['link_count'];

			if ( $domain ) {
				$title       = $this->_smg_get_domain_title_tag( $domain );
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

	public function ajax_process_backlink_file() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
		}

		if ( ! isset( $_FILES['backlink_file'] ) ||
			empty( $_FILES['backlink_file']['tmp_name'] ) ||
			! empty( $_FILES['backlink_file']['error'] ) ||
			! is_uploaded_file( $_FILES['backlink_file']['tmp_name'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No file was uploaded or an upload error occurred.', 'seo-magico' ) ] );
		}

		$file_name = sanitize_file_name( $_FILES['backlink_file']['name'] );
		$type      = wp_check_filetype( $file_name );
		$allowed   = [ 'text/plain', 'text/csv' ];
		if ( ! in_array( $type['type'], $allowed, true ) ) {
			wp_send_json_error( [ 'message' => __( 'Unsupported file type.', 'seo-magico' ) ] );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$file_content = file_get_contents( $_FILES['backlink_file']['tmp_name'] );

		if ( false === $file_content ) {
			wp_send_json_error( [ 'message' => __( 'Could not read the uploaded file.', 'seo-magico' ) ] );
		}

		$lines = array_filter( explode( "\n", $file_content ) );
		unset( $file_content );

		$results   = [];
		$is_header = true;
		$limit     = 200;
		$count     = 0;

		foreach ( $lines as $line ) {
			if ( $count >= $limit ) {
				break;
			}

			$data = str_getcsv( trim( $line ) );

			if ( $is_header ) {
				$is_header = false;
				continue;
			}
			if ( isset( $data[0] ) && ! empty( $data[0] ) ) {
				$domain      = sanitize_text_field( $data[0] );
				$link_count  = isset( $data[1] ) ? intval( $data[1] ) : 0;
				$title       = $this->_smg_get_domain_title_tag( $domain );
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
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}
		wp_send_json_success( [ 'is_connected' => self::smg_is_connected() ] );
	}

	private function get_authenticated_access_token() {
		$tokens = get_option( 'smg_google_oauth_tokens' );
		if ( ! $tokens ) {
			return new WP_Error( 'not_connected', 'Google account is not connected.' );
		}
		if ( time() >= $tokens['expires_at'] ) {
			$options       = get_option( 'smg_settings' );
			$client_id     = $options['google_oauth_client_id'] ?? '';
			$client_secret = $options['google_oauth_client_secret'] ?? '';

			if ( empty( $client_id ) || empty( $client_secret ) || empty( $tokens['refresh_token'] ) ) {
				delete_option( 'smg_google_oauth_tokens' );
				return new WP_Error( 'refresh_failed', 'Cannot refresh token due to missing credentials or refresh token.' );
			}

			$body = [
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'refresh_token' => $tokens['refresh_token'],
				'grant_type'    => 'refresh_token',
			];

			$response = wp_remote_post(
				'https://oauth2.googleapis.com/token',
				[
					'body'    => $body,
					'timeout' => 20,
				]
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$new_tokens = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( isset( $new_tokens['error'] ) ) {
				delete_option( 'smg_google_oauth_tokens' );
				return new WP_Error( 'refresh_failed', $new_tokens['error_description'] ?? 'Failed to refresh token.' );
			}

			$tokens['access_token'] = $new_tokens['access_token'];
			$tokens['expires_at']   = time() + intval( $new_tokens['expires_in'] );
			update_option( 'smg_google_oauth_tokens', $tokens, 'no' );
		}
		return $tokens['access_token'];
	}

	public function ajax_get_gsc_sites() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Permission denied.' ] );
		}

		$access_token = $this->get_authenticated_access_token();
		if ( is_wp_error( $access_token ) ) {
			wp_send_json_error( [ 'message' => $access_token->get_error_message() ] );
		}

		$response = wp_remote_get(
			'https://www.googleapis.com/webmasters/v3/sites',
			[
				'headers' => [ 'Authorization' => 'Bearer ' . $access_token ],
				'timeout' => 20,
			]
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( [ 'message' => $response->get_error_message() ] );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( isset( $body['error'] ) ) {
			if ( strpos( $body['error']['message'], 'API has not been used' ) !== false ) {
				preg_match( '/(https:\/\/[a-zA-Z0-9.\/=?&_]+)/', $body['error']['message'], $matches );
				$activation_link = $matches[0] ?? '#';

				/* translators: %s: The URL to activate the Google API. */
				$user_friendly_error = sprintf( wp_kses_post( __( 'The <strong>Google Search Console API</strong> is not enabled. Please <a href="%s" target="_blank">click here to enable it</a>, wait a few minutes, and then refresh this page.', 'seo-magico' ) ), esc_url( $activation_link ) );

				wp_send_json_error( [ 'message' => $user_friendly_error ] );
			}
			wp_send_json_error( [ 'message' => $body['error']['message'] ] );
		}

		if ( empty( $body['siteEntry'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No sites found in your Google Search Console account. Make sure the connected account has access to at least one property.', 'seo-magico' ) ] );
		}

		$sites = array_map(
			function( $site ) {
				return $site['siteUrl'];
			},
			$body['siteEntry']
		);
		wp_send_json_success( [ 'sites' => $sites ] );
	}

	public function get_auth_url() {
		$options   = get_option( 'smg_settings' );
		$client_id = $options['google_oauth_client_id'] ?? '';

		if ( empty( $client_id ) ) {
			return new WP_Error( 'no_client_id', __( 'Google OAuth Client ID is not configured in the settings.', 'seo-magico' ) );
		}

		$redirect_uri = admin_url( 'admin.php?page=smg-backlink-audit' );
		$params       = [
			'client_id'     => $client_id,
			'redirect_uri'  => $redirect_uri,
			'response_type' => 'code',
			'scope'         => 'https://www.googleapis.com/auth/webmasters.readonly',
			'access_type'   => 'offline',
			'prompt'        => 'consent',
			'state'         => wp_create_nonce( 'smg_google_oauth_nonce' ),
		];

		return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( $params );
	}

	public function ajax_get_google_auth_url() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
		}

		$auth_url = $this->get_auth_url();
		if ( is_wp_error( $auth_url ) ) {
			wp_send_json_error( [ 'message' => $auth_url->get_error_message() ] );
		}

		wp_send_json_success( [ 'auth_url' => $auth_url ] );
	}

	public function handle_oauth_callback() {
		if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'smg-backlink-audit' || ! isset( $_GET['code'] ) || ! isset( $_GET['state'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['state'] ) ), 'smg_google_oauth_nonce' ) ) {
			wp_die( 'Invalid nonce.' );
		}

		$code   = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		$result = $this->exchange_code_for_token( $code );

		$redirect_url = admin_url( 'admin.php?page=smg-backlink-audit&' . ( is_wp_error( $result ) ? 'smg_auth_error=' . urlencode( $result->get_error_message() ) : 'smg_auth_success=1' ) );
		wp_safe_redirect( $redirect_url );
		exit;
	}

	private function exchange_code_for_token( $code ) {
		$options       = get_option( 'smg_settings' );
		$client_id     = $options['google_oauth_client_id'] ?? '';
		$client_secret = $options['google_oauth_client_secret'] ?? '';

		if ( empty( $client_id ) || empty( $client_secret ) ) {
			return new WP_Error( 'no_credentials', __( 'Google OAuth credentials are not configured.', 'seo-magico' ) );
		}

		$body = [
			'code'          => $code,
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
			'redirect_uri'  => admin_url( 'admin.php?page=smg-backlink-audit' ),
			'grant_type'    => 'authorization_code',
		];

		$response = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			[
				'body'    => $body,
				'timeout' => 20,
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$response_data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( isset( $response_data['error'] ) ) {
			return new WP_Error( 'token_exchange_error', $response_data['error_description'] ?? 'Unknown error during token exchange.' );
		}

		$tokens = [
			'access_token'  => sanitize_text_field( $response_data['access_token'] ),
			'refresh_token' => sanitize_text_field( $response_data['refresh_token'] ),
			'expires_at'    => time() + intval( $response_data['expires_in'] ),
		];
		update_option( 'smg_google_oauth_tokens', $tokens, 'no' );
		return true;
	}

	public function ajax_disconnect_google_account() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
		}
		delete_option( 'smg_google_oauth_tokens' );
		wp_send_json_success( [ 'message' => __( 'Account disconnected successfully.', 'seo-magico' ) ] );
	}
}

new SMG_Google_Auth_Handler();