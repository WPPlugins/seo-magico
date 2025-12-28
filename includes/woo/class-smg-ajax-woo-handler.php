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
				'model' => $opt['model_selection'] ?? 'gemini-2.0-flash',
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

		private function call_ai( $model, $prompt, $label, $max = 1024, $temp = 0.7, $force_json = false ) {
			if ( ! function_exists( 'smg_call_gemini_api' ) ) {
				return new \WP_Error( 'smg_ai_missing', 'AI API function (smg_call_gemini_api) not available.' );
			}

			$generation_config = [
				'temperature'     => $temp,
				'maxOutputTokens' => $max,
			];

			if ( $force_json ) {
				$generation_config['response_mime_type'] = 'application/json';
			}

			$payload = [
				'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
				'generationConfig' => $generation_config,
			];

			return smg_call_gemini_api( $model, $payload, $label );
		}

		private function ai_text_from_response( $api ) {
			if ( is_array( $api ) && isset( $api['candidates'][0]['content']['parts'][0]['text'] ) ) {
				return (string) $api['candidates'][0]['content']['parts'][0]['text'];
			}
			if ( is_array( $api ) && isset( $api['text'] ) ) {
				return (string) $api['text'];
			}
			if ( is_string( $api ) ) {
				return $api;
			}
			return '';
		}

		private function extract_json( $text ) {
			if ( function_exists( 'smg_extract_json_from_response' ) ) {
				$j = smg_extract_json_from_response( $text );
				if ( $j ) {
					return $j;
				}
			}
			if ( preg_match( '/\{.*\}/s', (string) $text, $m ) ) {
				$j = json_decode( $m[0], true );
				if ( is_array( $j ) ) {
					return $j;
				}
			}
			return null;
		}

		/* ===== endpoints ===== */
		public function generate_title() {
			// --- SEGURIDAD PRO ---
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			// --- FIN SEGURIDAD ---

			// 1. Verificar Nonce y Permisos
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied' ] );
			}

			$product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;

			$product = $this->get_product( $product_id );
			if ( ! $product ) {
				wp_send_json_error( [ 'message' => 'Invalid product' ] );
			}

			// 2. Obtener Ajustes
			$opts  = $this->settings();
			$lang  = $opts['lang'];
			$model = $opts['model'];

			// 3. Obtener Contexto
			$context = $this->context( $product );

			// 4. Crear Prompt (Modificado para JSON)
			$tone     = isset( $_POST['tone'] ) ? sanitize_text_field( wp_unslash( $_POST['tone'] ) ) : 'persuasivo';
			$keyword  = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';
			$maxchars = 60;

			$prompt  = "You are an expert e-commerce SEO copywriter in {$lang}. ";
			$prompt .= "Analyze the product context and write ONE, ready-to-use WooCommerce product title. ";
			$prompt .= "Max {$maxchars} characters, {$tone} tone. ";
			if ( '' !== $keyword ) {
				$prompt .= "Include the keyword \"{$keyword}\" naturally. ";
			}
			$prompt .= "Return ONLY a valid JSON object with a single key 'title'. Example: {\"title\": \"El Título del Producto Aquí\"}\n\n";
			$prompt .= "Product context:\n{$context}";

			// 5. Llamar a la API
			$api = $this->call_ai( $model, $prompt, 'Woo: generate_title', 256, 0.7, true );

			if ( is_wp_error( $api ) ) {
				$error_message = $api->get_error_message();
				wp_send_json_error( [ 'message' => $error_message ] );
			}

			// Parseo de JSON
			$raw_text  = $this->ai_text_from_response( $api );
			$json_data = $this->extract_json( $raw_text );

			if ( null === $json_data || ! isset( $json_data['title'] ) || empty( trim( $json_data['title'] ) ) ) {
				wp_send_json_error( [ 'message' => 'The AI returned an invalid or empty response (no title).' ] );
			}

			$title = trim( $json_data['title'] );

			wp_send_json_success(
				[
					'title' => $title,
					'best'  => $title,
				]
			);
		}

		public function generate_description() {
			// --- SEGURIDAD PRO ---
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			// --- FIN SEGURIDAD ---

			// 1. Verificar Nonce y Permisos
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied' ] );
			}

			$product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;

			$product = $this->get_product( $product_id );
			if ( ! $product ) {
				wp_send_json_error( [ 'message' => 'Invalid product' ] );
			}

			// 2. Obtener Ajustes
			$opts  = $this->settings();
			$lang  = $opts['lang'];
			$model = $opts['model'];

			// 3. Obtener Contexto
			$context = $this->context( $product );

			// 4. Crear Prompt
			$word_count = isset( $_POST['word_count'] ) ? intval( $_POST['word_count'] ) : 150;
			$tone       = isset( $_POST['tone'] ) ? sanitize_text_field( wp_unslash( $_POST['tone'] ) ) : 'persuasive and professional';
			$audience   = isset( $_POST['audience'] ) ? sanitize_text_field( wp_unslash( $_POST['audience'] ) ) : 'the ideal customer for this product';
			$keywords   = isset( $_POST['keywords'] ) ? sanitize_text_field( wp_unslash( $_POST['keywords'] ) ) : '';

			$prompt  = "You are an expert e-commerce copywriter and SEO specialist, fluent in {$lang}. ";
			$prompt .= "Your goal is to write a unique, compelling, and SEO-friendly product description for a WooCommerce store. ";
			$prompt .= "\n--- CORE TASK ---";
			$prompt .= "\nWrite a product description of approximately {$word_count} words. ";
			$prompt .= "The tone must be {$tone} and speak directly to the target audience: {$audience}. ";
			if ( ! empty( $keywords ) ) {
				$prompt .= "Naturally integrate the following keywords: {$keywords}. ";
			}
			$prompt .= "\n\n--- REQUIRED FORMAT ---";
			$prompt .= "\n1.  **HTML Structure:** The output must be clean, valid HTML. You must use the following tags ONLY: <p>, <h3>, and <ul> with <li>. ";
			$prompt .= "\n2.  **Content Flow:** Start with a captivating introductory paragraph (<p>). Use one or two <h3> tags for subheadings. Use a <ul><li> list to highlight key features or specifications. End with a concluding paragraph (<p>) that includes a call to action. ";
			$prompt .= "\n\n--- CRITICAL CONSTRAINTS ---";
			$prompt .= "\n-   **RAW HTML ONLY:** DO NOT wrap the output in ```, ```html, JSON, or any other text. ";
			$prompt .= "\n-   **NO NON-HTML TEXT:** The response must begin *immediately* with an HTML tag (e.g., <p>) and end *immediately* after the last closing tag. ";
			$prompt .= "\n-   **NO FULL DOCUMENT:** Do not include <html>, <head>, or <body> tags. ";
			$prompt .= "\n\n--- PRODUCT CONTEXT ---";
			$prompt .= "\nUse the following context to write the description. Analyze all details provided (product name, attributes, category) to understand the product's benefits.";
			$prompt .= "\n{$context}";

			// 5. Llamar a la API
			$api = $this->call_ai( $model, $prompt, 'Woo: generate_description', 8192, 0.6 );

			// 6. Manejar Error
			if ( is_wp_error( $api ) ) {
				$error_message = $api->get_error_message();
				wp_send_json_error( [ 'message' => $error_message ] );
			}

			// 7. Procesar y Enviar Éxito
			$html = $this->ai_text_from_response( $api );
			$html = trim( $html );
			$html = preg_replace( '/^```[a-zA-Z0-9]*\s*/', '', $html );
			$html = preg_replace( '/```$/', '', $html );
			$html = trim( $html );

			wp_send_json_success( [ 'description' => $html ] );
		}


		public function generate_short_desc() {
			// --- SEGURIDAD PRO ---
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			// --- FIN SEGURIDAD ---

			// 1. Verificar Nonce y Permisos
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied' ] );
			}

			$product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;

			$product = $this->get_product( $product_id );
			if ( ! $product ) {
				wp_send_json_error( [ 'message' => 'Invalid product' ] );
			}

			// 2. Obtener Ajustes
			$opts  = $this->settings();
			$lang  = $opts['lang'];
			$model = $opts['model'];

			// 3. Obtener Contexto
			$context = $this->context( $product );

			// 4. Crear Prompt (Modificado para JSON)
			$word_min = 35;
			$word_max = 80;

			$prompt  = "You are an expert e-commerce copywriter in {$lang}. ";
			$prompt .= "Write a SHORT PRODUCT DESCRIPTION (WooCommerce excerpt) of {$word_min}-{$word_max} words. ";
			$prompt .= "Goal: 1) State what the product is, 2) Explain its main benefit/use, 3) Mention 1 key detail. ";
			$prompt .= "Tone: clear, commercial, no emojis. ";
			$prompt .= "Return ONLY a valid JSON object with a single key 'short_desc_html'. The value must be clean HTML using <p> (one or two paragraphs max). Example: {\"short_desc_html\": \"<p>Descripción corta aquí.</p>\"}\n\n";
			$prompt .= "Product context:\n{$context}";

			// 5. Llamar a la API
			$api = $this->call_ai( $model, $prompt, 'Woo: generate_short_desc', 512, 0.6, true );

			if ( is_wp_error( $api ) ) {
				$error_message = $api->get_error_message();
				wp_send_json_error( [ 'message' => $error_message ] );
			}

			// Parseo de JSON
			$raw_text  = $this->ai_text_from_response( $api );
			$json_data = $this->extract_json( $raw_text );

			if ( null === $json_data || ! isset( $json_data['short_desc_html'] ) || empty( trim( $json_data['short_desc_html'] ) ) ) {
				wp_send_json_error( [ 'message' => 'The AI returned an invalid or empty response (no description).' ] );
			}

			$html = $json_data['short_desc_html'];

			// Limpieza de seguridad (aunque el JSON debería evitarlo)
			$html = trim( $html );
			$html = preg_replace( '/^```[a-zA-Z0-9]*\s*/', '', $html );
			$html = preg_replace( '/```$/', '', $html );
			$html = trim( $html );
			if ( 0 !== strpos( $html, '<' ) ) {
				$html = '<p>' . wp_kses_post( $html ) . '</p>';
			}

			wp_send_json_success( [ 'short_description' => $html ] );
		}



		public function suggest_tags() {
			// --- SEGURIDAD PRO ---
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			// --- FIN SEGURIDAD ---

			// 1. Verificar Nonce y Permisos
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied' ] );
			}

			$product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;

			$product = $this->get_product( $product_id );
			if ( ! $product ) {
				wp_send_json_error( [ 'message' => 'Invalid product' ] );
			}

			// 2. Obtener Ajustes
			$opts  = $this->settings();
			$lang  = $opts['lang'];
			$model = $opts['model'];

			// 3. Obtener Contexto
			$context = $this->context( $product );

			// 4. Crear Prompt
			$prompt  = "You are an SEO assistant for WooCommerce in {$lang}. ";
			$prompt .= "Suggest 6 to 10 SHORT product tags (1–3 words) separated by commas. ";
			$prompt .= "The tags must be relevant to the product context provided. ";
			$prompt .= "No emojis. No explanations. No JSON. Only the comma-separated tags.\n\n";
			$prompt .= "Product context:\n{$context}";

			// 5. Llamar a la API
			$api = $this->call_ai( $model, $prompt, 'Woo: suggest_tags', 256, 0.6 );

			if ( is_wp_error( $api ) ) {
				$error_message = $api->get_error_message();
				wp_send_json_error( [ 'message' => $error_message ] );
			}

			// 7. Procesar y Enviar Éxito
			$tags = $this->ai_text_from_response( $api );
			$tags = trim( $tags );
			$tags = preg_replace( '/^```[a-zA-Z0-9]*\s*/', '', $tags );
			$tags = preg_replace( '/```$/', '', $tags );
			$tags = trim( $tags );

			wp_send_json_success( [ 'tags' => $tags ] );
		}

	}
endif;