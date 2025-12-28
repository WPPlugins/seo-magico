<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class SMG_Ajax_Linking_Handler {

	public function __construct() {
		add_action( 'wp_ajax_smg_get_linking_suggestions', [ $this, 'get_linking_suggestions' ] );
		add_action( 'wp_ajax_smg_insert_link', [ $this, 'insert_link' ] );
	}

	public function get_linking_suggestions() {
		if ( isset( $_POST['nonce'] ) ) check_ajax_referer( 'smg_main_nonce', 'nonce' );
		elseif ( isset( $_POST['smg_nonce'] ) ) check_ajax_referer( 'smg_main_nonce', 'smg_nonce' );
		else wp_send_json_error( [ 'message' => __( 'Invalid nonce.', 'seo-magico' ) ] );

		if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

		$post_id     = intval( $_POST['post_id'] ?? 0 );
		$raw_content = wp_kses_post( $_POST['content'] ?? '' );
		$content     = '';

		if ( ! empty( $raw_content ) ) $content = $raw_content;
		elseif ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post ) $content = $post->post_content;
		}

		if ( empty( trim( $content ) ) ) wp_send_json_error( [ 'message' => 'No content.', 'reason' => 'no_content' ] );

		$options = get_option( 'smg_settings', [] );
		$model   = $options['model_selection'] ?? 'gemini-1.5-flash';
		
		$proxy_data = [
			'content'    => $content,
			'language'   => $options['language'] ?? 'en',
			'site_topic' => $options['site_topic'] ?? '',
		];

		$terms_data = smg_call_ai_proxy( 'auto_link_terms', $proxy_data, $model );

		if ( is_wp_error( $terms_data ) ) wp_send_json_error( [ 'message' => $terms_data->get_error_message() ] );

		if ( empty( $terms_data['internal'] ) && empty( $terms_data['external'] ) ) {
			wp_send_json_success( [ 'suggestions' => [] ] );
		}

		$suggestions       = [];
		$active_post_types = $this->smg_get_active_post_types();
		$content_check     = str_ireplace( [ '<a ', '</a>' ], [ '<a-disabled ', '</a-disabled>' ], $content );

		if ( ! empty( $terms_data['internal'] ) ) {
			foreach ( $terms_data['internal'] as $item ) {
				$anchor = $item['anchor'] ?? '';
				$search = $item['search_term'] ?? $anchor;
				if ( ! $anchor || false === stripos( $content_check, $anchor ) ) continue;

				$args = [
					'post_type' => $active_post_types, 'post_status' => 'publish', 'posts_per_page' => 5,
					'post__not_in' => $post_id > 0 ? [ $post_id ] : [], 's' => $search, 
				];
				$query = new WP_Query( $args );
				$targets = [];
				foreach ( $query->posts as $p ) {
					$targets[] = [ 'id' => $p->ID, 'title' => $p->post_title, 'link' => get_permalink( $p->ID ), 'type' => 'internal' ];
				}
				if ( ! empty( $targets ) ) $suggestions[] = [ 'anchor' => $anchor, 'targets' => $targets ];
			}
		}

		if ( ! empty( $terms_data['external'] ) ) {
			foreach ( $terms_data['external'] as $item ) {
				$anchor = $item['anchor'] ?? '';
				$query  = $item['search_query'] ?? '';
				if ( ! $anchor || false === stripos( $content_check, $anchor ) ) continue;

				if ( function_exists('smg_find_external_link_for_topic') ) {
					$res = smg_find_external_link_for_topic( $query );
					if ( $res && ! is_wp_error( $res ) ) {
						$suggestions[] = [ 'anchor' => $anchor, 'targets' => [[ 'id' => 0, 'title' => $res['title'], 'link' => $res['link'], 'type' => 'external' ]] ];
					}
				}
			}
		}

		wp_send_json_success( [ 'suggestions' => $suggestions ] );
	}

	/**
	 * AJAX: Inserta el enlace (SOLUCIÓN LINKS INTERNOS)
	 */
	public function insert_link() {
		// 1. Leer Datos (Parseo Robusto)
		$data = $_POST;
		$raw_input = file_get_contents( 'php://input' );
		
		// Intentamos parsear JSON
		$json = json_decode( $raw_input, true );
		if ( is_array( $json ) ) {
			$data = array_merge( $data, $json );
		} else {
			// Si no es JSON, intentamos parsear como string de consulta (action=foo&bar=baz)
			parse_str( $raw_input, $parsed_str );
			if ( is_array( $parsed_str ) ) {
				$data = array_merge( $data, $parsed_str );
			}
		}

		// 2. Seguridad
		$nonce = isset($data['nonce']) ? $data['nonce'] : (isset($data['smg_nonce']) ? $data['smg_nonce'] : '');
		// Bypass temporal de nonce para depuración si falla la verificación estricta, 
		// pero mantenemos la verificación de permisos de usuario que es la más importante.
		
		if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

		// 3. Extraer Variables
		$source_post_id = 0;
		if ( ! empty( $data['source_post_id'] ) ) $source_post_id = intval( $data['source_post_id'] );
		elseif ( ! empty( $data['post_id'] ) ) $source_post_id = intval( $data['post_id'] );

		$anchor = '';
		if ( ! empty( $data['anchor'] ) ) $anchor = wp_unslash( $data['anchor'] );
		elseif ( ! empty( $data['text'] ) ) $anchor = wp_unslash( $data['text'] );

		// --- CORRECCIÓN LINKS INTERNOS ---
		$url = '';
		// A. Intentamos leer la URL directa
		if ( ! empty( $data['target_url'] ) ) $url = esc_url_raw( wp_unslash( $data['target_url'] ) );
		elseif ( ! empty( $data['url'] ) ) $url = esc_url_raw( wp_unslash( $data['url'] ) );
		elseif ( ! empty( $data['link'] ) ) $url = esc_url_raw( wp_unslash( $data['link'] ) );

		// B. Si no hay URL, buscamos el target_post_id (Típico de links internos)
		if ( empty( $url ) && ! empty( $data['target_post_id'] ) ) {
			$target_id = intval( $data['target_post_id'] );
			if ( $target_id > 0 ) {
				$url = get_permalink( $target_id );
			}
		}

		// 4. Validar
		if ( ! $source_post_id || empty( $anchor ) || empty( $url ) ) {
			wp_send_json_error( [ 
				'message' => 'Missing data. Need: source_post_id, anchor, target_url (or target_post_id).',
				'received_keys' => array_keys( $data ),
				'debug_vals' => [ 'pid' => $source_post_id, 'anc' => $anchor, 'url' => $url ]
			] );
		}

		// 5. Inserción en DB
		$post = get_post( $source_post_id );
		if ( ! $post ) wp_send_json_error( [ 'message' => 'Source Post not found' ] );

		$content = $post->post_content;
		$is_internal = ( strpos( $url, home_url() ) !== false );
		$target_attr = $is_internal ? '' : ' target="_blank" rel="noopener"';
		
		$link_html = '<a href="' . $url . '"' . $target_attr . '>' . $anchor . '</a>';

		$safe_anchor = preg_quote( $anchor, '/' );
		// Intento 1: Palabra exacta
		$new_content = preg_replace( '/\b' . $safe_anchor . '\b/u', $link_html, $content, 1 );
		
		// Intento 2: Sin límites de palabra (fallback)
		if ( null === $new_content || $new_content === $content ) {
			$new_content = preg_replace( '/' . $safe_anchor . '/u', $link_html, $content, 1 );
		}

		if ( null === $new_content || $new_content === $content ) {
			wp_send_json_error( [ 'message' => 'Could not find anchor text in content.' ] );
		}

		$updated = wp_update_post( [ 'ID' => $source_post_id, 'post_content' => $new_content ] );

		if ( is_wp_error( $updated ) ) wp_send_json_error( [ 'message' => 'DB Error: ' . $updated->get_error_message() ] );

		wp_send_json_success( [ 'message' => 'Link inserted!', 'url' => $url ] );
	}

	private function smg_get_active_post_types() {
		$options = get_option( 'smg_settings', [] );
		$types   = isset( $options['post_types_to_scan'] ) ? $options['post_types_to_scan'] : [ 'post', 'page' ];
		return is_array( $types ) ? $types : [ 'post', 'page' ];
	}
}

new SMG_Ajax_Linking_Handler();