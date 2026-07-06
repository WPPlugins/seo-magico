<?php
/**
 * SEO Magic Uninstall
 *
 * Handles the complete removal of plugin data upon deletion.
 *
 * @package     SEO_Magic
 * @since       1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// This file cleans up all data when the user *deletes* the plugin from the WP admin.

// 1. Delete Options
$options_to_delete = [
	'smg_settings',
	'smg_gemini_api_key',
	'smg_gemini_lock_pro',
	'smg_gemini_lock_flash',
	'smg_recalc_posts_queue',
	'smg_recalc_archives_queue',
	'smg_recalc_images_queue',
	'smg_recalc_progress',
	'smg_needs_initial_scan',
	'smg_generation_log',
	'smg_generation_count',
	'smg_google_oauth_tokens',
	'smg_license_key',
	'smg_license_status',
	'smg_license_error_message',
	'smg_core_data_hash',
	'smg_active_product_id',
];

foreach ( $options_to_delete as $option_name ) {
	delete_option( $option_name );
}

// 2. Delete Transients
$transients_to_delete = [
	'smg_api_errors',
	'smg_deactivation_feedback_log',
	'smg_flash_requests_today',
	'smg_pro_requests_today',
	'smg_gemini_rpm_count',
	'smg_gemini_rpm_pro_count',
	'smg_gemini_rpm_flash_count',
];

foreach ( $transients_to_delete as $transient_name ) {
	delete_transient( $transient_name );
}

// 3. Delete Post Meta
global $wpdb;
$meta_keys_to_delete = [
	'_smg_coverage_score',
	'_smg_word_count',
	'_smg_internal_link_count',
	'_smg_external_link_count',
	'_smg_custom_schema',
	'_smg_schema_state',
	'_smg_schema_draft',
	'_smg_schema_type',
	'_smg_schema_warnings',
	'_smg_schema_updated_at',
	'_smg_og_image_id',
	'_smg_optimized',
	'_smg_autopilot_processed',
];

// Use placeholders for security (creates a string like "%s,%s,%s...")
$placeholders = implode( ',', array_fill( 0, count( $meta_keys_to_delete ), '%s' ) );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM $wpdb->postmeta WHERE meta_key IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$meta_keys_to_delete
	)
);

// 4. Delete Term Meta
$term_meta_keys_to_delete = [
	'_smg_meta_description',
	'_smg_coverage_score',
];
$term_placeholders = implode( ',', array_fill( 0, count( $term_meta_keys_to_delete ), '%s' ) );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM $wpdb->termmeta WHERE meta_key IN ($term_placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$term_meta_keys_to_delete
	)
);

// 5. Delete User Meta
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM $wpdb->usermeta WHERE meta_key IN (%s, %s, %s, %s)",
		'_smg_review_notice_dismissed',
		'smg_admin_theme',
		'_smg_meta_description',
		'_smg_coverage_score'
	)
);

// 5. Clear scheduled cron hooks
wp_clear_scheduled_hook( 'smg_autopilot_cron_event' );
wp_clear_scheduled_hook( 'smg_recalculation_cron_hook' );
wp_clear_scheduled_hook( 'smg_daily_license_check' );
