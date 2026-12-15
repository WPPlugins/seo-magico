<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Handles miscellaneous AJAX requests for settings, notices, and API connections.
 */
class SMG_Ajax_Settings_Handler {

    public function __construct() {
        add_action('wp_ajax_smg_test_api_connection', [ $this, 'test_api_connection' ]);
        add_action('wp_ajax_smg_dismiss_initial_scan', [ $this, 'dismiss_initial_scan' ]);
        add_action('wp_ajax_smg_export_settings', [ $this, 'export_settings' ]);
        add_action('wp_ajax_smg_save_theme', [ $this, 'save_theme_preference' ]);
        add_action('wp_ajax_smg_dismiss_review_notice', [ $this, 'dismiss_review_notice' ]);
        
        // FIX: Moved the footer stars action inside the class constructor
        add_action('wp_ajax_smg_dismiss_footer_stars', [ $this, 'dismiss_footer_stars' ]);
    }

    /**
     * AJAX handler to test the Gemini API connection.
     */
    public function test_api_connection() {
        check_ajax_referer('smg_main_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'You do not have permission to perform this action.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
        }

        $api_key = isset( $_POST['api_key'] ) ? ( is_string( $_POST['api_key'] ) ? smg_normalize_gemini_access_key( wp_unslash( $_POST['api_key'] ) ) : null ) : '';
        if ( null === $api_key ) {
            smg_send_ajax_error( new WP_Error( 'invalid_api_key_format', __( 'Copy a complete Gemini API key from Google AI Studio.', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] ) );
            return;
        }
        if ( '' === $api_key && function_exists( 'smg_get_gemini_api_key' ) ) {
            $api_key = smg_get_gemini_api_key();
        }

        if ( '' === trim( (string) $api_key ) ) {
            smg_send_ajax_error(
                new WP_Error(
                    'api_key_missing',
                    __( 'Paste a Gemini API key before testing access.', 'seo-magico' ),
                    [ 'status' => 400, 'retryable' => false ]
                )
            );
        }

        if ( function_exists( 'smg_validate_and_store_gemini_api_key' ) ) {
            $validation_state = smg_validate_and_store_gemini_api_key( $api_key );

            if ( isset( $validation_state['status'] ) && 'valid' === $validation_state['status'] ) {
                wp_send_json_success(
                    [
                        'status'  => 'success',
                        'message' => $validation_state['message'] ?? __( 'Connection with the Gemini API was successful.', 'seo-magico' ),
                    ]
                );
            }

            $validation_status = isset( $validation_state['status'] ) ? sanitize_key( (string) $validation_state['status'] ) : 'unverified';
            $error_code       = ! empty( $validation_state['error_code'] ) ? sanitize_key( (string) $validation_state['error_code'] ) : ( 'invalid' === $validation_status ? 'gemini_key_invalid' : 'provider_unavailable' );
            $http_status      = ! empty( $validation_state['http_status'] ) ? intval( $validation_state['http_status'] ) : ( 'invalid' === $validation_status ? 400 : 503 );
            $error_data       = [
                'status'     => $http_status,
                'retryable'  => isset( $validation_state['retryable'] ) ? (bool) $validation_state['retryable'] : 'invalid' !== $validation_status,
            ];
            if ( ! empty( $validation_state['retry_after'] ) ) {
                $error_data['retry_after'] = absint( $validation_state['retry_after'] );
            }
            smg_send_ajax_error(
                new WP_Error(
                    $error_code,
                    $validation_state['message'] ?? __( 'We could not validate this Gemini API key.', 'seo-magico' ),
                    $error_data
                )
            );
        }

        $result = smg_test_gemini_api($api_key);

        if (is_wp_error($result)) {
            smg_send_ajax_error( $result );
        } else {
            wp_send_json_success($result);
        }
    }
    

    /**
     * AJAX handler to dismiss the initial scan notice.
     */
    public function dismiss_initial_scan() {
        check_ajax_referer('smg_main_nonce', 'nonce');
        if (current_user_can('manage_options')) {
            delete_option('smg_needs_initial_scan');
        }
        wp_send_json_success();
    }

    /**
     * AJAX handler to export plugin settings.
     */
    public function export_settings() {
        if ( ! isset($_GET['_wpnonce']) || ! wp_verify_nonce( sanitize_key($_GET['_wpnonce']), 'smg_export_nonce' ) ) {
            wp_die( esc_html__('Security check failed.', 'seo-magico') );
        }
        if ( ! current_user_can('manage_options') ) {
            wp_die( esc_html__('You do not have permission to export settings.', 'seo-magico') );
        }

        $include_secrets = isset( $_GET['include_secrets'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['include_secrets'] ) );
        $plugin_settings = get_option('smg_settings', []);

        if ( is_array( $plugin_settings ) ) {
            // The Gemini key is exported only through the explicit top-level
            // include_secrets flow below, never from a legacy nested copy.
            unset( $plugin_settings['smg_gemini_api_key'] );

            if ( ! $include_secrets ) {
                foreach ( [ 'google_search_api_key', 'google_oauth_client_secret' ] as $secret_field ) {
                    unset( $plugin_settings[ $secret_field ] );
                }
            }
        }

        $settings = [
            'smg_settings' => $plugin_settings,
        ];

        if ( $include_secrets ) {
            $settings['smg_gemini_api_key'] = function_exists( 'smg_get_gemini_api_key' ) ? smg_get_gemini_api_key() : '';
        }

        $filename = 'seo-magic-settings-' . gmdate('Y-m-d') . '.json';

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        echo wp_json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * AJAX handler to save the user's preferred admin theme (light/dark).
     */
    public function save_theme_preference() {
        check_ajax_referer('smg_main_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error();
        }
        
        $theme = isset($_POST['theme']) ? sanitize_key(wp_unslash($_POST['theme'])) : 'light';
        if (!in_array($theme, ['light', 'dark'])) {
            $theme = 'light';
        }

        update_user_meta(get_current_user_id(), 'smg_admin_theme', $theme);
        wp_send_json_success();
    }

    /**
     * AJAX handler to dismiss the review notice.
     */
    public function dismiss_review_notice() {
        check_ajax_referer('smg_dismiss_notice_nonce', 'nonce');
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error();
        }

        $action = isset($_POST['dismiss_action']) ? sanitize_key($_POST['dismiss_action']) : 'dismiss';
        $user_id = get_current_user_id();

        if ( 'later' === $action ) {
            $future_timestamp = time() + ( 30 * DAY_IN_SECONDS );
            update_user_meta( $user_id, '_smg_review_notice_dismissed', $future_timestamp );
        } elseif ( in_array( $action, [ 'done', 'review' ], true ) ) {
            if ( ! function_exists( 'smg_mark_review_notice_completed' ) || ! smg_mark_review_notice_completed( $user_id ) ) {
                wp_send_json_error( [ 'message' => __( 'SEO Magic could not save your review preference.', 'seo-magico' ) ], 500 );
            }
        } else {
            update_user_meta( $user_id, '_smg_review_notice_dismissed', '1' );
        }

        wp_send_json_success();
    }
    
    /**
     * FIX: AJAX handler for dismissing the footer review banner.
     * Moved from an anonymous function to a class method.
     */
    public function dismiss_footer_stars() {
        // Uses the same nonce as the main review notice for efficiency
        check_ajax_referer('smg_dismiss_notice_nonce', 'nonce');
        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error();
        }
        update_user_meta(get_current_user_id(), '_smg_footer_stars_dismissed', '1');
        wp_send_json_success();
    }
}

// The anonymous function action hook has been removed from here.

new SMG_Ajax_Settings_Handler();
