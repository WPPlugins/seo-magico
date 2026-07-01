<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// =============================================================================
// AUTOPILOT LOGIC - FLAG-BASED SYSTEM
// =============================================================================

add_action( 'smg_autopilot_cron_event', 'smg_run_autopilot_scan' );

function smg_autopilot_is_enabled( $options ) {
	return ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
}

function smg_autopilot_is_image_generation_enabled( $options ) {
	return smg_autopilot_is_enabled( $options ) && ! empty( $options['autopilot_image_upload_generation'] ) && 'on' === $options['autopilot_image_upload_generation'];
}

function smg_autopilot_get_missing_post_fields( $post_id, $existing_metadata, $options ) {
	$missing_fields = [];
	$field_keys     = [
		'meta_title',
		'meta_description',
		'og_title',
		'og_description',
		'twitter_title',
		'twitter_description',
	];

	foreach ( $field_keys as $field_key ) {
		$is_field_enabled = ! empty( $options[ 'autopilot_posts_' . $field_key ] ) && 'on' === $options[ 'autopilot_posts_' . $field_key ];
		$current_value    = isset( $existing_metadata[ $field_key ] ) ? $existing_metadata[ $field_key ] : '';
		if ( $is_field_enabled && '' === trim( (string) $current_value ) ) {
			$missing_fields[] = $field_key;
		}
	}

	return $missing_fields;
}

function smg_autopilot_get_missing_attachment_fields( $attachment_id, $attachment_post, $options ) {
	$existing_data = [
		'title'       => is_object( $attachment_post ) ? (string) $attachment_post->post_title : '',
		'alt_text'    => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
		'caption'     => is_object( $attachment_post ) ? (string) $attachment_post->post_excerpt : '',
		'description' => is_object( $attachment_post ) ? (string) $attachment_post->post_content : '',
	];
	$missing_data  = [];

	foreach ( $existing_data as $field_key => $current_value ) {
		$is_field_enabled = ! empty( $options[ 'autopilot_media_' . $field_key ] ) && 'on' === $options[ 'autopilot_media_' . $field_key ];
		if ( $is_field_enabled && '' === trim( $current_value ) ) {
			$missing_data[ $field_key ] = $current_value;
		}
	}

	return $missing_data;
}

function smg_run_autopilot_scan() {
	$options = get_option( 'smg_settings', [] );
	if ( ! smg_autopilot_is_enabled( $options ) ) {
		return;
	}

	smg_autopilot_process_posts_batch( $options );
	smg_autopilot_process_archive_batch( $options );
	smg_autopilot_process_images_batch( $options );
}

function smg_autopilot_process_posts_batch( $options ) {
	$is_any_post_field_active = false;
	foreach ( $options as $key => $value ) {
		if ( 0 === strpos( $key, 'autopilot_posts_' ) && 'on' === $value ) {
			$is_any_post_field_active = true;
			break;
		}
	}
	if ( ! $is_any_post_field_active ) {
		return;
	}

	$args = [
		'post_type'      => smg_get_active_post_types(),
		'post_status'    => 'publish',
		'posts_per_page' => 5,
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		'meta_query'     => [
			[
				'key'     => '_smg_optimized',
				'compare' => 'NOT EXISTS',
			],
		],
	];

	$posts_to_fix = new WP_Query( $args );

	if ( $posts_to_fix->have_posts() ) {
		foreach ( $posts_to_fix->posts as $post ) {
			smg_autopilot_fill_missing_fields_for_post( $post->ID, $post );
			sleep( 5 );
		}
	}
}

function smg_autopilot_process_images_batch( $options ) {
	if ( ! smg_autopilot_is_image_generation_enabled( $options ) ) {
		return;
	}

	$is_any_media_field_active = false;
	foreach ( $options as $key => $value ) {
		if ( 0 === strpos( $key, 'autopilot_media_' ) && 'on' === $value ) {
			$is_any_media_field_active = true;
			break;
		}
	}
	if ( ! $is_any_media_field_active ) {
		return;
	}

	$args = [
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'post_mime_type' => smg_get_raster_image_mime_types(),
		'posts_per_page' => 25,
		'orderby'        => 'date',
		'order'          => 'DESC',
	];

	$images_to_fix_query = new WP_Query( $args );
	$processed_images    = 0;

	if ( $images_to_fix_query->have_posts() ) {
		foreach ( $images_to_fix_query->posts as $image ) {
			if ( $processed_images >= 5 ) {
				break;
			}

			$path = get_attached_file( $image->ID );
			if ( ! $path || ! file_exists( $path ) ) {
				continue;
			}

			if ( empty( smg_autopilot_get_missing_attachment_fields( $image->ID, $image, $options ) ) ) {
				continue;
			}

			smg_autopilot_fill_missing_fields_for_attachment( $image->ID );
			++$processed_images;
			sleep( 5 );
		}
	}
	wp_reset_postdata();
}

function smg_autopilot_process_archive_batch( $options ) {
	if ( empty( $options['autopilot_posts_meta_description'] ) || 'on' !== $options['autopilot_posts_meta_description'] ) {
		return;
	}

	smg_autopilot_process_term_archives_batch();
	smg_autopilot_process_author_archives_batch();
}

function smg_autopilot_process_term_archives_batch() {
	$taxonomies = function_exists( 'smg_get_active_archive_taxonomies' ) ? smg_get_active_archive_taxonomies() : [];
	if ( empty( $taxonomies ) ) {
		return;
	}

	$terms = get_terms( [
		'taxonomy'   => $taxonomies,
		'hide_empty' => false,
		'number'     => 20,
		'meta_query' => [
			'relation' => 'OR',
			[
				'key'     => '_smg_meta_description',
				'compare' => 'NOT EXISTS',
			],
			[
				'key'     => '_smg_meta_description',
				'value'   => '',
				'compare' => '=',
			],
		],
	] );

	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return;
	}

	$processed = 0;
	foreach ( $terms as $term ) {
		if ( $processed >= 5 ) {
			break;
		}

		if ( ! $term instanceof WP_Term ) {
			continue;
		}

		$existing_description = smg_get_term_meta_description( $term->term_id );
		if ( '' !== $existing_description ) {
			continue;
		}

		$description = function_exists( 'smg_generate_term_meta_description_with_ai' ) ? smg_generate_term_meta_description_with_ai( $term ) : smg_generate_term_meta_description( $term );
		if ( is_wp_error( $description ) || '' === $description ) {
			continue;
		}

		smg_save_term_meta_description( $term->term_id, $description );
		++$processed;
	}
}

function smg_autopilot_process_author_archives_batch() {
	$archive_options = function_exists( 'smg_get_active_archive_options' ) ? smg_get_active_archive_options() : [];
	if ( ! in_array( 'author', $archive_options, true ) ) {
		return;
	}

	$authors = get_users( [
		'has_published_posts' => true,
		'number'              => 5,
		'fields'              => [ 'ID' ],
		'meta_query'          => [
			'relation' => 'OR',
			[
				'key'     => '_smg_meta_description',
				'compare' => 'NOT EXISTS',
			],
			[
				'key'     => '_smg_meta_description',
				'value'   => '',
				'compare' => '=',
			],
		],
	] );

	if ( empty( $authors ) ) {
		return;
	}

	foreach ( $authors as $author ) {
		$author_id = isset( $author->ID ) ? (int) $author->ID : 0;
		if ( $author_id <= 0 ) {
			continue;
		}

		$existing_description = smg_get_author_meta_description( $author_id );
		if ( '' !== $existing_description ) {
			continue;
		}

		$description = function_exists( 'smg_generate_author_meta_description_with_ai' ) ? smg_generate_author_meta_description_with_ai( $author_id ) : smg_generate_author_meta_description( $author_id );
		if ( is_wp_error( $description ) || '' === $description ) {
			continue;
		}

		smg_save_author_meta_description( $author_id, $description );
	}
}

add_action( 'smg_async_process_post', 'smg_execute_async_post_processing' );
function smg_execute_async_post_processing( $post_id ) {
	smg_autopilot_fill_missing_fields_for_post( $post_id );
}

add_action( 'save_post', 'smg_schedule_async_post_save', 20, 2 );
function smg_schedule_async_post_save( $post_id, $post ) {
	global $smg_is_manual_saving;
	if ( ! empty( $smg_is_manual_saving ) && true === $smg_is_manual_saving ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! in_array( $post->post_type, smg_get_active_post_types(), true ) ) {
		return;
	}
	wp_schedule_single_event( time(), 'smg_async_process_post', [ $post_id ] );
}

function smg_autopilot_fill_missing_fields_for_post( $post_id, $post = null ) {
	if ( ! $post ) {
		$post = get_post( $post_id );
	}

	$options = get_option( 'smg_settings', [] );
	if ( ! smg_autopilot_is_enabled( $options ) || ! $post ) {
		return;
	}

	if ( ! in_array( $post->post_status, [ 'publish', 'draft' ], true ) ) {
		return;
	}
	if ( ! in_array( $post->post_type, smg_get_active_post_types(), true ) ) {
		return;
	}

	$existing_metadata = smg_get_metadata_for_post_id( $post_id );
	$missing_fields    = smg_autopilot_get_missing_post_fields( $post_id, $existing_metadata, $options );

	if ( empty( $missing_fields ) ) {
		update_post_meta( $post_id, '_smg_optimized', '1' );
		return;
	}

	$generated_metadata = smg_generate_metadata_for_post( $post_id );
	if ( is_wp_error( $generated_metadata ) ) {
		update_post_meta( $post_id, '_smg_optimized', 'error' );
		return;
	}

	$metadata_to_save = $existing_metadata;
	$has_changed      = false;

	foreach ( $missing_fields as $field_key ) {
		if ( isset( $generated_metadata[ $field_key ] ) ) {
			$metadata_to_save[ $field_key ] = $generated_metadata[ $field_key ];
			$has_changed                    = true;
		}
	}

	if ( $has_changed ) {
		smg_save_metadata_for_post_id( $post_id, $metadata_to_save );
	}
	update_post_meta( $post_id, '_smg_optimized', '1' );
}

function smg_autopilot_fill_missing_fields_for_attachment( $attachment_id ) {
	$options = get_option( 'smg_settings', [] );
	if ( ! smg_autopilot_is_image_generation_enabled( $options ) ) {
		return;
	}
	if ( ! wp_attachment_is_image( $attachment_id ) ) {
		return;
	}
	if ( 'image/svg+xml' === get_post_mime_type( $attachment_id ) ) {
		return;
	}

	$attachment_post = get_post( $attachment_id );
	if ( ! $attachment_post ) {
		return;
	}

	$missing_fields = smg_autopilot_get_missing_attachment_fields( $attachment_id, $attachment_post, $options );
	if ( empty( $missing_fields ) ) {
		return;
	}

	$existing_data = [
		'title'       => $attachment_post->post_title,
		'alt_text'    => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
		'caption'     => $attachment_post->post_excerpt,
		'description' => $attachment_post->post_content,
	];
	$generated_data = smg_generate_metadata_for_image( $attachment_id );
	if ( is_wp_error( $generated_data ) ) {
		return;
	}

	$final_data       = $existing_data;
	$data_has_changed = false;

	foreach ( array_keys( $missing_fields ) as $field_key ) {
		if ( isset( $generated_data[ $field_key ] ) ) {
			$final_data[ $field_key ] = $generated_data[ $field_key ];
			$data_has_changed         = true;
		}
	}

	if ( $data_has_changed ) {
		smg_save_metadata_for_image_id( $attachment_id, $final_data );
	}
}

// =============================================================================
// BACKGROUND RECALCULATION WORKER LOGIC
// =============================================================================

add_action( 'smg_recalculation_cron_hook', 'smg_run_recalculation_worker' );

function smg_run_recalculation_worker() {
	$batch_size = 25;

	$posts_queue = get_option( 'smg_recalc_posts_queue', [] );
	if ( ! empty( $posts_queue ) ) {
		$items_to_process = array_slice( $posts_queue, 0, $batch_size );

		foreach ( $items_to_process as $post_id ) {
			$score = smg_calculate_coverage_for_post_id( $post_id );
			update_post_meta( $post_id, '_smg_coverage_score', $score );
		}

		$remaining_posts = array_slice( $posts_queue, $batch_size );
		update_option( 'smg_recalc_posts_queue', $remaining_posts, 'no' );

		$progress                 = get_option( 'smg_recalc_progress', [] );
		$progress['processed']    = ( $progress['total_posts'] - count( $remaining_posts ) );
		$progress['current_step'] = 'posts';
		update_option( 'smg_recalc_progress', $progress, 'no' );
		return;
	}

	$archives_queue = get_option( 'smg_recalc_archives_queue', [] );
	if ( ! empty( $archives_queue ) ) {
		$items_to_process = array_slice( $archives_queue, 0, $batch_size );

		foreach ( $items_to_process as $archive_item ) {
			$archive_id   = isset( $archive_item['id'] ) ? (int) $archive_item['id'] : 0;
			$archive_type = isset( $archive_item['archive_type'] ) ? sanitize_key( $archive_item['archive_type'] ) : '';

			if ( 'term' === $archive_type && $archive_id > 0 ) {
				update_term_meta( $archive_id, '_smg_coverage_score', smg_calculate_coverage_for_term_id( $archive_id ) );
			} elseif ( 'author' === $archive_type && $archive_id > 0 ) {
				update_user_meta( $archive_id, '_smg_coverage_score', smg_calculate_coverage_for_author_id( $archive_id ) );
			}
		}

		$remaining_archives = array_slice( $archives_queue, $batch_size );
		update_option( 'smg_recalc_archives_queue', $remaining_archives, 'no' );

		$progress                       = get_option( 'smg_recalc_progress', [] );
		$total_archives                 = isset( $progress['total_archives'] ) ? (int) $progress['total_archives'] : count( $archives_queue );
		$progress['processed_archives'] = ( $total_archives - count( $remaining_archives ) );
		$progress['current_step']       = 'archives';
		update_option( 'smg_recalc_progress', $progress, 'no' );
		return;
	}

	$images_queue = get_option( 'smg_recalc_images_queue', [] );
	if ( ! empty( $images_queue ) ) {
		$items_to_process = array_slice( $images_queue, 0, $batch_size );

		foreach ( $items_to_process as $image_id ) {
			$score = smg_calculate_coverage_for_image_id( $image_id );
			update_post_meta( $image_id, '_smg_coverage_score', $score );
		}

		$remaining_images = array_slice( $images_queue, $batch_size );
		update_option( 'smg_recalc_images_queue', $remaining_images, 'no' );

		$progress                 = get_option( 'smg_recalc_progress', [] );
		$progress['processed']    = ( $progress['total_images'] - count( $remaining_images ) );
		$progress['current_step'] = 'images';
		update_option( 'smg_recalc_progress', $progress, 'no' );
		return;
	}

	delete_option( 'smg_recalc_posts_queue' );
	delete_option( 'smg_recalc_archives_queue' );
	delete_option( 'smg_recalc_images_queue' );
	delete_option( 'smg_recalc_progress' );
	wp_clear_scheduled_hook( 'smg_recalculation_cron_hook' );
}
