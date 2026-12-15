<?php
/** Shared display catalog. Billing labels refer to the Google project, never to the plugin license. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function smg_gemini_model_groups( $current = '' ) {
    $groups = [
        [ 'label' => __( 'Models with free access', 'seo-magico' ), 'options' => [
            'gemini-4-hydrogen' => [ 'Gemini 4 Hydrogen', false ],
            'gemini-3.8-flash' => [ __( 'Gemini 3.8 Flash — Recommended / balanced', 'seo-magico' ), false ],
            'gemini-3.6-flash' => [ __( 'Gemini 3.6 Flash — Everyday alternative', 'seo-magico' ), false ],
            'gemini-3.5-flash-lite' => [ __( 'Gemini 3.5 Flash-Lite — High-volume tasks', 'seo-magico' ), false ],
            'gemini-3.1-flash-lite' => [ 'Gemini 3.1 Flash-Lite', false ],
        ] ],
    ];
    $groups[] = [ 'label' => __( 'Google API paid only', 'seo-magico' ), 'options' => [
        'gemini-4-neon' => [ 'Gemini 4 Neon', false ],
        'gemini-4-carbon' => [ 'Gemini 4 Carbon', false ],
    ] ];
    return $groups;
}
function smg_render_gemini_model_options( $current ) {
    if ( '' !== $current && ! in_array( $current, smg_get_allowed_gemini_models(), true ) ) $current = '';
    foreach ( smg_gemini_model_groups( $current ) as $group ) {
        echo '<optgroup label="' . esc_attr( $group['label'] ) . '">';
        foreach ( $group['options'] as $id => $option ) {
            // Existing selections must remain selectable so saving unrelated settings is lossless.
            printf( '<option value="%s"%s%s>%s</option>', esc_attr( $id ), $current === $id && ! $option[1] ? ' selected' : '', $option[1] ? ' disabled' : '', esc_html( $option[0] ) );
        }
        echo '</optgroup>';
    }
}
function smg_render_gemini_billing_help() {
    ?>
    <p class="description smg-model-billing"><?php esc_html_e( 'Free access depends on your Google project. Flash-Lite is intended for high-volume tasks; this is a usage recommendation, not a token quota. Check your actual tokens per minute (TPM), requests per minute (RPM) and requests per day (RPD) in AI Studio.', 'seo-magico' ); ?> <a href="https://aistudio.google.com/rate-limit" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Check your project rate limits', 'seo-magico' ); ?></a>.</p>
    <p class="description smg-model-billing"><?php esc_html_e( 'Paid models and any billable Gemini usage are charged directly by Google, independently of SEO Magic Pro. Buying Pro does not require a paid Gemini plan.', 'seo-magico' ); ?> <a href="https://ai.google.dev/gemini-api/docs/pricing" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Gemini pricing', 'seo-magico' ); ?></a>.</p>
    <?php
}
