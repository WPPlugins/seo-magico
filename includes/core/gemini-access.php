<?php
/** Provider access only: no prompts, generation, site data, or QA credentials. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function smg_normalize_gemini_access_key( $candidate ) {
    if ( ! is_string( $candidate ) || strlen( $candidate ) > 1024 ) { return null; }
    return preg_replace( '/^[\s\p{Z}\x{FEFF}]+|[\s\p{Z}\x{FEFF}]+$/u', '', $candidate );
}

function smg_gemini_access_key_format_valid( $candidate ) {
    // Google standard keys and authorization keys (AQ. prefix).
    return is_string( $candidate ) && strlen( $candidate ) >= 20 && strlen( $candidate ) <= 512
        && 1 === preg_match( '/^(?:AQ\.)?[A-Za-z0-9_-]+$/D', $candidate );
}

function smg_vnext_generation_service_enabled() {
    return class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::is_enabled();
}

function smg_gemini_access_success_message() {
    return smg_vnext_generation_service_enabled()
        ? __( 'Gemini API access verified. Your key is saved securely when you save settings.', 'seo-magico' )
        : __( 'Google API access verified. Connect to the SEO Magic service to start generating.', 'seo-magico' );
}

/** Check the Google Models API directly. This does not grant VNext entitlements. */
function smg_check_gemini_access_direct( $candidate ) {
    $candidate = smg_normalize_gemini_access_key( $candidate );
    if ( ! smg_gemini_access_key_format_valid( $candidate ) ) {
        return new WP_Error( 'invalid_api_key_format', __( 'Copy a complete Gemini API key from Google AI Studio.', 'seo-magico' ), [ 'status' => 400, 'status_code' => 400, 'retryable' => false ] );
    }
    $response = wp_safe_remote_get( 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1', [
        'headers' => [ 'Accept' => 'application/json', 'x-goog-api-key' => $candidate ],
        'timeout' => 8, 'redirection' => 0, 'sslverify' => true,
        'limit_response_size' => 16384, 'blocking' => true,
    ] );
    // Never pass raw HTTP errors or Google's body into UI, telemetry, or logs.
    if ( is_wp_error( $response ) ) {
        return new WP_Error( 'provider_check_unavailable', __( 'Google API access could not be checked. Check your hosting connection and try again later.', 'seo-magico' ), [ 'status' => 503, 'status_code' => 503, 'retryable' => true ] );
    }
    $status = (int) wp_remote_retrieve_response_code( $response );
    $raw = (string) wp_remote_retrieve_body( $response );
    $json = strlen( $raw ) <= 16384 ? json_decode( $raw, true ) : null;
    if ( 200 === $status && is_array( $json ) && empty( $json['error'] ) && ! empty( $json['models'] ) && is_array( $json['models'] ) ) {
        foreach ( $json['models'] as $model ) {
            if ( is_array( $model ) && is_string( $model['name'] ?? null ) && preg_match( '#^models/[A-Za-z0-9._-]+$#D', $model['name'] ) ) {
                return [ 'valid' => true, 'check' => 'google_models_access' ];
            }
        }
    }
    $code = 'provider_check_unavailable';
    $message = __( 'Google API access could not be checked. Check your hosting connection and try again later.', 'seo-magico' );
    $retryable = true;
    // Google's canonical API_KEY_INVALID reason can be returned with HTTP 400.
    $details = is_array( $json ) && is_array( $json['error']['details'] ?? null ) ? $json['error']['details'] : [];
    $invalid_key = false;
    foreach ( $details as $detail ) {
        if ( is_array( $detail ) && 'API_KEY_INVALID' === ( $detail['reason'] ?? '' ) ) { $invalid_key = true; break; }
    }
    if ( 401 === $status || ( 400 === $status && $invalid_key ) ) {
        $code = 'provider_key_rejected'; $message = __( 'Google rejected this Gemini API key.', 'seo-magico' ); $retryable = false;
    } elseif ( 403 === $status ) {
        $code = 'provider_permission_denied'; $message = __( 'Google denied access. Check project and API key restrictions.', 'seo-magico' ); $retryable = false;
    } elseif ( 429 === $status ) {
        $code = 'provider_rate_limited'; $message = __( 'Google rate limited the access check. Review your project limits.', 'seo-magico' );
    }
    $http = $status >= 400 && $status <= 599 ? $status : 502;
    return new WP_Error( $code, $message, [ 'status' => $http, 'status_code' => $http, 'retryable' => $retryable ] );
}
