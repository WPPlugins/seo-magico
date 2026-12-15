<?php
/** First-run setup: explicit Gemini validation, scoped preferences and a bounded local scan. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/../core/gemini-access.php';

function smg_welcome_state() {
	$stored = get_option( 'smg_welcome_v1', [] );
	if ( ! is_array( $stored ) ) { $stored = []; }
	$status = $stored['status'] ?? 'active';
	$step = $stored['step'] ?? 1;
	return [
		'status' => in_array( $status, [ 'active', 'completed', 'skipped' ], true ) ? $status : 'active',
		'step' => 2 === ( $stored['version'] ?? 0 ) && is_int( $step ) && $step >= 1 && $step <= 3 ? $step : 1,
		'auto' => true === ( $stored['auto'] ?? false ),
		'version' => 2,
	];
}

function smg_welcome_transition( array $state, $command, $step ) {
	if ( $state['step'] !== $step ) { return null; }
	if ( 'restart' === $command && 'active' !== $state['status'] ) {
		return [ 'status' => 'active', 'step' => 1, 'auto' => false, 'version' => 2 ];
	}
	if ( 'active' !== $state['status'] ) { return null; }
	if ( 'skip' === $command ) { $state['status'] = 'skipped'; $state['auto'] = false; }
	elseif ( 'finish' === $command && 3 === $step ) { $state['status'] = 'completed'; $state['auto'] = false; }
	elseif ( 'next' === $command && 2 === $step ) { ++$state['step']; }
	elseif ( 'back' === $command && $step > 1 ) { --$state['step']; }
	else { return null; }
	return $state;
}

function smg_welcome_auto_open() {
	$state = smg_welcome_state();
	if ( ! current_user_can( 'manage_options' ) || 'active' !== $state['status'] || ! $state['auto'] ) { return; }
	wp_safe_redirect( admin_url( 'admin.php?page=smg-welcome' ) );
	exit;
}

function smg_welcome_nonce_field() {
    // Multiple separate forms on this screen; avoid duplicate DOM IDs.
    echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'smg_welcome_step' ) ) . '">';
}
function smg_welcome_guard() {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to manage SEO Magic.', 'seo-magico' ), '', [ 'response' => 403 ] ); }
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( esc_html__( 'Invalid request.', 'seo-magico' ), '', [ 'response' => 405 ] ); }
	check_admin_referer( 'smg_welcome_step' );
}

function smg_welcome_save_state( array $next ) {
	update_option( 'smg_welcome_v1', $next, false );
	return smg_welcome_state() === $next;
}

add_action( 'admin_post_smg_welcome_step', 'smg_welcome_handle_step' );
function smg_welcome_handle_step() {
	smg_welcome_guard();
	$command = isset( $_POST['smg_welcome_command'] ) && is_string( $_POST['smg_welcome_command'] ) ? sanitize_key( wp_unslash( $_POST['smg_welcome_command'] ) ) : '';
	$raw_step = isset( $_POST['smg_welcome_step'] ) && is_string( $_POST['smg_welcome_step'] ) ? sanitize_text_field( wp_unslash( $_POST['smg_welcome_step'] ) ) : '';
	$next = preg_match( '/^[1-3]$/D', $raw_step ) ? smg_welcome_transition( smg_welcome_state(), $command, (int) $raw_step ) : null;
	if ( null === $next ) { wp_die( esc_html__( 'The guide has changed. Reopen it and try again.', 'seo-magico' ), '', [ 'response' => 400 ] ); }
	if ( ! smg_welcome_save_state( $next ) ) { wp_die( esc_html__( 'Progress could not be saved. Please try again.', 'seo-magico' ), '', [ 'response' => 500 ] ); }
	wp_safe_redirect( admin_url( 'admin.php?page=' . ( 'skipped' === $next['status'] ? 'seo-magico' : 'smg-welcome' ) ) );
	exit;
}

/** Read the current secret locally without invoking the existing getter's legacy migration or auto-recheck. Never render it. */
function smg_welcome_read_key() {
	$stored = get_option( 'smg_gemini_api_key', '' );
	if ( ! is_string( $stored ) || '' === trim( $stored ) ) {
		$options = get_option( 'smg_settings', [] );
		$stored = is_array( $options ) ? ( $options['smg_gemini_api_key'] ?? '' ) : '';
	}
	if ( ! is_string( $stored ) || '' === trim( $stored ) ) { return ''; }
	if ( smg_is_encrypted_secret( $stored ) ) {
		$plain = smg_decrypt_secret( $stored );
		return is_string( $plain ) ? trim( $plain ) : '';
	}
	return trim( $stored );
}

function smg_welcome_key_status() {
	$key = smg_welcome_read_key();
	if ( '' === $key ) { return 'missing'; }
	$state = get_option( 'smg_gemini_api_validation', [] );
	if ( ! is_array( $state ) || ! is_string( $state['key_hash'] ?? null ) || ! hash_equals( $state['key_hash'], smg_get_gemini_api_key_fingerprint( $key ) ) ) { return 'unverified'; }
	return in_array( $state['status'] ?? '', [ 'valid', 'invalid', 'unverified' ], true ) ? $state['status'] : 'unverified';
}

/** Only published, publicly registered content types; archives are configured separately. */
function smg_welcome_post_types() {
	return array_diff( get_post_types( [ 'public' => true ], 'names' ), [ 'attachment' ] );
}

function smg_welcome_archive_labels() {
	return [ 'category' => __( 'Categories', 'seo-magico' ), 'post_tag' => __( 'Tags', 'seo-magico' ), 'custom_taxonomies' => __( 'Other public taxonomies', 'seo-magico' ), 'author' => __( 'Authors', 'seo-magico' ) ];
}

/** Validate only the fields owned by this screen. Unrelated settings are never taken from POST. */
function smg_welcome_preferences( $input ) {
	if ( ! is_array( $input ) ) { return null; }
	foreach ( [ 'site_topic', 'model_selection', 'language' ] as $field ) {
		if ( ! isset( $input[$field] ) || ! is_string( $input[$field] ) ) { return null; }
	}
	$topic = sanitize_textarea_field( $input['site_topic'] );
	if ( strlen( $topic ) > 4000 || ! in_array( $input['model_selection'], smg_get_allowed_gemini_models(), true ) || ! in_array( $input['language'], smg_get_supported_generation_language_codes(), true ) ) { return null; }
	$clean = [ 'site_topic' => $topic, 'model_selection' => $input['model_selection'], 'language' => $input['language'] ];
    if ( 'openrouter' === smg_ai_setup_provider() ) unset( $clean['model_selection'] );
	foreach ( [ 'post_types_to_scan' => array_values( smg_welcome_post_types() ), 'archives_to_scan' => array_keys( smg_welcome_archive_labels() ) ] as $field => $allowed ) {
		$values = $input[$field] ?? [];
		if ( ! is_array( $values ) || count( $values ) > count( $allowed ) ) { return null; }
		foreach ( $values as $value ) { if ( ! is_string( $value ) || ! in_array( $value, $allowed, true ) ) { return null; } }
		if ( 'post_types_to_scan' === $field && in_array( 'product', $allowed, true ) ) { $values[] = 'product'; }
		$clean[$field] = array_values( array_unique( $values ) );
	}
	$active = smg_get_active_seo_integrations();
	if ( $active ) {
		if ( ! isset( $input['integration'] ) || ! is_string( $input['integration'] ) || ! in_array( $input['integration'], $active, true ) ) { return null; }
		$clean['integration'] = $input['integration'];
	}
	return $clean;
}

/** The full-screen Settings sanitizer drops omitted options. Only our allowlisted partial patch
 * is accepted here. Keep the existing encryption filters active and preserve raw encrypted values.
 */
function smg_welcome_with_raw_settings( $callback ) {
	$filters = [ 'sanitize_option_smg_settings' => 'smg_sanitize_options', 'option_smg_settings' => 'smg_decrypt_settings_secrets_for_runtime' ];
	$removed = [];
	foreach ( $filters as $tag => $fn ) {
		$priority = has_filter( $tag, $fn );
		if ( false !== $priority ) { remove_filter( $tag, $fn, $priority ); $removed[$tag] = $priority; }
	}
	try { return $callback(); }
	finally { foreach ( $removed as $tag => $priority ) { add_filter( $tag, $filters[$tag], $priority, 1 ); } }
}

function smg_welcome_write_preferences( array $clean ) {
	$saved = smg_welcome_with_raw_settings( static function () use ( $clean ) {
		$old = get_option( 'smg_settings', [] );
		$old = is_array( $old ) ? $old : [];
		$new = array_replace( $old, $clean );
		update_option( 'smg_settings', $new );
		$stored = get_option( 'smg_settings', [] );
		foreach ( $clean as $field => $value ) { if ( ! is_array( $stored ) || ! array_key_exists( $field, $stored ) || $stored[$field] !== $value ) { return false; } }
		return true;
	} );
	if ( $saved && function_exists( 'smg_invalidate_content_attention_snapshot' ) ) { smg_invalidate_content_attention_snapshot(); }
	return $saved;
}

/** Test once through the existing VNext provider-check. Failed candidates never replace a saved key. */
function smg_welcome_normalize_key( $candidate ) {
    return smg_normalize_gemini_access_key( $candidate );
}
function smg_welcome_connect( $candidate ) {
    $candidate = smg_welcome_normalize_key( $candidate );
    if ( '' === $candidate ) { $candidate = smg_welcome_read_key(); }
    if ( '' === $candidate ) { return 'key_missing'; }
    if ( ! smg_gemini_access_key_format_valid( $candidate ) ) { return 'key_format'; }
    $result = smg_test_gemini_api( $candidate );
    if ( is_wp_error( $result ) ) {
        $data = $result->get_error_data();
        $http = is_array( $data ) ? (int) ( $data['status'] ?? $data['status_code'] ?? 0 ) : 0;
        $code = $result->get_error_code();
        if ( 'invalid_api_key_format' === $code || 'invalid_provider_credential' === $code ) { return 'key_format'; }
        if ( in_array( $code, [ 'vnext_qa_not_enabled', 'vnext_qa_not_provisioned', 'vnext_installation_not_registered', 'pro_session_incomplete' ], true ) ) { return 'qa_unavailable'; }
        $rejected = in_array( $code, [ 'provider_key_rejected', 'gemini_key_invalid', 'provider_authentication_failed' ], true );
        if ( $rejected && hash_equals( $candidate, smg_welcome_read_key() ) ) {
            smg_store_gemini_api_validation_state( $candidate, 'invalid', __( 'The last access check did not succeed.', 'seo-magico' ) );
        }
        // An outage does not prove that a previously validated key has become invalid.
        if ( 429 === $http ) { return 'rate_limit'; }
        if ( $rejected ) { return 'key_rejected'; }
        if ( 'provider_permission_denied' === $code ) { return 'key_permission'; }
        return 'unavailable';
    }
    if ( ! is_array( $result ) || true !== ( $result['valid'] ?? false ) ) { return 'unavailable'; }
    $stored = smg_welcome_with_raw_settings( static function () use ( $candidate ) { return smg_store_gemini_api_key( $candidate ); } );
    if ( true !== $stored || ! hash_equals( $candidate, smg_welcome_read_key() ) ) { return 'storage'; }
    if ( class_exists( 'SMG_VNext_Commercial_Client' ) && SMG_VNext_Commercial_Client::configured() ) { SMG_VNext_Commercial_Client::connect(); }
    smg_store_gemini_api_validation_state( $candidate, 'valid', smg_vnext_generation_service_enabled() ? __( 'Connection verified. Your key is saved securely.', 'seo-magico' ) : __( 'Google API access verified. Your key is saved securely. AI generation still requires an authorized SEO Magic service.', 'seo-magico' ) );
    return 'valid' === smg_welcome_key_status() ? ( smg_vnext_generation_service_enabled() ? 'connected' : 'connected_local' ) : 'storage';
}
function smg_welcome_connection_messages() {
    return [
        'key_missing' => __( 'Paste your Gemini API key first.', 'seo-magico' ),
        'key_format' => __( 'Copy only the API key from Google AI Studio, including AQ. if present, without quotes, spaces inside the key or a URL. Your saved key has not been replaced.', 'seo-magico' ),
        'key_rejected' => __( 'Google rejected this key. Check that it belongs to an active Gemini project. Your saved key has not been replaced.', 'seo-magico' ),
        'key_permission' => __( 'Google denied access. Review the Gemini API permissions and key restrictions in your project.', 'seo-magico' ),
        'rate_limit' => __( 'The access check was rate limited. Check your Google project limits before retrying.', 'seo-magico' ),
        'qa_unavailable' => __( 'SEO Magic could not connect to its service. Check your website connection and try again.', 'seo-magico' ),
        'unavailable' => __( 'The connection could not be checked. The service may be temporarily unavailable. Your saved key has not been replaced.', 'seo-magico' ),
        'storage' => __( 'Access was checked, but secure key storage could not be confirmed. Review the saved key before continuing.', 'seo-magico' ),
        'connected' => __( 'Connection verified. Your key is saved securely.', 'seo-magico' ),
        'connected_local' => __( 'Google API access verified. Your key is saved securely. AI generation still requires an authorized SEO Magic service.', 'seo-magico' ),
    ];
}
function smg_welcome_connection_label( $status ) {
    if ( 'valid' === $status ) { return __( 'Saved key · Last access check successful', 'seo-magico' ); }
    if ( 'missing' === $status ) { return __( 'Not connected yet', 'seo-magico' ); }
    if ( 'invalid' === $status ) { return __( 'Saved key · Access rejected', 'seo-magico' ); }
    return __( 'Saved key · Access not verified', 'seo-magico' );
}
function smg_welcome_notice_key() { return 'smg_welcome_notice_' . (int) get_current_user_id(); }
function smg_welcome_setup_redirect( $code ) {
    set_transient( smg_welcome_notice_key(), $code, 120 );
    wp_safe_redirect( admin_url( 'admin.php?page=smg-welcome' ) );
    exit;
}
function smg_welcome_require_setup_step() {
    $state = smg_welcome_state();
    if ( 'active' !== $state['status'] || 1 !== $state['step'] ) { wp_die( esc_html__( 'The guide has changed. Reopen it and try again.', 'seo-magico' ), '', [ 'response' => 400 ] ); }
    return $state;
}
function smg_welcome_connection_request() {
    smg_welcome_guard();
    smg_welcome_require_setup_step();
    if ( ! isset( $_POST['smg_setup_key'] ) || ! is_string( $_POST['smg_setup_key'] ) ) { return 'key_format'; }
    return smg_welcome_connect( wp_unslash( $_POST['smg_setup_key'] ) );
}
add_action( 'admin_post_smg_welcome_connect', 'smg_welcome_handle_connection' );
function smg_welcome_handle_connection() {
    smg_welcome_setup_redirect( smg_welcome_connection_request() );
}
add_action( 'wp_ajax_smg_welcome_connect', 'smg_welcome_ajax_connection' );
function smg_welcome_ajax_connection() {
    $code = smg_welcome_connection_request();
    $messages = smg_welcome_connection_messages();
    $status = smg_welcome_key_status();
    // Only allowlisted UI copy; never relay raw provider diagnostics or credentials.
    wp_send_json_success( [ 'code' => $code, 'message' => $messages[$code], 'key_status' => $status, 'key_label' => smg_welcome_connection_label( $status ) ] );
}
add_action( 'admin_post_smg_welcome_setup', 'smg_welcome_handle_setup' );
function smg_welcome_handle_setup() {
    smg_welcome_guard();
    $state = smg_welcome_require_setup_step();
    $command = isset( $_POST['smg_setup_command'] ) && is_string( $_POST['smg_setup_command'] ) ? sanitize_key( wp_unslash( $_POST['smg_setup_command'] ) ) : '';
    if ( 'next' !== $command ) { wp_die( esc_html__( 'Invalid request.', 'seo-magico' ), '', [ 'response' => 400 ] ); }
    $input = isset( $_POST['smg_setup'] ) && is_array( $_POST['smg_setup'] ) ? wp_unslash( $_POST['smg_setup'] ) : null;
    $clean = smg_welcome_preferences( $input );
    if ( null === $clean ) { smg_welcome_setup_redirect( 'preferences' ); }
    if ( ! smg_welcome_write_preferences( $clean ) ) { smg_welcome_setup_redirect( 'preferences_storage' ); }
    $state['step'] = 2;
    if ( ! smg_welcome_save_state( $state ) ) { smg_welcome_setup_redirect( 'preferences_storage' ); }
    smg_welcome_setup_redirect( 'manual' );
}

function smg_welcome_environment() {
	$provider = smg_get_metadata_provider();
	$labels = smg_get_seo_integration_labels();
	return [
		'woocommerce' => class_exists( 'WooCommerce' ),
		'pro' => function_exists( 'smg_is_pro_active' ) && smg_is_pro_active(),
		'pro_installed' => defined( 'SMG_PRO_VNEXT_PACKAGE' ) || function_exists( 'smg_register_license_page' ),
		'provider' => $provider,
		'provider_label' => $labels[$provider] ?? '',
		'key_status' => 'openrouter' === smg_ai_setup_provider() ? ( smg_or_saved_key() !== '' ? 'valid' : 'missing' ) : smg_welcome_key_status(),
	];
}

/** Only a stored-HTML hint: ignore unsupported/oversized content and fragment/non-web URLs. */
function smg_welcome_has_internal_link( $html ) {
	if ( ! is_string( $html ) || strlen( $html ) > 131072 || ! class_exists( 'WP_HTML_Tag_Processor' ) ) { return null; }
	$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	if ( '' === $host ) { return null; }
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'A' ) ) {
		$href = $tags->get_attribute( 'href' );
		if ( ! is_string( $href ) ) { continue; }
		$href = trim( $href );
		if ( '' === $href || '#' === $href[0] || '?' === $href[0] || preg_match( '/[\x00-\x20\\\\]/', $href ) ) { continue; }
		$parts = wp_parse_url( $href );
		if ( ! is_array( $parts ) ) { continue; }
		if ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true ) ) { continue; }
		if ( isset( $parts['host'] ) ) { if ( strtolower( $parts['host'] ) === $host && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) ) { return true; } }
		elseif ( ! isset( $parts['scheme'] ) && ! empty( $parts['path'] ) && 0 !== strpos( $href, '//' ) ) { return true; }
	}
	return false;
}

/** Sample at most 100 posts and 100 raster images; no mutations, remote calls or rendered-HTML claims. */
function smg_welcome_scan( $provider ) {
	$limit = 100;
	$types = array_values( array_intersect( smg_get_active_post_types(), smg_welcome_post_types() ) );
	$out = [ 'posts' => 0, 'products' => 0, 'meta_missing' => 0, 'metadata_available' => '' !== $provider, 'images' => 0, 'alt_review' => 0, 'post_limited' => false, 'image_limited' => false, 'link_checked' => 0, 'link_review' => 0 ];
	if ( $types ) {
		$ids = get_posts( [ 'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => $limit + 1, 'fields' => 'ids', 'no_found_rows' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false, 'orderby' => 'date', 'order' => 'DESC' ] );
		$out['post_limited'] = count( $ids ) > $limit;
		$ids = array_slice( $ids, 0, $limit );
		if ( $ids ) { update_meta_cache( 'post', $ids ); }
		foreach ( $ids as $id ) {
			if ( ! current_user_can( 'edit_post', $id ) || ( $provider && smg_is_post_noindex( $id, $provider ) ) ) { continue; }
			if ( 'product' === get_post_type( $id ) ) { ++$out['products']; } else { ++$out['posts']; }
			$links = smg_welcome_has_internal_link( get_post_field( 'post_content', $id, 'raw' ) );
			if ( null !== $links ) { ++$out['link_checked']; if ( ! $links ) { ++$out['link_review']; } }
			if ( $provider && ( '' === trim( smg_get_seo_meta_value( $id, 'meta_title', $provider ) ) || '' === trim( smg_get_seo_meta_value( $id, 'meta_description', $provider ) ) ) ) { ++$out['meta_missing']; }
		}
	}
	$images = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => smg_get_raster_image_mime_types(), 'posts_per_page' => $limit + 1, 'fields' => 'ids', 'no_found_rows' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false, 'orderby' => 'date', 'order' => 'DESC' ] );
	$out['image_limited'] = count( $images ) > $limit;
	$images = array_slice( $images, 0, $limit );
	if ( $images ) { update_meta_cache( 'post', $images ); }
	foreach ( $images as $id ) {
		if ( ! current_user_can( 'edit_post', $id ) ) { continue; }
		++$out['images'];
		if ( '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) { ++$out['alt_review']; }
	}
	return $out;
}

function smg_welcome_render_setup( $env, $notice = '' ) {
    $options = get_option( 'smg_settings', [] );
    $options = is_array( $options ) ? $options : [];
    $active = smg_get_active_seo_integrations();
    $labels = smg_get_seo_integration_labels();
    $types = $options['post_types_to_scan'] ?? [ 'post', 'page' ];
    $model = smg_get_default_ai_model();
    $language = smg_get_default_generation_language_code( $options );
    $archives = smg_get_active_archive_options();
    $messages = smg_welcome_connection_messages();
    $connection_notice = isset( $messages[$notice] ) ? $messages[$notice] : '';
    ?>
    <p class="smg-welcome-intro"><?php esc_html_e( 'Choose your AI provider, then tell SEO Magic what you want to optimize. You can also start with manual tools.', 'seo-magico' ); ?></p>
    <?php smg_render_ai_setup_selector( 'smg-welcome' ); if ( 'openrouter' === smg_ai_setup_provider() ) : smg_render_openrouter_preview( 'smg-welcome' ); else : ?>
    <section class="smg-welcome-section smg-connect-card"><div class="smg-section-title"><span class="dashicons dashicons-admin-network" aria-hidden="true"></span><h2><?php esc_html_e( '1. Connect Gemini', 'seo-magico' ); ?></h2></div>
    <ol class="smg-welcome-steps"><li><a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Google AI Studio', 'seo-magico' ); ?></a> — <?php esc_html_e( 'Sign in with your Google account.', 'seo-magico' ); ?></li><li><?php esc_html_e( 'Create an API key in your Google project and copy it.', 'seo-magico' ); ?></li><li><?php esc_html_e( 'Paste only the key and test the connection here.', 'seo-magico' ); ?></li></ol>
    <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="smg-welcome-setup smg-key-form" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-checking="<?php esc_attr_e( 'Checking connection…', 'seo-magico' ); ?>" data-failed="<?php esc_attr_e( 'The check could not finish. No new key was confirmed. Try again later.', 'seo-magico' ); ?>">
        <?php smg_welcome_nonce_field(); ?><input type="hidden" name="action" value="smg_welcome_connect">
        <label for="smg-setup-key"><?php esc_html_e( 'Google Gemini API Key', 'seo-magico' ); ?></label>
        <div class="smg-key-row"><input id="smg-setup-key" name="smg_setup_key" type="password" value="" maxlength="512" autocomplete="new-password" spellcheck="false" aria-describedby="smg-key-status smg-key-hint" data-empty-placeholder="<?php esc_attr_e( 'Paste your Gemini API key', 'seo-magico' ); ?>" placeholder="<?php echo esc_attr( 'missing' === $env['key_status'] ? __( 'Paste your Gemini API key', 'seo-magico' ) : '••••••••••••' ); ?>"><button type="submit" class="button smg-welcome-primary"><?php esc_html_e( 'Save and test connection', 'seo-magico' ); ?></button></div>
        <p id="smg-key-status" class="smg-key-state" data-key-status="<?php echo esc_attr( $env['key_status'] ); ?>"><?php echo esc_html( smg_welcome_connection_label( $env['key_status'] ) ); ?></p>
        <p class="smg-welcome-small"><?php esc_html_e( 'Saving and testing connects your website to SEO Magic and Google. Site address and installation proof are sent to SEO Magic; AI content is sent only when you use an AI feature.', 'seo-magico' ); ?></p>
        <p id="smg-key-hint" class="smg-welcome-small"><?php esc_html_e( 'Leave the field empty to test the saved key, or paste a new key to replace it after a successful check.', 'seo-magico' ); ?></p>
        <p class="smg-key-feedback <?php echo esc_attr( in_array( $notice, [ 'connected', 'connected_local' ], true ) ? 'is-success' : ( $connection_notice ? 'is-error' : '' ) ); ?>" role="status" aria-live="polite" <?php if ( '' === $connection_notice ) : ?>hidden<?php endif; ?>><?php echo esc_html( $connection_notice ); ?></p>
    </form>
    <?php if ( ! smg_vnext_generation_service_enabled() ) : ?><p class="smg-welcome-small"><?php esc_html_e( 'You can use manual tools while the service is unavailable. Connect your Gemini key to enable AI generation.', 'seo-magico' ); ?></p><?php endif; ?>
    <p class="smg-welcome-small"><?php esc_html_e( 'A successful check saves the key encrypted. The key is sent to Google, directly or through the authorized SEO Magic service. No content is generated. Access does not guarantee generation, model availability or quota.', 'seo-magico' ); ?> <a href="<?php echo esc_url( smg_get_tutorial_video_url( 'gemini_api' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch video tutorial', 'seo-magico' ); ?></a>.</p></section><?php endif; ?>
    <form id="smg-welcome-preferences" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="smg-welcome-setup">
        <?php smg_welcome_nonce_field(); ?><input type="hidden" name="action" value="smg_welcome_setup"><input type="hidden" name="smg_setup_command" value="next">
		<section class="smg-welcome-section"><h2><?php esc_html_e( '2. Main settings', 'seo-magico' ); ?></h2>
		<label for="smg-setup-topic"><?php esc_html_e( 'Main Site Topic', 'seo-magico' ); ?></label><textarea name="smg_setup[site_topic]" id="smg-setup-topic" maxlength="1000" rows="3" placeholder="<?php esc_attr_e( 'What is your website about? Who is it for?', 'seo-magico' ); ?>"><?php echo esc_textarea( $options['site_topic'] ?? '' ); ?></textarea>
		<div class="smg-welcome-grid smg-welcome-model-grid"><?php if ( 'gemini' === smg_ai_setup_provider() ) : ?><div class="smg-welcome-model-field"><label for="smg-setup-model"><?php esc_html_e( 'Default AI Model', 'seo-magico' ); ?></label><p class="smg-welcome-small smg-model-choice-help"><?php esc_html_e( 'Choose a model based on the tokens and requests available in your API project. Free access is subject to Google quotas; paid-only models require billing.', 'seo-magico' ); ?></p><select class="smg-provider-select" id="smg-setup-model" name="smg_setup[model_selection]">
		<?php smg_render_gemini_model_options( $model ); ?></select></div><?php else : ?><input type="hidden" name="smg_setup[model_selection]" value="<?php echo esc_attr( $model ); ?>"><?php endif; ?>
		<div><label for="smg-setup-language"><?php esc_html_e( 'Generation Language', 'seo-magico' ); ?></label><select id="smg-setup-language" name="smg_setup[language]">
		<?php foreach ( smg_get_supported_generation_languages( true ) as $id => $label ) : ?><option value="<?php echo esc_attr( $id ); ?>" <?php selected( $language, $id ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></div></div>
		<?php if ( 'gemini' === smg_ai_setup_provider() ) smg_render_gemini_billing_help(); ?>
		<label<?php if ( $active ) : ?> for="smg-setup-provider"<?php endif; ?>><?php esc_html_e( 'SEO Plugin Integration', 'seo-magico' ); ?></label>
		<?php if ( ! $active ) : ?><p class="smg-welcome-small"><?php esc_html_e( 'SEO Magic standalone metadata is active.', 'seo-magico' ); ?></p><?php else : ?><select id="smg-setup-provider" name="smg_setup[integration]" required>
		<?php if ( '' === $env['provider'] ) : ?><option value="" selected disabled><?php esc_html_e( 'Select your active SEO plugin', 'seo-magico' ); ?></option><?php endif; ?>
		<?php foreach ( $active as $id ) : ?><option value="<?php echo esc_attr( $id ); ?>" <?php selected( $env['provider'], $id ); ?>><?php echo esc_html( $labels[$id] ?? $id ); ?></option><?php endforeach; ?></select><?php if ( count( $active ) > 1 ) : ?><p><?php esc_html_e( 'Multiple supported SEO plugins are active. Review your integration to avoid conflicts.', 'seo-magico' ); ?></p><?php endif; ?><?php endif; ?>
		<fieldset><legend><?php esc_html_e( 'Scan Content Types', 'seo-magico' ); ?></legend><div class="smg-welcome-checks">
		<?php foreach ( smg_welcome_post_types() as $type ) : $obj = get_post_type_object( $type ); ?><label><input type="checkbox" name="smg_setup[post_types_to_scan][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, (array) $types, true ) || 'product' === $type ); ?> <?php disabled( 'product' === $type ); ?>><?php echo esc_html( $obj->labels->name ?? $type ); ?></label><?php endforeach; ?></div></fieldset>
		<?php if ( $env['woocommerce'] ) : ?><p><?php esc_html_e( 'WooCommerce products are always included in Metadata SEO when WooCommerce is active.', 'seo-magico' ); ?></p><?php endif; ?>
		<fieldset><legend><?php esc_html_e( 'Scan Taxonomies and Archives', 'seo-magico' ); ?></legend><div class="smg-welcome-checks"><?php foreach ( smg_welcome_archive_labels() as $id => $label ) : ?><label><input type="checkbox" name="smg_setup[archives_to_scan][]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $archives, true ) ); ?>><?php echo esc_html( $label ); ?></label><?php endforeach; ?></div></fieldset>
		<p><?php esc_html_e( 'Autopilot, Google integrations and advanced settings remain unchanged. They are optional and can be configured later.', 'seo-magico' ); ?></p></section>

    </form>
    <p class="smg-welcome-small"><?php esc_html_e( 'Next saves your main settings. Only the connection button saves a new API key. You can continue without AI.', 'seo-magico' ); ?></p>
    <?php
}

function smg_welcome_render_scan( $env ) {
    $scan = smg_welcome_scan( $env['provider'] );
    $metrics = [
        [ __( 'Published content reviewed', 'seo-magico' ), $scan['posts'] + $scan['products'], 'admin-page' ],
        [ __( 'Images reviewed', 'seo-magico' ), $scan['images'], 'format-image' ],
    ];
    if ( $env['woocommerce'] ) { $metrics[] = [ __( 'Products reviewed', 'seo-magico' ), $scan['products'], 'cart' ]; }
    $free = [
        [ __( 'Metadata SEO', 'seo-magico' ), $scan['metadata_available'] ? $scan['meta_missing'] : '—', __( 'Content missing a saved SEO title or description', 'seo-magico' ) ],
        [ __( 'Multimedia SEO', 'seo-magico' ), $scan['alt_review'], __( 'Images with empty alt text to review', 'seo-magico' ) ],
    ];
    $pro = [
        [ __( 'Auto-Linking', 'seo-magico' ), $scan['link_checked'] ? $scan['link_review'] . ' / ' . $scan['link_checked'] : '—', __( 'No internal link detected in stored HTML', 'seo-magico' ) ],
        [ __( 'Site Health Audit', 'seo-magico' ), null, __( 'Review more technical SEO issues in one place.', 'seo-magico' ) ],
    ];
    if ( $env['woocommerce'] ) { $pro[] = [ __( 'WooCommerce AI', 'seo-magico' ), null, __( 'Improve product titles, descriptions and tags.', 'seo-magico' ) ]; }
    ?>
    <p class="smg-welcome-intro"><?php esc_html_e( 'Your SEO at a glance. See what you can improve with Free and what Pro adds.', 'seo-magico' ); ?></p>
    <div class="smg-scan-grid"><?php foreach ( $metrics as $metric ) : ?><article><span class="dashicons dashicons-<?php echo esc_attr( $metric[2] ); ?>" aria-hidden="true"></span><strong><?php echo esc_html( (string) $metric[1] ); ?></strong><span><?php echo esc_html( $metric[0] ); ?></span></article><?php endforeach; ?></div>
    <div class="smg-plan-grid smg-scan-plans">
    <?php foreach ( [ [ 'Free', 'free', $free ], [ 'Pro', 'pro', $pro ] ] as $group ) : ?>
        <section class="smg-plan smg-plan-<?php echo esc_attr( $group[1] ); ?>"><header><span class="smg-eyebrow">SEO Magic <?php echo esc_html( $group[0] ); ?></span><h2><?php echo esc_html( 'free' === $group[1] ? __( 'Improve with Free', 'seo-magico' ) : __( 'Go further with Pro', 'seo-magico' ) ); ?></h2></header>
        <?php foreach ( $group[2] as $item ) : ?><article class="smg-scan-opportunity"><div><h3><?php echo esc_html( $item[0] ); ?></h3><p><?php echo esc_html( $item[2] ); ?></p></div><?php if ( null !== $item[1] ) : ?><strong><?php echo esc_html( (string) $item[1] ); ?></strong><?php endif; ?></article><?php endforeach; ?>
        </section>
    <?php endforeach; ?></div>
    <?php if ( ! $scan['metadata_available'] ) : ?><p class="smg-welcome-small"><?php esc_html_e( 'Select the correct SEO integration in the first step before editing metadata.', 'seo-magico' ); ?></p><?php endif; ?>
    <?php if ( '0' === (string) get_option( 'blog_public', '1' ) ) : ?><p class="smg-welcome-small"><strong><?php esc_html_e( 'Indexing:', 'seo-magico' ); ?></strong> <?php esc_html_e( 'WordPress is set to discourage search engine indexing. Review this setting before launching a public site.', 'seo-magico' ); ?></p><?php endif; ?>
    <p class="smg-welcome-small"><?php esc_html_e( 'Initial review of up to 100 recent published items and 100 images. No content changes.', 'seo-magico' ); ?> <?php if ( $scan['post_limited'] || $scan['image_limited'] ) { esc_html_e( 'More items may remain to review.', 'seo-magico' ); } ?></p>
    <p class="smg-welcome-small"><?php esc_html_e( 'Next, discover all your tools and the benefits of Pro.', 'seo-magico' ); ?></p>
    <?php
}

/** Distinguish included tools from optional paid add-on. */
function smg_welcome_checkout_plans() {
    return [
        [ 'name' => 'Personal', 'price' => '39', 'sites' => __( '1 production website', 'seo-magico' ), 'value' => __( 'Equivalent to USD 3.25/month', 'seo-magico' ), 'url' => 'https://seomagic.click/checkout/?add-to-cart=71', 'cta' => __( 'Buy Personal', 'seo-magico' ) ],
        [ 'name' => 'Agency', 'price' => '69', 'sites' => __( 'Up to 10 production websites', 'seo-magico' ), 'value' => __( 'USD 6.90 per site/year when using all 10', 'seo-magico' ), 'url' => 'https://seomagic.click/checkout/?add-to-cart=348', 'cta' => __( 'Buy Agency', 'seo-magico' ) ],
    ];
}
function smg_welcome_render_checkout_plans() {
    ?>
    <div class="smg-checkout-offer">
        <h3><?php esc_html_e( 'All Pro features. One annual payment.', 'seo-magico' ); ?></h3>
        <div class="smg-checkout-grid">
        <?php foreach ( smg_welcome_checkout_plans() as $plan ) : ?>
            <article class="smg-checkout-card">
                <h4><?php echo esc_html( $plan['name'] ); ?></h4>
                <p class="smg-checkout-price"><strong><?php echo esc_html( 'USD ' . $plan['price'] ); ?></strong> <span><?php esc_html_e( '/ year', 'seo-magico' ); ?></span></p>
                <p class="smg-checkout-sites"><?php echo esc_html( $plan['sites'] ); ?></p>
                <p class="smg-checkout-value"><?php echo esc_html( $plan['value'] ); ?></p>
                <a class="button smg-welcome-primary" href="<?php echo esc_url( $plan['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $plan['cta'] ); ?> →</a>
            </article>
        <?php endforeach; ?>
        </div>
        <p class="smg-checkout-terms"><?php esc_html_e( 'Both plans include all Pro features, updates and support for 365 days, plus unlimited development and staging sites. Manual renewal, no automatic recurring charges. 7-day money-back guarantee.', 'seo-magico' ); ?></p>
        <p class="smg-checkout-terms"><?php esc_html_e( 'No SEO Magic AI credits to buy. Google Gemini usage and any API charges are separate. The final price is shown at checkout.', 'seo-magico' ); ?> <a href="<?php echo esc_url( smg_get_pro_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View current prices and terms', 'seo-magico' ); ?></a>.</p>
    </div>
    <?php
}

/** Completion summary reuses the bounded local scan, not the full Dashboard statistics. */
function smg_welcome_render_completion_summary( $env ) {
    $scan = smg_welcome_scan( $env['provider'] );
    $items = $scan['posts'] + $scan['products'];
    $cards = [
        [ __( 'SEO title and description', 'seo-magico' ), $scan['metadata_available'] && $items > 0 ? (int) floor( 100 * ( $items - $scan['meta_missing'] ) / $items ) : null, $scan['metadata_available'] && $items > 0 ? $scan['meta_missing'] : null, __( 'Content items to review', 'seo-magico' ), 'smg-posts', __( 'Open Metadata SEO', 'seo-magico' ) ],
        [ __( 'Image ALT coverage', 'seo-magico' ), $scan['images'] > 0 ? (int) floor( 100 * ( $scan['images'] - $scan['alt_review'] ) / $scan['images'] ) : null, $scan['images'] > 0 ? $scan['alt_review'] : null, __( 'Images with empty ALT to review', 'seo-magico' ), 'smg-media', __( 'Open Multimedia SEO', 'seo-magico' ) ],
    ];
    ?>
    <div class="smg-completion-summary">
    <?php foreach ( $cards as $card ) : ?>
        <article class="smg-completion-card">
            <div class="smg-completion-percentage"><?php echo esc_html( null === $card[1] ? '—' : (string) $card[1] . '%' ); ?></div>
            <h2><?php echo esc_html( $card[0] ); ?></h2>
            <p><?php if ( null === $card[2] ) : esc_html_e( 'No eligible data to score.', 'seo-magico' ); else : ?><strong><?php echo esc_html( (string) $card[2] ); ?></strong> <?php echo esc_html( $card[3] ); endif; ?></p>
            <a class="button smg-welcome-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $card[4] ) ); ?>"><?php echo esc_html( $card[5] ); ?></a>
        </article>
    <?php endforeach; ?>
    </div>
    <p class="smg-welcome-small"><?php esc_html_e( 'Initial review of up to 100 recent published items and 100 images. No content changes.', 'seo-magico' ); ?></p>
    <?php
}

function smg_welcome_render_tools( $env, $completed = false ) {
    $free = [
        [ __( 'Metadata SEO', 'seo-magico' ), __( 'Write titles, search descriptions and social previews for posts, pages, products and archives. Review and save your own edits or Gemini suggestions.', 'seo-magico' ), 'admin.php?page=smg-posts' ],
        [ __( 'Multimedia SEO', 'seo-magico' ), __( 'Give images useful ALT text, titles, captions and descriptions. Work one at a time or in batches.', 'seo-magico' ), 'admin.php?page=smg-media' ],
        [ __( 'Content Assistant', 'seo-magico' ), __( 'Improve readability and structure without leaving WordPress. Review AI suggestions before saving.', 'seo-magico' ), 'admin.php?page=smg-assistant' ],
        [ __( 'Autopilot', 'seo-magico' ), __( 'Fill selected missing SEO fields on a schedule you control. Optional; disabled unless you enable it.', 'seo-magico' ), 'admin.php?page=smg-settings' ],
        [ __( 'Product SEO', 'seo-magico' ), __( 'Edit SEO titles and descriptions manually in the classic WooCommerce editor when SEO Magic manages metadata.', 'seo-magico' ), $env['woocommerce'] ? 'edit.php?post_type=product' : '' ],
    ];
    $woo = [ __( 'WooCommerce AI', 'seo-magico' ), __( 'Turn existing product information into better titles, short and long descriptions and tags. Save time on every product listing.', 'seo-magico' ), $env['woocommerce'] ? 'edit.php?post_type=product' : '' ];
    $pro = [
        [ __( 'Auto-Linking', 'seo-magico' ), __( 'Connect related pages and posts with relevant internal links. Find opportunities locally, even without a Gemini key.', 'seo-magico' ), 'admin.php?page=smg-auto-linking' ],
        [ __( 'Schema', 'seo-magico' ), __( 'Create and review structured data to help search engines understand your content.', 'seo-magico' ), 'admin.php?page=smg-schema' ],
        [ __( 'Site Health Audit', 'seo-magico' ), __( 'Find missing metadata, image issues and technical priorities in one local audit. Add PageSpeed checks when needed.', 'seo-magico' ), 'admin.php?page=smg-site-health' ],
        [ __( 'Backlink Audit', 'seo-magico' ), __( 'Make sense of incoming link reports: group domains, review concentrations and optionally check external risk signals.', 'seo-magico' ), 'admin.php?page=smg-backlink-audit' ],
        [ __( 'Keyword research and SEO analysis', 'seo-magico' ), __( 'Find keyword suggestions and analyze content to plan more relevant improvements.', 'seo-magico' ), 'admin.php?page=smg-assistant' ],
        [ __( 'Advanced Content Assistant', 'seo-magico' ), __( 'Add FAQ drafts, structured data and link suggestions to your writing workflow.', 'seo-magico' ), 'admin.php?page=smg-assistant' ],
        [ __( 'Bulk Keyword Manager', 'seo-magico' ), __( 'Manage SEO keywords across many WooCommerce products from the product list or Metadata bulk actions.', 'seo-magico' ), $env['woocommerce'] ? 'edit.php?post_type=product' : '' ],
        [ __( 'SEO monitoring', 'seo-magico' ), __( 'Review Site SEO Score and Auto-Linking Health from your dashboard to keep track of improvements.', 'seo-magico' ), 'admin.php?page=seo-magico' ],
        [ __( 'Advanced integrations', 'seo-magico' ), __( 'Use optional Search Console, Google services, ACF context and advanced model rules for more tailored workflows.', 'seo-magico' ), 'admin.php?page=smg-settings' ],
    ];
    if ( $env['woocommerce'] ) { array_unshift( $pro, $woo ); } else { $pro[] = $woo; }
    if ( $completed ) {
        ?>
        <?php smg_welcome_render_completion_summary( $env ); ?>
        <div class="smg-plan-grid smg-completed-tools<?php echo $env['pro'] ? '' : ' smg-completed-free'; ?>">
        <?php foreach ( [ [ 'Free', $free ], [ 'Pro', $env['pro'] ? $pro : [] ] ] as $group ) : if ( ! $group[1] ) { continue; } ?>
            <section class="smg-plan"><header><h2>SEO Magic <?php echo esc_html( $group[0] ); ?></h2></header>
            <?php foreach ( $group[1] as $tool ) : if ( ! $tool[2] ) { continue; } ?><article class="smg-plan-feature"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><div><a href="<?php echo esc_url( admin_url( $tool[2] ) ); ?>"><strong><?php echo esc_html( $tool[0] ); ?> →</strong></a><p><?php echo esc_html( $tool[1] ); ?></p></div></article><?php endforeach; ?></section>
        <?php endforeach; ?>
        </div><?php if ( ! $env['pro'] ) : ?><section class="smg-completion-upgrade"><div><h2>SEO Magic Pro</h2><p><?php esc_html_e( 'Unlock internal linking, structured data, SEO audits and advanced AI tools.', 'seo-magico' ); ?></p></div><a class="button smg-welcome-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=smg-license' ) ); ?>"><?php esc_html_e( 'Explore Pro plans', 'seo-magico' ); ?></a></section><?php else : ?><p><a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-license' ) ); ?>"><?php esc_html_e( 'Manage Pro license', 'seo-magico' ); ?></a></p><?php endif; ?>
        <?php
        return;
    }
    ?>
    <p class="smg-welcome-intro"><?php esc_html_e( 'Start with the tools you already have. Upgrade only if you need more ways to save time and improve your site.', 'seo-magico' ); ?></p>
    <div class="smg-plan-grid">
    <section class="smg-plan smg-plan-free"><header><span class="smg-eyebrow">SEO Magic Free</span><p class="smg-free-price"><strong>USD 0</strong> · <?php esc_html_e( 'No Pro license required', 'seo-magico' ); ?></p><h2><?php esc_html_e( 'Your everyday SEO toolkit', 'seo-magico' ); ?></h2><p><?php esc_html_e( 'Everything you need to start improving your content.', 'seo-magico' ); ?></p></header>
    <?php foreach ( $free as $tool ) : ?><article class="smg-plan-feature"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><div><h3><?php echo esc_html( $tool[0] ); ?></h3><p><?php echo esc_html( $tool[1] ); ?></p><?php if ( ! $tool[2] ) : ?><small><?php esc_html_e( 'Requires WooCommerce', 'seo-magico' ); ?></small><?php endif; ?></div></article><?php endforeach; ?></section>
    <section class="smg-plan smg-plan-pro"><header><span class="smg-eyebrow">SEO Magic Pro</span><h2><?php echo esc_html( $env['pro'] ? __( 'Your Pro toolkit', 'seo-magico' ) : __( 'Turn more SEO work into real progress', 'seo-magico' ) ); ?></h2><p><?php esc_html_e( 'Everything in Free, plus specialized optimization and deeper insights.', 'seo-magico' ); ?></p><?php if ( ! $env['pro'] ) { smg_welcome_render_checkout_plans(); } ?></header>
    <?php foreach ( $pro as $tool ) : ?><article class="smg-plan-feature"><span class="dashicons dashicons-star-filled" aria-hidden="true"></span><div><h3><?php echo esc_html( $tool[0] ); ?></h3><p><?php echo esc_html( $tool[1] ); ?></p><?php if ( ! $tool[2] ) : ?><small><?php esc_html_e( 'Requires WooCommerce', 'seo-magico' ); ?></small><?php endif; ?></div></article><?php endforeach; ?>
    <footer><p><?php esc_html_e( 'Use Pro with eligible free Gemini models. Google billing is separate.', 'seo-magico' ); ?></p><p><a href="<?php echo esc_url( admin_url( 'admin.php?page=smg-license' ) ); ?>"><?php esc_html_e( 'Manage Pro license', 'seo-magico' ); ?></a></p><?php if ( ! $env['pro_installed'] ) : ?><p><?php esc_html_e( 'Already purchased Pro? Install the add-on from your purchase, then activate your license.', 'seo-magico' ); ?></p><?php endif; ?></footer></section></div>
    <?php
}

function smg_welcome_faq() {
    return [
        [ __( 'How do I get a Gemini API key?', 'seo-magico' ), __( 'Sign in to Google AI Studio, open API keys, create a key in an active project and copy only the key. Paste it in step 1 and select Save and test connection.', 'seo-magico' ), 'https://aistudio.google.com/apikey', __( 'API keys', 'seo-magico' ) ],
        [ __( 'Why does my API key or connection fail?', 'seo-magico' ), __( 'Check that you copied the full key, not a project ID or URL. If Google refuses access, check the project and its API restrictions. A timeout or unavailable service does not prove your key is invalid. Google API access and the SEO Magic service connection are checked separately.', 'seo-magico' ), 'https://ai.google.dev/gemini-api/docs/api-key', __( 'Google API key help', 'seo-magico' ) ],
        [ __( 'Which Gemini model should I choose?', 'seo-magico' ), __( 'Start with 3.8 Flash. Use 3.6 Flash as an alternative or 3.5 Flash-Lite for many short tasks. Actual access and token limits depend on your Google project.', 'seo-magico' ), 'https://aistudio.google.com/rate-limit', __( 'Check your project rate limits', 'seo-magico' ) ],
        [ __( 'Does Gemini cost money if I buy SEO Magic Pro?', 'seo-magico' ), __( 'No paid Gemini plan is required by Pro. Eligible free models work within the Google project limits. Google bills any paid usage directly, separately from SEO Magic. A free-access model can also incur charges on a billed project.', 'seo-magico' ), 'https://ai.google.dev/gemini-api/docs/pricing', __( 'Google Gemini pricing', 'seo-magico' ) ],
        [ __( 'Can I use SEO Magic without another SEO plugin?', 'seo-magico' ), __( 'Yes. SEO Magic can manage its own metadata. If you use Yoast SEO, Rank Math or All in One SEO, choose the active provider instead. Avoid having multiple plugins write the same fields.', 'seo-magico' ), '', '' ],
        [ __( 'What is the difference between Free and Pro?', 'seo-magico' ), __( 'Free includes metadata, image SEO, Content Assistant, manual product SEO and optional Autopilot. Pro adds WooCommerce AI, internal linking, Schema and FAQ tools, keyword analysis, site health, backlinks and advanced integrations.', 'seo-magico' ), smg_is_pro_active() ? '' : smg_get_pro_upgrade_url(), smg_is_pro_active() ? '' : __( 'Explore Pro plans', 'seo-magico' ) ],
        [ __( 'What should I optimize first?', 'seo-magico' ), __( 'Review the local diagnostic in step 2. Begin with one incomplete SEO title or description, or one image that needs ALT text. Review the result before saving it.', 'seo-magico' ), '', '' ],
        [ __( 'What does the initial scan check?', 'seo-magico' ), __( 'It reviews recent published content, images, saved SEO fields and internal links. It is an initial overview, not a full site audit. Decorative images may have empty alt text, and your theme may provide metadata. No content is changed.', 'seo-magico' ), '', '' ],
        [ __( 'Does SEO Magic change my website automatically?', 'seo-magico' ), __( 'The welcome guide never changes content. Manual edits and AI suggestions require saving. Autopilot is optional and can make scheduled changes only if you enable and configure it.', 'seo-magico' ), '', '' ],
        [ __( 'Can I finish the guide without Gemini?', 'seo-magico' ), __( 'Yes. Continue to the local diagnostic and manual tools. You can come back to Welcome or Settings whenever you are ready. An AI key is required only for AI-powered tasks.', 'seo-magico' ), '', '' ],
        [ __( 'What does SEO Magic Pro cost?', 'seo-magico' ), __( 'Personal costs USD 39 for one production website; Agency costs USD 69 for up to ten. Both include the same Pro tools for 365 days, manual renewal and a 7-day refund guarantee. Google API charges are separate. Check the final price at checkout.', 'seo-magico' ), smg_is_pro_active() ? '' : smg_get_pro_upgrade_url(), smg_is_pro_active() ? '' : __( 'View current prices and terms', 'seo-magico' ) ],
        [ __( 'How do I activate my Pro license?', 'seo-magico' ), __( 'Install and activate the SEO Magic Pro add-on from your purchase. Open SEO Magic → License to activate or manage your license. The Free plugin must remain active.', 'seo-magico' ), '', '' ],
        [ __( 'Why did Optimize stop before showing a suggestion?', 'seo-magico' ), __( 'If the AI service is busy, rate limited or times out, no completed suggestion may be available. Do not keep submitting the same request. Check the project limits and try again later. Review the original content before making changes.', 'seo-magico' ), 'https://aistudio.google.com/rate-limit', __( 'Check your project rate limits', 'seo-magico' ) ],
    ];
}
function smg_welcome_render_help( $step ) {
    $faq = smg_welcome_faq();
    if ( 'openrouter' === smg_ai_setup_provider() ) {
        $faq[0] = [ __( 'Create an OpenRouter API key', 'seo-magico' ), __( 'Name the key SEO Magic. Tags are optional.', 'seo-magico' ) . ' ' . __( 'Choose an expiration date or no expiration.', 'seo-magico' ) . ' ' . __( 'Copy your key and paste it below. Keep it private.', 'seo-magico' ), 'https://openrouter.ai/keys', __( 'API keys', 'seo-magico' ) ];
        $faq[1] = [ __( 'Why does my API key or connection fail?', 'seo-magico' ), __( 'OpenRouter rejected the key. Check it and try again. Your saved key was not replaced.', 'seo-magico' ), 'https://openrouter.ai/keys', __( 'API keys', 'seo-magico' ) ];
        $faq[2] = [ __( 'Free models and limits', 'seo-magico' ), __( 'Free requests share an account-wide daily limit. Changing free models does not reset this limit.', 'seo-magico' ), 'https://openrouter.ai/collections/free-models/', __( 'Free models and limits', 'seo-magico' ) ];
        $faq[3] = [ __( 'Who pays for API usage?', 'seo-magico' ), __( 'Use your own OpenRouter API key. Model usage is billed by OpenRouter, not SEO Magic.', 'seo-magico' ), 'https://openrouter.ai/collections/free-models/', __( 'Free models and limits', 'seo-magico' ) ];
        $faq[9][0] = __( 'Can I finish the guide without an AI key?', 'seo-magico' );
        $faq[10][1] = __( 'Personal costs USD 39 for one production website; Agency costs USD 69 for up to ten. Both include the same Pro tools for 365 days, manual renewal and a 7-day refund guarantee. AI provider charges are separate. Check the final price at checkout.', 'seo-magico' );
        $faq[12][2] = 'https://openrouter.ai/collections/free-models/'; $faq[12][3] = __( 'Free models and limits', 'seo-magico' );
    }
    // Contextual question ordering, like the local assistant in Solviroa.
    $order = 2 === $step ? [ 6,7,8,4,9,0,1,2,3,5,10,11,12 ] : ( 3 === $step ? [ 10,5,11,3,6,9,4,8,7,0,1,2,12 ] : range( 0, count( $faq ) - 1 ) );
    ?>
    <div class="smg-help"><h2><span class="dashicons dashicons-format-chat" aria-hidden="true"></span> <?php esc_html_e( 'Ask SEO Magic', 'seo-magico' ); ?></h2><p><?php esc_html_e( 'Find answers about setup and optimization. Local help, no AI calls.', 'seo-magico' ); ?></p>
    <label for="smg-help-search" class="screen-reader-text"><?php esc_html_e( 'Search questions', 'seo-magico' ); ?></label><input type="search" id="smg-help-search" placeholder="<?php esc_attr_e( 'Search questions…', 'seo-magico' ); ?>" autocomplete="off" maxlength="120">
    <div class="smg-help-questions"><?php foreach ( $order as $i ) : $item = $faq[$i]; ?><details><summary><?php echo esc_html( $item[0] ); ?></summary><p><?php echo esc_html( $item[1] ); ?></p><?php if ( $item[2] ) : ?><a href="<?php echo esc_url( $item[2] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $item[3] ); ?> →</a><?php endif; ?></details><?php endforeach; ?></div>
    <p class="smg-help-empty" role="status" hidden><?php esc_html_e( 'No matching local answer. Try a shorter question or open the documentation.', 'seo-magico' ); ?></p><a href="<?php echo esc_url( smg_get_documentation_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the documentation', 'seo-magico' ); ?> →</a></div>
    <?php
}
function smg_render_welcome_page() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $state = smg_welcome_state(); $step = $state['step']; $env = smg_welcome_environment();
    $theme = 'dark' === get_user_meta( get_current_user_id(), 'smg_admin_theme', true ) ? 'smg-welcome-dark' : '';
    $titles = [ __( 'Set up SEO Magic', 'seo-magico' ), __( 'Find your SEO priorities', 'seo-magico' ), __( 'Start optimizing your website', 'seo-magico' ) ];
    $steps = [ [ __( 'Connect and configure', 'seo-magico' ), __( 'AI Provider', 'seo-magico' ) ], [ __( 'Review your website', 'seo-magico' ), __( 'Find the first improvements', 'seo-magico' ) ], [ __( 'Choose your tools', 'seo-magico' ), __( 'Free and Pro, explained', 'seo-magico' ) ] ];
    $notices = [ 'preferences' => __( 'Review the settings: one or more selections are invalid.', 'seo-magico' ), 'preferences_storage' => __( 'Setup could not be saved completely. Review the saved settings before trying again.', 'seo-magico' ) ];
    $notice = get_transient( smg_welcome_notice_key() );
    if ( false !== $notice ) { delete_transient( smg_welcome_notice_key() ); }
    ?>
    <div class="wrap smg-welcome <?php echo esc_attr( $theme ); ?>"><header class="smg-welcome-brand"><img src="<?php echo esc_url( SMG_PLUGIN_URL . 'assets/images/logo.svg' ); ?>" alt="" width="32" height="33"><strong>SEO Magic</strong><span><?php esc_html_e( 'Getting started', 'seo-magico' ); ?></span></header>
    <details class="smg-welcome-admin-notices" hidden><summary><?php esc_html_e( 'Other WordPress notices', 'seo-magico' ); ?></summary><div class="smg-welcome-notice-list"></div></details>
    <div class="smg-welcome-layout"><aside class="smg-welcome-rail">
    <section class="smg-guide-card"><div class="smg-welcome-logo"><img src="<?php echo esc_url( SMG_PLUGIN_URL . 'assets/images/logo.svg' ); ?>" alt="" width="82" height="85"></div>
    <div class="smg-rail-help"><?php smg_welcome_render_help( $step ); ?></div></section>
    <?php if ( 'active' === $state['status'] ) : ?><nav class="smg-progress-rail" aria-label="<?php esc_attr_e( 'Setup progress', 'seo-magico' ); ?>"><?php foreach ( $steps as $i => $item ) : ?><div class="smg-rail-step <?php echo esc_attr( $i+1 === $step ? 'is-current' : ( $i+1 < $step ? 'is-done' : '' ) ); ?>" <?php if ( $i+1 === $step ) : ?>aria-current="step"<?php endif; ?>><span class="smg-step-number"><?php echo esc_html( $i+1 < $step ? '✓' : (string) ( $i+1 ) ); ?></span><div><strong><?php echo esc_html( $item[0] ); ?></strong><small><?php echo esc_html( $item[1] ); ?></small></div></div><?php endforeach; ?></nav><?php endif; ?>
    </aside>
    <section class="smg-welcome-shell" aria-labelledby="smg-welcome-title"><div class="smg-welcome-hero"><span class="smg-eyebrow"><?php if ( 'active' === $state['status'] ) { /* translators: %d: Current step of the three-step guide. */ echo esc_html( sprintf( __( 'Step %d of 3', 'seo-magico' ), $step ) ); } else { esc_html_e( 'Getting started', 'seo-magico' ); } ?></span><h1 id="smg-welcome-title"><?php echo esc_html( 'active' === $state['status'] ? $titles[$step-1] : ( 'completed' === $state['status'] ? __( 'You are ready to optimize', 'seo-magico' ) : __( 'Your guide is always here', 'seo-magico' ) ) ); ?></h1></div>
    <div class="smg-welcome-content">
    <?php if ( is_string( $notice ) && isset( $notices[$notice] ) ) : ?><p role="status" class="smg-key-feedback is-error"><?php echo esc_html( $notices[$notice] ); ?></p><?php endif; ?>
    <?php if ( 'completed' === $state['status'] ) : ?><p><?php esc_html_e( 'Setup complete. Open any of your tools below or return to the dashboard.', 'seo-magico' ); ?></p><?php smg_welcome_render_tools( $env, true ); ?><?php elseif ( 'active' !== $state['status'] ) : ?><p><?php esc_html_e( 'You can revisit the guide at any time. Your settings will not be reset.', 'seo-magico' ); ?></p><?php elseif ( 1 === $step ) : smg_welcome_render_setup( $env, is_string( $notice ) ? $notice : '' ); elseif ( 2 === $step ) : smg_welcome_render_scan( $env ); else : smg_welcome_render_tools( $env ); endif; ?>
    </div>
    <form class="smg-welcome-actions" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><?php smg_welcome_nonce_field(); ?><input type="hidden" name="action" value="smg_welcome_step"><input type="hidden" name="smg_welcome_step" value="<?php echo esc_attr( (string) $step ); ?>">
    <?php if ( 'active' === $state['status'] ) : ?><?php if ( $step > 1 ) : ?><button class="button" name="smg_welcome_command" value="back"><?php esc_html_e( 'Back', 'seo-magico' ); ?></button><?php endif; ?><?php if ( 1 === $step ) : ?><button type="submit" form="smg-welcome-preferences" class="button smg-welcome-primary"><?php esc_html_e( 'Next', 'seo-magico' ); ?> →</button><?php else : ?><button class="button smg-welcome-primary" name="smg_welcome_command" value="<?php echo esc_attr( 3 === $step ? 'finish' : 'next' ); ?>"><?php echo esc_html( 3 === $step ? __( 'Finish', 'seo-magico' ) : __( 'Next', 'seo-magico' ) ); ?> →</button><?php endif; ?><?php else : ?><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=seo-magico' ) ); ?>"><?php esc_html_e( 'Dashboard', 'seo-magico' ); ?></a><button class="button smg-welcome-primary" name="smg_welcome_command" value="restart"><?php esc_html_e( 'Restart guide', 'seo-magico' ); ?></button><?php endif; ?></form>
    </section></div></div><?php
}
