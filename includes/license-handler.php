<?php
/**
 * SEO Magic License Handler (Secure Proxy Version)
 *
 * @package SEO_Magic
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get allowed product IDs.
 */
function smg_get_allowed_products() {
	return [
		'71',   // Personal License
		'348',  // Agency License
	];
}

// Security constants
define( 'SMG_STATUS_OPTION_NAME', 'smg_core_data_hash' );
define( 'SMG_VALID_HASH', 'e2a9f2a6b5c29f3' );

/**
 * Checks if the PRO license is active.
 */
function smg_is_pro_active() {
	$status = get_option( SMG_STATUS_OPTION_NAME, 'invalid' );
	return apply_filters( 'smg_is_pro_active', ( $status === SMG_VALID_HASH ) );
}

// --- Menu & Settings ---

add_action( 'admin_menu', 'smg_register_license_page', 99 );

function smg_register_license_page() {
	add_submenu_page(
		'seo-magico',
		__( 'License', 'seo-magico' ),
		__( 'License', 'seo-magico' ),
		'manage_options',
		'smg-license',
		'smg_render_license_page_html'
	);
}

add_action( 'admin_init', 'smg_register_license_settings' );
function smg_register_license_settings() {
	register_setting( 'smg_license_options', 'smg_license_key', 'smg_sanitize_license_key' );

	// Listen for activation/deactivation actions here (before headers are sent)
	if ( isset( $_POST['smg_activate_license'] ) ) {
		smg_activate_license();
	} elseif ( isset( $_POST['smg_deactivate_license'] ) ) {
		smg_deactivate_license();
	}
}

function smg_sanitize_license_key( $key ) {
	return sanitize_text_field( trim( $key ) );
}

/**
 * Call the Proxy on seomagic.click
 */
function smg_call_proxy_api( $action_type, $license_key ) {
	// URL del Proxy
	$proxy_url = 'https://seomagic.click/wp-json/seomg-proxy/v1/manage';

	$args = [
		'method'    => 'POST',
		'timeout'   => 30,
		'sslverify' => true, // SSL Activado correctamente para el repo
		'headers'   => [ 'Content-Type' => 'application/json' ],
		'body'      => wp_json_encode( [
			'license_key' => $license_key,
			'action_type' => $action_type,
		] ),
	];

	return wp_remote_request( $proxy_url, $args );
}

/**
 * Activation Logic
 */
function smg_activate_license() {
	if ( ! isset( $_POST['smg_license_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['smg_license_nonce'] ), 'smg_license_nonce' ) ) {
		return;
	}

	$license_key = isset( $_POST['smg_license_key'] ) ? smg_sanitize_license_key( wp_unslash( $_POST['smg_license_key'] ) ) : '';

	if ( empty( $license_key ) ) {
		update_option( 'smg_license_error_message', __( 'Please enter a license key.', 'seo-magico' ) );
		return;
	}

	// Save key temporarily to try activation
	update_option( 'smg_license_key', $license_key );

	$response = smg_call_proxy_api( 'activate', $license_key );

	if ( is_wp_error( $response ) ) {
		update_option( 'smg_license_error_message', 'Connection Error: ' . $response->get_error_message() );
		return;
	}

	$body = wp_remote_retrieve_body( $response );
	$data = json_decode( $body, true );

	if ( isset( $data['success'] ) && true === $data['success'] ) {

		$product_id_returned = isset( $data['data']['productId'] ) ? $data['data']['productId'] : 0;
		$allowed_products    = smg_get_allowed_products();

		if ( in_array( (string) $product_id_returned, $allowed_products, true ) ) {
			update_option( SMG_STATUS_OPTION_NAME, SMG_VALID_HASH );
			update_option( 'smg_active_product_id', $product_id_returned );
			delete_option( 'smg_license_error_message' );

			wp_safe_redirect( admin_url( 'admin.php?page=smg-license&activated=true' ) );
			exit;
		} else {
			update_option( 'smg_license_error_message', __( 'License is valid but belongs to a different product.', 'seo-magico' ) );
		}

	} else {
		$msg = isset( $data['message'] ) ? $data['message'] : __( 'Invalid license or server error.', 'seo-magico' );
		update_option( SMG_STATUS_OPTION_NAME, 'error' );
		update_option( 'smg_license_error_message', $msg );
	}
}

/**
 * Deactivation Logic
 */
function smg_deactivate_license() {
	if ( ! isset( $_POST['smg_license_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['smg_license_nonce'] ), 'smg_license_nonce' ) ) {
		return;
	}

	$license_key = get_option( 'smg_license_key' );
	if ( ! empty( $license_key ) ) {
		smg_call_proxy_api( 'deactivate', $license_key );
	}
	update_option( SMG_STATUS_OPTION_NAME, 'revoked' );
	delete_option( 'smg_active_product_id' );
	delete_option( 'smg_license_error_message' );
}

/**
 * Daily Check
 */
add_action( 'admin_init', function() {
	if ( ! wp_next_scheduled( 'smg_daily_license_check' ) ) {
		wp_schedule_event( time(), 'daily', 'smg_daily_license_check' );
	}
});

add_action( 'smg_daily_license_check', 'smg_run_daily_license_check' );
function smg_run_daily_license_check() {
	$license_key = get_option( 'smg_license_key' );
	if ( empty( $license_key ) || ! smg_is_pro_active() ) {
		return;
	}

	$response = smg_call_proxy_api( 'check', $license_key );
	if ( is_wp_error( $response ) ) {
		return;
	}

	// Optional: Handle validation logic here if response says invalid.
}

// --- HTML UI ---

function smg_render_license_page_html() {
	$license_key    = get_option( 'smg_license_key', '' );
	$is_active      = smg_is_pro_active();
	$active_product = get_option( 'smg_active_product_id', 'Unknown' );

	$theme       = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class = ( 'dark' === $theme ) ? 'smg-dark-theme' : 'smg-light-theme';
	$icon_svg    = ( 'dark' === $theme ) ? 'sun.svg' : 'moon.svg';

	$base_url = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__ ) );
	$icon_url = $base_url . 'assets/images/' . $icon_svg;
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php if ( function_exists( 'smg_render_plugin_header_banner' ) ) { smg_render_plugin_header_banner(); } ?>

		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'License Activation', 'seo-magico' ); ?></h1>
			<div class="smg-header-controls">
				<button class="smg-theme-switcher" id="smg-theme-toggle"><img src="<?php echo esc_url( $icon_url ); ?>" width="20"></button>
			</div>
		</div>

		<?php if ( get_option( 'smg_license_error_message' ) ) : ?>
			<div class="notice notice-error is-dismissible smg-notice-error" style="margin-left: 0; margin-bottom: 20px;">
				<p><strong><?php esc_html_e( 'Error:', 'seo-magico' ); ?></strong> <?php echo esc_html( get_option( 'smg_license_error_message' ) ); ?></p>
			</div>
			<?php delete_option( 'smg_license_error_message' ); ?>
		<?php endif; ?>

		<?php if ( isset( $_GET['activated'] ) && 'true' === $_GET['activated'] ) : ?>
			<div class="notice notice-success is-dismissible smg-notice-success" style="margin-left: 0; margin-bottom: 20px;">
				<p><strong><?php esc_html_e( 'License activated successfully!', 'seo-magico' ); ?></strong></p>
			</div>
		<?php endif; ?>

		<div class="smg-card">
			<div class="smg-license-header" style="display: flex; justify-content: space-between; align-items: center;">
				<div>
					<h2 style="margin:0;"><?php esc_html_e( 'SEO Magic PRO', 'seo-magico' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Enter your license key to unlock PRO features.', 'seo-magico' ); ?></p>
				</div>
				<div class="smg-license-badge">
					<?php if ( $is_active ) : ?>
						<span style="background: #d4edda; color: #155724; padding: 5px 15px; border-radius: 20px; font-weight: bold;"><?php esc_html_e( 'ACTIVE', 'seo-magico' ); ?></span>
					<?php else : ?>
						<span style="background: #f8d7da; color: #721c24; padding: 5px 15px; border-radius: 20px; font-weight: bold;"><?php esc_html_e( 'INACTIVE', 'seo-magico' ); ?></span>
					<?php endif; ?>
				</div>
			</div>
			<hr style="margin: 20px 0; border:0; border-top:1px solid #eee;">

			<form method="post" action="">
				<?php wp_nonce_field( 'smg_license_nonce', 'smg_license_nonce' ); ?>
				<div class="smg-field-group">
					<label class="smg-label-strong" style="display:block; margin-bottom:8px; font-weight:600;"><?php esc_html_e( 'License Key', 'seo-magico' ); ?></label>
					<?php if ( $is_active ) : ?>
						<div style="display: flex; gap: 10px;">
							<input type="password" value="<?php echo esc_attr( substr( $license_key, 0, 10 ) . '****************' ); ?>" class="large-text" disabled style="background: #f9f9f9; color: #888;" />
						</div>
						<p class="description" style="margin-top: 10px; color: green;">
							<?php
							/* translators: %s: Product ID associated with the license. */
							printf( esc_html__( 'Active for Product ID: %s', 'seo-magico' ), '<strong>' . esc_html( $active_product ) . '</strong>' );
							?>
						</p>
					<?php else : ?>
						<input type="text" name="smg_license_key" value="<?php echo esc_attr( $license_key ); ?>" class="large-text" placeholder="<?php esc_attr_e( 'Enter license key...', 'seo-magico' ); ?>" />
					<?php endif; ?>
				</div>

				<div class="smg-form-actions" style="margin-top: 20px;">
					<?php if ( $is_active ) : ?>
						<input type="submit" name="smg_deactivate_license" class="button button-secondary" value="<?php esc_attr_e( 'Deactivate License', 'seo-magico' ); ?>" onclick="return confirm('<?php esc_attr_e( 'Are you sure? PRO features will be locked.', 'seo-magico' ); ?>');" style="color: #b32d2e; border-color: #b32d2e;" />
					<?php else : ?>
						<input type="submit" name="smg_activate_license" class="smg-button-gradient" value="<?php esc_attr_e( 'Activate License', 'seo-magico' ); ?>" style="border:none; padding: 10px 25px; font-size: 14px; cursor: pointer; color: white; border-radius: 4px;" />
						<span style="color: #ccc; margin: 0 10px;">|</span>
						<a href="https://seomagic.click" target="_blank" style="text-decoration: none; font-weight: 600;">
							<?php esc_html_e( 'Get a License Key', 'seo-magico' ); ?> &rarr;
						</a>
					<?php endif; ?>
				</div>
			</form>
		</div>
	</div>
	<?php
}