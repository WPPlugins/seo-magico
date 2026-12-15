<?php
/**
 * SEO Magic core module: Security Secrets.
 *
 * Secret storage and encrypted Gemini credential handling.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'SMG_STATUS_OPTION_NAME' ) ) {
	define( 'SMG_STATUS_OPTION_NAME', 'smg_core_data_hash' );
}

if ( ! defined( 'SMG_VALID_HASH' ) ) {
	define( 'SMG_VALID_HASH', 'e2a9f2a6b5c29f3' );
}

if ( ! defined( 'SMG_PRO_LICENSE_STATE_OPTION' ) ) {
	define( 'SMG_PRO_LICENSE_STATE_OPTION', 'smg_pro_license_state' );
}


// =============================================================================
// SECRET STORAGE
// =============================================================================

if ( ! defined( 'SMG_ENCRYPTED_SECRET_PREFIX' ) ) {
	define( 'SMG_ENCRYPTED_SECRET_PREFIX', 'smgenc:v1:' );
}

if ( ! function_exists( 'smg_get_secret_encryption_key' ) ) {
	/**
	 * Derive a plugin-specific 256-bit encryption key from WordPress security keys.
	 *
	 * Rotating AUTH_KEY / SECURE_AUTH_KEY intentionally invalidates encrypted
	 * secrets. Administrators will then need to enter the Gemini API key again.
	 *
	 * @return string|WP_Error Binary 32-byte key or an error when WordPress keys are unavailable.
	 */
	function smg_get_secret_encryption_key() {
		$key_parts = [
			defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '',
			defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '',
			defined( 'LOGGED_IN_KEY' ) ? (string) LOGGED_IN_KEY : '',
			defined( 'NONCE_KEY' ) ? (string) NONCE_KEY : '',
		];
		$key_material = implode( '|', $key_parts );

		if ( '' === trim( str_replace( '|', '', $key_material ) ) ) {
			return new WP_Error(
				'smg_missing_wordpress_security_keys',
				__( 'SEO Magic could not encrypt the Gemini API key because the WordPress security keys are unavailable.', 'seo-magico' )
			);
		}

		return hash_hmac( 'sha256', 'seo-magico|gemini-api-key|v1', $key_material, true );
	}
}

if ( ! function_exists( 'smg_is_encrypted_secret' ) ) {
	function smg_is_encrypted_secret( $value ) {
		return is_string( $value ) && 0 === strpos( $value, SMG_ENCRYPTED_SECRET_PREFIX );
	}
}

if ( ! function_exists( 'smg_encrypt_secret' ) ) {
	/**
	 * Encrypt a secret with authenticated encryption.
	 *
	 * Sodium secretbox is preferred. AES-256-GCM is used when Sodium is not
	 * available. The encrypted payload is safe to store in wp_options.
	 *
	 * @param string $plaintext Secret value.
	 * @return string|WP_Error Encrypted envelope or an error.
	 */
	function smg_encrypt_secret( $plaintext ) {
		$plaintext = (string) $plaintext;

		if ( '' === $plaintext ) {
			return '';
		}

		$key = smg_get_secret_encryption_key();
		if ( is_wp_error( $key ) ) {
			return $key;
		}

		$payload = [ 'v' => 1 ];

		try {
			if (
				function_exists( 'sodium_crypto_secretbox' ) &&
				defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' )
			) {
				$nonce      = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$ciphertext = sodium_crypto_secretbox( $plaintext, $nonce, $key );
				$payload   += [
					'alg'   => 'sodium-secretbox',
					'nonce' => base64_encode( $nonce ),
					'ct'    => base64_encode( $ciphertext ),
				];
			} elseif (
				function_exists( 'openssl_encrypt' ) &&
				function_exists( 'openssl_get_cipher_methods' ) &&
				in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true )
			) {
				$iv         = random_bytes( 12 );
				$tag        = '';
				$aad        = 'seo-magico|smg_gemini_api_key|v1';
				$ciphertext = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16 );

				if ( false === $ciphertext || 16 !== strlen( $tag ) ) {
					return new WP_Error( 'smg_secret_encryption_failed', __( 'SEO Magic could not encrypt the Gemini API key.', 'seo-magico' ) );
				}

				$payload += [
					'alg' => 'aes-256-gcm',
					'iv'  => base64_encode( $iv ),
					'tag' => base64_encode( $tag ),
					'ct'  => base64_encode( $ciphertext ),
				];
			} else {
				return new WP_Error(
					'smg_crypto_unavailable',
					__( 'SEO Magic could not securely save the Gemini API key because this server has neither Sodium nor AES-256-GCM support.', 'seo-magico' )
				);
			}
		} catch ( Exception $exception ) {
			return new WP_Error( 'smg_secret_encryption_failed', __( 'SEO Magic could not encrypt the Gemini API key.', 'seo-magico' ) );
		} catch ( Error $error ) {
			return new WP_Error( 'smg_secret_encryption_failed', __( 'SEO Magic could not encrypt the Gemini API key.', 'seo-magico' ) );
		}

		$json = wp_json_encode( $payload );
		if ( false === $json ) {
			return new WP_Error( 'smg_secret_encryption_failed', __( 'SEO Magic could not encode the encrypted Gemini API key.', 'seo-magico' ) );
		}

		return SMG_ENCRYPTED_SECRET_PREFIX . base64_encode( $json );
	}
}

if ( ! function_exists( 'smg_decrypt_secret' ) ) {
	/**
	 * Decrypt and authenticate a secret produced by smg_encrypt_secret().
	 *
	 * @param string $stored_value Encrypted envelope.
	 * @return string|WP_Error Plaintext or an error.
	 */
	function smg_decrypt_secret( $stored_value ) {
		$stored_value = (string) $stored_value;

		if ( '' === $stored_value ) {
			return '';
		}
		if ( ! smg_is_encrypted_secret( $stored_value ) ) {
			return new WP_Error( 'smg_secret_not_encrypted', __( 'The stored Gemini API key is not encrypted.', 'seo-magico' ) );
		}

		$encoded = substr( $stored_value, strlen( SMG_ENCRYPTED_SECRET_PREFIX ) );
		$json    = base64_decode( $encoded, true );
		$payload = false !== $json ? json_decode( $json, true ) : null;

		if ( ! is_array( $payload ) || 1 !== (int) ( $payload['v'] ?? 0 ) || empty( $payload['alg'] ) || empty( $payload['ct'] ) ) {
			return new WP_Error( 'smg_secret_invalid_envelope', __( 'The encrypted Gemini API key has an invalid format.', 'seo-magico' ) );
		}

		$key = smg_get_secret_encryption_key();
		if ( is_wp_error( $key ) ) {
			return $key;
		}

		$ciphertext = base64_decode( (string) $payload['ct'], true );
		if ( false === $ciphertext ) {
			return new WP_Error( 'smg_secret_invalid_envelope', __( 'The encrypted Gemini API key has an invalid format.', 'seo-magico' ) );
		}

		try {
			if ( 'sodium-secretbox' === $payload['alg'] ) {
				if ( ! function_exists( 'sodium_crypto_secretbox_open' ) || empty( $payload['nonce'] ) ) {
					return new WP_Error( 'smg_crypto_unavailable', __( 'This server cannot decrypt the saved Gemini API key because Sodium is unavailable.', 'seo-magico' ) );
				}
				$nonce = base64_decode( (string) $payload['nonce'], true );
				if ( false === $nonce || ! defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) || SODIUM_CRYPTO_SECRETBOX_NONCEBYTES !== strlen( $nonce ) ) {
					return new WP_Error( 'smg_secret_invalid_envelope', __( 'The encrypted Gemini API key has an invalid format.', 'seo-magico' ) );
				}
				$plaintext = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );
			} elseif ( 'aes-256-gcm' === $payload['alg'] ) {
				if ( ! function_exists( 'openssl_decrypt' ) || empty( $payload['iv'] ) || empty( $payload['tag'] ) ) {
					return new WP_Error( 'smg_crypto_unavailable', __( 'This server cannot decrypt the saved Gemini API key because AES-256-GCM is unavailable.', 'seo-magico' ) );
				}
				$iv  = base64_decode( (string) $payload['iv'], true );
				$tag = base64_decode( (string) $payload['tag'], true );
				if ( false === $iv || false === $tag || 12 !== strlen( $iv ) || 16 !== strlen( $tag ) ) {
					return new WP_Error( 'smg_secret_invalid_envelope', __( 'The encrypted Gemini API key has an invalid format.', 'seo-magico' ) );
				}
				$plaintext = openssl_decrypt(
					$ciphertext,
					'aes-256-gcm',
					$key,
					OPENSSL_RAW_DATA,
					$iv,
					$tag,
					'seo-magico|smg_gemini_api_key|v1'
				);
			} else {
				return new WP_Error( 'smg_secret_unknown_algorithm', __( 'The encrypted Gemini API key uses an unsupported algorithm.', 'seo-magico' ) );
			}
		} catch ( Exception $exception ) {
			$plaintext = false;
		} catch ( Error $error ) {
			$plaintext = false;
		}

		if ( false === $plaintext ) {
			return new WP_Error(
				'smg_secret_decryption_failed',
				__( 'SEO Magic could not decrypt the saved Gemini API key. Re-enter it after checking the WordPress security keys.', 'seo-magico' )
			);
		}

		return (string) $plaintext;
	}
}

if ( ! function_exists( 'smg_get_encrypted_settings_secret_fields' ) ) {
	/**
	 * Secret fields stored inside the smg_settings option.
	 *
	 * @return string[]
	 */
	function smg_get_encrypted_settings_secret_fields() {
		return [ 'google_search_api_key', 'google_oauth_client_secret' ];
	}
}

if ( ! function_exists( 'smg_decrypt_settings_secrets_for_runtime' ) ) {
	/**
	 * Decrypt nested settings secrets after WordPress reads smg_settings.
	 *
	 * This keeps the public runtime shape backward-compatible for SEO Magic Pro
	 * while ensuring the database stores only encrypted secret values.
	 *
	 * @param mixed $options Stored settings value.
	 * @return mixed Runtime settings with secret fields decrypted.
	 */
	function smg_decrypt_settings_secrets_for_runtime( $options ) {
		if ( ! is_array( $options ) ) {
			return $options;
		}

		$had_error = false;
		foreach ( smg_get_encrypted_settings_secret_fields() as $field ) {
			if ( empty( $options[ $field ] ) || ! smg_is_encrypted_secret( $options[ $field ] ) ) {
				continue;
			}

			$decrypted = smg_decrypt_secret( $options[ $field ] );
			if ( is_wp_error( $decrypted ) ) {
				$had_error         = true;
				$options[ $field ] = '';
				set_transient( 'smg_settings_secret_decryption_error', $decrypted->get_error_message(), DAY_IN_SECONDS );
				continue;
			}

			$options[ $field ] = trim( (string) $decrypted );
		}

		if ( ! $had_error ) {
			delete_transient( 'smg_settings_secret_decryption_error' );
		}

		return $options;
	}
}
add_filter( 'option_smg_settings', 'smg_decrypt_settings_secrets_for_runtime', 10, 1 );

if ( ! function_exists( 'smg_encrypt_settings_secrets_option_value' ) ) {
	/**
	 * Encrypt sensitive fields immediately before smg_settings is persisted.
	 *
	 * Returning the previous value on an encryption failure prevents a settings
	 * save from either leaking a plaintext credential or erasing a working one.
	 *
	 * @param mixed $new_value New settings value.
	 * @param mixed $old_value Previous runtime settings value.
	 * @return mixed
	 */
	function smg_encrypt_settings_secrets_option_value( $new_value, $old_value ) {
		if ( ! is_array( $new_value ) ) {
			return $new_value;
		}

		foreach ( smg_get_encrypted_settings_secret_fields() as $field ) {
			if ( ! array_key_exists( $field, $new_value ) ) {
				continue;
			}

			$secret = is_scalar( $new_value[ $field ] ) ? trim( sanitize_text_field( (string) $new_value[ $field ] ) ) : '';
			if ( '' === $secret || smg_is_encrypted_secret( $secret ) ) {
				$new_value[ $field ] = $secret;
				continue;
			}

			$encrypted = smg_encrypt_secret( $secret );
			if ( is_wp_error( $encrypted ) ) {
				set_transient( 'smg_settings_secret_decryption_error', $encrypted->get_error_message(), DAY_IN_SECONDS );
				return $old_value;
			}

			$new_value[ $field ] = $encrypted;
		}

		delete_transient( 'smg_settings_secret_decryption_error' );
		return $new_value;
	}
}
add_filter( 'pre_update_option_smg_settings', 'smg_encrypt_settings_secrets_option_value', 10, 2 );

if ( ! function_exists( 'smg_maybe_migrate_settings_secrets' ) ) {
	/**
	 * One-time migration for Google secrets saved in plaintext by older releases.
	 */
	function smg_maybe_migrate_settings_secrets() {
		if ( get_option( 'smg_settings_secrets_migrated_v1', false ) ) {
			return;
		}

		$options    = get_option( 'smg_settings', [] );
		$has_secret = false;
		if ( is_array( $options ) ) {
			foreach ( smg_get_encrypted_settings_secret_fields() as $field ) {
				if ( ! empty( $options[ $field ] ) ) {
					$has_secret = true;
					break;
				}
			}
		}

		if ( ! $has_secret || update_option( 'smg_settings', $options ) ) {
			add_option( 'smg_settings_secrets_migrated_v1', '1', '', 'no' );
		}
	}
}
add_action( 'admin_init', 'smg_maybe_migrate_settings_secrets', 2 );


// =============================================================================
// ENCRYPTED STRUCTURED SECRETS (GOOGLE OAUTH + PRO LICENSE)
// =============================================================================

if ( ! function_exists( 'smg_decrypt_secret_array_fields' ) ) {
	/**
	 * Decrypt selected fields inside a structured option while keeping the
	 * runtime option shape backward compatible.
	 *
	 * @param mixed    $value           Stored option value.
	 * @param string[] $secret_fields   Keys that contain encrypted secrets.
	 * @param string   $error_transient Transient used to surface crypto errors.
	 * @return mixed
	 */
	function smg_decrypt_secret_array_fields( $value, $secret_fields, $error_transient ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$had_error = false;
		foreach ( (array) $secret_fields as $field ) {
			if ( empty( $value[ $field ] ) || ! smg_is_encrypted_secret( $value[ $field ] ) ) {
				continue;
			}

			$decrypted = smg_decrypt_secret( $value[ $field ] );
			if ( is_wp_error( $decrypted ) ) {
				$had_error       = true;
				$value[ $field ] = '';
				set_transient( $error_transient, $decrypted->get_error_message(), DAY_IN_SECONDS );
				continue;
			}

			$value[ $field ] = (string) $decrypted;
		}

		if ( ! $had_error ) {
			delete_transient( $error_transient );
		}

		return $value;
	}
}

if ( ! function_exists( 'smg_encrypt_secret_array_fields' ) ) {
	/**
	 * Encrypt selected fields before a structured option reaches the database.
	 * On crypto failure the previous value is re-encrypted when possible; if no
	 * secure representation can be produced, the secret fields are removed
	 * rather than written as plaintext.
	 *
	 * @param mixed    $new_value       New option value.
	 * @param mixed    $old_value       Previous runtime option value.
	 * @param string[] $secret_fields   Secret keys.
	 * @param string   $error_transient Transient used to surface crypto errors.
	 * @return mixed
	 */
	function smg_encrypt_secret_array_fields( $new_value, $old_value, $secret_fields, $error_transient ) {
		if ( ! is_array( $new_value ) ) {
			return $new_value;
		}

		$had_error = false;
		foreach ( (array) $secret_fields as $field ) {
			if ( ! array_key_exists( $field, $new_value ) ) {
				continue;
			}

			$secret = is_scalar( $new_value[ $field ] ) ? trim( (string) $new_value[ $field ] ) : '';
			if ( '' === $secret || smg_is_encrypted_secret( $secret ) ) {
				$new_value[ $field ] = $secret;
				continue;
			}

			$encrypted = smg_encrypt_secret( $secret );
			if ( is_wp_error( $encrypted ) ) {
				$had_error = true;
				set_transient( $error_transient, $encrypted->get_error_message(), DAY_IN_SECONDS );

				$old_secret = is_array( $old_value ) && isset( $old_value[ $field ] ) && is_scalar( $old_value[ $field ] )
					? trim( (string) $old_value[ $field ] )
					: '';
				if ( smg_is_encrypted_secret( $old_secret ) ) {
					$new_value[ $field ] = $old_secret;
				} elseif ( '' !== $old_secret ) {
					$old_encrypted = smg_encrypt_secret( $old_secret );
					$new_value[ $field ] = is_wp_error( $old_encrypted ) ? '' : $old_encrypted;
				} else {
					$new_value[ $field ] = '';
				}
				continue;
			}

			$new_value[ $field ] = $encrypted;
		}

		if ( ! $had_error ) {
			delete_transient( $error_transient );
		}
		return $new_value;
	}
}

if ( ! function_exists( 'smg_decrypt_google_oauth_tokens_for_runtime' ) ) {
	function smg_decrypt_google_oauth_tokens_for_runtime( $tokens ) {
		return smg_decrypt_secret_array_fields(
			$tokens,
			[ 'access_token', 'refresh_token' ],
			'smg_google_oauth_tokens_crypto_error'
		);
	}
}
add_filter( 'option_smg_google_oauth_tokens', 'smg_decrypt_google_oauth_tokens_for_runtime', 10, 1 );

if ( ! function_exists( 'smg_encrypt_google_oauth_tokens_option_value' ) ) {
	function smg_encrypt_google_oauth_tokens_option_value( $new_value, $old_value ) {
		return smg_encrypt_secret_array_fields(
			$new_value,
			$old_value,
			[ 'access_token', 'refresh_token' ],
			'smg_google_oauth_tokens_crypto_error'
		);
	}
}
add_filter( 'pre_update_option_smg_google_oauth_tokens', 'smg_encrypt_google_oauth_tokens_option_value', 10, 2 );

if ( ! function_exists( 'smg_maybe_migrate_google_oauth_tokens' ) ) {
	function smg_maybe_migrate_google_oauth_tokens() {
		if ( get_option( 'smg_google_oauth_tokens_migrated_v1', false ) ) {
			return;
		}

		$tokens = get_option( 'smg_google_oauth_tokens', [] );
		if ( ! is_array( $tokens ) || ( empty( $tokens['access_token'] ) && empty( $tokens['refresh_token'] ) ) ) {
			add_option( 'smg_google_oauth_tokens_migrated_v1', '1', '', 'no' );
			return;
		}

		// Re-saving through pre_update_option encrypts legacy plaintext tokens.
		update_option( 'smg_google_oauth_tokens', $tokens, 'no' );
		add_option( 'smg_google_oauth_tokens_migrated_v1', '1', '', 'no' );
	}
}
add_action( 'admin_init', 'smg_maybe_migrate_google_oauth_tokens', 3 );

if ( ! function_exists( 'smg_decrypt_license_key_for_runtime' ) ) {
	function smg_decrypt_license_key_for_runtime( $stored_value ) {
		$stored_value = is_scalar( $stored_value ) ? trim( (string) $stored_value ) : '';
		if ( '' === $stored_value || ! smg_is_encrypted_secret( $stored_value ) ) {
			return $stored_value;
		}

		$decrypted = smg_decrypt_secret( $stored_value );
		if ( is_wp_error( $decrypted ) ) {
			set_transient( 'smg_license_key_crypto_error', $decrypted->get_error_message(), DAY_IN_SECONDS );
			return '';
		}

		delete_transient( 'smg_license_key_crypto_error' );
		return trim( (string) $decrypted );
	}
}
add_filter( 'option_smg_license_key', 'smg_decrypt_license_key_for_runtime', 10, 1 );

if ( ! function_exists( 'smg_encrypt_license_key_option_value' ) ) {
	function smg_encrypt_license_key_option_value( $new_value, $old_value ) {
		$new_value = is_scalar( $new_value ) ? trim( sanitize_text_field( (string) $new_value ) ) : '';
		if ( '' === $new_value || smg_is_encrypted_secret( $new_value ) ) {
			return $new_value;
		}

		$encrypted = smg_encrypt_secret( $new_value );
		if ( ! is_wp_error( $encrypted ) ) {
			delete_transient( 'smg_license_key_crypto_error' );
			return $encrypted;
		}

		set_transient( 'smg_license_key_crypto_error', $encrypted->get_error_message(), DAY_IN_SECONDS );
		$old_value = is_scalar( $old_value ) ? trim( (string) $old_value ) : '';
		if ( smg_is_encrypted_secret( $old_value ) ) {
			return $old_value;
		}
		if ( '' !== $old_value ) {
			$old_encrypted = smg_encrypt_secret( $old_value );
			if ( ! is_wp_error( $old_encrypted ) ) {
				return $old_encrypted;
			}
		}

		// Fail closed: never persist a plaintext license key after crypto failure.
		return '';
	}
}
add_filter( 'pre_update_option_smg_license_key', 'smg_encrypt_license_key_option_value', 10, 2 );

if ( ! function_exists( 'smg_maybe_migrate_license_key_secret' ) ) {
	function smg_maybe_migrate_license_key_secret() {
		if ( get_option( 'smg_license_key_migrated_v1', false ) ) {
			return;
		}

		$license_key = get_option( 'smg_license_key', '' );
		if ( '' !== trim( (string) $license_key ) ) {
			// Re-saving through pre_update_option encrypts a legacy plaintext key.
			update_option( 'smg_license_key', $license_key, 'no' );
		}
		add_option( 'smg_license_key_migrated_v1', '1', '', 'no' );
	}
}
add_action( 'admin_init', 'smg_maybe_migrate_license_key_secret', 4 );

if ( ! function_exists( 'smg_get_masked_secret_placeholder' ) ) {
	/**
	 * Build a non-sensitive placeholder that confirms a secret is already saved.
	 *
	 * @param string $secret Plaintext runtime secret.
	 * @param string $fallback Placeholder used when no secret exists.
	 * @return string
	 */
	function smg_get_masked_secret_placeholder( $secret, $fallback = '' ) {
		$secret = trim( (string) $secret );
		if ( '' === $secret ) {
			return (string) $fallback;
		}

		$tail = strlen( $secret ) > 4 ? substr( $secret, -4 ) : $secret;
		return '••••••••' . $tail;
	}
}

if ( ! function_exists( 'smg_remove_legacy_gemini_key_from_settings' ) ) {
	function smg_remove_legacy_gemini_key_from_settings() {
		$options = get_option( 'smg_settings', [] );
		if ( is_array( $options ) && array_key_exists( 'smg_gemini_api_key', $options ) ) {
			unset( $options['smg_gemini_api_key'] );
			update_option( 'smg_settings', $options );
		}
	}
}

if ( ! function_exists( 'smg_encrypt_gemini_key_option_value' ) ) {
	/**
	 * Defense in depth: prevent any direct update_option() call from writing a
	 * plaintext Gemini API key, including code added in future versions.
	 *
	 * @param mixed $new_value New option value.
	 * @param mixed $old_value Existing option value.
	 * @return mixed Encrypted value, empty value, or the previous safe value.
	 */
	function smg_encrypt_gemini_key_option_value( $new_value, $old_value ) {
		$new_value = is_scalar( $new_value ) ? trim( sanitize_text_field( (string) $new_value ) ) : '';

		if ( '' === $new_value || smg_is_encrypted_secret( $new_value ) ) {
			return $new_value;
		}

		$encrypted = smg_encrypt_secret( $new_value );
		if ( is_wp_error( $encrypted ) ) {
			set_transient( 'smg_gemini_api_key_decryption_error', $encrypted->get_error_message(), DAY_IN_SECONDS );
			return smg_is_encrypted_secret( $old_value ) ? $old_value : '';
		}

		return $encrypted;
	}
}
add_filter( 'pre_update_option_smg_gemini_api_key', 'smg_encrypt_gemini_key_option_value', 10, 2 );

if ( ! function_exists( 'smg_store_gemini_api_key' ) ) {
	/**
	 * Sanitize and encrypt the Gemini API key before writing it to wp_options.
	 *
	 * @param string $api_key Plaintext API key.
	 * @return true|WP_Error True on success or an error when secure storage is unavailable.
	 */
	function smg_store_gemini_api_key( $api_key ) {
		$api_key = trim( sanitize_text_field( (string) $api_key ) );

		if ( '' === $api_key ) {
			delete_option( 'smg_gemini_api_key' );
			smg_remove_legacy_gemini_key_from_settings();
			delete_transient( 'smg_gemini_api_key_decryption_error' );
			return true;
		}

		$encrypted = smg_encrypt_secret( $api_key );
		if ( is_wp_error( $encrypted ) ) {
			set_transient( 'smg_gemini_api_key_decryption_error', $encrypted->get_error_message(), DAY_IN_SECONDS );
			return $encrypted;
		}

		update_option( 'smg_gemini_api_key', $encrypted, 'no' );
		smg_remove_legacy_gemini_key_from_settings();
		delete_transient( 'smg_gemini_api_key_decryption_error' );

		return true;
	}
}

if ( ! function_exists( 'smg_get_gemini_api_key' ) ) {
	/**
	 * Return the plaintext Gemini API key for internal use.
	 *
	 * Existing plaintext values are encrypted automatically the first time they
	 * are read. Legacy copies inside smg_settings are migrated and removed.
	 *
	 * @return string Plaintext key, or an empty string when unavailable.
	 */
	function smg_get_gemini_api_key() {
		$stored_value = get_option( 'smg_gemini_api_key', '' );

		if ( is_string( $stored_value ) && '' !== trim( $stored_value ) ) {
			if ( smg_is_encrypted_secret( $stored_value ) ) {
				$decrypted = smg_decrypt_secret( $stored_value );
				if ( is_wp_error( $decrypted ) ) {
					set_transient( 'smg_gemini_api_key_decryption_error', $decrypted->get_error_message(), DAY_IN_SECONDS );
					return '';
				}
				delete_transient( 'smg_gemini_api_key_decryption_error' );
				return trim( $decrypted );
			}

			// Automatic one-time migration from the pre-1.7.3 plaintext option.
			$legacy_key = trim( sanitize_text_field( $stored_value ) );
			if ( '' !== $legacy_key ) {
				$migration_result = smg_store_gemini_api_key( $legacy_key );
				if ( is_wp_error( $migration_result ) ) {
					// Fail closed: do not keep or use a plaintext credential.
					delete_option( 'smg_gemini_api_key' );
					return '';
				}
				return $legacy_key;
			}
		}

		$options = get_option( 'smg_settings', [] );
		if ( is_array( $options ) && ! empty( $options['smg_gemini_api_key'] ) ) {
			$legacy_key = (string) $options['smg_gemini_api_key'];
			if ( smg_is_encrypted_secret( $legacy_key ) ) {
				$decrypted = smg_decrypt_secret( $legacy_key );
				$legacy_key = is_wp_error( $decrypted ) ? '' : $decrypted;
			}
			$legacy_key = trim( sanitize_text_field( $legacy_key ) );
			if ( '' !== $legacy_key ) {
				$migration_result = smg_store_gemini_api_key( $legacy_key );
				if ( is_wp_error( $migration_result ) ) {
					// Fail closed: remove the legacy plaintext duplicate.
					smg_remove_legacy_gemini_key_from_settings();
					return '';
				}
				return $legacy_key;
			}
		}

		return '';
	}
}

// Gemini credential status is displayed inline in its settings field only.

if ( ! function_exists( 'smg_settings_secret_encryption_admin_notice' ) ) {
	function smg_settings_secret_encryption_admin_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$message = get_transient( 'smg_settings_secret_decryption_error' );
		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}
		?>
		<div class="notice notice-error">
			<p><strong><?php esc_html_e( 'SEO Magic could not securely access one of the saved Google credentials.', 'seo-magico' ); ?></strong></p>
			<p><?php esc_html_e( 'Open SEO Magic settings and enter that credential again before using the related integration.', 'seo-magico' ); ?></p>
		</div>
		<?php
	}
}
add_action( 'admin_notices', 'smg_settings_secret_encryption_admin_notice' );


if ( ! function_exists( 'smg_operational_secret_encryption_admin_notice' ) ) {
	function smg_operational_secret_encryption_admin_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$oauth_message   = get_transient( 'smg_google_oauth_tokens_crypto_error' );
		$license_message = get_transient( 'smg_license_key_crypto_error' );

		if ( is_string( $oauth_message ) && '' !== $oauth_message ) {
			?>
			<div class="notice notice-error">
				<p><strong><?php esc_html_e( 'SEO Magic could not securely access the saved Google authorization tokens.', 'seo-magico' ); ?></strong></p>
				<p><?php esc_html_e( 'Reconnect the Google account from Backlink Audit before using Search Console features.', 'seo-magico' ); ?></p>
			</div>
			<?php
		}

		if ( is_string( $license_message ) && '' !== $license_message ) {
			?>
			<div class="notice notice-error">
				<p><strong><?php esc_html_e( 'SEO Magic could not securely access the saved Pro license key.', 'seo-magico' ); ?></strong></p>
				<p><?php esc_html_e( 'Open SEO Magic → License and enter the license key again.', 'seo-magico' ); ?></p>
			</div>
			<?php
		}
	}
}
add_action( 'admin_notices', 'smg_operational_secret_encryption_admin_notice' );
