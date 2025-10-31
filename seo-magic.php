<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

 * Plugin Name:       SEO Magic
 * Plugin URI:        https://calliope.com.ar/seo-magic-user-admin-guide/
 * Description:       Generate SEO metadata using the Gemini API through an advanced management interface.
 * Version:           1.0.1
 * Author:            Maira Foresto
 * Author URI:        https://calliope.com.ar/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seo-magico
 * Domain Path:       /languages
 */
add_action( 'plugins_loaded', function () {
    load_plugin_textdomain( 'seo-magico', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

if ( ! defined( 'WPINC' ) ) {
    die;
}

/**
 * Define the base URL constant of the plugin for easier and more robust access.
 */
define( 'SEOM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SEOM_DOCS_URL', 'https://calliope.com.ar/seo-magic-user-admin-guide/' );


// =============================================================================
// PLUGIN FILE LOADING
// =============================================================================

require_once plugin_dir_path( __FILE__ ) . 'includes/core-functions.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin-pages.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/enqueue.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/ajax-handlers.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/api-calls.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/autopilot.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin-notices.php'; // <-- ADD THIS LINE

/**
 * Load WP-CLI commands only if running in that environment.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    require_once plugin_dir_path( __FILE__ ) . 'includes/cli-commands.php';
}


// =============================================================================
// ACTIVATION AND DEACTIVATION HOOKS
// =============================================================================

/**
 * Actions upon plugin activation.
 */
function seom_activate_plugin() {
    seom_schedule_cron_event();
    add_option('seom_needs_initial_scan', 'true', '', 'no');
    // Add an option to store the generation count
    add_option('seom_generation_count', 0, '', 'no');
}
register_activation_hook( __FILE__, 'seom_activate_plugin' );

/**
 * Unschedules events and optionally deletes data when the plugin is deactivated.
 */
function seom_deactivate_plugin() {
    // Always clear scheduled tasks upon deactivation.
    wp_clear_scheduled_hook( 'seom_autopilot_cron_event' );
    wp_clear_scheduled_hook( 'seom_recalculation_cron_hook' );

    // Check if the user has opted to delete all data.
    $options = get_option('seom_settings');
    if ( !empty($options['delete_on_deactivation']) && $options['delete_on_deactivation'] === 'on' ) {
        
        $options_to_delete = [
            'seom_settings',
            'seom_gemini_api_key',
            'seom_recalc_posts_queue',
            'seom_recalc_images_queue',
            'seom_recalc_progress',
            'seom_needs_initial_scan',
            'seom_generation_log',
            'seom_generation_count'
        ];
        foreach ($options_to_delete as $option_name) {
            delete_option($option_name);
        }

        $transients_to_delete = [
            'seom_api_errors',
            'seom_flash_requests_today',
            'seom_pro_requests_today',
            'seom_gemini_rpm_count'
        ];
        foreach ($transients_to_delete as $transient_name) {
            delete_transient($transient_name);
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query is necessary for this cleanup operation.
        $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_seom_coverage_score'");

        // Also delete user meta related to the notice
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query is necessary for this cleanup operation.
        $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key = '_seom_review_notice_dismissed'");
    }
}
register_deactivation_hook( __FILE__, 'seom_deactivate_plugin' );

// =============================================================================
// CRON MANAGEMENT
// =============================================================================

add_action('update_option_seom_settings', 'seom_reschedule_cron_on_settings_update', 10, 2);
function seom_reschedule_cron_on_settings_update($old_value, $new_value) {
    $old_freq = $old_value['autopilot_frequency'] ?? 'hourly';
    $new_freq = $new_value['autopilot_frequency'] ?? 'hourly';

    if ($old_freq !== $new_freq || !wp_next_scheduled('seom_autopilot_cron_event')) {
        seom_schedule_cron_event();
    }
}

function seom_schedule_cron_event() {
    wp_clear_scheduled_hook('seom_autopilot_cron_event');

    $options = get_option('seom_settings', []);
    $frequency = $options['autopilot_frequency'] ?? 'hourly';
    
    $allowed_frequencies = ['hourly', 'twicedaily', 'daily'];
    if (!in_array($frequency, $allowed_frequencies)) {
        $frequency = 'hourly';
    }

    if (!wp_next_scheduled('seom_autopilot_cron_event')) {
        wp_schedule_event(time(), $frequency, 'seom_autopilot_cron_event');
    }
}

add_filter('cron_schedules', 'seom_add_one_minute_cron_interval');
function seom_add_one_minute_cron_interval($schedules) {
    $schedules['seom_one_minute'] = [
        'interval' => 60,
        'display'  => esc_html__('Every Minute (SEO Magic)', 'seo-magico'),
    ];
    return $schedules;
}

