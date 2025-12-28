<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

add_action( 'admin_notices', 'smg_display_review_notice' );
/**
 * Checks conditions and displays the review notice if appropriate.
 */
function smg_display_review_notice() {
    // Show only to administrators
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    // Check if the notice has been dismissed permanently or temporarily
    $dismissal_status = get_user_meta( get_current_user_id(), '_smg_review_notice_dismissed', true );

    // If dismissed permanently (value is '1') or temporarily (value is a future timestamp)
    if ( '1' === $dismissal_status || ( is_numeric( $dismissal_status ) && time() < $dismissal_status ) ) {
        return;
    }

    // Check if the generation count threshold has been met
    $generation_count = get_option( 'smg_generation_count', 0 );
    if ( $generation_count < 25 ) {
        return;
    }

    // If all checks pass, display the notice.
    ?>
    <div class="notice smg-review-notice notice-info is-dismissible">
        <div class="smg-review-notice-icon">
            <?php // FIX: Removed inline style, use CSS class instead ?>
            <img class="smg-review-notice-logo" src="<?php echo esc_url( SMG_PLUGIN_URL . 'assets/images/icon-128x128.png' ); ?>" alt="SEO Magic icon">
        </div>
        <div class="smg-review-notice-content">
            <h3><?php esc_html_e( 'You are doing great with SEO Magic!', 'seo-magico' ); ?></h3>
            <p>
                <?php
                printf(
                    /* translators: %d: The number of AI generations. */
                    esc_html__( 'You have successfully generated SEO metadata over %d times. That is amazing!', 'seo-magico' ),
                    esc_html( $generation_count )
                );
                ?>
                <br>
                <?php esc_html_e( 'If you are enjoying the plugin, could you please take a moment to leave a review? It would mean a lot to us and be very motivating!', 'seo-magico' ); ?>
            </p>
            <div class="smg-review-notice-actions">
                <a href="https://wordpress.org/support/plugin/seo-magico/reviews/" class="button button-primary smg-review-button" target="_blank" data-action="review"><?php esc_html_e( 'Yes, let me give a nice review', 'seo-magico' ); ?></a>
                <a href="#" class="button button-secondary" data-action="later"><?php esc_html_e( 'Ask me later', 'seo-magico' ); ?></a>
                <a href="#" class="button button-secondary" data-action="done"><?php esc_html_e( 'I already did :)', 'seo-magico' ); ?></a>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Enqueue scripts for the admin notice interactivity.
 */
function smg_enqueue_notice_scripts() {
    // Only load if the notice is potentially visible
    $generation_count = get_option( 'smg_generation_count', 0 );
    $dismissal_status = get_user_meta( get_current_user_id(), '_smg_review_notice_dismissed', true );

    // Check conditions *before* enqueuing.
    if ( $generation_count < 25 || ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( '1' === $dismissal_status || ( is_numeric( $dismissal_status ) && time() < $dismissal_status ) ) {
        return;
    }

    // Enqueue the dedicated stylesheet for notices
    $css_file_path = SMG_PLUGIN_PATH . 'assets/css/modules/_notices.css';
    if ( file_exists( $css_file_path ) ) {
        $css_version = filemtime( $css_file_path );
        wp_enqueue_style(
            'smg-admin-notices-styles',
            SMG_PLUGIN_URL . 'assets/css/modules/_notices.css',
            [],
            $css_version
        );
    }

    wp_enqueue_script(
        'smg-admin-notices',
        SMG_PLUGIN_URL . 'assets/js/admin-notices.js',
        [ 'jquery' ],
        '1.0.3', // Deberías actualizar esta versión si cambias el JS
        true
    );
    wp_localize_script( 'smg-admin-notices', 'smg_notice_params', [
        'ajax_url' => admin_url( 'admin-ajax.php' ),
        'nonce'    => wp_create_nonce( 'smg_dismiss_notice_nonce' ),
    ] );
}
add_action( 'admin_enqueue_scripts', 'smg_enqueue_notice_scripts' );

// NOTE: All problematic code (inline JS/CSS, footer notice, duplicate notice) 
// that was below this point has been removed to comply with WordPress.org guidelines.