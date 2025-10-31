<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! defined( 'WPINC' ) ) { die; }

// =============================================================================
// ENQUEUE SECTION (SCRIPTS AND STYLES)
// =============================================================================

add_action('admin_enqueue_scripts', 'seom_enqueue_main_ui_scripts');
function seom_enqueue_main_ui_scripts($hook) {
    // Get information about the current WordPress screen.
    $screen = get_current_screen();

    // --- FINAL FIX ---
    // This is the definitive check. We now look for ANY of our plugin's unique slugs
    // within the screen ID. This is robust against translation issues with the parent slug.
    if ( ! $screen ) {
        return;
    }
    $plugin_slugs = ['seo-magico', 'seom-posts', 'seom-media', 'seom-settings'];
    $is_plugin_page = false;
    foreach ($plugin_slugs as $slug) {
        if (strpos($screen->id, $slug) !== false) {
            $is_plugin_page = true;
            break;
        }
    }
    if ( ! $is_plugin_page ) {
        return;
    }
    // --- END OF FIX ---

    wp_enqueue_script('jquery-ui-sortable');

    $main_plugin_file_path = dirname( __DIR__ ) . '/seo-magic.php';

    // 1. ENQUEUE CSS
    $css_file_path = plugin_dir_path($main_plugin_file_path) . 'assets/css/admin-main.css';
    if (file_exists($css_file_path)) {
        $css_version = filemtime($css_file_path);
        wp_enqueue_style('seom-admin-main-css', SEOM_PLUGIN_URL . 'assets/css/admin-main.css', [], $css_version);
    }

    // 2. ENQUEUE JAVASCRIPT MODULES
    $js_modules_path = plugin_dir_path($main_plugin_file_path) . 'assets/js/modules/';
    $modules = [
        'ui-helpers'         => 'ui-helpers.js',
        'request-queue'      => 'request-queue.js',
        'modal'              => 'modal.js',
        'posts-table'        => 'posts-table.js',
        'media-table'        => 'media-table.js',
        'dashboard-settings' => 'dashboard-settings.js'
    ];

    // Base dependencies for the first script
    $base_dependencies = ['jquery', 'jquery-ui-sortable', 'wp-util'];
    $ui_helpers_handle = 'seom-module-ui-helpers';

    // First, enqueue ui-helpers because it contains the localized data.
    $ui_helpers_path = $js_modules_path . 'ui-helpers.js';
    if (file_exists($ui_helpers_path)) {
        $version = filemtime($ui_helpers_path);
        wp_enqueue_script($ui_helpers_handle, SEOM_PLUGIN_URL . 'assets/js/modules/ui-helpers.js', $base_dependencies, $version, true);
    }

    // Now, all other modules will explicitly depend on ui-helpers.
    $module_dependencies = [$ui_helpers_handle];
    $all_module_handles = [$ui_helpers_handle];

    foreach ($modules as $handle => $file) {
        if ($handle === 'ui-helpers') {
            continue; // Already enqueued.
        }
        $file_path = $js_modules_path . $file;
        if (file_exists($file_path)) {
            $version = filemtime($file_path);
            $script_handle = 'seom-module-' . $handle;
            wp_enqueue_script($script_handle, SEOM_PLUGIN_URL . 'assets/js/modules/' . $file, $module_dependencies, $version, true);
            $all_module_handles[] = $script_handle; // Add the handle to the list for the main script.
        }
    }

    // 3. ENQUEUE THE MAIN INITIALIZER (admin-main.js)
    $main_js_path = plugin_dir_path($main_plugin_file_path) . 'assets/js/admin-main.js';
    if(file_exists($main_js_path)) {
        $version = filemtime($main_js_path);
        // The main script now depends on ALL modules.
        wp_enqueue_script('seom-main-init', SEOM_PLUGIN_URL . 'assets/js/admin-main.js', $all_module_handles, $version, true);
    }

    // 4. LOCALIZE AJAX DATA AND I18N STRINGS
    $options = get_option('seom_settings', []);
    $flash_usage = get_transient('seom_flash_requests_today') ?: 0;
    $pro_usage = get_transient('seom_pro_requests_today') ?: 0;
    $quota_data = [
        'flash' => ['usage' => intval($flash_usage), 'limit' => 200],
        'pro' => ['usage' => intval($pro_usage), 'limit' => 50]
    ];
    $needs_scan = get_option('seom_needs_initial_scan') === 'true';
    $post_types = get_post_types(['public' => true], 'objects');
    $post_type_options = [];
    foreach ($post_types as $pt) {
        if ($pt->name !== 'attachment') {
            $post_type_options[] = ['value' => $pt->name, 'label' => $pt->labels->singular_name];
        }
    }
    $category_options = array_map(function($term) {
        return ['value' => $term->term_id, 'label' => $term->name];
    }, get_terms(['taxonomy' => 'category', 'hide_empty' => false]));
    $tag_options = array_map(function($term) {
        return ['value' => $term->term_id, 'label' => $term->name];
    }, get_terms(['taxonomy' => 'post_tag', 'hide_empty' => false]));

    $ajax_data = [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('seom_main_nonce'),
        'quota_info' => $quota_data,
        'rpm_limits' => ['gemini-2.0-flash' => 15, 'gemini-2.5-pro' => 2],
        'current_model' => $options['model_selection'] ?? 'gemini-2.0-flash',
        'needs_initial_scan' => $needs_scan,
        'granular_options' => [
            'post_type' => $post_type_options,
            'category'  => $category_options,
            'post_tag'  => $tag_options,
            'saved_rules' => $options['granular_models'] ?? []
        ],
        'icon_urls' => [
            'sun' => SEOM_PLUGIN_URL . 'assets/images/sun.svg',
            'moon' => SEOM_PLUGIN_URL . 'assets/images/moon.svg'
        ],
        'i18n' => [
            'processCompleted' => __('Process completed!', 'seo-magico'),
            'generating' => __('Generating...', 'seo-magico'),
            'onHold' => __('On Hold...', 'seo-magico'),
            'error' => __('Error', 'seo-magico'),
            'cancel' => __('Cancel', 'seo-magico'),
            'processingOf' => __('Processing {current} of {total}...', 'seo-magico'),
            'communicationError' => __('Communication error.', 'seo-magico'),
            'communicationErrorGenerating' => __('Communication error while generating.', 'seo-magico'),
            'invalidItemSkipped' => __('An invalid item in the queue was skipped.', 'seo-magico'),
            'rateLimitReached' => __('Request limit reached. Pausing for 65 seconds...', 'seo-magico'),
            'resumingProcess' => __('Resuming automatic process...', 'seo-magico'),
            'bulkProcessCancelled' => __('Bulk process cancelled by user.', 'seo-magico'),
            'selectBulkAction' => __('Please select a bulk action.', 'seo-magico'),
            'selectOneItem' => __('Please select at least one item.', 'seo-magico'),
            'saving' => __('Saving...', 'seo-magico'),
            'saveChanges' => __('Save Changes', 'seo-magico'),
            'loadingData' => __('Loading data...', 'seo-magico'),
            'errorLoadingMetadata' => __('Error loading metadata.', 'seo-magico'),
            'dataSavedSuccess' => __('Data saved successfully.', 'seo-magico'),
            'errorSavingData' => __('Error saving data: {message}', 'seo-magico'),
            'errorGenerating' => __('Error generating: {message}', 'seo-magico'),
            'unknownError' => __('Unknown error', 'seo-magico'),
            'editing' => __('Editing: {title}', 'seo-magico'),
            'editingImage' => __('Editing Image: {title}', 'seo-magico'),
            'generateAll' => __('Generate All with AI', 'seo-magico'),
            'regenerate' => __('Regenerate', 'seo-magico'),
            'loadingImages' => __('Loading images...', 'seo-magico'),
            'noImagesFound' => __('No images found.', 'seo-magico'),
            'errorLoadingImages' => __('Error loading images.', 'seo-magico'),
            'loadingContent' => __('Loading content...', 'seo-magico'),
            'noContentFound' => __('No content of this type found.', 'seo-magico'),
            'errorLoadingContent' => __('Error loading content.', 'seo-magico'),
            'processingContent' => __('Processing content... ({processed} of {total})', 'seo-magico'),
            'processingImages' => __('Processing images... ({processed} of {total})', 'seo-magico'),
            'processCompletedSuccess' => __('Process completed successfully!', 'seo-magico'),
            'scoresRecalculated' => __('All scores have been recalculated.', 'seo-magico'),
            'errorDuringRecalc' => __('An error occurred during recalculation.', 'seo-magico'),
            'processStopped' => __('Communication error. The process has stopped.', 'seo-magico'),
            'analysisBegun' => __('Analysis has begun.', 'seo-magico'),
            'errorStartingRecalc' => __('Error starting the recalculation process.', 'seo-magico'),
            'errorStartingComm' => __('Error communicating when starting the process.', 'seo-magico'),
            'testing' => __('Testing...', 'seo-magico'),
            'apiConnectionSuccess' => __('Connection to Gemini API was successful.', 'seo-magico'),
            'connectionError' => __('Connection Error:', 'seo-magico'),

            'contentType' => __('Content Type', 'seo-magico'),
            'category'    => __('Category', 'seo-magico'),
            'tag'         => __('Tag', 'seo-magico'),
            'noRules'     => __('No rules defined.', 'seo-magico'),
            'geminiFlash' => __('Gemini Flash', 'seo-magico'),
            'geminiPro'   => __('Gemini Pro', 'seo-magico'),
        ]
    ];
    wp_localize_script('seom-module-ui-helpers', 'seom_main_ajax', $ajax_data);
}

add_action('enqueue_block_editor_assets', 'seom_enqueue_gutenberg_script');
function seom_enqueue_gutenberg_script() {
    $screen = get_current_screen();
    if ( ! $screen || empty($screen->post_type)) {
        return;
    }

    $active_post_types = seom_get_active_post_types();
    if ( ! in_array($screen->post_type, $active_post_types) ) {
        return;
    }

    $js_file_path = plugin_dir_path( __DIR__ ) . 'assets/js/gutenberg-integration.js';

    if (file_exists($js_file_path)) {
        $js_version = filemtime($js_file_path);

        wp_enqueue_script(
            'seom-gutenberg-integration',
            SEOM_PLUGIN_URL . 'assets/js/gutenberg-integration.js',
            ['wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components'],
            $js_version,
            true
        );
    }
}

// Added by review fix: moved inline CSS from menu.php and scoped to plugin screens
add_action('admin_enqueue_scripts', function () {
    if ( function_exists('get_current_screen') ) {
        $screen = get_current_screen();
        // ** CAMBIO AQUÍ **
        $is_page = isset($_GET['page']) && strpos(sanitize_text_field(wp_unslash($_GET['page'])), 'seo-magico') === 0;
        $is_id   = $screen && strpos($screen->id, 'seo-magico') !== false;
        if (!($is_page || $is_id)) { return; }
    }
    if (wp_style_is('seom-admin-main-css', 'enqueued')) {
        $css = "#seom-admin-root .fil0 {fill:black}\n#seom-admin-root .fil1 {fill:#FDFDFD}\n#seom-admin-root .fil2 {fill:#FF5B17}" . "\n.seom-kofi-button .fil0{fill:#111827}\n.seom-kofi-button .fil1{fill:#FDFDFD}\n.seom-kofi-button .fil2{fill:#FF5B17}";
        wp_add_inline_style('seom-admin-main-css', $css);
    }
});


// Added: Ko‑fi PNG icon styles
add_action('admin_enqueue_scripts', function () {
    if ( function_exists('get_current_screen') ) {
        $screen = get_current_screen();
        // ** CAMBIO AQUÍ **
        $is_page = isset($_GET['page']) && strpos(sanitize_text_field(wp_unslash($_GET['page'])), 'seo-magico') === 0;
        $is_id   = $screen && strpos($screen->id, 'seo-magico') !== false;
        if (!($is_page || $is_id)) { return; }
    }
    if (wp_style_is('seom-admin-main-css', 'enqueued')) {
       $icon_url = trailingslashit(SEOM_PLUGIN_URL) . 'assets/images/kofi.png';
        $css_png = '#seom-admin-root .seom-kofi-icon{width:18px;height:18px;display:inline-block;flex:0 0 18px;background:center/contain no-repeat url(' . esc_url($icon_url) . ');}';
        wp_add_inline_style('seom-admin-main-css', $css_png);
    }
});