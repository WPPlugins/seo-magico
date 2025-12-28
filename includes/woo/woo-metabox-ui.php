<?php
/**
 * SEO Magic - WooCommerce Module (PRO)
 * Metabox UI renderer for WooCommerce product edit.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Render the Woo metabox content.
 *
 * @param WP_Post $post
 */
function smg_render_woo_assistant_metabox( $post ) {
    // Nonce for AJAX
    $nonce = wp_create_nonce( 'smg_woo_nonce' );
    ?>
    <div id="smg-woo-assistant-wrapper" data-product-id="<?php echo esc_attr( $post->ID ); ?>">
        <input type="hidden" id="smg_woo_nonce_field" value="<?php echo esc_attr( $nonce ); ?>" />

        <div class="smg-processing-overlay">
            <div class="smg-processing-content">
                <span class="dashicons dashicons-update smg-spin"></span>
                <p class="smg-processing-main-text"><?php esc_html_e('Optimizing Product...', 'seo-magico'); ?></p>
                <p class="smg-processing-sub-text"><?php esc_html_e('The AI is working its magic.', 'seo-magico'); ?></p>
            </div>
        </div>

        <div class="smg-woo-assistant-grid">
            <div class="smg-woo-actions-column">
                <h4><?php esc_html_e('AI Generators', 'seo-magico'); ?></h4>
                <p class="description"><?php esc_html_e('Generate persuasive copy and optimized metadata based on product data.', 'seo-magico'); ?></p>

                <button type="button" id="smg-woo-generate-description" class="button button-primary smg-woo-button">
                    <span class="dashicons dashicons-superhero-alt"></span>
                    <?php esc_html_e('Generate Sales Description', 'seo-magico'); ?>
                </button>

                <button type="button" id="smg-woo-generate-shortdesc" class="button smg-woo-button">
                    <span class="dashicons dashicons-edit-small"></span>
                    <?php esc_html_e('Generate Short Description', 'seo-magico'); ?>
                </button>

                <button type="button" id="smg-woo-generate-metadata" class="button smg-woo-button">
                    <span class="dashicons dashicons-megaphone"></span>
                    <?php esc_html_e('Generate SEO Metadata', 'seo-magico'); ?>
                </button>
            </div>

            <div class="smg-woo-results-column" id="smg-woo-results-container">
                <div class="smg-woo-placeholder">
                    <p><?php esc_html_e('Results will appear here. Use the buttons to generate content.', 'seo-magico'); ?></p>
                </div>
            </div>
        </div>
    </div>
    <?php
}