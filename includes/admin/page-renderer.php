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
// Función para renderizar el Dashboard
// ==========================================================
function smg_render_dashboard_page() {
	$is_pro = smg_is_pro_active();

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

		<div id="smg-recalculation-wrapper" class="smg-card">
			<h2><?php esc_html_e( 'Recalculating Coverage Scores', 'seo-magico' ); ?></h2>
			<p><?php esc_html_e( 'This process runs in the background. You can close this window and the job will continue.', 'seo-magico' ); ?></p>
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
					<p class="summary-card-description"><?php esc_html_e( 'Percentage of completed SEO fields in your posts and pages.', 'seo-magico' ); ?></p>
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
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-license' ) ); ?>" class="smg-pro-upsell-link"><?php esc_html_e( 'Activate license to unlock.', 'seo-magico' ); ?></a>
				</div>
				<div class="smg-card smg-pro-widget-upsell disabled">
					<h2 class="smg-card-title-inline"><?php esc_html_e( 'Auto-Linking Health', 'seo-magico' ); ?> <span class="smg-pro-label">PRO</span></h2>
					<p class="description smg-card-description"><?php esc_html_e( 'Get smart suggestions for internal links.', 'seo-magico' ); ?></p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-license' ) ); ?>" class="smg-pro-upsell-link"><?php esc_html_e( 'Activate license to unlock.', 'seo-magico' ); ?></a>
				</div>
			<?php endif; ?>
		</div>

	<div class="smg-card">
    <h2><?php esc_html_e( 'Daily usage counter (local)', 'seo-magico' ); ?></h2>

    <div class="smg-dashboard-grid smg-quota-grid">
        <div class="smg-gauge-card">
            <h4><?php esc_html_e( 'Gemini Flash (local counter)', 'seo-magico' ); ?></h4>
            <div id="smg-flash-gauge" class="smg-quota-gauge" style="--percent: 0;">
                <div class="smg-quota-gauge-inner">
                    <span id="smg-flash-percentage" class="smg-quota-percentage">0%</span>
                    <span id="smg-flash-counts" class="smg-quota-counts">0 / 20</span>
                </div>
            </div>
        </div>

        <div class="smg-gauge-card">
            <h4><?php esc_html_e( 'Gemini Pro (local counter)', 'seo-magico' ); ?></h4>
            <div id="smg-pro-gauge" class="smg-quota-gauge" style="--percent: 0%;">
                <div class="smg-quota-gauge-inner">
                    <span id="smg-pro-percentage" class="smg-quota-percentage">0%</span>
                    <span id="smg-pro-counts" class="smg-quota-counts">0 / 20</span>
                </div>
            </div>
        </div>
    </div>

    <p class="description smg-quota-description">
        <?php esc_html_e( 'This is a local counter maintained by SEO Magic to help you keep track of how many requests you have sent today. It resets at midnight (Pacific Time - PDT). Exact Google API limits may vary depending on your account and region; please check your Usage & Billing → Rate limits page in Google AI Studio for your official limits.', 'seo-magico' ); ?>
    </p>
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
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-settings' ) ); ?>" class="button button-primary"><span class="dashicons dashicons-admin-settings"></span> <?php esc_html_e( 'Configure Autopilot', 'seo-magico' ); ?></a>
			<?php endif; ?>
		</div>

		<?php
		$generation_log = get_option( 'smg_generation_log', [] );
		if ( ! empty( $generation_log ) ) :
			?>
		<div class="smg-card">
			<h2><span class="dashicons dashicons-backup smg-card-title-icon"></span> <?php esc_html_e( 'Latest AI Generations', 'seo-magico' ); ?></h2>
			<p class="description">
			<?php
				/* translators: %d: Number of log entries shown (e.g., 10). */
				printf( esc_html__( 'Showing the last %d generations performed by the AI.', 'seo-magico' ), 10 );
			?>
			</p>
			<table class="wp-list-table widefat striped smg-log-table">
				<thead>
					<tr>
						<th class="smg-log-col-item"><?php esc_html_e( 'Item', 'seo-magico' ); ?></th>
						<th class="smg-log-col-type"><?php esc_html_e( 'Type', 'seo-magico' ); ?></th>
						<th class="smg-log-col-date"><?php esc_html_e( 'Generation Date', 'seo-magico' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $generation_log as $entry ) :
						$item_id    = $entry['item_id'] ?? 0;
						$item_title = $item_id ? get_the_title( $item_id ) : __( 'Unknown Item', 'seo-magico' );
						$edit_link  = $item_id ? get_edit_post_link( $item_id ) : null;
						?>
						<tr>
							<td>
								<?php if ( $edit_link ) : ?>
									<a href="<?php echo esc_url( $edit_link ); ?>" target="_blank"><?php echo esc_html( $item_title ?: 'Item #' . $item_id ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $item_title ?: 'Item #' . $item_id ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo isset( $entry['item_type'] ) && 'image' === $entry['item_type'] ? esc_html__( 'Image', 'seo-magico' ) : esc_html__( 'Content', 'seo-magico' ); ?></td>
							<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $entry['timestamp'] ?? 'now' ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
			<?php
		endif;

		$api_errors = get_transient( 'smg_api_errors' );
		if ( ! empty( $api_errors ) && is_array( $api_errors ) ) :
			?>
		<div class="smg-card smg-error-report-card">
			<h2><span class="dashicons dashicons-warning"></span> <?php esc_html_e( 'Recent AI Error Log', 'seo-magico' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Recent communication errors with the Gemini API are shown here.', 'seo-magico' ); ?></p>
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
		</div>
		<?php endif; ?>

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
function smg_render_posts_page() {
	$active_post_types_slugs = function_exists( 'smg_get_active_post_types' ) ? smg_get_active_post_types() : [ 'post', 'page' ];
	$theme                   = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class             = 'dark' === $theme ? 'smg-dark-theme' : 'smg-light-theme';
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>
		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'Metadata SEO', 'seo-magico' ); ?></h1>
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
		<div class="smg-card">
			<div class="smg-toolbar">
				<div class="alignleft actions bulkactions">
					<label for="bulk-action-selector-top" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'seo-magico' ); ?></label>
					<select name="action" id="smg-bulk-action-selector">
						<option value="-1"><?php esc_html_e( 'Bulk actions', 'seo-magico' ); ?></option>
						<option value="generate_seo"><?php esc_html_e( 'Generate SEO with AI', 'seo-magico' ); ?></option>
					</select>
					<input type="submit" id="smg-doaction" class="button action" value="<?php esc_attr_e( 'Apply', 'seo-magico' ); ?>">
				</div>

				<div class="search-box smg-posts-search-box">
					<label class="screen-reader-text" for="smg-metadata-search-input"><?php esc_html_e( 'Search Posts:', 'seo-magico' ); ?></label>
					<input type="search" id="smg-metadata-search-input" name="s" value="" placeholder="<?php esc_attr_e( 'Search by title...', 'seo-magico' ); ?>">
				</div>

				<div class="smg-filter-buttons">
					<button class="smg-filter-button active" data-post-type="all"><?php esc_html_e( 'All', 'seo-magico' ); ?></button>
					<?php
					if ( ! empty( $active_post_types_slugs ) ) {
						foreach ( $active_post_types_slugs as $post_type_slug ) :
							$post_type_obj = get_post_type_object( $post_type_slug );
							if ( $post_type_obj ) :
								?>
								<button class="smg-filter-button" data-post-type="<?php echo esc_attr( $post_type_obj->name ); ?>"><?php echo esc_html( $post_type_obj->labels->name ); ?></button>
								<?php
							endif;
						endforeach;
					}
					?>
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
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>
		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'Multimedia SEO', 'seo-magico' ); ?></h1>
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

		<div class="smg-card">
			<div class="smg-toolbar">
				<div class="alignleft actions bulkactions">
					<label for="bulk-action-selector-top" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'seo-magico' ); ?></label>
					<select name="action" id="smg-bulk-action-selector">
						<option value="-1"><?php esc_html_e( 'Bulk actions', 'seo-magico' ); ?></option>
						<option value="generate_seo"><?php esc_html_e( 'Generate SEO with AI', 'seo-magico' ); ?></option>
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
	$post_id     = isset( $_GET['load_post_id'] ) ? intval( $_GET['load_post_id'] ) : 0;

	// --- DETECCIÓN PRO ---
	$is_pro = smg_is_pro_active();

	// Variable mágica: Si no es PRO, esto valdrá 'disabled'
	$disabled_attr = $is_pro ? '' : 'disabled';

	// Estilo visual para "opacar" las secciones bloqueadas
	$opacity_style = $is_pro ? '' : 'opacity: 0.6; pointer-events: none;';

	// HTML del aviso para reutilizar
	$pro_overlay_html = '';

	// CSS PARA "NEUTRALIZAR" LA LISTA VISUALMENTE
	if ( ! $is_pro ) {
		$pro_overlay_html = '<div class="smg-pro-overlay" style="margin-top: 15px; border-top: 1px solid #ddd; padding-top: 10px; pointer-events: auto;"><a href="' . esc_url( admin_url( 'admin.php?page=smg-license' ) ) . '" style="text-decoration: none; font-weight: bold;">' . esc_html__( 'Activate license to unlock.', 'seo-magico' ) . '</a></div>';

	}

	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>

		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'AI Content Assistant', 'seo-magico' ); ?></h1>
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

		<div class="smg-card" id="smg-assistant-main-card">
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
						<label for="smg-assistant-title" class="smg-label-strong"><?php esc_html_e( 'Post Title', 'seo-magico' ); ?></label>
						<input type="text" id="smg-assistant-title" class="large-text">
					</div>

					<div class="smg-field-group smg-editor-field-group">
						<div class="smg-editor-label-bar">
							<label class="smg-label-strong"><?php esc_html_e( 'Post Content', 'seo-magico' ); ?></label>
							<div id="smg-word-count-wrapper" class="smg-word-counter">
								<span id="smg-assistant-word-count">0 words</span>
								<span id="smg-word-count-success"></span>
							</div>
						</div>
						<div id="smg-main-editor-container">
							<?php wp_editor( '', 'smg-assistant-content', [ 'textarea_rows' => 25 ] ); ?>
						</div>
					</div>

					<div class="smg-card smg-pro-feature-card smg-link-assistant-wrapper-card <?php echo $is_pro ? '' : 'disabled'; ?>" style="<?php echo esc_attr( $opacity_style ); ?>">
						<h3 class="smg-card-title-no-margin"><?php esc_html_e( 'Link Assistant', 'seo-magico' ); ?><span class="smg-pro-label">PRO</span></h3>
						<p class="description smg-card-description-inline"><?php esc_html_e( 'Find and insert internal/external links without leaving the assistant.', 'seo-magico' ); ?></p>

						<div id="smg-link-assistant" 
							 data-post-id="<?php echo esc_attr( $post_id ); ?>" 
							 data-nonce="<?php echo esc_attr( wp_create_nonce( 'smg_main_nonce' ) ); ?>"> 
							
							<button type="button" class="button button-primary smg-la-analyze" <?php echo esc_attr( $disabled_attr ); ?>>
								<?php esc_html_e( 'Analyze Links', 'seo-magico' ); ?>
							</button>
							<div class="smg-la-loader"><?php esc_html_e( 'Analyzing…', 'seo-magico' ); ?></div>
							<div class="smg-la-results"></div>
						</div>

						<p class="description"><?php esc_html_e( 'Note: Uses the same suggestions engine as Auto-Linking.', 'seo-magico' ); ?></p>
						<?php echo wp_kses_post( $pro_overlay_html ); ?>
					</div>

				</div>
				<div class="smg-assistant-sidebar-column">

					 <div class="smg-field-group smg-field-group-image-upload">
						<label class="smg-label-strong"><?php esc_html_e( 'Featured Image', 'seo-magico' ); ?></label>
						<div id="smg-assistant-image-preview-wrapper">
							<div id="smg-assistant-image-preview"></div>
							<button type="button" class="button" id="smg-assistant-select-image"><?php esc_html_e( 'Select or Upload Image', 'seo-magico' ); ?></button>
							<button type="button" class="button button-link-delete" id="smg-assistant-remove-image"><?php esc_html_e( 'Remove Image', 'seo-magico' ); ?></button>
							<p id="smg-assistant-image-feedback" class="description"></p>
							<ul id="smg-image-checklist" class="smg-seo-checklist">
								<li id="check-image-size"><?php esc_html_e( 'Image size > 1200px', 'seo-magico' ); ?></li>
							</ul>
						</div>
						<input type="hidden" id="smg-assistant-image-id" value="">
					</div>

					<div class="smg-card smg-pro-feature-card <?php echo $is_pro ? '' : 'disabled'; ?>" style="<?php echo esc_attr( $opacity_style ); ?>">
						<h3 class="smg-card-title-no-margin"><?php esc_html_e( 'SEO Analysis', 'seo-magico' ); ?><span class="smg-pro-label">PRO</span></h3>

						<div class="smg-field-group">
							<label for="smg_prompt_context" class="smg-label-strong"><?php esc_html_e( 'Extra Prompt Context (Optional)', 'seo-magico' ); ?></label>
							<textarea id="smg_prompt_context" class="large-text" rows="2" placeholder="<?php esc_attr_e( 'e.g., Mention this article is for beginners.', 'seo-magico' ); ?>" <?php echo esc_attr( $disabled_attr ); ?>></textarea>
						</div>

						<div class="smg-field-group smg-field-group-keyword">
							<label for="smg_focus_keyword" class="smg-label-strong"><?php esc_html_e( 'Focus Keyword', 'seo-magico' ); ?></label>
							<div class="smg-input-wrapper">
								<input type="text" id="smg_focus_keyword" class="large-text" placeholder="<?php esc_attr_e( 'Write or generate a keyword...', 'seo-magico' ); ?>" <?php echo esc_attr( $disabled_attr ); ?>>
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

					<div class="smg-card smg-pro-feature-card <?php echo $is_pro ? '' : 'disabled'; ?>" style="<?php echo esc_attr( $opacity_style ); ?>">
						<h3 class="smg-card-title-no-margin"><?php esc_html_e( 'AI Content Tools', 'seo-magico' ); ?><span class="smg-pro-label">PRO</span></h3>
						<p class="description smg-card-description-inline smg-ai-tools-description"><?php esc_html_e( 'Generate structured data without modifying your content.', 'seo-magico' ); ?></p>

						<div class="smg-field-group smg-field-group-schema-select">
							<label for="smg-schema-type-selector" class="smg-label-strong"><?php esc_html_e( 'Schema Type', 'seo-magico' ); ?></label>
							<select id="smg-schema-type-selector" class="large-text" <?php echo esc_attr( $disabled_attr ); ?>>
								<option value="auto"><?php esc_html_e( 'Auto-Detect Type', 'seo-magico' ); ?></option>
								<option value="Article"><?php esc_html_e( 'Article', 'seo-magico' ); ?></option>
								<option value="Recipe"><?php esc_html_e( 'Recipe', 'seo-magico' ); ?></option>
								<option value="Person"><?php esc_html_e( 'Person (Biography)', 'seo-magico' ); ?></option>
								<option value="FAQPage"><?php esc_html_e( 'FAQ', 'seo-magico' ); ?></option>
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
			<div id="smg-step-1-controls">
				<button id="smg-assistant-save-button" class="button button-secondary">
					<?php echo $post_id > 0 ? esc_html__( 'Update Post & Continue', 'seo-magico' ) : esc_html__( 'Save as Draft & Continue', 'seo-magico' ); ?>
				</button>
				
				<button id="smg-assistant-optimize-button" class="smg-button-gradient">
					<img src="<?php echo esc_url( ( defined( 'SMG_PLUGIN_URL' ) ? SMG_PLUGIN_URL : plugins_url( '/', dirname( __FILE__, 2 ) ) ) . 'assets/images/icon-white.svg' ); ?>" alt="Logo" class="smg-button-icon-logo"> 
					<?php esc_html_e( 'Optimize Content & Review Metadata', 'seo-magico' ); ?>
				</button>
			</div>

			<div id="smg-step-2-fields"></div>
		</div>

		<div class="smg-card" id="smg-assistant-post-loader">
			<h2><?php esc_html_e( 'Load an Existing Post to Edit', 'seo-magico' ); ?></h2>
			<div class="smg-toolbar" id="smg-assistant-toolbar">
				<p class="search-box">
					<label class="screen-reader-text" for="smg-assistant-search-input"><?php esc_html_e( 'Search Posts:', 'seo-magico' ); ?></label>
					<input type="search" id="smg-assistant-search-input" name="s" value="" placeholder="<?php esc_attr_e( 'Search by title...', 'seo-magico' ); ?>">
				</p>
			   <div class="smg-filter-buttons">
				<button class="smg-filter-button active" data-post-type="post"><?php esc_html_e( 'All', 'seo-magico' ); ?></button>
				<?php
				// Tomar los tipos activos y excluir 'product' SOLO en el asistente
				if ( function_exists( 'smg_get_active_post_types' ) ) {
					$active_post_types_slugs = array_values( array_diff( smg_get_active_post_types(), [ 'attachment', 'product' ] ) );
					if ( ! empty( $active_post_types_slugs ) ) {
						foreach ( $active_post_types_slugs as $post_type_slug ) :
							$post_type_obj = get_post_type_object( $post_type_slug );
							if ( $post_type_obj ) :
								?>
								<button class="smg-filter-button" data-post-type="<?php echo esc_attr( $post_type_obj->name ); ?>">
									<?php echo esc_html( $post_type_obj->labels->name ); ?>
								</button>
								<?php
							endif;
						endforeach;
					}
				}
				?>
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

	// --- INICIO DE LA MODIFICACIÓN (Proteger página PRO) ---
	if ( ! smg_is_pro_active() ) {
		?>
		<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
			<?php
			if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
				smg_render_plugin_header_banner(); }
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

		<div class="smg-card">
			<div class="smg-toolbar">
				<div class="search-box smg-autolink-search-box">
					<label class="screen-reader-text" for="smg-autolinking-search-input"><?php esc_html_e( 'Search Posts:', 'seo-magico' ); ?></label>
					<input type="search" id="smg-autolinking-search-input" name="s" value="" placeholder="<?php esc_attr_e( 'Search by title...', 'seo-magico' ); ?>">
				</div>
				<div class="smg-filter-buttons">
					<button class="smg-filter-button active" data-post-type="all"><?php esc_html_e( 'All', 'seo-magico' ); ?></button>
					<?php
					if ( function_exists( 'smg_get_active_post_types' ) ) {
						$active_post_types_slugs = smg_get_active_post_types();
						if ( ! empty( $active_post_types_slugs ) ) {
							foreach ( $active_post_types_slugs as $post_type_slug ) :
								$post_type_obj = get_post_type_object( $post_type_slug );
								if ( $post_type_obj ) :
									?>
									<button class="smg-filter-button" data-post-type="<?php echo esc_attr( $post_type_obj->name ); ?>"><?php echo esc_html( $post_type_obj->labels->name ); ?></button>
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
	// --- INICIO DE LA MODIFICACIÓN (Comprobación de licencia) ---
	$is_pro = smg_is_pro_active();
	// --- FIN DE LA MODIFICACIÓN ---

	$theme       = get_user_meta( get_current_user_id(), 'smg_admin_theme', true );
	$theme_class = 'dark' === $theme ? 'smg-dark-theme' : 'smg-light-theme';
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>

		<form action="options.php" method="post" id="smg-settings-form">
			<?php settings_fields( 'smg_options_group' ); ?>
			<div class="smg-header smg-header-transparent">
				<h1><?php esc_html_e( 'Settings', 'seo-magico' ); ?></h1>
				<div class="smg-header-controls">
					<button type="submit" class="smg-button-gradient">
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
		 
			<?php if ( isset( $_GET['smg_import_success'] ) ) : ?>
				<div class="notice notice-success is-dismissible smg-notice-success"><p><strong><?php esc_html_e( 'Settings imported successfully.', 'seo-magico' ); ?></strong></p></div>
			<?php elseif ( isset( $_GET['smg_import_error'] ) ) : ?>
				<div class="notice notice-error is-dismissible smg-notice-error"><p><strong><?php esc_html_e( 'Error importing settings. Please make sure you are uploading a valid JSON file from this plugin.', 'seo-magico' ); ?></strong></p></div>
			<?php endif; ?>

			<div class="smg-card">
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
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-license' ) ); ?>"><?php esc_html_e( 'Activate license to unlock Google API settings.', 'seo-magico' ); ?></a>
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
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-license' ) ); ?>"><?php esc_html_e( 'Activate license to unlock ACF Integration.', 'seo-magico' ); ?></a>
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

			<div class="smg-card">
				<h2><?php esc_html_e( 'AI Model Rules (Advanced)', 'seo-magico' ); ?></h2>
				<?php
				if ( function_exists( 'smg_render_granular_controls_ui' ) ) {
					smg_render_granular_controls_ui(); }
				?>
			</div>
		</form>

		<div class="smg-card">
			<h2><?php esc_html_e( 'Import / Export Settings', 'seo-magico' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Export your settings to a file for backup or to migrate them to another site.', 'seo-magico' ); ?></p>
			<h3 class="smg-import-export-heading"><?php esc_html_e( 'Export', 'seo-magico' ); ?></h3>
			<a href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=smg_export_settings&_wpnonce=' . wp_create_nonce( 'smg_export_nonce' ) ) ); ?>" class="button button-secondary">
				<span class="dashicons dashicons-download smg-button-icon"></span> <?php esc_html_e( 'Download Settings File', 'seo-magico' ); ?>
			</a>
			<h3 class="smg-import-export-heading smg-import-heading"><?php esc_html_e( 'Import', 'seo-magico' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Import settings from a .json file. Current settings will be overwritten.', 'seo-magico' ); ?></p>
			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'smg_import_action', 'smg_import_nonce' ); ?>
				<p><input type="file" name="smg_import_file" accept=".json"></p>
				<p><button type="submit" name="smg_import_submit" class="smg-button-gradient"><span class="dashicons dashicons-upload smg-button-icon"></span> <?php esc_html_e( 'Import Settings', 'seo-magico' ); ?></button></p>
			</form>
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

	$is_gsc_connected = class_exists( 'SMG_Google_Auth_Handler' ) && SMG_Google_Auth_Handler::smg_is_connected();
	?>
	<div class="wrap smg-modern-wrap <?php echo esc_attr( $theme_class ); ?>" id="smg-main-wrapper">
		<?php
		if ( function_exists( 'smg_render_plugin_header_banner' ) ) {
			smg_render_plugin_header_banner(); }
		?>
		<div class="smg-header smg-header-transparent">
			<h1><?php esc_html_e( 'Backlink Audit', 'seo-magico' ); ?><span class="smg-pro-label">PRO</span></h1>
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
		<?php esc_html_e( 'For this tool to function correctly, please ensure the following APIs are enabled in your Google Cloud Project:', 'seo-magico' ); ?>
	</p>
	<ul class="smg-notice-list">
		<li><strong>Google Search Console API:</strong> <?php esc_html_e( 'To connect your account and fetch data.', 'seo-magico' ); ?></li>
		<li><strong>Safe Browsing API:</strong> <?php esc_html_e( 'To check domain security (uses Google Search API Key).', 'seo-magico' ); ?></li>
	</ul>
	<p><?php esc_html_e( 'Note: Fetching linking sites via API might not return the exact same comprehensive list as the GSC web interface export due to API limitations.', 'seo-magico' ); ?></p>
</div>


		<div id="smg-backlink-connect-card" class="smg-card" <?php
		if ( $is_gsc_connected ) {
			echo 'style="display:none;"';}
		?>
		>
			<h2 class="smg-card-title-no-margin"><?php esc_html_e( 'Connect to Google Search Console', 'seo-magico' ); ?></h2>
			<p><?php esc_html_e( 'To audit your backlinks automatically, you need to grant permission to read data from your Google Search Console account.', 'seo-magico' ); ?></p>
			<button id="smg-connect-gsc-button" class="smg-button-gradient">
				<span class="dashicons dashicons-google smg-button-icon"></span>
				<?php esc_html_e( 'Connect with Google', 'seo-magico' ); ?>
			</button>
		</div>

		<div id="smg-backlink-audit-main" class="smg-card" <?php
		if ( ! $is_gsc_connected ) {
			echo 'style="display:none;"';}
		?>
		>
			<div id="smg-gsc-site-selector-container">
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
				<h3 class="smg-card-title-no-margin">2. <?php esc_html_e( 'Or Upload CSV File (Fallback)', 'seo-magico' ); ?></h3>
				<p><?php esc_html_e( 'If the API method fails or returns incomplete data, you can download the "Top linking sites" report from GSC as CSV and upload it here.', 'seo-magico' ); ?></p>
				<div class="smg-gsc-uploader-wrapper">
					<a href="https://search.google.com/search-console/links" target="_blank" class="button button-secondary"><?php esc_html_e( 'Go to Google Search Console', 'seo-magico' ); ?></a>
					<form id="smg-backlink-uploader-form">
						<input type="file" id="smg-backlink-file-input" name="backlink_file" accept=".csv">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Analyze CSV File', 'seo-magico' ); ?></button>
					</form>
				</div>
			</div>

			<div id="smg-backlink-results-area">
				<div class="smg-toolbar">
					<div class="alignleft actions bulkactions">
						<button id="smg-export-disavow-button" class="button button-secondary" disabled>
							<span class="dashicons dashicons-download"></span>
							<?php esc_html_e( 'Export Disavow File', 'seo-magico' ); ?>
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
							<th class="manage-column sortable smg-col-backlink-count" data-sort-by="link_count"><a href="#"><span><?php esc_html_e( 'Links/Clicks', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
							<th class="manage-column sortable sorted desc smg-col-backlink-risk" data-sort-by="risk"><a href="#"><span><?php esc_html_e( 'Risk', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
							<th class="smg-col-backlink-analysis"><?php esc_html_e( 'AI Analysis', 'seo-magico' ); ?></th>
							<th class="manage-column sortable smg-col-backlink-rec" data-sort-by="recommendation"><a href="#"><span><?php esc_html_e( 'Recommendation', 'seo-magico' ); ?></span><span class="sorting-indicator"></span></a></th>
						</tr>
					</thead>
					<tbody id="smg-backlinks-table-body">
						<tr><td colspan="6" class="smg-table-no-results"><em><?php esc_html_e( 'Select a site and fetch domains via API or upload a CSV file to begin.', 'seo-magico' ); ?></em></td></tr>
					</tbody>
				</table>
				<div id="smg-backlinks-pagination" class="tablenav bottom"></div>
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

		<div class="notice notice-info is-dismissible smg-notice-info">
			<p><strong><?php esc_html_e( 'API Key Required:', 'seo-magico' ); ?></strong> <?php esc_html_e( 'This tool uses the Google PageSpeed Insights API, which requires the "Google Search API Key" configured in the plugin settings.', 'seo-magico' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-settings' ) ); ?>"><?php esc_html_e( 'Go to Settings', 'seo-magico' ); ?></a></p>
			<p><?php esc_html_e( 'Ensure the PageSpeed Insights API is enabled in your Google Cloud Project.', 'seo-magico' ); ?></p>
		</div>

		<div id="smg-site-health-results" class="smg-dashboard-grid smg-site-health-grid">
			<div class="smg-card smg-placeholder-card">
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
		?>
		<div class="smg-top-banner">
			<div class="smg-top-banner-logo">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-magico' ) ); ?>" class="smg-logo-link-wrapper">
					<img src="<?php echo esc_url( $base_url . 'assets/images/logo.svg' ); ?>" alt="<?php esc_attr_e( 'SEO Magic Logo', 'seo-magico' ); ?>">
					<span>SEO Magic</span>
				</a>
			</div>
			<nav class="smg-top-banner-nav">
				<a href="https://seomagic.click/documentation/" target="_blank">Documentation</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-license' ) ); ?>" class="smg-kofi-button" >
					<span><?php esc_html_e( 'Activate PRO License', 'seo-magico' ); ?></span>
				</a>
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
		$pro_link     = 'https://seomagic.click';
		$license_link = admin_url( 'admin.php?page=smg-license' );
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
				<?php esc_html_e( 'You need an active license to use this powerful feature. Please activate your license or get one from our site.', 'seo-magico' ); ?>
			</p>
			<div class="smg-pro-upsell-actions" style="display: flex; gap: 15px; justify-content: center;">
				
				<a href="<?php echo esc_url( $license_link ); ?>" class="button button-primary smg-pro-pink-btn" style="font-size: 15px; padding: 8px 25px; height: auto; display: inline-flex; align-items: center; border-radius: 25px;">
					<span class="dashicons dashicons-admin-network" style="margin-right: 5px;"></span> <?php esc_html_e( 'Activate License', 'seo-magico' ); ?>
				</a>
				
				<a href="<?php echo esc_url( $pro_link ); ?>" class="button button-secondary" target="_blank" style="font-size: 15px; padding: 8px 25px; height: auto; display: inline-flex; align-items: center; border-radius: 25px;">
					<span class="dashicons dashicons-cart" style="margin-right: 5px;"></span> <?php esc_html_e( 'Get SEO Magic PRO', 'seo-magico' ); ?>
				</a>
			</div>
			
		</div>
		<?php
	}
}