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
// This file now loads all specialized handler classes.

$ajax_handlers_path = SMG_PLUGIN_PATH . 'includes/ajax/';

$handler_files = [
    'class-smg-ajax-dashboard-handler.php',
    'class-smg-ajax-posts-handler.php',
    'class-smg-ajax-media-handler.php',
    'class-smg-ajax-assistant-handler.php',
    'class-smg-ajax-linking-handler.php',
    'class-smg-google-auth-handler.php',
    'class-smg-ajax-settings-handler.php',
    'class-smg-ajax-site-health-handler.php',
];


// 1. Load all handler files
foreach ($handler_files as $file) {
    $path = $ajax_handlers_path . $file;
    if ( file_exists( $path ) ) {
        require_once $path;
    } else {
        // Log a critical error if a handler is missing to make debugging easier.
        if (function_exists('smg_log_to_file')) {
            smg_log_to_file("CRITICAL ERROR: AJAX Handler file not found and is required: {$path}");
        }
    }
} // <-- End of foreach loop

// 2. Instantiate handlers that need to be booted.
// (LOGIC FIX: Moved from *inside* the loop to *after* the loop to prevent multiple instantiations)
if ( class_exists('SMG_Ajax_Linking_Handler') ) {
    new SMG_Ajax_Linking_Handler();
}

// Note: If other handlers also need to be instantiated (e.g., new SMG_Ajax_Dashboard_Handler()),
// they should be added here as well, *after* the loop.


// =============================================================================
// AJAX HANDLER - FOOTER REVIEW BANNER (AÑADIDO)
// =============================================================================

// (El código duplicado de smg_ajax_dismiss_footer_stars se eliminó de aquí)
// (La lógica correcta está ahora en class-smg-ajax-settings-handler.php)