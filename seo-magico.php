<?php
/**
 * Plugin Name:       SEO Magic
 * Plugin URI:        https://seomagic.click/documentation/
 * Description:       Generate SEO metadata using the Gemini API through an advanced management interface.
 * Version:           1.0.4
 * Author:            Maira Foresto
 * Author URI:        https://seomagic.click/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seo-magico
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'SMG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SMG_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );

// =============================================================================
// PLUGIN FILE LOADING
// =============================================================================

// 1. Load core functions
require_once SMG_PLUGIN_PATH . 'includes/core-functions.php';

// 2. Load License Handler
require_once SMG_PLUGIN_PATH . 'includes/license-handler.php';

// 3. Load API calls
require_once SMG_PLUGIN_PATH . 'includes/api-calls.php';

// 4. Load admin files
require_once SMG_PLUGIN_PATH . 'includes/admin-pages.php';
require_once SMG_PLUGIN_PATH . 'includes/admin/meta-boxes.php';
require_once SMG_PLUGIN_PATH . 'includes/enqueue.php';

// 5. Load Helpers (Optional modules)
if ( file_exists( SMG_PLUGIN_PATH . 'includes/site-health-helpers.php' ) ) {
	require_once SMG_PLUGIN_PATH . 'includes/site-health-helpers.php';
}

// 6. Load Elementor sync
$__smg_el_sync = SMG_PLUGIN_PATH . 'includes/integrations/elementor-sync.php';
if ( file_exists( $__smg_el_sync ) ) {
	require_once $__smg_el_sync;
}

// 7. Load Woo module (Conditional Logic)
add_action( 'plugins_loaded', function () {
	if ( class_exists( 'WooCommerce' ) ) {
		$file = SMG_PLUGIN_PATH . 'includes/woo-module.php';
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
}, 20 );

// 8. Load AJAX handlers
require_once SMG_PLUGIN_PATH . 'includes/ajax-handlers.php';

// 9. Load Autopilot & Notices
require_once SMG_PLUGIN_PATH . 'includes/autopilot.php';
require_once SMG_PLUGIN_PATH . 'includes/admin-notices.php';
require_once SMG_PLUGIN_PATH . 'includes/dashboard-widgets.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once SMG_PLUGIN_PATH . 'includes/cli-commands.php';
}

// =============================================================================
// ACTIVATION / DEACTIVATION
// =============================================================================

register_activation_hook( __FILE__, 'smg_activate_plugin' );
function smg_activate_plugin() {
	smg_schedule_cron_event();
	add_option( 'smg_needs_initial_scan', 'true', '', 'no' );
	add_option( 'smg_generation_count', 0, '', 'no' );
}

register_deactivation_hook( __FILE__, 'smg_deactivate_plugin' );
function smg_deactivate_plugin() {
	wp_clear_scheduled_hook( 'smg_autopilot_cron_event' );
	wp_clear_scheduled_hook( 'smg_recalculation_cron_hook' );
	wp_clear_scheduled_hook( 'smg_daily_license_check' );

	$options = get_option( 'smg_settings' );
	if ( isset( $options['delete_on_deactivation'] ) && 'on' === $options['delete_on_deactivation'] ) {
		$options_to_delete = [
			'smg_settings',
			'smg_gemini_api_key',
			'smg_recalc_posts_queue',
			'smg_recalc_images_queue',
			'smg_recalc_progress',
			'smg_needs_initial_scan',
			'smg_generation_log',
			'smg_generation_count',
			'smg_google_oauth_tokens',
			'smg_license_key',
			'smg_license_status',
			'smg_license_error_message',
		];
		foreach ( $options_to_delete as $option_name ) {
			delete_option( $option_name );
		}

		$transients_to_delete = [
			'smg_api_errors',
			'smg_flash_requests_today',
			'smg_pro_requests_today',
			'smg_gemini_rpm_count',
		];
		foreach ( $transients_to_delete as $transient_name ) {
			delete_transient( $transient_name );
		}
	}
}

// =============================================================================
// CRON & INIT
// =============================================================================

add_action( 'update_option_smg_settings', 'smg_reschedule_cron_on_settings_update', 10, 2 );
function smg_reschedule_cron_on_settings_update( $old_value, $new_value ) {
	$old_freq = $old_value['autopilot_frequency'] ?? 'hourly';
	$new_freq = $new_value['autopilot_frequency'] ?? 'hourly';
	if ( $old_freq !== $new_freq || ! wp_next_scheduled( 'smg_autopilot_cron_event' ) ) {
		smg_schedule_cron_event();
	}
}

function smg_schedule_cron_event() {
	wp_clear_scheduled_hook( 'smg_autopilot_cron_event' );
	$options             = get_option( 'smg_settings', [] );
	$frequency           = $options['autopilot_frequency'] ?? 'hourly';
	$allowed_frequencies = [ 'hourly', 'twicedaily', 'daily' ];
	if ( ! in_array( $frequency, $allowed_frequencies, true ) ) {
		$frequency = 'hourly';
	}

	if ( ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'] ) {
		if ( ! wp_next_scheduled( 'smg_autopilot_cron_event' ) ) {
			wp_schedule_event( time(), $frequency, 'smg_autopilot_cron_event' );
		}
	}
}

// =============================================================================
// WOOCOMMERCE HANDLERS & PRO LOCK SYSTEM
// =============================================================================

add_action( 'admin_init', function () {
	if ( ! is_admin() ) {
		return;
	}
	if ( ! function_exists( 'wc_get_product' ) ) {
		return;
	}

	$path = trailingslashit( SMG_PLUGIN_PATH ) . 'includes/woo/class-smg-ajax-woo-handler.php';
	if ( file_exists( $path ) ) {
		require_once $path;
		if ( class_exists( 'SMG_Ajax_Woo_Handler' ) ) {
			if ( ! defined( 'SMG_WOO_HANDLER_LOADED' ) ) {
				define( 'SMG_WOO_HANDLER_LOADED', true );
				new SMG_Ajax_Woo_Handler();
			}
		}
	}
} );

add_action( 'admin_enqueue_scripts', 'smg_enqueue_pro_lock_assets' );
function smg_enqueue_pro_lock_assets( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen || 'product' !== $screen->post_type ) {
		return;
	}

	if ( function_exists( 'smg_is_pro_active' ) && smg_is_pro_active() ) {
		return;
	}

	wp_enqueue_style(
		'smg-pro-lock-style',
		SMG_PLUGIN_URL . 'assets/css/modules/_pro-lock.css',
		[],
		'1.0.2'
	);

	wp_enqueue_script(
		'smg-pro-lock-script',
		SMG_PLUGIN_URL . 'assets/js/pro-lock.js',
		[],
		'1.0.2',
		false
	);

	wp_localize_script( 'smg-pro-lock-script', 'smg_lock_vars', [
		'alert_message' => "This is a PRO feature.\n\nGet SEO Magic PRO to unlock unlimited AI content generation for WooCommerce.\n\nWould you like to activate your license now?",
		'license_url'   => admin_url( 'admin.php?page=smg-license' ),
	] );
}
/**
 * Add "Settings" link to the plugin action links on the plugins page.
 */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'smg_add_settings_link' );

function smg_add_settings_link( $links ) {
	$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=smg-settings' ) ) . '">' . esc_html__( 'Settings', 'seo-magico' ) . '</a>';
	
	// Add it to the beginning of the links array
	array_unshift( $links, $settings_link );
	
	return $links;
}