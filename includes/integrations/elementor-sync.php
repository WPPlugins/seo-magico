<?php
/**
 * Elementor sync helpers for SEO Magic
 * Sync Content Assistant HTML into Elementor pages.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'smg_elementor_is_builder_page' ) ) {
function smg_elementor_is_builder_page( $post_id ) : bool {
    if ( ! $post_id ) return false;
    // Elementor marks posts with these metas
    $mode = get_post_meta( $post_id, '_elementor_edit_mode', true );
    $data = get_post_meta( $post_id, '_elementor_data', true );
    return ( $mode === 'builder' ) || ! empty( $data );
}}

if ( ! function_exists( 'smg_elementor_update_first_text_widget' ) ) {
/**
 * Replace the FIRST Elementor "text-editor" widget's content with $html.
 * Returns true if updated.
 */
function smg_elementor_update_first_text_widget( int $post_id, string $html ) : bool {
    $raw = get_post_meta( $post_id, '_elementor_data', true );
    if ( empty( $raw ) ) return false;

    // Elementor stores JSON (sometimes slashed/pretty). Normalize.
    $json = wp_unslash( $raw );
    $data = json_decode( $json, true );
    if ( ! is_array( $data ) ) return false;

    $updated = false;

    $replace = function( array &$elements ) use ( $html, &$replace, &$updated ) {
        foreach ( $elements as &$el ) {
            if ( isset( $el['elType'] ) && $el['elType'] === 'widget' ) {
                $type = $el['widgetType'] ?? '';
                if ( $type === 'text-editor' ) {
                    if ( ! isset( $el['settings'] ) || ! is_array( $el['settings'] ) ) {
                        $el['settings'] = [];
                    }
                    $el['settings']['editor'] = $html;
                    $updated = true;
                    return; // only first
                }
            }
            if ( isset( $el['elements'] ) && is_array( $el['elements'] ) && ! $updated ) {
                $replace( $el['elements'] );
            }
        }
    };

    $replace( $data );

    if ( ! $updated ) return false;

    $encoded = wp_slash( wp_json_encode( $data ) );
    update_post_meta( $post_id, '_elementor_data', $encoded );

    // Purge elementor CSS cache for that post (safe no-op if function not exists)
    if ( class_exists( '\Elementor\Plugin' ) ) {
        try {
            \Elementor\Plugin::$instance->posts_css_manager->clear_cache( $post_id );
        } catch ( \Throwable $e ) {}
    }

    return true;
}}

/**
 * Public helper: Sync Assistant HTML to Elementor if page is built with it.
 * If not Elementor, no-op.
 */
if ( ! function_exists( 'smg_elementor_sync_content' ) ) {
function smg_elementor_sync_content( int $post_id, string $html ) : bool {
    if ( ! smg_elementor_is_builder_page( $post_id ) ) return false;
    return smg_elementor_update_first_text_widget( $post_id, $html );
}}
