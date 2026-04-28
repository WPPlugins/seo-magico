<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'SMG_Ajax_Woo_Handler' ) ) :
	class SMG_Ajax_Woo_Handler {

		public function __construct() {
			add_action( 'wp_ajax_smg_woo_generate_title', [ $this, 'generate_title' ] );
			add_action( 'wp_ajax_smg_woo_generate_description', [ $this, 'generate_description' ] );
			add_action( 'wp_ajax_smg_woo_generate_short_desc', [ $this, 'generate_short_desc' ] );
			add_action( 'wp_ajax_smg_woo_suggest_tags', [ $this, 'suggest_tags' ] );
		}

		/* ===== helpers ===== */

		private function get_product( $id ) {
			$id = intval( $id );
			if ( ! $id || ! function_exists( 'wc_get_product' ) ) {
				return null;
			}
			return wc_get_product( $id );
		}

		private function settings() {
			$opt = get_option( 'smg_settings', [] );
			return [
				'lang'  => $opt['language'] ?? 'es',
				// Usamos el modelo que tenga el usuario configurado (ej: 2.5-flash)
				'model' => $opt['model_selection'] ?? 'gemini-3.1-flash-lite-preview',
			];
		}

		private function context( $product ) {
			$context_lines   = [];
			$context_lines[] = 'TITLE: ' . $product->get_name();
			if ( $sku = $product->get_sku() ) {
				$context_lines[] = 'SKU: ' . $sku;
			}
			if ( $price = $product->get_price() ) {
				$context_lines[] = 'PRICE: ' . $price;
			}
			$cat_list = wc_get_product_category_list( $product->get_id(), ', ' );
			if ( ! empty( $cat_list ) ) {
				$context_lines[] = 'CATEGORIES: ' . wp_strip_all_tags( $cat_list );
			}
			$tag_list = wc_get_product_tag_list( $product->get_id(), ', ' );
			if ( ! empty( $tag_list ) ) {
				$context_lines[] = 'CURRENT TAGS: ' . wp_strip_all_tags( $tag_list );
			}
			$attributes = $product->get_attributes();
			if ( ! empty( $attributes ) ) {
				$attr_lines = [];
				foreach ( $attributes as $attribute ) {
					$attr_name   = wc_attribute_label( $attribute->get_name() );
					$attr_values = $product->get_attribute( $attribute->get_name() );
					if ( ! empty( $attr_values ) ) {
						$attr_lines[] = "{$attr_name}: {$attr_values}";
					}
				}
				if ( ! empty( $attr_lines ) ) {
					$context_lines[] = "ATTRIBUTES:\n" . implode( "\n", $attr_lines );
				}
			}
			if ( $short = wp_strip_all_tags( $product->get_short_description() ) ) {
				$context_lines[] = 'CURRENT SHORT DESC (context): ' . $short;
			}
			if ( $desc = wp_strip_all_tags( $product->get_description() ) ) {
				$context_lines[] = 'CURRENT LONG DESC (context): ' . $desc;
			}
			return implode( "\n\n", $context_lines );
		}

		/* ===== endpoints (MIGRADOS AL PROXY) ===== */

		public function generate_title() {
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

			$product = $this->get_product( $_POST['product_id'] ?? 0 );
			if ( ! $product ) wp_send_json_error( [ 'message' => 'Invalid product' ] );

			$opts    = $this->settings();
			$context = $this->context( $product );
			$tone    = isset( $_POST['tone'] ) ? sanitize_text_field( wp_unslash( $_POST['tone'] ) ) : 'persuasivo';
			$keyword = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';

			// Datos para el Proxy
			$proxy_data = [
				'woo_action' => 'title',
				'language'   => $opts['lang'],
				'context'    => $context,
				'tone'       => $tone,
				'keyword'    => $keyword,
			];

			// Llamada a smg_call_ai_proxy (tipo: woo_product)
			$response = smg_call_ai_proxy( 'woo_product', $proxy_data, $opts['model'] );

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( [ 'message' => $response->get_error_message() ] );
			}

			// El proxy ya devuelve el JSON limpio decodificado
			$title = trim( $response['title'] ?? '' );
			if ( empty( $title ) ) wp_send_json_error( [ 'message' => 'Empty title from AI' ] );

			// Log recent activity.
			if ( function_exists( 'smg_add_to_generation_log' ) ) {
				$log_data = [
					'summary' => 'WooCommerce: Product Title',
					'title'   => $title,
				];
				smg_add_to_generation_log( $product->get_id(), 'woo_title', $log_data );
			}

			wp_send_json_success([ 'title' => $title, 'best' => $title ]);
		}

		public function generate_description() {
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

			$product = $this->get_product( $_POST['product_id'] ?? 0 );
			if ( ! $product ) wp_send_json_error( [ 'message' => 'Invalid product' ] );

			$opts    = $this->settings();
			$context = $this->context( $product );
			
			// Params
			$word_count = isset( $_POST['word_count'] ) ? intval( $_POST['word_count'] ) : 150;
			$tone       = isset( $_POST['tone'] ) ? sanitize_text_field( wp_unslash( $_POST['tone'] ) ) : 'professional';
			$audience   = isset( $_POST['audience'] ) ? sanitize_text_field( wp_unslash( $_POST['audience'] ) ) : 'customers';
			$keywords   = isset( $_POST['keywords'] ) ? sanitize_text_field( wp_unslash( $_POST['keywords'] ) ) : '';

			$proxy_data = [
				'woo_action' => 'description',
				'language'   => $opts['lang'],
				'context'    => $context,
				'word_count' => $word_count,
				'tone'       => $tone,
				'audience'   => $audience,
				'keywords'   => $keywords,
			];

			$response = smg_call_ai_proxy( 'woo_product', $proxy_data, $opts['model'] );

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( [ 'message' => $response->get_error_message() ] );
			}

			// Para descripción, el proxy devuelve raw_text porque es HTML
			$html = $response['raw_text'] ?? '';
			
			// Limpieza final por seguridad
			$html = trim( preg_replace( '/^```[a-zA-Z0-9]*\s*/', '', $html ) );
			$html = preg_replace( '/```$/', '', $html );

			// Log recent activity (store only a short snippet, not full HTML).
			if ( function_exists( 'smg_add_to_generation_log' ) ) {
				$plain = wp_strip_all_tags( $html );
				$log_data = [
					'summary'    => 'WooCommerce: Description',
					'word_count' => $word_count,
					'chars'      => strlen( $plain ),
					'snippet'    => function_exists( 'mb_substr' ) ? mb_substr( $plain, 0, 140 ) : substr( $plain, 0, 140 ),
				];
				smg_add_to_generation_log( $product->get_id(), 'woo_description', $log_data );
			}

			wp_send_json_success( [ 'description' => $html ] );
		}


		public function generate_short_desc() {
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

			$product = $this->get_product( $_POST['product_id'] ?? 0 );
			if ( ! $product ) wp_send_json_error( [ 'message' => 'Invalid product' ] );

			$opts    = $this->settings();
			$context = $this->context( $product );

			$proxy_data = [
				'woo_action' => 'short_desc',
				'language'   => $opts['lang'],
				'context'    => $context,
			];

			$response = smg_call_ai_proxy( 'woo_product', $proxy_data, $opts['model'] );

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( [ 'message' => $response->get_error_message() ] );
			}

			$html = $response['short_desc_html'] ?? '';
			
			// Asegurar párrafo si no viene
			if ( ! empty($html) && strpos($html, '<') !== 0 ) {
				$html = '<p>' . wp_kses_post( $html ) . '</p>';
			}

			// Log recent activity (store only a short snippet, not full HTML).
			if ( function_exists( 'smg_add_to_generation_log' ) ) {
				$plain = wp_strip_all_tags( $html );
				$log_data = [
					'summary' => 'WooCommerce: Short Description',
					'chars'   => strlen( $plain ),
					'snippet' => function_exists( 'mb_substr' ) ? mb_substr( $plain, 0, 140 ) : substr( $plain, 0, 140 ),
				];
				smg_add_to_generation_log( $product->get_id(), 'woo_short_desc', $log_data );
			}

			wp_send_json_success( [ 'short_description' => $html ] );
		}

		public function suggest_tags() {
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) wp_send_json_error( [ 'message' => 'Permission denied' ] );

			$product = $this->get_product( $_POST['product_id'] ?? 0 );
			if ( ! $product ) wp_send_json_error( [ 'message' => 'Invalid product' ] );

			$opts    = $this->settings();
			$context = $this->context( $product );

			$proxy_data = [
				'woo_action' => 'tags',
				'language'   => $opts['lang'],
				'context'    => $context,
			];

			$response = smg_call_ai_proxy( 'woo_product', $proxy_data, $opts['model'] );

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( [ 'message' => $response->get_error_message() ] );
			}

			// Devuelve texto plano (coma separado)
			$tags = $response['raw_text'] ?? '';
			
			// Limpieza
			$tags = trim( preg_replace( '/^```[a-zA-Z0-9]*\s*/', '', $tags ) );
			$tags = preg_replace( '/```$/', '', $tags );

			// Log recent activity.
			if ( function_exists( 'smg_add_to_generation_log' ) ) {
				$log_data = [
					'summary' => 'WooCommerce: Tag Suggestions',
					'tags'    => $tags,
				];
				smg_add_to_generation_log( $product->get_id(), 'woo_tags', $log_data );
			}

			wp_send_json_success( [ 'tags' => $tags ] );
		}
	}
endif;