<?php
/**
 * SEO Magic core module: Seo Integrations.
 *
 * SEO provider detection, AIOSEO access and provider meta-key mapping.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function smg_get_raster_image_mime_types() {
	$mimes       = get_allowed_mime_types();
	$image_mimes = [];
	foreach ( $mimes as $type => $mime ) {
		if ( strpos( $mime, 'image/' ) === 0 && 'image/svg+xml' !== $mime && 'image/gif' !== $mime ) {
			$image_mimes[] = $mime;
		}
	}

	if ( empty( $image_mimes ) ) {
		$image_mimes = [ 'image/jpeg', 'image/png', 'image/webp' ];
	}

	// Keep existing AVIF attachments visible even on installations where AVIF
	// uploads were enabled by another plugin or on a previous server. The AI
	// preparation layer converts AVIF to a temporary JPEG before analysis.
	$image_mimes[] = 'image/avif';

	return array_values( array_unique( $image_mimes ) );
}

if ( ! function_exists( 'smg_get_supported_seo_plugins' ) ) {
	function smg_get_supported_seo_plugins() {
		return [
			'yoast'    => [ 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ],
			'rankmath' => [ 'seo-by-rank-math/rank-math.php' ],
			'aioseo'   => [
				'all-in-one-seo-pack/all_in_one_seo_pack.php',
				'all-in-one-seo-pack-pro/all_in_one_seo_pack.php',
				'all-in-one-seo-pro/all_in_one_seo_pack.php',
			],
		];
	}
}

if ( ! function_exists( 'smg_get_active_seo_integrations' ) ) {
	function smg_get_active_seo_integrations() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			return [];
		}

		$active_integrations = [];
		foreach ( smg_get_supported_seo_plugins() as $slug => $plugin_paths ) {
			foreach ( $plugin_paths as $plugin_path ) {
				$is_active = is_plugin_active( $plugin_path );
				if ( ! $is_active && function_exists( 'is_plugin_active_for_network' ) ) {
					$is_active = is_plugin_active_for_network( $plugin_path );
				}

				if ( $is_active ) {
					$active_integrations[] = $slug;
					break;
				}
			}
		}

		return array_values( array_unique( $active_integrations ) );
	}
}

if ( ! function_exists( 'smg_get_active_seo_integration' ) ) {
	function smg_get_active_seo_integration() {
		$options            = get_option( 'smg_settings', [] );
		$allowed_integrations = [ 'yoast', 'rankmath', 'aioseo' ];
		$saved_integration  = isset( $options['integration'] ) && in_array( $options['integration'], $allowed_integrations, true )
			? $options['integration']
			: '';
		$active_integrations = smg_get_active_seo_integrations();

		if ( $saved_integration && in_array( $saved_integration, $active_integrations, true ) ) {
			return $saved_integration;
		}

		if ( 1 === count( $active_integrations ) ) {
			return $active_integrations[0];
		}

		// With several SEO plugins active, never guess which provider owns the metadata.
		// The saved provider remains authoritative only while that provider is active.
		if ( count( $active_integrations ) > 1 ) {
			return '';
		}

		return '';
	}
}

/** Metadata has a native storage backend only when no supported provider is active. */
function smg_get_metadata_provider() {
	$provider = smg_get_active_seo_integration();
	return $provider ?: ( empty( smg_get_active_seo_integrations() ) ? 'standalone' : '' );
}

if ( ! function_exists( 'smg_get_seo_integration_labels' ) ) {
	function smg_get_seo_integration_labels() {
		return [
			'yoast'    => 'Yoast SEO',
			'rankmath' => 'Rank Math',
			'aioseo'   => 'All in One SEO',
		];
	}
}

if ( ! function_exists( 'smg_maybe_show_seo_provider_conflict_notice' ) ) {
	function smg_maybe_show_seo_provider_conflict_notice() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$active = smg_get_active_seo_integrations();
		if ( count( $active ) < 2 ) {
			return;
		}

		$labels = smg_get_seo_integration_labels();
		$names  = array_map(
			static function( $slug ) use ( $labels ) {
				return isset( $labels[ $slug ] ) ? $labels[ $slug ] : $slug;
			},
			$active
		);

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: active SEO plugin names. */
					__( 'SEO Magic detected multiple active SEO plugins (%s). Select the intended provider in SEO Magic settings before generating or saving metadata. SEO Magic will not guess a provider.', 'seo-magico' ),
					implode( ', ', $names )
				)
			)
		);
	}
}
add_action( 'admin_notices', 'smg_maybe_show_seo_provider_conflict_notice' );

if ( ! function_exists( 'smg_get_aioseo_column_mapping' ) ) {
	function smg_get_aioseo_column_mapping() {
		return [
			'meta_title'          => 'title',
			'meta_description'    => 'description',
			'og_title'            => 'og_title',
			'og_description'      => 'og_description',
			'twitter_title'       => 'twitter_title',
			'twitter_description' => 'twitter_description',
		];
	}
}

if ( ! function_exists( 'smg_get_aioseo_row_for_post' ) ) {
	function smg_get_aioseo_row_for_post( $post_id ) {
		global $wpdb;

		static $table_exists = null;
		static $rows_cache = [];

		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return [];
		}

		if ( null === $table_exists ) {
			$table_name   = $wpdb->prefix . 'aioseo_posts';
			$table_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) ) === $table_name );
		}

		if ( ! $table_exists ) {
			return [];
		}

		if ( array_key_exists( $post_id, $rows_cache ) ) {
			return $rows_cache[ $post_id ];
		}

		$table_name = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT title, description, og_title, og_description, twitter_title, twitter_description FROM {$table_name} WHERE post_id = %d", $post_id ), ARRAY_A );
		$rows_cache[ $post_id ] = is_array( $row ) ? $row : [];

		return $rows_cache[ $post_id ];
	}
}

if ( ! function_exists( 'smg_get_seo_meta_value' ) ) {
	function smg_get_seo_meta_value( $post_id, $clean_name, $integration = null ) {
		$integration = $integration ?? smg_get_metadata_provider();
		$meta_keys   = smg_get_seo_meta_keys( $integration );

		if ( ! isset( $meta_keys[ $clean_name ] ) ) {
			return '';
		}

		$meta_value = get_post_meta( $post_id, $meta_keys[ $clean_name ], true );
		if ( 'yoast' === $integration ) {
			$legacy_keys = smg_get_yoast_legacy_description_keys();
			if ( isset( $legacy_keys[ $clean_name ] ) && ! metadata_exists( 'post', $post_id, $meta_keys[ $clean_name ] ) ) {
				$meta_value = get_post_meta( $post_id, $legacy_keys[ $clean_name ], true );
			}
		}
		if ( is_string( $meta_value ) && '' !== trim( $meta_value ) ) {
			return $meta_value;
		}

		if ( 'aioseo' !== $integration ) {
			return is_string( $meta_value ) ? $meta_value : '';
		}

		$column_mapping = smg_get_aioseo_column_mapping();
		if ( ! isset( $column_mapping[ $clean_name ] ) ) {
			return is_string( $meta_value ) ? $meta_value : '';
		}

		$aioseo_row = smg_get_aioseo_row_for_post( $post_id );
		$column     = $column_mapping[ $clean_name ];

		if ( isset( $aioseo_row[ $column ] ) && null !== $aioseo_row[ $column ] ) {
			return (string) $aioseo_row[ $column ];
		}

		return is_string( $meta_value ) ? $meta_value : '';
	}
}

if ( ! function_exists( 'smg_normalize_seo_fields_to_check' ) ) {
	function smg_normalize_seo_fields_to_check( $keys, $integration ) {
		$meta_keys   = smg_get_seo_meta_keys( $integration );
		$normalized  = [];

		if ( is_null( $keys ) ) {
			return $meta_keys;
		}

		foreach ( (array) $keys as $maybe_clean_name => $maybe_db_key ) {
			if ( is_string( $maybe_clean_name ) && isset( $meta_keys[ $maybe_clean_name ] ) ) {
				$normalized[ $maybe_clean_name ] = $meta_keys[ $maybe_clean_name ];
				continue;
			}

			$clean_name = array_search( $maybe_db_key, $meta_keys, true );
			if ( false !== $clean_name ) {
				$normalized[ $clean_name ] = $maybe_db_key;
			}
		}

		return $normalized;
	}
}

function smg_get_seo_meta_keys( $integration ) {
	if ( 'standalone' === $integration ) {
		return [
			'meta_title'          => '_smg_native_meta_title',
			'meta_description'    => '_smg_native_meta_description',
			'og_title'            => '_smg_native_og_title',
			'og_description'      => '_smg_native_og_description',
			'twitter_title'       => '_smg_native_twitter_title',
			'twitter_description' => '_smg_native_twitter_description',
		];
	} elseif ( 'yoast' === $integration ) {
		return [
			'meta_title'          => '_yoast_wpseo_title',
			'meta_description'    => '_yoast_wpseo_metadesc',
			'og_title'            => '_yoast_wpseo_opengraph-title',
			'og_description'      => '_yoast_wpseo_opengraph-description',
			'twitter_title'       => '_yoast_wpseo_twitter-title',
			'twitter_description' => '_yoast_wpseo_twitter-description',
		];
	} elseif ( 'rankmath' === $integration ) {
		return [
			'meta_title'          => 'rank_math_title',
			'meta_description'    => 'rank_math_description',
			'og_title'            => 'rank_math_facebook_title',
			'og_description'      => 'rank_math_facebook_description',
			'twitter_title'       => 'rank_math_twitter_title',
			'twitter_description' => 'rank_math_twitter_description',
		];
	} elseif ( 'aioseo' === $integration ) {
		return [
			'meta_title'          => '_aioseo_title',
			'meta_description'    => '_aioseo_description',
			'og_title'            => '_aioseo_og_title',
			'og_description'      => '_aioseo_og_description',
			'twitter_title'       => '_aioseo_twitter_title',
			'twitter_description' => '_aioseo_twitter_description',
		];
	}
	return [];
}


/** Historical misspellings written by SEO Magic, not by Yoast. */
function smg_get_yoast_legacy_description_keys() {
	return [
		'og_description'      => '_yoast_wpseo_opengraph-desc',
		'twitter_description' => '_yoast_wpseo_twitter-desc',
	];
}
