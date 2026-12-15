<?php
/**
 * SEO Magic core module: Metadata.
 *
 * Post and image metadata read/write helpers and word-count tracking.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function smg_get_metadata_for_post_id( $post_id ) {
	$integration = smg_get_metadata_provider();
	$keys        = smg_get_seo_meta_keys( $integration );
	$metadata    = array_fill_keys(
		[ 'meta_title', 'meta_description', 'og_title', 'og_description', 'twitter_title', 'twitter_description' ],
		''
	);
	foreach ( $keys as $clean_name => $db_key ) {
		$metadata[ $clean_name ] = smg_get_seo_meta_value( $post_id, $clean_name, $integration );
	}
	return $metadata;
}

function smg_save_metadata_for_post_id( $post_id, $metadata ) {
	global $wpdb;
	$integration = smg_get_metadata_provider();
	$meta_keys   = smg_get_seo_meta_keys( $integration );

	if ( empty( $meta_keys ) ) {
		return;
	}

	$written = [];
	foreach ( $metadata as $clean_name => $value ) {
		if ( isset( $meta_keys[ $clean_name ] ) && is_string( $value ) ) {
			$db_key = $meta_keys[ $clean_name ];
			$clean_value = sanitize_textarea_field( $value );
			if ( 'standalone' === $integration && '' === $clean_value ) {
				delete_post_meta( $post_id, $db_key );
			} else {
				update_post_meta( $post_id, $db_key, 'aioseo' === $integration ? $clean_value : wp_slash( $clean_value ) );
			}
			if ( 'yoast' === $integration ) {
				$legacy_keys = smg_get_yoast_legacy_description_keys();
				// Retire the obsolete key only when this field is explicitly saved and verified.
				if ( isset( $legacy_keys[ $clean_name ] ) && get_post_meta( $post_id, $db_key, true ) === $clean_value && ( '' === $clean_value || metadata_exists( 'post', $post_id, $db_key ) ) ) {
					delete_post_meta( $post_id, $legacy_keys[ $clean_name ] );
				}
			}
			$written[ $clean_name ] = $clean_value;
		}
	}

	if ( 'rankmath' === $integration && ( ! empty( $written['twitter_title'] ) || ! empty( $written['twitter_description'] ) ) ) {
		// Rank Math's per-post switch must allow independent Twitter values.
		update_post_meta( $post_id, 'rank_math_twitter_use_facebook', 'off' );
	}

	if ( 'standalone' === $integration && ! empty( $written ) ) {
		// Purge only this post; no global cache flush. LiteSpeed listens when active.
		clean_post_cache( $post_id );
		do_action( 'litespeed_purge_post', $post_id );
	}

	$coverage_score = smg_calculate_coverage_for_post_id( $post_id, array_values( $meta_keys ) );
	update_post_meta( $post_id, '_smg_coverage_score', $coverage_score );
	update_post_meta( $post_id, '_smg_coverage_provider', $integration );
	smg_invalidate_content_attention_snapshot();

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
 * @return int|WP_Error The verified coverage score or a save error.
 */
function smg_save_metadata_for_image_id( $attachment_id, $metadata ) {
	$post = get_post( $attachment_id );
	if ( ! $post || 'attachment' !== $post->post_type ) {
		return new WP_Error( 'invalid_attachment', __( 'The selected image is no longer available.', 'seo-magico' ), [ 'status' => 404, 'retryable' => false ] );
	}
	$desired = [
		'post_title'   => sanitize_text_field( $metadata['title'] ?? '' ),
		'post_excerpt' => sanitize_text_field( $metadata['caption'] ?? '' ),
		'post_content' => sanitize_textarea_field( $metadata['description'] ?? '' ),
	];
	$alt = sanitize_text_field( $metadata['alt_text'] ?? '' );
	$error = new WP_Error( 'media_save_unconfirmed', __( 'WordPress could not verify that the image metadata was saved. Review the image before trying again.', 'seo-magico' ), [ 'status' => 500, 'retryable' => false ] );
	$previous = $GLOBALS['smg_is_manual_saving'] ?? false;
	$GLOBALS['smg_is_manual_saving'] = true;
	try {
		$result = wp_update_post( wp_slash( [ 'ID' => (int) $attachment_id ] + $desired ), true );
		if ( is_wp_error( $result ) || (int) $result !== (int) $attachment_id ) return $error;
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		clean_post_cache( $attachment_id );
		$stored = get_post( $attachment_id );
		if ( ! $stored || 'attachment' !== $stored->post_type ) return $error;
		foreach ( $desired as $field => $value ) {
			if ( (string) $stored->$field !== $value ) return $error;
		}
		if ( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) !== $alt ) return $error;
		$coverage = smg_calculate_coverage_for_image_id( $attachment_id );
		update_post_meta( $attachment_id, '_smg_coverage_score', $coverage );
		update_post_meta( $attachment_id, '_smg_autopilot_processed', true );
		return $coverage;
	} finally {
		$GLOBALS['smg_is_manual_saving'] = $previous;
	}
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
