<?php
/**
 * SEO Magic Google/GSC Free stubs and shared backlink sanitizers.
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

if ( ! function_exists( 'smg_is_private_or_reserved_ip' ) ) {
	function smg_is_private_or_reserved_ip( $ip ) {
		$ip = trim( (string) $ip );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return true;
		}

		return false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}
}

if ( ! function_exists( 'smg_is_public_domain_allowed' ) ) {
	function smg_is_public_domain_allowed( $host, $resolve_dns = true ) {
		$host = strtolower( trim( (string) $host, ". \t\n\r\0\x0B" ) );
		if ( '' === $host || 'localhost' === $host || filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		if ( preg_match( '/[^a-z0-9.-]/', $host ) || ! preg_match( '/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host ) ) {
			return false;
		}

		$blocked_tlds = [ 'local', 'localhost', 'internal', 'lan', 'home', 'invalid', 'test' ];
		$tld          = substr( strrchr( $host, '.' ), 1 );
		if ( in_array( $tld, $blocked_tlds, true ) ) {
			return false;
		}

		if ( ! $resolve_dns ) {
			return true;
		}

		$ips = [];
		if ( function_exists( 'dns_get_record' ) ) {
			$records = @dns_get_record( $host, DNS_A + DNS_AAAA );
			if ( is_array( $records ) ) {
				foreach ( $records as $record ) {
					if ( ! empty( $record['ip'] ) ) {
						$ips[] = $record['ip'];
					}
					if ( ! empty( $record['ipv6'] ) ) {
						$ips[] = $record['ipv6'];
					}
				}
			}
		} else {
			$records = @gethostbynamel( $host );
			if ( is_array( $records ) ) {
				$ips = $records;
			}
		}

		foreach ( array_unique( $ips ) as $ip ) {
			if ( smg_is_private_or_reserved_ip( $ip ) ) {
				return false;
			}
		}

		return true;
	}
}

if ( ! function_exists( 'smg_sanitize_backlink_domain' ) ) {
	function smg_sanitize_backlink_domain( $raw_domain ) {
		$raw_domain = wp_strip_all_tags( html_entity_decode( (string) $raw_domain, ENT_QUOTES, 'UTF-8' ) );
		$raw_domain = str_replace( [ "\r", "\n", "\t" ], ' ', $raw_domain );
		$raw_domain = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $raw_domain );
		$raw_domain = trim( $raw_domain, " \0\x0B<>\"'" );

		if ( '' === $raw_domain ) {
			return '';
		}

		$host = '';

		// Accept full Search Console linking-page URLs, including paths and query
		// strings. Stop before extra CSV columns such as ",2026-06-09".
		if ( preg_match( '~https?://([^/\s?\#<>"\',]+)~iu', $raw_domain, $match ) ) {
			$host = $match[1];
		} elseif ( preg_match( '/(?:www\.)?[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+/iu', $raw_domain, $match ) ) {
			$host = $match[0];
		}

		if ( '' === $host ) {
			return '';
		}

		$host = strtolower( trim( $host, ". \t\n\r\0\x0B" ) );
		$host = preg_replace( '/^www\./i', '', $host );

		if ( function_exists( 'idn_to_ascii' ) ) {
			$idn_host = idn_to_ascii( $host, 0, defined( 'INTL_IDNA_VARIANT_UTS46' ) ? INTL_IDNA_VARIANT_UTS46 : 1 );
			if ( false !== $idn_host ) {
				$host = strtolower( $idn_host );
			}
		}

		return smg_is_public_domain_allowed( $host, false ) ? $host : '';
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

	private function require_manage_options() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
		}
	}

	private function send_pro_required() {
		smg_require_pro_ajax( __( 'SEO Magic Pro is required to use Google Search Console and Backlink Risk tools.', 'seo-magico' ) );
	}

	public static function smg_is_connected() {
		$tokens = get_option( 'smg_google_oauth_tokens', [] );
		return is_array( $tokens ) && ( ! empty( $tokens['access_token'] ) || ! empty( $tokens['refresh_token'] ) );
	}

	public function ajax_get_google_auth_url() {
		$this->require_manage_options();
		$this->send_pro_required();
	}

	public function ajax_check_google_auth_status() {
		$this->require_manage_options();
		$this->send_pro_required();
	}

	public function ajax_disconnect_google_account() {
		$this->require_manage_options();
		$this->send_pro_required();
	}

	public function ajax_get_gsc_sites() {
		$this->require_manage_options();
		$this->send_pro_required();
	}

	public function ajax_process_backlink_file() {
		$this->require_manage_options();
		$this->send_pro_required();
	}

	public function ajax_fetch_gsc_linking_domains() {
		$this->require_manage_options();
		$this->send_pro_required();
	}

	public function ajax_analyze_gsc_domains() {
		$this->require_manage_options();
		$this->send_pro_required();
	}

	public function handle_oauth_callback() {
		if ( ! isset( $_GET['page'], $_GET['code'] ) || 'smg-backlink-audit' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}

		if ( class_exists( 'SMG_Pro_Google_Auth_Handler' ) && function_exists( 'smg_is_pro_active' ) && smg_is_pro_active() ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'seo-magico' ) );
		}

		wp_die( esc_html__( 'SEO Magic Pro is required to connect Google Search Console.', 'seo-magico' ) );
	}
}

$GLOBALS['smg_google_auth_handler'] = new SMG_Google_Auth_Handler();
