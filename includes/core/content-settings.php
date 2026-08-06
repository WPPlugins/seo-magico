<?php
/**
 * SEO Magic core module: Content Settings.
 *
 * Generation log, content helpers, enabled post types and archive settings.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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

	$active_post_types = array_values( array_filter( array_map( 'sanitize_key', (array) $active_post_types ) ) );

	if ( post_type_exists( 'product' ) && ! in_array( 'product', $active_post_types, true ) ) {
		$active_post_types[] = 'product';
	}

	return array_values( array_diff( $active_post_types, [ 'attachment' ] ) );
}

function smg_get_assistant_allowed_post_types() {
	$options  = get_option( 'smg_settings', [] );
	$defaults = [ 'post', 'page' ];

	$post_types = isset( $options['post_types_to_scan'] ) && is_array( $options['post_types_to_scan'] )
		? $options['post_types_to_scan']
		: $defaults;

	$post_types = array_values( array_filter( array_map( 'sanitize_key', (array) $post_types ) ) );
	$post_types = array_values( array_diff( $post_types, [ 'attachment', 'product' ] ) );

	return array_values(
		array_filter(
			$post_types,
			static function( $post_type ) {
				$post_type_object = get_post_type_object( $post_type );
				return $post_type_object && ! empty( $post_type_object->public );
			}
		)
	);
}

function smg_get_active_archive_options() {
	$options  = get_option( 'smg_settings', [] );
	$defaults = [ 'category', 'post_tag', 'custom_taxonomies', 'author' ];

	if ( isset( $options['archives_to_scan'] ) && is_array( $options['archives_to_scan'] ) ) {
		return array_values( array_intersect( array_map( 'sanitize_key', $options['archives_to_scan'] ), $defaults ) );
	}

	return $defaults;
}

function smg_is_category_like_taxonomy( $taxonomy ) {
	$taxonomy = sanitize_key( (string) $taxonomy );

	if ( in_array( $taxonomy, [ 'category', 'product_cat' ], true ) ) {
		return true;
	}

	return '_cat' === substr( $taxonomy, -4 ) || '_category' === substr( $taxonomy, -9 );
}

function smg_is_tag_like_taxonomy( $taxonomy ) {
	$taxonomy = sanitize_key( (string) $taxonomy );

	if ( in_array( $taxonomy, [ 'post_tag', 'product_tag' ], true ) ) {
		return true;
	}

	return '_tag' === substr( $taxonomy, -4 );
}

function smg_get_active_archive_taxonomies_by_group( $group = 'all' ) {
	$group            = sanitize_key( (string) $group );
	$archive_options  = smg_get_active_archive_options();
	$public_taxonomies = get_taxonomies( [ 'public' => true ], 'names' );
	$taxonomies       = [];

	foreach ( $public_taxonomies as $taxonomy ) {
		$taxonomy = sanitize_key( $taxonomy );
		if ( '' === $taxonomy || 'post_format' === $taxonomy ) {
			continue;
		}

		$is_category_like = smg_is_category_like_taxonomy( $taxonomy );
		$is_tag_like      = smg_is_tag_like_taxonomy( $taxonomy );

		if ( $is_category_like ) {
			if ( in_array( 'category', $archive_options, true ) && in_array( $group, [ 'all', 'category' ], true ) ) {
				$taxonomies[] = $taxonomy;
			}
			continue;
		}

		if ( $is_tag_like ) {
			if ( in_array( 'post_tag', $archive_options, true ) && in_array( $group, [ 'all', 'post_tag' ], true ) ) {
				$taxonomies[] = $taxonomy;
			}
			continue;
		}

		if ( in_array( 'custom_taxonomies', $archive_options, true ) && in_array( $group, [ 'all', 'custom_taxonomies' ], true ) ) {
			$taxonomies[] = $taxonomy;
		}
	}

	return array_values( array_unique( $taxonomies ) );
}

function smg_get_active_archive_taxonomies() {
	return smg_get_active_archive_taxonomies_by_group( 'all' );
}

function smg_sanitize_meta_description( $description, $max_length = 160 ) {
	$description = strip_shortcodes( (string) $description );
	$description = wp_strip_all_tags( $description, true );
	$description = preg_replace( '/\s+/', ' ', $description );
	$description = sanitize_text_field( trim( (string) $description ) );

	if ( '' === $description ) {
		return '';
	}

	$text_length = function_exists( 'mb_strlen' ) ? mb_strlen( $description ) : strlen( $description );
	if ( $text_length <= $max_length ) {
		return $description;
	}

	$trimmed = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, $max_length ) : substr( $description, 0, $max_length );
	$space   = function_exists( 'mb_strrpos' ) ? mb_strrpos( $trimmed, ' ' ) : strrpos( $trimmed, ' ' );
	if ( false !== $space && $space > 120 ) {
		$trimmed = function_exists( 'mb_substr' ) ? mb_substr( $trimmed, 0, $space ) : substr( $trimmed, 0, $space );
	}

	return rtrim( $trimmed, " \t\n\r\0\x0B.,;:-" );
}


