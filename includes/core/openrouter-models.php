<?php
/** Public catalog and independent provider preferences. No generation or secrets in the catalog. */
if ( ! defined( 'ABSPATH' ) ) exit;

function smg_or_model_id( $id ) {
    return is_string( $id )
        && strlen( $id ) <= 120
        && ( 'openrouter/free' === $id || preg_match( '#^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._:-]*$#iD', $id ) );
}

function smg_or_free_model_id( $id ) {
    return is_string( $id )
        && strlen( $id ) <= 80
        && ( 'openrouter/free' === $id || preg_match( '#^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*:free$#iD', $id ) );
}

/** Only concrete model IDs may carry paid consent; never authorize an automatic router. */
function smg_or_paid_model_id( $id ) {
    return smg_or_model_id( $id ) && strlen( $id ) <= 80
        && ! smg_or_free_model_id( $id ) && ! preg_match( '#^openrouter/|:free$#i', $id );
}

function smg_or_selectable_id( $id ) {
    return smg_or_free_model_id( $id ) || smg_or_paid_model_id( $id );
}

function smg_or_parse_catalog( $data ) {
    $models = [];
    foreach ( (array) $data as $item ) {
        $id = $item['id'] ?? null;
        if ( ! is_array( $item ) || ! smg_or_selectable_id( $id ) || 'openrouter/free' === $id ) {
            continue;
        }
        $pricing = $item['pricing'] ?? null;
        if ( ! is_array( $pricing ) || ! isset( $pricing['prompt'], $pricing['completion'] ) ) {
            continue;
        }
        $is_free = true;
        foreach ( $pricing as $price ) {
            if ( ! is_numeric( $price ) ) {
                $is_free = false;
                break;
            }
            if ( 0.0 !== (float) $price ) {
                $is_free = false;
            }
        }
        $inputs  = (array) ( $item['architecture']['input_modalities'] ?? [] );
        $outputs = (array) ( $item['architecture']['output_modalities'] ?? [] );
        $params  = (array) ( $item['supported_parameters'] ?? [] );
        if ( ! in_array( 'text', $inputs, true ) || ! in_array( 'text', $outputs, true ) || ! in_array( 'response_format', $params, true ) ) {
            continue;
        }
        $models[ $id ] = [
            'name'   => sanitize_text_field( $item['name'] ?? $id ),
            'vision' => in_array( 'image', $inputs, true ),
            'free'   => $is_free && smg_or_free_model_id( $id ),
        ];
    }
    uasort( $models, static function ( $a, $b ) {
        return strcasecmp( $a['name'], $b['name'] );
    } );
    return $models;
}

function smg_or_catalog( $refresh = false ) {
    $cached = get_transient( 'smg_or_catalog_v3' );
    if ( ! $refresh && is_array( $cached ) ) {
        return $cached;
    }
    $r = wp_safe_remote_get( 'https://openrouter.ai/api/v1/models', [
        'timeout'             => 8,
        'redirection'         => 0,
        'limit_response_size' => 4000000,
        'headers'             => [ 'Accept' => 'application/json' ],
    ] );
    if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
        $json = json_decode( wp_remote_retrieve_body( $r ), true );
        if ( is_array( $json['data'] ?? null ) ) {
            $models = smg_or_parse_catalog( $json['data'] );
            set_transient( 'smg_or_catalog_v3', $models, HOUR_IN_SECONDS );
            update_option( 'smg_or_catalog_last', $models, false );
            return $models;
        }
    }
    // Stale choices remain visible. Paid requests still require explicit model consent at the Worker.
    $last = is_array( $cached ) ? $cached : (array) get_option( 'smg_or_catalog_last', [] );
    set_transient( 'smg_or_catalog_v3', $last, 120 );
    return $last;
}

function smg_or_models( $vision = false, $refresh = false, $selectable_only = true ) {
    $models = smg_or_catalog( $refresh );
    if ( $vision ) {
        $models = array_filter( $models, static function ( $item ) {
            return ! empty( $item['vision'] );
        } );
    }
    if ( $selectable_only ) {
        $models = array_filter( $models, static function ( $item, $id ) {
            return is_array( $item ) && ( smg_or_paid_model_id( $id ) || ( smg_or_free_model_id( $id ) && ! empty( $item['free'] ) ) );
        }, ARRAY_FILTER_USE_BOTH );
        foreach ( $models as $id => &$item ) $item['free'] = smg_or_free_model_id( $id );
        unset( $item );
    }
    return [
        'openrouter/free' => [
            'name'   => __( 'Automatic — free models', 'seo-magico' ),
            'vision' => true,
            'free'   => true,
        ],
    ] + $models;
}

function smg_or_selected_model( $action = '' ) {
    $settings = (array) get_option( 'smg_or_model_settings', [] );
    $model = 'image' === $action
        ? ( $settings['image'] ?? 'openrouter/free' )
        : ( 'content_assistant' === $action && ! empty( $settings['assistant'] ) ? $settings['assistant'] : ( $settings['default'] ?? 'openrouter/free' ) );
    return smg_or_selectable_id( $model ) ? $model : 'openrouter/free';
}

/** Resolve transport model without granting paid consent to stale or arbitrary requests. */
function smg_or_request_model( $model, $action ) {
    $selected = smg_or_selected_model( $action );
    if ( smg_or_free_model_id( $model ) ) return $model;
    if ( smg_or_paid_model_id( $model ) ) return $model === $selected ? $model : '';
    // Legacy callers can supply a Gemini ID. Preserve the chosen OpenRouter model.
    return $selected;
}

function smg_or_saved_key() {
    $stored = get_option( 'smg_openrouter_preview_key', '' );
    if ( ! is_string( $stored ) || ! function_exists( 'smg_is_encrypted_secret' ) || ! smg_is_encrypted_secret( $stored ) ) return '';
    $key = smg_decrypt_secret( $stored );
    return is_string( $key ) && preg_match( '/^sk-or-v1-[A-Za-z0-9_-]{20,180}$/D', $key ) ? $key : '';
}

function smg_active_ai_ready() {
    if ( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ) return SMG_VNext_Client::openrouter_qa_ready() && '' !== smg_or_saved_key();
    return function_exists( 'smg_is_gemini_api_configured' ) && smg_is_gemini_api_configured();
}

/** Bounded, credential-free diagnostics for the administrator. */
function smg_ai_record_transport( $provider, $service, $operation, $model, $used, $id, $status, $code, $started, $attempts = [], $stage = '', $validation_issue = '' ) {
    $validation_issue = is_string( $validation_issue ) && preg_match( '/^[a-z0-9_]{1,100}$/D', $validation_issue ) ? $validation_issue : '';
    $row = [ 'time' => time(), 'provider' => $provider, 'service' => $service, 'operation' => $operation, 'stage' => $stage, 'validation_issue' => $validation_issue, 'requested' => $model, 'used' => $used, 'request_id' => $id, 'http' => (int) $status, 'code' => $code, 'ms' => (int) round( ( microtime( true ) - $started ) * 1000 ), 'attempts' => array_slice( (array) $attempts, 0, 2 ) ];
    $rows = (array) get_option( 'smg_ai_transport_history', [] );
    // Replace the preflight record instead of counting the same request twice.
    $rows = array_values( array_filter( $rows, static function( $previous ) use ( $id ) {
        return ! is_array( $previous ) || '' === $id || ( $previous['request_id'] ?? '' ) !== $id;
    } ) );
    array_unshift( $rows, $row );
    update_option( 'smg_ai_transport_history', array_slice( $rows, 0, 20 ), false );
}

function smg_or_sanitize_model_settings( $input ) {
    $saved = (array) get_option( 'smg_or_model_settings', [] );
    if ( ! is_array( $input ) ) return $saved;
    $allowed_default = smg_or_models( false, false, true );
    $allowed_image   = smg_or_models( true, false, true );
    foreach ( [ 'default', 'assistant', 'image' ] as $field ) {
        $value = $input[ $field ] ?? null;
        if ( 'assistant' === $field && '' === $value ) {
            $saved[ $field ] = '';
        } elseif ( smg_or_selectable_id( $value ) && isset( ( 'image' === $field ? $allowed_image : $allowed_default )[ $value ] ) ) {
            $saved[ $field ] = $value;
        }
    }
    return $saved;
}
