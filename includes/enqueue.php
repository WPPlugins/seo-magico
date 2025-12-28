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


add_action( 'admin_enqueue_scripts', 'smg_enqueue_main_ui_scripts' );

function smg_enqueue_main_ui_scripts( $hook ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen ) {
		return;
	}

	$is_plugin_page  = ( strpos( $screen->id, 'seo-magico' ) !== false || strpos( $screen->id, 'smg-' ) !== false );
	$is_dashboard    = ( 'dashboard' === $screen->id );
	$is_product_page = ( 'product' === $screen->id && in_array( $hook, [ 'post.php', 'post-new.php' ], true ) );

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

		// 3) JS del módulo Woo (woo-inline-buttons.js)
		$inline_handle = 'smg-woo-inline-buttons';
		$inline_rel    = 'assets/js/woo-inline-buttons.js';
		$inline_abs    = trailingslashit( SMG_PLUGIN_PATH ) . $inline_rel;

		if ( file_exists( $inline_abs ) ) {
			wp_enqueue_script(
				$inline_handle,
				trailingslashit( SMG_PLUGIN_URL ) . $inline_rel,
				[ 'jquery', $ui_helpers_handle ], // Depende de jquery Y ui-helpers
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
						'genDesc'   => __( 'AI Description', 'seo-magico' ),
						'genShort'  => __( 'AI Short Description', 'seo-magico' ),
						'genTags'   => __( 'AI Tags', 'seo-magico' ),
						'applied'   => __( 'Applied', 'seo-magico' ),
						'noTitle'   => __( 'No title returned', 'seo-magico' ),
						'noTags'    => __( 'No tags were generated', 'seo-magico' ),
						'apiError'  => __( 'API Error (from server)', 'seo-magico' ),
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

	if ( ! $is_plugin_page && ! $is_dashboard ) {
		return;
	}

	$css_file_path = SMG_PLUGIN_PATH . 'assets/css/admin-main.css';
	if ( file_exists( $css_file_path ) ) {
		$css_version = filemtime( $css_file_path );
		wp_enqueue_style( 'smg-admin-main-css', SMG_PLUGIN_URL . 'assets/css/admin-main.css', [], $css_version );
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

	// Los widgets del dashboard solo necesitan el CSS
	if ( $is_dashboard ) {
		return;
	}

	// De aquí en adelante, solo en páginas del plugin
	wp_enqueue_media();
	wp_enqueue_script( 'jquery-ui-sortable' );

	// --- Cargar módulos JS ---
	$js_modules_path = SMG_PLUGIN_PATH . 'assets/js/modules/';

	$modules = [
		'ui-helpers',
		'request-queue',
		'modal',
		'posts-table',
		'media-table',
		'dashboard-settings',
		'assistant',
		'auto-linking',
		'backlink-audit',
	];

	$base_dependencies = [ 'jquery', 'jquery-ui-sortable' ];

	$ui_helpers_handle = 'smg-module-ui-helpers';
	if ( ! wp_script_is( $ui_helpers_handle, 'enqueued' ) ) {
		$ui_helpers_path = $js_modules_path . 'ui-helpers.js';
		if ( file_exists( $ui_helpers_path ) ) {
			$version = filemtime( $ui_helpers_path );
			wp_enqueue_script( $ui_helpers_handle, SMG_PLUGIN_URL . 'assets/js/modules/ui-helpers.js', $base_dependencies, $version, true );
		}
	}

	$all_module_handles = [ $ui_helpers_handle ];

	foreach ( $modules as $handle_name ) {
		if ( 'ui-helpers' === $handle_name ) {
			continue; }

		$file_path = $js_modules_path . $handle_name . '.js';
		if ( file_exists( $file_path ) ) {
			$version       = filemtime( $file_path );
			$script_handle = 'smg-module-' . $handle_name;
			$current_deps  = [ $ui_helpers_handle ];

			if ( ( 'assistant' === $handle_name || 'seo-analyzer' === $handle_name ) && 'seo-magic_page_smg-assistant' === $screen->id ) {
				$current_deps[] = 'jquery-ui-autocomplete';
			}

			wp_enqueue_script( $script_handle, SMG_PLUGIN_URL . 'assets/js/modules/' . $handle_name . '.js', $current_deps, $version, true );
			$all_module_handles[] = $script_handle;
		}
	}

	// Inicializador principal
	$main_js_path = SMG_PLUGIN_PATH . 'assets/js/admin-main.js';
	if ( file_exists( $main_js_path ) ) {
		$version = filemtime( $main_js_path );
		wp_enqueue_script( 'smg-main-init', SMG_PLUGIN_URL . 'assets/js/admin-main.js', $all_module_handles, $version, true );
	}

	// --- CONTADORES ---
	try {
		$pacific_time     = new DateTime( 'now', new DateTimeZone( 'America/Los_Angeles' ) );
		$current_date_pdt = $pacific_time->format( 'Y-m-d' );
	} catch ( Exception $e ) {
		$current_date_pdt = gmdate( 'Y-m-d' );
	}

	$flash_usage  = 0;
	$flash_option = get_option( 'smg_flash_requests_today', [] );
	if ( is_array( $flash_option ) && isset( $flash_option['date'] ) && $flash_option['date'] === $current_date_pdt ) {
		$flash_usage = ( isset( $flash_option['count'] ) ) ? $flash_option['count'] : 0;
	}

	$pro_usage  = 0;
	$pro_option = get_option( 'smg_pro_requests_today', [] );
	if ( is_array( $pro_option ) && isset( $pro_option['date'] ) && $pro_option['date'] === $current_date_pdt ) {
		$pro_usage = ( isset( $pro_option['count'] ) ) ? $pro_option['count'] : 0;
	}

	$quota_data = [
		'flash' => [
			'usage' => intval( $flash_usage ),
			'limit' => 200,
		],
		'pro'   => [
			'usage' => intval( $pro_usage ),
			'limit' => 50,
		],
	];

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
	$tag_options      = array_map(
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
	if ( 'seo-magic_page_smg-assistant' === $screen->id && isset( $_GET['load_post_id'] ) ) {
		$load_post_id = intval( wp_unslash( $_GET['load_post_id'] ) );
	}

	$language = $options['language'] ?? 'en';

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
		'nonce'              => wp_create_nonce( 'smg_main_nonce' ),
		'site_url'           => home_url(),
		'stopwords'          => smg_get_stopwords_for_language( $language ),
		'wand_icon_svg'      => $icon_white_svg, // <-- Se usa la variable que creamos arriba
		'quota_info'         => $quota_data,
		'rpm_limits'         => [
			'gemini-2.0-flash' => 12,
			'gemini-2.5-pro'   => 2,
		],
		'current_model'      => $options['model_selection'] ?? 'gemini-2.0-flash',
		'needs_initial_scan' => $needs_scan,
		'is_pro'             => smg_is_pro_version_active(),
		'is_gsc_connected'   => class_exists( 'SMG_Google_Auth_Handler' ) && SMG_Google_Auth_Handler::smg_is_connected(),
		'load_post_id'       => $load_post_id,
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
			'loading'                      => __( 'Loading...', 'seo-magico' ),
			'saving'                       => __( 'Saving...', 'seo-magico' ),
			'saveChanges'                  => __( 'Save Changes', 'seo-magico' ),
			'processCompleted'             => __( 'Process completed!', 'seo-magico' ),
			'generating'                   => __( 'Generating...', 'seo-magico' ),
			'onHold'                       => __( 'On Hold...', 'seo-magico' ),
			'processingOf'                 => __( 'Processing {current} of {total}...', 'seo-magico' ),
			'communicationErrorGenerating' => __( 'Communication error while generating.', 'seo-magico' ),
			'invalidItemSkipped'           => __( 'An invalid item in the queue was skipped.', 'seo-magico' ),
			'rateLimitReached'             => __( 'Request limit reached. Pausing for 65 seconds...', 'seo-magico' ),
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
			'loadingData'                  => __( 'Loading data...', 'seo-magico' ),
			'errorLoadingMetadata'         => __( 'Error loading metadata: {message}', 'seo-magico' ),
			'dataSavedSuccess'             => __( 'Data saved successfully.', 'seo-magico' ),
			'errorSavingData'              => __( 'Error saving data: {message}', 'seo-magico' ), // <-- AQUÍ ESTABA EL ERROR
			'errorGenerating'              => __( 'Error generating: {message}', 'seo-magico' ),
			'unknownError'                 => __( 'Unknown error', 'seo-magico' ),
			'editing'                      => __( 'Editing: {title}', 'seo-magico' ),
			'editingImage'                 => __( 'Editing Image: {title}', 'seo-magico' ),
			'generateAll'                  => __( 'Generate All with AI', 'seo-magico' ),
			'regenerate'                   => __( 'Regenerate', 'seo-magico' ),
			'processCompletedSuccess'      => __( 'Process completed successfully!', 'seo-magico' ),
			'scoresRecalculated'           => __( 'All scores have been recalculated.', 'seo-magico' ),
			'errorDuringRecalc'            => __( 'An error occurred during recalculation.', 'seo-magico' ),
			'processStopped'               => __( 'Communication error. The process has stopped.', 'seo-magico' ),
			'analysisBegun'                => __( 'Analysis has begun.', 'seo-magico' ),
			'errorStartingRecalc'          => __( 'Error starting the recalculation process.', 'seo-magico' ),
			'errorStartingComm'            => __( 'Error communicating when starting the process.', 'seo-magico' ),
			'testing'                      => __( 'Testing...', 'seo-magico' ),
			'connectionError'              => __( 'Connection Error:', 'seo-magico' ),
			'processingContent'            => __( 'Processing content... ({processed} of {total})', 'seo-magico' ),
			'processingImages'             => __( 'Processing images... ({processed} of {total})', 'seo-magico' ),
			'loadForEditing'               => __( 'Load for Editing', 'seo-magico' ),
			'imageFeedbackGood'            => __( '✅ Excellent quality: The image is over 1200px wide.', 'seo-magico' ),
			'imageFeedbackWarn'            => __( '⚠️ Recommendation: For high quality, use images at least 1200px wide. This one is {width}px.', 'seo-magico' ),
			'noPostsFound'                 => __( 'No posts found.', 'seo-magico' ),
			'reviewOptimizationsTitle'     => __( 'Review Optimizations', 'seo-magico' ),
			'reviewOptimizationsDesc'      => __( 'You can edit if necessary, and then create the draft.', 'seo-magico' ),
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
			'analyzing'                    => __( '✨ Analyzing and optimizing...', 'seo-magico' ),
			'draftCreated'                 => __( 'Draft created! Redirecting...', 'seo-magico' ),
			'errorCreatingDraft'           => __( 'Error creating draft: {message}', 'seo-magico' ),
			'generatingFAQs'               => __( 'Generating questions and answers...', 'seo-magico' ),
			'suggestedFAQs'                => __( 'Suggested Questions and Answers:', 'seo-magico' ),
			'jsonLDCode'                   => __( 'Schema JSON-LD Code:', 'seo-magico' ),
			'copySchema'                   => __( 'Copy Schema Code', 'seo-magico' ),
			'schemaCopied'                 => __( 'Schema code copied!', 'seo-magico' ),
			'errorCopying'                 => __( 'Error copying code.', 'seo-magico' ),
			'proLabel'                     => __( 'PRO', 'seo-magico' ),
			'fieldRequired'                => __( 'Please complete the title and content.', 'seo-magico' ),
			'keywordSuggestionInfo'        => __( 'Please write at least 50 characters to get a keyword suggestion.', 'seo-magico' ),
			'keywordSuggested'             => __( 'Keyword suggested!', 'seo-magico' ),
			'faqTitle'                     => __( 'Frequently Asked Questions', 'seo-magico' ),
			'wordCountSuccess'             => __( '✅ Ideal length!', 'seo-magico' ),
			'previewDesktop'               => __( 'Desktop', 'seo-magico' ),
			'previewMobile'                => __( 'Mobile', 'seo-magico' ),
			'addFaqsToPost'                => __( 'Add to Post', 'seo-magico' ),
			'faqsAdded'                    => __( 'Added', 'seo-magico' ),
			'noFaqDataToAdd'               => __( 'No FAQ data to add.', 'seo-magico' ),
			'faqsAddedToContent'           => __( 'FAQs added to post content.', 'seo-magico' ),
			'errorProcessingFaqs'          => __( 'Error processing FAQ data.', 'seo-magico' ),
			'analyze'                      => __( 'Analyze', 'seo-magico' ),
			'analyzing'                    => __( 'Analyzing...', 'seo-magico' ),
			'linkPhrase'                   => __( 'Link phrase:', 'seo-magico' ),
			'suggestions'                  => __( 'Suggestions:', 'seo-magico' ),
			'insert'                       => __( 'Insert', 'seo-magico' ),
			'inserting'                    => __( 'Inserting...', 'seo-magico' ),
			'inserted'                     => __( 'Inserted', 'seo-magico' ),
			'retry'                        => __( 'Retry', 'seo-magico' ),
			'noLinkOpportunities'          => __( 'No clear linking opportunities were found. The content may already be well optimized!', 'seo-magico' ),
			'linkSuccess'                  => __( 'Link inserted successfully!', 'seo-magico' ),
			'linkError'                    => __( 'Could not insert the link. The phrase might already be linked or was not found.', 'seo-magico' ),
			'contentType'                  => __( 'Content Type', 'seo-magico' ),
			'category'                     => __( 'Category', 'seo-magico' ),
			'tag'                          => __( 'Tag', 'seo-magico' ),
			'geminiFlash'                  => __( 'Gemini Flash', 'seo-magico' ),
			'geminiPro'                    => __( 'Gemini Pro', 'seo-magico' ),
			'noRulesDefined'               => __( 'No rules defined.', 'seo-magico' ),
		],
	];

	wp_localize_script( 'smg-module-ui-helpers', 'smg_main_ajax', $ajax_data );

	// ================================
	// Link Assistant (NO en productos)
	// ================================
	$is_editor = in_array( $hook, [ 'post.php', 'post-new.php' ], true );

	if ( ( $is_editor && ! $is_product_page ) || 'seo-magic_page_smg-assistant' === $screen->id ) {
		$la_js = SMG_PLUGIN_PATH . 'assets/js/assistant-linking.js';
		if ( file_exists( $la_js ) ) {
			$ver = filemtime( $la_js );
			wp_enqueue_script( 'smg-assistant-linking', SMG_PLUGIN_URL . 'assets/js/assistant-linking.js', [ 'jquery' ], $ver, true );
			wp_localize_script(
				'smg-assistant-linking',
				'smg_link_assistant',
				[
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'i18n'     => [
						'internal' => __( 'Internal', 'seo-magico' ),
						'external' => __( 'External', 'seo-magico' ),
						'insert'   => __( 'Insert', 'seo-magico' ),
						'no_sug'   => __( 'No link suggestions for this content.', 'seo-magico' ),
						'error'    => __( 'Unexpected error, please try again.', 'seo-magico' ),
					],
				]
			);
		}

		$la_css_path = SMG_PLUGIN_PATH . 'assets/css/assistant-linking.css';
		if ( file_exists( $la_css_path ) ) {
			wp_enqueue_style(
				'smg-assistant-linking-css',
				SMG_PLUGIN_URL . 'assets/css/assistant-linking.css',
				[ 'smg-admin-main-css' ],
				filemtime( $la_css_path )
			);
		}
	}
}