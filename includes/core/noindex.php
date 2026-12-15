<?php
/**
 * SEO Magic core module: Noindex.
 *
 * Provider-aware noindex query and post checks.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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
		if ( 'standalone' === smg_get_metadata_provider() ) {
			return [];
		}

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
		} elseif ( 'standalone' !== smg_get_metadata_provider() && ( 'yoast' === $integration || ! $integration ) ) {
			if ( '1' === get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
				return true;
			}
		}

		return false;
	}
}
