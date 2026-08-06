<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Safe Free stubs for Pro-only internal linking endpoints.
 *
 * These are the only SEO Magic endpoints intentionally exposed from the post
 * editor. Access remains limited to users who can edit the requested post and
 * who hold the dedicated editor-scoped nonce.
 */
class SMG_Ajax_Linking_Handler {

	public function __construct() {
		add_action( 'wp_ajax_smg_get_linking_suggestions', [ $this, 'get_linking_suggestions' ] );
		add_action( 'wp_ajax_smg_insert_link', [ $this, 'insert_link' ] );
	}

	private function get_request_data() {
		$data      = is_array( $_POST ) ? wp_unslash( $_POST ) : [];
		$raw_input = file_get_contents( 'php://input' );

		if ( ! is_string( $raw_input ) || '' === trim( $raw_input ) ) {
			return $data;
		}

		$json = json_decode( $raw_input, true );
		if ( is_array( $json ) ) {
			return array_merge( $data, $json );
		}

		parse_str( $raw_input, $parsed_str );
		return is_array( $parsed_str ) ? array_merge( $data, $parsed_str ) : $data;
	}

	private function verify_request_nonce( $data ) {
		$nonce = '';

		if ( ! empty( $data['nonce'] ) && is_string( $data['nonce'] ) ) {
			$nonce = $data['nonce'];
		} elseif ( ! empty( $data['smg_nonce'] ) && is_string( $data['smg_nonce'] ) ) {
			$nonce = $data['smg_nonce'];
		}

		$nonce = sanitize_text_field( $nonce );
		if (
			empty( $nonce ) ||
			(
				! wp_verify_nonce( $nonce, 'smg_main_nonce' ) &&
				! wp_verify_nonce( $nonce, 'smg_link_assistant_nonce' )
			)
		) {
			smg_send_ajax_error( new WP_Error( 'nonce_invalid', __( 'Invalid nonce.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
		}
	}

	private function require_editor_access( $post_id = 0 ) {
		if ( $post_id > 0 ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
			}
			return;
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
		}
	}

	public function get_linking_suggestions() {
		$data    = $this->get_request_data();
		$post_id = isset( $data['post_id'] ) ? absint( $data['post_id'] ) : 0;

		$this->verify_request_nonce( $data );
		$this->require_editor_access( $post_id );
		smg_require_pro_ajax();
	}

	public function insert_link() {
		$data    = $this->get_request_data();
		$post_id = isset( $data['post_id'] ) ? absint( $data['post_id'] ) : 0;

		$this->verify_request_nonce( $data );
		$this->require_editor_access( $post_id );
		smg_require_pro_ajax();
	}
}

$GLOBALS['smg_ajax_linking_handler'] = new SMG_Ajax_Linking_Handler();
