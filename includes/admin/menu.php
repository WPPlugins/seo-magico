<?php
/**
 * Admin menu & top banner
 *
 * @package SEO_Magico
 */

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
if ( ! defined( 'WPINC' ) ) { die; }

/**
 * Crea el menú del plugin en el admin
 */
add_action( 'admin_menu', 'seom_create_admin_menu' );
function seom_create_admin_menu() {
	add_menu_page(
		__( 'SEO Magic', 'seo-magico' ),
		__( 'SEO Magic', 'seo-magico' ),
		'manage_options',
		'seo-magico',
		'seom_render_dashboard_page',
		'dashicons-superhero-alt',
		81
	);

	add_submenu_page( 'seo-magico', __( 'Dashboard', 'seo-magico' ), __( 'Dashboard', 'seo-magico' ), 'manage_options', 'seo-magico',   'seom_render_dashboard_page' );
	add_submenu_page( 'seo-magico', __( 'Content',   'seo-magico' ), __( 'Content',   'seo-magico' ), 'manage_options', 'seom-posts',   'seom_render_posts_page' );
	add_submenu_page( 'seo-magico', __( 'Media',     'seo-magico' ), __( 'Media',     'seo-magico' ), 'manage_options', 'seom-media',   'seom_render_media_page' );
	add_submenu_page( 'seo-magico', __( 'Settings',  'seo-magico' ), __( 'Settings',  'seo-magico' ), 'manage_options', 'seom-settings','seom_render_settings_page' );
}

/**
 * Renderiza el banner superior reutilizable del plugin (logo + título + enlaces)
 *
 * Requiere assets:
 * - /assets/images/logo.svg        (logo principal)
 * - /assets/images/kofi.png        (icono Ko-fi 18x18 o 32x32)
 *
 * Las reglas de estilo deben ir en el CSS de admin encolado (no inline).
 * Clases: .seom-top-banner, .seom-top-banner-logo, .seom-logo-link-wrapper,
 * .seom-top-banner-nav, .seom-kofi-button, .seom-kofi-icon
 */
function seom_render_plugin_header_banner() {
	$plugin_url = trailingslashit( defined( 'SEOM_PLUGIN_URL' ) ? SEOM_PLUGIN_URL : plugin_dir_url( dirname( __FILE__ ) ) );
	$logo_src   = $plugin_url . 'assets/images/logo.svg';
	$kofi_src   = $plugin_url . 'assets/images/kofi.png';

	$docs_url   = defined( 'SEOM_DOCS_URL' ) && SEOM_DOCS_URL
		? SEOM_DOCS_URL
		: 'https://calliope.com.ar/seo-magic-user-admin-guide/';
	?>
	<div id="seom-admin-root" class="seom-admin">
		<div class="seom-top-banner" role="banner" aria-label="<?php esc_attr_e( 'SEO Magic header', 'seo-magico' ); ?>">
			<div class="seom-top-banner-logo">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-magico' ) ); ?>" class="seom-logo-link-wrapper">
					<img src="<?php echo esc_url( $logo_src ); ?>" alt="" width="36" height="36" decoding="async" />
					<span><?php esc_html_e( 'SEO Magic', 'seo-magico' ); ?></span>
				</a>
			</div>

			<nav class="seom-top-banner-nav" aria-label="<?php esc_attr_e( 'Plugin links', 'seo-magico' ); ?>">
				<a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener" class="seom-header-link">
					<?php esc_html_e( 'Documentation', 'seo-magico' ); ?>
				</a>

				<a href="https://ko-fi.com/O4O21MF4QW" class="seom-kofi-button" target="_blank" rel="noopener">
					<img
						class="seom-kofi-icon"
						src="<?php echo esc_url( $kofi_src ); ?>"
						alt=""
						width="18"
						height="18"
						decoding="async"
						loading="lazy"
					/>
					<span><?php esc_html_e( 'Support me on Ko-fi', 'seo-magico' ); ?></span>
				</a>
			</nav>
		</div>
	<?php
}

/**
 * Cierre del wrapper abierto en el banner (por si lo usás en vistas)
 */
function seom_render_admin_wrapper_end() { ?>
	</div><?php }


/**
 * Admin styles enqueue for SEO Magic menu screens.
 */
function seom_admin_menu_enqueue_styles( $hook_suffix ) {
    // Only enqueue on our plugin pages (prefix 'seo-magico' and children).
    if ( false === strpos( $hook_suffix, 'seo-magico' ) ) {
        return;
    }

    $base_url = defined( 'SEOM_PLUGIN_URL' ) ? trailingslashit( SEOM_PLUGIN_URL ) : plugin_dir_url( __FILE__ );
    // Register a lightweight handle; you can swap this for a real CSS file if you add one, e.g. assets/css/admin.css
    wp_register_style( 'seom-admin-shell', false, array(), '1.0.1' );
    wp_enqueue_style( 'seom-admin-shell' );

    // INICIO DE LA CORRECCIÓN: Mover el CSS inline a wp_add_inline_style
    // Este CSS da estilo al banner superior (seom_render_plugin_header_banner)
    $inline_css = "
        .seom-top-banner {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 20px 16px 16px;
            background: #fff;
            border-bottom: 1px solid #c3c4c7;
            margin-left: -20px; /* Counteract WP admin wrapper */
        }
        .seom-logo-link-wrapper {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        .seom-logo-link-wrapper span {
            font-size: 1.25rem;
            font-weight: 600;
            color: #1d2327;
        }
        .seom-top-banner-nav {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .seom-header-link {
            font-size: 13px;
            font-weight: 500;
            color: #2271b1;
            text-decoration: none;
        }
        .seom-header-link:hover {
            color: #135e96;
        }
        .seom-kofi-button {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background-color: #29b6f6; /* Ko-fi Blue */
            color: #000;
            padding: 6px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 600;
            font-size: 13px;
        }
        .seom-kofi-button:hover {
            background-color: #03a9f4;
            color: #000;
        }
        .seom-kofi-icon {
            width: 18px;
            height: 18px;
        }
    ";
    // Adjuntar el CSS al handle registrado 'seom-admin-shell'
    wp_add_inline_style( 'seom-admin-shell', $inline_css );
    // FIN DE LA CORRECCIÓN
    
}
add_action( 'admin_enqueue_scripts', 'seom_admin_menu_enqueue_styles' );

// ELIMINADO: Llave '}' extra
// Se eliminó una llave de cierre '}' que sobraba al final del archivo
// y que causaba un error fatal de PHP.