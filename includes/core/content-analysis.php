<?php
/**
 * SEO Magic core module: Content Analysis.
 *
 * Readability helpers, content scan metadata, quality stats and autolinking analysis.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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
 * Keeps SEO Magic's internal coverage data current whenever content changes.
 *
 * This makes new or edited content appear in the Metadata SEO screen without
 * requiring a manual "Analyze and Recalculate" run.
 */
function smg_update_content_scan_meta_on_save( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}

	if ( ! $post || ! in_array( $post->post_type, smg_get_active_post_types(), true ) ) {
		return;
	}

	if ( in_array( $post->post_status, [ 'auto-draft', 'trash' ], true ) ) {
		return;
	}

	$coverage_score = smg_calculate_coverage_for_post_id( $post_id );
	update_post_meta( $post_id, '_smg_coverage_score', $coverage_score );

	$word_count = str_word_count( wp_strip_all_tags( $post->post_content ) );
	update_post_meta( $post_id, '_smg_word_count', $word_count );

	$link_counts = smg_count_links_in_content( $post->post_content );
	update_post_meta( $post_id, '_smg_internal_link_count', $link_counts['internal'] );
	update_post_meta( $post_id, '_smg_external_link_count', $link_counts['external'] );

	$author_id = (int) $post->post_author;
	if ( $author_id > 0 && in_array( 'author', smg_get_active_archive_options(), true ) ) {
		update_user_meta( $author_id, '_smg_coverage_score', smg_calculate_coverage_for_author_id( $author_id ) );
	}
}
add_action( 'save_post', 'smg_update_content_scan_meta_on_save', 25, 2 );

function smg_update_term_scan_meta_on_change( $term_id, $tt_id = 0, $taxonomy = '' ) {
	$taxonomy = sanitize_key( (string) $taxonomy );
	if ( '' === $taxonomy || ! in_array( $taxonomy, smg_get_active_archive_taxonomies(), true ) ) {
		return;
	}

	update_term_meta( (int) $term_id, '_smg_coverage_score', smg_calculate_coverage_for_term_id( $term_id ) );
}
add_action( 'created_term', 'smg_update_term_scan_meta_on_change', 10, 3 );
add_action( 'edited_term', 'smg_update_term_scan_meta_on_change', 10, 3 );

function smg_update_author_scan_meta_on_change( $user_id ) {
	if ( ! in_array( 'author', smg_get_active_archive_options(), true ) ) {
		return;
	}

	update_user_meta( (int) $user_id, '_smg_coverage_score', smg_calculate_coverage_for_author_id( $user_id ) );
}
add_action( 'user_register', 'smg_update_author_scan_meta_on_change', 10, 1 );
add_action( 'profile_update', 'smg_update_author_scan_meta_on_change', 10, 1 );

function smg_update_image_scan_meta_on_change( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
		return;
	}

	$mime_type = get_post_mime_type( $attachment_id );
	if ( ! $mime_type || ! in_array( $mime_type, smg_get_raster_image_mime_types(), true ) ) {
		return;
	}

	update_post_meta( $attachment_id, '_smg_coverage_score', smg_calculate_coverage_for_image_id( $attachment_id ) );
}
add_action( 'add_attachment', 'smg_update_image_scan_meta_on_change', 20, 1 );
add_action( 'edit_attachment', 'smg_update_image_scan_meta_on_change', 20, 1 );

function smg_update_image_scan_meta_after_metadata_generation( $metadata, $attachment_id ) {
	smg_update_image_scan_meta_on_change( $attachment_id );
	return $metadata;
}
add_filter( 'wp_update_attachment_metadata', 'smg_update_image_scan_meta_after_metadata_generation', 120, 2 );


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


