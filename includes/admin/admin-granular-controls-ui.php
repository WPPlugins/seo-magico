<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Renders the user interface for the granular AI model controls.
 */
function seom_render_granular_controls_ui() {
    $options = get_option('seom_settings');
    $rules = $options['granular_models'] ?? [];
    ?>
    <div id="seom-granular-controls-wrapper">
        <p class="description">
            <?php esc_html_e('Define rules to use a specific AI model based on the content type or its category. Rules are applied in order of priority (the first one that matches will be used). If no rule matches, the default model will be used.', 'seo-magico'); ?>
        </p>
        
        <table class="wp-list-table widefat striped" id="seom-granular-rules-table">
            <thead>
                <tr>
                    <th style="width: 5%;"></th>
                    <th style="width: 30%;"><?php esc_html_e('Condition', 'seo-magico'); ?></th>
                    <th><?php esc_html_e('Value', 'seo-magico'); ?></th>
                    <th style="width: 25%;"><?php esc_html_e('AI Model', 'seo-magico'); ?></th>
                    <th style="width: 10%;"></th>
                </tr>
            </thead>
            <tbody id="seom-rules-body">
                <?php if (empty($rules)) : ?>
                    <tr class="seom-no-rules-row">
                        <td colspan="5" style="text-align: center;"><?php esc_html_e('No rules defined.', 'seo-magico'); ?></td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($rules as $index => $rule) : 
                        $rule_type = $rule['type'] ?? 'post_type';
                        $rule_model = $rule['model'] ?? 'gemini-2.0-flash';
                    ?>
                        <tr class="seom-rule-row">
                            <td class="seom-rule-sort-handle" style="cursor: move; text-align: center; vertical-align: middle;"><span class="dashicons dashicons-menu"></span></td>
                            <td>
                                <select name="seom_settings[granular_models][<?php echo esc_attr($index); ?>][type]" class="seom-rule-type-select">
                                    <option value="post_type" <?php selected($rule_type, 'post_type'); ?>><?php esc_html_e('Content Type', 'seo-magico'); ?></option>
                                    <option value="category" <?php selected($rule_type, 'category'); ?>><?php esc_html_e('Category', 'seo-magico'); ?></option>
                                    <option value="post_tag" <?php selected($rule_type, 'post_tag'); ?>><?php esc_html_e('Tag', 'seo-magico'); ?></option>
                                </select>
                            </td>
                            <td>
                                <select name="seom_settings[granular_models][<?php echo esc_attr($index); ?>][value]" class="seom-rule-value-select large-text"></select>
                            </td>
                            <td>
                                <select name="seom_settings[granular_models][<?php echo esc_attr($index); ?>][model]">
                                    <option value="gemini-2.0-flash" <?php selected($rule_model, 'gemini-2.0-flash'); ?>><?php esc_html_e('Gemini Flash', 'seo-magico'); ?></option>
                                    <option value="gemini-2.5-pro" <?php selected($rule_model, 'gemini-2.5-pro'); ?>><?php esc_html_e('Gemini Pro', 'seo-magico'); ?></option>
                                </select>
                            </td>
                            <td style="text-align: right;">
                                <button type="button" class="button button-link-delete seom-remove-rule-button">
                                    <span class="dashicons dashicons-trash"></span>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" style="text-align: right;">
                        <button type="button" class="button button-secondary" id="seom-add-rule-button">
                            <span class="dashicons dashicons-plus-alt"></span> <?php esc_html_e('Add Rule', 'seo-magico'); ?>
                        </button>
                    </td>
                </tr>
            </tfoot>
        </table>

    </div>
    <?php
}