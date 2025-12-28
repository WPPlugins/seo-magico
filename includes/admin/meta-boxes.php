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

    // Crear el nonce para seguridad AJAX
    $nonce = wp_create_nonce('smg_main_nonce');

    // --- CORRECCIÓN CLAVE: Usar $post->ID aquí ---
    ?>
    <div id="smg-link-assistant"
         data-post-id="<?php echo esc_attr($post->ID); ?>" <?php // <-- USA EL ID DEL POST ACTUAL ?>
         data-nonce="<?php echo esc_attr($nonce); ?>">

        <p class="description smg-la-description"><?php esc_html_e('Find and insert internal/external links without leaving the editor.', 'seo-magico'); ?></p>

        <button type="button" class="button button-primary smg-la-analyze">
            <?php esc_html_e('Analyze Links', 'seo-magico'); ?>
        </button>

        <div class="smg-la-loader">
            <span class="spinner is-active"></span>
            <?php esc_html_e('Analyzing…', 'seo-magico'); ?>
        </div>

        <div class="smg-la-results">
            <?php /* Los resultados se cargarán aquí vía JS */ ?>
        </div>

        <p class="description smg-la-footer-note"><?php esc_html_e('Note: Uses the same suggestions engine as Auto-Linking.', 'seo-magico'); ?></p>
    </div>
    <?php
}

// Asegúrate de no tener otras funciones o código suelto en este archivo.