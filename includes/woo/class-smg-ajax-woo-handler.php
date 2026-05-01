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
			$opt   = get_option( 'smg_settings', [] );
			$model = function_exists( 'smg_get_default_ai_model' ) ? smg_get_default_ai_model() : ( $opt['model_selection'] ?? 'gemini-3.1-flash-lite-preview' );

			return [
				'lang'  => $opt['language'] ?? 'es',
				'model' => $model,
			];
		}

		private function request_int( $key ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				return 0;
			}

			return absint( wp_unslash( $_POST[ $key ] ) );
		}

		private function request_text( $key, $default = '' ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				return $default;
			}

			return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
		}

		private function request_html_text( $key, $default = '' ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				return $default;
			}

			$value = wp_kses_post( wp_unslash( $_POST[ $key ] ) );
			return trim( wp_strip_all_tags( $value ) );
		}

		private function format_price_for_context( $price ) {
			$price = trim( (string) $price );
			if ( '' === $price ) {
				return '';
			}

			if ( function_exists( 'wc_price' ) ) {
				return trim( wp_strip_all_tags( wc_price( $price ) ) );
			}

			return sanitize_text_field( $price );
		}

		private function get_posted_product_data( $product ) {
			$current_title = $this->request_text( 'current_title' );
			$current_sku   = $this->request_text( 'current_sku' );
			$regular_price = $this->request_text( 'regular_price' );
			$sale_price    = $this->request_text( 'sale_price' );

			return [
				'title'             => $current_title ? $current_title : $product->get_name(),
				'sku'               => $current_sku ? $current_sku : $product->get_sku(),
				'regular_price'     => $regular_price,
				'sale_price'        => $sale_price,
				'saved_price'       => $product->get_price(),
				'current_long_desc' => $this->request_html_text( 'current_long_description' ),
				'current_short_desc'=> $this->request_html_text( 'current_short_description' ),
			];
		}

		private function context( $product, $posted_data = [] ) {
			$posted_data   = is_array( $posted_data ) ? $posted_data : [];
			$context_lines = [];

			$title = isset( $posted_data['title'] ) && '' !== trim( (string) $posted_data['title'] ) ? trim( (string) $posted_data['title'] ) : $product->get_name();
			$context_lines[] = 'TITLE: ' . $title;

			$sku = isset( $posted_data['sku'] ) && '' !== trim( (string) $posted_data['sku'] ) ? trim( (string) $posted_data['sku'] ) : $product->get_sku();
			if ( $sku ) {
				$context_lines[] = 'SKU: ' . $sku;
			}

			$regular_price = isset( $posted_data['regular_price'] ) ? $this->format_price_for_context( $posted_data['regular_price'] ) : '';
			$sale_price    = isset( $posted_data['sale_price'] ) ? $this->format_price_for_context( $posted_data['sale_price'] ) : '';
			$saved_price   = isset( $posted_data['saved_price'] ) ? $this->format_price_for_context( $posted_data['saved_price'] ) : '';

			if ( $sale_price && $regular_price ) {
				$context_lines[] = 'PRICE: sale price ' . $sale_price . ' / regular price ' . $regular_price;
			} elseif ( $regular_price ) {
				$context_lines[] = 'PRICE: ' . $regular_price;
			} elseif ( $saved_price ) {
				$context_lines[] = 'PRICE: ' . $saved_price;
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
						$attr_lines[] = $attr_name . ': ' . $attr_values;
					}
				}
				if ( ! empty( $attr_lines ) ) {
					$context_lines[] = "ATTRIBUTES:\n" . implode( "\n", $attr_lines );
				}
			}

			$current_short = isset( $posted_data['current_short_desc'] ) ? trim( (string) $posted_data['current_short_desc'] ) : '';
			$current_long  = isset( $posted_data['current_long_desc'] ) ? trim( (string) $posted_data['current_long_desc'] ) : '';

			if ( '' !== $current_short ) {
				$context_lines[] = 'CURRENT SHORT DESCRIPTION FROM EDITOR: ' . $current_short;
			} elseif ( $short = wp_strip_all_tags( $product->get_short_description() ) ) {
				$context_lines[] = 'CURRENT SHORT DESCRIPTION SAVED: ' . $short;
			}

			if ( '' !== $current_long ) {
				$context_lines[] = 'CURRENT LONG DESCRIPTION FROM EDITOR: ' . $current_long;
			} elseif ( $desc = wp_strip_all_tags( $product->get_description() ) ) {
				$context_lines[] = 'CURRENT LONG DESCRIPTION SAVED: ' . $desc;
			}

			return implode( "\n\n", array_map( 'sanitize_textarea_field', $context_lines ) );
		}

		private function get_product_research_context( $product_title, $language ) {
			$product_title = trim( wp_strip_all_tags( (string) $product_title ) );
			if ( strlen( $product_title ) < 4 ) {
				return __( 'External search was skipped because the product title is too short.', 'seo-magico' );
			}

			$options   = get_option( 'smg_settings', [] );
			$api_key   = isset( $options['google_search_api_key'] ) ? trim( (string) $options['google_search_api_key'] ) : '';
			$engine_id = isset( $options['google_search_engine_id'] ) ? trim( (string) $options['google_search_engine_id'] ) : '';

			if ( '' === $api_key || '' === $engine_id ) {
				return __( 'External search is not configured. Use only the local WooCommerce product data below.', 'seo-magico' );
			}

			$cache_key = 'smg_woo_research_' . md5( strtolower( $product_title . '|' . $language ) );
			$cached    = get_transient( $cache_key );
			if ( false !== $cached ) {
				return (string) $cached;
			}

			$query = sprintf( '"%s" producto descripción características', $product_title );
			$url   = add_query_arg(
				[
					'key' => $api_key,
					'cx'  => $engine_id,
					'q'   => $query,
					'num' => 3,
				],
				'https://www.googleapis.com/customsearch/v1'
			);

			$response = wp_remote_get(
				$url,
				[
					'timeout' => 12,
					'headers' => [ 'Accept' => 'application/json' ],
				]
			);

			if ( is_wp_error( $response ) ) {
				if ( function_exists( 'smg_log_api_error' ) ) {
					smg_log_api_error( 'Woo external research skipped: ' . $response->get_error_message(), 'WooCommerce product research' );
				}
				return __( 'External search could not be completed. Use only the local WooCommerce product data below.', 'seo-magico' );
			}

			$http_code = (int) wp_remote_retrieve_response_code( $response );
			$body      = wp_remote_retrieve_body( $response );
			$data      = json_decode( $body, true );

			if ( 200 !== $http_code || empty( $data['items'] ) || ! is_array( $data['items'] ) ) {
				if ( function_exists( 'smg_log_api_error' ) ) {
					smg_log_api_error( 'Woo external research returned no usable results. HTTP ' . $http_code, 'WooCommerce product research' );
				}
				return __( 'External search returned no reliable product snippets. Use only the local WooCommerce product data below.', 'seo-magico' );
			}

			$lines = [];
			$count = 0;
			foreach ( $data['items'] as $item ) {
				$title   = isset( $item['title'] ) ? sanitize_text_field( $item['title'] ) : '';
				$snippet = isset( $item['snippet'] ) ? sanitize_textarea_field( $item['snippet'] ) : '';
				$source  = isset( $item['displayLink'] ) ? sanitize_text_field( $item['displayLink'] ) : '';

				if ( '' === $title && '' === $snippet ) {
					continue;
				}

				$count++;
				$lines[] = $count . ') Source: ' . $source . "\nTitle: " . $title . "\nSnippet: " . $snippet;

				if ( $count >= 3 ) {
					break;
				}
			}

			if ( empty( $lines ) ) {
				return __( 'External search returned no reliable product snippets. Use only the local WooCommerce product data below.', 'seo-magico' );
			}

			$research = implode( "\n\n", $lines );
			set_transient( $cache_key, $research, WEEK_IN_SECONDS );

			return $research;
		}

		private function build_direct_description_prompt( $mode, $product, $context, $research, $opts ) {
			$mode        = ( 'short' === $mode ) ? 'short' : 'long';
			$language    = sanitize_text_field( (string) ( $opts['lang'] ?? 'es' ) );
			$product_id  = $product->get_id();
			$output_key  = ( 'short' === $mode ) ? 'short_description_html' : 'description_html';
			$length_rule = ( 'short' === $mode )
				? 'Write one concise WooCommerce short description paragraph, around 35 to 70 words.'
				: 'Write a useful WooCommerce long description with 2 to 4 short paragraphs and, only when it is safe, a short bullet list of neutral benefits.';

			return "You are a careful WooCommerce product copywriter and SEO assistant.\n"
				. "Your job is to write product copy without inventing unsupported details.\n\n"
				. "TASK:\n"
				. "- Generate the {$mode} product description for WooCommerce product ID {$product_id}.\n"
				. "- Language: {$language}.\n"
				. "- {$length_rule}\n\n"
				. "STRICT FACTUAL RULES:\n"
				. "- Use only the local WooCommerce product data and the external search snippets provided below.\n"
				. "- Do not invent materials, dimensions, sizes, colors, technical specs, brand, model, warranty, shipping, stock, compatibility, origin, certifications, ingredients, instructions, or discounts.\n"
				. "- Do not claim that the product has benefits or features unless the title, category, attributes, existing description, or search snippets clearly support them.\n"
				. "- If the only reliable data is title and price, write a modest, generic description based on the product type named in the title.\n"
				. "- If search snippets are unclear, contradictory, or seem to describe a different product, ignore them.\n"
				. "- Do not mention that information is missing. Do not write phrases like 'no se especifica'.\n"
				. "- Avoid exaggerated marketing claims. Prefer useful, natural, buyer-friendly copy.\n"
				. "- Return clean HTML only inside the JSON value. Allowed HTML: p, ul, ol, li, strong, em.\n\n"
				. "OUTPUT FORMAT:\n"
				. "Return JSON only, without markdown or code fences, using exactly this shape:\n"
				. "{\"{$output_key}\":\"\",\"confidence\":\"low|medium|high\",\"source_notes\":[]}\n\n"
				. "LOCAL WOOCOMMERCE PRODUCT DATA:\n"
				. $context . "\n\n"
				. "EXTERNAL SEARCH SNIPPETS, IF AVAILABLE:\n"
				. $research;
		}

		private function call_direct_description_ai( $mode, $product, $posted_data ) {
			$opts     = $this->settings();
			$context  = $this->context( $product, $posted_data );
			$title    = isset( $posted_data['title'] ) && '' !== trim( (string) $posted_data['title'] ) ? $posted_data['title'] : $product->get_name();
			$research = $this->get_product_research_context( $title, $opts['lang'] );
			$prompt   = $this->build_direct_description_prompt( $mode, $product, $context, $research, $opts );
			$model    = $opts['model'];

			if ( function_exists( 'smg_gemini_rate_limiter' ) ) {
				$rate_check = smg_gemini_rate_limiter( $model );
				if ( is_wp_error( $rate_check ) ) {
					return $rate_check;
				}
			}

			$payload = [
				'contents'         => [
					[
						'parts' => [
							[ 'text' => $prompt ],
						],
					],
				],
				'generationConfig' => [
					'temperature'      => 0.15,
					'topP'             => 0.8,
					'responseMimeType' => 'application/json',
				],
			];

			$response = smg_call_gemini_api( $model, $payload, 'WooCommerce cautious product description' );
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$text = function_exists( 'smg_extract_text_from_gemini_response' ) ? smg_extract_text_from_gemini_response( $response ) : '';
			$data = json_decode( $text, true );
			if ( ! is_array( $data ) && function_exists( 'smg_extract_json_from_response' ) ) {
				$data = smg_extract_json_from_response( $text );
			}

			if ( ! is_array( $data ) ) {
				return new WP_Error( 'invalid_response', __( 'The AI response was not valid JSON.', 'seo-magico' ) );
			}

			$key  = ( 'short' === $mode ) ? 'short_description_html' : 'description_html';
			$html = isset( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';
			$html = trim( preg_replace( '/^```[a-zA-Z0-9]*\s*/', '', $html ) );
			$html = preg_replace( '/```$/', '', $html );
			$html = wp_kses_post( $html );

			if ( '' === trim( wp_strip_all_tags( $html ) ) ) {
				return new WP_Error( 'empty_response', __( 'The AI returned an empty description.', 'seo-magico' ) );
			}

			if ( strpos( $html, '<' ) !== 0 ) {
				$html = '<p>' . esc_html( wp_strip_all_tags( $html ) ) . '</p>';
			}

			return [
				'html'        => $html,
				'confidence'  => isset( $data['confidence'] ) ? sanitize_key( (string) $data['confidence'] ) : 'low',
				'source_notes'=> isset( $data['source_notes'] ) && is_array( $data['source_notes'] ) ? array_map( 'sanitize_text_field', $data['source_notes'] ) : [],
			];
		}

		/* ===== endpoints ===== */

		public function generate_title() {
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied' ] );
			}

			$product = $this->get_product( $this->request_int( 'product_id' ) );
			if ( ! $product ) {
				wp_send_json_error( [ 'message' => 'Invalid product' ] );
			}

			$opts        = $this->settings();
			$posted_data = $this->get_posted_product_data( $product );
			$context     = $this->context( $product, $posted_data );
			$tone        = isset( $_POST['tone'] ) ? sanitize_text_field( wp_unslash( $_POST['tone'] ) ) : 'persuasivo';
			$keyword     = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';

			$proxy_data = [
				'woo_action' => 'title',
				'language'   => $opts['lang'],
				'context'    => $context,
				'tone'       => $tone,
				'keyword'    => $keyword,
			];

			$response = smg_call_ai_proxy( 'woo_product', $proxy_data, $opts['model'] );

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( [ 'message' => $response->get_error_message() ] );
			}

			$title = trim( $response['title'] ?? '' );
			if ( empty( $title ) ) {
				wp_send_json_error( [ 'message' => 'Empty title from AI' ] );
			}

			if ( function_exists( 'smg_add_to_generation_log' ) ) {
				$log_data = [
					'summary' => 'WooCommerce: Product Title',
					'title'   => $title,
				];
				smg_add_to_generation_log( $product->get_id(), 'woo_title', $log_data );
			}

			wp_send_json_success( [ 'title' => $title, 'best' => $title ] );
		}

		public function generate_description() {
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied' ] );
			}

			$product = $this->get_product( $this->request_int( 'product_id' ) );
			if ( ! $product ) {
				wp_send_json_error( [ 'message' => 'Invalid product' ] );
			}

			$posted_data = $this->get_posted_product_data( $product );
			$result      = $this->call_direct_description_ai( 'long', $product, $posted_data );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( [ 'message' => $result->get_error_message() ] );
			}

			$html = $result['html'];

			if ( function_exists( 'smg_add_to_generation_log' ) ) {
				$plain = wp_strip_all_tags( $html );
				$log_data = [
					'summary'    => 'WooCommerce: Cautious Long Description',
					'confidence' => $result['confidence'],
					'chars'      => strlen( $plain ),
					'snippet'    => function_exists( 'mb_substr' ) ? mb_substr( $plain, 0, 140 ) : substr( $plain, 0, 140 ),
				];
				smg_add_to_generation_log( $product->get_id(), 'woo_description', $log_data );
			}

			wp_send_json_success( [ 'description' => $html, 'confidence' => $result['confidence'] ] );
		}

		public function generate_short_desc() {
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied' ] );
			}

			$product = $this->get_product( $this->request_int( 'product_id' ) );
			if ( ! $product ) {
				wp_send_json_error( [ 'message' => 'Invalid product' ] );
			}

			$posted_data = $this->get_posted_product_data( $product );
			$result      = $this->call_direct_description_ai( 'short', $product, $posted_data );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( [ 'message' => $result->get_error_message() ] );
			}

			$html = $result['html'];

			if ( function_exists( 'smg_add_to_generation_log' ) ) {
				$plain = wp_strip_all_tags( $html );
				$log_data = [
					'summary'    => 'WooCommerce: Cautious Short Description',
					'confidence' => $result['confidence'],
					'chars'      => strlen( $plain ),
					'snippet'    => function_exists( 'mb_substr' ) ? mb_substr( $plain, 0, 140 ) : substr( $plain, 0, 140 ),
				];
				smg_add_to_generation_log( $product->get_id(), 'woo_short_desc', $log_data );
			}

			wp_send_json_success( [ 'short_description' => $html, 'confidence' => $result['confidence'] ] );
		}

		public function suggest_tags() {
			if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
				wp_send_json_error( [ 'message' => 'PRO License Required' ] );
				return;
			}
			check_ajax_referer( 'smg_woo_nonce', 'nonce' );
			if ( ! current_user_can( 'edit_products' ) ) {
				wp_send_json_error( [ 'message' => 'Permission denied' ] );
			}

			$product = $this->get_product( $this->request_int( 'product_id' ) );
			if ( ! $product ) {
				wp_send_json_error( [ 'message' => 'Invalid product' ] );
			}

			$opts        = $this->settings();
			$posted_data = $this->get_posted_product_data( $product );
			$context     = $this->context( $product, $posted_data );

			$proxy_data = [
				'woo_action' => 'tags',
				'language'   => $opts['lang'],
				'context'    => $context,
			];

			$response = smg_call_ai_proxy( 'woo_product', $proxy_data, $opts['model'] );

			if ( is_wp_error( $response ) ) {
				wp_send_json_error( [ 'message' => $response->get_error_message() ] );
			}

			$tags = $response['raw_text'] ?? '';
			$tags = trim( preg_replace( '/^```[a-zA-Z0-9]*\s*/', '', $tags ) );
			$tags = preg_replace( '/```$/', '', $tags );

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
