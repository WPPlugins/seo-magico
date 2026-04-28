<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}


if ( ! defined( 'SMG_STATUS_OPTION_NAME' ) ) {
	define( 'SMG_STATUS_OPTION_NAME', 'smg_core_data_hash' );
}

if ( ! defined( 'SMG_VALID_HASH' ) ) {
	define( 'SMG_VALID_HASH', 'e2a9f2a6b5c29f3' );
}

if ( ! function_exists( 'smg_is_pro_active' ) ) {
	function smg_is_pro_active() {
		$status    = get_option( SMG_STATUS_OPTION_NAME, 'invalid' );
		$is_active = ( $status === SMG_VALID_HASH );

		return (bool) apply_filters( 'smg_is_pro_active', $is_active );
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
		return 'https://seomagic.click/';
	}
}

if ( ! function_exists( 'smg_get_documentation_url' ) ) {
	function smg_get_documentation_url() {
		return 'https://seomagic.click/';
	}
}

if ( ! function_exists( 'smg_get_gemini_api_documentation_url' ) ) {
	function smg_get_gemini_api_documentation_url() {
		return 'https://aistudio.google.com/api-keys';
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

function smg_add_to_generation_log( $item_id, $item_type, $generated_data ) {
	$log = get_option( 'smg_generation_log', [] );

	$new_entry = [
		'item_id'   => $item_id,
		'item_type' => $item_type,
		'data'      => $generated_data,
		'timestamp' => current_time( 'mysql' ),
	];

	array_unshift( $log, $new_entry );
	$log = array_slice( $log, 0, 10 );

	update_option( 'smg_generation_log', $log, 'no' );
}

/**
 * Retrieves content from selected ACF text-based fields for a given post,
 * respecting the plugin's settings.
 *
 * @param int $post_id The ID of the post.
 * @return string A concatenated string of "Label: Value." from selected ACF fields.
 */
function smg_get_acf_content_for_post( $post_id ) {
	if ( ! function_exists( 'get_field' ) ) {
		return '';
	}

	$post_type = get_post_type( $post_id );
	if ( ! $post_type ) {
		return '';
	}

	$options        = get_option( 'smg_settings' );
	$allowed_fields = $options['acf_selected_fields'][ $post_type ] ?? [];

	if ( empty( $allowed_fields ) ) {
		return '';
	}

	$acf_content = '';

	foreach ( $allowed_fields as $field_name ) {
		$field_object = get_field_object( $field_name, $post_id, false );

		if ( $field_object && isset( $field_object['value'] ) && ! empty( $field_object['value'] ) ) {
			$value = $field_object['value'];

			if ( is_string( $value ) || is_numeric( $value ) ) {
				$label        = $field_object['label'] ?? $field_name;
				$acf_content .= $label . ': ' . wp_strip_all_tags( $value ) . ". \n";
			}
		}
	}

	$sanitized_acf_content = str_replace( '`', "'", $acf_content );
	$sanitized_acf_content = trim( preg_replace( '/\s+/', ' ', $sanitized_acf_content ) );

	return $sanitized_acf_content;
}


function smg_get_active_post_types() {
	$options  = get_option( 'smg_settings' );
	$defaults = [ 'post', 'page' ];

	$active_post_types = isset( $options['post_types_to_scan'] ) && is_array( $options['post_types_to_scan'] )
		? $options['post_types_to_scan']
		: $defaults;

	// Exclude 'attachment' and 'product' from this general list.
	return array_diff( $active_post_types, [ 'attachment' ] );
}

function smg_get_raster_image_mime_types() {
	$mimes       = get_allowed_mime_types();
	$image_mimes = [];
	foreach ( $mimes as $type => $mime ) {
		if ( strpos( $mime, 'image/' ) === 0 && 'image/svg+xml' !== $mime && 'image/gif' !== $mime ) {
			$image_mimes[] = $mime;
		}
	}
	return empty( $image_mimes ) ? [ 'image/jpeg', 'image/png', 'image/webp' ] : $image_mimes;
}

if ( ! function_exists( 'smg_get_supported_seo_plugins' ) ) {
	function smg_get_supported_seo_plugins() {
		return [
			'yoast'    => [ 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ],
			'rankmath' => [ 'seo-by-rank-math/rank-math.php' ],
			'aioseo'   => [ 'all-in-one-seo-pack/all_in_one_seo_pack.php' ],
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
				if ( is_plugin_active( $plugin_path ) ) {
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

		if ( $saved_integration ) {
			return $saved_integration;
		}

		return 'yoast';
	}
}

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
		$integration = $integration ?: smg_get_active_seo_integration();
		$meta_keys   = smg_get_seo_meta_keys( $integration );

		if ( ! isset( $meta_keys[ $clean_name ] ) ) {
			return '';
		}

		$meta_value = get_post_meta( $post_id, $meta_keys[ $clean_name ], true );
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
	if ( 'yoast' === $integration ) {
		return [
			'meta_title'          => '_yoast_wpseo_title',
			'meta_description'    => '_yoast_wpseo_metadesc',
			'og_title'            => '_yoast_wpseo_opengraph-title',
			'og_description'      => '_yoast_wpseo_opengraph-desc',
			'twitter_title'       => '_yoast_wpseo_twitter-title',
			'twitter_description' => '_yoast_wpseo_twitter-desc',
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

function smg_get_seo_analysis_results() {
	$integration = smg_get_active_seo_integration();
	$meta_keys   = smg_get_seo_meta_keys( $integration );
	if ( empty( $meta_keys ) ) {
		return [
			'coverage_percentage' => 0,
			'posts_with_issues'   => 0,
			'total_posts'         => 0,
		];
	}

	$post_types_to_check = smg_get_active_post_types();
	if ( empty( $post_types_to_check ) ) {
		return [
			'coverage_percentage' => 100,
			'posts_with_issues'   => 0,
			'total_posts'         => 0,
		];
	}

	$posts_to_check = get_posts( [
		'post_type'      => $post_types_to_check,
		'posts_per_page' => -1,
		'post_status'    => [ 'publish', 'draft', 'pending' ],
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		'meta_query'     => [ smg_get_noindex_meta_query() ],
	] );

	$total_posts = count( $posts_to_check );

	if ( empty( $posts_to_check ) ) {
		return [
			'coverage_percentage' => 100,
			'posts_with_issues'   => 0,
			'total_posts'         => 0,
		];
	}

	$total_fields = 0;
	$filled_fields = 0;
	$posts_with_issues = 0;
	$posts_counted_for_issues = [];

	foreach ( $posts_to_check as $post ) {
		foreach ( $meta_keys as $clean_name => $db_key ) {
			$total_fields++;
			$meta_value = smg_get_seo_meta_value( $post->ID, $clean_name, $integration );
			if ( ! empty( trim( $meta_value ) ) ) {
				$filled_fields++;
			} else {
				if ( ! in_array( $post->ID, $posts_counted_for_issues, true ) ) {
					$posts_with_issues++;
					$posts_counted_for_issues[] = $post->ID;
				}
			}
		}
	}
	$coverage_percentage = ( $total_fields > 0 ) ? round( ( $filled_fields / $total_fields ) * 100 ) : 100;
	return [
		'coverage_percentage' => $coverage_percentage,
		'posts_with_issues'   => $posts_with_issues,
		'total_posts'         => $total_posts,
	];
}

function smg_get_image_seo_analysis() {
	$query_args  = [
		'post_type'      => 'attachment',
		'post_mime_type' => smg_get_raster_image_mime_types(),
		'post_status'    => 'inherit',
		'posts_per_page' => -1,
	];
	$image_query = new WP_Query( $query_args );

	if ( 0 === $image_query->found_posts ) {
		return [
			'coverage_percentage' => 100,
			'images_with_issues'  => 0,
		];
	}

	$total_fields = 0;
	$filled_fields = 0;
	$images_with_issues = 0;
	$images_counted_for_issues = [];

	while ( $image_query->have_posts() ) {
		$image_query->the_post();
		$attachment_id = get_the_ID();

		$path = get_attached_file( $attachment_id );
		if ( ! $path || ! file_exists( $path ) ) {
			continue;
		}

		$fields_to_check = [ get_the_title( $attachment_id ), get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ), get_post_field( 'post_excerpt', $attachment_id ), get_post_field( 'post_content', $attachment_id ) ];
		foreach ( $fields_to_check as $field_value ) {
			$total_fields++;
			if ( ! empty( trim( $field_value ) ) ) {
				$filled_fields++;
			} else {
				if ( ! in_array( $attachment_id, $images_counted_for_issues, true ) ) {
					$images_with_issues++;
					$images_counted_for_issues[] = $attachment_id;
				}
			}
		}
	}
	wp_reset_postdata();

	if ( 0 === $total_fields ) {
		return [
			'coverage_percentage' => 100,
			'images_with_issues'  => 0,
		];
	}

	$coverage_percentage = round( ( $filled_fields / $total_fields ) * 100 );
	return [
		'coverage_percentage' => $coverage_percentage,
		'images_with_issues'  => $images_with_issues,
	];
}

function smg_calculate_coverage_for_post_id( $post_id, $keys = null ) {
	$integration = smg_get_active_seo_integration();
	$fields      = smg_normalize_seo_fields_to_check( $keys, $integration );
	$total_fields = count( $fields );
	if ( 0 === $total_fields ) {
		return 100;
	}
	$filled_fields = 0;
	foreach ( $fields as $clean_name => $db_key ) {
		$meta_value = smg_get_seo_meta_value( $post_id, $clean_name, $integration );
		if ( ! empty( trim( $meta_value ) ) ) {
			$filled_fields++;
		}
	}
	return round( ( $filled_fields / $total_fields ) * 100 );
}

function smg_calculate_coverage_for_image_id( $attachment_id ) {
	$fields_to_check = [ get_the_title( $attachment_id ), get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ), get_post_field( 'post_excerpt', $attachment_id ), get_post_field( 'post_content', $attachment_id ) ];
	$total_fields    = count( $fields_to_check );
	if ( 0 === $total_fields ) {
		return 100;
	}
	$filled_fields = 0;
	foreach ( $fields_to_check as $field_value ) {
		if ( ! empty( trim( $field_value ) ) ) {
			$filled_fields++;
		}
	}
	return round( ( $filled_fields / $total_fields ) * 100 );
}

function smg_get_metadata_for_post_id( $post_id ) {
	$integration = smg_get_active_seo_integration();
	$keys        = smg_get_seo_meta_keys( $integration );
	$metadata    = [];
	foreach ( $keys as $clean_name => $db_key ) {
		$metadata[ $clean_name ] = smg_get_seo_meta_value( $post_id, $clean_name, $integration );
	}
	return $metadata;
}

function smg_save_metadata_for_post_id( $post_id, $metadata ) {
	global $wpdb;
	$integration = smg_get_active_seo_integration();
	$meta_keys   = smg_get_seo_meta_keys( $integration );

	if ( empty( $meta_keys ) ) {
		return;
	}

	foreach ( $metadata as $clean_name => $value ) {
		if ( isset( $meta_keys[ $clean_name ] ) ) {
			$db_key = $meta_keys[ $clean_name ];
			update_post_meta( $post_id, $db_key, sanitize_textarea_field( $value ) );
		}
	}

	$coverage_score = smg_calculate_coverage_for_post_id( $post_id, array_values( $meta_keys ) );
	update_post_meta( $post_id, '_smg_coverage_score', $coverage_score );

	if ( 'aioseo' === $integration ) {
		$aioseo_table_name = $wpdb->prefix . 'aioseo_posts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$aioseo_table_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $aioseo_table_name ) ) ) === $aioseo_table_name );

		if ( ! $aioseo_table_exists ) {
			return;
		}

		$aioseo_column_mapping = [
			'meta_title'          => 'title',
			'meta_description'    => 'description',
			'og_title'            => 'og_title',
			'og_description'      => 'og_description',
			'twitter_title'       => 'twitter_title',
			'twitter_description' => 'twitter_description',
		];

		$aioseo_data_to_save = [];
		foreach ( $metadata as $clean_name => $value ) {
			if ( isset( $aioseo_column_mapping[ $clean_name ] ) ) {
				$column_name                         = $aioseo_column_mapping[ $clean_name ];
				$aioseo_data_to_save[ $column_name ] = sanitize_textarea_field( $value );
			}
		}

		if ( ! empty( $aioseo_data_to_save ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row_exists = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$aioseo_table_name} WHERE post_id = %d", $post_id ) );

			if ( $row_exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $aioseo_table_name, $aioseo_data_to_save, [ 'post_id' => $post_id ] );
			} else {
				$aioseo_data_to_save['post_id'] = $post_id;
				$aioseo_data_to_save['created'] = current_time( 'mysql', true );
				$aioseo_data_to_save['updated'] = current_time( 'mysql', true );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->insert( $aioseo_table_name, $aioseo_data_to_save );
			}
		}
	}
}

/**
 * This function is for MANUAL saves (magic wand, modal, etc.)
 * It sets a global lock so that Autopilot doesn't interfere.
 *
 * @param int $attachment_id The ID of the attachment.
 * @param array $metadata The metadata array to save.
 * @return int The coverage score after saving.
 */
function smg_save_metadata_for_image_id( $attachment_id, $metadata ) {
	// 1. Set the "lock"
	global $smg_is_manual_saving;
	$smg_is_manual_saving = true;

	$update_args = [
		'ID'           => $attachment_id,
		'post_title'   => sanitize_text_field( $metadata['title'] ?? '' ),
		'post_excerpt' => sanitize_text_field( $metadata['caption'] ?? '' ),
		'post_content' => sanitize_textarea_field( $metadata['description'] ?? '' ),
	];

	// 2. Perform all updates.
	// The 'wp_update_attachment_metadata' hook will fire, but the global lock will stop it.
	wp_update_post( $update_args );
	update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $metadata['alt_text'] ?? '' ) );
	$coverage_score = smg_calculate_coverage_for_image_id( $attachment_id );
	update_post_meta( $attachment_id, '_smg_coverage_score', $coverage_score );
	update_post_meta( $attachment_id, '_smg_autopilot_processed', true ); // Mark as processed

	// 3. Remove the "lock"
	$smg_is_manual_saving = false;

	return $coverage_score;
}


function smg_get_image_context( $attachment_id ) {
	$context = [
		'post_title'   => '',
		'seo_keywords' => '',
	];
	if ( empty( $attachment_id ) || 'attachment' !== get_post_type( $attachment_id ) ) {
		return $context;
	}
	$parent_id = wp_get_post_parent_id( $attachment_id );
	if ( $parent_id ) {
		$parent_post = get_post( $parent_id );
		if ( $parent_post ) {
			$context['post_title'] = $parent_post->post_title;
			$integration           = smg_get_active_seo_integration();
			if ( 'yoast' === $integration && get_post_meta( $parent_id, '_yoast_wpseo_focuskw', true ) ) {
				$context['seo_keywords'] = get_post_meta( $parent_id, '_yoast_wpseo_focuskw', true );
			} elseif ( 'rankmath' === $integration && get_post_meta( $parent_id, 'rank_math_focus_keyword', true ) ) {
				$context['seo_keywords'] = get_post_meta( $parent_id, 'rank_math_focus_keyword', true );
			} elseif ( 'aioseo' === $integration && get_post_meta( $parent_id, '_aioseo_keywords', true ) ) {
				 $aioseo_kws = json_decode( get_post_meta( $parent_id, '_aioseo_keywords', true ), true );
				if ( ! empty( $aioseo_kws ) && is_array( $aioseo_kws ) ) {
					$keywords                = wp_list_pluck( $aioseo_kws, 'label' );
					$context['seo_keywords'] = implode( ', ', $keywords );
				}
			}
		}
	}
	return $context;
}

function smg_get_magic_wand_svg_icon() {
	return '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: middle; margin-top: -2px; margin-right: 2px;"><path d="m21.64 3.64-1.28-1.28a1.21 1.21 0 0 0-1.72 0L2.36 17.64a1.21 1.21 0 0 0 0 1.72l1.28 1.28a1.21 1.21 0 0 0 1.72 0L21.64 5.36a1.21 1.21 0 0 0 0-1.72Z"/><path d="m14 7 3 3"/><path d="M5 6v4"/><path d="M19 14v4"/><path d="M10 2v2"/><path d="M7 8H3"/><path d="M21 16h-4"/><path d="M11 3H9"/></svg>';
}

add_action( 'save_post', 'smg_update_word_count_meta', 10, 2 );
function smg_update_word_count_meta( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ! in_array( $post->post_type, smg_get_active_post_types(), true ) ) {
		return;
	}
	$word_count = str_word_count( wp_strip_all_tags( $post->post_content ) );
	update_post_meta( $post_id, '_smg_word_count', $word_count );
}

// =============================================================================
// PLUGIN INTEGRATIONS (HOOKS & FILTERS)
// =============================================================================

add_action( 'plugins_loaded', 'smg_setup_integrations' );
/**
 * Detects the active SEO plugin and adds the corresponding filters for the schema.
 */
function smg_setup_integrations() {
	$integration = smg_get_active_seo_integration();

	switch ( $integration ) {
		case 'yoast':
			add_filter( 'wpseo_schema_graph', 'smg_modify_yoast_schema_graph', 99, 2 );
			add_filter( 'wpseo_opengraph_image', 'smg_custom_og_image_for_yoast', 20, 1 );
			break;
		case 'rankmath':
			add_filter( 'rank_math/json_ld', 'smg_modify_rank_math_schema', 99, 2 );
			add_filter( 'rank_math/opengraph/facebook/image', 'smg_custom_og_image_for_rank_math', 20, 2 );
			break;
		case 'aioseo':
			// Disable AIOSEO schema if we have a custom one (already exists)
			add_filter( 'aioseo_schema_graphs', 'smg_modify_aioseo_schema_graph', 99, 1 );
			add_action( 'wp_head', 'smg_output_custom_og_image_tag', 5 );
			break;
	}
}


function smg_modify_yoast_schema_graph( $graph_pieces, $context ) {
	if ( ! is_object( $context ) || ! property_exists( $context, 'id' ) || ! property_exists( $context, 'canonical' ) ) {
		return $graph_pieces;
	}

	$post_id       = $context->id;
	$custom_schema = get_post_meta( $post_id, '_smg_custom_schema', true );

	if ( ! empty( $custom_schema ) && is_array( $custom_schema ) ) {
		$custom_schema['@id'] = $context->canonical . '#smg-schema';

		$main_piece_key = null;
		foreach ( $graph_pieces as $key => $piece ) {
			if ( isset( $piece['@type'] ) && in_array( $piece['@type'], [ 'Article', 'WebPage' ], true ) ) {
				$main_piece_key = $key;
				break;
			}
		}

		if ( null !== $main_piece_key && isset( $custom_schema['@type'] ) && $custom_schema['@type'] === $graph_pieces[ $main_piece_key ]['@type'] ) {
			$graph_pieces[ $main_piece_key ] = $custom_schema;
		} else {
			$graph_pieces[] = $custom_schema;
		}
	}

	return $graph_pieces;
}


function smg_modify_rank_math_schema( $data, $jsonld ) {
	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return $data;
	}

	$custom_schema = get_post_meta( $post_id, '_smg_custom_schema', true );

	if ( ! empty( $custom_schema ) && is_array( $custom_schema ) ) {
		if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
			foreach ( $data['@graph'] as $key => $graph_piece ) {
				if ( isset( $graph_piece['@type'] ) && in_array( $graph_piece['@type'], [ 'Article', 'WebPage', 'NewsArticle' ], true ) ) {
					$data['@graph'][ $key ] = $custom_schema;
					return $data;
				}
			}
		}

		$data['@graph'][] = $custom_schema;
	}

	return $data;
}



// =============================================================================
// DEBUG & HELPER FUNCTIONS
// =============================================================================

/**
 * Checks if a text string is "readable" (not just random characters).
 * @param string $text The text to check.
 * @return bool True if readable, false otherwise.
 */
if ( ! function_exists( 'smg_is_human_readable' ) ) {
	function smg_is_human_readable( $text ) {
		if ( empty( $text ) || mb_strlen( $text ) < 3 ) {
			return false; // Too short
		}

		// Clean the text of common extensions, hyphens, etc. for analysis
		$text_to_check = preg_replace( '/\.[^.]+$/', '', $text ); // Remove extension
		$text_to_check = str_replace( [ '-', '_' ], ' ', $text_to_check ); // Replace hyphens with spaces
		$text_to_check = trim( $text_to_check );

		if ( empty( $text_to_check ) ) {
			return false;
		}

		// 1. Not just a number
		if ( preg_match( '/^\d+$/', $text_to_check ) ) {
			return false;
		}

		// 2. Not a hash or UUID
		if ( preg_match( '/^[a-f0-9]{8,}(-[a-f0-9]{4,}){3,}-[a-f0-9]{12,}$/i', $text_to_check ) ) {
			return false;
		}

		// 3. Not just a long string of characters without vowels (like 'g-RDpW-f')
		if ( preg_match( '/^[^aeiouAEIOU\s]{5,}$/', $text_to_check ) ) {
			return false;
		}

		// 4. Not a simple alphanumeric string that looks like a code (e.g. Ylh77d)
		if ( preg_match( '/^[a-z0-9]{5,10}$/i', $text_to_check ) && ! preg_match( '/[a-z]{3,}/i', $text_to_check ) ) {
			 return false;
		}

		// 5. Contains at least two letters (to filter "123-456")
		if ( ! preg_match( '/[a-zA-Z]{2,}/', $text_to_check ) ) {
			return false;
		}

		// 6. Known keywords that indicate readability
		if ( strpos( strtolower( $text_to_check ), 'elenco' ) !== false ||
			strpos( strtolower( $text_to_check ), 'dramaaddict' ) !== false ||
			strpos( strtolower( $text_to_check ), 'teaser' ) !== false ||
			strpos( strtolower( $text_to_check ), 'noticias' ) !== false ||
			strpos( strtolower( $text_to_check ), 'social' ) !== false ) {
			 return true;
		}

		return true;
	}
}


function smg_clean_ai_label( $text ) {
	return trim( preg_replace( '/\s+-\s+.*$/', '', $text ) );
}

function smg_log_to_file( $message, $label = '' ) {
	// Debug logging disabled for production.
	// This function is kept empty to prevent errors in other files that call it.
}



/**
 * Analyzes the content of a post to count internal and external links.
 */
function smg_count_links_in_content( $content ) {
	$internal_links = 0;
	$external_links = 0;

	$site_url = preg_replace( '#^https?://#', '', home_url() );

	if ( preg_match_all( '/<a\s[^>]*href=([\'"])(.*?)\1/', $content, $matches ) ) {
		foreach ( $matches[2] as $link ) {
			if ( empty( $link ) || strpos( $link, '#' ) === 0 ) {
				continue;
			}

			if ( strpos( $link, 'http' ) === false || strpos( $link, $site_url ) !== false ) {
				$internal_links++;
			} else {
				$external_links++;
			}
		}
	}

	return [
		'internal' => $internal_links,
		'external' => $external_links,
	];
}


function smg_update_link_counts_meta( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}
	if ( ! in_array( $post->post_type, smg_get_active_post_types(), true ) ) {
		return;
	}

	$link_counts = smg_count_links_in_content( $post->post_content );
	update_post_meta( $post_id, '_smg_internal_link_count', $link_counts['internal'] );
	update_post_meta( $post_id, '_smg_external_link_count', $link_counts['external'] );
}
add_action( 'save_post', 'smg_update_link_counts_meta', 10, 2 );


/**
 * Analyzes the SEO quality scores from the integrated SEO plugin.
 * NOW uses CACHE that is updated by the Site Health Audit.
 *
 * @param bool $force_recalc Force a recalculation instead of reading the cache.
 * @return array An array with counts for 'good', 'ok', 'poor', 'not_scored', and 'total'.
 */
function smg_get_seo_quality_analysis( $force_recalc = false ) {

	// Read from cache
	if ( ! $force_recalc ) {
		$cached_scores = get_option( 'smg_last_seo_quality_analysis' );
		if ( ! empty( $cached_scores ) && is_array( $cached_scores ) ) {
			return $cached_scores; // Return saved data
		}
	}
	// If no cache or forced recalculation, calculate everything again...
	global $wpdb;
	$integration         = smg_get_active_seo_integration();
	$post_types_to_check = smg_get_active_post_types();

	if ( empty( $post_types_to_check ) ) {
		return [
			'good'       => 0,
			'ok'         => 0,
			'poor'       => 0,
			'not_scored' => 0,
			'total'      => 0,
		];
	}

	// Exclude 'noindex' posts (Simple query, does not crash)
	$query_args = [
		'post_type'      => $post_types_to_check,
		'posts_per_page' => -1,
		'post_status'    => 'publish', // Only published posts for the score
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		'meta_query'     => [ smg_get_noindex_meta_query() ],
	];
	$posts      = get_posts( $query_args );

	// PHP filtering for AIOSEO
	$final_posts_to_process = [];
	if ( 'aioseo' === $integration && function_exists( 'smg_is_post_noindex' ) ) {
		foreach ( $posts as $post ) {
			if ( ! smg_is_post_noindex( $post->ID, $integration ) ) {
				$final_posts_to_process[] = $post;
			}
		}
	} else {
		$final_posts_to_process = $posts;
	}

	$results = [
		'good'       => 0,
		'ok'         => 0,
		'poor'       => 0,
		'not_scored' => 0,
		'total'      => count( $final_posts_to_process ),
	];
	if ( empty( $final_posts_to_process ) ) {
		update_option( 'smg_last_seo_quality_analysis', $results ); // Save empty result
		return $results;
	}

	foreach ( $final_posts_to_process as $post ) { // Loop modified
		$score = null;
		if ( 'aioseo' === $integration ) {
			$table_name = $wpdb->prefix . 'aioseo_posts';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) ) === $table_name ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$score = $wpdb->get_var( $wpdb->prepare( "SELECT seo_score FROM $table_name WHERE post_id = %d", $post->ID ) );
			}
		} else {
			$score_meta_key = '';
			if ( 'rankmath' === $integration ) {
				$score_meta_key = 'rank_math_seo_score';
			} elseif ( 'yoast' === $integration ) {
				$score_meta_key = '_yoast_wpseo_linkdex';
			}
			if ( $score_meta_key ) {
				$score_value = get_post_meta( $post->ID, $score_meta_key, true );
				if ( '' !== $score_value ) {
					$score = $score_value;
				}
			}
		}

		if ( null === $score || '' === $score ) {
			$results['not_scored']++;
			continue;
		}

		$score = intval( $score );

		if ( $score >= 81 ) {
			$results['good']++;
		} elseif ( $score >= 51 ) {
			$results['ok']++;
		} else {
			$results['poor']++;
		}
	}

	update_option( 'smg_last_seo_quality_analysis', $results ); // Save new results
	return $results;
}



/**
 * Analyzes content to find posts with zero internal links.
 */
function smg_get_autolinking_analysis() {
	$post_types_to_check = smg_get_active_post_types();
	if ( empty( $post_types_to_check ) ) {
		return [
			'posts_needing_links' => 0,
			'total_posts'         => 0,
		];
	}

	$posts = get_posts( [
		'post_type'      => $post_types_to_check,
		'posts_per_page' => -1,
		'post_status'    => 'publish',
		'fields'         => 'ids',
	] );

	if ( empty( $posts ) ) {
		return [
			'posts_needing_links' => 0,
			'total_posts'         => 0,
		];
	}

	$posts_needing_links = 0;
	foreach ( $posts as $post_id ) {
		$count = get_post_meta( $post_id, '_smg_internal_link_count', true );
		if ( '' === $count || 0 === intval( $count ) ) {
			$posts_needing_links++;
		}
	}

	return [
		'posts_needing_links' => $posts_needing_links,
		'total_posts'         => count( $posts ),
	];
}


// =============================================================================
// AIOSEO COMPATIBILITY FIX: CUSTOM SCHEMA INJECTION
// =============================================================================

/**
 * Filters the AIOSEO schema graphs.
 */
function smg_modify_aioseo_schema_graph( $graphs ) {
	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return $graphs;
	}

	$custom_schema = get_post_meta( $post_id, '_smg_custom_schema', true );

	if ( ! empty( $custom_schema ) ) {
		return [];
	}

	return $graphs;
}

/**
 * Directly outputs the custom schema to the wp_head action.
 */
function smg_output_custom_schema_to_head() {
	if ( ! is_singular() ) {
		return;
	}

	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return;
	}

	$custom_schema = get_post_meta( $post_id, '_smg_custom_schema', true );
	if ( empty( $custom_schema ) ) {
		return;
	}

	if ( is_array( $custom_schema ) ) {
		$json_ld = wp_json_encode( $custom_schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	} else {
		$decoded = json_decode( trim( $custom_schema ), true );
		if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) {
			$json_ld = wp_json_encode( $decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		} else {
			$json_ld = trim( $custom_schema );
		}
	}

	if ( empty( $json_ld ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "\n<script type=\"application/ld+json\" class=\"smg-custom-schema\">" . $json_ld . "</script>\n";
}
add_action( 'wp_head', 'smg_output_custom_schema_to_head', 1 );

/**
 * Filters the Open Graph image for Yoast SEO.
 */
function smg_custom_og_image_for_yoast( $image_url ) {
	if ( is_singular() ) {
		$post_id            = get_the_ID();
		$custom_og_image_id = get_post_meta( $post_id, '_smg_og_image_id', true );
		if ( ! empty( $custom_og_image_id ) ) {
			$custom_image_url = wp_get_attachment_image_url( $custom_og_image_id, 'large' );
			if ( $custom_image_url ) {
				return $custom_image_url;
			}
		}
	}
	return $image_url;
}

/**
 * Filters the Open Graph image for Rank Math.
 */
function smg_custom_og_image_for_rank_math( $image_url, $object = null ) {
	if ( is_singular() ) {
		$post_id = get_the_ID();
		if ( $post_id ) {
			 $custom_og_image_id = get_post_meta( $post_id, '_smg_og_image_id', true );
			if ( ! empty( $custom_og_image_id ) ) {
				$custom_image_url = wp_get_attachment_image_url( $custom_og_image_id, 'large' );
				if ( $custom_image_url ) {
					return $custom_image_url;
				}
			}
		}
	}
	return $image_url;
}

/**
 * Directly outputs the Open Graph tags for the custom image.
 */
function smg_output_custom_og_image_tag() {
	if ( ! is_singular() ) {
		return;
	}

	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return;
	}

	$custom_og_image_id = get_post_meta( $post_id, '_smg_og_image_id', true );

	if ( empty( $custom_og_image_id ) ) {
		return;
	}

	$image_url = wp_get_attachment_image_url( $custom_og_image_id, 'large' );

	if ( $image_url ) {
		echo '<meta property="og:image" content="' . esc_url( $image_url ) . '" />' . "\n";

		if ( strpos( $image_url, 'https://' ) === 0 ) {
			echo '<meta property="og:image:secure_url" content="' . esc_url( $image_url ) . '" />' . "\n";
		}

		$image_meta = wp_get_attachment_metadata( $custom_og_image_id );
		if ( $image_meta ) {
			if ( isset( $image_meta['width'] ) ) {
				echo '<meta property="og:image:width" content="' . esc_attr( $image_meta['width'] ) . '" />' . "\n";
			}
			if ( isset( $image_meta['height'] ) ) {
				echo '<meta property="og:image:height" content="' . esc_attr( $image_meta['height'] ) . '" />' . "\n";
			}
			$mime_type = get_post_mime_type( $custom_og_image_id );
			if ( $mime_type ) {
				echo '<meta property="og:image:type" content="' . esc_attr( $mime_type ) . '" />' . "\n";
			}
		}

		 $alt_text = get_post_meta( $custom_og_image_id, '_wp_attachment_image_alt', true );
		if ( ! empty( $alt_text ) ) {
			echo '<meta property="og:image:alt" content="' . esc_attr( $alt_text ) . '" />' . "\n";
		}

		echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
		echo '<meta name="twitter:image" content="' . esc_url( $image_url ) . '" />' . "\n";
		if ( ! empty( $alt_text ) ) {
			echo '<meta name="twitter:image:alt" content="' . esc_attr( $alt_text ) . '" />' . "\n";
		}
	}

}

if ( ! function_exists( 'smg_fix_person_schema' ) ) {
	function smg_fix_person_schema( $schema ) {

		$fix_person_node = function ( array $node ) {

			// ... (the code for @language, jobTitle, and birthName remains the same) ...
			// 1) Deduplicate jobTitle... (existing code)
			if ( isset( $node['jobTitle'] ) ) {
				if ( is_array( $node['jobTitle'] ) ) {
					$titles = array_values( array_filter( array_map( 'trim', $node['jobTitle'] ) ) );
					if ( ! empty( $titles ) ) {
						$node['jobTitle'] = $titles[0];
						$extras           = array_slice( $titles, 1 );
						if ( ! empty( $extras ) ) {
							$has_occ = isset( $node['hasOccupation'] ) && is_array( $node['hasOccupation'] ) ? $node['hasOccupation'] : [];
							foreach ( $extras as $extra ) {
								$has_occ[] = [
									'@type' => 'Occupation',
									'name'  => $extra,
								];
							}
							$node['hasOccupation'] = $has_occ;
						}
					} else {
						unset( $node['jobTitle'] );
					}
				} else {
					$node['jobTitle'] = trim( (string) $node['jobTitle'] );
				}
			}

			// 2) birthName -> alternateName... (existing code)
			if ( isset( $node['birthName'] ) ) {
				$alts = [];
				if ( isset( $node['alternateName'] ) ) {
					$alts = is_array( $node['alternateName'] ) ? $node['alternateName'] : [ $node['alternateName'] ];
				}
				$birth = $node['birthName'];
				if ( is_array( $birth ) ) {
					foreach ( $birth as $bn ) {
						$bn = trim( (string) $bn );
						if ( '' !== $bn ) {
							$alts[] = $bn; }
					}
				} else {
					$bn = trim( (string) $birth );
					if ( '' !== $bn ) {
						$alts[] = $bn; }
				}
				$alts = array_values( array_unique( array_filter( $alts, 'strlen' ) ) );
				if ( ! empty( $alts ) ) {
					$node['alternateName'] = ( 1 === count( $alts ) ) ? $alts[0] : $alts;
				}
				unset( $node['birthName'] );
			}

			// 3) Unify and clean up works (knownFor, notableWork, subjectOf)
			$collect = [];
			if ( isset( $node['knownFor'] ) ) {
				$collect = array_merge( $collect, (array) $node['knownFor'] );
				unset( $node['knownFor'] );
			}
			if ( isset( $node['notableWork'] ) ) {
				$collect = array_merge( $collect, (array) $node['notableWork'] );
				unset( $node['notableWork'] );
			}
			if ( isset( $node['subjectOf'] ) ) { // Also collect subjectOf
				$collect = array_merge( $collect, (array) $node['subjectOf'] );
				unset( $node['subjectOf'] );
			}

			if ( ! empty( $collect ) ) {
				$subject_of         = [];
				$allowed_work_types = [ 'Article', 'Movie', 'TVSeries', 'CreativeWork', 'Book' ]; // Types that Google DOES understand

				foreach ( $collect as $obra ) {
					if ( is_array( $obra ) ) {
						$type = ! empty( $obra['@type'] ) ? $obra['@type'] : 'CreativeWork';

						// If the type is not one of the allowed ones (e.g., MusicVideo), force it to CreativeWork
						if ( ! in_array( $type, $allowed_work_types, true ) ) {
							$type = 'CreativeWork';
						}

						$item = [ '@type' => $type ];
						if ( ! empty( $obra['name'] ) ) {
							$item['name'] = (string) $obra['name']; }
						if ( ! empty( $obra['url'] ) ) {
							$item['url'] = esc_url_raw( $obra['url'] ); }
						if ( ! empty( $obra['sameAs'] ) ) {
							$item['sameAs'] = esc_url_raw( $obra['sameAs'] ); }
						$subject_of[] = $item;
					} else {
						$title = trim( (string) $obra );
						if ( '' !== $title ) {
							$subject_of[] = [
								'@type' => 'CreativeWork',
								'name'  => $title,
							];
						}
					}
				}
				if ( ! empty( $subject_of ) ) {
					$node['subjectOf'] = $subject_of; } // Save everything in subjectOf
			}

			// 4) Eliminate the 'award' property
			if ( isset( $node['award'] ) ) {
				unset( $node['award'] );
			}

			return $node;
		};

		// ... (the rest of the $normalize function remains the same) ...
		$normalize = function ( $any ) use ( $fix_person_node, &$normalize ) {
			if ( is_array( $any ) && isset( $any['@type'] ) ) {
				$type      = $any['@type'];
				$is_person = ( is_string( $type ) && 'Person' === $type )
						  || ( is_array( $type ) && in_array( 'Person', $type, true ) );
				if ( $is_person ) {
					return $fix_person_node( $any );
				}
			}
			if ( is_array( $any ) && isset( $any['@graph'] ) && is_array( $any['@graph'] ) ) {
				$graph = [];
				foreach ( $any['@graph'] as $piece ) {
					$graph[] = is_array( $piece ) ? $normalize( $piece ) : $piece;
				}
				$any['@graph'] = $graph;
				return $any;
			}
			return $any;
		};

		return $normalize( $schema );
	}
}


/**
 * Hooks into the upload of a new attachment.
 *
 * @param int $attachment_id The ID of the attachment.
 */
function smg_autopilot_handle_image_upload( $attachment_id ) {
	// 1. Check for global lock. If manually saving, do nothing.
	global $smg_is_manual_saving;
	if ( ! empty( $smg_is_manual_saving ) && true === $smg_is_manual_saving ) {
		return;
	}

	// Check if it's a handled image type
	$mime_type    = get_post_mime_type( $attachment_id );
	$raster_mimes = smg_get_raster_image_mime_types();
	if ( ! $mime_type || ! in_array( $mime_type, $raster_mimes, true ) ) {
		return;
	}

	// Load options and check if the function is enabled
	$options                      = get_option( 'smg_settings', [] );
	$is_master_enabled            = ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
	$is_upload_generation_enabled = ! empty( $options['autopilot_image_upload_generation'] ) && 'on' === $options['autopilot_image_upload_generation'];

	if ( ! $is_master_enabled || ! $is_upload_generation_enabled ) {
		return;
	}

	smg_log_to_file( "Autopilot: Starting metadata generation for new image ID {$attachment_id}.", 'Autopilot Upload' );

	$result = smg_generate_metadata_for_image( $attachment_id );

	if ( is_wp_error( $result ) ) {
		smg_log_to_file( "Autopilot: Error generating metadata for ID {$attachment_id}. Error: " . $result->get_error_message(), 'Autopilot Upload Error' );
		return;
	}

	update_post_meta( $attachment_id, '_smg_autopilot_processed', true );
	smg_save_metadata_for_image_id( $attachment_id, $result );
	smg_log_to_file( "Autopilot: Metadata successfully generated and saved for ID {$attachment_id}.", 'Autopilot Upload Success' );
}
add_action( 'add_attachment', 'smg_autopilot_handle_image_upload', 10, 1 );


/**
 * Hooks into metadata generation when an image is updated.
 *
 * @param array $metadata The attachment metadata array.
 * @param int $attachment_id The ID of the attachment.
 * @return array The filtered metadata array.
 */
function smg_autopilot_handle_image_update( $metadata, $attachment_id ) {
	// 1. Check the global lock. If manually saving, do nothing.
	global $smg_is_manual_saving;
	if ( ! empty( $smg_is_manual_saving ) && true === $smg_is_manual_saving ) {
		return $metadata; // Stop loop: manual save in progress.
	}

	// Check 2: Did we just process it?
	if ( get_post_meta( $attachment_id, '_smg_autopilot_processed', true ) ) {
		delete_post_meta( $attachment_id, '_smg_autopilot_processed' );
		return $metadata;
	}

	// Check 3: Is Autopilot enabled?
	$options                      = get_option( 'smg_settings', [] );
	$is_master_enabled            = ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
	$is_upload_generation_enabled = ! empty( $options['autopilot_image_upload_generation'] ) && 'on' === $options['autopilot_image_upload_generation'];

	if ( ! $is_master_enabled || ! $is_upload_generation_enabled ) {
		return $metadata; // Autopilot disabled
	}

	// Check 4: Is it a valid image?
	$mime_type    = get_post_mime_type( $attachment_id );
	$raster_mimes = smg_get_raster_image_mime_types();
	if ( ! $mime_type || ! in_array( $mime_type, $raster_mimes, true ) ) {
		return $metadata; // Not a raster image
	}

	// Mark as processed BEFORE calling the AI
	update_post_meta( $attachment_id, '_smg_autopilot_processed', true );

	$result = smg_generate_metadata_for_image( $attachment_id );

	if ( is_wp_error( $result ) ) {
		smg_log_to_file( "Autopilot (update): Error generating metadata for ID {$attachment_id}. Error: " . $result->get_error_message(), 'Autopilot Upload Error' );
		return $metadata;
	}

	// Save data (without calling the main save function to prevent loops)
	$update_args = [
		'ID'           => $attachment_id,
		'post_title'   => sanitize_text_field( $result['title'] ?? '' ),
		'post_excerpt' => sanitize_text_field( $result['caption'] ?? '' ),
		'post_content' => sanitize_textarea_field( $result['description'] ?? '' ),
	];

	wp_update_post( $update_args );
	update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $result['alt_text'] ?? '' ) );
	$coverage_score = smg_calculate_coverage_for_image_id( $attachment_id );
	update_post_meta( $attachment_id, '_smg_coverage_score', $coverage_score );

	smg_log_to_file( "Autopilot (update): Metadata successfully generated and saved for ID {$attachment_id}.", 'Autopilot Upload Success' );

	return $metadata;
}
add_filter( 'wp_update_attachment_metadata', 'smg_autopilot_handle_image_update', 99, 2 );


/**
 * Returns an array of stopwords for a given language code.
 *
 * @param string $lang_code The language code (e.g., 'es', 'en', 'fr').
 * @return array The list of stopwords.
 */
if ( ! function_exists( 'smg_get_stopwords_for_language' ) ) {
	function smg_get_stopwords_for_language( $lang_code = 'en' ) {
		$stopwords = [];

		// English stopwords (basic)
		$stopwords['en'] = [
			'a',
			'an',
			'and',
			'are',
			'as',
			'at',
			'be',
			'by',
			'for',
			'from',
			'has',
			'he',
			'in',
			'is',
			'it',
			'its',
			'of',
			'on',
			'that',
			'the',
			'to',
			'was',
			'were',
			'will',
			'with',
			'what',
			'who',
			'when',
			'where',
			'why',
			'how',
		];

		// Spanish stopwords (basic)
		$stopwords['es'] = [
			'a',
			'un',
			'una',
			'el',
			'la',
			'los',
			'las',
			'de',
			'del',
			'en',
			'y',
			'o',
			'con',
			'por',
			'para',
			'su',
			'sus',
			'que',
			'se',
			'es',
			'no',
			'al',
			'lo',
			'como',
			'más',
			'pero',
			'le',
			'ya',
			'este',
			'esta',
			'estos',
			'estas',
			'son',
			'del',
		];

		// French stopwords (basic)
		$stopwords['fr'] = [
			'a',
			'la',
			'le',
			'les',
			'de',
			'des',
			'du',
			'en',
			'et',
			'est',
			'pour',
			'par',
			'que',
			'qui',
			'sur',
			'un',
			'une',
		];

		// German stopwords (basic)
		$stopwords['de'] = [
			'ein',
			'eine',
			'einer',
			'eines',
			'am',
			'an',
			'auf',
			'aus',
			'bei',
			'das',
			'der',
			'die',
			'des',
			'dem',
			'den',
			'dass',
			'daß',
			'du',
			'er',
			'es',
			'für',
			'im',
			'in',
			'ist',
			'mit',
			'nach',
			'sind',
			'und',
			'von',
			'zu',
			'wie',
		];

		// Italian stopwords (basic)
		$stopwords['it'] = [
			'a',
			'ad',
			'al',
			'allo',
			'che',
			'chi',
			'ci',
			'con',
			'da',
			'dal',
			'dalla',
			'dalle',
			'degli',
			'del',
			'dell',
			'dello',
			'di',
			'e',
			'è',
			'ed',
			'gli',
			'i',
			'il',
			'in',
			'la',
			'le',
			'lo',
			'ma',
			'ne',
			'nel',
			'nella',
			'no',
			'non',
			'o',
			'per',
			'se',
			'su',
			'un',
			'una',
		];

		// Portuguese stopwords (basic)
		$stopwords['pt'] = [
			'a',
			'ao',
			'aos',
			'as',
			'com',
			'da',
			'das',
			'de',
			'do',
			'dos',
			'e',
			'em',
			'entre',
			'esta',
			'este',
			'na',
			'nas',
			'no',
			'nos',
			'o',
			'os',
			'ou',
			'para',
			'por',
			'que',
			'se',
			'sem',
			'sob',
			'sobre',
			'seu',
			'seus',
			'sua',
			'suas',
			'um',
			'uma',
		];

		// Returns the list for the requested language, or English if not found.
		return $stopwords[ $lang_code ] ?? $stopwords['en'];
	}
}

/**
 * Returns the meta_query array to exclude 'noindex' posts
 * based on the active SEO integration.
 *
 * @return array The meta_query array.
 */
if ( ! function_exists( 'smg_get_noindex_meta_query' ) ) {
	function smg_get_noindex_meta_query() {
		$integration = smg_get_active_seo_integration();

		$key     = '_yoast_wpseo_meta-robots-noindex'; // Default for Yoast
		$value   = '1';
		$compare = '!=';

		if ( 'aioseo' === $integration ) {
			$key     = '_aioseo_robots_noindex';
			$value   = '1'; // AIOSEO uses '1' for noindex
			$compare = '!=';
		} elseif ( 'rankmath' === $integration ) {
			$key     = 'rank_math_robots';
			$value   = 'noindex';
			$compare = 'NOT LIKE'; // Rank Math uses an array, 'NOT LIKE' is safer
		}

		// This query is simple and does not crash.
		// Although not perfect for AIOSEO, we will filter it in PHP.
		return [
			'relation' => 'OR',
			[
				'key'     => $key,
				'compare' => 'NOT EXISTS',
			],
			[
				'key'     => $key,
				'value'   => $value,
				'compare' => $compare,
			],
		];
	}
}


/**
 * Checks if a post is 'noindex' according to the active SEO plugin.
 * This is a PHP-level check that is more reliable than a meta_query.
 *
 * @param int $post_id The post ID.
 * @param string $integration The active integration ('aioseo', 'yoast', 'rankmath').
 * @return bool True if the post is 'noindex', false otherwise.
 */
if ( ! function_exists( 'smg_is_post_noindex' ) ) {
	function smg_is_post_noindex( $post_id, $integration ) {

		if ( 'aioseo' === $integration ) {
			// AIOSEO is complex and depends on its global settings.
			// The most reliable way is to use its internal API if it exists.
			if ( function_exists( 'aioseo' ) ) {
				try {
					// getMetaData consolidates post settings AND global settings.
					$meta_data = aioseo()->meta->metaData->getMetaData( $post_id );
					if ( $meta_data && ! empty( $meta_data->robots_noindex ) ) {
						return true; // AIOSEO (global or per-post) says NOINDEX
					}
					if ( $meta_data && isset( $meta_data->robots_default ) && ! $meta_data->robots_default && empty( $meta_data->robots_noindex ) ) {
						 return false; // Per-post is INDEX (noindex is empty)
					}
					if ( $meta_data && ! empty( $meta_data->robots_default ) ) {
						 return false; // Uses default, and the line above did not detect noindex.
					}
				} catch ( Exception $e ) {
					// Fail silently if AIOSEO is not ready
				}
			}

			// Fallback if the AIOSEO API fails or doesn't exist:
			// Check only the post meta (less accurate, but safe)
			if ( '0' === get_post_meta( $post_id, '_aioseo_robots_default', true ) || 0 === get_post_meta( $post_id, '_aioseo_robots_default', true ) ) {
				if ( '1' === get_post_meta( $post_id, '_aioseo_robots_noindex', true ) || true === get_post_meta( $post_id, '_aioseo_robots_noindex', true ) ) {
					return true; // Per-post setting is NOINDEX
				}
			}
			// If it uses default (default='1' or key doesn't exist), we can't know for sure
			// without the API, so we assume INDEX to avoid false positives.
			return false;

		} elseif ( 'rankmath' === $integration ) {
			$robots = get_post_meta( $post_id, 'rank_math_robots', true );
			if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
				return true;
			}
		} else { // Yoast (default)
			if ( '1' === get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
				return true;
			}
		}

		return false;
	}
}
