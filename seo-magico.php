<?php
/**
 * Plugin Name:       SEO Magic
 * Plugin URI:        https://seomagic.click/
 * Description:       Free AI-assisted SEO metadata, image alt text, content optimization and bulk workflows for WordPress.
 * Version:           1.9.2
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            CalliopeWP
 * Author URI:        https://seomagic.click/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seo-magico
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! defined( 'SMG_VNEXT_PACKAGE' ) ) { define( 'SMG_VNEXT_PACKAGE', true ); }
if ( ! defined( 'SMG_VNEXT_RELEASE_PACKAGE' ) ) { define( 'SMG_VNEXT_RELEASE_PACKAGE', true ); }
define( 'SMG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SMG_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );

if ( ! defined( 'SMG_PLUGIN_VERSION' ) ) {
	define( 'SMG_PLUGIN_VERSION', '1.9.2' );
}


// =============================================================================
// SEO MAGIC PRO PRIVATE UPDATE BRIDGE
// =============================================================================

/**
 * Give older SEO Magic Pro updater clients the canonical Calliope update
 * endpoint. Existing site-specific constants/filters still take precedence.
 *
 * This lives in Free so installations of Pro 1.4.0-1.4.2 can discover the
 * fixed Pro release after Free is updated through WordPress.org.
 *
 * @param mixed $endpoint Existing endpoint.
 * @return mixed
 */
function smg_pro_update_manifest_bridge( $endpoint ) {
	if ( is_string( $endpoint ) && '' !== trim( $endpoint ) ) {
		return $endpoint;
	}

	return 'https://pluginswordpress.calliope.com.ar/wp-json/calliope-pro-updates/v1/update-info';
}
add_filter( 'smg_pro_update_manifest_url', 'smg_pro_update_manifest_bridge', 5 );

/**
 * Force one fresh WordPress plugin-update check when this bridge first lands.
 * No settings, SEO data or Pro license state are changed.
 */
function smg_maybe_refresh_pro_update_bridge() {
	$bridge_version = '1.8.1';
	if ( $bridge_version === (string) get_option( 'smg_pro_update_bridge_version', '' ) ) {
		return;
	}

	update_option( 'smg_pro_update_bridge_version', $bridge_version, false );
	delete_site_transient( 'update_plugins' );
	delete_site_transient( 'smg_pro_update_manifest_v2' );
}
add_action( 'admin_init', 'smg_maybe_refresh_pro_update_bridge', 1 );

add_action(
	'plugins_loaded',
	static function() {
		load_plugin_textdomain( 'seo-magico', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	},
	1
);

// =============================================================================
// PLUGIN FILE LOADING
// =============================================================================

require_once SMG_PLUGIN_PATH . 'includes/core-functions.php';
require_once SMG_PLUGIN_PATH . 'includes/ai-operations.php';
require_once SMG_PLUGIN_PATH . 'includes/core/openrouter-models.php';
require_once SMG_PLUGIN_PATH . 'includes/vnext/SMG_VNext_Client.php';
require_once SMG_PLUGIN_PATH . 'includes/api-calls.php';
require_once SMG_PLUGIN_PATH . 'includes/assistant-async-jobs.php';
require_once SMG_PLUGIN_PATH . 'includes/admin-pages.php';
require_once SMG_PLUGIN_PATH . 'includes/admin/meta-boxes.php';
require_once SMG_PLUGIN_PATH . 'includes/enqueue.php';

if ( file_exists( SMG_PLUGIN_PATH . 'includes/site-health-helpers.php' ) ) {
	require_once SMG_PLUGIN_PATH . 'includes/site-health-helpers.php';
}

$__smg_el_sync = SMG_PLUGIN_PATH . 'includes/integrations/elementor-sync.php';
if ( file_exists( $__smg_el_sync ) ) {
	require_once $__smg_el_sync;
}

add_action(
	'plugins_loaded',
	function() {
		if ( class_exists( 'WooCommerce' ) ) {
			$file = SMG_PLUGIN_PATH . 'includes/woo-module.php';
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	},
	20
);

require_once SMG_PLUGIN_PATH . 'includes/ajax-handlers.php';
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
	// Only new installations open the guide automatically. Updates/reactivations do not.
	if ( add_option( 'smg_generation_count', 0, '', 'no' ) && false === get_option( 'smg_settings', false ) ) {
		add_option( 'smg_welcome_v1', [ 'status' => 'active', 'step' => 1, 'auto' => true, 'version' => 2 ], '', 'no' );
	}
}

register_deactivation_hook( __FILE__, 'smg_deactivate_plugin' );
function smg_deactivate_plugin() {
	// Deactivation is part of normal update and replacement workflows.
	// Never remove settings or generated metadata here.
	wp_clear_scheduled_hook( 'smg_autopilot_cron_event' );
	wp_clear_scheduled_hook( 'smg_recalculation_cron_hook' );
	wp_clear_scheduled_hook( 'smg_daily_license_check' );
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
// WOOCOMMERCE PRO LOCK UI
// =============================================================================

add_action( 'admin_enqueue_scripts', 'smg_enqueue_pro_lock_assets' );
function smg_enqueue_pro_lock_assets( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen || 'product' !== $screen->post_type ) {
		return;
	}

	if ( function_exists( 'smg_is_pro_active' ) && smg_is_pro_active() ) {
		return;
	}

	$pro_lock_css_path = SMG_PLUGIN_PATH . 'assets/css/modules/_pro-lock.css';
	$pro_lock_js_path  = SMG_PLUGIN_PATH . 'assets/js/pro-lock.js';
	$pro_lock_css_ver  = file_exists( $pro_lock_css_path ) ? filemtime( $pro_lock_css_path ) : SMG_PLUGIN_VERSION;
	$pro_lock_js_ver   = file_exists( $pro_lock_js_path ) ? filemtime( $pro_lock_js_path ) : SMG_PLUGIN_VERSION;

	wp_enqueue_style(
		'smg-pro-lock-style',
		SMG_PLUGIN_URL . 'assets/css/modules/_pro-lock.css',
		[],
		$pro_lock_css_ver
	);

	wp_enqueue_script(
		'smg-pro-lock-script',
		SMG_PLUGIN_URL . 'assets/js/pro-lock.js',
		[],
		$pro_lock_js_ver,
		false
	);

	wp_localize_script(
		'smg-pro-lock-script',
		'smg_lock_vars',
		[
			'alert_message' => __( "This feature is available with an active SEO Magic license.\n\nOpen the SEO Magic website for documentation and license information?", 'seo-magico' ),
			'license_url'   => 'https://seomagic.click/',
		]
	);
}

/**
 * Add "Settings" link to the plugin action links on the plugins page.
 */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'smg_add_settings_link' );

function smg_add_settings_link( $links ) {
	$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=smg-settings' ) ) . '">' . esc_html__( 'Settings', 'seo-magico' ) . '</a>';
	array_unshift( $links, $settings_link );

	return $links;
}
