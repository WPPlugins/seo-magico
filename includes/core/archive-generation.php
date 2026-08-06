<?php
/**
 * SEO Magic core module: Archive Generation.
 *
 * Term and author metadata generation, storage and archive-item metadata workflows.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function smg_generate_term_meta_description( $term ) {
	if ( ! $term instanceof WP_Term ) {
		return '';
	}

	$term_description = term_description( $term->term_id, $term->taxonomy );
	$term_description = smg_sanitize_meta_description( $term_description );

	if ( '' !== $term_description ) {
		return $term_description;
	}

	$language    = smg_get_archive_language_code();
	$site_name   = get_bloginfo( 'name' );
	$term_name   = $term->name;
	$template    = smg_get_contextual_archive_fallback_template( $language );
	$description = sprintf( $template, $term_name, $site_name );

	return smg_sanitize_meta_description( $description );
}

function smg_generate_term_meta_description_with_ai( $term, $generation_args = [] ) {
	if ( ! $term instanceof WP_Term ) {
		return '';
	}

	if ( function_exists( 'smg_ai_set_resource_context' ) ) {
		smg_ai_set_resource_context( 'term', $term->term_id );
	}

	$language       = smg_get_archive_language_code();
	$language_name  = smg_get_archive_language_name( $language );
	$options        = get_option( 'smg_settings', [] );
	$options        = is_array( $options ) ? $options : [];
	$site_topic     = sanitize_text_field( (string) ( $options['site_topic'] ?? '' ) );
	$model          = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'meta' ) : ( $options['model_selection'] ?? '' );
	$site_name      = get_bloginfo( 'name' );
	$taxonomy       = get_taxonomy( $term->taxonomy );
	$taxonomy_label = $taxonomy && ! empty( $taxonomy->labels->singular_name ) ? $taxonomy->labels->singular_name : $term->taxonomy;
	$term_url       = get_term_link( $term );
	$term_url       = is_wp_error( $term_url ) ? '' : $term_url;
	$sample_titles  = smg_get_sample_titles_for_term( $term, 8 );
	$context_status = smg_get_term_archive_context_status( $term, $sample_titles );
	if ( empty( $context_status['has_context'] ) ) {
		return new WP_Error( 'smg_insufficient_archive_context', $context_status['message'] );
	}

	$term_desc       = $context_status['term_description'] ?? '';
	$context_level   = $context_status['context_level'] ?? 'full';
	$generation_mode = isset( $generation_args['generation_mode'] ) ? sanitize_key( (string) $generation_args['generation_mode'] ) : 'generate';
	$generation_mode = 'regenerate' === $generation_mode ? 'regenerate' : 'generate';
	$current_values  = isset( $generation_args['current_metadata'] ) && is_array( $generation_args['current_metadata'] ) ? $generation_args['current_metadata'] : [];
	$archive_fields  = [ 'meta_description' ];
	$current_values  = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_values, $archive_fields ) : [];

	$context_lines = [
		'Create SEO metadata for a WordPress archive page, not for a single article.',
		'Return a natural meta description for the archive in the requested language.',
		'Do not use generic filler. Do not mention that the content is organized unless the provided context supports it.',
		'Do not translate names, brands, product names, locations, or proper nouns.',
		'Use only confirmed context. Do not invent products, prices, stock, offers, brands, authors, reviews, guarantees, locations, phone numbers, or claims.',
		'Preferred meta description length: 120 to 155 characters.',
		'Context quality: ' . $context_level,
		'Site name: ' . $site_name,
		'Site topic: ' . $site_topic,
		'Archive type: ' . $taxonomy_label,
		'Taxonomy slug: ' . $term->taxonomy,
		'Term name: ' . $term->name,
		'Term URL: ' . $term_url,
		'Term description: ' . $term_desc,
	];

	if ( ! empty( $sample_titles ) ) {
		$context_lines[] = 'Recent items in this archive:';
		foreach ( $sample_titles as $title ) {
			$context_lines[] = '- ' . $title;
		}
	} else {
		$context_lines[] = 'Recent items in this archive: none provided.';
		$context_lines[] = 'If context quality is limited, write a cautious description based only on the term name, archive type, site name, and site topic.';
	}

	$context_lines[] = 'Language: ' . $language_name . ' (' . $language . ')';
	if ( 'regenerate' === $generation_mode && function_exists( 'smg_build_regeneration_instruction' ) ) {
		$context_lines[] = smg_build_regeneration_instruction( $current_values, $archive_fields );
	}

	$proxy_data = [
		'content'          => implode( "\n", array_filter( $context_lines, static function( $line ) { return '' !== trim( (string) $line ); } ) ),
		'language'         => $language,
		'site_topic'       => $site_topic,
		'generation_mode'  => $generation_mode,
		'current_metadata' => $current_values,
	];

	if ( function_exists( 'smg_call_ai_proxy' ) ) {
		$json_data = smg_call_ai_proxy( 'post_metadata', $proxy_data, $model );
		if ( is_wp_error( $json_data ) ) {
			return $json_data;
		}

		if ( is_array( $json_data ) ) {
			$description = smg_clean_ai_label( $json_data['meta_description'] ?? '' );
			$description = smg_sanitize_meta_description( $description );
			if ( '' !== $description ) {
				return $description;
			}
		}
	}

	$fallback = smg_generate_term_meta_description( $term );
	if ( '' !== $fallback ) {
		return $fallback;
	}

	return new WP_Error(
		'smg_empty_ai_archive_response',
		__( 'The AI did not return a usable meta description for this archive.', 'seo-magico' )
	);
}

function smg_get_term_meta_description( $term_id ) {
	$description = get_term_meta( (int) $term_id, '_smg_meta_description', true );

	return smg_sanitize_meta_description( $description );
}

function smg_save_term_meta_description( $term_id, $description ) {
	$description = smg_sanitize_meta_description( $description );
	if ( '' === $description ) {
		return false;
	}

	return update_term_meta( (int) $term_id, '_smg_meta_description', $description );
}

function smg_generate_author_meta_description( $author_id ) {
	$author_id   = (int) $author_id;
	$site_name   = get_bloginfo( 'name' );
	$author_name = get_the_author_meta( 'display_name', $author_id );
	$bio         = get_the_author_meta( 'description', $author_id );

	if ( '' !== trim( (string) $bio ) ) {
		$description = $bio;
	} else {
		$language    = smg_get_archive_language_code();
		$template    = smg_get_contextual_author_fallback_template( $language );
		$description = sprintf( $template, $author_name, $site_name );
	}

	return smg_sanitize_meta_description( $description );
}

function smg_generate_author_meta_description_with_ai( $author_id, $generation_args = [] ) {
	$author_id = (int) $author_id;
	$author    = get_user_by( 'id', $author_id );

	if ( ! $author ) {
		return '';
	}

	if ( function_exists( 'smg_ai_set_resource_context' ) ) {
		smg_ai_set_resource_context( 'author', $author_id );
	}

	$language      = smg_get_archive_language_code();
	$language_name = smg_get_archive_language_name( $language );
	$options       = get_option( 'smg_settings', [] );
	$options       = is_array( $options ) ? $options : [];
	$site_topic    = sanitize_text_field( (string) ( $options['site_topic'] ?? '' ) );
	$model         = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'meta' ) : ( $options['model_selection'] ?? '' );
	$site_name     = get_bloginfo( 'name' );
	$author_name   = get_the_author_meta( 'display_name', $author_id );
	$sample_titles  = smg_get_sample_titles_for_author( $author_id, 8 );
	$context_status = smg_get_author_archive_context_status( $author_id, $sample_titles );
	if ( empty( $context_status['has_context'] ) ) {
		return new WP_Error( 'smg_insufficient_archive_context', $context_status['message'] );
	}

	$bio             = $context_status['author_bio'] ?? '';
	$context_level   = $context_status['context_level'] ?? 'full';
	$generation_mode = isset( $generation_args['generation_mode'] ) ? sanitize_key( (string) $generation_args['generation_mode'] ) : 'generate';
	$generation_mode = 'regenerate' === $generation_mode ? 'regenerate' : 'generate';
	$current_values  = isset( $generation_args['current_metadata'] ) && is_array( $generation_args['current_metadata'] ) ? $generation_args['current_metadata'] : [];
	$archive_fields  = [ 'meta_description' ];
	$current_values  = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_values, $archive_fields ) : [];

	$context_lines = [
		'Create SEO metadata for a WordPress author archive page, not for a single article.',
		'Return a natural meta description for the author archive in the requested language.',
		'Do not use generic filler. Do not invent expertise, credentials, locations, or claims.',
		'Do not translate names, brands, product names, locations, or proper nouns.',
		'Use only confirmed context. If only the author name is available, describe the author archive cautiously without inventing expertise or publication volume.',
		'Preferred meta description length: 120 to 155 characters.',
		'Context quality: ' . $context_level,
		'Site name: ' . $site_name,
		'Site topic: ' . $site_topic,
		'Author name: ' . $author_name,
		'Author bio: ' . $bio,
	];

	if ( ! empty( $sample_titles ) ) {
		$context_lines[] = 'Recent posts by this author:';
		foreach ( $sample_titles as $title ) {
			$context_lines[] = '- ' . $title;
		}
	} else {
		$context_lines[] = 'Recent posts by this author: none provided.';
	}

	$context_lines[] = 'Language: ' . $language_name . ' (' . $language . ')';
	if ( 'regenerate' === $generation_mode && function_exists( 'smg_build_regeneration_instruction' ) ) {
		$context_lines[] = smg_build_regeneration_instruction( $current_values, $archive_fields );
	}

	$proxy_data = [
		'content'          => implode( "\n", array_filter( $context_lines, static function( $line ) { return '' !== trim( (string) $line ); } ) ),
		'language'         => $language,
		'site_topic'       => $site_topic,
		'generation_mode'  => $generation_mode,
		'current_metadata' => $current_values,
	];

	if ( function_exists( 'smg_call_ai_proxy' ) ) {
		$json_data = smg_call_ai_proxy( 'post_metadata', $proxy_data, $model );
		if ( is_wp_error( $json_data ) ) {
			return $json_data;
		}

		if ( is_array( $json_data ) ) {
			$description = smg_clean_ai_label( $json_data['meta_description'] ?? '' );
			$description = smg_sanitize_meta_description( $description );
			if ( '' !== $description ) {
				return $description;
			}
		}
	}

	$fallback = smg_generate_author_meta_description( $author_id );
	if ( '' !== $fallback ) {
		return $fallback;
	}

	return new WP_Error(
		'smg_empty_ai_archive_response',
		__( 'The AI did not return a usable meta description for this author archive.', 'seo-magico' )
	);
}

function smg_get_author_meta_description( $author_id ) {
	$description = get_user_meta( (int) $author_id, '_smg_meta_description', true );

	return smg_sanitize_meta_description( $description );
}

function smg_save_author_meta_description( $author_id, $description ) {
	$description = smg_sanitize_meta_description( $description );
	if ( '' === $description ) {
		return false;
	}

	return update_user_meta( (int) $author_id, '_smg_meta_description', $description );
}

function smg_get_current_archive_meta_description( $persist_fallback = false ) {
	if ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term ) {
			return '';
		}

		if ( ! in_array( $term->taxonomy, smg_get_active_archive_taxonomies(), true ) ) {
			return '';
		}

		$description = smg_get_term_meta_description( $term->term_id );
		if ( '' !== $description ) {
			return $description;
		}

		$description = smg_generate_term_meta_description( $term );
		if ( $persist_fallback && '' !== $description ) {
			smg_save_term_meta_description( $term->term_id, $description );
		}

		return $description;
	}

	if ( is_author() ) {
		if ( ! in_array( 'author', smg_get_active_archive_options(), true ) ) {
			return '';
		}

		$author = get_queried_object();
		if ( ! $author || empty( $author->ID ) ) {
			return '';
		}

		$author_id   = (int) $author->ID;
		$description = smg_get_author_meta_description( $author_id );
		if ( '' !== $description ) {
			return $description;
		}

		$description = smg_generate_author_meta_description( $author_id );
		if ( $persist_fallback && '' !== $description ) {
			smg_save_author_meta_description( $author_id, $description );
		}

		return $description;
	}

	return '';
}

function smg_calculate_coverage_for_term_id( $term_id ) {
	return '' !== smg_get_term_meta_description( $term_id ) ? 100 : 0;
}

function smg_calculate_coverage_for_author_id( $author_id ) {
	return '' !== smg_get_author_meta_description( $author_id ) ? 100 : 0;
}

function smg_get_metadata_for_archive_item( $archive_id, $archive_type ) {
	$archive_id   = (int) $archive_id;
	$archive_type = sanitize_key( (string) $archive_type );

	if ( 'term' === $archive_type ) {
		return [
			'meta_description' => smg_get_term_meta_description( $archive_id ),
		];
	}

	if ( 'author' === $archive_type ) {
		return [
			'meta_description' => smg_get_author_meta_description( $archive_id ),
		];
	}

	return [ 'meta_description' => '' ];
}

function smg_save_metadata_for_archive_item( $archive_id, $archive_type, $metadata ) {
	$archive_id   = (int) $archive_id;
	$archive_type = sanitize_key( (string) $archive_type );
	$description  = is_array( $metadata ) ? ( $metadata['meta_description'] ?? '' ) : '';
	$description  = smg_sanitize_meta_description( $description );

	if ( $archive_id <= 0 || '' === $description ) {
		return new WP_Error(
			'invalid_archive_metadata',
			__( 'A valid meta description is required before saving.', 'seo-magico' ),
			[ 'status' => 400, 'retryable' => false ]
		);
	}

	if ( 'term' === $archive_type ) {
		$term = get_term( $archive_id );
		if ( ! $term instanceof WP_Term ) {
			return new WP_Error(
				'invalid_term',
				__( 'Could not find the taxonomy term.', 'seo-magico' ),
				[ 'status' => 404, 'retryable' => false ]
			);
		}

		$saved = smg_save_term_meta_description( $archive_id, $description );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		clean_term_cache( $archive_id, $term->taxonomy );
		wp_cache_delete( $archive_id, 'term_meta' );
		$stored = smg_get_term_meta_description( $archive_id );

		if ( $stored !== $description ) {
			return new WP_Error(
				'archive_metadata_not_saved',
				__( 'SEO Magic could not verify that the taxonomy metadata was saved.', 'seo-magico' ),
				[ 'status' => 500, 'retryable' => true ]
			);
		}

		$coverage = smg_calculate_coverage_for_term_id( $archive_id );
		update_term_meta( $archive_id, '_smg_coverage_score', $coverage );
		smg_invalidate_content_attention_snapshot();
		return $coverage;
	}

	if ( 'author' === $archive_type ) {
		$author = get_user_by( 'id', $archive_id );
		if ( ! $author ) {
			return new WP_Error(
				'invalid_author',
				__( 'Could not find the author.', 'seo-magico' ),
				[ 'status' => 404, 'retryable' => false ]
			);
		}

		$saved = smg_save_author_meta_description( $archive_id, $description );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		wp_cache_delete( $archive_id, 'user_meta' );
		$stored = smg_get_author_meta_description( $archive_id );

		if ( $stored !== $description ) {
			return new WP_Error(
				'archive_metadata_not_saved',
				__( 'SEO Magic could not verify that the author metadata was saved.', 'seo-magico' ),
				[ 'status' => 500, 'retryable' => true ]
			);
		}

		$coverage = smg_calculate_coverage_for_author_id( $archive_id );
		update_user_meta( $archive_id, '_smg_coverage_score', $coverage );
		smg_invalidate_content_attention_snapshot();
		return $coverage;
	}

	return new WP_Error(
		'invalid_archive_type',
		__( 'Invalid archive type.', 'seo-magico' ),
		[ 'status' => 400, 'retryable' => false ]
	);
}

function smg_generate_metadata_for_archive_item( $archive_id, $archive_type, $generation_args = [] ) {
	$archive_id   = (int) $archive_id;
	$archive_type = sanitize_key( (string) $archive_type );

	if ( 'term' === $archive_type ) {
		$term = get_term( $archive_id );
		if ( ! $term || is_wp_error( $term ) || ! $term instanceof WP_Term ) {
			return new WP_Error( 'invalid_term', __( 'Could not find the taxonomy term.', 'seo-magico' ) );
		}

		$description = smg_generate_term_meta_description_with_ai( $term, $generation_args );
		if ( is_wp_error( $description ) ) {
			return $description;
		}

		return [
			'meta_description' => $description,
		];
	}

	if ( 'author' === $archive_type ) {
		$author = get_user_by( 'id', $archive_id );
		if ( ! $author ) {
			return new WP_Error( 'invalid_author', __( 'Could not find the author.', 'seo-magico' ) );
		}

		$description = smg_generate_author_meta_description_with_ai( $archive_id, $generation_args );
		if ( is_wp_error( $description ) ) {
			return $description;
		}

		return [
			'meta_description' => $description,
		];
	}

	return new WP_Error( 'invalid_archive_type', __( 'Invalid archive type.', 'seo-magico' ) );
}

