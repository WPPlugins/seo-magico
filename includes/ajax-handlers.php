<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Increments the global generation counter.
 * This helper function remains here as it's used by multiple handlers.
 */
function smg_increment_generation_count() {
	$count = get_option( 'smg_generation_count', 0 );
	$count++;
	update_option( 'smg_generation_count', $count );
}

// =============================================================================
// AJAX HANDLERS - FILE LOADING
// =============================================================================

$ajax_handlers_path = SMG_PLUGIN_PATH . 'includes/ajax/';

$handler_files = [
	'class-smg-ajax-dashboard-handler.php',
	'class-smg-ajax-posts-handler.php',
	'class-smg-ajax-media-handler.php',
	'class-smg-ajax-assistant-handler.php',
	'class-smg-ajax-linking-handler.php',
	'class-smg-google-auth-handler.php',
	'class-smg-ajax-settings-handler.php',
	'class-smg-ajax-feedback-handler.php',
	'class-smg-ajax-site-health-handler.php',
];

foreach ( $handler_files as $file ) {
	$path = $ajax_handlers_path . $file;
	if ( file_exists( $path ) ) {
		require_once $path;
	} elseif ( function_exists( 'smg_log_to_file' ) ) {
		smg_log_to_file( "CRITICAL ERROR: AJAX Handler file not found and is required: {$path}" );
	}
}

// =============================================================================
// AJAX HANDLER - FOOTER REVIEW BANNER
// =============================================================================

// The footer dismissal AJAX logic lives in class-smg-ajax-settings-handler.php.
