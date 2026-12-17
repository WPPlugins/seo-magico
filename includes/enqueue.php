<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Imprime el contenedor de notificaciones en el footer del admin.
 */
function smg_print_notification_container_footer() {
	// Solo se imprime una vez
	static $has_run = false;
	if ( $has_run ) {
		return;
	}
	echo '<div id="smg-notification-container"></div>';
	$has_run = true;
}


/**
 * Prints the deactivation feedback modal on the Plugins screen.
 * This is optional and can be skipped by the user.
 */
function smg_print_deactivation_feedback_modal_footer() {
	static $has_run = false;
	if ( $has_run ) {
		return;
	}
	$has_run = true;

	?>
	<div id="smg-deactivation-modal" aria-hidden="true">
		<div class="smg-deact-overlay"></div>
		<div class="smg-deact-dialog" role="dialog" aria-modal="true" aria-labelledby="smg-deact-title">
			<h2 id="smg-deact-title"><?php echo esc_html__( 'Quick Feedback', 'seo-magico' ); ?></h2>
			<p><?php echo esc_html__( 'If you have a moment, please share why you are deactivating SEO Magic:', 'seo-magico' ); ?></p>

			<div class="smg-deact-reasons">
				<label><input type="radio" name="smg_deact_reason" value="no_longer_needed"> <?php echo esc_html__( 'I no longer need the plugin', 'seo-magico' ); ?></label>
				<label><input type="radio" name="smg_deact_reason" value="found_better_plugin"> <?php echo esc_html__( 'I found a better plugin', 'seo-magico' ); ?></label>
				<label><input type="radio" name="smg_deact_reason" value="dont_know_how_to_use"> <?php echo esc_html__( "I don't know how to use it", 'seo-magico' ); ?></label>
				<label><input type="radio" name="smg_deact_reason" value="broke_site"> <?php echo esc_html__( 'The plugin broke my site', 'seo-magico' ); ?></label>
				<label><input type="radio" name="smg_deact_reason" value="could_not_make_it_work"> <?php echo esc_html__( "I couldn't get the plugin to work", 'seo-magico' ); ?></label>
				<label><input type="radio" name="smg_deact_reason" value="temporary"> <?php echo esc_html__( "It's a temporary deactivation", 'seo-magico' ); ?></label>
				<label><input type="radio" name="smg_deact_reason" value="other"> <?php echo esc_html__( 'Other', 'seo-magico' ); ?></label>
			</div>

			<textarea id="smg-deact-details" placeholder="<?php echo esc_attr__( 'Please share the reason', 'seo-magico' ); ?>" style="display:none;"></textarea>
			<div id="smg-deact-error" class="smg-deact-error" style="display:none;"></div>

			<div class="smg-deact-footer">
				<div class="smg-deact-actions">
					<a href="#" class="button button-primary" id="smg-deact-submit"><?php echo esc_html__( 'Submit & Deactivate', 'seo-magico' ); ?></a>
					<a href="#" class="smg-deact-skip" id="smg-deact-skip"><?php echo esc_html__( 'Skip & Deactivate', 'seo-magico' ); ?></a>
				</div>
			</div>
		</div>
	</div>
	<?php
}



/**
 * Enqueue the browser-side AI coordinator once on every SEO Magic AI screen.
 */
function smg_enqueue_ai_operation_coordinator( $dependencies = [ 'jquery' ] ) {
	static $localized = false;

	$handle = 'smg-ai-operation-coordinator';
	$rel    = 'assets/js/modules/ai-operation-coordinator.js';
	$abs    = trailingslashit( SMG_PLUGIN_PATH ) . $rel;

	if ( ! file_exists( $abs ) ) {
		return '';
	}

	if ( ! wp_script_is( $handle, 'enqueued' ) ) {
		wp_enqueue_script( $handle, trailingslashit( SMG_PLUGIN_URL ) . $rel, array_values( array_unique( $dependencies ) ), filemtime( $abs ), true );
	}

	if ( ! $localized ) {
		wp_localize_script(
			$handle,
			'smgAiOps',
			[
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'cancelNonce'   => wp_create_nonce( 'smg_ai_ops_nonce' ),
				'siteUrl'       => home_url(),
				'clientTimeout' => 140000,
				'stateTtl'      => 190000,
				'i18n'          => [
					'processing' => __( 'Processing…', 'seo-magico' ),
					'busy'       => __( 'SEO Magic is already processing another request. Please wait for it to finish.', 'seo-magico' ),
					'timeout'    => __( 'The request timed out. Please try again manually.', 'seo-magico' ),
					'internal'   => __( 'SEO Magic could not complete the request.', 'seo-magico' ),
					'errors'     => [
						'missing_content'           => __( 'SEO Magic needs more content before generating.', 'seo-magico' ),
						'no_content'                => __( 'SEO Magic needs more content before generating.', 'seo-magico' ),
						'license_inactive'          => __( 'SEO Magic Pro license is inactive.', 'seo-magico' ),
						'pro_required'              => __( 'SEO Magic Pro is required for this action.', 'seo-magico' ),
						'ai_resource_busy'          => __( 'SEO Magic is already processing this content.', 'seo-magico' ),
						'ai_user_busy'              => __( 'SEO Magic is already processing another request.', 'seo-magico' ),
						'ai_global_limit'           => __( 'The site-wide AI request limit has been reached.', 'seo-magico' ),

						'provider_rate_limited' => ( SMG_VNext_Client::openrouter_selected() ? __( 'OpenRouter is rate limiting requests. Wait before starting a new request.', 'seo-magico' ) : __( 'Gemini is rate limiting requests. Wait before starting a new request.', 'seo-magico' ) ),

						'gemini_quota_exceeded' => __( 'The Gemini quota has been reached. Check your quota or choose another available model.', 'seo-magico' ),
						'ai_timeout'                => __( 'The AI request timed out. Please try again manually.', 'seo-magico' ),

						'provider_timeout' => __( 'The AI provider timed out. Review the result before trying again.', 'seo-magico' ),

						'provider_unavailable' => ( SMG_VNext_Client::openrouter_selected() ? __( 'OpenRouter is temporarily unavailable. Try again later.', 'seo-magico' ) : __( 'Gemini is temporarily unavailable. Try again later.', 'seo-magico' ) ),
						'proxy_connection_error'    => __( 'SEO Magic could not reach the AI proxy.', 'seo-magico' ),
						'provider_invalid_response' => __( 'The AI provider returned an invalid response.', 'seo-magico' ),
						'empty_response'            => __( 'The AI provider returned an empty response.', 'seo-magico' ),
						'provider_daily_quota_exhausted' => ( SMG_VNext_Client::openrouter_selected() ? __( 'OpenRouter daily free quota is exhausted. Wait for the reset or choose another AI provider in Settings.', 'seo-magico' ) : __( 'The daily Gemini quota is exhausted. Cancel the batch and choose another available model, or wait until the quota resets.', 'seo-magico' ) ),
						'provider_response_truncated' => ( SMG_VNext_Client::openrouter_selected() ? __( 'The AI response was incomplete. No draft was saved.', 'seo-magico' ) : __( 'Gemini returned an incomplete response. No draft was saved. Try a shorter text or another available model.', 'seo-magico' ) ),
						'vnext_transport_error' => __( 'SEO Magic could not reach the AI service. Review the result before trying again.', 'seo-magico' ),
						'elementor_content_protected' => __( 'This page uses Elementor. Generate SEO metadata here and edit its content in Elementor to preserve the design.', 'seo-magico' ),
						'internal_error'            => __( 'SEO Magic encountered a controlled internal error.', 'seo-magico' ),
					],
				],
			]
		);
		$localized = true;
	}

	return $handle;
}


add_action( 'admin_enqueue_scripts', 'smg_enqueue_main_ui_scripts' );

function smg_enqueue_main_ui_scripts( $hook ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen ) {
		return;
	}

	// Welcome has its own stylesheet and does not initialize AI/admin module scripts.
	if ( false !== strpos( $screen->id, '_page_smg-license' ) && ! function_exists( 'smg_render_license_page_html' ) ) {
		wp_enqueue_style( 'smg-welcome', SMG_PLUGIN_URL . 'assets/css/welcome.css', [], SMG_PLUGIN_VERSION );
		return;
	}
	if ( 'seo-magic_page_smg-welcome' === $screen->id || false !== strpos( $screen->id, '_page_smg-welcome' ) ) {
		wp_enqueue_style( 'smg-welcome', SMG_PLUGIN_URL . 'assets/css/welcome.css', [], SMG_PLUGIN_VERSION );
        wp_enqueue_style( 'smg-provider-settings', SMG_PLUGIN_URL . 'assets/css/provider-settings.css', [ 'smg-welcome' ], SMG_PLUGIN_VERSION );
		wp_enqueue_script( 'smg-welcome', SMG_PLUGIN_URL . 'assets/js/welcome.js', [], SMG_PLUGIN_VERSION, true );
		return;
	}

	$is_plugin_page       = ( strpos( $screen->id, 'seo-magico' ) !== false || strpos( $screen->id, 'smg-' ) !== false );
	$is_dashboard         = ( 'dashboard' === $screen->id );
	$is_post_editor       = in_array( $hook, [ 'post.php', 'post-new.php' ], true );
	$current_post_type    = $screen->post_type ?? '';
	$is_product_page      = ( 'product' === $current_post_type && $is_post_editor );
	$active_post_types    = function_exists( 'smg_get_active_post_types' ) ? (array) smg_get_active_post_types() : [ 'post', 'page' ];
	$is_assistant_editor  = ( $is_post_editor && ! $is_product_page && ! empty( $current_post_type ) && in_array( $current_post_type, $active_post_types, true ) );
	$is_plugins_list      = ( 'plugins' === $screen->id || 'plugins.php' === $hook );

	// --- Plugins list (deactivation feedback prompt) ---
	if ( $is_plugins_list ) {
		$df_js_rel  = 'assets/js/deactivation-feedback.js';
		$df_js_abs  = trailingslashit( SMG_PLUGIN_PATH ) . $df_js_rel;
		$df_css_rel = 'assets/css/deactivation-feedback.css';
		$df_css_abs = trailingslashit( SMG_PLUGIN_PATH ) . $df_css_rel;

		if ( file_exists( $df_css_abs ) ) {
			wp_enqueue_style( 'smg-deactivation-feedback', SMG_PLUGIN_URL . $df_css_rel, [], filemtime( $df_css_abs ) );
		}

		if ( file_exists( $df_js_abs ) ) {
			wp_enqueue_script( 'smg-deactivation-feedback', SMG_PLUGIN_URL . $df_js_rel, [ 'jquery' ], filemtime( $df_js_abs ), true );

			wp_localize_script(
				'smg-deactivation-feedback',
				'smgDeactivationFeedback',
				[
					'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
					'nonce'           => wp_create_nonce( 'smg_deactivation_feedback_nonce' ),
					'pluginBasename'  => plugin_basename( SMG_PLUGIN_PATH . 'seo-magico.php' ),
					'i18n'            => [
						'submit'       => __( 'Submit & Deactivate', 'seo-magico' ),
						'sending'      => __( 'Sending...', 'seo-magico' ),
						'selectReason' => __( 'Please select a reason.', 'seo-magico' ),
						'shareReason'  => __( 'Please share the reason.', 'seo-magico' ),
					],
				]
			);
		}

		add_action( 'admin_footer', 'smg_print_deactivation_feedback_modal_footer' );
	}

	// --- WooCommerce (pantalla de producto) ---
	if ( $is_product_page ) {

		// Añadir el contenedor de notificaciones
		add_action( 'admin_print_footer_scripts', 'smg_print_notification_container_footer' );

		// 1) CSS admin principal
		$css_file_path = SMG_PLUGIN_PATH . 'assets/css/admin-main.css';
		if ( file_exists( $css_file_path ) ) {
			wp_enqueue_style( 'smg-admin-main-css', SMG_PLUGIN_URL . 'assets/css/admin-main.css', [], filemtime( $css_file_path ) );
		}

		// 2) ui-helpers (para notificaciones)
		$helpers_path      = SMG_PLUGIN_PATH . 'assets/js/modules/ui-helpers.js';
		$ui_helpers_handle = 'smg-module-ui-helpers';
		if ( file_exists( $helpers_path ) ) {
			wp_enqueue_script( $ui_helpers_handle, SMG_PLUGIN_URL . 'assets/js/modules/ui-helpers.js', [ 'jquery' ], filemtime( $helpers_path ), true );
		}

		$ai_coordinator_handle = smg_enqueue_ai_operation_coordinator( [ 'jquery', $ui_helpers_handle ] );

		// 3) JS del módulo Woo (woo-inline-buttons.js)
		$inline_handle = 'smg-woo-inline-buttons';
		$inline_rel    = 'assets/js/woo-inline-buttons.js';
		$inline_abs    = trailingslashit( SMG_PLUGIN_PATH ) . $inline_rel;

		if ( file_exists( $inline_abs ) ) {
			wp_enqueue_script(
				$inline_handle,
				trailingslashit( SMG_PLUGIN_URL ) . $inline_rel,
				array_values( array_filter( [ 'jquery', $ui_helpers_handle, $ai_coordinator_handle ] ) ),
				filemtime( $inline_abs ),
				true
			);

			// Localizar para el script
			wp_localize_script(
				$inline_handle,
				'smgWooInline',
				[
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'smg_woo_nonce' ),
					'i18n'    => [
						'genTitle'  => __( 'AI Title', 'seo-magico' ),
						'genDesc'   => __( 'AI Long Description', 'seo-magico' ),
						'genShort'  => __( 'AI Short Description', 'seo-magico' ),
						'genTags'   => __( 'AI Tags', 'seo-magico' ),
						'applied'   => __( 'Applied', 'seo-magico' ),
						'noTitle'   => __( 'No title returned', 'seo-magico' ),
						'noTags'    => __( 'No tags were generated', 'seo-magico' ),
						'apiError'  => __( 'AI generation error', 'seo-magico' ),
						'ajaxError' => __( 'AJAX Communication Error', 'seo-magico' ),
					],
				]
			);
		}

		// Detenemos la ejecución aquí, la pág. de producto no necesita más.
		return;
	}

	// ---
	// El resto del código solo se ejecuta si NO es una página de producto
	// ---

	if ( ! $is_plugin_page && ! $is_dashboard && ! $is_assistant_editor ) {
		return;
	}

	$css_file_path = SMG_PLUGIN_PATH . 'assets/css/admin-main.css';
	if ( file_exists( $css_file_path ) ) {
		$css_version = filemtime( $css_file_path );
		wp_enqueue_style( 'smg-admin-main-css', SMG_PLUGIN_URL . 'assets/css/admin-main.css', [], $css_version );
        wp_enqueue_style( 'smg-provider-settings', SMG_PLUGIN_URL . 'assets/css/provider-settings.css', [ 'smg-admin-main-css' ], SMG_PLUGIN_VERSION );
	}

	$woo_inline_css = SMG_PLUGIN_PATH . 'assets/css/smg-woo-inline.css';
	if ( file_exists( $woo_inline_css ) ) {
		wp_enqueue_style(
			'smg-woo-inline',
			SMG_PLUGIN_URL . 'assets/css/smg-woo-inline.css',
			[ 'smg-admin-main-css' ],
			filemtime( $woo_inline_css )
		);
	}

	if ( $is_assistant_editor ) {
		add_action( 'admin_print_footer_scripts', 'smg_print_notification_container_footer' );
	}

	// Los widgets del dashboard solo necesitan el CSS
	if ( $is_dashboard ) {
		return;
	}

	// De aquí en adelante, solo en páginas del plugin
	if ( $is_plugin_page ) {
		wp_enqueue_media();
		wp_enqueue_script( 'jquery-ui-sortable' );
	}

	// --- Cargar módulos JS ---
	$js_modules_path = SMG_PLUGIN_PATH . 'assets/js/modules/';

	$modules = [
		'ui-helpers',
		'media-bulk-recovery',
		'request-queue',
		'modal',
		'posts-table',
		'media-table',
		'dashboard-settings',
		'assistant',
		'auto-linking',
		'backlink-audit',
	];

	$base_dependencies = [ 'jquery' ];
	if ( $is_plugin_page ) {
		$base_dependencies[] = 'jquery-ui-sortable';
	}

	$ui_helpers_handle = 'smg-module-ui-helpers';
	if ( ! wp_script_is( $ui_helpers_handle, 'enqueued' ) ) {
		$ui_helpers_path = $js_modules_path . 'ui-helpers.js';
		if ( file_exists( $ui_helpers_path ) ) {
			$version = filemtime( $ui_helpers_path );
			wp_enqueue_script( $ui_helpers_handle, SMG_PLUGIN_URL . 'assets/js/modules/ui-helpers.js', $base_dependencies, $version, true );
		}
	}

	$ai_coordinator_handle = smg_enqueue_ai_operation_coordinator( [ 'jquery', $ui_helpers_handle ] );
	$all_module_handles    = array_values( array_filter( [ $ui_helpers_handle, $ai_coordinator_handle ] ) );

	if ( $is_plugin_page ) {
		foreach ( $modules as $handle_name ) {
			if ( 'ui-helpers' === $handle_name ) {
				continue;
			}

			$file_path = $js_modules_path . $handle_name . '.js';
			if ( file_exists( $file_path ) ) {
				$version       = SMG_PLUGIN_VERSION . '-' . filemtime( $file_path );
				$script_handle = 'smg-module-' . $handle_name;
				$current_deps  = array_values( array_filter( [ $ui_helpers_handle, $ai_coordinator_handle ] ) );
				if ( 'request-queue' === $handle_name ) {
					$current_deps[] = 'smg-module-media-bulk-recovery';
				}

				if ( ( 'assistant' === $handle_name || 'seo-analyzer' === $handle_name ) && 'seo-magico_page_smg-assistant' === $screen->id ) {
					$current_deps[] = 'jquery-ui-autocomplete';
				}

				wp_enqueue_script( $script_handle, SMG_PLUGIN_URL . 'assets/js/modules/' . $handle_name . '.js', $current_deps, $version, true );
				$all_module_handles[] = $script_handle;
			}
		}

		$main_js_path = SMG_PLUGIN_PATH . 'assets/js/admin-main.js';
		if ( file_exists( $main_js_path ) ) {
			$version = SMG_PLUGIN_VERSION . '-' . filemtime( $main_js_path );
			wp_enqueue_script( 'smg-main-init', SMG_PLUGIN_URL . 'assets/js/admin-main.js', $all_module_handles, $version, true );
		}
	}

	if ( $is_assistant_editor || 'seo-magico_page_smg-assistant' === $screen->id ) {
		$linking_rel = 'assets/js/assistant-linking.js';
		$linking_abs = trailingslashit( SMG_PLUGIN_PATH ) . $linking_rel;

		if ( file_exists( $linking_abs ) ) {
			wp_enqueue_script(
				'smg-assistant-linking',
				trailingslashit( SMG_PLUGIN_URL ) . $linking_rel,
				array_values( array_filter( [ 'jquery', $ui_helpers_handle, $ai_coordinator_handle ] ) ),
				filemtime( $linking_abs ),
				true
			);
		}
	}

	$options    = get_option( 'smg_settings', [] );
	$needs_scan = ( 'true' === get_option( 'smg_needs_initial_scan' ) );
	$post_types = get_post_types( [ 'public' => true ], 'objects' );

	$post_type_options = [];
	foreach ( $post_types as $pt ) {
		if ( 'attachment' !== $pt->name ) {
			$post_type_options[] = [
				'value' => $pt->name,
				'label' => $pt->labels->singular_name,
			];
		}
	}

	$category_options = array_map(
		function ( $term ) {
			return [
				'value' => $term->term_id,
				'label' => $term->name,
			];
		},
		get_terms(
			[
				'taxonomy'   => 'category',
				'hide_empty' => false,
			]
		)
	);

	$tag_options = array_map(
		function ( $term ) {
			return [
				'value' => $term->term_id,
				'label' => $term->name,
			];
		},
		get_terms(
			[
				'taxonomy'   => 'post_tag',
				'hide_empty' => false,
			]
		)
	);

	$load_post_id = 0;
	// FIX: Sanitización de $_GET['load_post_id']
	if ( 'seo-magico_page_smg-assistant' === $screen->id && isset( $_GET['load_post_id'] ) ) {
		$load_post_id = intval( wp_unslash( $_GET['load_post_id'] ) );
	}

	$language = function_exists( 'smg_get_default_generation_language_code' ) ? smg_get_default_generation_language_code( $options ) : ( $options['language'] ?? 'en' );
	/*
	 * Post editors receive only the dedicated Link Assistant nonce. The
	 * general smg_main_nonce is created exclusively on manage_options pages.
	 */
	$nonce_action = $is_assistant_editor ? 'smg_link_assistant_nonce' : 'smg_main_nonce';

	// =================================================================
	// LÓGICA DEL ICONO (LUGAR CORRECTO)
	// =================================================================
	$icon_white_path = SMG_PLUGIN_PATH . 'assets/images/icon-white.svg';
	$icon_white_svg  = ''; // Default vacío
	if ( file_exists( $icon_white_path ) ) {
		$icon_svg_content = file_get_contents( $icon_white_path );
		// Añadimos estilo para que tenga el tamaño correcto y tome el color (blanco) del botón
		$icon_white_svg = str_replace( '<svg', '<svg style="width:18px; height:18px; vertical-align:middle; fill:currentColor;"', $icon_svg_content );
	}
	// =================================================================

	$ajax_data = [
		'ajax_url'           => admin_url( 'admin-ajax.php' ),
		'nonce'              => wp_create_nonce( $nonce_action ),
		'nonce_scope'        => $is_assistant_editor ? 'editor' : 'admin',
		'site_url'           => home_url(),
		'settings_url'       => admin_url( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ? 'admin.php?page=smg-settings&smg_ai_setup=openrouter' : 'admin.php?page=smg-settings#smg_action_model_image' ),
		'assistant_settings_url' => current_user_can( 'manage_options' ) ? admin_url( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ? 'admin.php?page=smg-settings#smg-or-assistant' : 'admin.php?page=smg-settings#smg_action_model_content_assistant' ) : '',
		'metadata_settings_url' => admin_url( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ? 'admin.php?page=smg-settings#smg-or-default' : 'admin.php?page=smg-settings#smg_action_model_meta' ),
		'current_user_id'    => (int) get_current_user_id(),
		'stopwords'          => smg_get_stopwords_for_language( $language ),
		'wand_icon_svg'      => $icon_white_svg,
		'rpm_limits'         => array_combine(
			array_keys( function_exists( 'smg_get_available_gemini_models' ) ? smg_get_available_gemini_models() : [ 'gemini-3.8-flash' => 'Gemini 3.8 Flash' ] ),
			array_map( 'smg_get_gemini_rpm_limit', array_keys( function_exists( 'smg_get_available_gemini_models' ) ? smg_get_available_gemini_models() : [ 'gemini-3.8-flash' => 'Gemini 3.8 Flash' ] ) )
		),
		'ai_model_groups'    => smg_gemini_model_groups(),
		'ai_models'          => function_exists( 'smg_get_available_gemini_models' ) ? smg_get_available_gemini_models() : [ 'gemini-3.8-flash' => 'Gemini 3.8 Flash' ],
		'current_model'      => function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'meta' ) : ( $options['model_selection'] ?? 'gemini-3.8-flash' ),
		'gemini_ready'       => smg_active_ai_ready(),
		'ai_provider'        => SMG_VNext_Client::openrouter_selected() ? 'openrouter' : 'gemini',
		'current_models'     => [
			'default'           => function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'meta' ) : ( $options['model_selection'] ?? 'gemini-3.8-flash' ),
			'meta'              => function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'meta' ) : ( $options['model_selection'] ?? 'gemini-3.8-flash' ),
			'image'             => function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'image' ) : ( $options['model_selection'] ?? 'gemini-3.8-flash' ),
			'content_assistant' => function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'content_assistant' ) : ( $options['model_selection'] ?? 'gemini-3.8-flash' ),
			'faq'               => function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'faq' ) : ( $options['model_selection'] ?? 'gemini-3.8-flash' ),
			'schema'            => function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'schema' ) : ( $options['model_selection'] ?? 'gemini-3.8-flash' ),
			'interlinking'      => function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'interlinking' ) : ( $options['model_selection'] ?? 'gemini-3.8-flash' ),
		],
		'needs_initial_scan' => $needs_scan,
		'is_pro'             => smg_is_pro_version_active(),
		'is_gsc_connected'   => class_exists( 'SMG_Google_Auth_Handler' ) && SMG_Google_Auth_Handler::smg_is_connected(),
		'load_post_id'       => $load_post_id,
		'optimize_diagnostics' => false,
		'can_optimize_diagnostics' => current_user_can( 'manage_options' ) && isset( $_GET['smg_qa'] ) && is_string( $_GET['smg_qa'] ) && '1' === wp_unslash( $_GET['smg_qa'] ),
		'assistant_async_optimize_enabled' => function_exists( 'smg_assistant_async_optimize_enabled' ) && smg_assistant_async_optimize_enabled(),
		'granular_options'   => [
			'post_type'   => $post_type_options,
			'category'    => $category_options,
			'post_tag'    => $tag_options,
			'saved_rules' => $options['granular_models'] ?? [],
		],
		'icon_urls'          => [
			'sun'          => SMG_PLUGIN_URL . 'assets/images/sun.svg',
			'moon'         => SMG_PLUGIN_URL . 'assets/images/moon.svg',
			'logo_fuchsia' => SMG_PLUGIN_URL . 'assets/images/logo.svg',
			'icon_white'   => SMG_PLUGIN_URL . 'assets/images/icon-white.svg',
		],
		'i18n'               => [
			'error'                        => __( 'Error', 'seo-magico' ),
			'cancel'                       => __( 'Cancel', 'seo-magico' ),
			'communicationError'           => __( 'Communication error.', 'seo-magico' ),
			'optimizeSimilarityNotice'   => __( 'We could not produce a sufficiently different version. Your original content is unchanged.', 'seo-magico' ),
			'optimizeTechnicalDetails'   => __( 'Technical details', 'seo-magico' ),
			'optimizeRejectedPreview'    => __( 'View rejected draft (read-only)', 'seo-magico' ),
			'optimizeNotSaved'           => __( 'This draft was not saved or published.', 'seo-magico' ),
			'optimizeBusyNotice'        => __( 'An optimization is still in progress. Please wait a moment before trying again.', 'seo-magico' ),
			'optimizeServiceNotice'     => __( 'We could not prepare a new version right now. Your original content is safe. Please try again shortly.', 'seo-magico' ),
			'optimizeRetryNotice'       => __( 'This optimization could not be completed. Your original content was not changed. Please try again.', 'seo-magico' ),
			'optimizeFactualNotice'     => __( 'The generated factual brief could not be verified. Your original content was not changed.', 'seo-magico' ),
			'loading'                      => __( 'Loading...', 'seo-magico' ),
			'saving'                       => __( 'Saving...', 'seo-magico' ),
			'saveChanges'                  => __( 'Save Changes', 'seo-magico' ),
			'processCompleted'             => __( 'Process completed!', 'seo-magico' ),
			'generating'                   => __( 'Generating...', 'seo-magico' ),
			'needsContent'                 => __( 'Needs content', 'seo-magico' ),
			'needsMoreContent'             => __( 'SEO Magic needs more content before generating metadata. Add content, a description, or related published items, then try again.', 'seo-magico' ),
			'onHold'                       => __( 'On Hold...', 'seo-magico' ),
			'selectFailedRows' => __( 'Select failed items on this page', 'seo-magico' ),
			'rowInvalidResponse' => __( 'The AI response did not meet the required format. Try another model.', 'seo-magico' ),
			'rowIncomplete' => __( 'The AI response was incomplete. Try another model.', 'seo-magico' ),
			'rowModelUnavailable' => __( 'The model is unavailable or incompatible. Choose another model.', 'seo-magico' ),
			'rowUnavailable' => __( 'The AI provider is temporarily unavailable. Try again or choose another model.', 'seo-magico' ),
			'rowRateLimit' => __( 'The provider temporarily limited requests. Try again later or change model.', 'seo-magico' ),
			'rowQuota' => __( 'Daily quota exhausted. Choose another model or provider with available quota.', 'seo-magico' ),
			'rowTimeout' => __( 'The request timed out. Check the saved result before trying again.', 'seo-magico' ),
			'rowCredits' => __( 'The provider credit limit was reached. Check your account or choose another model.', 'seo-magico' ),
			'processingOf'                 => __( 'Processing {current} of {total}...', 'seo-magico' ),
			'communicationErrorGenerating' => __( 'Communication error while generating.', 'seo-magico' ),
			'invalidItemSkipped'           => __( 'An invalid item in the queue was skipped.', 'seo-magico' ),
			'rateLimitReached'             => __( 'Request limit reached. Pausing for 65 seconds...', 'seo-magico' ),
			'gatewayTimeout' => __( 'The web server timed out (HTTP 504). Check whether the result was saved before trying again.', 'seo-magico' ),
			'retryAfterSeconds' => __( 'Wait at least {seconds} seconds before trying again.', 'seo-magico' ),
			'metadataBatchTotals' => __( 'Items: {completed} optimized, {failed} failed, {skipped} not processed, {uncertain} unconfirmed, of {total}.', 'seo-magico' ),
			'metadataBatchCooling' => __( 'Waiting before processing the next item.', 'seo-magico' ),
			'mediaBatchTotals' => __( 'Images: {completed} optimized, {failed} failed, {skipped} not processed, {uncertain} unconfirmed, {pending} pending, of {total}.', 'seo-magico' ),
			'mediaBatchRunning' => __( 'Processing images sequentially.', 'seo-magico' ),
			'mediaBatchInterrupted' => __( 'An unfinished batch was found. Cancel it before starting a new selection.', 'seo-magico' ),
			'mediaBatchCooling' => __( 'Waiting before processing the next image.', 'seo-magico' ),
			'mediaBatchQuota' => ( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ? __( 'OpenRouter daily free quota is exhausted. Wait for the reset or choose another AI provider in Settings.', 'seo-magico' ) : __( 'The selected Gemini model has exhausted its quota. The batch ended automatically. Choose a model with available quota in Settings before starting a new batch.', 'seo-magico' ) ),
			'mediaBatchConfig' => __( 'The batch ended because a configuration or permission error prevents further processing. Review Settings before starting again.', 'seo-magico' ),
			'mediaBatchCancelled' => __( 'Batch cancelled. Confirm any unconfirmed image before trying again.', 'seo-magico' ),
			'mediaBatchSettings' => __( 'Open Settings', 'seo-magico' ),
			'assistantChangeModel' => __( 'Change AI model', 'seo-magico' ),
			'mediaBatchNotProcessed' => __( 'Not processed', 'seo-magico' ),
			'mediaBatchUnconfirmedLabel' => __( 'Unconfirmed', 'seo-magico' ),
			'mediaBatchSkippedCancel' => __( 'Not processed because the batch was cancelled.', 'seo-magico' ),
			'mediaBatchGenericError' => __( 'The image could not be processed.', 'seo-magico' ),
			'mediaBatchUnconfirmed' => __( 'WordPress could not confirm the saved result. Review the image before retrying.', 'seo-magico' ),
			'mediaBatchQuotaReason' => ( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ? __( 'OpenRouter daily free quota is exhausted.', 'seo-magico' ) : __( 'The selected Gemini model has exhausted its quota.', 'seo-magico' ) ),
			'mediaBatchUnavailable' => ( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ? __( 'OpenRouter is temporarily unavailable. This image was skipped.', 'seo-magico' ) : __( 'Gemini is temporarily unavailable. This image was skipped.', 'seo-magico' ) ),
			'mediaBatchTruncated' => ( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ? __( 'The AI response was incomplete. This image was skipped.', 'seo-magico' ) : __( 'Gemini returned an incomplete response. This image was skipped.', 'seo-magico' ) ),
			'mediaBatchRateLimited' => ( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ? __( 'OpenRouter rate-limited this image request.', 'seo-magico' ) : __( 'Gemini rate-limited this image request.', 'seo-magico' ) ),
			'mediaBatchChanged' => __( 'This image changed during processing. Its manual edits were kept.', 'seo-magico' ),
			'elementorTextNotice' => __( 'Only supported static Elementor text is shown here. Widgets, links and design stay unchanged.', 'seo-magico' ),
			'elementorNoText' => __( 'This Elementor page has no supported static text to optimize. You can still edit its SEO metadata.', 'seo-magico' ),
			'mediaGenerate' => __( 'Generate SEO with AI', 'seo-magico' ),
			'mediaEdit' => __( 'Edit Manually', 'seo-magico' ),
			'mediaBulkCancelNotice' => __( 'Batch cancelled. Saved image metadata is unchanged. Check the last image before retrying.', 'seo-magico' ),
			'mediaBulkOtherTab' => __( 'Another tab is processing this batch. Cancel it from that tab.', 'seo-magico' ),
			'mediaBulkCancelling' => __( 'Cancelling…', 'seo-magico' ),
			'mediaBulkSummary'             => __( 'Images: {completed} complete, {pending} pending, {failed} failed, out of {total}.', 'seo-magico' ),
			'mediaBulkPause'               => __( 'Pause after current image', 'seo-magico' ),
			'mediaBulkResume'              => __( 'Resume processing', 'seo-magico' ),
			'mediaBulkRetryFailed'         => __( 'Retry failed images', 'seo-magico' ),
			'mediaBulkClearProgress'       => __( 'Clear saved progress', 'seo-magico' ),
			'mediaBulkExisting'            => __( 'An unfinished image batch already exists. Resume it or clear its saved progress before starting another.', 'seo-magico' ),
			'mediaBulkPaused'              => __( 'The image batch is paused. Completed images are saved; remaining progress is preserved.', 'seo-magico' ),
			'mediaBulkWaiting'             => __( 'The provider asked us to wait before continuing. Your image batch is saved and will resume when the wait ends.', 'seo-magico' ),
			'mediaBulkRateLimit'           => __( 'The provider rate-limited this request. The batch is paused; after the wait, resume it manually to continue.', 'seo-magico' ),
			'mediaBulkDailyQuota'          => __( 'The provider daily quota appears exhausted. Processing is paused; try again after the quota resets.', 'seo-magico' ),
			'mediaBulkBusy'                => __( 'Another SEO Magic task is active in this browser or site. This batch is paused and preserved; resume it after the other task finishes.', 'seo-magico' ),
			'mediaBulkConfigError'         => __( 'A configuration or permission error stopped this batch. Correct it, then resume the remaining images.', 'seo-magico' ),
			'mediaBulkInterrupted'         => __( 'The previous browser session ended. Completed images are saved; resume to continue the remaining images.', 'seo-magico' ),
			'mediaBulkComplete'            => __( 'Image processing finished.', 'seo-magico' ),
			'mediaBulkClearConfirm'        => __( 'Clear this saved image-batch progress? Already saved image metadata will remain unchanged.', 'seo-magico' ),
			'mediaBulkStorageWarning'      => __( 'Browser storage is unavailable. This batch can run, but its progress may not survive closing this tab.', 'seo-magico' ),
			'resumingProcess'              => __( 'Resuming automatic process...', 'seo-magico' ),
			'bulkProcessCancelled'         => __( 'Bulk process cancelled by user.', 'seo-magico' ),
			'selectBulkAction'             => __( 'Please select a bulk action.', 'seo-magico' ),
			'selectOneItem'                => __( 'Please select at least one item.', 'seo-magico' ),
			'loadingImages'                => __( 'Loading images...', 'seo-magico' ),
			'noImagesFound'                => __( 'No images found.', 'seo-magico' ),
			'errorLoadingImages'           => __( 'Error loading images.', 'seo-magico' ),
			'loadingContent'               => __( 'Loading content...', 'seo-magico' ),
			'noContentFound'               => __( 'No content of this type found.', 'seo-magico' ),
			'errorLoadingContent'          => __( 'Error loading content.', 'seo-magico' ),
			'analyze'                      => __( 'Analyze Links', 'seo-magico' ),
			'analyzingLinks'               => __( 'Analyzing...', 'seo-magico' ),
			'loadingData'                  => __( 'Loading data...', 'seo-magico' ),
			'errorLoadingMetadata'         => __( 'Error loading metadata: {message}', 'seo-magico' ),
			'dataSavedSuccess'             => __( 'Data saved successfully.', 'seo-magico' ),
			'errorSavingData'              => __( 'Error saving data: {message}', 'seo-magico' ),
			'errorGenerating'              => __( 'Error generating: {message}', 'seo-magico' ),
			'unknownError'                 => __( 'Unknown error', 'seo-magico' ),
			'editing'                      => __( 'Editing: {title}', 'seo-magico' ),
			'editingImage'                 => __( 'Editing Image: {title}', 'seo-magico' ),
			'generateAll'                  => __( 'Generate All with AI', 'seo-magico' ),
			'regenerateAll'                => __( 'Regenerate All with AI', 'seo-magico' ),
			'regenerate'                   => __( 'Regenerate', 'seo-magico' ),
			'sameSuggestion'               => __( 'The AI returned the same suggestion. You can try again or edit the fields manually.', 'seo-magico' ),
			'processCompletedSuccess'      => __( 'Process completed successfully!', 'seo-magico' ),
			'scoresRecalculated'           => __( 'All scores have been recalculated.', 'seo-magico' ),
			'errorDuringRecalc'            => __( 'An error occurred during recalculation.', 'seo-magico' ),
			'processStopped'               => __( 'Communication error. The process has stopped.', 'seo-magico' ),
			'analysisBegun'                => __( 'Analysis has begun.', 'seo-magico' ),
			'errorStartingRecalc'          => __( 'Error starting the recalculation process.', 'seo-magico' ),
			'errorStartingComm'            => __( 'Error communicating when starting the process.', 'seo-magico' ),
			'testing'                      => __( 'Testing...', 'seo-magico' ),
			'connectionError'              => __( 'Connection Error:', 'seo-magico' ),
			'apiKeyRequired'               => __( 'Paste a Gemini API key before testing access.', 'seo-magico' ),
			'apiKeyRejectedHint'            => __( 'Check that the complete key was copied and that its Google project can access the Gemini API.', 'seo-magico' ),
			'apiRateLimitHint'              => __( 'Check the current usage limits for this Google project in AI Studio. Limits and access can vary.', 'seo-magico' ),
			'apiConnectionHint'             => __( 'This may be temporary. Try again later and check whether your WordPress host allows outbound HTTPS connections.', 'seo-magico' ),
			'apiPermissionHint'             => __( 'Use an administrator account with permission to manage SEO Magic settings.', 'seo-magico' ),
			'apiTestGenericHint'            => __( 'Check the key and Google project, then review the error above before trying again.', 'seo-magico' ),
			'apiTestSuccessNextStep'        => __( 'If this is a new key, save it to store it and enable AI tasks.', 'seo-magico' ),
			'responseTime'                  => __( 'Response time', 'seo-magico' ),
			'geminiRequiredForGeneration'   => ( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ? __( 'OpenRouter generation is not enabled on this installation.', 'seo-magico' ) : __( 'Connect and validate a Gemini API key in SEO Magic Settings to use AI generation. Manual editing and saving remain available.', 'seo-magico' ) ),
			'processingContent'            => __( 'Processing content... ({processed} of {total})', 'seo-magico' ),
			'processingArchives'           => __( 'Processing taxonomies and archives... ({processed} of {total})', 'seo-magico' ),
			'processingImages'             => __( 'Processing images... ({processed} of {total})', 'seo-magico' ),
			'loadForEditing'               => __( 'Load for Editing', 'seo-magico' ),
			'word'                         => __( 'word', 'seo-magico' ),
			'words'                        => __( 'words', 'seo-magico' ),
			'updatePostContinue'           => __( 'Update Post & Continue', 'seo-magico' ),
			'saveDraftContinue'            => __( 'Save as Draft & Continue', 'seo-magico' ),
			'imageFeedbackGood'            => __( '✅ Excellent quality: The image is over 1200px wide.', 'seo-magico' ),
			'imageFeedbackWarn'            => __( '⚠️ Recommendation: For high quality, use images at least 1200px wide. This one is {width}px.', 'seo-magico' ),
			'noPostsFound'                 => __( 'No posts found.', 'seo-magico' ),
			'editManually'                 => __( 'Edit manually', 'seo-magico' ),
			'generateWithAI'               => __( 'Generate with AI', 'seo-magico' ),
			'icon'                         => __( 'Icon', 'seo-magico' ),
			'reviewOptimizationsTitle'     => __( 'Review Optimizations', 'seo-magico' ),
			'reviewOptimizationsDesc'      => __( 'You can edit if necessary, and then create the draft.', 'seo-magico' ),
			'postTitle'                    => __( 'Title' ),
			'seoTitle'                     => __( 'SEO Title', 'seo-magico' ),
			'friendlyURL'                  => __( 'URL Slug', 'seo-magico' ),
			'metaDescription'              => __( 'Meta Description', 'seo-magico' ),
			'socialTitle'                  => __( 'Social Media Title', 'seo-magico' ),
			'socialDescription'            => __( 'Social Media Description', 'seo-magico' ),
			'altText'                      => __( 'Alt Text', 'seo-magico' ),
			'suggestedTags'                => __( 'Suggested Tags', 'seo-magico' ),
			'faqGeneratorTitle'            => __( 'FAQ Schema Generator', 'seo-magico' ),
			'faqGeneratorButton'           => __( 'Generate FAQs', 'seo-magico' ),
			'backToEdit'                   => __( '← Back to Edit', 'seo-magico' ),
			'saveAsDraft'                  => __( 'Save as New Draft', 'seo-magico' ),
			'creatingDraft'                => __( 'Creating draft...', 'seo-magico' ),
			'publishPost'                  => __( 'Publish Post', 'seo-magico' ),
			'publishingPost'               => __( 'Publishing post...', 'seo-magico' ),
			'postPublished'                => __( 'Post published! Redirecting...', 'seo-magico' ),
			'updatePost'                   => __( 'Update Post', 'seo-magico' ),
			'updatingPost'                 => __( 'Updating post...', 'seo-magico' ),
			'postUpdated'                  => __( 'Post updated! Redirecting...', 'seo-magico' ),
			'insert'                       => __( 'Insert', 'seo-magico' ),
			'inserting'                    => __( 'Inserting...', 'seo-magico' ),
			'inserted'                     => __( 'Inserted', 'seo-magico' ),
			'retry'                        => __( 'Retry', 'seo-magico' ),
			'linkPhrase'                   => __( 'Link phrase:', 'seo-magico' ),
			'suggestions'                  => __( 'Suggestions', 'seo-magico' ),
			'noLinkOpportunities'          => __( 'No suggestions found.', 'seo-magico' ),
			'customUrlPlaceholder'         => __( 'Paste a custom URL (https://...)', 'seo-magico' ),
			'linkSuccess'                  => __( 'Link inserted!', 'seo-magico' ),
			'linkError'                    => __( 'Could not insert link. Phrase not found or already linked.', 'seo-magico' ),
			'analyzing'                    => __( '✨ Analyzing and optimizing...', 'seo-magico' ),
			'draftCreated'                 => __( 'Draft created! Redirecting...', 'seo-magico' ),
			'errorCreatingDraft'           => __( 'Error creating draft: {message}', 'seo-magico' ),
			'generatingFAQs'               => __( 'Generating questions and answers...', 'seo-magico' ),
			'suggestedFAQs'                => __( 'Suggested Questions and Answers:', 'seo-magico' ),
			'jsonLDCode'                   => __( 'Schema JSON-LD Code:', 'seo-magico' ),
			'copySchema'                   => __( 'Copy Schema Code', 'seo-magico' ),
			'schemaCopied'                 => __( 'Code copied to clipboard!', 'seo-magico' ),
			'errorGeneratingFAQ'           => __( 'Error generating FAQs: {message}', 'seo-magico' ),
			'regenerateWithAI'             => __( 'Regenerate with AI', 'seo-magico' ),
			'createImage'                  => __( 'Create Image', 'seo-magico' ),
			'idea1'                        => __( 'Idea 1', 'seo-magico' ),
			'idea2'                        => __( 'Idea 2', 'seo-magico' ),
			'idea3'                        => __( 'Idea 3', 'seo-magico' ),
			'imageSubjectLabel'            => __( 'What should be the subject of the image?', 'seo-magico' ),
			'imageStyleLabel'              => __( 'Choose an artistic style', 'seo-magico' ),
			'stylePhotorealistic'          => __( 'Photorealistic', 'seo-magico' ),
			'styleAnime'                   => __( 'Anime / Manga', 'seo-magico' ),
			'styleWatercolor'              => __( 'Watercolor', 'seo-magico' ),
			'styleDigitalArt'              => __( 'Digital Art', 'seo-magico' ),
			'style3DRender'                => __( '3D Render', 'seo-magico' ),
			'styleVintage'                 => __( 'Vintage Illustration', 'seo-magico' ),
			'generatingIdeas'              => __( 'Generating ideas...', 'seo-magico' ),
			'createPromptIdeas'            => __( 'Generate Prompt Ideas', 'seo-magico' ),
			'generateFinalImage'           => __( 'Generate Final Image', 'seo-magico' ),
			'close'                        => __( 'Close', 'seo-magico' ),
			'insertImage'                  => __( 'Insert Image', 'seo-magico' ),
			'imageInserted'                => __( 'Image inserted into the editor.', 'seo-magico' ),
			'errorInsertingImage'          => __( 'Error inserting image.', 'seo-magico' ),
			'loadingStats'                 => __( 'Loading statistics...', 'seo-magico' ),
			'noStatsAvailable'             => __( 'No statistics available yet.', 'seo-magico' ),
			'loadingActivity'              => __( 'Loading activity...', 'seo-magico' ),
			'noActivityFound'              => __( 'No recent activity found.', 'seo-magico' ),
			'loadingErrors'                => __( 'Loading errors...', 'seo-magico' ),
			'noErrorsFound'                => __( 'No recent errors found.', 'seo-magico' ),
			'loadingAudit'                 => __( 'Running audit...', 'seo-magico' ),
			'auditCompleted'               => __( 'Audit completed.', 'seo-magico' ),
			'errorRunningAudit'            => __( 'Error running audit.', 'seo-magico' ),
			'loadingBacklinks'             => __( 'Loading backlinks...', 'seo-magico' ),
			'noBacklinksFound'             => __( 'No backlinks found.', 'seo-magico' ),
			'errorLoadingBacklinks'        => __( 'Error loading backlinks.', 'seo-magico' ),
			'connectGoogle'                => __( 'Connect to Google', 'seo-magico' ),
			'disconnectGoogle'             => __( 'Disconnect Google', 'seo-magico' ),
			'connected'                    => __( 'Connected', 'seo-magico' ),
			'disconnected'                 => __( 'Disconnected', 'seo-magico' ),
			'confirmDisconnect'            => __( 'Are you sure you want to disconnect Google Search Console?', 'seo-magico' ),
			'removeRule'                   => __( 'Remove rule', 'seo-magico' ),
			'noRulesDefined'               => __( 'No rules defined.', 'seo-magico' ),
			'contentType'                  => __( 'Content Type', 'seo-magico' ),
			'category'                     => __( 'Category', 'seo-magico' ),
			'tag'                          => __( 'Tag', 'seo-magico' ),
			'model'                        => __( 'AI Model', 'seo-magico' ),
			'gemini38Flash'                => __( 'Gemini 3.8 Flash (Recommended)', 'seo-magico' ),
			'gemini35FlashLite'            => __( 'Gemini 3.5 Flash-Lite (High-volume)', 'seo-magico' ),
			'selectValue'                  => __( 'Select a value...', 'seo-magico' ),
			'addRule'                      => __( 'Add Rule', 'seo-magico' ),
			'loadingRuleValues'            => __( 'Loading values...', 'seo-magico' ),
			'noValuesFound'                => __( 'No values found.', 'seo-magico' ),
			'errorLoadingRuleValues'       => __( 'Error loading rule values.', 'seo-magico' ),

			// Assistant extras
			'addFaqsToPost'               => __( 'Add FAQs to Post', 'seo-magico' ),
			'faqTitle'                    => __( 'Frequently Asked Questions', 'seo-magico' ),
			'faqsAdded'                   => __( 'FAQs Added', 'seo-magico' ),
			'faqsAddedToContent'          => __( 'FAQs added to the content.', 'seo-magico' ),
			'noFaqDataToAdd'              => __( 'No FAQ data available to add.', 'seo-magico' ),
			'fieldRequired'               => __( 'This field is required.', 'seo-magico' ),
			'titleRequired'               => __( 'Title cannot be empty.', 'seo-magico' ),
			'contentRequired'             => __( 'Content cannot be empty.', 'seo-magico' ),
			'keywordSuggested'            => __( 'Keyword suggested successfully.', 'seo-magico' ),
			'keywordSuggestionInfo'       => __( 'Add more content before requesting a keyword suggestion.', 'seo-magico' ),
			'previewDesktop'              => __( 'Desktop Preview', 'seo-magico' ),
			'previewMobile'               => __( 'Mobile Preview', 'seo-magico' ),
			'wordCountSuccess'            => __( 'Word count updated successfully.', 'seo-magico' ),
		],
	];

	wp_localize_script( 'smg-module-ui-helpers', 'smg_main_ajax', $ajax_data );

	/*
	 * Content Assistant safety bridge. The Assistant depends on smg_main_ajax for
	 * all AJAX actions. Localize the same payload on the Assistant handle as well
	 * so the object is guaranteed to be emitted immediately before assistant.js,
	 * even if another admin optimization changes how the shared ui-helpers handle
	 * is printed. This is intentionally limited to the Assistant handle and does
	 * not alter the payload or permissions.
	 */
	if ( wp_script_is( 'smg-module-assistant', 'enqueued' ) ) {
		$assistant_ajax_json = wp_json_encode(
			$ajax_data,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);

		if ( is_string( $assistant_ajax_json ) && '' !== $assistant_ajax_json ) {
			wp_add_inline_script(
				'smg-module-assistant',
				'window.smg_main_ajax = ' . $assistant_ajax_json . ';',
				'before'
			);
		}
	}

	if ( wp_script_is( 'smg-assistant-linking', 'enqueued' ) ) {
		wp_localize_script(
			'smg-assistant-linking',
			'smg_link_assistant',
			[
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'smg_link_assistant_nonce' ),
				'i18n'     => [
					'error'               => __( 'Error', 'seo-magico' ),
					'communicationError'  => __( 'Communication error.', 'seo-magico' ),
					'errorLoadingContent' => __( 'Error loading content.', 'seo-magico' ),
					'editorNotFound'      => __( 'Editor not found.', 'seo-magico' ),
					'analyze'             => __( 'Analyze Links', 'seo-magico' ),
					'analyzingLinks'      => __( 'Analyzing...', 'seo-magico' ),
					'insert'              => __( 'Insert', 'seo-magico' ),
					'inserting'           => __( 'Inserting...', 'seo-magico' ),
					'inserted'            => __( 'Inserted', 'seo-magico' ),
					'retry'               => __( 'Retry', 'seo-magico' ),
					'linkPhrase'          => __( 'Link phrase:', 'seo-magico' ),
					'suggestions'         => __( 'Suggestions', 'seo-magico' ),
					'noLinkOpportunities' => __( 'No suggestions found.', 'seo-magico' ),
					'linkSuccess'         => __( 'Link inserted!', 'seo-magico' ),
					'linkError'           => __( 'Could not insert link. Phrase not found or already linked.', 'seo-magico' ),
					'customUrlPlaceholder'=> __( 'Paste a custom URL (https://...)', 'seo-magico' ),
				],
			]
		);
	}

	if ( $is_assistant_editor || 'seo-magico_page_smg-assistant' === $screen->id ) {
		$fallback_handle = wp_script_is( 'smg-assistant-linking', 'enqueued' ) ? 'smg-assistant-linking' : 'smg-module-ui-helpers';
		$fallback_js     = <<<'JS'
(function(window, $) {
    'use strict';

    if (!window || !$) {
        return;
    }

    function getI18n() {
        var mainAjax = window.smg_main_ajax || {};
        var linkAssistant = window.smg_link_assistant || {};

        return $.extend(
            {
                error: 'Error',
                communicationError: 'Communication error.',
                editorNotFound: 'Editor not found.',
                analyze: 'Analyze Links',
                analyzingLinks: 'Analyzing...',
                insert: 'Insert',
                inserting: 'Inserting...',
                inserted: 'Inserted',
                retry: 'Retry',
                linkPhrase: 'Link phrase:',
                noLinkOpportunities: 'No suggestions found.',
                linkSuccess: 'Link inserted!',
                linkError: 'Could not insert link. Phrase not found or already linked.',
                customUrlPlaceholder: 'Paste a custom URL (https://...)',
                externalLabel: 'External'
            },
            mainAjax.i18n || {},
            linkAssistant.i18n || {}
        );
    }

    function getWidget(button) {
        return $(button).closest('[data-smg-link-assistant], #smg-link-assistant');
    }

    function getNonce($widget) {
        var linkAssistant = window.smg_link_assistant || {};
        var mainAjax = window.smg_main_ajax || {};

        return $widget.data('nonce') || linkAssistant.nonce || mainAjax.nonce || '';
    }

    function getAjaxUrl() {
        var linkAssistant = window.smg_link_assistant || {};
        var mainAjax = window.smg_main_ajax || {};

        return linkAssistant.ajax_url || mainAjax.ajax_url || window.ajaxurl || '';
    }

    function showNotification(message, type) {
        if (window.smgShowNotification) {
            window.smgShowNotification(message, type);
        }
    }

    function isValidHttpUrl(url) {
        try {
            var parsed = new URL(url);
            return parsed.protocol === 'http:' || parsed.protocol === 'https:';
        } catch (error) {
            return false;
        }
    }

    function getEditorContext($widget) {
        if (window.tinymce && typeof window.tinymce.triggerSave === 'function') {
            window.tinymce.triggerSave();
        }

        if (window.tinymce) {
            var assistantEditor = window.tinymce.get('smg-assistant-content');
            if (assistantEditor) {
                return {
                    getContent: function() {
                        return assistantEditor.getContent();
                    },
                    setContent: function(content) {
                        assistantEditor.setContent(content);
                    },
                    getPostId: function() {
                        return window.currentPostId || parseInt($widget.data('post-id'), 10) || 0;
                    }
                };
            }

            var classicEditor = window.tinymce.get('content');
            if (classicEditor) {
                return {
                    getContent: function() {
                        return classicEditor.getContent();
                    },
                    setContent: function(content) {
                        classicEditor.setContent(content);
                        $('#content').val(content);
                    },
                    getPostId: function() {
                        return parseInt($widget.data('post-id'), 10) || 0;
                    }
                };
            }
        }

        if ($('#smg-assistant-content').length) {
            return {
                getContent: function() {
                    return $('#smg-assistant-content').val() || '';
                },
                setContent: function(content) {
                    $('#smg-assistant-content').val(content);
                },
                getPostId: function() {
                    return window.currentPostId || parseInt($widget.data('post-id'), 10) || 0;
                }
            };
        }

        if (
            window.wp &&
            window.wp.data &&
            window.wp.data.select &&
            window.wp.data.dispatch &&
            window.wp.data.select('core/editor')
        ) {
            return {
                getContent: function() {
                    return window.wp.data.select('core/editor').getEditedPostContent() || '';
                },
                setContent: function(content) {
                    window.wp.data.dispatch('core/editor').editPost({ content: content });
                },
                getPostId: function() {
                    return window.wp.data.select('core/editor').getCurrentPostId() || parseInt($widget.data('post-id'), 10) || 0;
                }
            };
        }

        if ($('#content').length) {
            return {
                getContent: function() {
                    return $('#content').val() || '';
                },
                setContent: function(content) {
                    $('#content').val(content);
                },
                getPostId: function() {
                    return parseInt($widget.data('post-id'), 10) || 0;
                }
            };
        }

        return null;
    }

    function replaceFirstPlainTextOccurrence(content, anchor, linkHtml) {
        var tokens = String(content || '').split(/(<a\b[^>]*>[\s\S]*?<\/a>|<[^>]+>)/i);
        var escapedAnchor = String(anchor || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        var wordPattern = new RegExp('\\b' + escapedAnchor + '\\b');
        var loosePattern = new RegExp(escapedAnchor);
        var replaced = false;

        $.each(tokens, function(index, token) {
            if (replaced || !token || token.charAt(0) === '<') {
                return;
            }

            if (wordPattern.test(token)) {
                tokens[index] = token.replace(wordPattern, linkHtml);
                replaced = true;
                return false;
            }

            if (loosePattern.test(token)) {
                tokens[index] = token.replace(loosePattern, linkHtml);
                replaced = true;
                return false;
            }
        });

        return replaced ? tokens.join('') : content;
    }

    function renderSuggestions($widget, suggestions, i18n, warningMessage) {
        var $results = $widget.find('.smg-la-results');

        $results.empty();

        if (warningMessage) {
            $results.append(
                $('<p class="smg-warning-text smg-la-warning"></p>').text(warningMessage)
            );
        }

        if (!suggestions || !suggestions.length) {
            $results.append(
                $('<p class="smg-la-no-results"></p>').text(i18n.noLinkOpportunities || 'No suggestions found.')
            );
            return;
        }

        $.each(suggestions, function(index, suggestion) {
            var anchor = suggestion.anchor || '';
            var $group = $('<div class="smg-la-group"></div>');
            var $title = $('<div class="smg-la-title"></div>').text((i18n.linkPhrase || 'Link phrase:') + ' "' + anchor + '"');
            var $list = $('<div class="smg-la-list"></div>');

            $group.append($title);

            $.each(suggestion.targets || [], function(targetIndex, target) {
                var isExternal = target.type === 'external';
                var $item = $('<div class="smg-item"></div>');
                var $link = $('<a></a>', {
                    href: target.link || '#',
                    target: '_blank',
                    rel: 'noopener noreferrer'
                }).text(target.title || target.link || '');
                var $button = $('<button type="button" class="smg-insert-btn smg-insert-suggestion-btn"></button>')
                    .text(i18n.insert || 'Insert')
                    .attr('onclick', 'return window.smgInsertLinkAssistantSuggestion ? window.smgInsertLinkAssistantSuggestion(this) : false;')
                    .attr('data-anchor', anchor)
                    .attr('data-url', target.link || '')
                    .attr('data-is-external', isExternal ? '1' : '0');

                if (isExternal) {
                    $link.prepend(
                        $('<span class="dashicons dashicons-external"></span>').attr('title', i18n.externalLabel || 'External')
                    );
                }

                $item.append($link).append($button);
                $list.append($item);
            });

            var $customItem = $('<div class="smg-item smg-target-item--custom smg-la-custom-item"></div>');
            var $customInput = $('<input type="url" class="smg-custom-link-input large-text">').attr('placeholder', i18n.customUrlPlaceholder || 'Paste a custom URL (https://...)');
            var $customButton = $('<button type="button" class="smg-insert-btn smg-insert-custom-link-button" disabled></button>')
                .text(i18n.insert || 'Insert')
                .attr('onclick', 'return window.smgInsertLinkAssistantSuggestion ? window.smgInsertLinkAssistantSuggestion(this) : false;')
                .attr('data-anchor', anchor)
                .attr('data-is-external', '1');

            $customItem.append($customInput).append($customButton);
            $list.append($customItem);

            $group.append($list);
            $results.append($group);
        });

        $results.off('input.smgLinkAssistantFallback keyup.smgLinkAssistantFallback', '.smg-custom-link-input');
        $results.on('input.smgLinkAssistantFallback keyup.smgLinkAssistantFallback', '.smg-custom-link-input', function() {
            var $input = $(this);
            var $button = $input.next('.smg-insert-custom-link-button');
            $button.prop('disabled', !isValidHttpUrl(($input.val() || '').trim()));
        });
    }

    window.smgAnalyzeLinkAssistant = function(button, event) {
        var $button = $(button);
        var $widget = getWidget($button);
        var i18n = getI18n();
        var editorContext;
        var nonce;
        var ajaxUrl;
        var $loader;
        var $results;

        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }

        if (!$widget.length || $button.is(':disabled')) {
            return false;
        }

        editorContext = getEditorContext($widget);
        if (!editorContext) {
            showNotification(i18n.editorNotFound || 'Editor not found.', 'error');
            return false;
        }

        nonce = getNonce($widget);
        ajaxUrl = getAjaxUrl();
        $loader = $widget.find('.smg-la-loader');
        $results = $widget.find('.smg-la-results');

        if (!nonce || !ajaxUrl) {
            showNotification(i18n.communicationError || 'Communication error.', 'error');
            return false;
        }

        $button.prop('disabled', true).text(i18n.analyzingLinks || 'Analyzing...');
        $loader.show();
        $results.empty().hide();

        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: {
                action: 'smg_get_linking_suggestions',
                nonce: nonce,
                post_id: editorContext.getPostId(),
                content: editorContext.getContent(),
                prefer_local: parseInt($widget.data('prefer-local'), 10) || 0
            },
            success: function(response) {
                if (response && response.success) {
                    renderSuggestions($widget, response.data && response.data.suggestions ? response.data.suggestions : [], i18n, response.data && response.data.warning ? response.data.warning : '');
                } else {
                    var message = response && response.data && response.data.message ? response.data.message : (i18n.error || 'Error');
                    showNotification(message, 'error');
                    $results.html('<p class="smg-error-text smg-la-no-results">' + $('<div>').text(message).html() + '</p>');
                }
            },
            error: function(jqXHR) {
                var message = i18n.communicationError || 'Communication error.';
                if (jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data && jqXHR.responseJSON.data.message) {
                    message = jqXHR.responseJSON.data.message;
                }
                showNotification(message, 'error');
                $results.html('<p class="smg-error-text smg-la-no-results">' + $('<div>').text(message).html() + '</p>');
            },
            complete: function() {
                $button.prop('disabled', false).text(i18n.analyze || 'Analyze Links');
                $loader.hide();
                $results.show();
            }
        });

        return false;
    };

    window.smgInsertLinkAssistantSuggestion = function(button, event) {
        var $button = $(button);
        var $widget = getWidget($button);
        var i18n = getI18n();
        var editorContext;
        var anchor;
        var url;
        var isExternal;
        var content;
        var rel;
        var linkHtml;
        var updatedContent;

        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }

        editorContext = getEditorContext($widget);
        if (!editorContext) {
            showNotification(i18n.editorNotFound || 'Editor not found.', 'error');
            return false;
        }

        anchor = $button.attr('data-anchor') || '';
        url = $button.hasClass('smg-insert-custom-link-button')
            ? (($button.prev('.smg-custom-link-input').val() || '').trim())
            : ($button.attr('data-url') || '');

        if (!isValidHttpUrl(url)) {
            showNotification(i18n.linkError || 'Could not insert link. Phrase not found or already linked.', 'error');
            $button.text(i18n.retry || 'Retry').prop('disabled', false);
            return false;
        }

        isExternal = $button.attr('data-is-external') === '1';
        content = editorContext.getContent();
        rel = isExternal ? ' rel="noopener noreferrer nofollow"' : '';
        linkHtml = '<a href="' + url + '"' + rel + '>' + anchor + '</a>';
        updatedContent = replaceFirstPlainTextOccurrence(content, anchor, linkHtml);

        if (updatedContent === content) {
            showNotification(i18n.linkError || 'Could not insert link. Phrase not found or already linked.', 'error');
            $button.text(i18n.retry || 'Retry').prop('disabled', false);
            return false;
        }

        editorContext.setContent(updatedContent);
        showNotification(i18n.linkSuccess || 'Link inserted!', 'success');

        $button.closest('.smg-la-list').find('.smg-insert-btn').text(i18n.inserted || 'Inserted').prop('disabled', true);

        if (window.runAssistantAnalysis) {
            window.runAssistantAnalysis();
        }

        return false;
    };
})(window, window.jQuery);
JS;

		wp_add_inline_script( $fallback_handle, $fallback_js, 'after' );
	}
}
