<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Renders the user interface for granular AI model controls.
 */
function smg_render_granular_controls_ui() {
    $options = get_option('smg_settings');
    $rules = $options['granular_models'] ?? [];
    ?>
    <div id="smg-granular-controls-wrapper">
        <p class="description">
            <?php esc_html_e('Define rules to use a specific AI model based on content type or category. Rules are applied in order of priority (the first one that matches will be used). If no rule matches, the default model will be used.', 'seo-magico'); ?>
        </p>
        
        <table class="wp-list-table widefat striped" id="smg-granular-rules-table">
            <thead>
                <tr>
                    <th class="smg-col-sort"><?php // Columna para arrastrar (vacía) ?></th>
                    <th class="smg-col-condition"><?php esc_html_e('Condition', 'seo-magico'); ?></th>
                    <th><?php esc_html_e('Value', 'seo-magico'); ?></th>
                    <th class="smg-col-model"><?php esc_html_e('AI Model', 'seo-magico'); ?></th>
                    <th class="smg-col-actions"><?php // Columna para acciones (vacía) ?></th>
                </tr>
            </thead>
            <tbody id="smg-rules-body">
                <?php if (empty($rules)) : ?>
                    <tr class="smg-no-rules-row">
                        <td colspan="5"><?php esc_html_e('No rules defined.', 'seo-magico'); ?></td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($rules as $index => $rule) : 
                        $rule_type = $rule['type'] ?? 'post_type';
                        $rule_model = $rule['model'] ?? 'gemini-2.0-flash';
                    ?>
                        <tr class="smg-rule-row">
                            <td class="smg-rule-sort-handle">
                                <span class="dashicons dashicons-menu"></span>
                            </td>
                            <td>
                                <select name="smg_settings[granular_models][<?php echo esc_attr($index); ?>][type]" class="smg-rule-type-select">
                                    <option value="post_type" <?php selected($rule_type, 'post_type'); ?>><?php esc_html_e('Content Type', 'seo-magico'); ?></option>
                                    <option value="category" <?php selected($rule_type, 'category'); ?>><?php esc_html_e('Category', 'seo-magico'); ?></option>
                                    <option value="post_tag" <?php selected($rule_type, 'post_tag'); ?>><?php esc_html_e('Tag', 'seo-magico'); ?></option>
                                </select>
                            </td>
                            <td>
                                <select name="smg_settings[granular_models][<?php echo esc_attr($index); ?>][value]" class="smg-rule-value-select large-text"></select>
                            </td>
                            <td>
                                <select name="smg_settings[granular_models][<?php echo esc_attr($index); ?>][model]">
                                    <option value="gemini-2.0-flash" <?php selected($rule_model, 'gemini-2.0-flash'); ?>><?php esc_html_e('Gemini 2.0 Flash', 'seo-magico'); ?></option>
                                    <option value="gemini-2.5-pro" <?php selected($rule_model, 'gemini-2.5-pro'); ?>><?php esc_html_e('Gemini 2.5 Pro', 'seo-magico'); ?></option>
									    <option value="gemini-3-pro-preview" <?php selected( $rule['model'], 'gemini-3-pro-preview' ); ?>>
        <?php esc_html_e( 'Gemini 3 Pro (Preview – Billing required)', 'seo-magico' ); ?>
    </option>

                                </select>
                            </td>
                            <td class="smg-rule-actions">
                                <button type="button" class="button button-link-delete smg-remove-rule-button">
                                    <span class="dashicons dashicons-trash"></span>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5">
                        <button type="button" class="button button-secondary" id="smg-add-rule-button">
                            <span class="dashicons dashicons-plus-alt"></span> <?php esc_html_e('Add Rule', 'seo-magico'); ?>
                        </button>
                    </td>
                </tr>
            </tfoot>
        </table>

    </div>
    <?php
}
?>