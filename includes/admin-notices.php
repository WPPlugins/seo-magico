<?php
/**
 * Admin review notice (proper enqueue, logic & AJAX)
 *
 * @package SEO_Magic
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOM_Admin_Notices {
	// User meta keys
	const META_REVIEW_DONE         = 'seom_review_notice_done';
	const META_REVIEW_SNOOZE_UNTIL = 'seom_review_notice_snooze_until';

	// Nonce / AJAX
	const NONCE_ACTION = 'seom_review_notice_action';
	const AJAX_ACTION  = 'seom_dismiss_review_notice'; // <-- keep in sync with JS

	// When to start showing the notice
	const MIN_GENERATIONS = 20;

	// Snooze duration (in seconds) for "Remind me later"
	const SNOOZE_SECONDS = 14 * DAY_IN_SECONDS;

	/**
	 * Boot after WP is ready.
	 * We use 'init' to ensure pluggable functions like wp_get_current_user() exist.
	 */
	public static function bootstrap() {
		// Only continue in admin.
		if ( ! is_admin() ) {
			return;
		}

		// Capability check: 'init' hook ensures pluggable functions are ready.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_render_review_notice' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_handle_dismiss' ) );
	}

	/**
	 * Enqueue CSS/JS for the custom notice.
	 */
	public static function enqueue_assets() {
	    // --- Check if we are on a relevant admin page ---
	    // This prevents loading assets on every admin page.
	    $screen = get_current_screen();
	    if (!$screen || !strpos($screen->id, 'seo-magico')) {
	        // Only load if the screen ID contains 'seo-magico' (adjust if needed)
	        // OR if you want it on specific standard pages like 'dashboard', add checks here.
	        // For now, let's assume it should only appear on plugin pages or maybe dashboard.
	        // Example: if (!strpos($screen->id, 'seo-magico') && $screen->id !== 'dashboard') { return; }
	         if ($screen->id !== 'dashboard' && strpos($screen->id, 'seo-magico') === false) { return; }
	    }
	    // --- End Check ---

	    // Get plugin version safely
	    $plugin_data = get_plugin_data( dirname( __FILE__, 2 ) . '/seo-magic.php' );
	    $ver = isset( $plugin_data['Version'] ) ? $plugin_data['Version'] : '1.0.1';

	    // CSS
	    // Use get_theme_file_path() logic for robustness, adapting for plugins
	    $css_path_rel = '../assets/css/admin-notices.css'; // CORREGIDO: Ruta relativa desde /includes
	    $css_path_abs = plugin_dir_path( __FILE__ ) . $css_path_rel; // Resuelve a .../includes/../assets/...
	    $css_url      = plugins_url( $css_path_rel, __FILE__ ); // CORREGIDO: Basado en __FILE__
	    $css_version  = file_exists( $css_path_abs ) ? filemtime( $css_path_abs ) : $ver;
	    wp_enqueue_style( 'seom-admin-notices', $css_url, array(), $css_version );

	    // JS
	    $js_path_rel = '../assets/js/admin-notices.js'; // CORREGIDO: Ruta relativa desde /includes
	    $js_path_abs = plugin_dir_path( __FILE__ ) . $js_path_rel; // Resuelve a .../includes/../assets/...
	    $js_url      = plugins_url( $js_path_rel, __FILE__ ); // CORREGIDO: Basado en __FILE__
	    $js_version  = file_exists( $js_path_abs ) ? filemtime( $js_path_abs ) : $ver;
	    wp_register_script( 'seom-admin-notices', $js_url, array( 'jquery' ), $js_version, true );

	    wp_localize_script(
	        'seom-admin-notices',
	        'seom_notice_params',
	        array(
	            // ** CORRECCIÓN AQUÍ **
	            'ajax_url' => admin_url( 'admin-ajax.php' ), // Cambiado a minúscula
	            'nonce'    => wp_create_nonce( self::NONCE_ACTION ),
	            'action'   => self::AJAX_ACTION,
	        )
	    );

	    wp_enqueue_script( 'seom-admin-notices' );
	}


	/**
	 * Control whether the review notice should be shown.
	 */
	protected static function should_show_review() {
		// Must have enough generations
		$count = (int) get_option( 'seom_generation_count', 0 );
		if ( $count < self::MIN_GENERATIONS ) {
			return false;
		}

		$user_id = get_current_user_id();

		// Permanently dismissed?
		if ( (int) get_user_meta( $user_id, self::META_REVIEW_DONE, true ) === 1 ) {
			return false;
		}

		// Snoozed?
		$snooze_until = (int) get_user_meta( $user_id, self::META_REVIEW_SNOOZE_UNTIL, true );
		if ( $snooze_until && time() < $snooze_until ) {
			return false;
		}

		return true;
	}

    /**
     * Output the review notice with corrected HTML structure.
     */
    public static function maybe_render_review_notice() {
        if ( ! self::should_show_review() ) {
            return;
        }

        $review_url = apply_filters(
            'seom/review_url',
            'https://wordpress.org/support/plugin/seo-magico/reviews/' // fallback SIN filtro
        );
        // URL del icono (asegúrate que la ruta sea correcta)
        $icon_url = plugins_url( '../assets/images/logo.png', __FILE__ ); // CORREGIDO: Ruta relativa y basada en __FILE__

        ?>
        <div class="notice notice-info is-dismissible seom-review-notice" style="margin-top:15px;">

            <div class="seom-review-notice-icon">
                <img src="<?php echo esc_url( $icon_url ); ?>" alt="" width="40" height="40" />
            </div>

            <div class="seom-review-notice-content">
                <h3><?php echo esc_html__( '¡Lo estás haciendo muy bien con SEO Magic!', 'seo-magico' ); // Usamos H3 como en el CSS ?></h3>
                <p>
                    <?php
                    // Usamos el texto original del PO file que era más descriptivo
                    $message = __( 'If you are enjoying the plugin, could you please take a moment to leave a 5-star review? It would mean a lot to us and be very motivating!', 'seo-magico' );
                    echo esc_html( $message );
                    ?>
                </p>
                <div class="seom-review-notice-actions">
                    <a class="button button-primary seom-review-button"
                       href="<?php echo esc_url( $review_url ); ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       data-action="review"> <?php // data-action="review" para el JS ?>
                        <?php echo esc_html__( 'Yes, let me give a nice review', 'seo-magico' ); // Texto original del PO file ?>
                    </a>

                    <a href="#"
                       class="button button-secondary" <?php // Clase cambiada a secondary como en CSS ?>
                       data-action="later">
                        <?php echo esc_html__( 'Ask me later', 'seo-magico' ); // Texto original del PO file ?>
                    </a>

                    <a href="#"
                       class="button button-secondary" <?php // Clase cambiada a secondary como en CSS ?>
                       data-action="done">
                        <?php echo esc_html__( 'I already did :)', 'seo-magico' ); // Texto original del PO file ?>
                    </a>
                </div>
            </div>
        </div>
        <?php
    }


	/**
	 * AJAX handler for dismiss buttons.
	 * Accepts dismiss_action: "later" | "done" | "dismiss"
	 */
	public static function ajax_handle_dismiss() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}

		$action  = isset( $_POST['dismiss_action'] ) ? sanitize_key( wp_unslash( $_POST['dismiss_action'] ) ) : '';
		$user_id = get_current_user_id();

		switch ( $action ) {
			case 'later':
			// ** CORRECCIÓN AQUÍ: Aseguramos que 'dismiss' también posponga **
			case 'dismiss': // native "x" - treat same as "later"
				update_user_meta( $user_id, self::META_REVIEW_SNOOZE_UNTIL, time() + self::SNOOZE_SECONDS );
				// Borramos 'done' por si acaso el usuario se arrepiente
				delete_user_meta( $user_id, self::META_REVIEW_DONE );
				break;

			case 'done':
			// ** CORRECCIÓN AQUÍ: Aseguramos que 'review' también descarte permanentemente **
			case 'review': // Click en el botón de reseña también cuenta como 'done'
				update_user_meta( $user_id, self::META_REVIEW_DONE, 1 );
				// Borramos el snooze si existía
				delete_user_meta( $user_id, self::META_REVIEW_SNOOZE_UNTIL );
				break;

			// No necesitamos 'default' si 'dismiss' ya está cubierto.
		}

		wp_send_json_success();
	}
}

// Hook later so pluggable is available
add_action( 'init', array( 'SEOM_Admin_Notices', 'bootstrap' ) );