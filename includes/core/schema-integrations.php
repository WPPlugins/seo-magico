<?php
/**
 * SEO Magic core module: Schema Integrations.
 *
 * Schema validation, output modes and Yoast/Rank Math integration hooks.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// =============================================================================
// PLUGIN INTEGRATIONS (HOOKS & FILTERS)
// =============================================================================

function smg_get_schema_output_mode() {
	$mode = apply_filters( 'smg_schema_output_mode', '' );
	if ( in_array( $mode, [ 'seo_plugin_integration', 'standalone', 'disabled' ], true ) ) {
		return $mode;
	}

	$active_integrations = function_exists( 'smg_get_active_seo_integrations' ) ? smg_get_active_seo_integrations() : [];
	return empty( $active_integrations ) ? 'standalone' : 'seo_plugin_integration';
}

function smg_schema_type_matches( $schema, $type ) {
	$schema_type = $schema['@type'] ?? '';
	if ( is_array( $schema_type ) ) {
		return in_array( $type, $schema_type, true );
	}

	return $schema_type === $type;
}

function smg_is_custom_schema_approved_for_output( $post_id ) {
	$state = get_post_meta( $post_id, '_smg_schema_state', true );

	if ( in_array( $state, [ 'draft', 'disabled' ], true ) ) {
		return false;
	}

	if ( 'approved' === $state ) {
		return true;
	}

	/*
	 * Legacy compatibility: schema saved before the Pro draft/approval workflow
	 * did not have a state meta. Keep valid legacy schema visible unless a site
	 * opts into stricter behavior with this filter.
	 */
	return (bool) apply_filters( 'smg_allow_legacy_schema_without_state', true, $post_id );
}

/**
 * Recursively sanitizes JSON-LD before it is stored in post meta.
 *
 * Schema keys and scalar types are preserved, while every user-controlled
 * string is converted to plain text. This prevents HTML/script fragments from
 * being persisted inside FAQ answers, product names, reviews or other fields.
 *
 * @param mixed $value Schema value.
 * @return mixed Sanitized schema value.
 */
function smg_sanitize_custom_schema_for_storage( $value ) {
	if ( is_array( $value ) ) {
		$sanitized = [];
		foreach ( $value as $key => $item ) {
			$sanitized[ $key ] = smg_sanitize_custom_schema_for_storage( $item );
		}
		return $sanitized;
	}

	if ( is_string( $value ) ) {
		return sanitize_text_field( wp_strip_all_tags( $value, true ) );
	}

	if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) || null === $value ) {
		return $value;
	}

	return null;
}

function smg_validate_schema_node_for_output( $schema ) {
	if ( ! is_array( $schema ) || empty( $schema['@type'] ) ) {
		return false;
	}

	if ( smg_schema_type_matches( $schema, 'FAQPage' ) ) {
		if ( empty( $schema['mainEntity'] ) || ! is_array( $schema['mainEntity'] ) ) {
			return false;
		}

		foreach ( $schema['mainEntity'] as $question ) {
			if ( empty( $question['name'] ) || empty( $question['acceptedAnswer']['text'] ) ) {
				return false;
			}
		}
	}

	if ( smg_schema_type_matches( $schema, 'HowTo' ) ) {
		if ( empty( $schema['step'] ) || ! is_array( $schema['step'] ) ) {
			return false;
		}
	}

	if ( smg_schema_type_matches( $schema, 'Product' ) ) {
		if ( empty( $schema['name'] ) ) {
			return false;
		}

		if ( empty( $schema['offers'] ) ) {
			return false;
		}

		$offers       = isset( $schema['offers'][0] ) ? $schema['offers'] : [ $schema['offers'] ];
		$valid_offers = [];
		foreach ( $offers as $offer ) {
			if ( is_array( $offer ) && ! empty( $offer['price'] ) && ! empty( $offer['priceCurrency'] ) && ! empty( $offer['availability'] ) ) {
				$valid_offers[] = $offer;
			}
		}

		if ( empty( $valid_offers ) ) {
			return false;
		}

		$schema['offers'] = 1 === count( $valid_offers ) ? $valid_offers[0] : $valid_offers;

		if ( isset( $schema['aggregateRating'] ) && ( empty( $schema['aggregateRating']['ratingValue'] ) || ( empty( $schema['aggregateRating']['reviewCount'] ) && empty( $schema['aggregateRating']['ratingCount'] ) ) ) ) {
			unset( $schema['aggregateRating'] );
		}

		if ( isset( $schema['review'] ) ) {
			$reviews       = isset( $schema['review'][0] ) ? $schema['review'] : [ $schema['review'] ];
			$valid_reviews = [];
			foreach ( $reviews as $review ) {
				if ( is_array( $review ) && ! empty( $review['reviewRating']['ratingValue'] ) && ! empty( $review['author']['name'] ) ) {
					$valid_reviews[] = $review;
				}
			}
			if ( empty( $valid_reviews ) ) {
				unset( $schema['review'] );
			} else {
				$schema['review'] = 1 === count( $valid_reviews ) ? $valid_reviews[0] : $valid_reviews;
			}
		}
	}

	return $schema;
}

function smg_validate_custom_schema_for_output( $custom_schema ) {
	if ( empty( $custom_schema ) ) {
		return false;
	}

	if ( is_string( $custom_schema ) ) {
		$custom_schema = json_decode( trim( $custom_schema ), true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $custom_schema ) ) {
			return false;
		}
	}

	if ( ! is_array( $custom_schema ) ) {
		return false;
	}

	// Also sanitize legacy values already stored by earlier plugin versions.
	$custom_schema = smg_sanitize_custom_schema_for_storage( $custom_schema );

	if ( isset( $custom_schema['@graph'] ) && is_array( $custom_schema['@graph'] ) ) {
		$valid_graph = [];
		foreach ( $custom_schema['@graph'] as $node ) {
			$valid_node = smg_validate_schema_node_for_output( $node );
			if ( false !== $valid_node ) {
				$valid_graph[] = $valid_node;
			}
		}

		if ( empty( $valid_graph ) ) {
			return false;
		}

		$custom_schema['@graph'] = $valid_graph;
		return $custom_schema;
	}

	return smg_validate_schema_node_for_output( $custom_schema );
}

add_action( 'plugins_loaded', 'smg_setup_integrations' );
/**
 * Detects the active SEO plugin and adds the corresponding filters for the schema.
 */
function smg_setup_integrations() {
	$integration = smg_get_active_seo_integration();

	switch ( $integration ) {
		case 'yoast':
			add_filter( 'wpseo_metadesc', 'smg_filter_archive_meta_description', 20, 1 );
			add_filter( 'wpseo_schema_graph', 'smg_modify_yoast_schema_graph', 99, 2 );
			add_filter( 'wpseo_opengraph_image', 'smg_custom_og_image_for_yoast', 20, 1 );
			break;
		case 'rankmath':
			add_filter( 'rank_math/frontend/description', 'smg_filter_archive_meta_description', 20, 1 );
			add_filter( 'rank_math/json_ld', 'smg_modify_rank_math_schema', 99, 2 );
			add_filter( 'rank_math/opengraph/facebook/image', 'smg_custom_og_image_for_rank_math', 20, 2 );
			add_filter( 'rank_math/opengraph/twitter/image', 'smg_custom_twitter_image_for_rank_math', 20, 2 );
			break;
		case 'aioseo':
			add_filter( 'aioseo_description', 'smg_filter_archive_meta_description', 20, 1 );
			add_filter( 'aioseo_meta_description', 'smg_filter_archive_meta_description', 20, 1 );
			add_filter( 'aioseo_frontend_description', 'smg_filter_archive_meta_description', 20, 1 );
			// AIOSEO expects graph class names here, not raw JSON-LD arrays. Keep its schema untouched in this hotfix.
			add_action( 'wp_head', 'smg_output_custom_og_image_tag', 5 );
			break;
	}
}

function smg_filter_archive_meta_description( $description ) {
	$archive_description = smg_get_current_archive_meta_description( false );
	if ( '' === $archive_description ) {
		return $description;
	}

	return $archive_description;
}

function smg_output_archive_meta_description() {
	if ( is_admin() ) {
		return;
	}

	$active_integrations = function_exists( 'smg_get_active_seo_integrations' ) ? smg_get_active_seo_integrations() : [];
	if ( ! empty( $active_integrations ) ) {
		return;
	}

	static $printed = false;
	if ( $printed ) {
		return;
	}

	$description = smg_get_current_archive_meta_description( false );
	if ( '' === $description ) {
		return;
	}

	$printed = true;
	echo "\n" . '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";
}
add_action( 'wp_head', 'smg_output_archive_meta_description', 1 );


function smg_modify_yoast_schema_graph( $graph_pieces, $context ) {
	if ( ! is_object( $context ) || ! property_exists( $context, 'id' ) || ! property_exists( $context, 'canonical' ) ) {
		return $graph_pieces;
	}

	$post_id = $context->id;
	if ( ! smg_is_custom_schema_approved_for_output( $post_id ) ) {
		return $graph_pieces;
	}

	$custom_schema = smg_validate_custom_schema_for_output( get_post_meta( $post_id, '_smg_custom_schema', true ) );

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

	if ( ! smg_is_custom_schema_approved_for_output( $post_id ) ) {
		return $data;
	}

	$custom_schema = smg_validate_custom_schema_for_output( get_post_meta( $post_id, '_smg_custom_schema', true ) );

	if ( ! empty( $custom_schema ) && is_array( $custom_schema ) ) {
		if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
			foreach ( $data['@graph'] as $key => $graph_piece ) {
				if ( isset( $graph_piece['@type'] ) && in_array( $graph_piece['@type'], [ 'Article', 'WebPage', 'NewsArticle' ], true ) ) {
					$data['@graph'][ $key ] = $custom_schema;
					return $data;
				}
			}
		}

		if ( ! isset( $data['@graph'] ) || ! is_array( $data['@graph'] ) ) {
			$data['@graph'] = [];
		}
		$data['@graph'][] = $custom_schema;
	}

	return $data;
}



