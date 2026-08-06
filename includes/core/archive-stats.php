<?php
/**
 * SEO Magic core module: Archive Stats.
 *
 * Archive admin listings, recalculation queues and archive coverage statistics.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function smg_get_archive_items_for_admin( $archive_filter = 'archives', $search_term = '' ) {
	$archive_filter = sanitize_key( (string) $archive_filter );
	$search_term    = trim( (string) $search_term );
	$items          = [];

	$taxonomies = [];

	if ( in_array( $archive_filter, [ 'all', 'archives', 'archive_all' ], true ) ) {
		$taxonomies = smg_get_active_archive_taxonomies_by_group( 'all' );
	} elseif ( 'archive_category' === $archive_filter ) {
		$taxonomies = smg_get_active_archive_taxonomies_by_group( 'category' );
	} elseif ( 'archive_post_tag' === $archive_filter ) {
		$taxonomies = smg_get_active_archive_taxonomies_by_group( 'post_tag' );
	} elseif ( 'archive_taxonomies' === $archive_filter ) {
		$taxonomies = smg_get_active_archive_taxonomies_by_group( 'custom_taxonomies' );
	}

	if ( ! empty( $taxonomies ) ) {
		$terms = get_terms( [
			'taxonomy'   => $taxonomies,
			'hide_empty' => false,
		] );

		if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( ! $term instanceof WP_Term ) {
					continue;
				}

				$taxonomy_object = get_taxonomy( $term->taxonomy );
				$taxonomy_label  = $taxonomy_object && ! empty( $taxonomy_object->labels->singular_name ) ? $taxonomy_object->labels->singular_name : $term->taxonomy;
				$title           = sprintf(
					/* translators: 1: Taxonomy label. 2: Term name. */
					__( '%1$s: %2$s', 'seo-magico' ),
					$taxonomy_label,
					$term->name
				);

				if ( '' !== $search_term && false === stripos( $title, $search_term ) ) {
					continue;
				}

				$items[] = [
					'id'           => (int) $term->term_id,
					'uid'          => 'term-' . (int) $term->term_id,
					'item_type'    => 'archive',
					'archive_type' => 'term',
					'taxonomy'     => $term->taxonomy,
					'title'        => esc_html( $title ),
					'link'         => esc_url( get_edit_term_link( $term->term_id, $term->taxonomy ) ),
					'coverage'     => smg_calculate_coverage_for_term_id( $term->term_id ),
				];
			}
		}
	}

	$include_authors = in_array( $archive_filter, [ 'all', 'archives', 'archive_all', 'archive_authors' ], true )
		&& in_array( 'author', smg_get_active_archive_options(), true );

	if ( $include_authors ) {
		$authors = get_users( [
			'has_published_posts' => true,
			'fields'              => [ 'ID', 'display_name' ],
		] );

		foreach ( $authors as $author ) {
			$author_id   = isset( $author->ID ) ? (int) $author->ID : 0;
			$author_name = isset( $author->display_name ) ? $author->display_name : '';
			if ( $author_id <= 0 || '' === $author_name ) {
				continue;
			}

			$title = sprintf(
				/* translators: %s: Author display name. */
				__( 'Author: %s', 'seo-magico' ),
				$author_name
			);

			if ( '' !== $search_term && false === stripos( $title, $search_term ) ) {
				continue;
			}

			$items[] = [
				'id'           => $author_id,
				'uid'          => 'author-' . $author_id,
				'item_type'    => 'archive',
				'archive_type' => 'author',
				'taxonomy'     => '',
				'title'        => esc_html( $title ),
				'link'         => esc_url( get_edit_user_link( $author_id ) ),
				'coverage'     => smg_calculate_coverage_for_author_id( $author_id ),
			];
		}
	}

	return $items;
}

function smg_get_archive_recalculation_items() {
	return array_map(
		function ( $item ) {
			return [
				'id'           => (int) $item['id'],
				'archive_type' => sanitize_key( $item['archive_type'] ?? '' ),
			];
		},
		smg_get_archive_items_for_admin( 'archives' )
	);
}

function smg_get_archive_seo_analysis_results() {
	$items             = smg_get_archive_items_for_admin( 'archives' );
	$total_items       = count( $items );
	$items_with_issues = 0;
	$filled_fields     = 0;

	foreach ( $items as $item ) {
		if ( ! empty( $item['coverage'] ) ) {
			++$filled_fields;
		} else {
			++$items_with_issues;
		}
	}

	return [
		'total_fields'        => $total_items,
		'filled_fields'       => $filled_fields,
		'items_with_issues'   => $items_with_issues,
		'total_archive_items' => $total_items,
	];
}

