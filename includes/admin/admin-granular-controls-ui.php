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
    $available_models = function_exists( 'smg_get_available_gemini_models' ) ? smg_get_available_gemini_models() : [
        'gemini-3.1-flash-lite-preview' => __( 'Gemini 3.1 Flash-Lite Preview (Recommended - Free tier / High daily quota)', 'seo-magico' ),
        'gemini-3-flash-preview'        => __( 'Gemini 3 Flash Preview (Better quality - Lower free daily quota)', 'seo-magico' ),
        'gemini-2.5-flash'              => __( 'Gemini 2.5 Flash (Stable fallback)', 'seo-magico' ),
        'gemini-2.5-flash-lite'         => __( 'Gemini 2.5 Flash-Lite (Stable budget fallback)', 'seo-magico' ),
    ];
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
                        $rule_model = $rule['model'] ?? 'gemini-3.1-flash-lite-preview';

                        if ( function_exists( 'smg_normalize_gemini_model' ) ) {
                            $rule_model = smg_normalize_gemini_model( $rule_model );
                        }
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
                                    <?php foreach ( $available_models as $model_value => $model_label ) : ?>
                                        <option value="<?php echo esc_attr( $model_value ); ?>" <?php selected( $rule_model, $model_value ); ?>>
                                            <?php echo esc_html( $model_label ); ?>
                                        </option>
                                    <?php endforeach; ?>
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