<?php
/**
 * AJAX handlers con sanitización/validación
 *
 * @package SEO_Magic
 */

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// =============================================================================
// HELPERS
// =============================================================================

/**
 * Sanitiza profundamente arrays/valores heterogéneos.
 * Esta función es usada por los handlers de guardado para limpiar $_POST['metadata'].
 */
function seom_sanitize_deep( $value ) {
    if ( is_array( $value ) ) {
        $out = [];
        foreach ( $value as $k => $v ) {
            $kk       = is_string( $k ) ? sanitize_key( $k ) : $k;
            $out[$kk] = seom_sanitize_deep( $v );
        }
        return $out;
    }
    if ( is_bool( $value ) )   return (bool) $value;
    if ( is_numeric( $value ) ) return $value + 0;
    if ( is_string( $value ) ) return sanitize_text_field( wp_unslash( $value ) );
    return $value;
}

/**
 * Incrementa el contador global de generaciones.
 */
function seom_increment_generation_count() {
    $count = (int) get_option( 'seom_generation_count', 0 );
    update_option( 'seom_generation_count', $count + 1 );
}

// =============================================================================
// AJAX REQUEST HANDLERS
// =============================================================================

/**
 * Probar conexión a la API.
 */
add_action( 'wp_ajax_seom_test_api_connection', 'seom_ajax_test_api_connection_handler' );
function seom_ajax_test_api_connection_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'seo-magico' ) ), 403 );
    }

    $api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';

    $result = function_exists( 'seom_test_gemini_api' ) ? seom_test_gemini_api( $api_key ) : new WP_Error( 'missing_func', 'seom_test_gemini_api() not found.' );

    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    } else {
        $flash_usage = (int) ( get_transient( 'seom_flash_requests_today' ) ?: 0 );
        $pro_usage   = (int) ( get_transient( 'seom_pro_requests_today' )   ?: 0 );
        $result['quota'] = array( 'flash' => $flash_usage, 'pro' => $pro_usage );
        wp_send_json_success( $result );
    }
}

/**
 * Iniciar recálculo masivo.
 */
add_action( 'wp_ajax_seom_start_recalculation', 'seom_ajax_start_recalculation_handler' );
function seom_ajax_start_recalculation_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }

    wp_clear_scheduled_hook( 'seom_recalculation_cron_hook' );
    delete_option( 'seom_recalc_posts_queue' );
    delete_option( 'seom_recalc_images_queue' );
    delete_option( 'seom_recalc_progress' );

    $post_types = function_exists( 'seom_get_active_post_types' ) ? seom_get_active_post_types() : array( 'post', 'page' );
    $post_ids   = get_posts( array(
        'post_type'      => $post_types,
        'posts_per_page' => -1,
        'post_status'    => array( 'publish', 'draft', 'pending' ),
        'fields'         => 'ids',
    ) );

    $mimes         = function_exists( 'seom_get_raster_image_mime_types' ) ? seom_get_raster_image_mime_types() : array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );
    $all_image_ids = get_posts( array(
        'post_type'      => 'attachment',
        'post_mime_type' => $mimes,
        'post_status'    => 'inherit',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ) );

    $valid_image_ids = array();
    foreach ( $all_image_ids as $image_id ) {
        $path = get_attached_file( $image_id );
        if ( $path && file_exists( $path ) ) {
            $valid_image_ids[] = (int) $image_id;
        }
    }

    update_option( 'seom_recalc_posts_queue',  array_map( 'intval', $post_ids ), 'no' );
    update_option( 'seom_recalc_images_queue', array_map( 'intval', $valid_image_ids ), 'no' );

    $progress = array(
        'total_posts'     => count( $post_ids ),
        'total_images'    => count( $valid_image_ids ),
        'processed_posts' => 0,
        'processed_images'=> 0,
        'current_step'    => 'posts',
    );
    update_option( 'seom_recalc_progress', $progress, 'no' );

    wp_send_json_success( array(
        'message'  => __( 'Recalculation process started.', 'seo-magico' ),
        'progress' => $progress,
    ) );
}

/**
 * Procesar lote de recálculo.
 */
add_action( 'wp_ajax_seom_process_recalc_batch', 'seom_ajax_process_recalc_batch_handler' );
function seom_ajax_process_recalc_batch_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }

    $batch_size = 25;
    $progress   = get_option( 'seom_recalc_progress', array() );

    $posts_queue = get_option( 'seom_recalc_posts_queue', array() );
    if ( ! empty( $posts_queue ) ) {
        $items = array_slice( $posts_queue, 0, $batch_size );

        foreach ( $items as $post_id ) {
            $score = function_exists( 'seom_calculate_coverage_for_post_id' ) ? seom_calculate_coverage_for_post_id( (int) $post_id ) : 0;
            update_post_meta( (int) $post_id, '_seom_coverage_score', (int) $score );
        }

        $remaining = array_slice( $posts_queue, $batch_size );
        update_option( 'seom_recalc_posts_queue', $remaining, 'no' );

        $progress['processed_posts'] = (int) ( $progress['total_posts'] - count( $remaining ) );
        $progress['current_step']    = 'posts';
        update_option( 'seom_recalc_progress', $progress, 'no' );

        wp_send_json_success( array( 'status' => 'running', 'progress' => $progress ) );
    }

    $images_queue = get_option( 'seom_recalc_images_queue', array() );
    if ( ! empty( $images_queue ) ) {
        $items = array_slice( $images_queue, 0, $batch_size );

        foreach ( $items as $attachment_id ) {
            $score = function_exists( 'seom_calculate_coverage_for_image_id' ) ? seom_calculate_coverage_for_image_id( (int) $attachment_id ) : 0;
            update_post_meta( (int) $attachment_id, '_seom_coverage_score', (int) $score );
        }

        $remaining = array_slice( $images_queue, $batch_size );
        update_option( 'seom_recalc_images_queue', $remaining, 'no' );

        $progress['processed_images'] = (int) ( $progress['total_images'] - count( $remaining ) );
        $progress['current_step']     = 'images';
        update_option( 'seom_recalc_progress', $progress, 'no' );

        wp_send_json_success( array( 'status' => 'running', 'progress' => $progress ) );
    }

    delete_option( 'seom_recalc_posts_queue' );
    delete_option( 'seom_recalc_images_queue' );
    delete_option( 'seom_recalc_progress' );
    wp_clear_scheduled_hook( 'seom_recalculation_cron_hook' );

    wp_send_json_success( array( 'status' => 'done' ) );
}

/**
 * Listar posts (con orden por cobertura/título).
 */
add_action( 'wp_ajax_seom_get_posts', 'seom_ajax_get_posts_handler' );
function seom_ajax_get_posts_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }

    $post_type_filter = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'all';
    $paged            = isset( $_POST['paged'] ) ? (int) $_POST['paged'] : 1;

    // Sanitización y validación de 'orderBy'
    $orderBy_raw = isset( $_POST['orderBy'] ) ? wp_unslash( $_POST['orderBy'] ) : 'coverage';
    $orderBy     = in_array( $orderBy_raw, array( 'title', 'coverage' ), true ) ? sanitize_key( $orderBy_raw ) : 'coverage';

    // Sanitización y validación de 'order'
    $order_raw   = isset( $_POST['order'] ) ? wp_unslash( $_POST['order'] ) : 'ASC';
    $order       = in_array( strtoupper( $order_raw ), array( 'ASC', 'DESC' ), true ) ? strtoupper( $order_raw ) : 'ASC';

    $post_types  = function_exists( 'seom_get_active_post_types' ) ? seom_get_active_post_types() : array( 'post', 'page' );
    $args = array(
        'post_type'      => $post_types,
        'posts_per_page' => 20,
        'post_status'    => array( 'publish', 'draft', 'pending' ),
        'paged'          => max( 1, $paged ),
    );

    if ( 'coverage' === $orderBy ) {
        $args['orderby']  = 'meta_value_num';
        $args['meta_key'] = '_seom_coverage_score';
        $args['order']    = $order;
    } else {
        $args['orderby']  = 'title';
        $args['order']    = $order;
    }

    if ( 'all' !== $post_type_filter && in_array( $post_type_filter, $post_types, true ) ) {
        $args['post_type'] = $post_type_filter;
    }

    $q = new WP_Query( $args );

    $data = array();
    if ( $q->have_posts() ) {
        foreach ( $q->posts as $p ) {
            $score = (int) get_post_meta( $p->ID, '_seom_coverage_score', true );
            $data[] = array(
                'id'       => (int) $p->ID,
                'title'    => esc_html( get_the_title( $p ) ),
                'link'     => get_edit_post_link( $p->ID ),
                'coverage' => $score,
            );
        }
    }

    wp_send_json_success( array(
        'posts'       => $data,
        'totalPages'  => (int) $q->max_num_pages,
        'currentPage' => (int) $paged,
        'totalItems'  => (int) $q->found_posts,
    ) );
}

/**
 * Listar media (con cobertura).
 */
add_action( 'wp_ajax_seom_get_media', 'seom_ajax_get_media_handler' );
function seom_ajax_get_media_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }

    $paged = isset( $_POST['paged'] ) ? (int) $_POST['paged'] : 1;

    // Sanitización y validación de 'orderBy'
    $orderBy_raw = isset( $_POST['orderBy'] ) ? wp_unslash( $_POST['orderBy'] ) : 'coverage';
    $orderBy     = in_array( $orderBy_raw, array( 'title', 'coverage' ), true ) ? sanitize_key( $orderBy_raw ) : 'coverage';

    // Sanitización y validación de 'order'
    $order_raw   = isset( $_POST['order'] ) ? wp_unslash( $_POST['order'] ) : 'ASC';
    $order       = in_array( strtoupper( $order_raw ), array( 'ASC', 'DESC' ), true ) ? strtoupper( $order_raw ) : 'ASC';

    $mimes = function_exists( 'seom_get_raster_image_mime_types' ) ? seom_get_raster_image_mime_types() : array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );

    $args = array(
        'post_type'      => 'attachment',
        'post_mime_type' => $mimes,
        'post_status'    => 'inherit',
        'posts_per_page' => 20,
        'paged'          => max( 1, $paged ),
    );

    if ( 'coverage' === $orderBy ) {
        $args['orderby']  = 'meta_value_num';
        $args['meta_key'] = '_seom_coverage_score';
        $args['order']    = $order;
    } else {
        $args['orderby']  = 'title';
        $args['order']    = $order;
    }

    $q = new WP_Query( $args );

    $data = array();
    if ( $q->have_posts() ) {
        while ( $q->have_posts() ) {
            $q->the_post();
            $attachment_id = (int) get_the_ID();

            $path = get_attached_file( $attachment_id );
            if ( ! $path || ! file_exists( $path ) ) {
                continue;
            }

            $score  = (int) get_post_meta( $attachment_id, '_seom_coverage_score', true );
            $thumb  = wp_get_attachment_image( $attachment_id, 'thumbnail', false, array( 'style' => 'width:60px;height:60px;object-fit:cover;border-radius:4px;' ) );

            $data[] = array(
                'id'             => $attachment_id,
                'title'          => get_the_title(),
                'thumbnail_html' => $thumb, // ya trae escape WP
                'filename'       => basename( $path ),
                'coverage'       => $score,
            );
        }
        wp_reset_postdata();
    }

    wp_send_json_success( array(
        'images'      => $data,
        'totalPages'  => (int) $q->max_num_pages,
        'currentPage' => (int) $paged,
        'totalItems'  => (int) $q->found_posts,
    ) );
}

/**
 * Obtener metadatos de un post.
 */
add_action( 'wp_ajax_seom_get_post_meta', 'seom_ajax_get_post_meta_handler' );
function seom_ajax_get_post_meta_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );

    $post_id = isset( $_POST['post_id'] ) ? (int) wp_unslash( $_POST['post_id'] ) : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied or invalid ID.', 'seo-magico' ) ), 403 );
    }

    $data = function_exists( 'seom_get_metadata_for_post_id' ) ? seom_get_metadata_for_post_id( $post_id ) : array();
    wp_send_json_success( $data );
}

/**
 * Guardar metadatos de un post.
 */
add_action( 'wp_ajax_seom_save_post_meta', 'seom_ajax_save_post_meta_handler' );
function seom_ajax_save_post_meta_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );

    $post_id = isset( $_POST['post_id'] ) ? (int) wp_unslash( $_POST['post_id'] ) : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied or invalid ID.', 'seo-magico' ) ), 403 );
    }

    // Sanitización profunda del array 'metadata'
    $metadata = isset( $_POST['metadata'] ) ? (array) wp_unslash( $_POST['metadata'] ) : array();
    $metadata = seom_sanitize_deep( $metadata );

    $GLOBALS['seom_is_manual_save'] = true;

    if ( function_exists( 'seom_save_metadata_for_post_id' ) ) {
        seom_save_metadata_for_post_id( $post_id, $metadata );
    }
    delete_post_meta( $post_id, '_seom_optimized' );

    $new_coverage = function_exists( 'seom_calculate_coverage_for_post_id' ) ? seom_calculate_coverage_for_post_id( $post_id ) : 0;

    wp_send_json_success( array( 'new_coverage' => (int) $new_coverage ) );
}

/**
 * Generar metadatos desde UI (post).
 */
add_action( 'wp_ajax_seom_generate_from_ui', 'seom_ajax_generate_from_ui_handler' );
function seom_ajax_generate_from_ui_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );

    $post_id = isset( $_POST['post_id'] ) ? (int) wp_unslash( $_POST['post_id'] ) : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied or invalid ID.', 'seo-magico' ) ), 403 );
    }

    $result = function_exists( 'seom_generate_metadata_for_post' ) ? seom_generate_metadata_for_post( $post_id ) : new WP_Error( 'missing_func', 'seom_generate_metadata_for_post() not found.' );

    if ( is_wp_error( $result ) ) {
        if ( 'rate_limit_exceeded' === $result->get_error_code() ) {
            wp_send_json_success( array( 'status' => 'rate_limited', 'message' => $result->get_error_message() ) );
        }
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }

    if ( function_exists( 'seom_save_metadata_for_post_id' ) ) {
        seom_save_metadata_for_post_id( $post_id, seom_sanitize_deep( $result ) );
    }
    $new_coverage = function_exists( 'seom_calculate_coverage_for_post_id' ) ? seom_calculate_coverage_for_post_id( $post_id ) : 0;

    seom_increment_generation_count();

    wp_send_json_success( array( 'status' => 'ok', 'new_coverage' => (int) $new_coverage ) );
}

/**
 * Generar en modal (post) y devolver valores.
 */
add_action( 'wp_ajax_seom_generate_in_modal', 'seom_ajax_generate_in_modal_handler' );
function seom_ajax_generate_in_modal_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );

    $post_id = isset( $_POST['post_id'] ) ? (int) wp_unslash( $_POST['post_id'] ) : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied or invalid ID.', 'seo-magico' ) ), 403 );
    }

    $result = function_exists( 'seom_generate_metadata_for_post' ) ? seom_generate_metadata_for_post( $post_id ) : new WP_Error( 'missing_func', 'seom_generate_metadata_for_post() not found.' );

    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }

    if ( function_exists( 'seom_save_metadata_for_post_id' ) ) {
        seom_save_metadata_for_post_id( $post_id, seom_sanitize_deep( $result ) );
    }

    $new_metadata = function_exists( 'seom_get_metadata_for_post_id' ) ? seom_get_metadata_for_post_id( $post_id ) : array();
    $new_coverage = function_exists( 'seom_calculate_coverage_for_post_id' ) ? seom_calculate_coverage_for_post_id( $post_id ) : 0;

    seom_increment_generation_count();

    wp_send_json_success( array( 'metadata' => $new_metadata, 'new_coverage' => (int) $new_coverage ) );
}

/**
 * Generar metadatos de imagen.
 */
add_action( 'wp_ajax_seom_generate_image_seo', 'seom_ajax_generate_image_seo_handler' );
function seom_ajax_generate_image_seo_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );

    $attachment_id = isset( $_POST['attachment_id'] ) ? (int) wp_unslash( $_POST['attachment_id'] ) : 0;
    if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied or invalid attachment ID.', 'seo-magico' ) ), 403 );
    }

    $result = function_exists( 'seom_generate_metadata_for_image' ) ? seom_generate_metadata_for_image( $attachment_id ) : new WP_Error( 'missing_func', 'seom_generate_metadata_for_image() not found.' );

    if ( is_wp_error( $result ) ) {
        if ( 'rate_limit_exceeded' === $result->get_error_code() ) {
            wp_send_json_success( array( 'status' => 'rate_limited', 'message' => $result->get_error_message() ) );
        }
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }

    $new_coverage = function_exists( 'seom_save_metadata_for_image_id' ) ? seom_save_metadata_for_image_id( $attachment_id, seom_sanitize_deep( $result ) ) : 0;

    seom_increment_generation_count();

    wp_send_json_success( array(
        'status'       => 'ok',
        'message'      => __( 'Image metadata generated successfully.', 'seo-magico' ),
        'title'        => isset( $result['title'] ) ? $result['title'] : '',
        'new_coverage' => (int) $new_coverage,
    ) );
}

/**
 * Obtener metadatos de imagen.
 */
add_action( 'wp_ajax_seom_get_image_meta', 'seom_ajax_get_image_meta_handler' );
function seom_ajax_get_image_meta_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );

    $attachment_id = isset( $_POST['attachment_id'] ) ? (int) wp_unslash( $_POST['attachment_id'] ) : 0;
    if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied or invalid attachment ID.', 'seo-magico' ) ), 403 );
    }

    $attachment_post = get_post( $attachment_id );
    if ( ! $attachment_post ) {
        wp_send_json_error( array( 'message' => __( 'Invalid attachment.', 'seo-magico' ) ), 400 );
    }

    $thumbnail_url = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
    $metadata = array(
        'title'       => $attachment_post->post_title,
        'alt_text'    => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
        'caption'     => $attachment_post->post_excerpt,
        'description' => $attachment_post->post_content,
        'thumbnail_url' => $thumbnail_url,
    );

    wp_send_json_success( $metadata );
}

/**
 * Guardar metadatos de imagen.
 */
add_action( 'wp_ajax_seom_save_image_meta', 'seom_ajax_save_image_meta_handler' );
function seom_ajax_save_image_meta_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );

    $attachment_id = isset( $_POST['attachment_id'] ) ? (int) wp_unslash( $_POST['attachment_id'] ) : 0;
    if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied or invalid attachment ID.', 'seo-magico' ) ), 403 );
    }

    // Sanitización profunda del array 'metadata'
    $metadata = isset( $_POST['metadata'] ) ? (array) wp_unslash( $_POST['metadata'] ) : array();
    $metadata = seom_sanitize_deep( $metadata );

    $GLOBALS['seom_is_manual_save'] = true;

    $new_coverage = function_exists( 'seom_save_metadata_for_image_id' ) ? seom_save_metadata_for_image_id( $attachment_id, $metadata ) : 0;
    $new_title    = get_the_title( $attachment_id );

    wp_send_json_success( array( 'new_coverage' => (int) $new_coverage, 'new_title' => $new_title ) );
}

/**
 * Generar campos para modal (imagen).
 */
add_action( 'wp_ajax_seom_generate_image_fields_for_modal', 'seom_ajax_generate_image_fields_for_modal_handler' );
function seom_ajax_generate_image_fields_for_modal_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );

    $attachment_id = isset( $_POST['attachment_id'] ) ? (int) wp_unslash( $_POST['attachment_id'] ) : 0;
    if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied or invalid attachment ID.', 'seo-magico' ) ), 403 );
    }

    $result = function_exists( 'seom_generate_metadata_for_image' ) ? seom_generate_metadata_for_image( $attachment_id ) : new WP_Error( 'missing_func', 'seom_generate_metadata_for_image() not found.' );

    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }

    seom_increment_generation_count();
    wp_send_json_success( seom_sanitize_deep( $result ) );
}

/**
 * Generar un solo campo de imagen.
 */
add_action( 'wp_ajax_seom_generate_single_image_field', 'seom_ajax_generate_single_image_field_handler' );
function seom_ajax_generate_single_image_field_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );

    $attachment_id = isset( $_POST['attachment_id'] ) ? (int) wp_unslash( $_POST['attachment_id'] ) : 0;
    $field_id      = isset( $_POST['field_id'] ) ? sanitize_key( wp_unslash( $_POST['field_id'] ) ) : '';
    if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) || empty( $field_id ) ) {
        wp_send_json_error( array( 'message' => __( 'Insufficient data or permissions denied.', 'seo-magico' ) ), 400 );
    }

    $generated = function_exists( 'seom_generate_metadata_for_image' ) ? seom_generate_metadata_for_image( $attachment_id ) : new WP_Error( 'missing_func', 'seom_generate_metadata_for_image() not found.' );

    if ( is_wp_error( $generated ) ) {
        wp_send_json_error( array( 'message' => $generated->get_error_message() ) );
    }

    if ( isset( $generated[ $field_id ] ) ) {
        seom_increment_generation_count();
        wp_send_json_success( array( 'new_value' => sanitize_text_field( $generated[ $field_id ] ) ) );
    } else {
        wp_send_json_error( array( 'message' => __( 'The requested field is invalid.', 'seo-magico' ) ) );
    }
}

/**
 * Dismiss del escaneo inicial.
 */
add_action( 'wp_ajax_seom_dismiss_initial_scan', 'seom_ajax_dismiss_initial_scan_handler' );
function seom_ajax_dismiss_initial_scan_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );
    if ( current_user_can( 'manage_options' ) ) {
        delete_option( 'seom_needs_initial_scan' );
    }
    wp_send_json_success();
}

/**
 * Progreso del recálculo.
 */
add_action( 'wp_ajax_seom_get_recalculation_progress', 'seom_ajax_get_recalculation_progress_handler' );
function seom_ajax_get_recalculation_progress_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error(); }

    $progress = get_option( 'seom_recalc_progress' );
    if ( false === $progress ) {
        wp_send_json_success( array( 'status' => 'idle' ) );
    } else {
        wp_send_json_success( array( 'status' => 'running', 'progress' => $progress ) );
    }
}

/**
 * Exportar settings.
 * URL ejemplo: admin-ajax.php?action=seom_export_settings&_wpnonce=XYZ
 */
add_action( 'wp_ajax_seom_export_settings', 'seom_ajax_export_settings_handler' );
function seom_ajax_export_settings_handler() {
    // CORRECCIÓN: Añadido wp_unslash() para arreglar el warning de "MissingUnslash".
    $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'seom_export_nonce' ) ) {
        wp_die( esc_html__( 'Security check failed.', 'seo-magico' ) );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to export settings.', 'seo-magico' ) );
    }

    $settings = array(
        'seom_settings'       => get_option( 'seom_settings', array() ),
        'seom_gemini_api_key' => get_option( 'seom_gemini_api_key', '' ),
    );

    $filename = 'seo-magic-settings-' . gmdate( 'Y-m-d' ) . '.json';

    header( 'Content-Type: application/json; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

    echo wp_json_encode( $settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
    exit;
}

/**
 * Preferencia de tema en el admin del plugin.
 */
add_action( 'wp_ajax_seom_save_theme', 'seom_ajax_save_theme_preference_handler' );
function seom_ajax_save_theme_preference_handler() {
    check_ajax_referer( 'seom_main_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error();
    }

    $theme = isset( $_POST['theme'] ) ? sanitize_key( wp_unslash( $_POST['theme'] ) ) : 'light';
    if ( ! in_array( $theme, array( 'light', 'dark' ), true ) ) {
        $theme = 'light';
    }

    update_user_meta( get_current_user_id(), 'seom_admin_theme', $theme );
    wp_send_json_success();
}
