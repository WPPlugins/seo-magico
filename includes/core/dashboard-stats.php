<?php
/**
 * SEO Magic core module: Dashboard Stats.
 *
 * Dashboard snapshots, coverage metrics and image/content SEO statistics.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


if ( ! function_exists( 'smg_get_dashboard_coverage_percentage' ) ) {
	/**
	 * Returns a dashboard coverage percentage without rounding incomplete data to 100%.
	 *
	 * A displayed 100% is reserved for a genuinely complete dataset. When at
	 * least one item requires attention, the result is always capped at 99.
	 * Flooring also keeps tiny deficits visible instead of rounding them away.
	 *
	 * @param int $filled_fields Number of completed fields.
	 * @param int $total_fields Total number of fields considered.
	 * @param int $items_with_issues Number of items that still require attention.
	 * @return int Percentage from 0 to 100.
	 */
	function smg_get_dashboard_coverage_percentage( $filled_fields, $total_fields, $items_with_issues = 0 ) {
		$filled_fields     = max( 0, (int) $filled_fields );
		$total_fields      = max( 0, (int) $total_fields );
		$items_with_issues = max( 0, (int) $items_with_issues );

		if ( 0 === $total_fields ) {
			return $items_with_issues > 0 ? 0 : 100;
		}

		$filled_fields = min( $filled_fields, $total_fields );
		$percentage    = (int) floor( ( $filled_fields / $total_fields ) * 100 );

		if ( $items_with_issues > 0 ) {
			$percentage = min( 99, $percentage );
		}

		return max( 0, min( 100, $percentage ) );
	}
}

if ( ! function_exists( 'smg_mark_review_notice_completed' ) ) {
	/**
	 * Persists the completed-review choice for the current site and user.
	 *
	 * @param int $user_id WordPress user ID. Defaults to the current user.
	 * @return bool True when the choice can be read back from both stores.
	 */
	function smg_mark_review_notice_completed( $user_id = 0 ) {
		$user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}

		update_user_meta( $user_id, '_smg_review_notice_dismissed', '1' );
		update_option( 'smg_review_notice_completed', '1', false );

		wp_cache_delete( $user_id, 'user_meta' );
		wp_cache_delete( 'smg_review_notice_completed', 'options' );

		return '1' === (string) get_user_meta( $user_id, '_smg_review_notice_dismissed', true )
			&& '1' === (string) get_option( 'smg_review_notice_completed', '' );
	}
}

if ( ! function_exists( 'smg_invalidate_content_attention_snapshot' ) ) {
	function smg_invalidate_content_attention_snapshot() {
		delete_transient( 'smg_content_attention_snapshot_v1' );
	}
}

if ( ! function_exists( 'smg_invalidate_content_attention_on_post_change' ) ) {
	function smg_invalidate_content_attention_on_post_change( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		smg_invalidate_content_attention_snapshot();
	}
	add_action( 'save_post', 'smg_invalidate_content_attention_on_post_change', 20, 1 );
}

if ( ! function_exists( 'smg_invalidate_content_attention_on_term_change' ) ) {
	function smg_invalidate_content_attention_on_term_change() {
		smg_invalidate_content_attention_snapshot();
	}
	add_action( 'created_term', 'smg_invalidate_content_attention_on_term_change', 20, 0 );
	add_action( 'edited_term', 'smg_invalidate_content_attention_on_term_change', 20, 0 );
	add_action( 'delete_term', 'smg_invalidate_content_attention_on_term_change', 20, 0 );
	add_action( 'profile_update', 'smg_invalidate_content_attention_on_term_change', 20, 0 );
}

if ( ! function_exists( 'smg_get_content_attention_snapshot' ) ) {
	/**
	 * Builds a live, reusable snapshot of content items whose SEO metadata is incomplete.
	 *
	 * The dashboard and the Metadata SEO "Needs attention" filter consume the same
	 * snapshot so the headline count can always be traced to visible rows.
	 *
	 * @param bool $force_refresh Whether to ignore the short-lived cached snapshot.
	 * @return array<string,mixed>
	 */
	function smg_get_content_attention_snapshot( $force_refresh = false ) {
		$cache_key          = 'smg_content_attention_snapshot_v1';
		$integration        = smg_get_metadata_provider();
		$meta_keys          = smg_get_seo_meta_keys( $integration );
		$active_post_types  = array_values( array_filter( array_map( 'sanitize_key', (array) smg_get_active_post_types() ), 'post_type_exists' ) );
		$archive_options    = array_values( array_map( 'sanitize_key', (array) smg_get_active_archive_options() ) );
		$signature          = md5( wp_json_encode( [ $integration, $active_post_types, $archive_options ] ) );

		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) && isset( $cached['signature'] ) && hash_equals( (string) $cached['signature'], $signature ) ) {
				return $cached;
			}
		}

		$post_issue_ids    = [];
		$archive_issue_uids = [];
		$total_fields      = 0;
		$filled_fields     = 0;
		$total_items       = 0;

		if ( ! empty( $meta_keys ) && ! empty( $active_post_types ) ) {
			$post_ids = get_posts(
				[
					'post_type'              => $active_post_types,
					'posts_per_page'         => -1,
					'post_status'            => [ 'publish', 'draft', 'pending', 'future', 'private' ],
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'meta_query'             => [ smg_get_noindex_meta_query() ],
				]
			);

			if ( ! empty( $post_ids ) ) {
				update_meta_cache( 'post', $post_ids );
			}

			$total_items += count( $post_ids );
			foreach ( $post_ids as $post_id ) {
				$filled_for_post = 0;
				foreach ( $meta_keys as $clean_name => $db_key ) {
					++$total_fields;
					$value = smg_get_seo_meta_value( $post_id, $clean_name, $integration );
					if ( is_string( $value ) && '' !== trim( $value ) ) {
						++$filled_fields;
						++$filled_for_post;
					}
				}

				$score        = count( $meta_keys ) > 0 ? (int) round( ( $filled_for_post / count( $meta_keys ) ) * 100 ) : 100;
				$cached_score = get_post_meta( $post_id, '_smg_coverage_score', true );
				if ( '' === $cached_score || (int) $cached_score !== $score ) {
					update_post_meta( $post_id, '_smg_coverage_score', $score );
				}
				if ( get_post_meta( $post_id, '_smg_coverage_provider', true ) !== $integration ) {
					update_post_meta( $post_id, '_smg_coverage_provider', $integration );
				}
				if ( $score < 100 ) {
					$post_issue_ids[] = (int) $post_id;
				}
			}
		}

		$archive_items = function_exists( 'smg_get_archive_items_for_admin' ) ? smg_get_archive_items_for_admin( 'archives' ) : [];
		foreach ( $archive_items as $archive_item ) {
			++$total_items;
			++$total_fields;
			$coverage = isset( $archive_item['coverage'] ) ? (int) $archive_item['coverage'] : 0;
			if ( $coverage >= 100 ) {
				++$filled_fields;
			} elseif ( ! empty( $archive_item['uid'] ) ) {
				$archive_issue_uids[] = sanitize_text_field( (string) $archive_item['uid'] );
			}
		}

		$snapshot = [
			'signature'             => $signature,
			'generated_at'          => time(),
			'post_issue_ids'        => array_values( array_unique( $post_issue_ids ) ),
			'archive_issue_uids'    => array_values( array_unique( $archive_issue_uids ) ),
			'content_issues'        => count( $post_issue_ids ),
			'archive_issues'        => count( $archive_issue_uids ),
			'items_with_issues'     => count( $post_issue_ids ) + count( $archive_issue_uids ),
			'total_fields'          => $total_fields,
			'filled_fields'         => $filled_fields,
			'total_items'           => $total_items,
			'coverage_percentage'   => smg_get_dashboard_coverage_percentage( $filled_fields, $total_fields, count( $post_issue_ids ) + count( $archive_issue_uids ) ),
		];

		set_transient( $cache_key, $snapshot, 5 * MINUTE_IN_SECONDS );
		return $snapshot;
	}
}

function smg_get_seo_analysis_results() {
	$snapshot = smg_get_content_attention_snapshot( true );

	return [
		'coverage_percentage' => (int) $snapshot['coverage_percentage'],
		'posts_with_issues'   => (int) $snapshot['items_with_issues'],
		'content_issues'      => (int) $snapshot['content_issues'],
		'archive_issues'      => (int) $snapshot['archive_issues'],
		'total_posts'         => (int) $snapshot['total_items'],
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

	$coverage_percentage = smg_get_dashboard_coverage_percentage( $filled_fields, $total_fields, $images_with_issues );
	return [
		'coverage_percentage' => $coverage_percentage,
		'images_with_issues'  => $images_with_issues,
	];
}

function smg_calculate_coverage_for_post_id( $post_id, $keys = null ) {
	$integration = smg_get_metadata_provider();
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

function smg_get_display_coverage_for_post_id( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 ) {
		return 0;
	}

	$cached_score = get_post_meta( $post_id, '_smg_coverage_score', true );
	$needs_recalc = ( '' === $cached_score || null === $cached_score || get_post_meta( $post_id, '_smg_coverage_provider', true ) !== smg_get_metadata_provider() );

	if ( ! $needs_recalc && 0 === (int) $cached_score ) {
		$metadata = smg_get_metadata_for_post_id( $post_id );
		foreach ( $metadata as $value ) {
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$needs_recalc = true;
				break;
			}
		}
	}

	if ( $needs_recalc ) {
		$live_score = smg_calculate_coverage_for_post_id( $post_id );
		update_post_meta( $post_id, '_smg_coverage_score', $live_score );
		update_post_meta( $post_id, '_smg_coverage_provider', smg_get_metadata_provider() );
		return (int) $live_score;
	}

	return max( 0, min( 100, (int) $cached_score ) );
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

