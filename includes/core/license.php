<?php
/**
 * SEO Magic core module: License.
 *
 * Free/Pro license state, feature gates and canonical plugin URLs.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'smg_get_current_license_domain' ) ) {
	function smg_get_current_license_domain() {
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$host = strtolower( trim( (string) $host ) );
		return preg_replace( '/^www\./', '', $host );
	}
}

if ( ! function_exists( 'smg_hash_license_key' ) ) {
	function smg_hash_license_key( $license_key ) {
		if ( defined( 'AUTH_KEY' ) || defined( 'AUTH_SALT' ) ) {
			$salt = ( defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '' ) . ( defined( 'AUTH_SALT' ) ? (string) AUTH_SALT : '' );
			return hash_hmac( 'sha256', trim( (string) $license_key ), $salt );
		}

		if ( function_exists( 'wp_salt' ) ) {
			return hash_hmac( 'sha256', trim( (string) $license_key ), wp_salt( 'auth' ) );
		}

		$salt = defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : ( defined( 'ABSPATH' ) ? ABSPATH : __DIR__ );
		return hash_hmac( 'sha256', trim( (string) $license_key ), $salt );
	}
}

if ( ! function_exists( 'smg_get_pro_license_state' ) ) {
	function smg_get_pro_license_state() {
		$state = get_option( SMG_PRO_LICENSE_STATE_OPTION, [] );
		return is_array( $state ) ? $state : [];
	}
}

if ( ! function_exists( 'smg_update_pro_license_state' ) ) {
	function smg_update_pro_license_state( $state ) {
		$defaults = [
			'license_key_hash' => '',
			'status'           => 'inactive',
			'product'          => 'seo-magic-pro',
			'product_id'       => '',
			'domain'           => smg_get_current_license_domain(),
			'expires_at'       => '',
			'issued_at'        => '',
			'last_checked'     => current_time( 'mysql', true ),
			'signature'        => '',
			'legacy_migrated'  => false,
		];

		$state = wp_parse_args( is_array( $state ) ? $state : [], $defaults );
		unset( $state['license_key'] );

		update_option( SMG_PRO_LICENSE_STATE_OPTION, $state, 'no' );
		return $state;
	}
}

if ( ! function_exists( 'smg_verify_pro_license_signature' ) ) {
	/**
	 * Verify a server-provided license signature when one exists.
	 *
	 * Legacy license responses do not contain a signature and continue to rely on
	 * the validated remote response plus local hash/domain/product/expiry checks.
	 * If a future response contains a signature, it is never accepted by default:
	 * a verifier must explicitly return true through the filter below.
	 */
	function smg_verify_pro_license_signature( $state, $license_key ) {
		$state     = is_array( $state ) ? $state : [];
		$signature = trim( (string) ( $state['signature'] ?? '' ) );

		if ( '' === $signature ) {
			return true;
		}

		$verified = apply_filters( 'smg_verify_pro_license_signature', null, $state, $license_key, $signature );
		return true === $verified;
	}
}

if ( ! function_exists( 'smg_maybe_migrate_legacy_pro_state' ) ) {
	function smg_maybe_migrate_legacy_pro_state() {
		$state = smg_get_pro_license_state();
		if ( ! empty( $state ) ) {
			return $state;
		}

		$legacy_status = get_option( SMG_STATUS_OPTION_NAME, 'invalid' );
		$license_key   = get_option( 'smg_license_key', '' );

		if ( SMG_VALID_HASH !== $legacy_status || '' === trim( (string) $license_key ) ) {
			return [];
		}

		return smg_update_pro_license_state(
			[
				'license_key_hash' => smg_hash_license_key( $license_key ),
				'status'           => 'active',
				'product'          => 'seo-magic-pro',
				'product_id'       => get_option( 'smg_active_product_id', 'legacy' ),
				'domain'           => smg_get_current_license_domain(),
				'last_checked'     => '',
				'legacy_migrated'  => true,
			]
		);
	}
}

if ( ! function_exists( 'smg_free_is_pro_active_fallback' ) ) {
	function smg_free_is_pro_active_fallback() {
		// In isolated QA the Pro add-on must own authorization; no legacy fallback.
		if ( defined( 'SMG_VNEXT_PACKAGE' ) && true === SMG_VNEXT_PACKAGE ) return false;
		$state       = smg_maybe_migrate_legacy_pro_state();
		$license_key = get_option( 'smg_license_key', '' );
		$is_active   = false;

		if ( defined( 'SMG_PRO_ADDON_VERSION' ) && is_array( $state ) && 'active' === ( $state['status'] ?? '' ) && '' !== trim( (string) $license_key ) ) {
			$current_hash = smg_hash_license_key( $license_key );
			$stored_hash  = (string) ( $state['license_key_hash'] ?? '' );
			$legacy_hash  = hash( 'sha256', trim( (string) $license_key ) );
			$domain       = (string) ( $state['domain'] ?? '' );
			$expires_at   = (string) ( $state['expires_at'] ?? '' );
			$product_id   = (string) ( $state['product_id'] ?? '' );

			$is_active = true;

			if ( '' !== $stored_hash && ! hash_equals( $stored_hash, $current_hash ) && ! hash_equals( $stored_hash, $legacy_hash ) ) {
				$is_active = false;
			}

			if ( '' !== $domain && smg_get_current_license_domain() !== $domain ) {
				$is_active = false;
			}

			if ( '' !== $expires_at ) {
				$expires_ts = strtotime( $expires_at );
				if ( $expires_ts && $expires_ts < time() ) {
					$is_active = false;
				}
			}

			if ( '' !== $product_id && ! in_array( $product_id, [ '71', '348', 'legacy' ], true ) ) {
				$is_active = false;
			}

			if ( $is_active && ! smg_verify_pro_license_signature( $state, $license_key ) ) {
				$is_active = false;
			}
		}

		return (bool) apply_filters( 'smg_is_pro_active', $is_active, $state );
	}
}

/**
 * Register Free's compatibility fallback after other plugins have loaded.
 *
 * Pro 1.4.7.8 owns the canonical smg_is_pro_active() declaration. Defining
 * Free's fallback during file load causes a PHP redeclaration fatal when Pro
 * is active. If Pro is absent, Free still exposes the same compatibility API
 * after plugins_loaded so the rest of the Free UI can use its license state.
 */
if ( ! function_exists( 'smg_register_free_pro_active_fallback' ) ) {
	function smg_register_free_pro_active_fallback() {
		if ( function_exists( 'smg_is_pro_active' ) ) {
			return;
		}

		function smg_is_pro_active() {
			return smg_free_is_pro_active_fallback();
		}
	}
}
add_action( 'plugins_loaded', 'smg_register_free_pro_active_fallback', 30 );

if ( ! function_exists( 'smg_get_pro_required_error_payload' ) ) {
	function smg_get_pro_required_error_payload( $message = '' ) {
		$message = $message ? $message : __( 'This feature requires SEO Magic Pro.', 'seo-magico' );

		return [
			'error_code' => 'pro_required',
			'message'    => $message,
			'hint'       => __( 'Please activate a valid Pro license to use this feature.', 'seo-magico' ),
			'retryable'  => false,
		];
	}
}

if ( ! function_exists( 'smg_require_pro_ajax' ) ) {
	function smg_require_pro_ajax( $message = '' ) {
		if ( smg_is_pro_active() ) {
			return true;
		}

		$payload = smg_get_pro_required_error_payload( $message );
		$code    = defined( 'SMG_PRO_ADDON_VERSION' ) ? 'license_inactive' : 'pro_required';
		if ( function_exists( 'smg_send_ajax_error' ) ) {
			smg_send_ajax_error(
				new WP_Error(
					$code,
					$payload['message'],
					[ 'status' => 403, 'retryable' => false, 'request_id' => smg_ai_get_request_id() ]
				)
			);
		}

		wp_send_json_error( $payload, 403 );
	}
}

if ( ! function_exists( 'smg_require_pro_or_send_json_error' ) ) {
	function smg_require_pro_or_send_json_error( $message = '' ) {
		return smg_require_pro_ajax( $message );
	}
}


function smg_is_pro_version_active() {
	// Unified PRO check: use the secure license handler if available.
	if ( function_exists( 'smg_is_pro_active' ) ) {
		return (bool) smg_is_pro_active();
	}
	return false;
}

/**
 * Returns the canonical SEO Magic website URL used for documentation and commercial CTAs.
 *
 * @return string
 */
if ( ! function_exists( 'smg_get_pro_upgrade_url' ) ) {
	function smg_get_pro_upgrade_url() {
		return 'https://seomagic.click/pricing/';
	}
}

if ( ! function_exists( 'smg_get_documentation_url' ) ) {
	function smg_get_documentation_url() {
		return 'https://seomagic.click/documentation/';
	}
}

if ( ! function_exists( 'smg_get_gemini_api_documentation_url' ) ) {
	function smg_get_gemini_api_documentation_url() {
		return 'https://aistudio.google.com/apikey';
	}
}

if ( ! function_exists( 'smg_is_gemini_api_configured' ) ) {
	function smg_is_gemini_api_configured() {
		if ( function_exists( 'smg_get_gemini_api_validation_state' ) ) {
			$validation_state = smg_get_gemini_api_validation_state();
			return isset( $validation_state['status'] ) && 'valid' === $validation_state['status'];
		}

		return false;
	}
}

if ( ! function_exists( 'smg_get_settings_page_url' ) ) {
	function smg_get_settings_page_url() {
		return admin_url( 'admin.php?page=smg-settings' );
	}
}

