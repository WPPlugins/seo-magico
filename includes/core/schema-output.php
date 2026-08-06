<?php
/**
 * SEO Magic core module: Schema Output.
 *
 * Safe standalone custom JSON-LD output and AIOSEO compatibility.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// =============================================================================
// AIOSEO COMPATIBILITY FIX: CUSTOM SCHEMA INJECTION
// =============================================================================

/**
 * Filters the AIOSEO schema graphs.
 */
function smg_modify_aioseo_schema_graph( $graphs ) {
	// AIOSEO's `aioseo_schema_graphs` filter expects graph class names. Returning JSON-LD arrays causes PHP warnings.
	return $graphs;
}

/**
 * Directly outputs the custom schema to the wp_head action.
 */
function smg_output_custom_schema_to_head() {
	if ( ! is_singular() ) {
		return;
	}

	$schema_output_mode  = smg_get_schema_output_mode();
	$active_integrations = function_exists( 'smg_get_active_seo_integrations' ) ? smg_get_active_seo_integrations() : [];

	/*
	 * AIOSEO does not accept raw JSON-LD arrays through its schema graph filter.
	 * If SEO Magic kept waiting for an integration filter here, approved custom
	 * schema was saved in the admin but never printed on the frontend. Keep AIOSEO
	 * untouched and print the approved SEO Magic schema as a separate JSON-LD block.
	 */
	$allow_aioseo_standalone_schema = ( 'seo_plugin_integration' === $schema_output_mode && in_array( 'aioseo', $active_integrations, true ) );

	if ( 'standalone' !== $schema_output_mode && ! $allow_aioseo_standalone_schema ) {
		return;
	}

	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return;
	}

	if ( ! smg_is_custom_schema_approved_for_output( $post_id ) ) {
		return;
	}

	$custom_schema = smg_validate_custom_schema_for_output( get_post_meta( $post_id, '_smg_custom_schema', true ) );
	if ( empty( $custom_schema ) ) {
		return;
	}

	/*
	 * Keep forward slashes escaped so a user-controlled `</script>` sequence
	 * can never terminate the JSON-LD element. Hex-encode HTML-significant
	 * characters as an additional defense-in-depth measure.
	 */
	$json_ld = wp_json_encode(
		$custom_schema,
		JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
	);

	if ( empty( $json_ld ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "\n<script type=\"application/ld+json\" class=\"smg-custom-schema\">" . $json_ld . "</script>\n";
}
add_action( 'wp_head', 'smg_output_custom_schema_to_head', 1 );

