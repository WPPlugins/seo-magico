<?php
/**
 * SEO Magic - WooCommerce Module
 * Carga dependencias (AJAX + UI inline) y asegura que no quede el metabox antiguo.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists('SMG_Woo_Module') ) :

class SMG_Woo_Module {

    public function __construct() {
        // Cargar cuando todo esté disponible
        add_action( 'init', array( $this, 'bootstrap' ), 20 );
    }

    public function bootstrap() {
        // Verificar WooCommerce presente
        if ( ! class_exists('WooCommerce') ) {
            return;
        }

        // Native manual SEO fields; third-party providers retain their own editor.
        require_once SMG_PLUGIN_PATH . 'includes/woo/product-seo-fields.php';

        // Handlers AJAX del módulo Woo (Esto está correcto)
        $ajax = trailingslashit( SMG_PLUGIN_PATH ) . 'includes/woo/class-smg-ajax-woo-handler.php';
        if ( file_exists( $ajax ) ) {
            require_once $ajax;
            if ( class_exists('SMG_Ajax_Woo_Handler') ) {
                $GLOBALS['smg_ajax_woo_handler'] = new SMG_Ajax_Woo_Handler();
            }
        }

    }
}

endif;

new SMG_Woo_Module();