<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

add_action( 'admin_menu', 'smg_create_admin_menu' );

function smg_create_admin_menu() {
	$admin_capability = function_exists( 'smg_get_admin_capability' ) ? smg_get_admin_capability() : 'manage_options';
	$new_svg_string = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 354 365.8" fill="#F7345E"><path d="M173.98 42.45c-26.22,81.72 -83.04,134.24 -156.48,159.32 81.72,26.22 134.5,85.62 159.58,159.06 26.22,-81.72 85.85,-136.31 159.29,-161.39 -81.72,-26.22 -137.31,-83.55 -162.39,-156.99z"/><path d="M312.6 265.62c-4.71,14.71 -14.94,24.16 -28.15,28.67 14.7,4.72 24.2,15.4 28.71,28.62 4.72,-14.71 15.45,-24.53 28.66,-29.04 -14.7,-4.72 -24.7,-15.03 -29.22,-28.25z"/><path d="M45.81 54.61c-5.92,18.43 -18.74,30.28 -35.3,35.93 18.43,5.92 30.34,19.32 35.99,35.88 5.92,-18.43 19.37,-30.74 35.93,-36.4 -18.43,-5.92 -30.97,-18.85 -36.62,-35.41z"/><path d="M117.01 6.83c-2.65,8.25 -8.38,13.55 -15.79,16.08 8.25,2.65 13.57,8.64 16.1,16.05 2.65,-8.25 8.67,-13.76 16.08,-16.29 -8.25,-2.64 -13.86,-8.43 -16.39,-15.84z"/><path d="M72.02 300.39c-2.23,6.96 -7.07,11.43 -13.32,13.56 6.95,2.23 11.45,7.29 13.58,13.54 2.23,-6.96 7.31,-11.6 13.56,-13.74 -6.95,-2.23 -11.69,-7.11 -13.82,-13.36z"/><path d="M251.55 320.68c-2.23,6.95 -7.07,11.42 -13.32,13.56 6.96,2.23 11.45,7.29 13.58,13.54 2.24,-6.96 7.31,-11.61 13.56,-13.74 -6.95,-2.23 -11.69,-7.11 -13.82,-13.36z"/></svg>';
	$icon_svg_base64 = 'data:image/svg+xml;base64,' . base64_encode( $new_svg_string );

	$dashboard_hook = add_menu_page(
		__( 'SEO Magic', 'seo-magico' ),
		__( 'SEO Magic', 'seo-magico' ),
		$admin_capability,
		'seo-magico',
		'smg_render_dashboard_page',
		$icon_svg_base64,
		81
	);

	if ( $dashboard_hook ) { add_action( 'load-' . $dashboard_hook, 'smg_welcome_auto_open' ); }

	add_submenu_page( 'seo-magico', __( 'Dashboard', 'seo-magico' ), __( 'Dashboard', 'seo-magico' ), $admin_capability, 'seo-magico', 'smg_render_dashboard_page' );
	add_submenu_page( 'seo-magico', __( 'Content Assistant', 'seo-magico' ), __( 'Content Assistant', 'seo-magico' ), $admin_capability, 'smg-assistant', 'smg_render_assistant_page' );
	add_submenu_page( 'seo-magico', __( 'Metadata SEO', 'seo-magico' ), __( 'Metadata SEO', 'seo-magico' ), $admin_capability, 'smg-posts', 'smg_render_posts_page' );
	add_submenu_page( 'seo-magico', __( 'Multimedia SEO', 'seo-magico' ), __( 'Multimedia SEO', 'seo-magico' ), $admin_capability, 'smg-media', 'smg_render_media_page' );
	add_submenu_page( 'seo-magico', __( 'Settings', 'seo-magico' ), __( 'Settings', 'seo-magico' ), $admin_capability, 'smg-settings', 'smg_render_settings_page' );

	$welcome_hook = add_submenu_page( 'seo-magico', __( 'Welcome', 'seo-magico' ), __( 'Welcome', 'seo-magico' ), $admin_capability, 'smg-welcome', 'smg_render_welcome_page', 0 );
	if ( $welcome_hook ) {
		add_action( 'load-' . $welcome_hook, static function () {
			remove_action( 'admin_notices', 'smg_display_review_notice' );
			// The same conflict is explained inline in setup, where it can be resolved.
			if ( 'active' === smg_welcome_state()['status'] && 1 === smg_welcome_state()['step'] ) {
				remove_action( 'admin_notices', 'smg_maybe_show_seo_provider_conflict_notice' );
			}
		} );
	}

	/**
	 * Allow add-ons to register their own SEO Magic submenu pages.
	 */
	do_action( 'smg_register_pro_admin_menu' );
	// Free-only installations also need a visible path to install and activate Pro.
	smg_register_license_entry();
}

/** Keep Welcome first after Free and older Pro add-ons finish registering/reordering menus. */
function smg_keep_welcome_first() {
	global $submenu;
	if ( empty( $submenu['seo-magico'] ) || ! is_array( $submenu['seo-magico'] ) ) {
		return;
	}
	foreach ( $submenu['seo-magico'] as $index => $item ) {
		if ( 'smg-welcome' === ( $item[2] ?? '' ) ) {
			unset( $submenu['seo-magico'][ $index ] );
			array_unshift( $submenu['seo-magico'], $item );
			return;
		}
	}
}
add_action( 'admin_menu', 'smg_keep_welcome_first', PHP_INT_MAX );

/** Register only a missing menu entry; the add-on owns all license mutations. */
function smg_register_license_entry() {
    global $submenu;
    foreach ( $submenu['seo-magico'] ?? [] as $item ) {
        if ( 'smg-license' === ( $item[2] ?? '' ) ) { return; }
    }
    $callback = function_exists( 'smg_render_license_page_html' ) ? 'smg_render_license_page_html' : 'smg_render_license_information_page';
    add_submenu_page( 'seo-magico', __( 'License', 'seo-magico' ), __( 'License', 'seo-magico' ), 'manage_options', 'smg-license', $callback );
}

function smg_render_license_information_page() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $theme = 'dark' === get_user_meta( get_current_user_id(), 'smg_admin_theme', true ) ? 'smg-welcome-dark' : '';
    ?>
    <div class="wrap smg-welcome <?php echo esc_attr( $theme ); ?>">
        <section class="smg-welcome-shell">
            <h1><?php esc_html_e( 'SEO Magic license', 'seo-magico' ); ?></h1>
            <p><?php esc_html_e( 'You are using SEO Magic Free. No license key is required for Free.', 'seo-magico' ); ?></p>
            <section class="smg-welcome-section"><h2><?php esc_html_e( 'Already have a Pro license?', 'seo-magico' ); ?></h2>
            <ol class="smg-welcome-steps"><li><?php esc_html_e( 'Download the Pro add-on ZIP from your purchase.', 'seo-magico' ); ?></li><li><?php esc_html_e( 'Upload and activate the Pro add-on in WordPress. Keep SEO Magic Free active.', 'seo-magico' ); ?></li><li><?php esc_html_e( 'Return to SEO Magic → License to enter your key.', 'seo-magico' ); ?></li></ol>
            <?php if ( current_user_can( 'install_plugins' ) ) : ?><a class="button smg-welcome-primary" href="<?php echo esc_url( admin_url( 'plugin-install.php?tab=upload' ) ); ?>"><?php esc_html_e( 'Upload Pro add-on', 'seo-magico' ); ?></a><?php endif; ?>
            <p><a href="<?php echo esc_url( smg_get_documentation_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the documentation', 'seo-magico' ); ?></a></p></section>
            <section class="smg-welcome-section"><h2><?php esc_html_e( 'Discover SEO Magic Pro', 'seo-magico' ); ?></h2><?php smg_welcome_render_checkout_plans(); ?></section>
        </section>
    </div>
    <?php
}

if ( ! function_exists( 'smg_render_plugin_header_banner' ) ) {
	function smg_render_plugin_header_banner() {
		$website_url = function_exists( 'smg_get_pro_upgrade_url' ) ? smg_get_pro_upgrade_url() : 'https://seomagic.click/pricing/';
		$docs_url    = function_exists( 'smg_get_documentation_url' ) ? smg_get_documentation_url() : 'https://seomagic.click/documentation/';
		$is_pro      = function_exists( 'smg_is_pro_active' ) && smg_is_pro_active();
		?>
		<div class="smg-top-banner">
			<div class="smg-top-banner-logo">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-magico' ) ); ?>" class="smg-logo-link-wrapper">
					<img src="<?php echo esc_url( SMG_PLUGIN_URL . 'assets/images/logo.svg' ); ?>" alt="SEO Magic Logo">
					<span>SEO Magic</span>
				</a>
			</div>
			<nav class="smg-top-banner-nav">
				<a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'seo-magico' ); ?></a>
				<?php if ( ! $is_pro ) : ?>
					<a href="<?php echo esc_url( $website_url ); ?>" class="smg-kofi-button smg-pro-link" target="_blank" rel="noopener noreferrer" style="background: #2271b1; color: white; display: inline-flex; align-items: center; padding: 5px 15px; border-radius: 4px; text-decoration: none; font-weight: 500;">
						<span><?php esc_html_e( 'Explore Pro', 'seo-magico' ); ?></span>
					</a>
				<?php endif; ?>
			</nav>
		</div>
		<?php
	}
}

if ( ! function_exists( 'smg_render_footer_review_banner' ) ) {
	/**
	 * Renders the review request banner at the bottom of pages.
	 */
	function smg_render_footer_review_banner() {
		if ( get_user_meta( get_current_user_id(), '_smg_footer_stars_dismissed', true ) ) {
			return;
		}

		$review_link = 'https://wordpress.org/support/plugin/seo-magico/reviews';
		?>
		<div id="smg-footer-rating" class="smg-footer-rating">
			<div class="smg-footer-rating__inner">
				<span><?php echo esc_html__( 'If you like our plugin, a', 'seo-magico' ); ?></span>
				<a href="<?php echo esc_url( $review_link ); ?>" target="_blank" rel="noopener" class="smg-footer-rating__stars" data-action="review" aria-label="<?php esc_attr_e( 'Leave a 5-star review', 'seo-magico' ); ?>"><span aria-hidden="true">&#9733;&#9733;&#9733;&#9733;&#9733;</span></a>
				<span><?php echo esc_html__( 'will help us a lot, thanks in advance!', 'seo-magico' ); ?></span>
			</div>
		</div>
		<?php
	}
}
