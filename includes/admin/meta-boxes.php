<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Link Assistant (PRO) — Metabox en el editor
add_action('add_meta_boxes', function () {
    // Obtener los tipos de post activos desde las opciones o usar defaults
    $options = get_option('smg_settings');
    $active_post_types = smg_get_active_post_types(); // <-- Usar la función que ya filtra los productos
    
    // Filtrar para asegurar que sean válidos y públicos (por si acaso)
    $valid_screens = [];
    foreach ($active_post_types as $pt) {
        $post_type_obj = get_post_type_object($pt);
        if ($post_type_obj && $post_type_obj->public && $post_type_obj->show_ui) {
            $valid_screens[] = $pt;
        }
    }

    // Permitir a otros modificar las pantallas donde aparece el metabox
    $screens = apply_filters('smg_link_assistant_screens', $valid_screens);

    foreach ($screens as $screen) {
        if ( $screen === 'product' ) { continue; } // <-- extra por si un filtro externo re-agrega product
        add_meta_box(
            'smg_link_assistant',
            __('Link Assistant', 'seo-magico') . ' <span class="smg-pro-label">PRO</span>',
            'smg_render_link_assistant_metabox',
            $screen,
            'side',
            'high'
        );
    }
});

/**
 * Renderiza el contenido del metabox Link Assistant.
 *
 * @param WP_Post $post El objeto del post actual que se está editando.
 */
function smg_render_link_assistant_metabox($post) {
    // Verificar si $post es un objeto válido y tiene ID
    if ( ! is_object($post) || ! isset($post->ID) ) {
        echo '<p>' . esc_html__('Error: Could not retrieve post information.', 'seo-magico') . '</p>';
        return;
    }

    $is_gemini_ready  = function_exists( 'smg_is_gemini_api_configured' ) ? smg_is_gemini_api_configured() : false;
    $is_pro           = function_exists( 'smg_is_pro_active' ) ? smg_is_pro_active() : false;
    $settings_url     = function_exists( 'smg_get_settings_page_url' ) ? smg_get_settings_page_url() : admin_url( 'admin.php?page=smg-settings' );
    $docs_url         = function_exists( 'smg_get_gemini_api_documentation_url' ) ? smg_get_gemini_api_documentation_url() : 'https://aistudio.google.com/api-keys';
    $pro_url          = function_exists( 'smg_get_pro_upgrade_url' ) ? smg_get_pro_upgrade_url() : 'https://seomagic.click/';
    $validation_state = function_exists( 'smg_get_gemini_api_validation_state' ) ? smg_get_gemini_api_validation_state() : [ 'status' => 'missing', 'message' => '' ];
    $status           = sanitize_key( (string) ( $validation_state['status'] ?? 'missing' ) );
    $status_message   = sanitize_text_field( (string) ( $validation_state['message'] ?? '' ) );

    if ( ! $is_gemini_ready ) {
        $headline = __( 'Set up your Gemini API key first.', 'seo-magico' );
        $message  = __( 'SEO Magic needs your Google Gemini API key to activate the assistant.', 'seo-magico' );

        if ( 'invalid' === $status ) {
            $headline = __( 'This Gemini API key is not valid yet.', 'seo-magico' );
            $message  = $status_message ? $status_message : __( 'SEO Magic stays locked because the saved value does not appear to be a valid Gemini API key.', 'seo-magico' );
        } elseif ( 'unverified' === $status ) {
            $headline = __( 'We could not validate this Gemini API key yet.', 'seo-magico' );
            $message  = $status_message ? $status_message : __( 'SEO Magic stays locked until a valid Gemini API key is confirmed.', 'seo-magico' );
        }
        ?>
        <div class="smg-gemini-metabox-gate">
            <p><strong><?php echo esc_html( $headline ); ?></strong></p>
            <p><?php echo esc_html( $message ); ?></p>
            <p><?php esc_html_e( 'Gemini API key = key for AI features.', 'seo-magico' ); ?></p>
            <p class="smg-gemini-metabox-gate__actions">
                <a href="<?php echo esc_url( $settings_url ); ?>" class="button button-primary"><?php esc_html_e( 'Configure Gemini API', 'seo-magico' ); ?></a>
                <a href="<?php echo esc_url( $docs_url ); ?>" class="button button-secondary" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View Documentation', 'seo-magico' ); ?></a>
            </p>
        </div>
        <?php
        return;
    }

    if ( ! $is_pro ) {
        ?>
        <div class="smg-link-assistant-widget smg-link-assistant-widget--locked" aria-disabled="true">
            <p class="description smg-la-description"><?php esc_html_e('Find and insert internal/external links without leaving the editor.', 'seo-magico'); ?></p>

            <button type="button" class="button smg-button-gradient smg-la-analyze" disabled>
                <?php esc_html_e('Analyze Links', 'seo-magico'); ?>
            </button>

            <div class="smg-la-results"></div>

            <p class="description smg-la-footer-note"><?php esc_html_e('Note: Uses the same suggestions engine as Auto-Linking.', 'seo-magico'); ?></p>
            <p class="description smg-pro-note"><a href="<?php echo esc_url( $pro_url ); ?>" class="smg-pro-inline-cta" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See SEO Magic Pro', 'seo-magico' ); ?></a></p>
        </div>
        <?php
        return;
    }

    // Crear el nonce para seguridad AJAX
    $nonce = wp_create_nonce('smg_link_assistant_nonce');

    // --- CORRECCIÓN CLAVE: Usar $post->ID aquí ---
    ?>
    <div id="smg-link-assistant"
         class="smg-link-assistant-widget"
         data-smg-link-assistant="1"
         data-post-id="<?php echo esc_attr($post->ID); ?>" <?php // <-- USA EL ID DEL POST ACTUAL ?>
         data-nonce="<?php echo esc_attr($nonce); ?>">

        <p class="description smg-la-description"><?php esc_html_e('Find and insert internal/external links without leaving the editor.', 'seo-magico'); ?></p>

        <button type="button" class="button smg-button-gradient smg-la-analyze">
            <?php esc_html_e('Analyze Links', 'seo-magico'); ?>
        </button>

        <div class="smg-la-loader" style="display:none;">
            <span class="spinner is-active"></span>
            <?php esc_html_e('Analyzing...', 'seo-magico'); ?>
        </div>

        <div class="smg-la-results">
            <?php /* Los resultados se cargarán aquí vía JS */ ?>
        </div>

        <p class="description smg-la-footer-note"><?php esc_html_e('Note: Uses the same suggestions engine as Auto-Linking.', 'seo-magico'); ?></p>
    </div>
    <?php
}

// Asegúrate de no tener otras funciones o código suelto en este archivo.
