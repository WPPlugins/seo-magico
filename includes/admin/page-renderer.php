<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Guard para evitar redeclaraciones si este archivo se carga dos veces.
 */
if ( defined( 'SMG_ADMIN_PAGES_LOADED' ) ) {
	return;
}
define( 'SMG_ADMIN_PAGES_LOADED', true );

// ==========================================================
// Helper: Human-friendly labels for AI activity log types
// ==========================================================
if ( ! function_exists( 'smg_get_activity_type_label' ) ) {
	function smg_get_activity_type_label( $item_type ) {
		$item_type = is_string( $item_type ) ? $item_type : '';
		$map = [
			'post_metadata'          => __( 'SEO Metadata', 'seo-magico' ),
			'image'                  => __( 'Image SEO', 'seo-magico' ),
			'content_assist_optimize'=> __( 'Content Assistant', 'seo-magico' ),
			'content_assist_faq'     => __( 'FAQ Generator', 'seo-magico' ),
			'content_assist_keyword' => __( 'Keyword Suggestion', 'seo-magico' ),
			'smart_schema'           => __( 'Smart Schema', 'seo-magico' ),
			'schema_gen'             => __( 'Schema Generation', 'seo-magico' ),
			'auto_link_terms'        => __( 'Auto-Linking Suggestions', 'seo-magico' ),
			'woo_title'              => __( 'Woo: Product Title', 'seo-magico' ),
			'woo_description'        => __( 'Woo: Description', 'seo-magico' ),
			'woo_short_desc'         => __( 'Woo: Short Description', 'seo-magico' ),
			'woo_tags'               => __( 'Woo: Tag Suggestions', 'seo-magico' ),
			'backlink_audit'         => __( 'Backlink Audit', 'seo-magico' ),
		];
		if ( ! empty( $map[ $item_type ] ) ) {
			return $map[ $item_type ];
		}
		if ( '' === $item_type ) {
			return __( 'AI Generation', 'seo-magico' );
		}
		// Fallback: prettify unknown types.
		$label = str_replace( [ '_', '-' ], ' ', $item_type );
		$label = ucwords( $label );
		return $label;
	}
}

if ( ! function_exists( 'smg_render_gemini_api_onboarding_notice' ) ) {
	function smg_render_gemini_api_onboarding_notice( $settings_url = '', $cta_label = '', $render_inline_setup = true ) {
		if ( smg_active_ai_ready() ) {
			return;
		}

        if ( SMG_VNext_Client::openrouter_selected() ) {
            echo '<div class="smg-card"><p>' . esc_html__( 'OpenRouter generation is not enabled on this installation.', 'seo-magico' ) . '</p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=smg-settings' ) ) . '">' . esc_html__( 'Settings', 'seo-magico' ) . '</a></div>';
            return;
        }
		$settings_url = $settings_url ? $settings_url : ( function_exists( 'smg_get_settings_page_url' ) ? smg_get_settings_page_url() : admin_url( 'admin.php?page=smg-settings' ) );
		$cta_label    = $cta_label ? $cta_label : __( 'Configure Gemini API', 'seo-magico' );
		$docs_url     = function_exists( 'smg_get_gemini_api_documentation_url' ) ? smg_get_gemini_api_documentation_url() : 'https://aistudio.google.com/apikey';
		$tutorial_url = smg_get_tutorial_video_url( 'gemini_api' );
		$validation   = function_exists( 'smg_get_gemini_api_validation_state' ) ? smg_get_gemini_api_validation_state() : [ 'status' => 'missing', 'message' => '' ];
		$current_api_key = function_exists( 'smg_get_gemini_api_key' ) ? smg_get_gemini_api_key() : '';
		$api_placeholder = function_exists( 'smg_get_masked_secret_placeholder' ) ? smg_get_masked_secret_placeholder( $current_api_key, __( 'Paste your Google Gemini API key from Google AI Studio', 'seo-magico' ) ) : __( 'Paste your Google Gemini API key from Google AI Studio', 'seo-magico' );
		$status       = sanitize_key( (string) ( $validation['status'] ?? 'missing' ) );
		$detail       = sanitize_text_field( (string) ( $validation['message'] ?? '' ) );
		$title        = __( 'Connect Gemini to start AI-powered SEO tasks', 'seo-magico' );
		$lead         = __( 'SEO Magic Free uses your Google Gemini API key for AI generation. Create or choose a key in Google AI Studio, paste it below, test access, then save it.', 'seo-magico' );
		$state_class  = 'smg-gemini-onboarding-state--info';

		if ( 'invalid' === $status ) {
			$title       = __( 'This Gemini API key is not valid yet', 'seo-magico' );
			$lead        = __( 'The saved key was rejected. Check that you copied the complete key and that its Google project can access the Gemini API, then enter it again.', 'seo-magico' );
			$state_class = 'smg-gemini-onboarding-state--error';
		} elseif ( 'unverified' === $status ) {
			$title       = __( 'We could not validate your Gemini API key yet', 'seo-magico' );
			$lead        = __( 'We could not confirm access yet. Check your key and Google project, then try again later if the connection may be temporary.', 'seo-magico' );
			$state_class = 'smg-gemini-onboarding-state--warning';
		}
		?>
		<div class="smg-card smg-gemini-onboarding-card">
			<p class="smg-gemini-onboarding-eyebrow"><?php esc_html_e( 'Setup required', 'seo-magico' ); ?></p>
			<h2><?php echo esc_html( $title ); ?></h2>
			<p><?php echo esc_html( $lead ); ?></p>
			<?php if ( 'missing' !== $status && '' !== $detail && $detail !== $lead ) : ?>
				<p class="smg-gemini-onboarding-state <?php echo esc_attr( $state_class ); ?>"><?php echo esc_html( $detail ); ?></p>
			<?php endif; ?>
			<p><strong><?php esc_html_e( 'Setup steps:', 'seo-magico' ); ?></strong> <?php esc_html_e( '1. Get a key in Google AI Studio. 2. Paste it below and test API access. 3. Save the key to unlock AI generation.', 'seo-magico' ); ?></p>
			<?php if ( $render_inline_setup ) : ?>
				<form action="<?php echo esc_url( admin_url( 'admin.php?page=smg-settings' ) ); ?>" method="post" class="smg-gemini-onboarding-form smg-gemini-api-form-scope">
					<?php wp_nonce_field( 'smg_options_group-options' ); ?>
					<input type="hidden" name="option_page" value="smg_options_group">
					<input type="hidden" name="action" value="update">
					<input type="hidden" name="smg_inline_gemini_setup" value="1">
					<div class="smg-api-key-wrapper">
						<input type="password" id="smg_gemini_api_key_setup" name="smg_gemini_api_key" value="" class="regular-text smg-gemini-api-input" placeholder="<?php echo esc_attr( $api_placeholder ); ?>" autocomplete="new-password" spellcheck="false" data-has-saved-key="<?php echo '' !== trim( (string) $current_api_key ) ? '1' : '0'; ?>">
						<button type="button" class="button button-secondary smg-test-api-btn"><?php esc_html_e( 'Test API Access', 'seo-magico' ); ?></button>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Gemini API Key', 'seo-magico' ); ?></button>
					</div>
					<div class="smg-api-test-result" aria-live="polite"></div>
				</form>
				<div class="smg-gemini-onboarding-actions">
					<a href="<?php echo esc_url( $docs_url ); ?>" class="button button-secondary" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How to get your Gemini API', 'seo-magico' ); ?></a>
					<a href="<?php echo esc_url( $tutorial_url ); ?>" class="button button-secondary smg-tutorial-link" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch video tutorial', 'seo-magico' ); ?></a>
				</div>
			<?php else : ?>
				<div class="smg-gemini-onboarding-actions">
					<a href="<?php echo esc_url( $settings_url ); ?>" class="button button-primary"><?php echo esc_html( $cta_label ); ?></a>
					<a href="<?php echo esc_url( $docs_url ); ?>" class="button button-secondary" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How to get your Gemini API', 'seo-magico' ); ?></a>
					<a href="<?php echo esc_url( $tutorial_url ); ?>" class="button button-secondary smg-tutorial-link" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch video tutorial', 'seo-magico' ); ?></a>
				</div>
			<?php endif; ?>
			<p class="description smg-gemini-setup-security"><?php esc_html_e( 'The access test does not generate content. When saved, your API key is encrypted in the WordPress database. Google controls API access, usage limits, and any charges for your project.', 'seo-magico' ); ?></p>
			<details class="smg-gemini-setup-help">
				<summary><?php esc_html_e( 'Having trouble connecting?', 'seo-magico' ); ?></summary>
				<ul>
					<li><?php esc_html_e( 'If the key is rejected, copy the complete key again and check access to the Gemini API for its Google project.', 'seo-magico' ); ?></li>
					<li><?php esc_html_e( 'If you reach a usage limit, review the current limits for your project in Google AI Studio; access can vary.', 'seo-magico' ); ?></li>
					<li><?php esc_html_e( 'If the request times out or the service is unavailable, try again later and check whether your host allows outbound HTTPS connections.', 'seo-magico' ); ?></li>
				</ul>
			</details>
		</div>
		<?php
	}
}


// ==========================================================
// Función para renderizar el Dashboard
// ==========================================================
function smg_render_dashboard_page() {
	$is_pro          = smg_is_pro_active();
	$is_gemini_ready = smg_active_ai_ready();
	$docs_url        = function_exists( 'smg_get_pro_upgrade_url' ) ? smg_get_pro_upgrade_url() : 'https://seomagic.click/pricing/';

	$post_analysis_results  = function_exists( 'smg_get_seo_analysis_results' ) ? smg_get_seo_analysis_results() : [
		'coverage_percentage' => 0,
		'posts_with_issues'   => 0,
	];
	$image_analysis_results = function_exists( 'smg_get_image_seo_analysis' ) ? smg_get_image_seo_analysis() : [
		'coverage_percentage' => 0,
		'images_with_issues'  => 0,
	];

	$options      = get_option( 'smg_settings', [] );
	$autopilot_on = ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
	$reset_url    = wp_nonce_url( admin_url( 'admin.php?page=seo-magico&smg_force_reset=true' ), 'smg_force_reset_action', 'smg_reset_nonce' );

	$theme       = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class = 'dark' === $theme ? 'smg-dark-theme' : 'smg-light-theme';
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>
		
		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'Dashboard', 'seo-magico' ); ?></h1>
			<div class="smg-header-controls">
				<button id="smg-run-analysis" class="smg-button-gradient">
					<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Analyze and Recalculate', 'seo-magico' ); ?>
				</button>
				<a id="smg-force-reset-link" href="<?php echo esc_url( $reset_url ); ?>"><?php esc_html_e( 'Force Reset', 'seo-magico' ); ?></a>
				<?php
				$icon_svg = 'dark' === $theme ? 'sun.svg' : 'moon.svg';
				$base_url = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__, 2 ) );
				$icon_url = $base_url . 'assets/images/' . $icon_svg;
				?>
				<button class="smg-theme-switcher" id="smg-theme-toggle" title="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" type="button">
					<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" width="20" height="20">
				</button>
			</div>
		</div>

		<?php if ( isset( $_GET['smg_reset_success'] ) ) : ?>
			<div class="notice notice-success is-dismissible smg-notice-success"><p><strong><?php esc_html_e( 'The background process has been successfully reset.', 'seo-magico' ); ?></strong></p></div>
		<?php endif; ?>

		<?php
		if ( ! $is_gemini_ready ) {
			smg_render_gemini_api_onboarding_notice();
		}
		?>

		<div class="<?php echo $is_gemini_ready ? '' : 'smg-gemini-gated-content'; ?>">

		<div id="smg-recalculation-wrapper" class="smg-card">
			<h2><?php esc_html_e( 'Recalculating Coverage Scores', 'seo-magico' ); ?></h2>
			<p><?php esc_html_e( 'This process runs while this page stays open. Keep the tab open until the recalculation finishes.', 'seo-magico' ); ?></p>
			<div class="smg-progress-bar-container">
				<div id="smg-recalc-progress-bar" class="smg-progress-bar" style="width:0%;">
					<span id="smg-recalc-progress-text"><?php esc_html_e( 'Initializing...', 'seo-magico' ); ?></span>
				</div>
			</div>
			<p id="smg-recalc-status-log"></p>
		</div>

		<div class="smg-dashboard-grid">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-posts' ) ); ?>" class="smg-summary-card-link">
				<div class="smg-card smg-summary-card">
					<div class="summary-card-percentage" id="smg-summary-percentage-posts"><?php echo esc_html( $post_analysis_results['coverage_percentage'] ); ?>%</div>
					<h3 class="summary-card-title"><?php esc_html_e( 'Content Fields Coverage', 'seo-magico' ); ?></h3>
					<p class="summary-card-description"><?php esc_html_e( 'Percentage of completed SEO fields in content, taxonomies and author archives.', 'seo-magico' ); ?></p>
					<div class="summary-card-stats">
						<span id="smg-posts-with-issues-count"><?php echo esc_html( $post_analysis_results['posts_with_issues'] ); ?></span> <?php esc_html_e( 'content items require attention.', 'seo-magico' ); ?>
					</div>
				</div>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-media' ) ); ?>" class="smg-summary-card-link">
				<div class="smg-card smg-summary-card">
					<div class="summary-card-percentage" id="smg-summary-percentage-images"><?php echo esc_html( $image_analysis_results['coverage_percentage'] ); ?>%</div>
					<h3 class="summary-card-title"><?php esc_html_e( 'Image SEO Coverage', 'seo-magico' ); ?></h3>
					<p class="summary-card-description"><?php esc_html_e( 'Percentage of images that have their Alt text and other fields filled.', 'seo-magico' ); ?></p>
					<div class="summary-card-stats">
						<span id="smg-images-with-issues-count"><?php echo esc_html( $image_analysis_results['images_with_issues'] ); ?></span> <?php esc_html_e( 'images require attention.', 'seo-magico' ); ?>
					</div>
				</div>
			</a>
		</div>

		<div class="smg-dashboard-grid">
			<?php if ( $is_pro ) : ?>
				<div class="smg-card">
					<h2 class="smg-card-title-inline"><?php esc_html_e( 'Site SEO Score', 'seo-magico' ); ?></h2>
					<p class="description smg-card-description"><?php esc_html_e( 'Based on the scores calculated by your active SEO plugin (Yoast, Rank Math, or AIOSEO).', 'seo-magico' ); ?></p>
					<?php
					if ( function_exists( 'smg_get_seo_quality_widget_content' ) ) {
						smg_get_seo_quality_widget_content(); }
					?>
				</div>
				<div class="smg-card">
					<h2 class="smg-card-title-inline"><?php esc_html_e( 'Auto-Linking Health', 'seo-magico' ); ?></h2>
					<p class="description smg-card-description"><?php esc_html_e( 'Find posts with few or no internal links and get smart suggestions.', 'seo-magico' ); ?></p>
					<?php
					if ( function_exists( 'smg_get_auto_linking_widget_content' ) ) {
						smg_get_auto_linking_widget_content(); }
					?>
				</div>
			<?php else : ?>
				<div class="smg-card smg-pro-widget-upsell disabled">
					<h2 class="smg-card-title-inline"><?php esc_html_e( 'Site SEO Score', 'seo-magico' ); ?> <span class="smg-pro-label">PRO</span></h2>
					<p class="description smg-card-description"><?php esc_html_e( 'Analyzes scores from your SEO plugin.', 'seo-magico' ); ?></p>
					<a href="<?php echo esc_url( $docs_url ); ?>" class="smg-pro-upsell-link smg-pro-inline-cta" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See SEO Magic Pro', 'seo-magico' ); ?></a>
				</div>
				<div class="smg-card smg-pro-widget-upsell disabled">
					<h2 class="smg-card-title-inline"><?php esc_html_e( 'Auto-Linking Health', 'seo-magico' ); ?> <span class="smg-pro-label">PRO</span></h2>
					<p class="description smg-card-description"><?php esc_html_e( 'Get smart suggestions for internal links.', 'seo-magico' ); ?></p>
					<a href="<?php echo esc_url( $docs_url ); ?>" class="smg-pro-upsell-link smg-pro-inline-cta" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See SEO Magic Pro', 'seo-magico' ); ?></a>
				</div>
			<?php endif; ?>
		</div>

<div class="smg-card smg-autopilot-card">
			<h2><?php esc_html_e( 'Autopilot (Automatic Generation)', 'seo-magico' ); ?></h2>
			<?php
			$base_url                = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__, 2 ) );
			$autopilot_image_src     = $base_url . 'assets/images/logo.svg';
			$autopilot_wrapper_class = $autopilot_on ? 'smg-autopilot-icon-wrapper active' : 'smg-autopilot-icon-wrapper inactive';
			?>
			<div class="<?php echo esc_attr( $autopilot_wrapper_class ); ?>">
				<img src="<?php echo esc_url( $autopilot_image_src ); ?>" class="smg-autopilot-icon" alt="<?php esc_attr_e( 'Autopilot Icon', 'seo-magico' ); ?>">
			</div>
			<?php if ( $autopilot_on ) : ?>
				<div class="smg-autopilot-status on"><?php esc_html_e( 'Enabled', 'seo-magico' ); ?></div>
				<div class="smg-autopilot-description"><?php esc_html_e( 'Autopilot is configured to manage specific fields automatically.', 'seo-magico' ); ?></div>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-settings' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Manage Settings', 'seo-magico' ); ?></a>
			<?php else : ?>
				<div class="smg-autopilot-status off"><?php esc_html_e( 'Disabled', 'seo-magico' ); ?></div>
				<p class="smg-autopilot-description"><?php esc_html_e( 'Autopilot has not been configured yet. Enable it in the settings to start optimizing content automatically.', 'seo-magico' ); ?></p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-settings' ) ); ?>" class="smg-button-gradient smg-autopilot-cta"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span> <?php esc_html_e( 'Configure Autopilot', 'seo-magico' ); ?></a>
			<?php endif; ?>
		</div>

		<?php
		$generation_log = get_option( 'smg_generation_log', [] );
		?>
		<div class="smg-card">
			<h2><span class="dashicons dashicons-backup smg-card-title-icon"></span> <?php esc_html_e( 'Recent Activity', 'seo-magico' ); ?></h2>
			<p class="description">
			<?php
				/* translators: %d: Number of log entries shown (e.g., 10). */
				printf( esc_html__( 'Showing the last %d AI actions performed in the plugin.', 'seo-magico' ), 10 );
			?>
			</p>
			<table class="wp-list-table widefat striped smg-log-table">
				<thead>
					<tr>
						<th class="smg-log-col-item"><?php esc_html_e( 'Item', 'seo-magico' ); ?></th>
						<th class="smg-log-col-type"><?php esc_html_e( 'Type', 'seo-magico' ); ?></th>
						<th class="smg-log-col-date"><?php esc_html_e( 'Date', 'seo-magico' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $generation_log ) ) : ?>
						<tr>
							<td colspan="3"><?php esc_html_e( 'No recent AI activity yet.', 'seo-magico' ); ?></td>
						</tr>
					<?php else : ?>
						<?php
						foreach ( $generation_log as $entry ) :
							$item_id       = $entry['item_id'] ?? 0;
							$custom_label  = '';
							$entry_data    = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : [];
							if ( ! empty( $entry['label'] ) && is_string( $entry['label'] ) ) {
								$custom_label = $entry['label'];
							} elseif ( ! empty( $entry_data['label'] ) && is_string( $entry_data['label'] ) ) {
								$custom_label = $entry_data['label'];
							} elseif ( ! empty( $entry_data['domain'] ) && is_string( $entry_data['domain'] ) ) {
								$custom_label = $entry_data['domain'];
							} elseif ( ! $item_id && ! empty( $entry_data['generated_fields']['post_title'] ) && is_string( $entry_data['generated_fields']['post_title'] ) ) {
                                $custom_label = $entry_data['generated_fields']['post_title'];
                            } elseif ( ! $item_id && 'content_assist_optimize' === ( $entry['item_type'] ?? '' ) ) {
                                $custom_label = __( 'Unsaved content', 'seo-magico' );
                            }

							$item_title = $custom_label ? $custom_label : ( $item_id ? get_the_title( $item_id ) : __( 'Unknown Item', 'seo-magico' ) );
							$edit_link  = $item_id ? get_edit_post_link( $item_id ) : null;

							$type_label = function_exists( 'smg_get_activity_type_label' )
								? smg_get_activity_type_label( $entry['item_type'] ?? '' )
								: ( ( isset( $entry['item_type'] ) && 'image' === $entry['item_type'] ) ? __( 'Image', 'seo-magico' ) : __( 'Content', 'seo-magico' ) );
							?>
							<tr>
								<td>
									<?php if ( $edit_link ) : ?>
										<a href="<?php echo esc_url( $edit_link ); ?>" target="_blank"><?php echo esc_html( $item_title ?: 'Item #' . $item_id ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $item_title ?: 'Item #' . $item_id ); ?>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $type_label ); ?></td>
								<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $entry['timestamp'] ?? 'now' ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>

		<?php
		$api_errors = get_transient( 'smg_api_errors' );
		$api_errors = is_array( $api_errors ) ? $api_errors : [];
		?>
		<div class="smg-card smg-error-report-card">
			<h2><span class="dashicons dashicons-warning"></span> <?php esc_html_e( 'Recent AI Error Log', 'seo-magico' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Recent AI errors and request diagnostics are shown here.', 'seo-magico' ); ?></p>

			<?php if ( empty( $api_errors ) ) : ?>
				<p class="description"><?php esc_html_e( 'No recent errors logged.', 'seo-magico' ); ?></p>
			<?php else : ?>
				<ul class="smg-error-log-list">
					<?php foreach ( $api_errors as $error ) : ?>
						<li class="smg-error-log-item">
							<strong><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $error['time'] ?? 'now' ) ) ); ?>:</strong>
							<?php echo esc_html( $error['message'] ?? __( 'Unknown error', 'seo-magico' ) ); ?>
							<?php if ( ! empty( $error['context'] ) ) : ?>
								<small class="smg-error-log-context">(<?php echo esc_html( $error['context'] ); ?>)</small>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( function_exists( 'smg_render_transport_history' ) ) smg_render_transport_history(); ?>
		</div>
		</div>

		<?php
		if ( function_exists( 'smg_render_footer_review_banner' ) ) {
			smg_render_footer_review_banner(); }
		?>
	</div>
	<?php
}

// ==========================================================
// Función para renderizar la página de Metadata SEO (Posts)
// ==========================================================
if ( ! function_exists( 'smg_render_manual_edit_gemini_notice' ) ) {
	/**
	 * Explain that manual metadata work remains available when Gemini is not configured.
	 */
	function smg_render_manual_edit_gemini_notice( $is_metadata_page = false ) {
		$settings_url = function_exists( 'smg_get_settings_page_url' ) ? smg_get_settings_page_url() : admin_url( 'admin.php?page=smg-settings' );
		?>
		<div class="notice notice-info smg-manual-edit-gemini-notice">
			<p><strong><?php esc_html_e( 'Manual editing is available without Gemini.', 'seo-magico' ); ?></strong>
			<?php
			if ( $is_metadata_page ) {
				esc_html_e( 'You can edit and save metadata manually with SEO Magic or an active supported SEO integration. Connect and validate Gemini only to use AI generation.', 'seo-magico' );
			} else {
				esc_html_e( 'You can edit and save image fields manually. Connect and validate Gemini only to use AI generation.', 'seo-magico' );
			}
			?>
			<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Configure Gemini', 'seo-magico' ); ?></a></p>
		</div>
		<?php
	}
}

function smg_render_posts_page() {
	$active_post_types_slugs = function_exists( 'smg_get_active_post_types' ) ? smg_get_active_post_types() : [ 'post', 'page' ];
	$active_archive_options  = function_exists( 'smg_get_active_archive_options' ) ? smg_get_active_archive_options() : [];
	$theme                   = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class             = 'dark' === $theme ? 'smg-dark-theme' : 'smg-light-theme';
	$is_gemini_ready         = smg_active_ai_ready();
	$tutorial_url            = smg_get_tutorial_video_url( 'metadata' );
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>
		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'Metadata SEO', 'seo-magico' ); ?></h1>
			<div class="smg-header-controls">
				<a href="<?php echo esc_url( $tutorial_url ); ?>" class="button button-secondary smg-tutorial-link smg-header-tutorial-link" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch video tutorial', 'seo-magico' ); ?></a>
				<?php
				$icon_svg = 'dark' === $theme ? 'sun.svg' : 'moon.svg';
				$base_url = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__, 2 ) );
				$icon_url = $base_url . 'assets/images/' . $icon_svg;
				?>
				<button class="smg-theme-switcher" id="smg-theme-toggle" title="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" type="button">
					<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" width="20" height="20">
				</button>
			</div>
		</div>
		<?php
		if ( ! $is_gemini_ready ) {
			smg_render_gemini_api_onboarding_notice();
			smg_render_manual_edit_gemini_notice( true );
		}
		?>
		<div class="smg-card">
			<div class="smg-toolbar">
				<div class="alignleft actions bulkactions">
					<label for="bulk-action-selector-top" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'seo-magico' ); ?></label>
					<select name="action" id="smg-bulk-action-selector">
						<option value="-1"><?php esc_html_e( 'Bulk actions', 'seo-magico' ); ?></option>
						<option value="generate_seo" <?php disabled( ! $is_gemini_ready ); ?>><?php esc_html_e( 'Generate SEO with AI', 'seo-magico' ); ?></option>
					</select>
					<input type="submit" id="smg-doaction" class="button action" value="<?php esc_attr_e( 'Apply', 'seo-magico' ); ?>">
				</div>

				<div class="search-box smg-posts-search-box">
					<label class="screen-reader-text" for="smg-metadata-search-input"><?php esc_html_e( 'Search Posts:', 'seo-magico' ); ?></label>
					<input type="search" id="smg-metadata-search-input" name="s" value="" placeholder="<?php esc_attr_e( 'Search by title...', 'seo-magico' ); ?>">
				</div>

				<div class="smg-filter-buttons">
					<button type="button" class="smg-filter-button active" data-post-type="all"><?php esc_html_e( 'All', 'seo-magico' ); ?></button>
					<?php
					if ( ! empty( $active_post_types_slugs ) ) {
						foreach ( $active_post_types_slugs as $post_type_slug ) :
							$post_type_obj = get_post_type_object( $post_type_slug );
							if ( $post_type_obj ) :
								?>
								<button type="button" class="smg-filter-button" data-post-type="<?php echo esc_attr( $post_type_obj->name ); ?>"><?php echo esc_html( $post_type_obj->labels->name ); ?></button>
								<?php
							endif;
						endforeach;
					}
					?>
					<?php if ( in_array( 'category', $active_archive_options, true ) ) : ?>
						<button class="smg-filter-button" data-post-type="archive_category"><?php esc_html_e( 'Categories', 'seo-magico' ); ?></button>
					<?php endif; ?>
					<?php if ( in_array( 'post_tag', $active_archive_options, true ) ) : ?>
						<button class="smg-filter-button" data-post-type="archive_post_tag"><?php esc_html_e( 'Tags', 'seo-magico' ); ?></button>
					<?php endif; ?>
					<?php if ( in_array( 'custom_taxonomies', $active_archive_options, true ) ) : ?>
						<button class="smg-filter-button" data-post-type="archive_taxonomies"><?php esc_html_e( 'Taxonomies', 'seo-magico' ); ?></button>
					<?php endif; ?>
					<?php if ( in_array( 'author', $active_archive_options, true ) ) : ?>
						<button class="smg-filter-button" data-post-type="archive_authors"><?php esc_html_e( 'Authors', 'seo-magico' ); ?></button>
					<?php endif; ?>
				</div>
			</div>

			<table class="wp-list-table widefat fixed striped" id="smg-posts-table">
				<thead>
					<tr>
						<th id="cb" class="manage-column column-cb check-column"><input id="cb-select-all-1" type="checkbox"></th>
						<th class="smg-col-id">ID</th>
						<th class="manage-column column-primary sortable asc" data-sort-by="title"><a href="#"><span><?php esc_html_e( 'Title', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
						<th class="manage-column sortable asc sorted smg-col-coverage" data-sort-by="coverage"><a href="#"><span><?php esc_html_e( 'SEO Coverage', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
						<th class="manage-column smg-col-actions"><?php esc_html_e( 'Actions', 'seo-magico' ); ?></th>
					</tr>
				</thead>
				<tbody id="smg-posts-table-body"></tbody>
			</table>
			<div id="smg-posts-pagination" class="tablenav bottom"></div>
		</div>
		<div id="smg-notification-container"></div>
		<?php smg_render_modal_html(); ?>
		<?php
		if ( function_exists( 'smg_render_footer_review_banner' ) ) {
			smg_render_footer_review_banner(); }
		?>
	</div>
	<?php
}
// ==========================================================
// Función para renderizar la página de Multimedia SEO (Media)
// ==========================================================
function smg_render_media_page() {
	$theme       = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class = 'dark' === $theme ? 'smg-dark-theme' : 'smg-light-theme';
	$is_gemini_ready = smg_active_ai_ready();
	$tutorial_url = smg_get_tutorial_video_url( 'media' );
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>
		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'Multimedia SEO', 'seo-magico' ); ?></h1>
			<div class="smg-header-controls">
				<a href="<?php echo esc_url( $tutorial_url ); ?>" class="button button-secondary smg-tutorial-link smg-header-tutorial-link" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch video tutorial', 'seo-magico' ); ?></a>
				<?php
				$icon_svg = 'dark' === $theme ? 'sun.svg' : 'moon.svg';
				$base_url = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__, 2 ) );
				$icon_url = $base_url . 'assets/images/' . $icon_svg;
				?>
				<button class="smg-theme-switcher" id="smg-theme-toggle" title="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" type="button">
					<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" width="20" height="20">
				</button>
			</div>
		</div>
		<?php
		if ( ! $is_gemini_ready ) {
			smg_render_gemini_api_onboarding_notice();
			smg_render_manual_edit_gemini_notice();
		}
		?>

		<div class="smg-card">
			<div class="smg-toolbar">
				<div class="alignleft actions bulkactions">
					<label for="bulk-action-selector-top" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'seo-magico' ); ?></label>
					<select name="action" id="smg-bulk-action-selector">
						<option value="-1"><?php esc_html_e( 'Bulk actions', 'seo-magico' ); ?></option>
						<option value="generate_seo" <?php disabled( ! $is_gemini_ready ); ?>><?php esc_html_e( 'Generate SEO with AI', 'seo-magico' ); ?></option>
					</select>
					<input type="submit" id="smg-doaction" class="button action" value="<?php esc_attr_e( 'Apply', 'seo-magico' ); ?>">
				</div>

				
				<div class="search-box smg-media-search-box">
					<label class="screen-reader-text" for="smg-media-search-input"><?php esc_html_e( 'Search Media:', 'seo-magico' ); ?></label>
					<input type="search" id="smg-media-search-input" name="s" value="" placeholder="<?php esc_attr_e( 'Search...', 'seo-magico' ); ?>">
				</div>
				

			</div>

			<table class="wp-list-table widefat fixed striped" id="smg-media-table">
				<thead>
					<tr>
						<th id="cb" class="manage-column column-cb check-column"><input id="cb-select-all-1" type="checkbox"></th>
						<th class="smg-col-thumb"><?php esc_html_e( 'Thumbnail', 'seo-magico' ); ?></th>
						<th class="manage-column column-primary sortable asc" data-sort-by="title"><a href="#"><span><?php esc_html_e( 'File Title', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
						<th class="manage-column sortable asc sorted smg-col-coverage" data-sort-by="coverage"><a href="#"><span><?php esc_html_e( 'SEO Coverage', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
						<th class="smg-col-actions"><?php esc_html_e( 'Actions', 'seo-magico' ); ?></th>
					</tr>
				</thead>
				<tbody id="smg-media-table-body"></tbody>
			</table>
			<div id="smg-media-pagination" class="tablenav bottom"></div>
		</div>
		<div id="smg-notification-container"></div>
		<?php smg_render_modal_html(); ?>
		<?php
		if ( function_exists( 'smg_render_footer_review_banner' ) ) {
			smg_render_footer_review_banner(); }
		?>
	</div>
	<?php
}

// ==========================================================
// Función para renderizar el HTML base del Modal
// ==========================================================
function smg_render_modal_html() {
	?>
	<div id="smg-modal-editor" class="smg-modal">
		<div class="smg-modal-content">
			<div class="smg-modal-header">
				<h2 id="smg-modal-title"><?php esc_html_e( 'Editing Metadata', 'seo-magico' ); ?></h2>
				<button class="smg-modal-close">&times;</button>
			</div>
			<div class="smg-modal-body" id="smg-modal-body">
				<p class="smg-loading-indicator"><?php esc_html_e( 'Loading...', 'seo-magico' ); ?></p>
			</div>
			<div class="smg-modal-footer">
				<button class="button smg-modal-cancel"><?php esc_html_e( 'Cancel', 'seo-magico' ); ?></button>
				<button class="button-primary smg-modal-save smg-button-gradient"><?php esc_html_e( 'Save Changes', 'seo-magico' ); ?></button>
			</div>
		</div>
	</div>
	<?php
}

// ==========================================================
// Función para renderizar la página del Asistente de Contenido
// ==========================================================
function smg_render_assistant_page() {
	$theme       = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class = 'dark' === $theme ? 'smg-dark-theme' : 'smg-light-theme';
	$post_id     = isset( $_GET['load_post_id'] ) ? absint( wp_unslash( $_GET['load_post_id'] ) ) : 0;

	$initial_title       = '';
	$initial_post_type   = '';
	$initial_content     = '';
	$initial_image_id    = 0;
	$initial_image_url   = '';
	$initial_image_width = 0;
	$initial_block_map   = null;

	// Preload the selected post on the initial PHP render. This makes Site
	// Health's Edit action reliable even when TinyMCE takes longer to initialize
	// or the browser delays the follow-up AJAX request.
	if ( $post_id > 0 && current_user_can( 'edit_post', $post_id ) ) {
		$initial_post       = get_post( $post_id );
		$allowed_post_types = function_exists( 'smg_get_assistant_allowed_post_types' )
			? array_map( 'sanitize_key', (array) smg_get_assistant_allowed_post_types() )
			: [ 'post', 'page' ];

		if ( $initial_post && in_array( $initial_post->post_type, $allowed_post_types, true ) ) {
			$initial_title    = $initial_post->post_title;
			$initial_post_type = $initial_post->post_type;
			$assistant_handler = $GLOBALS['smg_ajax_assistant_handler'] ?? null;
			if ( $assistant_handler instanceof SMG_Ajax_Assistant_Handler ) {
				$assistant_state   = $assistant_handler->get_gutenberg_assistant_state( $initial_post->post_content, $post_id );
				$initial_content   = $assistant_state['content'];
				$initial_block_map = $assistant_state['block_map'];
			} else {
				$initial_content = $initial_post->post_content;
			}
			$initial_image_id = get_post_thumbnail_id( $post_id );

			if ( $initial_image_id ) {
				$initial_image_url = wp_get_attachment_image_url( $initial_image_id, 'thumbnail' );
				$image_meta        = wp_get_attachment_metadata( $initial_image_id );
				if ( is_array( $image_meta ) && isset( $image_meta['width'] ) ) {
					$initial_image_width = absint( $image_meta['width'] );
				}
			}
		} else {
			$post_id = 0;
		}
	} else {
		$post_id = 0;
	}

	// Use the same allowed types as the assistant's server-side capability check.
	$assistant_types = function_exists( 'smg_get_assistant_allowed_post_types' ) ? smg_get_assistant_allowed_post_types() : [ 'post', 'page' ];
	$assistant_type_options = [];
	$creatable_types = [];
	foreach ( $assistant_types as $type_slug ) {
		$type_object = get_post_type_object( $type_slug );
		if ( ! $type_object || in_array( $type_slug, [ 'product', 'attachment' ], true ) ) { continue; }
		$create_cap = $type_object->cap->create_posts ?? $type_object->cap->edit_posts;
		$can_create = current_user_can( $create_cap ) && post_type_supports( $type_slug, 'editor' ) && post_type_supports( $type_slug, 'title' );
		$assistant_type_options[ $type_slug ] = [ 'label' => $type_object->labels->singular_name, 'can_create' => $can_create ];
		if ( $can_create ) { $creatable_types[] = $type_slug; }
	}
	$selected_assistant_type = $initial_post_type ?: ( in_array( 'post', $creatable_types, true ) ? 'post' : ( $creatable_types[0] ?? '' ) );

	$is_gemini_ready = smg_active_ai_ready();
	$docs_url        = function_exists( 'smg_get_pro_upgrade_url' ) ? smg_get_pro_upgrade_url() : 'https://seomagic.click/pricing/';

	// --- DETECCIÓN PRO ---
	$is_pro = smg_is_pro_active();

	// Variable mágica: Si no es PRO, esto valdrá 'disabled'
	$disabled_attr = $is_pro ? '' : 'disabled';

	// HTML del aviso para reutilizar
	$pro_overlay_html = '';

	// CSS PARA "NEUTRALIZAR" LA LISTA VISUALMENTE
	if ( ! $is_pro ) {
		$pro_overlay_html = '<div class="smg-pro-overlay smg-pro-overlay--assistant"><a href="' . esc_url( $docs_url ) . '" class="smg-pro-inline-cta" target="_blank" rel="noopener noreferrer">' . esc_html__( 'See SEO Magic Pro', 'seo-magico' ) . '</a></div>';

	}

	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>

		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'AI Content Assistant', 'seo-magico' ); ?></h1>
			<?php if ( function_exists( 'smg_assistant_v2_qa_enabled' ) && smg_assistant_v2_qa_enabled() ) : ?>
				<p class="description"><?php esc_html_e( 'Optimize reviews the structure and rewrites the selected content. Review the result before saving.', 'seo-magico' ); ?></p>
			<?php endif; ?>
			<div class="smg-header-controls">
				<?php
				$icon_svg = ( 'dark' === $theme ) ? 'sun.svg' : 'moon.svg';
				$icon_url = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL . 'assets/images/' . $icon_svg : '';
				?>
				<button class="smg-theme-switcher" id="smg-theme-toggle" title="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" type="button">
					<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" width="20" height="20">
				</button>
			</div>
		</div>

		<div id="smg-notification-container"></div>
		<?php
		if ( ! $is_gemini_ready ) {
			smg_render_gemini_api_onboarding_notice();
		}
		?>

		<div class="<?php echo $is_gemini_ready ? '' : 'smg-gemini-gated-content'; ?>">
		<div class="smg-card" id="smg-assistant-main-card" data-initial-post-id="<?php echo esc_attr( $post_id ); ?>">
			<script type="application/json" id="smg-initial-gutenberg-block-map"><?php echo wp_json_encode( $initial_block_map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
			<div class="smg-processing-overlay">
				<div class="smg-processing-content">
					<span class="dashicons dashicons-update smg-spin"></span>
					<p class="smg-processing-main-text"><?php esc_html_e( 'Optimizing with AI...', 'seo-magico' ); ?></p>
					<p class="smg-processing-sub-text"><?php esc_html_e( 'Please wait a moment, the AI is working.', 'seo-magico' ); ?></p>
				</div>
			</div>

			<h2 class="smg-card-title-no-margin"><?php esc_html_e( 'Content Editor & Optimizer', 'seo-magico' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Write new content or load an existing post. Use the panel on the right to analyze and optimize it in real-time.', 'seo-magico' ); ?></p>

			<div class="smg-assistant-layout">

				<div class="smg-assistant-main-column">

					<div class="smg-field-group">
						<label for="smg-assistant-post-type" class="smg-label-strong"><?php esc_html_e( 'Content Type', 'seo-magico' ); ?></label>
						<select id="smg-assistant-post-type" class="large-text" <?php disabled( $post_id > 0 ); ?>>
							<?php if ( '' === $selected_assistant_type ) : ?><option value="" selected disabled>—</option><?php endif; ?>
							<?php foreach ( $assistant_type_options as $type_slug => $type_option ) : ?>
								<option value="<?php echo esc_attr( $type_slug ); ?>" <?php selected( $selected_assistant_type, $type_slug ); ?> <?php disabled( ! $type_option['can_create'] && $post_id === 0 ); ?>><?php echo esc_html( $type_option['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="smg-field-group">
						<label for="smg-assistant-title" class="smg-label-strong"><?php esc_html_e( 'Post Title', 'seo-magico' ); ?></label>
						<input type="text" id="smg-assistant-title" class="large-text" value="<?php echo esc_attr( $initial_title ); ?>">
					</div>

					<div class="smg-field-group smg-editor-field-group">
						<div class="smg-editor-label-bar">
							<label class="smg-label-strong"><?php esc_html_e( 'Post Content', 'seo-magico' ); ?></label>
							<div id="smg-word-count-wrapper" class="smg-word-counter">
								<span id="smg-assistant-word-count">0 <?php esc_html_e( 'words', 'seo-magico' ); ?></span>
								<span id="smg-word-count-success"></span>
							</div>
						</div>
						<div id="smg-main-editor-container">
							<?php wp_editor( $initial_content, 'smg-assistant-content', [ 'textarea_rows' => 25 ] ); ?>
						</div>
					</div>

					<div class="smg-card smg-pro-feature-card smg-link-assistant-wrapper-card <?php echo $is_pro ? '' : 'disabled'; ?>">
						<h3 class="smg-card-title-no-margin"><?php esc_html_e( 'Link Assistant', 'seo-magico' ); ?><span class="smg-pro-label">PRO</span></h3>
						<p class="description smg-card-description-inline"><?php esc_html_e( 'Find and insert internal/external links without leaving the assistant.', 'seo-magico' ); ?></p>

						<div id="smg-link-assistant" 
							 class="smg-link-assistant-widget"
							 data-smg-link-assistant="1"
							 data-post-id="<?php echo esc_attr( $post_id ); ?>" 
							 data-nonce="<?php echo esc_attr( wp_create_nonce( 'smg_link_assistant_nonce' ) ); ?>"> 
							
							<button type="button" class="button smg-button-gradient smg-la-analyze" <?php echo esc_attr( $disabled_attr ); ?>>
								<?php esc_html_e( 'Analyze Links', 'seo-magico' ); ?>
							</button>
							<div class="smg-la-loader" style="display:none;"><?php esc_html_e( 'Analyzing...', 'seo-magico' ); ?></div>
							<div class="smg-la-results"></div>
						</div>

						<p class="description"><?php esc_html_e( 'Note: Uses the same suggestions engine as Auto-Linking.', 'seo-magico' ); ?></p>
						<?php echo wp_kses_post( $pro_overlay_html ); ?>
					</div>

				</div>
				<div class="smg-assistant-sidebar-column">

					 <div class="smg-field-group smg-field-group-image-upload">
						<label class="smg-label-strong"><?php esc_html_e( 'Featured Image', 'seo-magico' ); ?></label>
						<div id="smg-assistant-image-preview-wrapper" data-initial-image-width="<?php echo esc_attr( $initial_image_width ); ?>">
							<div id="smg-assistant-image-preview">
								<?php if ( $initial_image_id && $initial_image_url ) : ?>
									<img src="<?php echo esc_url( $initial_image_url ); ?>" alt="<?php esc_attr_e( 'Featured image preview', 'seo-magico' ); ?>" class="smg-assistant-preview-image">
								<?php endif; ?>
							</div>
							<button type="button" class="button" id="smg-assistant-select-image" style="<?php echo esc_attr( $initial_image_id ? 'display:none;' : '' ); ?>"><?php esc_html_e( 'Select or Upload Image', 'seo-magico' ); ?></button>
							<button type="button" class="button button-link-delete" id="smg-assistant-remove-image" style="<?php echo esc_attr( $initial_image_id ? '' : 'display:none;' ); ?>"><?php esc_html_e( 'Remove Image', 'seo-magico' ); ?></button>
							<p id="smg-assistant-image-feedback" class="description"></p>
							<ul id="smg-image-checklist" class="smg-seo-checklist">
								<li id="check-image-size"><?php esc_html_e( 'Image size > 1200px', 'seo-magico' ); ?></li>
							</ul>
						</div>
						<input type="hidden" id="smg-assistant-image-id" value="<?php echo esc_attr( $initial_image_id ); ?>">
					</div>

					<div class="smg-card smg-pro-feature-card <?php echo $is_pro ? '' : 'disabled'; ?>" >
						<h3 class="smg-card-title-no-margin"><?php esc_html_e( 'SEO Analysis', 'seo-magico' ); ?><span class="smg-pro-label">PRO</span></h3>

						<div class="smg-field-group">
							<label for="smg_prompt_context" class="smg-label-strong"><?php esc_html_e( 'Extra Prompt Context (Optional)', 'seo-magico' ); ?></label>
							<textarea id="smg_prompt_context" class="large-text" rows="2" placeholder="<?php esc_attr_e( 'e.g., Mention this article is for beginners.', 'seo-magico' ); ?>" <?php echo esc_attr( $disabled_attr ); ?>></textarea>
						</div>

						<div class="smg-field-group smg-field-group-keyword">
							<label for="smg_focus_keyword" class="smg-label-strong"><?php esc_html_e( 'Focus Keyword', 'seo-magico' ); ?></label>
							<div class="smg-input-wrapper">
								<input type="text" id="smg_focus_keyword" name="focus_keyword" class="large-text" maxlength="200" value="<?php echo esc_attr( $post_id > 0 ? (string) get_post_meta( $post_id, '_smg_assistant_focus_keyword', true ) : '' ); ?>" placeholder="<?php esc_attr_e( 'Write or generate a keyword...', 'seo-magico' ); ?>" <?php echo esc_attr( $disabled_attr ); ?>>
								<button id="smg-suggest-keyword-btn" class="button" title="<?php esc_attr_e( 'Suggest Keyword with AI', 'seo-magico' ); ?>" <?php echo esc_attr( $disabled_attr ); ?>><span class="dashicons dashicons-superhero-alt"></span></button>
							</div>
							
							<div id="smg-secondary-keywords-container">
								<label class="smg-label-secondary"><?php esc_html_e( 'Related Keywords:', 'seo-magico' ); ?></label>
								<div id="smg-secondary-keywords-list">
								</div>
							</div>
						</div>

						<ul id="smg-seo-checklist" class="smg-seo-checklist">
							<li id="check-title"><?php esc_html_e( 'Keyword in Title', 'seo-magico' ); ?></li>
							<li id="check-title-content-coherence"><?php esc_html_e( 'Title words in content', 'seo-magico' ); ?></li>
							<li id="check-content-start"><?php esc_html_e( 'Keyword at beginning of content', 'seo-magico' ); ?></li>
							<li id="check-headings"><?php esc_html_e( 'Keyword in subheadings', 'seo-magico' ); ?></li>
							<li id="check-content-length"><?php esc_html_e( 'Content length', 'seo-magico' ); ?></li>
							<li id="check-internal-links"><?php esc_html_e( 'Internal links', 'seo-magico' ); ?></li>
							<li id="check-external-links"><?php esc_html_e( 'External links', 'seo-magico' ); ?></li>
							<li id="check-subheading-dist"><?php esc_html_e( 'Subheading distribution', 'seo-magico' ); ?></li>
						</ul>
						<?php echo wp_kses_post( $pro_overlay_html ); ?>
					</div>

					<div class="smg-card smg-pro-feature-card <?php echo $is_pro ? '' : 'disabled'; ?>" >
						<h3 class="smg-card-title-no-margin"><?php esc_html_e( 'AI Content Tools', 'seo-magico' ); ?><span class="smg-pro-label">PRO</span></h3>
						<p class="description smg-card-description-inline smg-ai-tools-description"><?php esc_html_e( 'Generate structured data without modifying your content.', 'seo-magico' ); ?></p>

						<div class="smg-field-group smg-field-group-schema-select">
							<label for="smg-schema-type-selector" class="smg-label-strong"><?php esc_html_e( 'Schema Type', 'seo-magico' ); ?></label>
							<select id="smg-schema-type-selector" class="large-text" <?php echo esc_attr( $disabled_attr ); ?>>
								<option value="auto"><?php esc_html_e( 'Auto-Detect Type', 'seo-magico' ); ?></option>
								<option value="Article"><?php esc_html_e( 'Article', 'seo-magico' ); ?></option>
								<option value="BlogPosting"><?php esc_html_e( 'BlogPosting', 'seo-magico' ); ?></option>
								<option value="NewsArticle"><?php esc_html_e( 'NewsArticle', 'seo-magico' ); ?></option>
								<option value="FAQPage"><?php esc_html_e( 'FAQPage', 'seo-magico' ); ?></option>
								<option value="HowTo"><?php esc_html_e( 'HowTo', 'seo-magico' ); ?></option>
								<option value="Recipe"><?php esc_html_e( 'Recipe', 'seo-magico' ); ?></option>
								<option value="Product"><?php esc_html_e( 'Product', 'seo-magico' ); ?></option>
								<option value="Person"><?php esc_html_e( 'Person (Biography)', 'seo-magico' ); ?></option>
								<option value="LocalBusiness"><?php esc_html_e( 'LocalBusiness', 'seo-magico' ); ?></option>
							</select>
						</div>

						<div class="smg-ai-tools-buttons">
							<button id="smg-generate-schema-btn" class="button button-secondary" <?php echo esc_attr( $disabled_attr ); ?>>
								<span class="dashicons dashicons-media-text"></span> <?php esc_html_e( 'Generate Smart Schema', 'seo-magico' ); ?>
							</button>
							<button id="smg-generate-faq-btn" class="button button-secondary" <?php echo esc_attr( $disabled_attr ); ?>>
								<span class="dashicons dashicons-format-chat"></span> <?php esc_html_e( 'Generate FAQs', 'seo-magico' ); ?>
							</button>
						</div>
						<div id="smg-ai-tools-results"></div>
						<?php echo wp_kses_post( $pro_overlay_html ); ?>
					</div>

				</div>
			</div>
            <p class="description"><strong><?php esc_html_e( 'AI Provider', 'seo-magico' ); ?>:</strong> <?php echo esc_html( smg_ai_setup_provider() === 'openrouter' ? 'OpenRouter' : 'Google Gemini' ); ?> &nbsp;·&nbsp; <strong><?php esc_html_e( 'AI Model', 'seo-magico' ); ?>:</strong> <code><?php echo esc_html( smg_get_action_ai_model( 'content_assistant' ) ); ?></code></p>
			<div id="smg-step-1-controls">
				<button type="button" id="smg-assistant-save-button" class="button button-secondary">
					<?php echo $post_id > 0 ? esc_html__( 'Update Post & Continue', 'seo-magico' ) : esc_html__( 'Save as Draft & Continue', 'seo-magico' ); ?>
				</button>
				
				<button type="button" id="smg-assistant-optimize-button" class="smg-button-gradient">
					<img src="<?php echo esc_url( ( defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__, 2 ) ) ) . 'assets/images/icon-white.svg' ); ?>" alt="Logo" class="smg-button-icon-logo"> 
					<?php esc_html_e( 'Optimize Content & Review Metadata', 'seo-magico' ); ?>
				</button>
			</div>

			<?php if ( ( ! defined( 'SMG_VNEXT_RELEASE_PACKAGE' ) || SMG_VNEXT_RELEASE_PACKAGE !== true ) && current_user_can( 'manage_options' ) && isset( $_GET['smg_qa'] ) && is_string( $_GET['smg_qa'] ) && '1' === wp_unslash( $_GET['smg_qa'] ) ) : ?>
				<div id="smg-assistant-qa-tools" style="margin-top:12px;">
				<label><input type="checkbox" id="smg-assistant-qa-diagnostics" /> <?php esc_html_e( 'Enable QA details for this Optimize request only (admin)', 'seo-magico' ); ?></label>
				<button type="button" class="button button-small" id="smg-assistant-inspect-source" style="margin-left:10px;"><?php esc_html_e( 'Check source without AI', 'seo-magico' ); ?></button>
				<pre id="smg-assistant-source-check-result" style="display:none;white-space:pre-wrap;overflow-wrap:anywhere;"></pre>
			</div>
			<?php endif; ?>
			<div id="smg-step-2-fields"></div>
		</div>

		<div class="smg-card" id="smg-assistant-post-loader">
	<h2><?php esc_html_e( 'Load an Existing Post to Edit', 'seo-magico' ); ?></h2>
	<p class="description smg-assistant-loader-note"><?php esc_html_e( 'The Content Assistant loads editable posts and pages. Categories, tags and authors are managed from Metadata SEO; products are optimized from the WooCommerce Pro tools.', 'seo-magico' ); ?></p>
	<div class="smg-toolbar smg-assistant-loader-toolbar" id="smg-assistant-toolbar">
		<div class="smg-assistant-loader-controls">
			<div class="smg-assistant-search-control">
				<label class="smg-filter-group-label" for="smg-assistant-search-input"><?php esc_html_e( 'Search Posts:', 'seo-magico' ); ?></label>
				<input type="search" id="smg-assistant-search-input" name="s" value="" placeholder="<?php esc_attr_e( 'Search by title...', 'seo-magico' ); ?>">
			</div>

			<div class="smg-filter-group smg-filter-group-types">
				<span class="smg-filter-group-label"><?php esc_html_e( 'Content type', 'seo-magico' ); ?></span>
				<div class="smg-filter-buttons">
					<button type="button" class="smg-filter-button active" data-post-type="all"><?php esc_html_e( 'All', 'seo-magico' ); ?></button>
					<?php
					$active_post_types_slugs = function_exists( 'smg_get_assistant_allowed_post_types' ) ? smg_get_assistant_allowed_post_types() : [ 'post', 'page' ];
					if ( ! empty( $active_post_types_slugs ) ) {
						foreach ( $active_post_types_slugs as $post_type_slug ) :
							$post_type_obj = get_post_type_object( $post_type_slug );
							if ( $post_type_obj ) :
								?>
								<button type="button" class="smg-filter-button" data-post-type="<?php echo esc_attr( $post_type_obj->name ); ?>">
									<?php echo esc_html( $post_type_obj->labels->name ); ?>
								</button>
								<?php
							endif;
						endforeach;
					}
					?>
				</div>
			</div>

			<div class="smg-filter-group smg-filter-group-status">
				<span class="smg-filter-group-label"><?php esc_html_e( 'Status', 'seo-magico' ); ?></span>
				<div class="smg-filter-buttons smg-status-filter-buttons">
					<button type="button" class="smg-filter-button active" data-post-status="all"><?php esc_html_e( 'All statuses', 'seo-magico' ); ?></button>
					<button type="button" class="smg-filter-button" data-post-status="publish"><?php esc_html_e( 'Published', 'seo-magico' ); ?></button>
					<button type="button" class="smg-filter-button" data-post-status="draft"><?php esc_html_e( 'Draft', 'seo-magico' ); ?></button>
					<button type="button" class="smg-filter-button" data-post-status="pending"><?php esc_html_e( 'Pending', 'seo-magico' ); ?></button>
					<button type="button" class="smg-filter-button" data-post-status="future"><?php esc_html_e( 'Scheduled', 'seo-magico' ); ?></button>
					<button type="button" class="smg-filter-button" data-post-status="private"><?php esc_html_e( 'Private', 'seo-magico' ); ?></button>
				</div>
			</div>
		</div>
	</div>

	<table class="wp-list-table widefat fixed striped" id="smg-posts-table-assistant">
		<thead>
			<tr>
				<th class="manage-column column-primary sortable asc" data-sort-by="title"><a href="#"><span><?php esc_html_e( 'Title', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
				<th class="manage-column sortable asc smg-col-word-count" data-sort-by="word_count"><a href="#"><span><?php esc_html_e( 'Words', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
				<th class="smg-col-actions"><?php esc_html_e( 'Actions', 'seo-magico' ); ?></th>
			</tr>
		</thead>
		<tbody id="smg-posts-table-body-assistant"></tbody>
	</table>
	<div id="smg-posts-pagination-assistant" class="tablenav bottom"></div>
</div>
		</div>

		<?php
		if ( function_exists( 'smg_render_footer_review_banner' ) ) {
			smg_render_footer_review_banner(); }
		?>
	</div>
	<?php
}


// ==========================================================
// Función para renderizar la página de Auto-Linking
// ==========================================================
function smg_render_auto_linking_page() {
	$theme       = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class = 'dark' === $theme ? 'smg-dark-theme' : 'smg-light-theme';
	$is_gemini_ready = smg_active_ai_ready();

	// --- INICIO DE LA MODIFICACIÓN (Proteger página PRO) ---
	if ( ! smg_is_pro_active() ) {
		?>
		<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
			<?php
			if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
				smg_render_plugin_header_banner(); }
			?>
			<?php
			if ( ! $is_gemini_ready ) {
				smg_render_gemini_api_onboarding_notice();
			}
			?>
			<?php smg_render_pro_upsell_notice( __( 'Auto-Linking Assistant', 'seo-magico' ) ); ?>
		</div>
		<?php
		return; // Detener la renderización aquí
	}
	// --- FIN DE LA MODIFICACIÓN ---
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>
		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'Auto-Linking Assistant', 'seo-magico' ); ?><span class="smg-pro-label">PRO</span></h1>
			<div class="smg-header-controls">
				<?php
				$icon_svg = 'dark' === $theme ? 'sun.svg' : 'moon.svg';
				$base_url = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__, 2 ) );
				$icon_url = $base_url . 'assets/images/' . $icon_svg;
				?>
				<button class="smg-theme-switcher" id="smg-theme-toggle" title="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" type="button">
					<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" width="20" height="20">
				</button>
			</div>
		</div>
		<div>
		<p><?php esc_html_e( 'Find internal links using published content on your site. Local mode does not need Gemini or Google Search.', 'seo-magico' ); ?></p>
		<p><label for="smg-linking-mode"><?php esc_html_e( 'Suggestion mode:', 'seo-magico' ); ?></label>
		<select id="smg-linking-mode">
			<option value="local" selected><?php esc_html_e( 'Local internal links (no API)', 'seo-magico' ); ?></option>
			<option value="ai" <?php disabled( ! $is_gemini_ready ); ?>><?php esc_html_e( 'AI suggestions (optional external search if configured)', 'seo-magico' ); ?></option>
		</select></p>
		<div class="smg-card">
			<div class="smg-toolbar">
				<div class="search-box smg-autolink-search-box">
					<label class="screen-reader-text" for="smg-autolinking-search-input"><?php esc_html_e( 'Search Posts:', 'seo-magico' ); ?></label>
					<input type="search" id="smg-autolinking-search-input" name="s" value="" placeholder="<?php esc_attr_e( 'Search by title...', 'seo-magico' ); ?>">
				</div>
				<div class="smg-filter-buttons">
					<button type="button" class="smg-filter-button active" data-post-type="all"><?php esc_html_e( 'All', 'seo-magico' ); ?></button>
					<?php
					if ( function_exists( 'smg_get_active_post_types' ) ) {
						$active_post_types_slugs = smg_get_active_post_types();
						if ( ! empty( $active_post_types_slugs ) ) {
							foreach ( $active_post_types_slugs as $post_type_slug ) :
								$post_type_obj = get_post_type_object( $post_type_slug );
								if ( $post_type_obj ) :
									?>
									<button type="button" class="smg-filter-button" data-post-type="<?php echo esc_attr( $post_type_obj->name ); ?>"><?php echo esc_html( $post_type_obj->labels->name ); ?></button>
									<?php
								endif;
							endforeach;
						}
					}
					?>
				</div>
			</div>

			<table class="wp-list-table widefat fixed striped" id="smg-autolinking-table">
				<thead>
					<tr>
						
						<th class="manage-column column-primary sortable asc" data-sort-by="title"><a href="#"><span><?php esc_html_e( 'Title', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
						<th class="manage-column sortable asc smg-col-autolink-words" data-sort-by="word_count"><a href="#"><span><?php esc_html_e( 'Words', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
						<th class="manage-column sortable asc smg-col-autolink-internal" data-sort-by="internal_link_count"><a href="#"><span class="dashicons dashicons-admin-links"></span> <span><?php esc_html_e( 'Internal', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
						<th class="manage-column sortable asc smg-col-autolink-external" data-sort-by="external_link_count"><a href="#"><span class="dashicons dashicons-external"></span> <span><?php esc_html_e( 'External', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
						<th class="manage-column smg-col-autolink-actions"><?php esc_html_e( 'Actions', 'seo-magico' ); ?></th>
					   
					</tr>
				</thead>
				<tbody id="smg-autolinking-table-body"></tbody>
			</table>
			<div id="smg-autolinking-pagination" class="tablenav bottom"></div>
		</div>
		</div>

		<div id="smg-notification-container"></div>
		<?php
		if ( function_exists( 'smg_render_footer_review_banner' ) ) {
			smg_render_footer_review_banner(); }
		?>
	</div>
	<?php
}
// ==========================================================
// Función para renderizar la página de Ajustes
// ==========================================================
function smg_render_settings_page() {
	$ai_setup = smg_ai_setup_provider();

	// --- INICIO DE LA MODIFICACIÓN (Comprobación de licencia) ---
	$is_pro          = smg_is_pro_active();
	$is_gemini_ready = smg_active_ai_ready();
	$is_openrouter_ready = smg_active_ai_ready();
	$is_provider_ready = 'openrouter' === $ai_setup ? $is_openrouter_ready : $is_gemini_ready;
	$docs_url        = function_exists( 'smg_get_pro_upgrade_url' ) ? smg_get_pro_upgrade_url() : 'https://seomagic.click/pricing/';
	// --- FIN DE LA MODIFICACIÓN ---

	$theme       = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class = 'dark' === $theme ? 'smg-dark-theme' : 'smg-light-theme';
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>

		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'Settings', 'seo-magico' ); ?></h1>
			<div class="smg-header-controls">
				<button type="submit" form="smg-settings-form" class="smg-button-gradient">
					<span class="dashicons dashicons-saved smg-button-icon"></span> <?php esc_html_e( 'Save Changes', 'seo-magico' ); ?>
				</button>
					<?php
					$icon_svg = 'dark' === $theme ? 'sun.svg' : 'moon.svg';
					$base_url = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__, 2 ) );
					$icon_url = $base_url . 'assets/images/' . $icon_svg;
					?>
				<button class="smg-theme-switcher" id="smg-theme-toggle" title="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" type="button">
					<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" width="20" height="20">
				</button>
			</div>
		</div>

		<?php

		if ( isset( $_GET['settings-updated'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) ) {
			add_settings_error(
				'smg_settings_messages',
				'smg_settings_saved',
				__( 'Settings saved.', 'seo-magico' ),
				'updated'
			);
		}
		// Renderiza cualquier mensaje acumulado
		settings_errors( 'smg_settings_messages' );
		?>
		<?php smg_render_ai_setup_selector( 'smg-settings' ); ?>

		<?php
		if ( 'gemini' === $ai_setup && ! $is_provider_ready ) {
			smg_render_gemini_api_onboarding_notice( '#smg_gemini_api_key_setup', __( 'Set Up Gemini API', 'seo-magico' ), true );
		}
		?>
		 
		<?php if ( isset( $_GET['smg_import_success'] ) ) : ?>
			<div class="notice notice-success is-dismissible smg-notice-success"><p><strong><?php esc_html_e( 'Settings imported successfully.', 'seo-magico' ); ?></strong></p></div>
		<?php elseif ( isset( $_GET['smg_import_error'] ) ) : ?>
			<div class="notice notice-error is-dismissible smg-notice-error"><p><strong><?php esc_html_e( 'Error importing settings. Please make sure you are uploading a valid JSON file from this plugin.', 'seo-magico' ); ?></strong></p></div>
		<?php endif; ?>

		<?php if ( 'openrouter' === $ai_setup ) smg_render_openrouter_preview(); ?>
		<form action="options.php" method="post" id="smg-settings-form">
			<?php settings_fields( 'smg_options_group' ); ?>
			<?php if ( 'gemini' === $ai_setup ) : ?><div class="smg-card"><h2>Google Gemini</h2><table class="form-table" role="presentation"><?php do_settings_fields( 'smg_settings_page', 'smg_ai_provider_section' ); ?></table></div><?php endif; ?>
			<div class="<?php echo $is_provider_ready ? '' : 'smg-gemini-gated-content smg-settings-locked'; ?>">
			<div class="smg-card smg-settings-general-card <?php echo $is_provider_ready ? '' : 'smg-settings-general-card--locked'; ?>">
				<h2><?php esc_html_e( 'General Settings', 'seo-magico' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Configure the main behavior of the plugin, integrations, and content types.', 'seo-magico' ); ?></p>
				<table class="form-table" role="presentation">
					<?php do_settings_fields( 'smg_settings_page', 'smg_general_section' ); ?>
				</table>
			</div>

			<div class="smg-card smg-pro-feature-card <?php echo $is_pro ? '' : 'disabled'; ?>">
				<h2><?php esc_html_e( 'Google API Settings', 'seo-magico' ); ?> <span class="smg-pro-label">PRO</span></h2>
				<p class="description"><?php esc_html_e( 'Centralize Google API keys for advanced features like high-authority external linking.', 'seo-magico' ); ?></p>
				<table class="form-table" role="presentation">
					<?php do_settings_fields( 'smg_settings_page', 'smg_google_api_section' ); ?>
				</table>
				<?php if ( ! $is_pro ) : ?>
					<div class="smg-pro-overlay">
						<a href="<?php echo esc_url( $docs_url ); ?>" class="smg-pro-inline-cta smg-pro-inline-cta--small" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See SEO Magic Pro', 'seo-magico' ); ?></a>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( function_exists( 'acf_get_field_groups' ) ) : ?>
				<div class="smg-card smg-pro-feature-card smg-acf-card <?php echo $is_pro ? '' : 'disabled'; ?>">
					<h2><?php esc_html_e( 'ACF Integration', 'seo-magico' ); ?> <span class="smg-pro-label">PRO</span></h2>
					<table class="form-table" role="presentation">
						<?php do_settings_sections( 'smg_acf_settings_page' ); ?>
					</table>
					<?php if ( ! $is_pro ) : ?>
						<div class="smg-pro-overlay">
							<a href="<?php echo esc_url( $docs_url ); ?>" class="smg-pro-inline-cta smg-pro-inline-cta--small" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See SEO Magic Pro', 'seo-magico' ); ?></a>
						</div>
					<?php endif; ?>
				</div>
				<?php endif; ?>


			<div class="smg-card">
				<h2><?php esc_html_e( 'Autopilot', 'seo-magico' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Use the main switch to enable or disable the feature. When active, select which specific fields you want the AI to generate automatically.', 'seo-magico' ); ?></p>
				
			   
				<table class="form-table" role="presentation">
					<?php do_settings_sections( 'smg_autopilot_settings_page' ); ?>
				</table>

			</div>

			<?php if ( 'gemini' === $ai_setup ) : ?><div class="smg-card">
				<h2><?php esc_html_e( 'AI Model Rules (Advanced)', 'seo-magico' ); ?></h2>
				<?php
				if ( function_exists( 'smg_render_granular_controls_ui' ) ) {
					smg_render_granular_controls_ui(); }
				?>
			</div><?php endif; ?>
			</div>
		</form>

		<div class="<?php echo $is_provider_ready ? '' : 'smg-gemini-gated-content smg-settings-locked'; ?>">
		<div class="smg-card">
			<h2><?php esc_html_e( 'Import / Export Settings', 'seo-magico' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Export your settings to a file for backup or to migrate them to another site.', 'seo-magico' ); ?></p>
			<p class="description"><strong><?php esc_html_e( 'Security note:', 'seo-magico' ); ?></strong> <?php esc_html_e( 'The default export excludes API keys and OAuth secrets. Only export secrets if you need a full migration file and can store it securely.', 'seo-magico' ); ?></p>
			<h3 class="smg-import-export-heading"><?php esc_html_e( 'Export', 'seo-magico' ); ?></h3>
			<a href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=smg_export_settings&_wpnonce=' . wp_create_nonce( 'smg_export_nonce' ) ) ); ?>" class="button button-secondary">
				<span class="dashicons dashicons-download smg-button-icon"></span> <?php esc_html_e( 'Download Settings File', 'seo-magico' ); ?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=smg_export_settings&include_secrets=1&_wpnonce=' . wp_create_nonce( 'smg_export_nonce' ) ) ); ?>" class="button button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'This export will include API keys and secrets. Store the file securely. Continue?', 'seo-magico' ) ); ?>');">
				<?php esc_html_e( 'Export with secrets', 'seo-magico' ); ?>
			</a>
			<h3 class="smg-import-export-heading smg-import-heading"><?php esc_html_e( 'Import', 'seo-magico' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Import settings from a .json file. Current settings will be overwritten.', 'seo-magico' ); ?></p>
			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'smg_import_action', 'smg_import_nonce' ); ?>
				<p><input type="file" name="smg_import_file" accept=".json"></p>
				<p><button type="submit" name="smg_import_submit" class="smg-button-gradient"><span class="dashicons dashicons-upload smg-button-icon"></span> <?php esc_html_e( 'Import Settings', 'seo-magico' ); ?></button></p>
			</form>
		</div>
		</div>
		<div id="smg-notification-container"></div>
		<?php
		if ( function_exists( 'smg_render_footer_review_banner' ) ) {
			smg_render_footer_review_banner(); }
		?>
	</div>
	<?php
}

// ==========================================================
// Función para renderizar la página de Backlink Audit (PRO)
// ==========================================================
function smg_render_backlink_audit_page() {
	$theme       = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class = 'dark' === $theme ? 'smg-dark-theme' : 'smg-light-theme';


	// --- INICIO DE LA MODIFICACIÓN (Proteger página PRO) ---
	if ( ! smg_is_pro_active() ) {
		?>
		<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
			<?php
			if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
				smg_render_plugin_header_banner(); }
			?>

			<?php smg_render_pro_upsell_notice( __( 'Backlink Audit', 'seo-magico' ) ); ?>
		</div>
		<?php
		return; // Detener la renderización aquí
	}
	// --- FIN DE LA MODIFICACIÓN ---

	$backlink_options = get_option( 'smg_settings', [] );
	$backlink_remote_ready = smg_active_ai_ready() && ! empty( $backlink_options['google_search_api_key'] );
	$is_gsc_connected = class_exists( 'SMG_Google_Auth_Handler' ) && SMG_Google_Auth_Handler::smg_is_connected();
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>
		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'Backlink Risk Signals', 'seo-magico' ); ?><span class="smg-pro-label">PRO</span></h1>
			<div class="smg-header-controls">
				<?php if ( $is_gsc_connected ) : ?>
					<button id="smg-disconnect-gsc-button" class="button button-secondary">
						<span class="dashicons dashicons-google smg-button-icon"></span>
						<?php esc_html_e( 'Disconnect Google Account', 'seo-magico' ); ?>
					</button>
				<?php endif; ?>
				<?php
				$icon_svg = 'dark' === $theme ? 'sun.svg' : 'moon.svg';
				$base_url = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__, 2 ) );
				$icon_url = $base_url . 'assets/images/' . $icon_svg;
				?>
				<button class="smg-theme-switcher" id="smg-theme-toggle" title="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" type="button">
					<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" width="20" height="20">
				</button>
			</div>
		</div>

<div id="smg-backlink-info" class="notice notice-info is-dismissible smg-notice-info">
	<p><strong><?php esc_html_e( 'Important:', 'seo-magico' ); ?></strong>
		<?php esc_html_e( 'Local review requires only an imported file. It does not discover backlinks, visit domains, or verify link safety.', 'seo-magico' ); ?>
	</p>
	<ul class="smg-notice-list">
		<li><strong>Google Search Console export:</strong> <?php esc_html_e( 'Use the Links report export as CSV/TXT for the backlink audit.', 'seo-magico' ); ?></li>
		<li><strong>Safe Browsing API:</strong> <?php esc_html_e( 'Optional external analysis sends domains to Google Safe Browsing and Gemini and may visit the domain homepage. Requires configured keys for those services.', 'seo-magico' ); ?></li>
	</ul>
	<p><?php esc_html_e( 'Note: Google does not expose the full backlink export through the Search Console API, so this tool analyzes the CSV/TXT file you upload.', 'seo-magico' ); ?></p>
	<p><strong><?php esc_html_e( 'Disavow caution:', 'seo-magico' ); ?></strong> <?php esc_html_e( 'Do not disavow links based only on this score. Use disavow only when you have clear evidence of spammy or artificial links at scale, or a manual action/risk. Review links manually before taking action.', 'seo-magico' ); ?></p>
</div>

		<div>

		<div id="smg-backlink-connect-card" class="smg-card" style="display:none;">
			<h2 class="smg-card-title-no-margin"><?php esc_html_e( 'Connect to Google Search Console', 'seo-magico' ); ?></h2>
			<p><?php esc_html_e( 'To audit your backlinks automatically, you need to grant permission to read data from your Google Search Console account.', 'seo-magico' ); ?></p>
			<button id="smg-connect-gsc-button" class="smg-button-gradient">
				<span class="dashicons dashicons-google smg-button-icon"></span>
				<?php esc_html_e( 'Connect with Google', 'seo-magico' ); ?>
			</button>
		</div>

		<div id="smg-backlink-audit-main" class="smg-card">
			<div id="smg-gsc-site-selector-container" style="display:none;">
				<h3 class="smg-card-title-no-margin">1. <?php esc_html_e( 'Fetch Linking Domains via API', 'seo-magico' ); ?></h3>
				<p><?php esc_html_e( 'Select your verified property from Google Search Console to attempt fetching linking domains automatically.', 'seo-magico' ); ?></p>
				<div class="smg-gsc-selector-wrapper">
					<label for="smg-gsc-site-select" class="screen-reader-text"><?php esc_html_e( 'Select Site:', 'seo-magico' ); ?></label>
					<select id="smg-gsc-site-select"></select>
					<button id="smg-fetch-gsc-domains-btn" class="button button-primary"><?php esc_html_e( 'Fetch & Analyze Domains', 'seo-magico' ); ?></button>
					<span id="smg-gsc-loading-spinner" class="spinner"></span>
				</div>
				<p id="smg-gsc-api-error-message"></p>
			</div>

			<div id="smg-gsc-uploader-container">
				<h3 class="smg-card-title-no-margin"><?php esc_html_e( 'Upload CSV/TXT File', 'seo-magico' ); ?></h3>
				<p><?php esc_html_e( 'Download the "Latest links" or "Top linking sites" export from Google Search Console as CSV, or upload a TXT list. SEO Magic will group URLs by linking domain before analyzing risk.', 'seo-magico' ); ?></p>
				<div class="smg-gsc-uploader-wrapper">
					<a href="https://search.google.com/search-console/links" target="_blank" class="button button-secondary"><?php esc_html_e( 'Go to Google Search Console', 'seo-magico' ); ?></a>
					<form id="smg-backlink-uploader-form">
                        <label><input type="checkbox" id="smg-backlink-remote-mode" <?php disabled( ! $backlink_remote_ready ); ?>> <?php esc_html_e( 'Include external checks and AI (optional; sends domains externally)', 'seo-magico' ); ?></label>
                        <p><?php esc_html_e( 'UTF-8 CSV/TXT, up to 2 MB and 20,000 lines. Displays up to 100 referring hosts. Imported counts are not verified links. External checks require configured keys.', 'seo-magico' ); ?></p>
						<input type="file" id="smg-backlink-file-input" name="backlink_file" accept=".csv,.txt">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Analyze File', 'seo-magico' ); ?></button>
					</form>
				</div>
			</div>

			<div id="smg-backlink-results-area">
                <p id="smg-backlink-import-summary" role="status"></p>
				<div class="smg-toolbar">
					<div class="alignleft actions bulkactions">
						<button id="smg-export-disavow-button" class="button button-secondary" disabled>
							<span class="dashicons dashicons-download"></span>
							<?php esc_html_e( 'Disavow Export Disabled', 'seo-magico' ); ?>
						</button>
						<div class="smg-disavow-help">
	<a href="<?php echo esc_url( 'https://support.google.com/webmasters/answer/2648487' ); ?>"
	   target="_blank" rel="noopener noreferrer">
	   <?php esc_html_e( 'How to upload your disavow file (Search Console Help)', 'seo-magico' ); ?>
	</a>
	&nbsp;•&nbsp;
	<a href="<?php echo esc_url( 'https://search.google.com/search-console/disavow-links' ); ?>"
	   target="_blank" rel="noopener noreferrer">
	   <?php esc_html_e( 'Open the Disavow Tool', 'seo-magico' ); ?>
	</a>
</div>

						
						
					</div>
					<div class="search-box">
						<label class="screen-reader-text" for="smg-backlink-search-input"><?php esc_html_e( 'Filter Domains:', 'seo-magico' ); ?></label>
						<input type="search" id="smg-backlink-search-input" name="s" value="" placeholder="<?php esc_attr_e( 'Filter domains...', 'seo-magico' ); ?>">
					</div>
				</div>

				<table class="wp-list-table widefat fixed striped" id="smg-backlinks-table">
					<thead>
						<tr>
							<th id="cb" class="manage-column column-cb check-column"><input id="cb-select-all-1" type="checkbox"></th>
							<th class="manage-column column-primary sortable" data-sort-by="domain"><a href="#"><span><?php esc_html_e( 'Linking Domain', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
							<th class="manage-column sortable smg-col-backlink-count" data-sort-by="link_count"><a href="#"><span><?php esc_html_e( 'Imported count', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
							<th class="manage-column sortable sorted desc smg-col-backlink-risk" data-sort-by="risk"><a href="#"><span><?php esc_html_e( 'Risk', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
							<th class="smg-col-safe-browsing"><?php esc_html_e( 'Safe Browsing', 'seo-magico' ); ?></th>
							<th class="smg-col-backlink-analysis"><?php esc_html_e( 'Evidence / analysis', 'seo-magico' ); ?></th>
							<th class="manage-column sortable smg-col-backlink-rec" data-sort-by="recommendation"><a href="#"><span><?php esc_html_e( 'Recommendation', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
						</tr>
					</thead>
					<tbody id="smg-backlinks-table-body">
						<tr><td colspan="7" class="smg-table-no-results"><em><?php esc_html_e( 'Upload a CSV or TXT backlink export to begin.', 'seo-magico' ); ?></em></td></tr>
					</tbody>
				</table>
				<div id="smg-backlinks-pagination" class="tablenav bottom"></div>
			</div>
		</div>
		</div>
		<div id="smg-notification-container"></div>
		<?php
		if ( function_exists( 'smg_render_footer_review_banner' ) ) {
			smg_render_footer_review_banner(); }
		?>
	</div>
	<?php
}

function smg_render_site_health_audit_page() {
	$theme       = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class = 'dark' === $theme ? 'smg-dark-theme' : 'smg-light-theme';
	$smg_settings = get_option( 'smg_settings', [] );
	$smg_settings = is_array( $smg_settings ) ? $smg_settings : [];
	$has_google_search_api_key = '' !== trim( (string) ( $smg_settings['google_search_api_key'] ?? '' ) );

	// --- INICIO BLOQUEO PRO BONITO ---
	// Usamos la función nueva smg_is_pro_active() y mostramos el aviso bonito
	if ( ! function_exists( 'smg_is_pro_active' ) || ! smg_is_pro_active() ) {
		?>
		<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
			<?php
			if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
				smg_render_plugin_header_banner(); }
			?>
			
			<?php
			// Llamamos a la función de upsell que acabamos de corregir arriba
			smg_render_pro_upsell_notice( __( 'Site Health Audit', 'seo-magico' ) );
			?>
		</div>
		<?php
		return; // Detenemos la ejecución aquí para no mostrar el resto
	}
	// --- FIN BLOQUEO ---

	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>
		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'Site Health Audit', 'seo-magico' ); ?><span class="smg-pro-label">PRO</span></h1>
			<div class="smg-header-controls">
				<button id="smg-run-site-health-audit" class="smg-button-gradient">
					<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Analyze Site Health', 'seo-magico' ); ?>
				</button>
				<?php
				$icon_svg = 'dark' === $theme ? 'sun.svg' : 'moon.svg';
				$base_url = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__, 2 ) );
				$icon_url = $base_url . 'assets/images/' . $icon_svg;
				?>
				<button class="smg-theme-switcher" id="smg-theme-toggle" title="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" type="button">
					<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'Toggle Theme', 'seo-magico' ); ?>" width="20" height="20">
				</button>
			</div>
		</div>
		<div class="smg-card">
			<p><?php esc_html_e( 'Local audit: checks saved metadata, stored links and image markup, and saved SEO Magic Schema. No Gemini or Google key required. Up to 500 published candidates per run; known noindex items are excluded; this is not a crawl of public HTML.', 'seo-magico' ); ?></p>
			<label><input id="smg-sh-include-pagespeed" type="checkbox" <?php disabled( ! $has_google_search_api_key ); ?>> <?php esc_html_e( 'Also run Google PageSpeed Insights (mobile homepage, optional)', 'seo-magico' ); ?></label>
			<?php if ( ! $has_google_search_api_key ) : ?>
			<p><?php esc_html_e( 'PageSpeed requires the configured Google API key and enabled PageSpeed Insights API.', 'seo-magico' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-settings' ) ); ?>"><?php esc_html_e( 'Settings', 'seo-magico' ); ?></a></p>
			<?php endif; ?>
		</div>

		<div id="smg-site-health-results" class="smg-dashboard-grid smg-site-health-grid" style="display:block!important;width:100%!important;max-width:none!important;box-sizing:border-box!important;">
			<div class="smg-card smg-placeholder-card" style="display:flex!important;align-items:center!important;width:100%!important;max-width:none!important;min-height:116px!important;box-sizing:border-box!important;grid-column:1/-1!important;">
				<p><?php esc_html_e( 'Click "Analyze Site Health" to start the audit.', 'seo-magico' ); ?></p>
			</div>
		</div>

		<div id="smg-notification-container"></div>
		<?php
		if ( function_exists( 'smg_render_footer_review_banner' ) ) {
			smg_render_footer_review_banner(); }
		?>
	</div>
	<?php
}


// ==========================================================
// Función Helper para renderizar el banner superior (si existe)
// ==========================================================
if ( ! function_exists( 'smg_render_plugin_header_banner' ) ) {
	function smg_render_plugin_header_banner() {
		// Fallback robusto si no existe la constante
		$base_url = defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__ ) );
		$docs_url = function_exists( 'smg_get_documentation_url' ) ? smg_get_documentation_url() : 'https://seomagic.click/documentation/';
		$is_pro   = function_exists( 'smg_is_pro_active' ) && smg_is_pro_active();
		?>
		<div class="smg-top-banner">
			<div class="smg-top-banner-logo">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-magico' ) ); ?>" class="smg-logo-link-wrapper">
					<img src="<?php echo esc_url( $base_url . 'assets/images/logo.svg' ); ?>" alt="<?php esc_attr_e( 'SEO Magic Logo', 'seo-magico' ); ?>">
					<span>SEO Magic</span>
				</a>
			</div>
			<nav class="smg-top-banner-nav">
				<a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'seo-magico' ); ?></a>
				<?php if ( ! $is_pro ) : ?>
					<a href="<?php echo esc_url( function_exists( 'smg_get_pro_upgrade_url' ) ? smg_get_pro_upgrade_url() : 'https://seomagic.click/pricing/' ); ?>" class="smg-kofi-button" target="_blank" rel="noopener noreferrer">
						<span><?php esc_html_e( 'Buy License', 'seo-magico' ); ?></span>
					</a>
				<?php endif; ?>
			</nav>
		</div>
		<?php
	}
}

// ==========================================================
// Función Helper para obtener tipos de post activos (si no se carga por separado)
// (Esta sí puede convivir; la protegemos con function_exists)
// ==========================================================
if ( ! function_exists( 'smg_get_active_post_types' ) ) {
	function smg_get_active_post_types() {
		$options  = get_option( 'smg_settings' );
		$defaults = [ 'post', 'page' ];

		$active_post_types = ( isset( $options['post_types_to_scan'] ) && is_array( $options['post_types_to_scan'] ) )
			? $options['post_types_to_scan']
			: $defaults;

		// <<< ESTE BLOQUE DEBE IR ANTES DEL return >>>
		// Forzar incluir 'product' si existe (WooCommerce)
		if ( post_type_exists( 'product' ) && ! in_array( 'product', $active_post_types, true ) ) {
			$active_post_types[] = 'product';
		}

		return array_values( array_diff( $active_post_types, [ 'attachment' ] ) );
	}
}


// --- Función de Upsell (Añadir al final de page-renderer.php) ---

/**
 * Renderiza un aviso genérico de "Actualizar a PRO".
 */
if ( ! function_exists( 'smg_render_pro_upsell_notice' ) ) {
	function smg_render_pro_upsell_notice( $feature_name = '' ) {
		$pro_link  = function_exists( 'smg_get_pro_upgrade_url' ) ? smg_get_pro_upgrade_url() : 'https://seomagic.click/pricing/';
		$docs_url  = function_exists( 'smg_get_documentation_url' ) ? smg_get_documentation_url() : 'https://seomagic.click/documentation/';
		?>
		<div class="smg-card smg-pro-upsell-page" style="max-width: 600px; margin: 50px auto; padding: 40px; text-align: center;">
			<h1 class="smg-pro-upsell-title" style="font-size: 24px; margin-bottom: 15px;">
				<?php
				if ( ! empty( $feature_name ) ) {
					/* translators: %s: El nombre de la característica */
					printf( esc_html__( '%s is a PRO Feature', 'seo-magico' ), '<strong>' . esc_html( $feature_name ) . '</strong>' );
				} else {
					esc_html_e( 'This is a PRO Feature', 'seo-magico' );
				}
				?>
			</h1>
			<p class="smg-pro-upsell-description" style="font-size: 16px; color: #666; margin-bottom: 30px;">
				<?php esc_html_e( 'This feature is available in SEO Magic Pro. Learn more on our website.', 'seo-magico' ); ?>
			</p>
			<div class="smg-pro-upsell-actions" style="display: flex; gap: 15px; justify-content: center;">
				
				<a href="<?php echo esc_url( $docs_url ); ?>" class="button button-primary smg-pro-pink-btn" target="_blank" rel="noopener noreferrer" style="font-size: 15px; padding: 8px 25px; height: auto; display: inline-flex; align-items: center; border-radius: 25px;">
					<span class="dashicons dashicons-media-document" style="margin-right: 5px;"></span> <?php esc_html_e( 'View Documentation', 'seo-magico' ); ?>
				</a>
				
				<a href="<?php echo esc_url( $pro_link ); ?>" class="button button-secondary" target="_blank" rel="noopener noreferrer" style="font-size: 15px; padding: 8px 25px; height: auto; display: inline-flex; align-items: center; border-radius: 25px;">
					<span class="dashicons dashicons-cart" style="margin-right: 5px;"></span> <?php esc_html_e( 'Buy License', 'seo-magico' ); ?>
				</a>
			</div>
			
		</div>
		<?php
	}
}
