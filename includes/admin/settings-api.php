<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! defined( 'WPINC' ) ) {
    die;
}

require_once plugin_dir_path( __FILE__ ) . 'admin-granular-controls-ui.php';

add_action( 'admin_init', 'seom_register_settings' );

function seom_register_settings() { 
    register_setting( 'seom_options_group', 'seom_settings', 'seom_sanitize_options' ); 
    
    add_settings_section( 'seom_general_section', null, '__return_false', 'seom_settings_page' ); 
    add_settings_field( 'seom_gemini_api_key', __('Google Gemini API Key', 'seo-magico'), 'seom_gemini_api_key_callback', 'seom_settings_page', 'seom_general_section' );
    add_settings_field( 'seom_site_topic', __('Main Site Topic', 'seo-magico'), 'seom_site_topic_callback', 'seom_settings_page', 'seom_general_section' );
    add_settings_field( 'seom_model_selection', __('Default AI Model', 'seo-magico'), 'seom_model_selection_callback', 'seom_settings_page', 'seom_general_section' );
    add_settings_field( 'seom_language', __('Generation Language', 'seo-magico'), 'seom_language_field_callback', 'seom_settings_page', 'seom_general_section' ); 
    add_settings_field( 'seom_integration', __('SEO Plugin Integration', 'seo-magico'), 'seom_integration_field_callback', 'seom_settings_page', 'seom_general_section' ); 
    add_settings_field( 'seom_post_types_to_scan', __('Scan Content Types', 'seo-magico'), 'seom_post_types_to_scan_callback', 'seom_settings_page', 'seom_general_section' );
    add_settings_field( 'seom_delete_on_deactivation', __('Data Cleanup', 'seo-magico'), 'seom_delete_on_deactivation_callback', 'seom_settings_page', 'seom_general_section' );
    
    add_settings_section( 'seom_autopilot_section', null, '__return_false', 'seom_autopilot_settings_page' ); 
    add_settings_field( 'seom_autopilot_enabled', __('Enable Autopilot', 'seo-magico'), 'seom_autopilot_enabled_callback', 'seom_autopilot_settings_page', 'seom_autopilot_section' );
    add_settings_field( 'seom_autopilot_frequency', __('Scan Frequency', 'seo-magico'), 'seom_autopilot_frequency_callback', 'seom_autopilot_settings_page', 'seom_autopilot_section' );
    add_settings_field( 'seom_autopilot_posts_fields', __('Content Fields', 'seo-magico'), 'seom_autopilot_posts_fields_callback', 'seom_autopilot_settings_page', 'seom_autopilot_section' );
    add_settings_field( 'seom_autopilot_media_fields', __('Image Fields', 'seo-magico'), 'seom_autopilot_media_fields_callback', 'seom_autopilot_settings_page', 'seom_autopilot_section' );

    add_settings_section( 'seom_granular_section', null, '__return_false', 'seom_granular_settings_page' );
}

function seom_sanitize_and_save_api_key( $value ) {
    $sanitized_value = sanitize_text_field( $value );
    update_option( 'seom_gemini_api_key', $sanitized_value, 'no' );
    return $sanitized_value;
}


function seom_delete_on_deactivation_callback() {
    $options = get_option('seom_settings');
    $is_checked = isset($options['delete_on_deactivation']) && $options['delete_on_deactivation'] === 'on';
    ?>
    <label>
        <input type="checkbox" name="seom_settings[delete_on_deactivation]" <?php checked( $is_checked ); ?>>
        <?php esc_html_e('Delete all SEO Magic data upon plugin deactivation.', 'seo-magico'); ?>
    </label>
    <p class="description" style="color:#d63638;">
        <strong><?php esc_html_e('Warning:', 'seo-magico'); ?></strong> <?php esc_html_e('This action is irreversible. It will delete all settings and the coverage scores saved on your content and images.', 'seo-magico'); ?>
    </p>
    <?php
}

function seom_gemini_api_key_callback() { 
    $api_key = get_option('seom_gemini_api_key', '');
    ?>
    <div style="display: flex; align-items: center; gap: 10px;">
        <input type="password" id="seom_gemini_api_key" name="seom_gemini_api_key" value="<?php echo esc_attr($api_key); ?>" size="50" placeholder="<?php esc_attr_e('Enter your key here', 'seo-magico'); ?>">
        <button type="button" id="seom-test-api-key" class="button"><span class="dashicons dashicons-transfer" style="margin-top: 3px;"></span> <?php esc_html_e('Test Connection', 'seo-magico'); ?></button>
    </div>
    <div id="seom-api-test-results" style="margin-top: 10px; display: none;"></div>
    <?php if (!empty($api_key)) : ?>
         <p class="description" style="color: #4caf50; font-weight: bold;">
            <?php
                /* translators: %s: The last 4 characters of the API key. */
                printf( esc_html__( 'Saved Key: •••• %s', 'seo-magico' ), esc_html( substr( $api_key, -4 ) ) );
            ?>
        </p>
    <?php endif; ?>
    <p class="description">
        <?php 
        $notice = sprintf(
            /* translators: %s is the URL to Google AI Studio. */
            __( 'Get your API key from <a href="%s" target="_blank">Google AI Studio</a>. The key is only fully displayed when you type it; otherwise, it remains hidden.', 'seo-magico' ),
            'https://aistudio.google.com/app/apikey'
        );
        echo wp_kses_post( $notice );
        ?>
    </p>
    <?php
}

/**
 * Renders the textarea for the site topic.
 */
function seom_site_topic_callback() {
    $options = get_option('seom_settings');
    $site_topic = $options['site_topic'] ?? '';
    ?>
    <textarea name="seom_settings[site_topic]" rows="3" cols="50" class="large-text" placeholder="<?php esc_attr_e('e.g., breaking news about technology, medical research summaries, or beginner crochet patterns.', 'seo-magico'); ?>"><?php echo esc_textarea($site_topic); ?></textarea>
    <p class="description">
        <?php esc_html_e('Briefly describe your site\'s main topic. This will provide crucial context to the AI for generating more relevant and specialized metadata.', 'seo-magico'); ?>
    </p>
    <?php
}

function seom_model_selection_callback() {
    $options = get_option('seom_settings');
    $model_selection = $options['model_selection'] ?? 'gemini-2.0-flash';
    ?>
    <select name="seom_settings[model_selection]" id="seom_model_selection">
        <option value="gemini-2.0-flash" <?php selected($model_selection, 'gemini-2.0-flash'); ?>><?php esc_html_e('Gemini Flash (Recommended)', 'seo-magico'); ?></option>
        <option value="gemini-2.5-pro" <?php selected($model_selection, 'gemini-2.5-pro'); ?>><?php esc_html_e('Gemini Pro (Highest quality)', 'seo-magico'); ?></option>
    </select>
    <p class="description"><?php esc_html_e('This model will be used if none of the advanced rules match the content.', 'seo-magico'); ?></p>
    <?php
}

function seom_post_types_to_scan_callback() {
    $options = get_option('seom_settings');
    $all_post_types = get_post_types(['public' => true], 'objects');
    $saved_post_types = $options['post_types_to_scan'] ?? ['post', 'page'];
    echo '<fieldset class="seom-checkbox-group">';
    foreach ($all_post_types as $post_type) {
        if ($post_type->name === 'attachment') { continue; }
        ?>
        <label style="display: block; margin-bottom: 5px;">
            <input type="checkbox" name="seom_settings[post_types_to_scan][]" value="<?php echo esc_attr($post_type->name); ?>" <?php checked( in_array( $post_type->name, $saved_post_types, true ) ); ?>>
            <?php echo esc_html($post_type->labels->name); ?>
        </label>
        <?php
    }
    echo '</fieldset>';
    echo '<p class="description">' . esc_html__('Select the content types you want the plugin to manage.', 'seo-magico') . '</p>';
}

function seom_integration_field_callback() { 
    include_once( ABSPATH . 'wp-admin/includes/plugin.php' );

    $options = get_option('seom_settings');
    $current_integration = $options['integration'] ?? '';

    $supported_plugins = [
        'yoast' => ['wordpress-seo/wp-seo.php','wordpress-seo-premium/wp-seo-premium.php'],
        'rankmath' => ['seo-by-rank-math/rank-math.php'],
        'aioseo' => ['all-in-one-seo-pack/all_in_one_seo_pack.php','all-in-one-seo-pack-pro/all_in_one_seo_pack.php'],
    ];


    $active_plugins = [];
    foreach ($supported_plugins as $slug => $paths) {
        $paths = (array) $paths;
        foreach ($paths as $p) {
            if (is_plugin_active($p)) { $active_plugins[] = $slug; break; }
        }
    }

    if (empty($active_plugins)) {
        echo '<p style="color: #d63638; font-weight: bold;">' . esc_html__('No compatible SEO plugin detected (Yoast, Rank Math, or AIOSEO).', 'seo-magico') . '</p>';
        echo '<p class="description">' . esc_html__('Please install and activate a compatible plugin for SEO Magic to save the generated metadata.', 'seo-magico') . '</p>';
        echo '<select name="seom_settings[integration]" disabled><option>' . esc_html__('No plugin detected', 'seo-magico') . '</option></select>';
    } else {
        $integration_to_select = $current_integration;
        if (count($active_plugins) === 1 && !in_array($current_integration, $active_plugins)) {
            $integration_to_select = $active_plugins[0];
            echo '<p class="description" style="color: #4caf50;">' . esc_html__('We have detected and auto-selected the active SEO plugin.', 'seo-magico') . '</p>';
        }
        ?>
        <select name="seom_settings[integration]">
            <option value="yoast" <?php selected($integration_to_select, 'yoast'); ?> <?php disabled(!in_array('yoast', $active_plugins)); ?>>
                <?php esc_html_e('Yoast SEO', 'seo-magico'); ?> <?php if (!in_array('yoast', $active_plugins)) echo esc_html__('(Inactive)', 'seo-magico'); ?>
            </option>
            <option value="rankmath" <?php selected($integration_to_select, 'rankmath'); ?> <?php disabled(!in_array('rankmath', $active_plugins)); ?>>
                <?php esc_html_e('Rank Math', 'seo-magico'); ?> <?php if (!in_array('rankmath', $active_plugins)) echo esc_html__('(Inactive)', 'seo-magico'); ?>
            </option>
            <option value="aioseo" <?php selected($integration_to_select, 'aioseo'); ?> <?php disabled(!in_array('aioseo', $active_plugins)); ?>>
                <?php esc_html_e('All in One SEO (AIOSEO)', 'seo-magico'); ?> <?php if (!in_array('aioseo', $active_plugins)) echo esc_html__('(Inactive)', 'seo-magico'); ?>
            </option>
        </select>
        <p class="description"><?php esc_html_e('Choose the SEO plugin where the data will be saved. Only active plugins are selectable.', 'seo-magico'); ?></p>
        <?php
        if (count($active_plugins) > 1) {
            echo '<p class="description" style="color: #ffb900;">' . esc_html__('Warning: More than one active SEO plugin detected. It is recommended to use only one to avoid conflicts.', 'seo-magico') . '</p>';
        }
    }
}

function seom_language_field_callback() { 
    $options = get_option('seom_settings');
    $language = $options['language'] ?? 'en'; 
    $languages = [
        'es' => __('Spanish', 'seo-magico'), 'en' => __('English', 'seo-magico'), 'fr' => __('French', 'seo-magico'),
        'de' => __('German', 'seo-magico'), 'it' => __('Italian', 'seo-magico'), 'pt' => __('Portuguese', 'seo-magico'),
        'zh' => __('Chinese (Mandarin)', 'seo-magico'), 'ja' => __('Japanese', 'seo-magico'), 'ru' => __('Russian', 'seo-magico'),
        'hi' => __('Hindi', 'seo-magico'), 'ar' => __('Arabic', 'seo-magico'),
    ];
    ?>
    <select name="seom_settings[language]">
    <?php foreach ($languages as $code => $name) : ?>
        <option value="<?php echo esc_attr($code); ?>" <?php selected($language, $code); ?>><?php echo esc_html($name); ?></option>
    <?php endforeach; ?>
    </select>
    <p class="description"><?php esc_html_e('Choose the default language for AI generations.', 'seo-magico'); ?></p>
    <?php
}

function seom_autopilot_enabled_callback() {
    $options = get_option('seom_settings', []);
    $is_checked = isset($options['autopilot_enabled']) && $options['autopilot_enabled'] === 'on';
    ?>
    <label>
        <input type="checkbox" id="seom-autopilot-master-switch" name="seom_settings[autopilot_enabled]" <?php checked( $is_checked ); ?>> 
        <strong><?php esc_html_e('Enabled', 'seo-magico'); ?></strong>
    </label>
    <p class="description"><?php esc_html_e('Master switch for all Autopilot functionality.', 'seo-magico'); ?></p>
    <?php
}

function seom_autopilot_frequency_callback() {
    $options = get_option('seom_settings');
    $frequency = $options['autopilot_frequency'] ?? 'hourly';
    ?>
    <select name="seom_settings[autopilot_frequency]" id="seom_autopilot_frequency">
        <option value="hourly" <?php selected($frequency, 'hourly'); ?>><?php esc_html_e('Hourly', 'seo-magico'); ?></option>
        <option value="twicedaily" <?php selected($frequency, 'twicedaily'); ?>><?php esc_html_e('Every 12 hours', 'seo-magico'); ?></option>
        <option value="daily" <?php selected($frequency, 'daily'); ?>><?php esc_html_e('Once a day', 'seo-magico'); ?></option>
    </select>
    <p class="description"><?php esc_html_e('How often Autopilot will scan for new content to optimize.', 'seo-magico'); ?></p>
    <?php
}

function seom_autopilot_posts_fields_callback() {
    $options = get_option('seom_settings', []);
    $is_master_enabled = !empty($options['autopilot_enabled']) && $options['autopilot_enabled'] === 'on';
    $fields = [
        'meta_title' => __('Meta Title', 'seo-magico'), 
        'meta_description' => __('Meta Description', 'seo-magico'), 
        'og_title' => __('Facebook Title', 'seo-magico'), 
        'og_description' => __('Facebook Description', 'seo-magico'), 
        'twitter_title' => __('Twitter Title', 'seo-magico'), 
        'twitter_description' => __('Twitter Description', 'seo-magico')
    ];
    echo '<fieldset class="seom-autopilot-granular-options">';
    foreach ($fields as $key => $label) {
        $is_checked = isset($options['autopilot_posts_' . $key]) && $options['autopilot_posts_' . $key] === 'on';
        ?>
        <label style="display: block; margin-bottom: 5px;">
            <input type="checkbox" name="seom_settings[autopilot_posts_<?php echo esc_attr($key); ?>]" <?php checked( $is_checked ); ?> <?php disabled(!$is_master_enabled); ?>>
            <?php echo esc_html($label); ?>
        </label>
        <?php
    }
    echo '</fieldset>';
}

function seom_autopilot_media_fields_callback() {
    $options = get_option('seom_settings', []);
    $is_master_enabled = !empty($options['autopilot_enabled']) && $options['autopilot_enabled'] === 'on';
    $fields = [
        'title' => __('Title', 'seo-magico'), 
        'alt_text' => __('Alt Text', 'seo-magico'), 
        'caption' => __('Caption', 'seo-magico'), 
        'description' => __('Description', 'seo-magico')
    ];
    echo '<fieldset class="seom-autopilot-granular-options">';
    foreach ($fields as $key => $label) {
        $is_checked = isset($options['autopilot_media_' . $key]) && $options['autopilot_media_' . $key] === 'on';
        ?>
        <label style="display: block; margin-bottom: 5px;">
            <input type="checkbox" name="seom_settings[autopilot_media_<?php echo esc_attr($key); ?>]" <?php checked( $is_checked ); ?> <?php disabled(!$is_master_enabled); ?>>
            <?php echo esc_html($label); ?>
        </label>
        <?php
    }
    echo '</fieldset>';
}

function seom_sanitize_options( $input ) {
    $old_options = get_option('seom_settings', []);
    $new_options = [];

    if (isset($input['site_topic'])) {
        $new_options['site_topic'] = sanitize_textarea_field($input['site_topic']);
    }

    $allowed_integrations = ['yoast', 'rankmath', 'aioseo'];
    if (isset($input['integration']) && in_array($input['integration'], $allowed_integrations, true)) {
        $new_options['integration'] = $input['integration'];
    } else {
        $new_options['integration'] = $old_options['integration'] ?? 'yoast';
    }

    $allowed_models = ['gemini-2.0-flash', 'gemini-2.5-pro'];
    if (isset($input['model_selection']) && in_array($input['model_selection'], $allowed_models, true)) {
        $new_options['model_selection'] = $input['model_selection'];
    } else {
        $new_options['model_selection'] = $old_options['model_selection'] ?? 'gemini-2.0-flash';
    }

    $allowed_languages = ['es', 'en', 'fr', 'de', 'it', 'pt', 'zh', 'ja', 'ru', 'hi', 'ar'];
    if (isset($input['language']) && in_array($input['language'], $allowed_languages, true)) {
        $new_options['language'] = $input['language'];
    } else {
        $new_options['language'] = $old_options['language'] ?? 'en';
    }

    $allowed_frequencies = ['hourly', 'twicedaily', 'daily'];
    if (isset($input['autopilot_frequency']) && in_array($input['autopilot_frequency'], $allowed_frequencies, true)) {
        $new_options['autopilot_frequency'] = $input['autopilot_frequency'];
    } else {
        $new_options['autopilot_frequency'] = $old_options['autopilot_frequency'] ?? 'hourly';
    }

    if (isset($input['post_types_to_scan']) && is_array($input['post_types_to_scan'])) {
        $new_options['post_types_to_scan'] = array_map('sanitize_key', $input['post_types_to_scan']);
    } else {
        $new_options['post_types_to_scan'] = $old_options['post_types_to_scan'] ?? ['post', 'page'];
    }

    $checkbox_fields = [
        'autopilot_enabled', 
        'autopilot_posts_meta_title', 'autopilot_posts_meta_description', 
        'autopilot_posts_og_title', 'autopilot_posts_og_description', 
        'autopilot_posts_twitter_title', 'autopilot_posts_twitter_description', 
        'autopilot_media_title', 'autopilot_media_alt_text', 
        'autopilot_media_caption', 'autopilot_media_description',
        'delete_on_deactivation'
    ];
    foreach($checkbox_fields as $field) {
        $new_options[$field] = (isset($input[$field]) && $input[$field] === 'on') ? 'on' : 'off';
    }
    
    if ( isset( $input['granular_models'] ) && is_array( $input['granular_models'] ) ) {
        $sanitized_rules = [];
        $allowed_rule_types = ['post_type', 'category', 'post_tag'];
        
        foreach ( $input['granular_models'] as $rule ) {
            if ( ! is_array($rule) || empty($rule['type']) || ! isset($rule['value']) || empty($rule['model']) ) {
                continue;
            }

            $sanitized_rule = [];

            $type = sanitize_key($rule['type']);
            if ( ! in_array($type, $allowed_rule_types, true) ) {
                continue;
            }
            $sanitized_rule['type'] = $type;

            if ( ! in_array($rule['model'], $allowed_models, true) ) {
                continue;
            }
            $sanitized_rule['model'] = $rule['model'];

            if ($type === 'post_type') {
                $sanitized_rule['value'] = sanitize_key($rule['value']);
            } else {
                $sanitized_rule['value'] = intval($rule['value']);
            }
            
            if ( ! empty($sanitized_rule['value']) ) {
                $sanitized_rules[] = $sanitized_rule;
            }
        }
        $new_options['granular_models'] = $sanitized_rules;
    } else {
        $new_options['granular_models'] = [];
    }

    return $new_options;
}

// Help link to docs in settings footer (safe to echo with wp_kses_post)
if ( function_exists( 'add_action' ) ) {
    add_action( 'admin_footer', function() {
        if ( function_exists( 'get_current_screen' ) ) {
            $screen = get_current_screen();
            if ( $screen && false !== strpos( $screen->id, 'seo' ) ) {
                echo wp_kses_post( sprintf( __( 'Read the <a href="%s" target="_blank" rel="noopener">SEO Magic documentation</a>.', 'seo-magico' ), esc_url( 'https://calliope.com.ar/seo-magic-user-admin-guide/' ) ) );
            }
        }
    } );
}
