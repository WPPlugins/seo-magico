<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Load admin interface modules
require_once plugin_dir_path( __FILE__ ) . 'admin/welcome.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/menu.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/page-renderer.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/settings-api.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/openrouter-preview.php';

/**
 * Handlers for actions that are not AJAX or Settings API.
 * These run on admin_init.
 */
add_action('admin_init', 'smg_handle_save_api_key');
function smg_handle_save_api_key() {
    if (
        isset($_POST['option_page']) && $_POST['option_page'] === 'smg_options_group' &&
        isset($_POST['smg_gemini_api_key']) &&
        isset($_POST['action']) && $_POST['action'] === 'update' &&
        isset($_POST['_wpnonce']) && wp_verify_nonce(sanitize_key(wp_unslash($_POST['_wpnonce'])), 'smg_options_group-options')
    ) {
        if (current_user_can('manage_options')) {
            $sanitized_key = is_string( $_POST['smg_gemini_api_key'] ) ? smg_normalize_gemini_access_key( wp_unslash( $_POST['smg_gemini_api_key'] ) ) : null;
            $saved_key     = function_exists( 'smg_get_gemini_api_key' ) ? smg_get_gemini_api_key() : '';

            // The secret field renders blank. Only a newly entered value replaces the saved key.
            if ( '' !== $sanitized_key ) {
                // Same transactional candidate check as Welcome; keep a working key on rejection.
                $result = smg_welcome_connect( $sanitized_key );
                if ( ! in_array( $result, [ 'connected', 'connected_local' ], true ) ) {
                    $messages = smg_welcome_connection_messages();
                    add_settings_error( 'smg_gemini_api_key', 'smg_gemini_api_key_check_failed', $messages[$result], 'error' );
                }
            } elseif ( '' === $saved_key && function_exists( 'smg_validate_and_store_gemini_api_key' ) ) {
                smg_validate_and_store_gemini_api_key( '' );
            }

            if ( isset( $_POST['smg_inline_gemini_setup'] ) ) {
                wp_safe_redirect( admin_url( 'admin.php?page=smg-settings&settings-updated=true' ) );
                exit;
            }
        }
    }
}

add_action('admin_init', 'smg_check_for_force_reset');
function smg_check_for_force_reset() {
    if (
        isset($_GET['smg_force_reset'], $_GET['smg_reset_nonce']) &&
        $_GET['smg_force_reset'] === 'true' &&
        current_user_can('manage_options') &&
        wp_verify_nonce( sanitize_key( wp_unslash( $_GET['smg_reset_nonce'] ) ), 'smg_force_reset_action' )
    ) {
        delete_option('smg_recalc_posts_queue');
        delete_option('smg_recalc_archives_queue');
        delete_option('smg_recalc_images_queue');
        delete_option('smg_recalc_progress');
        
        wp_clear_scheduled_hook('smg_recalculation_cron_hook');
        
        wp_safe_redirect(admin_url('admin.php?page=seo-magico&smg_reset_success=true'));
        exit;
    }
}

add_action('admin_init', 'smg_handle_settings_import');
function smg_handle_settings_import() {
    if ( ! isset( $_POST['smg_import_submit'] ) ) {
        return;
    }

    if (
        ! isset( $_POST['smg_import_nonce'] ) ||
        ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['smg_import_nonce'] ) ), 'smg_import_action' ) ||
        ! current_user_can( 'manage_options' )
    ) {
        return;
    }

    if ( ! isset( $_FILES['smg_import_file'] ) || empty( $_FILES['smg_import_file']['tmp_name'] ) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=smg-settings&smg_import_error=1' ) );
        exit;
    }

    if ( ! isset($_FILES['smg_import_file']['name']) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=smg-settings&smg_import_error=2' ) );
        exit;
    }
    if ( ! empty( $_FILES['smg_import_file']['size'] ) && (int) $_FILES['smg_import_file']['size'] > 1024 * 1024 ) {
        wp_safe_redirect( admin_url( 'admin.php?page=smg-settings&smg_import_error=2' ) );
        exit;
    }
    $file_type = wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES['smg_import_file']['name'] ) ) );
    if ( !isset($file_type['ext']) || $file_type['ext'] !== 'json' ) {
        wp_safe_redirect( admin_url( 'admin.php?page=smg-settings&smg_import_error=2' ) );
        exit;
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $file_contents = file_get_contents( $_FILES['smg_import_file']['tmp_name'] );
    if (false === $file_contents) {
        wp_safe_redirect( admin_url( 'admin.php?page=smg-settings&smg_import_error=3' ) );
        exit;
    }

    $settings = json_decode( $file_contents, true );

    if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $settings ) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=smg-settings&smg_import_error=3' ) );
        exit;
    }

    if ( isset( $settings['smg_settings'] ) ) {
        // Assumes smg_sanitize_options() is defined (e.g., in settings-api.php)
        // and correctly sanitizes the entire options array.
        $sanitized_settings = smg_sanitize_options( $settings['smg_settings'] );
        update_option( 'smg_settings', $sanitized_settings );
    }

    if ( isset( $settings['smg_gemini_api_key'] ) ) {
        $sanitized_key = sanitize_text_field( $settings['smg_gemini_api_key'] );
        $storage_result = function_exists( 'smg_store_gemini_api_key' ) ? smg_store_gemini_api_key( $sanitized_key ) : new WP_Error( 'smg_secure_storage_unavailable', __( 'Secure Gemini API key storage is unavailable.', 'seo-magico' ) );
        if ( is_wp_error( $storage_result ) ) {
            wp_safe_redirect( admin_url( 'admin.php?page=smg-settings&smg_import_error=4' ) );
            exit;
        } elseif ( function_exists( 'smg_validate_and_store_gemini_api_key' ) ) {
            smg_validate_and_store_gemini_api_key( $sanitized_key );
        }
    } elseif ( function_exists( 'smg_validate_and_store_gemini_api_key' ) ) {
        smg_validate_and_store_gemini_api_key( '' );
    }

    wp_safe_redirect( admin_url( 'admin.php?page=smg-settings&smg_import_success=1' ) );
    exit;
}
