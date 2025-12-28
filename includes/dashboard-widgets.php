<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Registers the SEO Magic dashboard widgets.
 */
add_action( 'wp_dashboard_setup', 'smg_register_dashboard_widgets' );
function smg_register_dashboard_widgets() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    wp_add_dashboard_widget(
        'smg_content_assistant_widget',
        esc_html__( 'SEO Magic: Site SEO Score', 'seo-magico' ),
        'smg_render_content_assistant_widget'
    );
    wp_add_dashboard_widget(
        'smg_auto_linking_widget',
        esc_html__( 'SEO Magic: Auto-Linking Assistant', 'seo-magico' ),
        'smg_render_auto_linking_widget'
    );
}

/**
 * Renders the wrapper for the SEO Score widget on the main WP Dashboard.
 */
function smg_render_content_assistant_widget() {
    // FIX: Removed inline style and added a helper class.
    echo '<div class="smg-dashboard-widget smg-widget-padded">';
    smg_get_seo_quality_widget_content();
    echo '</div>';
}

/**
 * Renders the wrapper for the Auto-Linking Assistant widget on the main WP Dashboard.
 */
function smg_render_auto_linking_widget() {
    echo '<div class="smg-dashboard-widget">';
    // On the main WP dashboard, we show a simpler version.
    echo '<p>' . esc_html__( 'Analyze your content and get smart suggestions for internal and external links.', 'seo-magico' ) . '</p>';
    echo '<p class="smg-widget-footer">';
    echo '<a href="' . esc_url( admin_url( 'admin.php?page=smg-auto-linking' ) ) . '" class="button button-secondary">' . esc_html__( 'Go to Auto-Linking Assistant', 'seo-magico' ) . '</a>';
    echo '</p>';
    echo '</div>';
}

/**
 * Generates the INNER HTML for the SEO Quality Analysis widget.
 */
function smg_get_seo_quality_widget_content() {
    
    // 1. Obtener los conteos para la leyenda (Good, Ok, Poor)
    $scores = smg_get_seo_quality_analysis(); 

    // --- INICIO DE LA MODIFICACIÓN ---
    // 2. Obtener el puntaje GENERAL (el 83) desde la opción guardada
    $average_score = get_option('smg_last_overall_site_score', null);
    // --- FIN DE LA MODIFICACIÓN ---

    // 3. Si el puntaje de SEO Magic aún no se ha calculado (devuelve null),
    //    usar el puntaje de AIOSEO/Plugin como fallback temporal.
    if ($average_score === null) {
        $total_scored = $scores['good'] + $scores['ok'] + $scores['poor'];
        $total_posts = $scores['total'];
        
        if ($total_scored > 0) {
            $total_score_points = ($scores['good'] * 90) + ($scores['ok'] * 70) + ($scores['poor'] * 30);
            $average_score = round($total_score_points / $total_scored);
        } else if ($total_posts > 0 && $total_scored === 0) {
            $average_score = 0; // Todos están "not_scored"
        } else {
            $average_score = 100; // No hay posts, puntaje perfecto
        }
    }
    
    // Asegurarse de que el score sea un número para el gráfico
    $average_score = intval($average_score);

    // 4. Determinar el texto (Good, Acceptable, etc.) basado en el puntaje
    $score_class = 'smg-score-poor';
    $score_text = __('Needs work', 'seo-magico');
    if ($average_score >= 90) {
        $score_class = 'smg-score-good';
        $score_text = __('Good', 'seo-magico');
    } elseif ($average_score >= 50) {
        $score_class = 'smg-score-ok';
        $score_text = __('Acceptable', 'seo-magico');
    }
    
    // 5. Renderizar el HTML (esto ya lo corregimos antes)
    ?>
    <div class="smg-quality-widget-wrapper">
        <div class="smg-score-circle <?php echo esc_attr($score_class); ?>" style="--percent: <?php echo esc_attr($average_score); ?> !important;">
            <div class="smg-score-circle-inner">
                <span class="smg-score-number"><?php echo esc_html($average_score); ?><span>/100</span></span>
                <span class="smg-score-label <?php echo esc_attr($score_class); ?>"><?php echo esc_html($score_text); ?></span>
            </div>
        </div>
        <div class="smg-quality-legend">
            <div class="smg-legend-item"><span class="smg-legend-dot smg-legend-good"></span><strong><?php echo esc_html($scores['good']); ?></strong> <?php esc_html_e('Good', 'seo-magico'); ?></div>
            <div class="smg-legend-item"><span class="smg-legend-dot smg-legend-ok"></span><strong><?php echo esc_html($scores['ok']); ?></strong> <?php esc_html_e('Acceptable', 'seo-magico'); ?></div>
            <div class="smg-legend-item"><span class="smg-legend-dot smg-legend-poor"></span><strong><?php echo esc_html($scores['poor']); ?></strong> <?php esc_html_e('Needs Improvement', 'seo-magico'); ?></div>
        </div>
    </div>
    
    <p class="smg-widget-footer" style="margin-top: 20px; text-align: center;">
        <a href="<?php echo esc_url(admin_url('admin.php?page=smg-site-health')); ?>" class="button button-secondary">
            <?php esc_html_e('Go to Site Health Audit', 'seo-magico'); ?>
        </a>
    </p>
    <?php
}

/**
 * Generates the INNER HTML for the Auto-Linking Assistant widget.
 */
function smg_get_auto_linking_widget_content() {
    $analysis = smg_get_autolinking_analysis();
    $total_posts = $analysis['total_posts'];
    $needing_links = $analysis['posts_needing_links'];
    $linked_posts = $total_posts - $needing_links;
    $linked_percentage = ($total_posts > 0) ? round(($linked_posts / $total_posts) * 100) : 100;
    ?>
    <div class="smg-quality-widget-wrapper">
        <div class="smg-score-circle smg-score-circle--blue" style="--percent: <?php echo esc_attr($linked_percentage); ?>">
            <div class="smg-score-circle-inner">
                <span class="smg-score-number"><?php echo esc_html($needing_links); ?></span>
                <span class="smg-score-label" style="color: var(--smg-accent-blue);"><?php esc_html_e('Need Links', 'seo-magico'); ?></span>
            </div>
        </div>
        <div class="smg-quality-legend">
            <div class="smg-legend-item"><span class="smg-legend-dot" style="background-color: var(--smg-accent-blue);"></span><strong><?php echo esc_html($linked_posts); ?></strong> <?php esc_html_e('Linked Posts', 'seo-magico'); ?></div>
            <div class="smg-legend-item"><span class="smg-legend-dot"></span><strong><?php echo esc_html($needing_links); ?></strong> <?php esc_html_e('Posts Needing Links', 'seo-magico'); ?></div>
        </div>
    </div>
    <p class="smg-widget-footer" style="margin-top: 20px; text-align: center;">
        <a href="<?php echo esc_url(admin_url('admin.php?page=smg-auto-linking')); ?>" class="button button-secondary"><?php esc_html_e('Go to Auto-Linking Assistant', 'seo-magico'); ?></a>
    </p>
    <?php
}
?>