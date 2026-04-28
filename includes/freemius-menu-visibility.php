<?php
/**
 * Freemius menu visibility rules.
 *
 * Goal:
 * 1) If ANY PRO license is active (Freemius or legacy), hide "Upgrade" (Freemius pricing).
 * 2) If legacy PRO is active, hide "Account" (Freemius account) to avoid redundancy.
 * 3) If Freemius PRO is active, hide legacy "License" page (handled in license-handler.php).
 * 4) If no license is active, show "Upgrade" and "License".
 *
 * @package SEO_Magic
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The Freemius SDK is initialized very early in the main plugin file.
// If we load this file after that, the action may have already fired.
if ( did_action( 'sm_fs_loaded' ) ) {
	smg_register_freemius_menu_visibility_filters();
} else {
	add_action( 'sm_fs_loaded', 'smg_register_freemius_menu_visibility_filters' );
}

/**
 * Register Freemius filters for menu visibility.
 */
function smg_register_freemius_menu_visibility_filters() {
	if ( ! function_exists( 'sm_fs' ) ) {
		return;
	}

	// Hide/show the pricing page ("Upgrade") dynamically.
	sm_fs()->add_filter( 'is_pricing_page_visible', 'smg_fs_is_pricing_page_visible' );

	// Hide/show specific submenu items dynamically (e.g. "account").
	sm_fs()->add_filter( 'is_submenu_visible', 'smg_fs_is_submenu_visible', 10, 2 );
}

/**
 * Controls Freemius pricing page visibility.
 *
 * @param bool $visible Default visibility.
 * @return bool
 */
function smg_fs_is_pricing_page_visible( $visible ) {
	// If ANY license is active (legacy or Freemius), hide Upgrade.
	if ( function_exists( 'smg_is_pro_active' ) && smg_is_pro_active() ) {
		return false;
	}

	return (bool) $visible;
}

/**
 * Controls Freemius submenu items visibility.
 *
 * @param bool   $visible Default visibility.
 * @param string $id      Submenu ID (e.g. account, pricing, support).
 * @return bool
 */
function smg_fs_is_submenu_visible( $visible, $id ) {
	// Safety: hide pricing submenu if any license active.
	if ( 'pricing' === $id && function_exists( 'smg_is_pro_active' ) && smg_is_pro_active() ) {
		return false;
	}

	if ( 'account' === $id ) {
		// Show Account only when PRO is active via Freemius.
		// This avoids showing redundant menu items for:
		// - legacy license customers
		// - free users (they should use Upgrade)
		if ( function_exists( 'smg_is_pro_active_via_freemius' ) ) {
			return (bool) smg_is_pro_active_via_freemius();
		}
		return false;
	}

	return (bool) $visible;
}
