<?php
/**
 * SEO Magic core module: Media Autopilot.
 *
 * Automatic image metadata generation hooks. Upload/update requests only
 * schedule background work; Gemini is never called synchronously from the
 * attachment request itself.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedule a single asynchronous Autopilot pass for an attachment.
 *
 * @param int $attachment_id Attachment ID.
 */
function smg_autopilot_schedule_attachment( $attachment_id ) {
if ( function_exists( 'smg_vnext_autopilot_is_paused' ) && smg_vnext_autopilot_is_paused() ) return;

	global $smg_is_manual_saving;

	$attachment_id = (int) $attachment_id;
	if ( $attachment_id <= 0 || ( ! empty( $smg_is_manual_saving ) && true === $smg_is_manual_saving ) ) {
		return;
	}

	$mime_type    = get_post_mime_type( $attachment_id );
	$raster_mimes = smg_get_raster_image_mime_types();
	if ( ! $mime_type || ! in_array( $mime_type, $raster_mimes, true ) ) {
		return;
	}

	$options = get_option( 'smg_settings', [] );
	if ( ! function_exists( 'smg_autopilot_is_image_generation_enabled' ) || ! smg_autopilot_is_image_generation_enabled( $options ) ) {
		return;
	}

	$missing_fields = function_exists( 'smg_autopilot_get_missing_attachment_fields' )
		? smg_autopilot_get_missing_attachment_fields( $attachment_id, get_post( $attachment_id ), $options )
		: [];
	if ( empty( $missing_fields ) ) {
		return;
	}

	$args = [ $attachment_id ];
	if ( ! wp_next_scheduled( 'smg_async_process_attachment', $args ) ) {
		wp_schedule_single_event( time() + 5, 'smg_async_process_attachment', $args );
	}
}

/**
 * New uploads: schedule generation after WordPress finishes the upload request.
 *
 * @param int $attachment_id Attachment ID.
 */
function smg_autopilot_handle_image_upload( $attachment_id ) {
	smg_autopilot_schedule_attachment( $attachment_id );
}
add_action( 'add_attachment', 'smg_autopilot_handle_image_upload', 10, 1 );

/**
 * Attachment metadata updates can happen while thumbnails are being created.
 * Schedule the same background task instead of calling Gemini in this filter.
 *
 * @param array $metadata      Attachment metadata.
 * @param int   $attachment_id Attachment ID.
 * @return array Unmodified attachment metadata.
 */
function smg_autopilot_handle_image_update( $metadata, $attachment_id ) {
	smg_autopilot_schedule_attachment( $attachment_id );
	return $metadata;
}
add_filter( 'wp_update_attachment_metadata', 'smg_autopilot_handle_image_update', 99, 2 );

/**
 * Execute the scheduled attachment generation pass.
 *
 * @param int $attachment_id Attachment ID.
 */
function smg_execute_async_attachment_processing( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id <= 0 || ! function_exists( 'smg_autopilot_fill_missing_fields_for_attachment' ) ) {
		return;
	}

	$result = smg_autopilot_fill_missing_fields_for_attachment( $attachment_id );
	if ( is_wp_error( $result ) ) {
		if ( function_exists( 'smg_log_to_file' ) ) {
			smg_log_to_file(
				'Autopilot: Error generating metadata for image ID ' . $attachment_id . '. Error: ' . $result->get_error_message(),
				'Autopilot Upload Error'
			);
		}
		return;
	}

	if ( true === $result && function_exists( 'smg_log_to_file' ) ) {
		smg_log_to_file( 'Autopilot: Image ID ' . $attachment_id . ' processed successfully.', 'Autopilot Upload Success' );
	}
}
add_action( 'smg_async_process_attachment', 'smg_execute_async_attachment_processing', 10, 1 );
