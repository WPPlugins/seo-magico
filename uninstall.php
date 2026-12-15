<?php
/**
 * SEO Magic uninstall routine.
 *
 * Normal deactivation, plugin updates and ZIP replacements must never remove
 * user data. Cleanup only runs after an explicit opt-in in SEO Magic settings.
 * Generated SEO content is preserved even during cleanup so reinstalling the
 * plugin cannot erase taxonomy descriptions, author descriptions or schemas.
 *
 * @package SEO_Magic
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Always remove scheduled jobs. This does not affect saved content.
wp_clear_scheduled_hook( 'smg_autopilot_cron_event' );
wp_clear_scheduled_hook( 'smg_recalculation_cron_hook' );
wp_clear_scheduled_hook( 'smg_daily_license_check' );
wp_clear_scheduled_hook( 'smg_async_process_post' );
wp_clear_scheduled_hook( 'smg_async_process_attachment' );
wp_clear_scheduled_hook( 'smg_pro_keyword_process_job' );

$smg_settings = get_option( 'smg_settings', [] );
$smg_settings = is_array( $smg_settings ) ? $smg_settings : [];

// Cleanup is opt-in and intentionally uses a new key. The former
// delete_on_deactivation option is ignored because it could erase data during
// ordinary update/replacement workflows.
$smg_delete_on_uninstall = isset( $smg_settings['delete_on_uninstall'] ) && 'on' === $smg_settings['delete_on_uninstall'];

if ( ! $smg_delete_on_uninstall ) {
	return;
}

$options_to_delete = [
	'smg_vnext_preview_installation_v1',
	'smg_vnext_preview_lock_v1',
	'smg_vnext_commercial_installation_v1',
	'smg_vnext_commercial_lock_v1',
	'smg_vnext_commercial_disconnected',
	'smg_settings',
	'smg_gemini_api_key',
	'smg_openrouter_preview_key',
	'smg_ai_active_provider',
    'smg_or_model_settings',
    'smg_or_catalog_last',
    'smg_ai_transport_history',
	'smg_settings_secrets_migrated_v1',
	'smg_ai_model_default_migrated_20260920',
	'smg_google_oauth_tokens_migrated_v1',
	'smg_license_key_migrated_v1',
	'smg_gemini_lock_pro',
	'smg_gemini_lock_flash',
	'smg_recalc_posts_queue',
	'smg_recalc_archives_queue',
	'smg_recalc_images_queue',
	'smg_recalc_progress',
	'smg_needs_initial_scan',
	'smg_generation_log',
	'smg_generation_count',
	'smg_welcome_v1',
	'smg_onboarding_welcome_pending',
	'smg_gemini_api_validation',
	'smg_review_notice_completed',
	'smg_google_oauth_tokens',
	'smg_license_key',
	'smg_license_status',
	'smg_license_error_message',
	'smg_core_data_hash',
	'smg_active_product_id',
	'smg_pro_license_state',
	'smg_pro_keyword_jobs_db_version',
	'smg_autopilot_image_scan_page',
	'smg_last_overall_site_score',
	'smg_last_seo_quality_analysis',
	'smg_pro_update_bridge_version',
];

foreach ( $options_to_delete as $option_name ) {
	delete_option( $option_name );
}

$transients_to_delete = [
	'smg_api_errors',
	'smg_deactivation_feedback_log',
	'smg_flash_requests_today',
	'smg_pro_requests_today',
	'smg_gemini_rpm_count',
	'smg_gemini_rpm_pro_count',
	'smg_gemini_rpm_flash_count',
	'smg_google_oauth_tokens_crypto_error',
	'smg_license_key_crypto_error',
	'smg_settings_secret_decryption_error',
	'smg_gemini_api_key_decryption_error',
	'smg_pro_addon_activation_redirect',
];

foreach ( $transients_to_delete as $transient_name ) {
	delete_transient( $transient_name );
}

global $wpdb;

// Remove dynamic Site Health, PageSpeed and keyword-preview transients.
$smg_transient_patterns = [
	'_transient_smg_sh_job_',
	'_transient_timeout_smg_sh_job_',
	'_transient_smg_ps_',
	'_transient_timeout_smg_ps_',
	'_transient_smg_kw_',
	'_transient_timeout_smg_kw_',
];
$smg_like_clauses = [];
$smg_like_values  = [];
foreach ( $smg_transient_patterns as $smg_pattern ) {
	$smg_like_clauses[] = 'option_name LIKE %s';
	$smg_like_values[]  = $wpdb->esc_like( $smg_pattern ) . '%';
}
if ( ! empty( $smg_like_clauses ) ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM ' . $wpdb->options . ' WHERE ' . implode( ' OR ', $smg_like_clauses ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$smg_like_values
		)
	);
}
unset( $smg_transient_patterns, $smg_like_clauses, $smg_like_values, $smg_pattern );

// Pro bulk-keyword tables are plugin-owned operational data and may be safely
// removed only because the administrator explicitly opted into uninstall cleanup.
$smg_keyword_jobs_table  = $wpdb->prefix . 'smg_keyword_jobs';
$smg_keyword_items_table = $wpdb->prefix . 'smg_keyword_job_items';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$smg_keyword_items_table}" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$smg_keyword_jobs_table}" );

// Remove only recalculable internal caches. Generated SEO content such as
// _smg_meta_description and _smg_custom_schema is deliberately preserved.
$cache_meta_keys = [
	'_smg_coverage_score',
	'_smg_coverage_provider',
	'_smg_word_count',
	'_smg_internal_link_count',
	'_smg_external_link_count',
	'_smg_optimized',
	'_smg_autopilot_processed',
	'_smg_autopilot_retry_count',
	'_smg_autopilot_retry_after',
	'_smg_autopilot_last_error',
];

$placeholders = implode( ',', array_fill( 0, count( $cache_meta_keys ), '%s' ) );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM $wpdb->postmeta WHERE meta_key IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cache_meta_keys
	)
);

// Coverage scores are caches and can be rebuilt. The actual generated archive
// descriptions remain stored in _smg_meta_description.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM $wpdb->termmeta WHERE meta_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		'_smg_coverage_score'
	)
);

// Keep author descriptions. Remove only user preferences and coverage cache.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM $wpdb->usermeta WHERE meta_key IN (%s, %s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		'_smg_review_notice_dismissed',
		'_smg_footer_stars_dismissed',
		'smg_admin_theme',
		'_smg_coverage_score'
	)
);
