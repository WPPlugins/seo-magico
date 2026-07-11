<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Safe Free stubs for Pro-only WooCommerce AI endpoints.
 */
if ( ! class_exists( 'SMG_Ajax_Woo_Handler' ) ) :
	class SMG_Ajax_Woo_Handler {

		public function __construct() {
			add_action( 'wp_ajax_smg_woo_generate_title', [ $this, 'generate_title' ] );
			add_action( 'wp_ajax_smg_woo_generate_description', [ $this, 'generate_description' ] );
			add_action( 'wp_ajax_smg_woo_generate_short_desc', [ $this, 'generate_short_desc' ] );
			add_action( 'wp_ajax_smg_woo_suggest_tags', [ $this, 'suggest_tags' ] );
		}

		private function require_access() {
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );

			$capability = post_type_exists( 'product' ) ? 'edit_products' : 'edit_posts';
			if ( ! current_user_can( $capability ) ) {
				smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
			}
		}

		private function send_pro_required() {
			smg_require_pro_ajax( __( 'SEO Magic Pro is required to use WooCommerce AI tools.', 'seo-magico' ) );
		}

		public function generate_title() {
			$this->require_access();
			$this->send_pro_required();
		}

		public function generate_description() {
			$this->require_access();
			$this->send_pro_required();
		}

		public function generate_short_desc() {
			$this->require_access();
			$this->send_pro_required();
		}

		public function suggest_tags() {
			$this->require_access();
			$this->send_pro_required();
		}
	}
endif;
