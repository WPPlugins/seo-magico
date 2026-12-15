<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

require_once plugin_dir_path( __FILE__ ) . 'admin-granular-controls-ui.php';

add_action( 'admin_init', 'smg_register_settings' );

function smg_register_settings() {
	register_setting( 'smg_options_group', 'smg_settings', 'smg_sanitize_options' );
    register_setting( 'smg_options_group', 'smg_or_model_settings', 'smg_or_sanitize_model_settings' );

	// --- SECCIÓN DE AJUSTES GENERALES ---
	add_settings_section( 'smg_general_section', null, '__return_false', 'smg_settings_page' );
	add_settings_section( 'smg_ai_provider_section', null, '__return_false', 'smg_settings_page' );
	add_settings_field( 'smg_gemini_api_key', __( 'Google Gemini API Key', 'seo-magico' ), 'smg_gemini_api_key_callback', 'smg_settings_page', 'smg_ai_provider_section' );
	add_settings_field( 'smg_site_topic', __( 'Main Site Topic', 'seo-magico' ), 'smg_site_topic_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_model_selection', __( 'Default AI Model', 'seo-magico' ), 'smg_model_selection_callback', 'smg_settings_page', 'smg_ai_provider_section' );
	add_settings_field( 'smg_action_models', __( 'Models by Action', 'seo-magico' ), 'smg_action_models_callback', 'smg_settings_page', 'smg_ai_provider_section' );
	add_settings_field( 'smg_language', __( 'Generation Language', 'seo-magico' ), 'smg_language_field_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_integration', __( 'SEO Plugin Integration', 'seo-magico' ), 'smg_integration_field_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_post_types_to_scan', __( 'Scan Content Types', 'seo-magico' ), 'smg_post_types_to_scan_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_archives_to_scan', __( 'Scan Taxonomies and Archives', 'seo-magico' ), 'smg_archives_to_scan_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_delete_on_uninstall', __( 'Data Cleanup', 'seo-magico' ), 'smg_delete_on_uninstall_callback', 'smg_settings_page', 'smg_general_section' );

	// --- SECCIÓN DE APIS DE GOOGLE (PRO) ---
	add_settings_section( 'smg_google_api_section', null, '__return_false', 'smg_settings_page' );
	add_settings_field( 'smg_google_search_api_key', __( 'Google Search API Key', 'seo-magico' ), 'smg_google_search_api_key_callback', 'smg_settings_page', 'smg_google_api_section' );
	add_settings_field( 'smg_google_search_engine_id', __( 'Programmable Search Engine ID', 'seo-magico' ), 'smg_google_search_engine_id_callback', 'smg_settings_page', 'smg_google_api_section' );
	add_settings_field( 'smg_google_oauth_client_id', __( 'Google OAuth Client ID', 'seo-magico' ), 'smg_google_oauth_client_id_callback', 'smg_settings_page', 'smg_google_api_section' );
	add_settings_field( 'smg_google_oauth_client_secret', __( 'Google OAuth Client Secret', 'seo-magico' ), 'smg_google_oauth_client_secret_callback', 'smg_settings_page', 'smg_google_api_section' );

	// --- OTRAS SECCIONES (ACF, Autopilot, etc.) ---
	if ( function_exists( 'acf_get_field_groups' ) ) {
		add_settings_section( 'smg_acf_section', null, '__return_false', 'smg_acf_settings_page' );
		add_settings_field( 'smg_acf_fields_to_read', __( 'Select ACF Fields to Read', 'seo-magico' ), 'smg_acf_fields_selection_callback', 'smg_acf_settings_page', 'smg_acf_section' );
	}

	add_settings_section( 'smg_autopilot_section', null, '__return_false', 'smg_autopilot_settings_page' );
	add_settings_field( 'smg_autopilot_enabled', __( 'Enable Autopilot', 'seo-magico' ), 'smg_autopilot_enabled_callback', 'smg_autopilot_settings_page', 'smg_autopilot_section' );
	add_settings_field( 'smg_autopilot_frequency', __( 'Scan Frequency', 'seo-magico' ), 'smg_autopilot_frequency_callback', 'smg_autopilot_settings_page', 'smg_autopilot_section' );

	add_settings_field( 'smg_autopilot_image_upload_generation', __( 'On Image Upload', 'seo-magico' ), 'smg_autopilot_image_upload_callback', 'smg_autopilot_settings_page', 'smg_autopilot_section' );

	add_settings_field( 'smg_autopilot_posts_fields', __( 'Content Fields', 'seo-magico' ), 'smg_autopilot_posts_fields_callback', 'smg_autopilot_settings_page', 'smg_autopilot_section' );
	add_settings_field( 'smg_autopilot_media_fields', __( 'Image Fields', 'seo-magico' ), 'smg_autopilot_media_fields_callback', 'smg_autopilot_settings_page', 'smg_autopilot_section' );

	add_settings_section( 'smg_granular_section', null, '__return_false', 'smg_granular_settings_page' );
}


function smg_gemini_api_key_callback() {
	$api_key          = function_exists( 'smg_get_gemini_api_key' ) ? smg_get_gemini_api_key() : '';
	$api_placeholder  = function_exists( 'smg_get_masked_secret_placeholder' ) ? smg_get_masked_secret_placeholder( $api_key, __( 'Paste your Google Gemini API key from Google AI Studio', 'seo-magico' ) ) : __( 'Paste your Google Gemini API key from Google AI Studio', 'seo-magico' );
	$docs_url         = function_exists( 'smg_get_gemini_api_documentation_url' ) ? smg_get_gemini_api_documentation_url() : 'https://aistudio.google.com/apikey';
	$has_saved_key    = '' !== trim( (string) $api_key );
	$tutorial_url     = function_exists( 'smg_get_tutorial_video_url' ) ? smg_get_tutorial_video_url( 'gemini_api' ) : 'https://www.youtube.com/watch?v=4282c41Ute8';
	$validation_state = function_exists( 'smg_get_gemini_api_validation_state' ) ? smg_get_gemini_api_validation_state() : [ 'status' => 'missing', 'message' => '' ];
	$status           = sanitize_key( (string) ( $validation_state['status'] ?? 'missing' ) );
	$status_message   = sanitize_text_field( (string) ( $validation_state['message'] ?? '' ) );
	$status_class     = 'smg-gemini-api-status--info';
	$status_title     = __( 'Add your Gemini API key and save to validate it before SEO Magic unlocks.', 'seo-magico' );

	if ( ! $has_saved_key && get_transient( 'smg_gemini_api_key_decryption_error' ) ) {
		$status = 'invalid';
		$status_class = 'smg-gemini-api-status--error';
		$status_title = __( 'Saved Gemini key unavailable. Enter it again and save.', 'seo-magico' );
		$status_message = '';
	} elseif ( 'valid' === $status ) {
		$status_class = 'smg-gemini-api-status--success';
		$status_title = smg_vnext_generation_service_enabled() ? __( 'Gemini API validated successfully. SEO Magic is unlocked.', 'seo-magico' ) : __( 'Google API access verified. Connect to the SEO Magic service to start generating.', 'seo-magico' );
	} elseif ( 'invalid' === $status ) {
		$status_class = 'smg-gemini-api-status--error';
		$status_title = __( 'This saved value does not look like a valid Gemini API key.', 'seo-magico' );
	} elseif ( 'unverified' === $status ) {
		$status_class = 'smg-gemini-api-status--warning';
		$status_title = __( 'This saved key is still unverified. SEO Magic stays locked until validation succeeds.', 'seo-magico' );
	}
	?>
	<div class="smg-gemini-api-form-scope">
		<div class="smg-api-key-wrapper">
			<input type="password" id="smg_gemini_api_key" name="smg_gemini_api_key" value="" class="regular-text smg-gemini-api-input" placeholder="<?php echo esc_attr( $api_placeholder ); ?>" autocomplete="new-password" spellcheck="false" data-has-saved-key="<?php echo $has_saved_key ? '1' : '0'; ?>">
			<button type="button" id="smg-test-api-btn" class="button button-secondary smg-test-api-btn"><?php esc_html_e( 'Test API Access', 'seo-magico' ); ?></button>
		</div>
		<div id="smg-api-test-result" class="smg-api-test-result" aria-live="polite"></div>
	</div>
	<p class="description">
		<?php
		printf(
			/* translators: %s: Link to Google AI Studio. */
			wp_kses_post( __( 'Add your Google Gemini API key here to enable AI generation. Get or create a key in <a href="%s" target="_blank" rel="noopener noreferrer">Google AI Studio</a>.', 'seo-magico' ) ),
			esc_url( $docs_url )
		);
		?>
	</p>
	<p class="description"><?php esc_html_e( 'Saving your key connects this website to SEO Magic and Google. Site address and installation proof are sent to SEO Magic.', 'seo-magico' ); ?></p>
	<p class="description"><?php esc_html_e( 'Test API Access checks whether the key can reach Gemini; it does not generate content. Save the key after the test. SEO Magic stores the saved key encrypted in the WordPress database.', 'seo-magico' ); ?></p>
	<p class="description smg-gemini-api-hint">
		<?php esc_html_e( 'Important: this field is only for your Google Gemini API key.', 'seo-magico' ); ?>
		<a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How to get your Gemini API', 'seo-magico' ); ?></a>
		<span aria-hidden="true">|</span>
		<a href="<?php echo esc_url( $tutorial_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch video tutorial', 'seo-magico' ); ?></a>
	</p>
	<p class="description smg-gemini-api-status <?php echo esc_attr( $status_class ); ?>">
		<strong><?php echo esc_html( $status_title ); ?></strong>
		<?php if ( 'missing' !== $status && '' !== $status_message && $status_message !== $status_title ) : ?>
			<br><?php echo esc_html( $status_message ); ?>
		<?php endif; ?>
	</p>
	<?php if ( class_exists( 'SMG_VNext_Commercial_Client' ) && SMG_VNext_Commercial_Client::configured() && ! smg_vnext_generation_service_enabled() ) : ?>
		<p><a href="<?php echo esc_url( admin_url( 'options-general.php?page=smg-vnext-commercial' ) ); ?>"><?php esc_html_e( 'Manage SEO Magic service connection', 'seo-magico' ); ?></a></p>
	<?php endif; ?>
	<?php
}

function smg_google_search_api_key_callback() {
	$is_pro   = smg_is_pro_active();
	$pro_link = ' <a href="' . esc_url( function_exists( 'smg_get_documentation_url' ) ? smg_get_documentation_url() : 'https://seomagic.click/documentation/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '(More information)', 'seo-magico' ) . '</a>';

	$options         = get_option( 'smg_settings' );
	$key             = $options['google_search_api_key'] ?? '';
	$key_placeholder = function_exists( 'smg_get_masked_secret_placeholder' ) ? smg_get_masked_secret_placeholder( $key, __( 'Enter your Google API Key', 'seo-magico' ) ) : __( 'Enter your Google API Key', 'seo-magico' );
	?>
	<input type="password" name="smg_settings[google_search_api_key]" value="" class="regular-text" placeholder="<?php echo esc_attr( $key_placeholder ); ?>" autocomplete="new-password" spellcheck="false" <?php disabled( ! $is_pro ); ?>>
	<?php if ( $is_pro && '' !== trim( (string) $key ) ) : ?>
		<p class="description smg-secret-clear-control">
			<label>
				<input type="checkbox" name="smg_settings[clear_google_search_api_key]" value="1">
				<?php esc_html_e( 'Remove the saved Google Search API Key when saving these settings.', 'seo-magico' ); ?>
			</label>
		</p>
	<?php endif; ?>
	<p class="description">
		<?php
		printf(
			/* translators: %s: Link to Google Cloud Console. */
			wp_kses_post( __( 'Not needed for local internal linking. Used by Backlink Audit (Safe Browsing), Site Health Audit (PageSpeed), and optional legacy external-link research. Configure the APIs you use in the <a href="%s" target="_blank" rel="noopener noreferrer">Google Cloud Console</a>.', 'seo-magico' ) ),
			'https://console.cloud.google.com/apis/dashboard'
		);

		if ( ! $is_pro ) {
			echo wp_kses_post( $pro_link );
		}
		?>
	</p>
	<?php
}

function smg_google_search_engine_id_callback() {
	$is_pro   = smg_is_pro_active();
	$pro_link = ' <a href="' . esc_url( function_exists( 'smg_get_documentation_url' ) ? smg_get_documentation_url() : 'https://seomagic.click/documentation/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '(More information)', 'seo-magico' ) . '</a>';

	$options = get_option( 'smg_settings' );
	$id      = $options['google_search_engine_id'] ?? '';
	?>
	<input type="text" name="smg_settings[google_search_engine_id]" value="<?php echo esc_attr( $id ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Enter your Programmable Search Engine ID', 'seo-magico' ); ?>" <?php disabled( ! $is_pro ); ?>>
	<p class="description">
		<?php
		printf(
			/* translators: %s: Link to Programmable Search Engine. */
			wp_kses_post( __( 'Optional legacy external-link lookup only. Local internal links do not need this ID. Existing Custom Search users can manage their engine at <a href="%s" target="_blank" rel="noopener noreferrer">Programmable Search Engine</a>.', 'seo-magico' ) ),
			'https://programmablesearchengine.google.com/controlpanel/all'
		);

		if ( ! $is_pro ) {
			echo wp_kses_post( $pro_link );
		}
		?>
	</p>
	<?php
}


function smg_google_oauth_client_id_callback() {
	$is_pro   = smg_is_pro_active();
	$pro_link = ' <a href="' . esc_url( function_exists( 'smg_get_documentation_url' ) ? smg_get_documentation_url() : 'https://seomagic.click/documentation/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '(More information)', 'seo-magico' ) . '</a>';

	$options = get_option( 'smg_settings' );
	$id      = $options['google_oauth_client_id'] ?? '';
	?>
	<input type="text" name="smg_settings[google_oauth_client_id]" value="<?php echo esc_attr( $id ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Enter your OAuth Client ID', 'seo-magico' ); ?>" <?php disabled( ! $is_pro ); ?>>
	<p class="description">
		<?php
		printf(
			/* translators: %s: Link to Google Cloud Console Credentials. */
			wp_kses_post( __( 'Required for the Backlink Audit tool. Create credentials in the <a href="%s" target="_blank">Google Cloud Console</a> and ensure you have enabled the <strong>Google Search Console API</strong>.', 'seo-magico' ) ),
			'https://console.cloud.google.com/apis/credentials'
		);

		if ( ! $is_pro ) {
			echo wp_kses_post( $pro_link );
		}
		?>
	</p>
	<?php $redirect_uri = esc_url( function_exists( 'smg_get_google_oauth_redirect_uri' ) ? smg_get_google_oauth_redirect_uri() : admin_url( 'admin.php?page=smg-backlink-audit' ) ); ?>
	<p class="description smg-redirect-uri-warning">
		<?php echo wp_kses_post( __( 'You MUST add the following URL as an "Authorized redirect URI" in your Google Cloud credentials:', 'seo-magico' ) ); ?>
		<br><code><?php echo esc_html( $redirect_uri ); ?></code>
	</p>
	<?php
}



function smg_google_oauth_client_secret_callback() {
	$is_pro   = smg_is_pro_active();
	$pro_link = ' <a href="' . esc_url( function_exists( 'smg_get_documentation_url' ) ? smg_get_documentation_url() : 'https://seomagic.click/documentation/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '(More information)', 'seo-magico' ) . '</a>';

	$options            = get_option( 'smg_settings' );
	$secret             = $options['google_oauth_client_secret'] ?? '';
	$secret_placeholder = function_exists( 'smg_get_masked_secret_placeholder' ) ? smg_get_masked_secret_placeholder( $secret, __( 'Enter your OAuth Client Secret', 'seo-magico' ) ) : __( 'Enter your OAuth Client Secret', 'seo-magico' );
	?>
	<input type="password" name="smg_settings[google_oauth_client_secret]" value="" class="regular-text" placeholder="<?php echo esc_attr( $secret_placeholder ); ?>" autocomplete="new-password" spellcheck="false" <?php disabled( ! $is_pro ); ?>>
	<p class="description">
		<?php
		esc_html_e( 'The Client Secret for your OAuth 2.0 credentials.', 'seo-magico' );
		if ( ! $is_pro ) {
			echo wp_kses_post( $pro_link );
		}
		?>
	</p>
	<?php
}

function smg_site_topic_callback() {
	$options    = get_option( 'smg_settings' );
	$site_topic = $options['site_topic'] ?? '';
	?>
	<textarea name="smg_settings[site_topic]" rows="3" cols="50" class="large-text" placeholder="<?php esc_attr_e( 'e.g., technology updates, medical research summaries, or small business marketing tips.', 'seo-magico' ); ?>"><?php echo esc_textarea( $site_topic ); ?></textarea>
	<p class="description">
		<?php esc_html_e( 'Briefly describe your site\'s main topic. This will provide crucial context to the AI for generating more relevant and specialized metadata.', 'seo-magico' ); ?>
	</p>
	<?php
}

function smg_model_selection_callback() {
    if ( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ) {
        $current = function_exists( 'smg_or_selected_model' ) ? smg_or_selected_model( 'meta' ) : 'openrouter/free';
        echo '<div class="smg-readonly-provider-model">' . esc_html( $current ) . '</div>';
        echo '<p class="description">' . esc_html__( 'OpenRouter model selection is managed in the OpenRouter section below. Automatic and free models are selectable there; paid models are listed for reference.', 'seo-magico' ) . '</p>';
        return;
    }
    $model_selection = smg_get_default_ai_model();
    ?>
    <p class="description smg-model-choice-help"><?php esc_html_e( 'Choose a model based on the tokens and requests available in your API project. Free access is subject to Google quotas; paid-only models require billing.', 'seo-magico' ); ?></p>
    <select class="smg-provider-select" name="smg_settings[model_selection]" id="smg_model_selection"><?php smg_render_gemini_model_options( $model_selection ); ?></select>
    <p class="description"><?php esc_html_e( 'This model will be used when an action does not have its own model assigned below.', 'seo-magico' ); ?></p>
    <?php smg_render_gemini_billing_help();
}

function smg_action_models_callback() {
	if ( class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_selected() ) {
        $default_model   = function_exists( 'smg_or_selected_model' ) ? smg_or_selected_model( 'meta' ) : 'openrouter/free';
        $assistant_model = function_exists( 'smg_or_selected_model' ) ? smg_or_selected_model( 'content_assistant' ) : $default_model;
        $image_model     = function_exists( 'smg_or_selected_model' ) ? smg_or_selected_model( 'image' ) : 'openrouter/free';
		echo '<div class="smg-readonly-provider-model">' . esc_html__( 'Default:', 'seo-magico' ) . ' <code>' . esc_html( $default_model ) . '</code><br>' . esc_html__( 'Content Assistant:', 'seo-magico' ) . ' <code>' . esc_html( $assistant_model ) . '</code><br>' . esc_html__( 'Multimedia SEO:', 'seo-magico' ) . ' <code>' . esc_html( $image_model ) . '</code></div>';
		echo '<p class="description">' . esc_html__( 'OpenRouter per-action model selection is managed in the OpenRouter section below.', 'seo-magico' ) . '</p>';
		return;
	}
	$options          = get_option( 'smg_settings', [] );
	$action_models    = isset( $options['action_models'] ) && is_array( $options['action_models'] ) ? $options['action_models'] : [];
	$actions          = function_exists( 'smg_get_ai_action_model_fields' ) ? smg_get_ai_action_model_fields() : [];
	$is_pro           = smg_is_pro_active();
	$pro_only_actions = [ 'faq', 'schema', 'interlinking' ];
	$upgrade_url      = function_exists( 'smg_get_pro_upgrade_url' ) ? smg_get_pro_upgrade_url() : 'https://seomagic.click/pricing/';
	?>
	<div class="smg-action-models-grid">
		<?php foreach ( $actions as $action_key => $action_label ) : ?>
			<?php
			$selected_model = isset( $action_models[ $action_key ] ) ? smg_normalize_gemini_model( $action_models[ $action_key ] ) : '';
			$is_locked      = ( ! $is_pro && in_array( $action_key, $pro_only_actions, true ) );
			?>
			<p class="<?php echo esc_attr( $is_locked ? 'smg-pro-locked-setting' : '' ); ?>">
				<label for="smg_action_model_<?php echo esc_attr( $action_key ); ?>"><strong><?php echo esc_html( $action_label ); ?></strong></label><br>
				<select name="smg_settings[action_models][<?php echo esc_attr( $action_key ); ?>]" id="smg_action_model_<?php echo esc_attr( $action_key ); ?>" class="regular-text" <?php disabled( $is_locked ); ?>>
					<option value=""><?php esc_html_e( 'Use default model', 'seo-magico' ); ?></option>
					<?php smg_render_gemini_model_options( $selected_model ); ?>
				</select>
				<?php if ( $is_locked ) : ?>
					<span class="description smg-pro-locked-setting-note">
						<?php
						printf(
							/* translators: %s: SEO Magic website URL. */
							wp_kses_post( __( 'Available with the Pro add-on. <a href="%s" target="_blank" rel="noopener noreferrer">Learn more</a>.', 'seo-magico' ) ),
							esc_url( $upgrade_url )
						);
						?>
					</span>
				<?php endif; ?>
			</p>
		<?php endforeach; ?>
	</div>
	<p class="description">
		<?php esc_html_e( 'Assign a specific model to each action. If you leave an action empty, SEO Magic will use the default model. Model billing/access labels refer to your Google API project.', 'seo-magico' ); ?>
	</p>
	<?php if ( ! $is_pro ) : ?>
		<p class="description smg-pro-locked-settings-summary">
			<?php esc_html_e( 'FAQ, Schema and Interlinking model selection unlock with the Pro add-on.', 'seo-magico' ); ?>
		</p>
	<?php endif; ?>
	<?php
}


function smg_delete_on_uninstall_callback() {
	$options     = get_option( 'smg_settings', [] );
	$checked_val = isset( $options['delete_on_uninstall'] ) ? $options['delete_on_uninstall'] : 'off';
	?>
	<label>
		<input type="checkbox" name="smg_settings[delete_on_uninstall]" value="on" <?php checked( $checked_val, 'on' ); ?>>
		<span class="smg-warning-text"><?php esc_html_e( 'Delete plugin settings and temporary data only when SEO Magic is permanently deleted.', 'seo-magico' ); ?></span>
	</label>
	<p class="description"><?php esc_html_e( 'Updates, replacements and normal deactivation always preserve your data. Generated taxonomy metadata, author metadata and approved schemas are also preserved.', 'seo-magico' ); ?></p>
	<?php
}

function smg_post_types_to_scan_callback() {
	$options          = get_option( 'smg_settings' );
	$all_post_types   = get_post_types( [ 'public' => true ], 'objects' );
	$saved_post_types = $options['post_types_to_scan'] ?? [ 'post', 'page' ];
	echo '<input type="hidden" name="smg_settings[post_types_to_scan_present]" value="1">';
	echo '<fieldset class="smg-checkbox-group">';
	foreach ( $all_post_types as $post_type ) {
		if ( 'attachment' === $post_type->name ) {
			continue;
		}
		$is_checked = in_array( $post_type->name, $saved_post_types, true );
		?>
		<label>
			<input type="checkbox" name="smg_settings[post_types_to_scan][]" value="<?php echo esc_attr( $post_type->name ); ?>" <?php checked( $is_checked ); ?>>
			<?php echo esc_html( $post_type->labels->name ); ?>
		</label>
		<?php
	}
	echo '</fieldset>';
	echo '<p class="description">' . esc_html__( 'Select the content types you want the plugin to manage.', 'seo-magico' ) . '</p>';
}

function smg_archives_to_scan_callback() {
	$options        = get_option( 'smg_settings', [] );
	$saved_archives = isset( $options['archives_to_scan'] ) && is_array( $options['archives_to_scan'] )
		? $options['archives_to_scan']
		: [ 'category', 'post_tag', 'custom_taxonomies', 'author' ];

	$archive_options = [
		'category'          => __( 'Categories', 'seo-magico' ),
		'post_tag'          => __( 'Tags', 'seo-magico' ),
		'custom_taxonomies' => __( 'Other public taxonomies', 'seo-magico' ),
		'author'            => __( 'Authors', 'seo-magico' ),
	];

	echo '<input type="hidden" name="smg_settings[archives_to_scan_present]" value="1">';
	echo '<fieldset class="smg-checkbox-group">';
	foreach ( $archive_options as $archive_key => $archive_label ) {
		$is_checked = in_array( $archive_key, $saved_archives, true );
		?>
		<label>
			<input type="checkbox" name="smg_settings[archives_to_scan][]" value="<?php echo esc_attr( $archive_key ); ?>" <?php checked( $is_checked ); ?>>
			<?php echo esc_html( $archive_label ); ?>
		</label>
		<?php
	}
	echo '</fieldset>';
	echo '<p class="description">' . esc_html__( 'Select the taxonomy and author archive pages you want SEO Magic to manage separately from content types. Product categories follow Categories, product tags follow Tags, and Other public taxonomies excludes category/tag-like archives.', 'seo-magico' ) . '</p>';
}

function smg_acf_fields_selection_callback() {
	$is_pro   = smg_is_pro_active();
	$pro_link = ' <a href="' . esc_url( function_exists( 'smg_get_documentation_url' ) ? smg_get_documentation_url() : 'https://seomagic.click/documentation/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'More information about this feature.', 'seo-magico' ) . '</a>';

	$options           = get_option( 'smg_settings' );
	$active_post_types = $options['post_types_to_scan'] ?? [];
	$saved_acf_fields  = $options['acf_selected_fields'] ?? [];
	$supported_types   = [ 'text', 'textarea', 'wysiwyg', 'email', 'url', 'number' ];

	if ( empty( $active_post_types ) ) {
		echo '<p>' . esc_html__( 'No content types selected for scanning. Please select content types in the "Scan Content Types" setting above.', 'seo-magico' ) . '</p>';
		return;
	}

	echo '<p class="description">' . esc_html__( 'Select which ACF fields should be read by the AI for each content type. Only simple text-based fields are shown.', 'seo-magico' ) . '</p>';

	if ( ! $is_pro ) {
		echo '<p class="description smg-warning-text">' . wp_kses_post( $pro_link ) . '</p>';
	}

	$has_any_compatible_field = false;
	foreach ( $active_post_types as $post_type ) {
		$field_groups = acf_get_field_groups( [ 'post_type' => $post_type ] );

		if ( empty( $field_groups ) ) {
			continue;
		}

		$fields_for_post_type = [];
		foreach ( $field_groups as $group ) {
			$fields_in_group = acf_get_fields( $group['ID'] );
			if ( empty( $fields_in_group ) ) {
				continue;
			}
			foreach ( $fields_in_group as $field ) {
				if ( in_array( $field['type'], $supported_types, true ) ) {
					$fields_for_post_type[] = $field;
				}
			}
		}

		if ( empty( $fields_for_post_type ) ) {
			continue;
		}

		$has_any_compatible_field = true;
		$post_type_object         = get_post_type_object( $post_type );
		echo '<h4 class="smg-acf-post-type-heading">' . esc_html( $post_type_object->labels->name ) . '</h4>';
		echo '<fieldset class="smg-checkbox-group">';

		foreach ( $fields_for_post_type as $field ) {
			$field_name = $field['name'];
			$is_checked = isset( $saved_acf_fields[ $post_type ] ) && in_array( $field_name, $saved_acf_fields[ $post_type ], true );
			?>
			<label>
				<input type="checkbox" name="smg_settings[acf_selected_fields][<?php echo esc_attr( $post_type ); ?>][]" value="<?php echo esc_attr( $field_name ); ?>" <?php checked( $is_checked ); ?> <?php disabled( ! $is_pro ); ?>>
				<?php echo esc_html( $field['label'] ); ?> (<code><?php echo esc_html( $field_name ); ?></code>)
			</label>
			<?php
		}

		echo '</fieldset>';
	}

	if ( ! $has_any_compatible_field ) {
		echo '<p><em>' . esc_html__( 'No compatible ACF fields (text, textarea, etc.) were found for the selected content types.', 'seo-magico' ) . '</em></p>';
	}
}

function smg_integration_field_callback() {
	include_once ABSPATH . 'wp-admin/includes/plugin.php';

	$options             = get_option( 'smg_settings' );
	$current_integration = $options['integration'] ?? '';

	$supported_plugins = function_exists( 'smg_get_supported_seo_plugins' )
		? smg_get_supported_seo_plugins()
		: [
			'yoast'    => [ 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ],
			'rankmath' => [ 'seo-by-rank-math/rank-math.php' ],
			'aioseo'   => [
				'all-in-one-seo-pack/all_in_one_seo_pack.php',
				'all-in-one-seo-pack-pro/all_in_one_seo_pack.php',
				'all-in-one-seo-pro/all_in_one_seo_pack.php',
			],
		];

	$active_plugins = [];
	foreach ( $supported_plugins as $slug => $paths ) {
		foreach ( (array) $paths as $path ) {
			$is_active = is_plugin_active( $path );
			if ( ! $is_active && function_exists( 'is_plugin_active_for_network' ) ) {
				$is_active = is_plugin_active_for_network( $path );
			}
			if ( $is_active ) {
				$active_plugins[] = $slug;
				break;
			}
		}
	}
	$active_plugins = array_values( array_unique( $active_plugins ) );

	if ( empty( $active_plugins ) ) {
		echo '<p class="smg-success-text">' . esc_html__( 'SEO Magic standalone metadata is active.', 'seo-magico' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'No external SEO plugin is required. Metadata is saved by SEO Magic. If you activate a supported SEO plugin, its integration takes over; existing metadata is not copied automatically.', 'seo-magico' ) . '</p>';
	} else {
		$integration_to_select = $current_integration;
		if ( count( $active_plugins ) === 1 && ! in_array( $current_integration, $active_plugins, true ) ) {
			$integration_to_select = $active_plugins[0];
			echo '<p class="description smg-success-text">' . esc_html__( 'We have detected and auto-selected the active SEO plugin.', 'seo-magico' ) . '</p>';
		}
		?>
		<select name="smg_settings[integration]">
			<option value="yoast" <?php selected( $integration_to_select, 'yoast' ); ?> <?php disabled( ! in_array( 'yoast', $active_plugins, true ) ); ?>>
				<?php esc_html_e( 'Yoast SEO', 'seo-magico' ); ?> <?php
				if ( ! in_array( 'yoast', $active_plugins, true ) ) {
					echo esc_html__( '(Inactive)', 'seo-magico' );}
				?>
			</option>
			<option value="rankmath" <?php selected( $integration_to_select, 'rankmath' ); ?> <?php disabled( ! in_array( 'rankmath', $active_plugins, true ) ); ?>>
				<?php esc_html_e( 'Rank Math', 'seo-magico' ); ?> <?php
				if ( ! in_array( 'rankmath', $active_plugins, true ) ) {
					echo esc_html__( '(Inactive)', 'seo-magico' );}
				?>
			</option>
			<option value="aioseo" <?php selected( $integration_to_select, 'aioseo' ); ?> <?php disabled( ! in_array( 'aioseo', $active_plugins, true ) ); ?>>
				<?php esc_html_e( 'All in One SEO (AIOSEO)', 'seo-magico' ); ?> <?php
				if ( ! in_array( 'aioseo', $active_plugins, true ) ) {
					echo esc_html__( '(Inactive)', 'seo-magico' );}
				?>
			</option>
		</select>
		<p class="description"><?php esc_html_e( 'Choose the SEO plugin where the data will be saved. Only active plugins are selectable.', 'seo-magico' ); ?></p>
		<?php
		if ( count( $active_plugins ) > 1 ) {
			echo '<p class="description smg-warning-text">' . esc_html__( 'Warning: More than one active SEO plugin detected. It is recommended to use only one to avoid conflicts.', 'seo-magico' ) . '</p>';
		}
	}
}

function smg_language_field_callback() {
	$options   = get_option( 'smg_settings' );
	$language  = function_exists( 'smg_get_default_generation_language_code' ) ? smg_get_default_generation_language_code( $options ) : ( $options['language'] ?? 'en' );
	$languages = function_exists( 'smg_get_supported_generation_languages' ) ? smg_get_supported_generation_languages( true ) : [ 'en' => __( 'English', 'seo-magico' ) ];
	?>
	<select name="smg_settings[language]">
	<?php foreach ( $languages as $code => $name ) : ?>
		<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $language, $code ); ?>><?php echo esc_html( $name ); ?></option>
	<?php endforeach; ?>
	</select>
	<p class="description"><?php esc_html_e( 'Choose the default language for AI generations.', 'seo-magico' ); ?></p>
	<?php
}

function smg_autopilot_enabled_callback() {
	$options     = get_option( 'smg_settings', [] );
	$checked_val = isset( $options['autopilot_enabled'] ) ? $options['autopilot_enabled'] : 'off';
	?>
	<label>
		<input type="checkbox" id="smg-autopilot-master-switch" name="smg_settings[autopilot_enabled]" value="on" <?php checked( $checked_val, 'on' ); ?>> 
		<strong><?php esc_html_e( 'Enabled', 'seo-magico' ); ?></strong>
	</label>
	<p class="description"><?php esc_html_e( 'Master switch for all Autopilot functionality.', 'seo-magico' ); ?></p>
	<?php
}

function smg_autopilot_frequency_callback() {
	$options   = get_option( 'smg_settings' );
	$frequency = $options['autopilot_frequency'] ?? 'hourly';
	?>
	<select name="smg_settings[autopilot_frequency]" id="smg_autopilot_frequency">
		<option value="hourly" <?php selected( $frequency, 'hourly' ); ?>><?php esc_html_e( 'Hourly', 'seo-magico' ); ?></option>
		<option value="twicedaily" <?php selected( $frequency, 'twicedaily' ); ?>><?php esc_html_e( 'Every 12 hours', 'seo-magico' ); ?></option>
		<option value="daily" <?php selected( $frequency, 'daily' ); ?>><?php esc_html_e( 'Once a day', 'seo-magico' ); ?></option>
	</select>
	<p class="description"><?php esc_html_e( 'How often Autopilot will scan for new content to optimize.', 'seo-magico' ); ?></p>
	<?php
}

function smg_autopilot_image_upload_callback() {
	$options           = get_option( 'smg_settings', [] );
	$is_master_enabled = ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
	$checked_val       = isset( $options['autopilot_image_upload_generation'] ) ? $options['autopilot_image_upload_generation'] : 'off';
	?>
	<fieldset class="smg-autopilot-granular-options">
		<label>
			<input type="checkbox" name="smg_settings[autopilot_image_upload_generation]" value="on" <?php checked( $checked_val, 'on' ); ?> <?php disabled( ! $is_master_enabled ); ?>>
			<strong><?php esc_html_e( 'Generate metadata (Alt Text, Title, etc.) automatically when a new image is uploaded.', 'seo-magico' ); ?></strong>
		</label>
	</fieldset>
	<p class="description"><?php esc_html_e( 'This feature will process any new image added to the Media Library.', 'seo-magico' ); ?></p>
	<?php
}



function smg_autopilot_posts_fields_callback() {
	$options           = get_option( 'smg_settings', [] );
	$is_master_enabled = ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
	$fields            = [
		'meta_title'          => __( 'Meta Title', 'seo-magico' ),
		'meta_description'    => __( 'Meta Description', 'seo-magico' ),
		'og_title'            => __( 'Facebook Title', 'seo-magico' ),
		'og_description'      => __( 'Facebook Description', 'seo-magico' ),
		'twitter_title'       => __( 'Twitter Title', 'seo-magico' ),
		'twitter_description' => __( 'Twitter Description', 'seo-magico' ),
	];
	echo '<fieldset class="smg-autopilot-granular-options smg-checkbox-group">';
	foreach ( $fields as $key => $label ) {
		$checked_val = isset( $options[ 'autopilot_posts_' . $key ] ) ? $options[ 'autopilot_posts_' . $key ] : 'off';
		?>
		<label>
			<input type="checkbox" name="smg_settings[autopilot_posts_<?php echo esc_attr( $key ); ?>]" value="on" <?php checked( $checked_val, 'on' ); ?> <?php disabled( ! $is_master_enabled ); ?>>
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}
	echo '</fieldset>';
}

function smg_autopilot_media_fields_callback() {
	$options           = get_option( 'smg_settings', [] );
	$is_master_enabled = ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
	$fields            = [
		'title'       => __( 'Title', 'seo-magico' ),
		'alt_text'    => __( 'Alt Text', 'seo-magico' ),
		'caption'     => __( 'Caption', 'seo-magico' ),
		'description' => __( 'Description', 'seo-magico' ),
	];
	echo '<fieldset class="smg-autopilot-granular-options smg-checkbox-group">';
	foreach ( $fields as $key => $label ) {
		$checked_val = isset( $options[ 'autopilot_media_' . $key ] ) ? $options[ 'autopilot_media_' . $key ] : 'off';
		?>
		<label>
			<input type="checkbox" name="smg_settings[autopilot_media_<?php echo esc_attr( $key ); ?>]" value="on" <?php checked( $checked_val, 'on' ); ?> <?php disabled( ! $is_master_enabled ); ?>>
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}
	echo '</fieldset>';
}

function smg_sanitize_options( $input ) {
	$old_options = get_option( 'smg_settings', [] );
	$new_options = [];

	if ( isset( $input['site_topic'] ) ) {
		$new_options['site_topic'] = sanitize_textarea_field( $input['site_topic'] );
	}

	$preserve_fields = [
		'google_search_engine_id',
		'google_oauth_client_id',
	];
	foreach ( $preserve_fields as $field ) {
		if ( array_key_exists( $field, $input ) ) {
			$new_options[ $field ] = sanitize_text_field( $input[ $field ] );
		} elseif ( isset( $old_options[ $field ] ) ) {
			$new_options[ $field ] = $old_options[ $field ];
		}
	}

	$clear_google_search_api_key = isset( $input['clear_google_search_api_key'] ) && '1' === sanitize_text_field( (string) $input['clear_google_search_api_key'] );
	$preserve_secret_fields = [ 'google_search_api_key', 'google_oauth_client_secret' ];
	foreach ( $preserve_secret_fields as $field ) {
		if ( 'google_search_api_key' === $field && $clear_google_search_api_key ) {
			// Secret inputs render blank by design, so removal must be an explicit action.
			// Omitting the field from the new option value deletes the encrypted saved key.
			continue;
		}

		$submitted_value = array_key_exists( $field, $input ) ? trim( sanitize_text_field( $input[ $field ] ) ) : '';
		if ( '' !== $submitted_value ) {
			$new_options[ $field ] = $submitted_value;
		} elseif ( isset( $old_options[ $field ] ) ) {
			// Secret inputs render blank by design; blank means keep the saved value.
			$new_options[ $field ] = $old_options[ $field ];
		}
	}

	$allowed_integrations = [ 'yoast', 'rankmath', 'aioseo' ];
	if ( isset( $input['integration'] ) && in_array( $input['integration'], $allowed_integrations, true ) ) {
		$new_options['integration'] = $input['integration'];
	} else {
		$new_options['integration'] = $old_options['integration'] ?? 'yoast';
	}

	$allowed_models = function_exists( 'smg_get_allowed_gemini_models' ) ? smg_get_allowed_gemini_models() : [
		'gemini-3.8-flash',
		'gemini-3.5-flash-lite',
	];
	$submitted_default_model = isset( $input['model_selection'] ) ? ( function_exists( 'smg_normalize_gemini_model' ) ? smg_normalize_gemini_model( $input['model_selection'] ) : sanitize_text_field( $input['model_selection'] ) ) : '';
	if ( '' !== $submitted_default_model && in_array( $submitted_default_model, $allowed_models, true ) ) {
		$new_options['model_selection'] = $submitted_default_model;
	} else {
		$legacy_model = $old_options['model_selection'] ?? 'gemini-3.8-flash';

		$legacy_model = function_exists( 'smg_normalize_gemini_model' ) ? smg_normalize_gemini_model( $legacy_model ) : $legacy_model;

		$new_options['model_selection'] = in_array( $legacy_model, $allowed_models, true ) ? $legacy_model : 'gemini-3.8-flash';
	}

	$allowed_languages = function_exists( 'smg_get_supported_generation_language_codes' ) ? smg_get_supported_generation_language_codes() : [ 'en' ];
	if ( isset( $input['language'] ) && in_array( $input['language'], $allowed_languages, true ) ) {
		$new_options['language'] = $input['language'];
	} else {
		$new_options['language'] = $old_options['language'] ?? ( function_exists( 'smg_get_default_generation_language_code' ) ? smg_get_default_generation_language_code( $old_options ) : 'en' );
	}

	$allowed_frequencies = [ 'hourly', 'twicedaily', 'daily' ];
	if ( isset( $input['autopilot_frequency'] ) && in_array( $input['autopilot_frequency'], $allowed_frequencies, true ) ) {
		$new_options['autopilot_frequency'] = $input['autopilot_frequency'];
	} else {
		$new_options['autopilot_frequency'] = $old_options['autopilot_frequency'] ?? 'hourly';
	}

	if ( isset( $input['post_types_to_scan'] ) && is_array( $input['post_types_to_scan'] ) ) {
		$new_options['post_types_to_scan'] = array_map( 'sanitize_key', $input['post_types_to_scan'] );
	} elseif ( isset( $input['post_types_to_scan_present'] ) ) {
		$new_options['post_types_to_scan'] = [];
	} else {
		$new_options['post_types_to_scan'] = $old_options['post_types_to_scan'] ?? [ 'post', 'page' ];
	}

	$allowed_archives = [ 'category', 'post_tag', 'custom_taxonomies', 'author' ];
	if ( isset( $input['archives_to_scan'] ) && is_array( $input['archives_to_scan'] ) ) {
		$new_options['archives_to_scan'] = array_values( array_intersect( array_map( 'sanitize_key', $input['archives_to_scan'] ), $allowed_archives ) );
	} elseif ( isset( $input['archives_to_scan_present'] ) ) {
		$new_options['archives_to_scan'] = [];
	} else {
		$new_options['archives_to_scan'] = $old_options['archives_to_scan'] ?? [ 'category', 'post_tag', 'custom_taxonomies', 'author' ];
	}

	$checkbox_fields = [
		'autopilot_enabled',
		'autopilot_image_upload_generation',
		'autopilot_posts_meta_title',
		'autopilot_posts_meta_description',
		'autopilot_posts_og_title',
		'autopilot_posts_og_description',
		'autopilot_posts_twitter_title',
		'autopilot_posts_twitter_description',
		'autopilot_media_title',
		'autopilot_media_alt_text',
		'autopilot_media_caption',
		'autopilot_media_description',
		'delete_on_uninstall',
	];

	foreach ( $checkbox_fields as $field ) {
		$new_options[ $field ] = ( isset( $input[ $field ] ) && 'on' === $input[ $field ] ) ? 'on' : 'off';
	}

	if ( isset( $input['granular_models'] ) && is_array( $input['granular_models'] ) ) {
		$sanitized_rules    = [];
		$allowed_rule_types = [ 'post_type', 'category', 'post_tag' ];

		foreach ( $input['granular_models'] as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['type'] ) || ! isset( $rule['value'] ) || empty( $rule['model'] ) ) {
				continue;
			}

			$sanitized_rule = [];

			$type = sanitize_key( $rule['type'] );
			if ( ! in_array( $type, $allowed_rule_types, true ) ) {
				continue;
			}
			$sanitized_rule['type'] = $type;

			$rule_model = function_exists( 'smg_normalize_gemini_model' ) ? smg_normalize_gemini_model( $rule['model'] ) : sanitize_text_field( $rule['model'] );
			if ( ! in_array( $rule_model, $allowed_models, true ) ) {
				continue;
			}
			$sanitized_rule['model'] = $rule_model;

			if ( 'post_type' === $type ) {
				$sanitized_rule['value'] = sanitize_key( $rule['value'] );
			} else {
				$sanitized_rule['value'] = intval( $rule['value'] );
			}

			if ( ! empty( $sanitized_rule['value'] ) ) {
				$sanitized_rules[] = $sanitized_rule;
			}
		}
		$new_options['granular_models'] = $sanitized_rules;
	} else {
		$new_options['granular_models'] = isset( $old_options['granular_models'] ) && is_array( $old_options['granular_models'] ) ? $old_options['granular_models'] : [];
	}

	$new_options['action_models'] = [];
	if ( isset( $input['action_models'] ) && is_array( $input['action_models'] ) ) {
		$allowed_actions = function_exists( 'smg_get_ai_action_model_fields' ) ? smg_get_ai_action_model_fields() : [];

		foreach ( $input['action_models'] as $action_key => $model_value ) {
			$action_key = sanitize_key( $action_key );
			if ( ! isset( $allowed_actions[ $action_key ] ) ) {
				continue;
			}

			$model_value = sanitize_text_field( (string) $model_value );
			if ( '' === $model_value ) {
				continue;
			}

			$model_value = function_exists( 'smg_normalize_gemini_model' ) ? smg_normalize_gemini_model( $model_value ) : $model_value;
			if ( in_array( $model_value, $allowed_models, true ) ) {
				$new_options['action_models'][ $action_key ] = $model_value;
			}
		}
	} else {
		$new_options['action_models'] = isset( $old_options['action_models'] ) && is_array( $old_options['action_models'] ) ? $old_options['action_models'] : [];
	}

	$new_options['acf_selected_fields'] = [];
	if ( isset( $input['acf_selected_fields'] ) && is_array( $input['acf_selected_fields'] ) ) {
		foreach ( $input['acf_selected_fields'] as $post_type => $fields ) {
			$sanitized_post_type = sanitize_key( $post_type );
			if ( is_array( $fields ) ) {
				$new_options['acf_selected_fields'][ $sanitized_post_type ] = array_map( 'sanitize_text_field', $fields );
			}
		}
	} else {
		$new_options['acf_selected_fields'] = isset( $old_options['acf_selected_fields'] ) && is_array( $old_options['acf_selected_fields'] ) ? $old_options['acf_selected_fields'] : [];
	}

	return $new_options;
}
