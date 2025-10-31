<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! defined( 'WPINC' ) ) {
    die;
}

// Carga los módulos de la interfaz de administración
require_once plugin_dir_path( __FILE__ ) . 'admin/menu.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/page-renderer.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/settings-api.php';

/**
 * Manejadores de acciones que no son AJAX ni de la API de Ajustes.
 * Se ejecutan en admin_init.
 */
add_action('admin_init', 'seom_handle_save_api_key');
function seom_handle_save_api_key() {
    if (
        isset($_POST['option_page']) && $_POST['option_page'] === 'seom_options_group' &&
        isset($_POST['seom_gemini_api_key']) &&
        isset($_POST['action']) && $_POST['action'] === 'update' &&
        isset($_POST['_wpnonce']) && wp_verify_nonce(sanitize_key(wp_unslash($_POST['_wpnonce'])), 'seom_options_group-options')
    ) {
        if (current_user_can('manage_options')) {
            $sanitized_key = sanitize_text_field(wp_unslash($_POST['seom_gemini_api_key']));
            update_option('seom_gemini_api_key', $sanitized_key, 'no');
        }
    }
}

add_action('admin_init', 'seom_check_for_force_reset');
function seom_check_for_force_reset() {
    if (
        isset($_GET['seom_force_reset'], $_GET['seom_reset_nonce']) &&
        $_GET['seom_force_reset'] === 'true' &&
        current_user_can('manage_options') &&
        wp_verify_nonce( sanitize_key( wp_unslash( $_GET['seom_reset_nonce'] ) ), 'seom_force_reset_action' )
    ) {
        delete_option('seom_recalc_posts_queue');
        delete_option('seom_recalc_images_queue');
        delete_option('seom_recalc_progress');
        
        wp_clear_scheduled_hook('seom_recalculation_cron_hook');
        
        wp_safe_redirect(admin_url('admin.php?page=seo-magic&seom_reset_success=true'));
        exit;
    }
}

add_action('admin_init', 'seom_handle_settings_import');
function seom_handle_settings_import() {
    if ( ! isset( $_POST['seom_import_submit'] ) ) {
        return;
    }

    if (
        ! isset( $_POST['seom_import_nonce'] ) ||
        ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['seom_import_nonce'] ) ), 'seom_import_action' ) ||
        ! current_user_can( 'manage_options' )
    ) {
        return;
    }

    if ( ! isset( $_FILES['seom_import_file'] ) || empty( $_FILES['seom_import_file']['tmp_name'] ) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=seom-settings&seom_import_error=1' ) );
        exit;
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $file_contents = file_get_contents( $_FILES['seom_import_file']['tmp_name'] );
    if (false === $file_contents) {
        wp_safe_redirect( admin_url( 'admin.php?page=seom-settings&seom_import_error=3' ) );
        exit;
    }
    
    if ( ! isset($_FILES['seom_import_file']['name']) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=seom-settings&seom_import_error=2' ) );
        exit;
    }
    $file_type = wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES['seom_import_file']['name'] ) ) );
    if ( !isset($file_type['ext']) || $file_type['ext'] !== 'json' ) {
        wp_safe_redirect( admin_url( 'admin.php?page=seom-settings&seom_import_error=2' ) );
        exit;
    }

    $settings = json_decode( $file_contents, true );

    if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $settings ) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=seom-settings&seom_import_error=3' ) );
        exit;
    }

    if ( isset( $settings['seom_settings'] ) ) {
        $sanitized_settings = seom_sanitize_options( $settings['seom_settings'] );
        update_option( 'seom_settings', $sanitized_settings );
    }

    if ( isset( $settings['seom_gemini_api_key'] ) ) {
        update_option( 'seom_gemini_api_key', sanitize_text_field( $settings['seom_gemini_api_key'] ) );
    }

    wp_safe_redirect( admin_url( 'admin.php?page=seom-settings&seom_import_success=1' ) );
    exit;
}