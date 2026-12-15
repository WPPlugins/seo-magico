<?php
/**
 * Central AJAX capability policy for SEO Magic.
 *
 * The standalone SEO Magic admin pages are registered with `manage_options`.
 * Their AJAX endpoints must use the same access boundary, even when an
 * individual operation also checks `edit_post`, `edit_posts` or
 * `upload_files` for object-level authorization.
 *
 * The only editor-scoped AJAX actions are the Link Assistant actions. They
 * are intentionally available from the post editor and must still verify the
 * dedicated editor nonce plus `edit_post` for the requested post.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'smg_get_admin_capability' ) ) {
	/**
	 * Capability required by every standalone SEO Magic admin page.
	 *
	 * @return string
	 */
	function smg_get_admin_capability() {
		return 'manage_options';
	}
}

if ( ! function_exists( 'smg_get_editor_scoped_ajax_actions' ) ) {
	/**
	 * AJAX actions intentionally exposed in the post editor.
	 *
	 * These actions use `smg_link_assistant_nonce` and enforce object-level
	 * permissions in their handlers. They must never be added to the general
	 * admin-only list below.
	 *
	 * @return string[]
	 */
	function smg_get_editor_scoped_ajax_actions() {
		return [
			'smg_get_linking_suggestions',
			'smg_insert_link',
		];
	}
}

if ( ! function_exists( 'smg_get_admin_only_ajax_actions' ) ) {
	/**
	 * AJAX actions used exclusively by pages gated with `manage_options`.
	 *
	 * Add-ons may append their own admin-page actions with the
	 * `smg_admin_only_ajax_actions` filter.
	 *
	 * @return string[]
	 */
	function smg_get_admin_only_ajax_actions() {
		$actions = [
			// Dashboard and site health.
			'smg_start_recalculation',
			'smg_process_recalc_batch',
			'smg_get_recalculation_progress',
			'smg_sh_start',
			'smg_sh_next_batch',
			'smg_sh_pagespeed',
			'smg_run_site_health_analysis',

			// Posts, archives and metadata screens.
			'smg_get_posts',
			'smg_get_post_meta',
			'smg_save_post_meta',
			'smg_generate_from_ui',
			'smg_generate_in_modal',
			'smg_get_archive_meta',
			'smg_save_archive_meta',
			'smg_generate_archive_from_ui',
			'smg_generate_archive_in_modal',

			// Multimedia screen.
			'smg_get_media',
			'smg_generate_image_seo',
			'smg_get_image_meta',
			'smg_save_image_meta',
			'smg_generate_image_fields_for_modal',
			'smg_generate_single_image_field',

			// Full Content Assistant admin page.
			'smg_get_full_post_content',
			'smg_assistant_optimize_content',
			'smg_assistant_async_start',
			'smg_assistant_async_poll',
			'smg_assistant_save_post',
			'smg_assistant_direct_save_post',
			'smg_assistant_generate_faq',
			'smg_assistant_generate_smart_schema',
			'smg_assistant_suggest_keyword',
			'smg_pro_schema_generate',

			// Settings, notices and external integrations.
			'smg_test_api_connection',
			'smg_dismiss_initial_scan',
			'smg_export_settings',
			'smg_save_theme',
			'smg_dismiss_review_notice',
			'smg_dismiss_footer_stars',
			'smg_get_google_auth_url',
			'smg_check_google_auth_status',
			'smg_disconnect_google_account',
			'smg_get_gsc_sites',
			'smg_process_backlink_file',
			'smg_fetch_gsc_linking_domains',
			'smg_analyze_gsc_domains',
		];

		/**
		 * Filters AJAX actions that require the SEO Magic admin capability.
		 *
		 * @param string[] $actions Admin-only AJAX action names.
		 */
		$actions = apply_filters( 'smg_admin_only_ajax_actions', $actions );

		if ( ! is_array( $actions ) ) {
			return [];
		}

		return array_values( array_unique( array_filter( array_map( 'sanitize_key', $actions ) ) ) );
	}
}

if ( ! function_exists( 'smg_ajax_require_admin_page_access' ) ) {
	/**
	 * Rejects an admin-page AJAX request before its handler or AI lock runs.
	 */
	function smg_ajax_require_admin_page_access() {
		if ( current_user_can( smg_get_admin_capability() ) ) {
			return;
		}

		$error = new WP_Error(
			'permission_denied',
			__( 'You do not have permission to use this SEO Magic admin action.', 'seo-magico' ),
			[
				'status'    => 403,
				'retryable' => false,
			]
		);

		if ( function_exists( 'smg_send_ajax_error' ) ) {
			smg_send_ajax_error( $error );
		}

		wp_send_json_error(
			[
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
			],
			403
		);
	}
}

if ( ! function_exists( 'smg_register_admin_ajax_capability_guards' ) ) {
	/**
	 * Registers a capability gate before every admin-only AJAX callback.
	 */
	function smg_register_admin_ajax_capability_guards() {
		foreach ( smg_get_admin_only_ajax_actions() as $action ) {
			add_action( 'wp_ajax_' . $action, 'smg_ajax_require_admin_page_access', -20 );
		}
	}
}

add_action( 'init', 'smg_register_admin_ajax_capability_guards', 0 );
