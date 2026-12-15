<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class SMG_Ajax_Dashboard_Handler {

	public function __construct() {
		add_action( 'wp_ajax_smg_start_recalculation', [ $this, 'start_recalculation' ] );
		add_action( 'wp_ajax_smg_process_recalc_batch', [ $this, 'process_recalc_batch' ] );
		add_action( 'wp_ajax_smg_get_recalculation_progress', [ $this, 'get_recalculation_progress' ] );
	}

	/**
	 * AJAX handler to initialize the recalculation process.
	 */
	public function start_recalculation() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'seo-magico' ) ] );
		}

		// Clean up previous processes
		wp_clear_scheduled_hook( 'smg_recalculation_cron_hook' );
		delete_option( 'smg_recalc_posts_queue' );
		delete_option( 'smg_recalc_archives_queue' );
		delete_option( 'smg_recalc_images_queue' );
		delete_option( 'smg_recalc_progress' );

		$post_ids = get_posts( [
			'post_type'              => smg_get_active_post_types(),
			'posts_per_page'         => -1,
			'post_status'            => [ 'publish', 'draft', 'pending' ],
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'             => [ smg_get_noindex_meta_query() ],
		] );

		$all_image_ids = get_posts( [
			'post_type'      => 'attachment',
			'post_mime_type' => smg_get_raster_image_mime_types(),
			'post_status'    => 'inherit',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		] );

		$valid_image_ids = [];
		foreach ( $all_image_ids as $image_id ) {
			$path = get_attached_file( $image_id );
			if ( $path && file_exists( $path ) ) {
				$valid_image_ids[] = $image_id;
			}
		}

		$archive_items = function_exists( 'smg_get_archive_recalculation_items' ) ? smg_get_archive_recalculation_items() : [];

		update_option( 'smg_recalc_posts_queue', $post_ids, 'no' );
		update_option( 'smg_recalc_archives_queue', $archive_items, 'no' );
		update_option( 'smg_recalc_images_queue', $valid_image_ids, 'no' );

		// Initialize progress tracker
		$progress = [
			'total_posts'       => count( $post_ids ),
			'total_archives'    => count( $archive_items ),
			'total_images'      => count( $valid_image_ids ),
			'processed_posts'   => 0,
			'processed_archives' => 0,
			'processed_images'  => 0,
			'current_step'      => 'posts',
		];
		update_option( 'smg_recalc_progress', $progress, 'no' );

		wp_send_json_success( [
			'message'  => __( 'Recalculation process started.', 'seo-magico' ),
			'progress' => $progress,
		] );
	}

	/**
	 * AJAX handler to process a single batch of items for recalculation.
	 */
	public function process_recalc_batch() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'seo-magico' ) ] );
		}

		$batch_size = (int) apply_filters( 'smg_recalc_batch_size', 120 );
		$progress   = get_option( 'smg_recalc_progress', [] );

		$integration = smg_get_metadata_provider();
		$meta_keys   = array_values( smg_get_seo_meta_keys( $integration ) );

		if ( function_exists( 'wp_suspend_cache_addition' ) ) {
			wp_suspend_cache_addition( true ); }

		// Process posts queue first
		$posts_queue = get_option( 'smg_recalc_posts_queue', [] );
		if ( ! empty( $posts_queue ) ) {
			$items_to_process = array_slice( $posts_queue, 0, $batch_size );

			foreach ( $items_to_process as $post_id ) {
				$post = get_post( $post_id );
				if ( $post && current_user_can( 'edit_post', $post_id ) ) {
					$score = smg_calculate_coverage_for_post_id( $post_id, $meta_keys );
					update_post_meta( $post_id, '_smg_coverage_score', $score );
					update_post_meta( $post_id, '_smg_coverage_provider', $integration );

					$word_count = str_word_count( wp_strip_all_tags( $post->post_content ) );
					update_post_meta( $post_id, '_smg_word_count', $word_count );

					$link_counts = smg_count_links_in_content( $post->post_content );
					update_post_meta( $post_id, '_smg_internal_link_count', $link_counts['internal'] );
					update_post_meta( $post_id, '_smg_external_link_count', $link_counts['external'] );
				}
			}

			$remaining_posts = array_slice( $posts_queue, $batch_size );
			update_option( 'smg_recalc_posts_queue', $remaining_posts, 'no' );

			$progress['processed_posts'] = ( $progress['total_posts'] - count( $remaining_posts ) );
			$progress['current_step']    = 'posts';
			update_option( 'smg_recalc_progress', $progress, 'no' );

			if ( function_exists( 'wp_suspend_cache_addition' ) ) {
				wp_suspend_cache_addition( false ); }
			wp_send_json_success( [
				'status'   => 'running',
				'progress' => $progress,
			] );
			return;
		}

		// Process taxonomy and author archive queue after posts
		$archives_queue = get_option( 'smg_recalc_archives_queue', [] );
		if ( ! empty( $archives_queue ) ) {
			$items_to_process = array_slice( $archives_queue, 0, $batch_size );

			foreach ( $items_to_process as $archive_item ) {
				$archive_id   = isset( $archive_item['id'] ) ? (int) $archive_item['id'] : 0;
				$archive_type = isset( $archive_item['archive_type'] ) ? sanitize_key( $archive_item['archive_type'] ) : '';

				if ( 'term' === $archive_type && $archive_id > 0 ) {
					$score = smg_calculate_coverage_for_term_id( $archive_id );
					update_term_meta( $archive_id, '_smg_coverage_score', $score );
				} elseif ( 'author' === $archive_type && $archive_id > 0 ) {
					$score = smg_calculate_coverage_for_author_id( $archive_id );
					update_user_meta( $archive_id, '_smg_coverage_score', $score );
				}
			}

			$remaining_archives = array_slice( $archives_queue, $batch_size );
			update_option( 'smg_recalc_archives_queue', $remaining_archives, 'no' );

			$total_archives = isset( $progress['total_archives'] ) ? (int) $progress['total_archives'] : count( $archives_queue );
			$progress['processed_archives'] = ( $total_archives - count( $remaining_archives ) );
			$progress['current_step']       = 'archives';
			update_option( 'smg_recalc_progress', $progress, 'no' );

			if ( function_exists( 'wp_suspend_cache_addition' ) ) {
				wp_suspend_cache_addition( false ); }
			wp_send_json_success( [
				'status'   => 'running',
				'progress' => $progress,
			] );
			return;
		}

		// Process images queue after posts
		$images_queue = get_option( 'smg_recalc_images_queue', [] );
		if ( ! empty( $images_queue ) ) {
			$items_to_process = array_slice( $images_queue, 0, $batch_size );

			foreach ( $items_to_process as $image_id ) {
				if ( current_user_can( 'edit_post', $image_id ) ) {
					$score = smg_calculate_coverage_for_image_id( $image_id );
					update_post_meta( $image_id, '_smg_coverage_score', $score );
				}
			}

			$remaining_images = array_slice( $images_queue, $batch_size );
			update_option( 'smg_recalc_images_queue', $remaining_images, 'no' );

			$progress['processed_images'] = ( $progress['total_images'] - count( $remaining_images ) );
			$progress['current_step']     = 'images';
			update_option( 'smg_recalc_progress', $progress, 'no' );

			if ( function_exists( 'wp_suspend_cache_addition' ) ) {
				wp_suspend_cache_addition( false ); }
			wp_send_json_success( [
				'status'   => 'running',
				'progress' => $progress,
			] );
			return;
		}

		delete_option( 'smg_recalc_posts_queue' );
		delete_option( 'smg_recalc_archives_queue' );
		delete_option( 'smg_recalc_images_queue' );
		delete_option( 'smg_recalc_progress' );
		wp_clear_scheduled_hook( 'smg_recalculation_cron_hook' );

		if ( function_exists( 'wp_suspend_cache_addition' ) ) {
			wp_suspend_cache_addition( false ); }
		wp_send_json_success( [ 'status' => 'done' ] );
	}

	/**
	 * AJAX handler to get the current recalculation progress.
	 */
	public function get_recalculation_progress() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'seo-magico' ) ] );
		}

		$progress = get_option( 'smg_recalc_progress' );
		if ( false === $progress ) {
			wp_send_json_success( [ 'status' => 'idle' ] );
		} else {
			if ( function_exists( 'wp_suspend_cache_addition' ) ) {
				wp_suspend_cache_addition( false ); }
			wp_send_json_success( [
				'status'   => 'running',
				'progress' => $progress,
			] );
		}
	}
}

new SMG_Ajax_Dashboard_Handler();
