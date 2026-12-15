<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Safe Free stubs for Pro-only Site Health Audit endpoints.
 */
if ( ! class_exists( 'SMG_Site_Health_Ajax' ) ) {
	class SMG_Site_Health_Ajax {

		public function __construct() {
			add_action( 'wp_ajax_smg_sh_start', [ $this, 'start' ] );
			add_action( 'wp_ajax_smg_sh_next_batch', [ $this, 'next_batch' ] );
			add_action( 'wp_ajax_smg_sh_pagespeed', [ $this, 'pagespeed' ] );
			add_action( 'wp_ajax_smg_run_site_health_analysis', [ $this, 'start' ] );
		}

		private function require_access() {
			check_ajax_referer( 'smg_main_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
			}
		}

		public function start() {
			$this->require_access();
			smg_require_pro_ajax( __( 'SEO Magic Pro is required to run Site Health Audit.', 'seo-magico' ) );
		}

		public function next_batch() {
			$this->require_access();
			smg_require_pro_ajax( __( 'SEO Magic Pro is required to run Site Health Audit.', 'seo-magico' ) );
		}

		public function pagespeed() {
			$this->require_access();
			smg_require_pro_ajax( __( 'SEO Magic Pro is required to run Site Health Audit.', 'seo-magico' ) );
		}
	}
}

add_action(
	'init',
	static function() {
		$GLOBALS['smg_site_health_ajax_handler'] = new SMG_Site_Health_Ajax();
	},
	10
);
