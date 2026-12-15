<?php
/** Closed Free pilot only. No public production routing, no Pro entitlement. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class SMG_VNext_Preview_Client {
    const BASE = 'https://vnext-preview.seomagic.click'; // Proposed private pilot hostname, not yet routed.
    const OPTION = 'smg_vnext_preview_installation_v1';
    const LOCK = 'smg_vnext_preview_lock_v1';
    const SERVICES = [ 'metadata', 'media', 'assistant', 'audit', 'linking', 'schema', 'woo' ];

    public static function origin() {
        $p = wp_parse_url( home_url( '/' ) );
        if ( ! is_array( $p ) || 'https' !== ( $p['scheme'] ?? '' ) || isset( $p['port'] ) || isset( $p['user'] ) || isset( $p['pass'] ) || isset( $p['query'] ) || isset( $p['fragment'] ) || '/' !== ( $p['path'] ?? '/' ) ) return '';
        $host = strtolower( (string) ( $p['host'] ?? '' ) );
        if ( strlen( $host ) > 245 || ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host ) || filter_var( $host, FILTER_VALIDATE_IP ) || preg_match( '/\.(?:local|localhost)$/D', $host ) || 'lofty-bisque-sparrow-52.hostingersite.com' === $host ) return '';
        return 'https://' . $host;
    }
    /** Explicit alternative for the private pilot only. No fallback on Access errors. */
    private static function edge_mode() {
        if ( ! defined( 'SMG_VNEXT_PREVIEW_EDGE_MODE' ) ) return 'access';
        return SMG_VNEXT_PREVIEW_EDGE_MODE;
    }
    private static function edge_configured() {
        $mode = self::edge_mode();
        if ( 'access' === $mode ) return self::access_configured();
        // Only a separately provisioned WAF/IP-restricted pilot may use this mode.
        // Do not mix credentials or silently downgrade after an authentication error.
        return 'waf-ip' === $mode
            && ! defined( 'SMG_VNEXT_PREVIEW_CF_ACCESS_CLIENT_ID' )
            && ! defined( 'SMG_VNEXT_PREVIEW_CF_ACCESS_CLIENT_SECRET' );
    }
    /** Machine-to-machine Access credentials for the Access mode. */
    private static function access_configured() {
        return defined( 'SMG_VNEXT_PREVIEW_CF_ACCESS_CLIENT_ID' ) && is_string( SMG_VNEXT_PREVIEW_CF_ACCESS_CLIENT_ID )
            && 1 === preg_match( '/^[A-Za-z0-9._-]{8,256}$/D', SMG_VNEXT_PREVIEW_CF_ACCESS_CLIENT_ID )
            && defined( 'SMG_VNEXT_PREVIEW_CF_ACCESS_CLIENT_SECRET' ) && is_string( SMG_VNEXT_PREVIEW_CF_ACCESS_CLIENT_SECRET )
            && 1 === preg_match( '/^[A-Za-z0-9._-]{16,512}$/D', SMG_VNEXT_PREVIEW_CF_ACCESS_CLIENT_SECRET );
    }
    public static function configured() {
        if ( defined( 'SMG_VNEXT_RELEASE_PACKAGE' ) && SMG_VNEXT_RELEASE_PACKAGE===true ) return false;
        return defined( 'SMG_VNEXT_PACKAGE' ) && true === SMG_VNEXT_PACKAGE
            && defined( 'SMG_VNEXT_PREVIEW_ENABLED' ) && true === SMG_VNEXT_PREVIEW_ENABLED
            && defined( 'SMG_VNEXT_PREVIEW_ACCESS_SECRET' ) && is_string( SMG_VNEXT_PREVIEW_ACCESS_SECRET ) && preg_match( '/^[A-Za-z0-9_-]{32,128}$/D', SMG_VNEXT_PREVIEW_ACCESS_SECRET )
            && self::edge_configured()
            && ! defined( 'SMG_VNEXT_QA_REGISTRY_ACCESS_SECRET' ) && ! defined( 'SMG_VNEXT_QA_SYNTHETIC_LICENSE_KEY' )
            && ( ! defined( 'SMG_VNEXT_QA_ENABLED' ) || true !== SMG_VNEXT_QA_ENABLED )
            && ( ! defined( 'SMG_VNEXT_QA_REGISTRY_ENABLED' ) || true !== SMG_VNEXT_QA_REGISTRY_ENABLED )
            && ( ! defined( 'SMG_PRO_VNEXT_PACKAGE' ) || true !== SMG_PRO_VNEXT_PACKAGE )
            && ( ! function_exists( 'is_multisite' ) || ! is_multisite() )
            && '' !== self::origin() && '' !== self::key();
    }
    public static function headers() {
        if ( ! self::configured() ) return [];
        $headers = [ 'X-SMG-Preview-Access' => SMG_VNEXT_PREVIEW_ACCESS_SECRET ];
        if ( 'access' === self::edge_mode() ) {
            $headers['CF-Access-Client-Id'] = SMG_VNEXT_PREVIEW_CF_ACCESS_CLIENT_ID;
            $headers['CF-Access-Client-Secret'] = SMG_VNEXT_PREVIEW_CF_ACCESS_CLIENT_SECRET;
        }
        return $headers;
    }
    private static function key() {
        if ( ! function_exists( 'wp_salt' ) || ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_decrypt' ) ) return '';
        $material = wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' );
        return strlen( $material ) >= 64 ? hash_hmac( 'sha256', self::OPTION, $material, true ) : '';
    }
    private static function read() {
        $record = get_option( self::OPTION, null );
        if ( null === $record ) return [];
        $key = self::key();
        if ( ! $key || ! is_array( $record ) || ! is_string( $record['sealed'] ?? null ) ) return null;
        $raw = base64_decode( $record['sealed'], true );
        if ( ! is_string( $raw ) || strlen( $raw ) < 29 || strlen( $raw ) > 65536 ) return null;
        $plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ), self::OPTION );
        $state = is_string( $plain ) ? json_decode( $plain, true ) : null;
        return is_array( $state ) && self::origin() === ( $state['origin'] ?? '' ) && self::BASE === ( $state['endpoint'] ?? '' ) && preg_match( '/^[a-f0-9-]{36}$/D', (string) ( $state['id'] ?? '' ) ) ? $state : null;
    }
    private static function save( array $state, array $lock ) {
        if ( $lock !== smg_ai_read_option_direct( self::LOCK ) || $lock['expires_at'] <= time() ) return false;
        $key = self::key(); if ( ! $key ) return false;
        $iv = random_bytes( 12 ); $tag = '';
        $raw = wp_json_encode( $state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        $sealed = is_string( $raw ) ? openssl_encrypt( $raw, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::OPTION ) : false;
        if ( ! is_string( $sealed ) || 16 !== strlen( $tag ) ) return false;
        $record = [ 'sealed' => base64_encode( $iv . $tag . $sealed ) ];
        return null === get_option( self::OPTION, null ) ? add_option( self::OPTION, $record, '', false ) : update_option( self::OPTION, $record, false );
    }
    private static function lock() {
        if ( ! function_exists( 'smg_ai_claim_option_lock' ) || ! function_exists( 'smg_ai_read_option_direct' ) || ! function_exists( 'smg_ai_release_lock_record' ) ) return null;
        $lock = [ 'option' => self::LOCK, 'token' => wp_generate_uuid4(), 'expires_at' => time() + 90 ];
        if ( ! smg_ai_claim_option_lock( self::LOCK, $lock ) ) return null;
        wp_cache_delete( self::OPTION, 'options' );
        return $lock;
    }
    private static function error( $code, $status = 503, $retry = false ) {
        return new WP_Error( $code, __( 'The isolated Free pilot could not complete this request. No content was changed.', 'seo-magico' ), [ 'status' => $status, 'retryable' => $retry ] );
    }
    private static function hashes( array $state ) {
        $hashes = [];
        foreach ( self::SERVICES as $service ) {
            $secret = $state['services'][ $service ]['secret'] ?? '';
            if ( ! is_string( $secret ) || ! preg_match( '/^[a-f0-9]{64}$/D', $secret ) ) return [];
            $hashes[ $service ] = hash( 'sha256', $secret );
        }
        return $hashes;
    }
    private static function payload( array $state ) {
        return [ 'installation_id' => $state['id'], 'site_origin' => $state['origin'], 'refresh_hashes' => self::hashes( $state ) ];
    }
    private static function fingerprint( array $state ) {
        return hash( 'sha256', wp_json_encode( self::payload( $state ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
    }
    private static function call( $action, array $payload ) {
        if ( ! self::configured() || ! in_array( $action, [ 'register', 'refresh', 'revoke' ], true ) ) return self::error( 'preview_not_configured' );
        $response = wp_safe_remote_post( self::BASE . '/v1/install/' . $action, [
            'body' => wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
            'headers' => array_merge( self::headers(), [ 'Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-SMG-Site-Origin' => self::origin(), 'X-SMG-Request-Id' => wp_generate_uuid4() ] ),
            'timeout' => 12, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 32769, 'blocking' => true,
        ] );
        if ( is_wp_error( $response ) ) return self::error( 'preview_transport', 503, true );
        $status = (int) wp_remote_retrieve_response_code( $response );
        $raw = (string) wp_remote_retrieve_body( $response );
        $data = strlen( $raw ) <= 32768 ? json_decode( $raw, true ) : null;
        if ( 200 !== $status || ! is_array( $data ) || true !== ( $data['success'] ?? false ) ) {
            return self::error( 429 === $status ? 'preview_rate_limited' : 'preview_registry_rejected', $status >= 400 && $status <= 599 ? $status : 502, false );
        }
        return $data;
    }
    private static function token_item( $item, $secret, $started ) {
        if ( ! is_array( $item ) || true !== ( $item['success'] ?? false ) || 'free' !== ( $item['tier'] ?? '' ) || ! is_string( $item['access_token'] ?? null ) || ! preg_match( '/^[A-Za-z0-9._-]{40,4096}$/D', $item['access_token'] ) || ! is_int( $item['expires_in'] ?? null ) || $item['expires_in'] < 5 || $item['expires_in'] > 900 || $started + $item['expires_in'] <= time() + 30 || ! is_int( $item['refresh_expires_at'] ?? null ) || $item['refresh_expires_at'] <= time() || $item['refresh_expires_at'] > $started + 366 * 86400 ) return null;
        return [ 'secret' => $secret, 'token' => $item['access_token'], 'expires_at' => $started + $item['expires_in'], 'refresh_expires_at' => $item['refresh_expires_at'], 'tier' => 'free' ];
    }
    public static function connected() {
        if ( ! self::configured() ) return false;
        $state = self::read();
        return is_array( $state ) && 'active' === ( $state['status'] ?? '' ) && count( self::hashes( $state ) ) === count( self::SERVICES ) && hash_equals( self::fingerprint( $state ), (string) ( $state['fingerprint'] ?? '' ) );
    }
    /** Explicit admin action only; no network on activation or page load. */
    public static function connect() {
        if ( ! self::configured() || ! current_user_can( 'manage_options' ) ) return self::error( 'preview_forbidden', 403 );
        $lock = self::lock(); if ( ! $lock ) return self::error( 'preview_busy', 409 );
        try {
            $state = self::read();
            if ( null === $state ) return self::error( 'preview_state_unreadable', 409 );
            if ( 'active' === ( $state['status'] ?? '' ) && self::connected() ) return true;
            if ( ! $state ) {
                $state = [ 'id' => wp_generate_uuid4(), 'origin' => self::origin(), 'endpoint' => self::BASE, 'status' => 'pending', 'services' => [] ];
                foreach ( self::SERVICES as $service ) $state['services'][ $service ] = [ 'secret' => bin2hex( random_bytes( 32 ) ) ];
                $state['fingerprint'] = self::fingerprint( $state );
            }
            if ( 'pending' !== ( $state['status'] ?? '' ) || count( self::hashes( $state ) ) !== count( self::SERVICES ) || ! hash_equals( self::fingerprint( $state ), (string) ( $state['fingerprint'] ?? '' ) ) ) return self::error( 'preview_state_invalid', 409 );
            if ( (int) ( $state['retry_after'] ?? 0 ) > time() ) return self::error( 'preview_cooldown', 429 );
            $state['retry_after'] = time() + 60;
            if ( ! self::save( $state, $lock ) ) return self::error( 'preview_state_persist_failed' );
            $started = time(); $data = self::call( 'register', self::payload( $state ) );
            if ( is_wp_error( $data ) ) return $data;
            if ( 'active' !== ( $data['status'] ?? '' ) || $state['id'] !== ( $data['installation_id'] ?? '' ) || $state['origin'] !== ( $data['site_origin'] ?? '' ) || $state['fingerprint'] !== ( $data['registration_fingerprint'] ?? '' ) || ! is_array( $data['services'] ?? null ) || count( $data['services'] ) !== count( self::SERVICES ) ) return self::error( 'preview_batch_incomplete', 502 );
            $next = [];
            foreach ( self::SERVICES as $service ) {
                $item = self::token_item( $data['services'][ $service ] ?? null, $state['services'][ $service ]['secret'], $started );
                if ( null === $item ) return self::error( 'preview_batch_incomplete', 502 );
                $next[ $service ] = $item;
            }
            $state['services'] = $next; $state['status'] = 'active'; unset( $state['retry_after'] );
            return self::save( $state, $lock ) ? true : self::error( 'preview_state_persist_failed' );
        } finally { smg_ai_release_lock_record( $lock ); }
    }
    private static function cached( $state, $service ) {
        $item = $state['services'][ $service ] ?? [];
        return 'free' === ( $item['tier'] ?? '' ) && is_string( $item['token'] ?? null ) && preg_match( '/^[A-Za-z0-9._-]{40,4096}$/D', $item['token'] ) && (int) ( $item['expires_at'] ?? 0 ) > time() + 30 ? $item['token'] : '';
    }
    public static function token( $service ) {
        if ( ! in_array( $service, self::SERVICES, true ) || ! self::connected() ) return self::error( 'preview_not_connected', 401 );
        $state = self::read(); $token = self::cached( $state, $service ); if ( '' !== $token ) return $token;
        $lock = self::lock(); if ( ! $lock ) return self::error( 'preview_busy', 409 );
        try {
            if ( ! self::connected() ) return self::error( 'preview_not_connected', 401 );
            $state = self::read(); $token = self::cached( $state, $service ); if ( '' !== $token ) return $token;
            $old = $state['services'][ $service ];
            if ( (int) ( $old['refresh_expires_at'] ?? 0 ) <= time() ) return self::error( 'preview_refresh_expired', 401 );
            if ( (int) ( $state['retry_after'] ?? 0 ) > time() ) return self::error( 'preview_cooldown', 429 );
            $state['retry_after'] = time() + 60;
            if ( ! self::save( $state, $lock ) ) return self::error( 'preview_state_persist_failed' );
            $started = time();
            $data = self::call( 'refresh', [ 'installation_id' => $state['id'], 'site_origin' => $state['origin'], 'service' => $service, 'refresh_hash' => hash( 'sha256', $old['secret'] ), 'registration_fingerprint' => $state['fingerprint'] ] );
            if ( is_wp_error( $data ) ) return $data;
            $item = self::token_item( $data, $old['secret'], $started );
            if ( $service !== ( $data['service'] ?? '' ) || null === $item ) return self::error( 'preview_refresh_invalid', 502 );
            $state['services'][ $service ] = $item; unset( $state['retry_after'] );
            return self::save( $state, $lock ) ? $item['token'] : self::error( 'preview_state_persist_failed' );
        } finally { smg_ai_release_lock_record( $lock ); }
    }
    public static function revoke() {
        if ( ! self::configured() || ! current_user_can( 'manage_options' ) ) return self::error( 'preview_forbidden', 403 );
        $lock = self::lock(); if ( ! $lock ) return self::error( 'preview_busy', 409 );
        try {
            $state = self::read();
            if ( ! is_array( $state ) || ! $state || count( self::hashes( $state ) ) !== count( self::SERVICES ) || self::fingerprint( $state ) !== ( $state['fingerprint'] ?? '' ) ) return self::error( 'preview_state_invalid', 409 );
            // Stop local generation before remote revocation. Preserve credentials for retry if partial.
            if ( 'revocation_pending' === ( $state['status'] ?? '' ) && (int) ( $state['retry_after'] ?? 0 ) > time() ) return self::error( 'preview_cooldown', 429 );
            $state['status'] = 'revocation_pending'; $state['retry_after'] = time() + 60;
            if ( ! self::save( $state, $lock ) ) return self::error( 'preview_state_persist_failed' );
            $data = self::call( 'revoke', array_merge( self::payload( $state ), [ 'registration_fingerprint' => $state['fingerprint'] ] ) );
            if ( is_wp_error( $data ) ) return $data;
            if ( true !== ( $data['revoked'] ?? false ) ) return self::error( 'preview_revoke_incomplete', 502 );
            if ( $lock !== smg_ai_read_option_direct( self::LOCK ) || $lock['expires_at'] <= time() ) return self::error( 'preview_busy', 409 );
            return delete_option( self::OPTION ) ? true : self::error( 'preview_state_persist_failed' );
        } finally { smg_ai_release_lock_record( $lock ); }
    }
    public static function menu() {
        if ( self::configured() ) add_options_page( __( 'SEO Magic Free pilot', 'seo-magico' ), __( 'SEO Magic Free pilot', 'seo-magico' ), 'manage_options', 'smg-vnext-preview', [ __CLASS__, 'render' ] );
    }
    public static function render() {
        if ( ! self::configured() || ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Not available.', 'seo-magico' ) );
        $state = self::read();
        echo '<div class="wrap"><h1>' . esc_html__( 'SEO Magic — private Free pilot', 'seo-magico' ) . '</h1><p>' . esc_html__( 'Connect this test site to the separate pilot service. Registration sends the site origin and installation credential hashes. AI generation sends the selected content and your Gemini key through this service to Google. No production or Pro access is granted.', 'seo-magico' ) . '</p>';
        echo '<p>' . esc_html( self::connected() ? __( 'Connected', 'seo-magico' ) : ( null === $state ? __( 'Stored credentials cannot be read. Contact the pilot administrator.', 'seo-magico' ) : __( 'Not connected', 'seo-magico' ) ) ) . '</p>';
        if ( isset( $_GET['smg_preview_result'] ) && is_string( $_GET['smg_preview_result'] ) ) echo '<p>' . esc_html( sanitize_key( wp_unslash( $_GET['smg_preview_result'] ) ) ) . '</p>';
        if ( is_array( $state ) && ! self::connected() && 'revocation_pending' !== ( $state['status'] ?? '' ) ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="smg_vnext_preview_connect">'; wp_nonce_field( 'smg_vnext_preview_connect' ); submit_button( __( 'Connect Free pilot', 'seo-magico' ) ); echo '</form>';
        }
        if ( is_array( $state ) && $state ) { echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="smg_vnext_preview_revoke">'; wp_nonce_field( 'smg_vnext_preview_revoke' ); submit_button( __( 'Disconnect and revoke', 'seo-magico' ), 'secondary' ); echo '</form>'; }
        echo '</div>';
    }
    public static function handle_connect() { self::handle( 'connect' ); }
    public static function handle_revoke() { self::handle( 'revoke' ); }
    private static function handle( $action ) {
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! self::configured() ) wp_die( esc_html__( 'Not available.', 'seo-magico' ), '', [ 'response' => 403 ] );
        check_admin_referer( 'smg_vnext_preview_' . $action );
        $result = 'connect' === $action ? self::connect() : self::revoke();
        wp_safe_redirect( add_query_arg( [ 'page' => 'smg-vnext-preview', 'smg_preview_result' => is_wp_error( $result ) ? $result->get_error_code() : 'success' ], admin_url( 'options-general.php' ) ) ); exit;
    }
}
if ( function_exists( 'add_action' ) && ( ! defined( 'SMG_VNEXT_RELEASE_PACKAGE' ) || SMG_VNEXT_RELEASE_PACKAGE !== true ) ) {
    add_action( 'admin_menu', [ 'SMG_VNext_Preview_Client', 'menu' ] );
    add_action( 'admin_post_smg_vnext_preview_connect', [ 'SMG_VNext_Preview_Client', 'handle_connect' ] );
    add_action( 'admin_post_smg_vnext_preview_revoke', [ 'SMG_VNext_Preview_Client', 'handle_revoke' ] );
}
