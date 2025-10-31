<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! defined( 'WPINC' ) ) {
    die;
}

function seom_render_dashboard_page() {
    $post_analysis_results = seom_get_seo_analysis_results();
    $image_analysis_results = seom_get_image_seo_analysis();
    $options = get_option('seom_settings', []);
    $autopilot_on = !empty($options['autopilot_enabled']) && $options['autopilot_enabled'] === 'on';
    $reset_url = wp_nonce_url(admin_url('admin.php?page=seo-magic&seom_force_reset=true'), 'seom_force_reset_action', 'seom_reset_nonce');

    // Theme logic
    $theme = get_user_meta(get_current_user_id(), 'seom_admin_theme', true);
    $theme_class = $theme === 'dark' ? 'seom-dark-theme' : 'seom-light-theme';
    ?>
    <div class="wrap seom-modern-wrap <?php echo esc_attr($theme_class); ?>" id="seom-main-wrapper">
        <?php seom_render_plugin_header_banner(); ?>
        
        <div class="seom-header seom-header-transparent">
            <h1><?php esc_html_e('Dashboard', 'seo-magico'); ?></h1>
            <div class="seom-header-controls">
                <button id="seom-run-analysis" class="seom-button-gradient">
                    <span class="dashicons dashicons-update"></span> <?php esc_html_e('Analyze and Recalculate', 'seo-magico'); ?>
                </button>
                 <a id="seom-force-reset-link" href="<?php echo esc_url($reset_url); ?>" style="margin-left: 10px; font-size: 12px; color: #d63638; text-decoration: none; vertical-align: middle;"><?php esc_html_e('Force Reset', 'seo-magico'); ?></a>
                <?php
                $icon_svg = $theme === 'dark' ? 'sun.svg' : 'moon.svg';
                $icon_url = SEOM_PLUGIN_URL . 'assets/images/' . $icon_svg;
                ?>
                <button class="seom-theme-switcher" id="seom-theme-toggle" title="<?php esc_attr_e('Toggle Theme', 'seo-magico'); ?>" type="button">
                    <img src="<?php echo esc_url($icon_url); ?>" alt="<?php esc_attr_e('Toggle Theme', 'seo-magico'); ?>" width="20" height="20">
                </button>
            </div>
        </div>

        <?php if ((null !== filter_input(INPUT_GET, 'seom_reset_success', FILTER_SANITIZE_SPECIAL_CHARS))) : ?>
            <div class="notice notice-success is-dismissible" style="border-left-color: #4caf50;"><p><strong><?php esc_html_e('The background process has been successfully reset.', 'seo-magico'); ?></strong></p></div>
        <?php endif; ?>

        <div id="seom-recalculation-wrapper" class="seom-card" style="display: none;">
            <h2><?php esc_html_e('Recalculating Coverage Scores', 'seo-magico'); ?></h2>
            <p><?php esc_html_e('This process runs in the background. You can close this window and the job will continue.', 'seo-magico'); ?></p>
            <div class="seom-progress-bar-container" style="height: 28px; background-color: #ddd;">
                <div id="seom-recalc-progress-bar" class="seom-progress-bar" style="width:0%; height: 28px; line-height: 28px;">
                    <span id="seom-recalc-progress-text"><?php esc_html_e('Initializing...', 'seo-magico'); ?></span>
                </div>
            </div>
            <p id="seom-recalc-status-log" style="font-size: 12px; color: #666; margin-top: 10px;"></p>
        </div>
        <div class="seom-dashboard-grid">
            <a href="<?php echo esc_url(admin_url('admin.php?page=seom-posts')); ?>" class="seom-summary-card-link">
                <div class="seom-card seom-summary-card">
                    <div class="summary-card-percentage" id="seom-summary-percentage-posts"><?php echo esc_html($post_analysis_results['coverage_percentage']); ?>%</div>
                    <h3 class="summary-card-title"><?php esc_html_e('Content SEO Coverage', 'seo-magico'); ?></h3>
                    <p class="summary-card-description"><?php esc_html_e('Percentage of completed SEO fields in your posts and pages.', 'seo-magico'); ?></p>
                    <div class="summary-card-stats">
                        <span id="seom-posts-with-issues-count"><?php echo esc_html($post_analysis_results['posts_with_issues']); ?></span> <?php esc_html_e('content items require attention.', 'seo-magico'); ?>
                    </div>
                </div>
            </a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=seom-media')); ?>" class="seom-summary-card-link">
                <div class="seom-card seom-summary-card">
                    <div class="summary-card-percentage" id="seom-summary-percentage-images"><?php echo esc_html($image_analysis_results['coverage_percentage']); ?>%</div>
                    <h3 class="summary-card-title"><?php esc_html_e('Image SEO Coverage', 'seo-magico'); ?></h3>
                    <p class="summary-card-description"><?php esc_html_e('Percentage of images that have their Alt text and other fields filled.', 'seo-magico'); ?></p>
                    <div class="summary-card-stats">
                        <span id="seom-images-with-issues-count"><?php echo esc_html($image_analysis_results['images_with_issues']); ?></span> <?php esc_html_e('images require attention.', 'seo-magico'); ?>
                    </div>
                </div>
            </a>
        </div>
        <div class="seom-card">
            <h2><?php esc_html_e('Daily Quota Status (Free Tier API)', 'seo-magico'); ?></h2>
            <div class="seom-dashboard-grid" style="grid-template-columns: 1fr 1fr; gap: 25px; text-align: center;">
                
                <div id="seom-flash-quota-card" class="seom-gauge-card">
                    <h4><?php esc_html_e('Gemini Flash', 'seo-magico'); ?></h4>
                    <div class="seom-gauge">
                        <div class="seom-gauge__body">
                            <div class="seom-gauge__fill" id="seom-flash-gauge-fill"></div>
                            <div class="seom-gauge__cover">
                                <div class="seom-gauge-percentage" id="seom-flash-percentage">0%</div>
                                <div class="seom-gauge-counts">
                                    <span id="seom-flash-usage">0</span> / <span id="seom-flash-limit">200</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="seom-pro-quota-card" class="seom-gauge-card">
                    <h4><?php esc_html_e('Gemini Pro', 'seo-magico'); ?></h4>
                    <div class="seom-gauge">
                        <div class="seom-gauge__body">
                            <div class="seom-gauge__fill" id="seom-pro-gauge-fill"></div>
                            <div class="seom-gauge__cover">
                                <div class="seom-gauge-percentage" id="seom-pro-percentage">0%</div>
                                <div class="seom-gauge-counts">
                                    <span id="seom-pro-usage">0</span> / <span id="seom-pro-limit">50</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
            <p class="description" style="margin-top: 15px; text-align: center;"><?php esc_html_e('The counter resets daily at midnight (Pacific Time - PDT).', 'seo-magico'); ?></p>
        </div>
        <div class="seom-card seom-autopilot-card">
            <h2><?php esc_html_e('Autopilot (Automatic Generation)', 'seo-magico'); ?></h2>
            <?php 
            $autopilot_image_src = SEOM_PLUGIN_URL . 'assets/images/logo.svg'; 
            $autopilot_wrapper_class = $autopilot_on ? 'seom-autopilot-icon-wrapper active' : 'seom-autopilot-icon-wrapper inactive';
            ?>
            <div class="<?php echo esc_attr($autopilot_wrapper_class); ?>">
                <img src="<?php echo esc_url($autopilot_image_src); ?>" class="seom-autopilot-icon" alt="<?php esc_attr_e('Autopilot Icon', 'seo-magico'); ?>">
            </div>
            <?php if ($autopilot_on): ?>
                <div class="seom-autopilot-status on"><?php esc_html_e('Enabled', 'seo-magico'); ?></div>
                <div class="seom-autopilot-description"><?php esc_html_e('Autopilot is configured to manage specific fields automatically.', 'seo-magico'); ?></div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=seom-settings')); ?>" class="button button-secondary"><?php esc_html_e('Manage Settings', 'seo-magico'); ?></a>
            <?php else: ?>
                <div class="seom-autopilot-status off"><?php esc_html_e('Disabled', 'seo-magico'); ?></div>
                <p class="seom-autopilot-description"><?php esc_html_e('Autopilot has not been configured yet. Enable it in the settings to start optimizing content automatically.', 'seo-magico'); ?></p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=seom-settings')); ?>" class="button button-primary"><span class="dashicons dashicons-admin-settings"></span> <?php esc_html_e('Configure Autopilot', 'seo-magico'); ?></a>
            <?php endif; ?>
        </div>
        
        <?php 
        $generation_log = get_option('seom_generation_log', []);
        if (!empty($generation_log)):
        ?>
        <div class="seom-card">
            <h2><span class="dashicons dashicons-backup" style="margin-top: 5px; margin-right: 5px;"></span> <?php esc_html_e('Latest AI Generations', 'seo-magico'); ?></h2>
            <p class="description">
                <?php 
                /* translators: %d: The number of log entries shown. */
                printf( esc_html__( 'Showing the last %d generations performed by the AI. Expand each row to see the generated data.', 'seo-magico' ), 10 ); 
                ?>
            </p>
            <table class="wp-list-table widefat striped" style="margin-top: 20px;">
                <thead>
                    <tr>
                        <th style="width: 40%;"><?php esc_html_e('Item', 'seo-magico'); ?></th>
                        <th style="width: 20%;"><?php esc_html_e('Type', 'seo-magico'); ?></th>
                        <th style="width: 40%;"><?php esc_html_e('Generation Date', 'seo-magico'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($generation_log as $entry): 
                        $item_title = get_the_title($entry['item_id']);
                        $edit_link = get_edit_post_link($entry['item_id']);
                    ?>
                        <tr>
                            <td>
                                <?php if ($edit_link): ?>
                                    <a href="<?php echo esc_url($edit_link); ?>" target="_blank"><?php echo esc_html($item_title); ?></a>
                                <?php else: ?>
                                    <?php echo esc_html($item_title); ?>
                                <?php endif; ?>
                                <details style="margin-top: 10px;">
                                    <summary style="cursor: pointer; font-size: 12px;"><?php esc_html_e('View generated data', 'seo-magico'); ?></summary>
                                    <pre style="background-color: #f6f7f7; padding: 10px; border-radius: 4px; margin-top: 5px; white-space: pre-wrap; word-break: break-all; font-size: 12px;"><?php echo esc_html(wp_json_encode($entry['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre>
                                </details>
                            </td>
                            <td>
                                <?php echo 'post' === $entry['item_type'] ? esc_html__('Content', 'seo-magico') : esc_html__('Image', 'seo-magico'); ?>
                            </td>
                            <td>
                                <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($entry['timestamp']))); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; 

        $api_errors = get_transient('seom_api_errors');
        if (!empty($api_errors) && is_array($api_errors)):
        ?>
        <div class="seom-card seom-error-report-card">
            <h2><span class="dashicons dashicons-warning"></span> <?php esc_html_e('Recent AI Error Log', 'seo-magico'); ?></h2>
            <p class="description"><?php esc_html_e('Recent communication errors with the Gemini API are shown here. If you see persistent errors, check your API key or quota. The log is cleared every 24 hours.', 'seo-magico'); ?></p>
            <ul class="seom-error-log-list">
                <?php foreach($api_errors as $error): ?>
                    <li style="padding: 8px 0; border-top: 1px solid #eee;">
                        <strong><?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($error['time']))); ?>:</strong>
                        <?php echo esc_html($error['message']); ?>
                        <?php if (!empty($error['context'])): ?>
                            <small style="color: #777;">(<?php echo esc_html($error['context']); ?>)</small>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        
        <?php seom_render_footer_review_banner(); ?>
    </div>
    <?php
}

function seom_render_posts_page() {
    $active_post_types_slugs = seom_get_active_post_types();
    
    $theme = get_user_meta(get_current_user_id(), 'seom_admin_theme', true);
    $theme_class = $theme === 'dark' ? 'seom-dark-theme' : 'seom-light-theme';
    ?>
    <div class="wrap seom-modern-wrap <?php echo esc_attr($theme_class); ?>" id="seom-main-wrapper">
        <?php seom_render_plugin_header_banner(); ?>
        <div class="seom-header seom-header-transparent">
             <h1><?php esc_html_e('Content', 'seo-magico'); ?></h1>
             <div class="seom-header-controls">
                <?php
                $icon_svg = $theme === 'dark' ? 'sun.svg' : 'moon.svg';
                $icon_url = SEOM_PLUGIN_URL . 'assets/images/' . $icon_svg;
                ?>
                <button class="seom-theme-switcher" id="seom-theme-toggle" title="<?php esc_attr_e('Toggle Theme', 'seo-magico'); ?>" type="button">
                    <img src="<?php echo esc_url($icon_url); ?>" alt="<?php esc_attr_e('Toggle Theme', 'seo-magico'); ?>" width="20" height="20">
                </button>
             </div>
        </div>
        <div class="seom-card">
            <div class="seom-toolbar">
                <div class="alignleft actions bulkactions">
                    <label for="bulk-action-selector-top" class="screen-reader-text"><?php esc_html_e('Select bulk action', 'seo-magico'); ?></label>
                    <select name="action" id="seom-bulk-action-selector">
                        <option value="-1"><?php esc_html_e('Bulk actions', 'seo-magico'); ?></option>
                        <option value="generate_seo"><?php esc_html_e('Generate SEO with AI', 'seo-magico'); ?></option>
                    </select>
                    <input type="submit" id="seom-doaction" class="button action" value="<?php esc_attr_e('Apply', 'seo-magico'); ?>">
                </div>
                <div class="seom-filter-buttons">
                    <button class="seom-filter-button active" data-post-type="all"><?php esc_html_e('All', 'seo-magico'); ?></button>
                    <?php 
                    if (!empty($active_post_types_slugs)) {
                        foreach ($active_post_types_slugs as $post_type_slug):
                            $post_type_obj = get_post_type_object($post_type_slug);
                            if ($post_type_obj): ?>
                                <button class="seom-filter-button" data-post-type="<?php echo esc_attr($post_type_obj->name); ?>">
                                    <?php echo esc_html($post_type_obj->labels->name); ?>
                                </button>
                            <?php endif;
                        endforeach;
                    }
                    ?>
                </div>
            </div>
            <table class="wp-list-table widefat fixed striped" id="seom-posts-table">
                <thead>
                    <tr>
                        <th id="cb" class="manage-column column-cb check-column"><input id="cb-select-all-1" type="checkbox"></th>
                        <th class="manage-column" style="width:5%;"><?php esc_html_e('ID', 'seo-magico'); ?></th>
                        <th class="manage-column column-primary sortable asc" data-sort-by="title"><a href="#"><span><?php esc_html_e('Title', 'seo-magico'); ?></span><span class="sorting-indicator"></span></a></th>
                        <th class="manage-column sortable asc sorted" data-sort-by="coverage" style="width:30%;"><a href="#"><span><?php esc_html_e('SEO Coverage', 'seo-magico'); ?></span><span class="sorting-indicator"></span></a></th>
                        <th class="manage-column" style="width:15%;"><?php esc_html_e('Actions', 'seo-magico'); ?></th>
                    </tr>
                </thead>
                <tbody id="seom-posts-table-body">
                    <tr><td colspan="5" style="text-align:center;"><?php esc_html_e('Loading content...', 'seo-magico'); ?></td></tr>
                </tbody>
            </table>
            <div id="seom-posts-pagination" class="tablenav bottom"></div>
        </div>
        <div id="seom-notification-container"></div>
        <?php seom_render_modal_html(); ?>
        <?php seom_render_footer_review_banner(); ?>
    </div>
    <?php
}

function seom_render_media_page() {
    $theme = get_user_meta(get_current_user_id(), 'seom_admin_theme', true);
    $theme_class = $theme === 'dark' ? 'seom-dark-theme' : 'seom-light-theme';
    ?>
    <div class="wrap seom-modern-wrap <?php echo esc_attr($theme_class); ?>" id="seom-main-wrapper">
        <?php seom_render_plugin_header_banner(); ?>
        <div class="seom-header seom-header-transparent">
            <h1><?php esc_html_e('Media', 'seo-magico'); ?></h1>
            <div class="seom-header-controls">
                <?php
                $icon_svg = $theme === 'dark' ? 'sun.svg' : 'moon.svg';
                $icon_url = SEOM_PLUGIN_URL . 'assets/images/' . $icon_svg;
                ?>
                <button class="seom-theme-switcher" id="seom-theme-toggle" title="<?php esc_attr_e('Toggle Theme', 'seo-magico'); ?>" type="button">
                    <img src="<?php echo esc_url($icon_url); ?>" alt="<?php esc_attr_e('Toggle Theme', 'seo-magico'); ?>" width="20" height="20">
                </button>
             </div>
        </div>

        <div class="seom-card">
            <div class="seom-toolbar">
                <div class="alignleft actions bulkactions">
                    <label for="bulk-action-selector-top" class="screen-reader-text"><?php esc_html_e('Select bulk action', 'seo-magico'); ?></label>
                    <select name="action" id="seom-bulk-action-selector">
                        <option value="-1"><?php esc_html_e('Bulk actions', 'seo-magico'); ?></option>
                        <option value="generate_seo"><?php esc_html_e('Generate SEO with AI', 'seo-magico'); ?></option>
                    </select>
                    <input type="submit" id="seom-doaction" class="button action" value="<?php esc_attr_e('Apply', 'seo-magico'); ?>">
                </div>
            </div>
            <table class="wp-list-table widefat fixed striped" id="seom-media-table">
                <thead>
                    <tr>
                        <th id="cb" class="manage-column column-cb check-column"><input id="cb-select-all-1" type="checkbox"></th>
                        <th style="width:10%;"><?php esc_html_e('Thumbnail', 'seo-magico'); ?></th>
                        <th class="manage-column column-primary sortable asc" data-sort-by="title"><a href="#"><span><?php esc_html_e('File Title', 'seo-magico'); ?></span><span class="sorting-indicator"></span></a></th>
                        <th class="manage-column sortable asc sorted" data-sort-by="coverage" style="width:30%;"><a href="#"><span><?php esc_html_e('SEO Coverage', 'seo-magico'); ?></span><span class="sorting-indicator"></span></a></th>
                        <th style="width:15%;"><?php esc_html_e('Actions', 'seo-magico'); ?></th>
                    </tr>
                </thead>
                <tbody id="seom-media-table-body">
                    <tr><td colspan="5" style="text-align:center;"><?php esc_html_e('Loading images...', 'seo-magico'); ?></td></tr>
                </tbody>
            </table>
            <div id="seom-media-pagination" class="tablenav bottom"></div>
        </div>
        <div id="seom-notification-container"></div>
        <?php seom_render_modal_html(); ?>
        <?php seom_render_footer_review_banner(); ?>
    </div>
    <?php
}

function seom_render_modal_html() {
    ?>
    <div id="seom-modal-editor" class="seom-modal">
        <div class="seom-modal-content">
            <div class="seom-modal-header">
                 <h2 id="seom-modal-title"><?php esc_html_e('Editing Metadata', 'seo-magico'); ?></h2>
                 <button class="seom-modal-close">&times;</button>
            </div>
            <div class="seom-modal-body" id="seom-modal-body"></div>
            <div class="seom-modal-footer">
                <button class="button seom-modal-cancel"><?php esc_html_e('Cancel', 'seo-magico'); ?></button>
                <button class="button-primary seom-modal-save seom-button-gradient"><?php esc_html_e('Save Changes', 'seo-magico'); ?></button>
            </div>
        </div>
    </div>
    <?php
}

function seom_render_settings_page() { 
    $theme = get_user_meta(get_current_user_id(), 'seom_admin_theme', true);
    $theme_class = $theme === 'dark' ? 'seom-dark-theme' : 'seom-light-theme';
    ?> 
    <div class="wrap seom-modern-wrap <?php echo esc_attr($theme_class); ?>" id="seom-main-wrapper">
        <?php seom_render_plugin_header_banner(); ?>

        <?php 
        // INICIO DE LA CORRECCIÓN: Simplificado el 'if' para evitar el acceso directo a $_GET
        // Esto arregla 4 warnings de Plugin Check (NonceVerification, InputNotValidated, MissingUnslash, InputNotSanitized)
        if ( null !== filter_input( INPUT_GET, 'settings-updated' ) ) {
            echo '<div id="seom-settings-saved-notice" class="notice notice-success is-dismissible" style="border-left-color: #4caf50;"><p><strong>' . esc_html__('Settings saved.', 'seo-magico') . '</strong></p></div>';
        }
        // FIN DE LA CORRECCIÓN

        if ( (null !== filter_input(INPUT_GET, 'seom_import_success', FILTER_SANITIZE_SPECIAL_CHARS)) ) {
            echo '<div class="notice notice-success is-dismissible" style="border-left-color: #4caf50;"><p><strong>' . esc_html__('Settings imported successfully.', 'seo-magico') . '</strong></p></div>';
        }
        if ( (null !== filter_input(INPUT_GET, 'seom_import_error', FILTER_SANITIZE_NUMBER_INT)) ) {
            $error_code = (int) filter_input(INPUT_GET, 'seom_import_error', FILTER_SANITIZE_NUMBER_INT);
            $error_message = __('An unknown error occurred during import.', 'seo-magico');
            if ($error_code === 1) $error_message = __('No file was selected for import.', 'seo-magico');
            if ($error_code === 2) $error_message = __('Error: The uploaded file is not a JSON file.', 'seo-magico');
            if ($error_code === 3) $error_message = __('Error: The JSON file is malformed or does not contain valid settings.', 'seo-magico');
            echo '<div class="notice notice-error is-dismissible"><p><strong>' . esc_html($error_message) . '</strong></p></div>';
        }
        ?>
        <form action="options.php" method="post" id="seom-settings-form">
            <?php settings_fields('seom_options_group'); ?>
            <div class="seom-header seom-header-transparent">
                <h1><?php esc_html_e('Settings', 'seo-magico'); ?></h1>
                
                <div class="seom-header-controls">
                    <button type="submit" class="seom-button-gradient">
                        <span class="dashicons dashicons-saved" style="margin-top: 4px;"></span> <?php esc_html_e('Save Changes', 'seo-magico'); ?>
                    </button>
                    <?php
                    $icon_svg = $theme === 'dark' ? 'sun.svg' : 'moon.svg';
                    $icon_url = SEOM_PLUGIN_URL . 'assets/images/' . $icon_svg;
                    ?>
                    <button class="seom-theme-switcher" id="seom-theme-toggle" title="<?php esc_attr_e('Toggle Theme', 'seo-magico'); ?>" type="button" >
                        <img src="<?php echo esc_url($icon_url); ?>" alt="<?php esc_attr_e('Toggle Theme', 'seo-magico'); ?>" width="20" height="20">
                    </button>
                </div>
                </div>
            <div class="seom-card">
                <h2><?php esc_html_e('Main Settings', 'seo-magico'); ?></h2>
                <table class="form-table" role="presentation">
                    <?php do_settings_sections('seom_settings_page'); ?>
                </table>
            </div>
            <div class="seom-card">
                <h2><?php esc_html_e('Autopilot', 'seo-magico'); ?></h2>
                <p class="description"><?php esc_html_e('Use the main switch to enable or disable the feature. When active, select which specific fields you want the AI to generate automatically.', 'seo-magico'); ?></p>
                <table class="form-table" role="presentation">
                    <?php do_settings_sections('seom_autopilot_settings_page'); ?>
                </table>
            </div>
            
            <div class="seom-card">
                <h2><?php esc_html_e('AI Model Rules (Advanced)', 'seo-magico'); ?></h2>
                <?php seom_render_granular_controls_ui(); ?>
            </div>
        </form> 

        <div class="seom-card">
            <h2><?php esc_html_e('Import / Export Settings', 'seo-magico'); ?></h2>
            <p class="description"><?php esc_html_e('Export your settings to a file for backup or to migrate them to another site.', 'seo-magico'); ?></p>
            
            <h3 style="margin-top: 20px;"><?php esc_html_e('Export', 'seo-magico'); ?></h3>
            <a href="<?php echo esc_url(admin_url('admin-ajax.php?action=seom_export_settings&_wpnonce=' . wp_create_nonce('seom_export_nonce'))); ?>" class="button button-secondary">
                <span class="dashicons dashicons-download" style="margin-top: 3px;"></span> <?php esc_html_e('Download Settings File', 'seo-magico'); ?>
            </a>

            <h3 style="margin-top: 30px; border-top: 1px solid #ddd; padding-top: 20px;"><?php esc_html_e('Import', 'seo-magico'); ?></h3>
            <p class="description"><?php esc_html_e('Import settings from a .json file. Current settings will be overwritten.', 'seo-magico'); ?></p>
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('seom_import_action', 'seom_import_nonce'); ?>
                <p>
                    <input type="file" name="seom_import_file" accept=".json">
                </p>
                <p>
                    <button type="submit" name="seom_import_submit" class="seom-button-gradient">
                        <span class="dashicons dashicons-upload" style="margin-top: 4px;"></span> <?php esc_html_e('Import Settings', 'seo-magico'); ?>
                    </button>
                </p>
            </form>
        </div>
        
        <?php seom_render_footer_review_banner(); ?>
    </div> 
    <?php 
}

/**
 * Renders the footer review banner.
 */
function seom_render_footer_review_banner() {
    // NOTA: ¡Esto ya estaba correcto! El equipo de WP reportó un enlace con ?filter=5
    // pero tu código ya tiene el enlace correcto sin el filtro. ¡Buen trabajo!
    $review_link = 'https://wordpress.org/support/plugin/seo-magico/reviews/';
    ?>
    <div class="seom-footer-banner">
        <?php esc_html_e('If you like our plugin, a', 'seo-magico'); ?>
        <a href="<?php echo esc_url($review_link); ?>" target="_blank" class="seom-footer-stars">
            <span class="dashicons dashicons-star-filled"></span>
            <span class="dashicons dashicons-star-filled"></span>
            <span class="dashicons dashicons-star-filled"></span>
            <span class="dashicons dashicons-star-filled"></span>
            <span class="dashicons dashicons-star-filled"></span>
        </a>
        <?php esc_html_e('review will help us a lot, thanks in advance!', 'seo-magico'); ?>
    </div>
    <?php
}

// ELIMINADO: Llave '}' extra
// Se eliminó una llave de cierre '}' que sobraba al final del archivo
// y que causaba un error fatal de PHP.