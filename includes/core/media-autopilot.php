<?php
/**
 * SEO Magic core module: Media Autopilot.
 *
 * Automatic image metadata generation hooks.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks into the upload of a new attachment.
 *
 * @param int $attachment_id The ID of the attachment.
 */
function smg_autopilot_handle_image_upload( $attachment_id ) {
	// 1. Check for global lock. If manually saving, do nothing.
	global $smg_is_manual_saving;
	if ( ! empty( $smg_is_manual_saving ) && true === $smg_is_manual_saving ) {
		return;
	}

	// Check if it's a handled image type
	$mime_type    = get_post_mime_type( $attachment_id );
	$raster_mimes = smg_get_raster_image_mime_types();
	if ( ! $mime_type || ! in_array( $mime_type, $raster_mimes, true ) ) {
		return;
	}

	// Load options and check if the function is enabled
	$options                      = get_option( 'smg_settings', [] );
	$is_master_enabled            = ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
	$is_upload_generation_enabled = ! empty( $options['autopilot_image_upload_generation'] ) && 'on' === $options['autopilot_image_upload_generation'];

	if ( ! $is_master_enabled || ! $is_upload_generation_enabled ) {
		return;
	}

	smg_log_to_file( "Autopilot: Starting metadata generation for new image ID {$attachment_id}.", 'Autopilot Upload' );

	$result = smg_generate_metadata_for_image( $attachment_id );

	if ( is_wp_error( $result ) ) {
		smg_log_to_file( "Autopilot: Error generating metadata for ID {$attachment_id}. Error: " . $result->get_error_message(), 'Autopilot Upload Error' );
		return;
	}

	update_post_meta( $attachment_id, '_smg_autopilot_processed', true );
	smg_save_metadata_for_image_id( $attachment_id, $result );
	smg_log_to_file( "Autopilot: Metadata successfully generated and saved for ID {$attachment_id}.", 'Autopilot Upload Success' );
}
add_action( 'add_attachment', 'smg_autopilot_handle_image_upload', 10, 1 );


/**
 * Hooks into metadata generation when an image is updated.
 *
 * @param array $metadata The attachment metadata array.
 * @param int $attachment_id The ID of the attachment.
 * @return array The filtered metadata array.
 */
function smg_autopilot_handle_image_update( $metadata, $attachment_id ) {
	// 1. Check the global lock. If manually saving, do nothing.
	global $smg_is_manual_saving;
	if ( ! empty( $smg_is_manual_saving ) && true === $smg_is_manual_saving ) {
		return $metadata; // Stop loop: manual save in progress.
	}

	// Check 2: Did we just process it?
	if ( get_post_meta( $attachment_id, '_smg_autopilot_processed', true ) ) {
		delete_post_meta( $attachment_id, '_smg_autopilot_processed' );
		return $metadata;
	}

	// Check 3: Is Autopilot enabled?
	$options                      = get_option( 'smg_settings', [] );
	$is_master_enabled            = ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
	$is_upload_generation_enabled = ! empty( $options['autopilot_image_upload_generation'] ) && 'on' === $options['autopilot_image_upload_generation'];

	if ( ! $is_master_enabled || ! $is_upload_generation_enabled ) {
		return $metadata; // Autopilot disabled
	}

	// Check 4: Is it a valid image?
	$mime_type    = get_post_mime_type( $attachment_id );
	$raster_mimes = smg_get_raster_image_mime_types();
	if ( ! $mime_type || ! in_array( $mime_type, $raster_mimes, true ) ) {
		return $metadata; // Not a raster image
	}

	// Mark as processed BEFORE calling the AI
	update_post_meta( $attachment_id, '_smg_autopilot_processed', true );

	$result = smg_generate_metadata_for_image( $attachment_id );

	if ( is_wp_error( $result ) ) {
		smg_log_to_file( "Autopilot (update): Error generating metadata for ID {$attachment_id}. Error: " . $result->get_error_message(), 'Autopilot Upload Error' );
		return $metadata;
	}

	// Save data (without calling the main save function to prevent loops)
	$update_args = [
		'ID'           => $attachment_id,
		'post_title'   => sanitize_text_field( $result['title'] ?? '' ),
		'post_excerpt' => sanitize_text_field( $result['caption'] ?? '' ),
		'post_content' => sanitize_textarea_field( $result['description'] ?? '' ),
	];

	wp_update_post( $update_args );
	update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $result['alt_text'] ?? '' ) );
	$coverage_score = smg_calculate_coverage_for_image_id( $attachment_id );
	update_post_meta( $attachment_id, '_smg_coverage_score', $coverage_score );

	smg_log_to_file( "Autopilot (update): Metadata successfully generated and saved for ID {$attachment_id}.", 'Autopilot Upload Success' );

	return $metadata;
}
add_filter( 'wp_update_attachment_metadata', 'smg_autopilot_handle_image_update', 99, 2 );


