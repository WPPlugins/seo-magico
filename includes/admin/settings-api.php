<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

require_once plugin_dir_path( __FILE__ ) . 'admin-granular-controls-ui.php';

add_action( 'admin_init', 'smg_register_settings' );

function smg_register_settings() {
	register_setting( 'smg_options_group', 'smg_settings', 'smg_sanitize_options' );

	// --- SECCIÓN DE AJUSTES GENERALES ---
	add_settings_section( 'smg_general_section', null, '__return_false', 'smg_settings_page' );
	add_settings_field( 'smg_gemini_api_key', __( 'Google Gemini API Key', 'seo-magico' ), 'smg_gemini_api_key_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_site_topic', __( 'Main Site Topic', 'seo-magico' ), 'smg_site_topic_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_model_selection', __( 'Default AI Model', 'seo-magico' ), 'smg_model_selection_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_language', __( 'Generation Language', 'seo-magico' ), 'smg_language_field_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_integration', __( 'SEO Plugin Integration', 'seo-magico' ), 'smg_integration_field_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_post_types_to_scan', __( 'Scan Content Types', 'seo-magico' ), 'smg_post_types_to_scan_callback', 'smg_settings_page', 'smg_general_section' );
	add_settings_field( 'smg_delete_on_deactivation', __( 'Data Cleanup', 'seo-magico' ), 'smg_delete_on_deactivation_callback', 'smg_settings_page', 'smg_general_section' );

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
	$api_key = get_option( 'smg_gemini_api_key', '' );
	?>
	<div class="smg-api-key-wrapper">
		<input type="password" id="smg_gemini_api_key" name="smg_gemini_api_key" value="<?php echo esc_attr( $api_key ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Enter your Google Gemini API Key', 'seo-magico' ); ?>">
		<button type="button" id="smg-test-api-btn" class="button button-secondary"><?php esc_html_e( 'Test Connection', 'seo-magico' ); ?></button>
	</div>
	<span id="smg-api-test-result"></span>
	<p class="description">
		<?php
		printf(
			/* translators: %s: Link to Google AI Studio. */
			wp_kses_post( __( 'This is the main key for all AI generations. You can get one for free from <a href="%s" target="_blank">Google AI Studio</a>.', 'seo-magico' ) ),
			'https://aistudio.google.com/app/apikey'
		);
		?>
	</p>
	<?php
}

function smg_google_search_api_key_callback() {
	$is_pro   = smg_is_pro_active();
	$pro_link = ' <a href="' . esc_url( admin_url( 'admin.php?page=smg-license' ) ) . '">' . esc_html__( '(Activate PRO License)', 'seo-magico' ) . '</a>';

	$options = get_option( 'smg_settings' );
	$key     = $options['google_search_api_key'] ?? '';
	?>
	<input type="password" name="smg_settings[google_search_api_key]" value="<?php echo esc_attr( $key ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Enter your Google API Key', 'seo-magico' ); ?>" <?php disabled( ! $is_pro ); ?>>
	<p class="description">
		<?php
		printf(
			/* translators: %s: Link to Google Cloud Console. */
			wp_kses_post( __( 'Required for Auto-Linking, Backlink Audit (Safe Browsing), and Site Health Audit (PageSpeed). Get one from the <a href="%s" target="_blank">Google Cloud Console</a> and ensure you have enabled the <strong>Custom Search API</strong>, <strong>Safe Browsing API</strong>, and <strong>PageSpeed Insights API</strong>.', 'seo-magico' ) ),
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
	$pro_link = ' <a href="' . esc_url( admin_url( 'admin.php?page=smg-license' ) ) . '">' . esc_html__( '(Activate PRO License)', 'seo-magico' ) . '</a>';

	$options = get_option( 'smg_settings' );
	$id      = $options['google_search_engine_id'] ?? '';
	?>
	<input type="text" name="smg_settings[google_search_engine_id]" value="<?php echo esc_attr( $id ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Enter your Programmable Search Engine ID', 'seo-magico' ); ?>" <?php disabled( ! $is_pro ); ?>>
	<p class="description">
		<?php
		printf(
			/* translators: %s: Link to Programmable Search Engine. */
			wp_kses_post( __( 'Required for the Auto-Linking Assistant to find external links. Create one at <a href="%s" target="_blank">Programmable Search Engine</a>.', 'seo-magico' ) ),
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
	$pro_link = ' <a href="' . esc_url( admin_url( 'admin.php?page=smg-license' ) ) . '">' . esc_html__( '(Activate PRO License)', 'seo-magico' ) . '</a>';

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
	<?php $redirect_uri = esc_url( admin_url( 'admin.php?page=smg-backlink-audit' ) ); ?>
	<p class="description smg-redirect-uri-warning">
		<?php echo wp_kses_post( __( 'You MUST add the following URL as an "Authorized redirect URI" in your Google Cloud credentials:', 'seo-magico' ) ); ?>
		<br><code><?php echo esc_html( $redirect_uri ); ?></code>
	</p>
	<?php
}



function smg_google_oauth_client_secret_callback() {
	$is_pro   = smg_is_pro_active();
	$pro_link = ' <a href="' . esc_url( admin_url( 'admin.php?page=smg-license' ) ) . '">' . esc_html__( '(Activate PRO License)', 'seo-magico' ) . '</a>';

	$options = get_option( 'smg_settings' );
	$secret  = $options['google_oauth_client_secret'] ?? '';
	?>
	<input type="password" name="smg_settings[google_oauth_client_secret]" value="<?php echo esc_attr( $secret ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Enter your OAuth Client Secret', 'seo-magico' ); ?>" <?php disabled( ! $is_pro ); ?>>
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
	<textarea name="smg_settings[site_topic]" rows="3" cols="50" class="large-text" placeholder="<?php esc_attr_e( 'e.g., breaking news about technology, medical research summaries, or beginner crochet patterns.', 'seo-magico' ); ?>"><?php echo esc_textarea( $site_topic ); ?></textarea>
	<p class="description">
		<?php esc_html_e( 'Briefly describe your site\'s main topic. This will provide crucial context to the AI for generating more relevant and specialized metadata.', 'seo-magico' ); ?>
	</p>
	<?php
}

function smg_model_selection_callback() {
    $options         = get_option( 'smg_settings' );
    $model_selection = $options['model_selection'] ?? 'gemini-2.5-flash';
    ?>
    <select name="smg_settings[model_selection]" id="smg_model_selection">
        <option value="gemini-2.5-flash" <?php selected( $model_selection, 'gemini-2.5-flash' ); ?>>
            <?php esc_html_e( 'Gemini 2.5 Flash (Recommended - Free tier)', 'seo-magico' ); ?>
        </option>
        <option value="gemini-2.5-flash-lite" <?php selected( $model_selection, 'gemini-2.5-flash-lite' ); ?>>
            <?php esc_html_e( 'Gemini 2.5 Flash-Lite (Fast & Cheap)', 'seo-magico' ); ?>
        </option>
        <option value="gemini-2.5-pro" <?php selected( $model_selection, 'gemini-2.5-pro' ); ?>>
            <?php esc_html_e( 'Gemini 2.5 Pro (Higher quality, may require billing)', 'seo-magico' ); ?>
        </option>
		    <option value="gemini-3-pro-preview" <?php selected( $model_selection, 'gemini-3-pro-preview' ); ?>>
        <?php esc_html_e( 'Gemini 3 Pro (Preview – Billing required)', 'seo-magico' ); ?>
    </option>

    </select>
    <p class="description">
        <?php esc_html_e( 'We recommend Gemini 2.5 Flash for most users on the free Google AI Studio tier.', 'seo-magico' ); ?>
    </p>
    <?php
}


function smg_delete_on_deactivation_callback() {
	$options = get_option( 'smg_settings', [] );
	$checked_val = isset( $options['delete_on_deactivation'] ) ? $options['delete_on_deactivation'] : 'off';
	?>
	<label>
		<input type="checkbox" name="smg_settings[delete_on_deactivation]" value="on" <?php checked( $checked_val, 'on' ); ?>>
		<span class="smg-warning-text"><?php esc_html_e( 'Delete all plugin data upon deactivation.', 'seo-magico' ); ?></span>
	</label>
	<p class="description"><?php esc_html_e( 'Warning: This action is irreversible and will remove all settings, logs, and scores.', 'seo-magico' ); ?></p>
	<?php
}

function smg_post_types_to_scan_callback() {
	$options          = get_option( 'smg_settings' );
	$all_post_types   = get_post_types( [ 'public' => true ], 'objects' );
	$saved_post_types = $options['post_types_to_scan'] ?? [ 'post', 'page' ];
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

function smg_acf_fields_selection_callback() {
	$is_pro   = smg_is_pro_active();
	$pro_link = ' <a href="' . esc_url( admin_url( 'admin.php?page=smg-license' ) ) . '">' . esc_html__( 'Activate PRO License to use this feature.', 'seo-magico' ) . '</a>';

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

	$supported_plugins = [
		'yoast'    => 'wordpress-seo/wp-seo.php',
		'rankmath' => 'seo-by-rank-math/rank-math.php',
		'aioseo'   => 'all-in-one-seo-pack/all_in_one_seo_pack.php',
	];

	if ( is_plugin_active( 'wordpress-seo-premium/wp-seo-premium.php' ) ) {
		$supported_plugins['yoast'] = 'wordpress-seo-premium/wp-seo-premium.php';
	}

	$active_plugins = [];
	foreach ( $supported_plugins as $slug => $path ) {
		if ( is_plugin_active( $path ) ) {
			$active_plugins[] = $slug;
		}
	}

	if ( empty( $active_plugins ) ) {
		echo '<p class="smg-error-text">' . esc_html__( 'No compatible SEO plugin detected (Yoast, Rank Math, or AIOSEO).', 'seo-magico' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Please install and activate a compatible plugin for SEO Magic to save the generated metadata.', 'seo-magico' ) . '</p>';
		echo '<select name="smg_settings[integration]" disabled><option>' . esc_html__( 'No plugin detected', 'seo-magico' ) . '</option></select>';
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
	$language  = $options['language'] ?? 'en';
	$languages = [
		'es' => __( 'Spanish', 'seo-magico' ),
		'en' => __( 'English', 'seo-magico' ),
		'fr' => __( 'French', 'seo-magico' ),
		'de' => __( 'German', 'seo-magico' ),
		'it' => __( 'Italian', 'seo-magico' ),
		'pt' => __( 'Portuguese', 'seo-magico' ),
		'zh' => __( 'Chinese (Mandarin)', 'seo-magico' ),
		'ja' => __( 'Japanese', 'seo-magico' ),
		'ru' => __( 'Russian', 'seo-magico' ),
		'hi' => __( 'Hindi', 'seo-magico' ),
		'ar' => __( 'Arabic', 'seo-magico' ),
	];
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

	if ( isset( $input['google_search_api_key'] ) ) {
		$new_options['google_search_api_key'] = sanitize_text_field( $input['google_search_api_key'] );
	}

	if ( isset( $input['google_search_engine_id'] ) ) {
		$new_options['google_search_engine_id'] = sanitize_text_field( $input['google_search_engine_id'] );
	}

	if ( isset( $input['google_oauth_client_id'] ) ) {
		$new_options['google_oauth_client_id'] = sanitize_text_field( $input['google_oauth_client_id'] );
	}
	if ( isset( $input['google_oauth_client_secret'] ) ) {
		$new_options['google_oauth_client_secret'] = sanitize_text_field( $input['google_oauth_client_secret'] );
	}

	$allowed_integrations = [ 'yoast', 'rankmath', 'aioseo' ];
	if ( isset( $input['integration'] ) && in_array( $input['integration'], $allowed_integrations, true ) ) {
		$new_options['integration'] = $input['integration'];
	} else {
		$new_options['integration'] = $old_options['integration'] ?? 'yoast';
	}

    $allowed_models = [ 
       'gemini-2.5-flash',
    'gemini-2.5-flash-lite',
    'gemini-2.5-pro',
	'gemini-3-pro-preview',
	
    ];	if ( isset( $input['model_selection'] ) && in_array( $input['model_selection'], $allowed_models, true ) ) {
		$new_options['model_selection'] = $input['model_selection'];
	} else {
		$new_options['model_selection'] = $old_options['model_selection'] ?? 'gemini-2.0-flash';
	}

	$allowed_languages = [ 'es', 'en', 'fr', 'de', 'it', 'pt', 'zh', 'ja', 'ru', 'hi', 'ar' ];
	if ( isset( $input['language'] ) && in_array( $input['language'], $allowed_languages, true ) ) {
		$new_options['language'] = $input['language'];
	} else {
		$new_options['language'] = $old_options['language'] ?? 'en';
	}

	$allowed_frequencies = [ 'hourly', 'twicedaily', 'daily' ];
	if ( isset( $input['autopilot_frequency'] ) && in_array( $input['autopilot_frequency'], $allowed_frequencies, true ) ) {
		$new_options['autopilot_frequency'] = $input['autopilot_frequency'];
	} else {
		$new_options['autopilot_frequency'] = $old_options['autopilot_frequency'] ?? 'hourly';
	}

	if ( isset( $input['post_types_to_scan'] ) && is_array( $input['post_types_to_scan'] ) ) {
		$new_options['post_types_to_scan'] = array_map( 'sanitize_key', $input['post_types_to_scan'] );
	} else {
		$new_options['post_types_to_scan'] = $old_options['post_types_to_scan'] ?? [ 'post', 'page' ];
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
		'delete_on_deactivation',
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

			if ( ! in_array( $rule['model'], $allowed_models, true ) ) {
				continue;
			}
			$sanitized_rule['model'] = $rule['model'];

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
		$new_options['granular_models'] = [];
	}

	$new_options['acf_selected_fields'] = [];
	if ( isset( $input['acf_selected_fields'] ) && is_array( $input['acf_selected_fields'] ) ) {
		foreach ( $input['acf_selected_fields'] as $post_type => $fields ) {
			$sanitized_post_type = sanitize_key( $post_type );
			if ( is_array( $fields ) ) {
				$new_options['acf_selected_fields'][ $sanitized_post_type ] = array_map( 'sanitize_text_field', $fields );
			}
		}
	}

	return $new_options;
}