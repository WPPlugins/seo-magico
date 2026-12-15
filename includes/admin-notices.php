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

    // A completed review is a site-wide state: do not ask another administrator again.
    if ( '1' === get_option( 'smg_review_notice_completed', '' ) ) {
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
    $review_action_url = wp_nonce_url(
        admin_url( 'admin-post.php?action=smg_review_notice_action&dismiss_action=review' ),
        'smg_review_notice_action'
    );
    $later_action_url = wp_nonce_url(
        admin_url( 'admin-post.php?action=smg_review_notice_action&dismiss_action=later' ),
        'smg_review_notice_action'
    );
    $done_action_url = wp_nonce_url(
        admin_url( 'admin-post.php?action=smg_review_notice_action&dismiss_action=done' ),
        'smg_review_notice_action'
    );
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
                <a href="<?php echo esc_url( $review_action_url ); ?>" class="button button-primary smg-review-button" target="_blank" rel="noopener noreferrer" data-action="review"><?php esc_html_e( 'Yes, let me give a nice review', 'seo-magico' ); ?></a>
                <a href="<?php echo esc_url( $later_action_url ); ?>" class="button button-secondary" data-action="later"><?php esc_html_e( 'Ask me later', 'seo-magico' ); ?></a>
                <a href="<?php echo esc_url( $done_action_url ); ?>" class="button button-secondary" data-action="done"><?php esc_html_e( 'I already did :)', 'seo-magico' ); ?></a>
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

    if ( '1' === get_option( 'smg_review_notice_completed', '' ) ) {
        return;
    }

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
        '1.1.0',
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

/**
 * Non-JavaScript fallback for review-notice actions.
 * It also makes the permanent "already reviewed" choice reliable if AJAX is blocked.
 */
function smg_handle_review_notice_action() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You are not allowed to perform this action.', 'seo-magico' ), '', [ 'response' => 403 ] );
    }

    check_admin_referer( 'smg_review_notice_action' );

    $action  = isset( $_GET['dismiss_action'] ) ? sanitize_key( wp_unslash( $_GET['dismiss_action'] ) ) : 'dismiss';
    $user_id = get_current_user_id();

    if ( 'later' === $action ) {
        update_user_meta( $user_id, '_smg_review_notice_dismissed', time() + ( 30 * DAY_IN_SECONDS ) );
    } elseif ( in_array( $action, [ 'done', 'review' ], true ) ) {
        if ( ! function_exists( 'smg_mark_review_notice_completed' ) || ! smg_mark_review_notice_completed( $user_id ) ) {
            wp_die( esc_html__( 'SEO Magic could not save your review preference.', 'seo-magico' ), '', [ 'response' => 500 ] );
        }
    } else {
        update_user_meta( $user_id, '_smg_review_notice_dismissed', '1' );
    }

    if ( 'review' === $action ) {
        wp_redirect( esc_url_raw( 'https://wordpress.org/support/plugin/seo-magico/reviews/' ) );
        exit;
    }

    $redirect = wp_get_referer();
    if ( ! $redirect ) {
        $redirect = admin_url( 'admin.php?page=seo-magico' );
    }

    wp_safe_redirect( $redirect );
    exit;
}
add_action( 'admin_post_smg_review_notice_action', 'smg_handle_review_notice_action' );
