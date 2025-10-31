<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// =============================================================================
// AUTOPILOT LOGIC - FLAG-BASED SYSTEM
// =============================================================================

add_action( 'seom_autopilot_cron_event', 'seom_run_autopilot_scan' );

function seom_run_autopilot_scan() {
    $options = get_option('seom_settings', []);
    if ( empty($options['autopilot_enabled']) || $options['autopilot_enabled'] !== 'on' ) {
        return;

    // Pause guard: if quota was exhausted earlier, autopilot sleeps until next day.
    $paused_until = get_option('seom_autopilot_paused_until', 0);
    if ( !empty($paused_until) && time() < intval($paused_until) ) {
        return;
    } elseif ( !empty($paused_until) && time() >= intval($paused_until) ) {
        delete_option('seom_autopilot_paused_until');
    }
    }
    seom_autopilot_process_posts_batch($options);
    seom_autopilot_process_images_batch($options);
}

function seom_autopilot_process_posts_batch($options) {
    $is_any_post_field_active = false;
    foreach ($options as $key => $value) {
        if (strpos($key, 'autopilot_posts_') === 0 && $value === 'on') {
            $is_any_post_field_active = true;
            break;
        }
    }
    if (!$is_any_post_field_active) {
        return;
    }

    $args = [
        'post_type'      => seom_get_active_post_types(),
        'post_status'    => 'publish',
        'posts_per_page' => 5,
        'meta_query'     => [
            [
                'key'     => '_seom_optimized',
                'compare' => 'NOT EXISTS',
            ],
        ],
    ];

    $posts_to_fix = new WP_Query($args);

    if ($posts_to_fix->have_posts()) {
        foreach ($posts_to_fix->posts as $post) {
            seom_autopilot_fill_missing_fields_for_post($post->ID, $post);
            sleep(5); 
        }
    }
}

function seom_autopilot_process_images_batch($options) {
    $is_any_media_field_active = false;
    foreach ($options as $key => $value) {
        if (strpos($key, 'autopilot_media_') === 0 && $value === 'on') {
            $is_any_media_field_active = true;
            break;
        }
    }
    if (!$is_any_media_field_active) return;
    
    $args = [
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'post_mime_type' => seom_get_raster_image_mime_types(),
        'posts_per_page' => 5,
        'meta_query'     => [
            'relation' => 'OR',
            [
                'key'     => '_wp_attachment_image_alt',
                'compare' => 'NOT EXISTS',
            ],
            [
                'key'     => '_wp_attachment_image_alt',
                'value'   => '',
                'compare' => '=',
            ],
        ],
    ];
    
    $images_to_fix_query = new WP_Query($args);

    if ($images_to_fix_query->have_posts()) {
        foreach ($images_to_fix_query->posts as $image) {
            $path = get_attached_file($image->ID);
            if (!$path || !file_exists($path)) {
                continue;
            }
            seom_autopilot_fill_missing_fields_for_attachment($image->ID);
            sleep(5); 
        }
    }
    wp_reset_postdata();
}

add_action('seom_async_process_post', 'seom_execute_async_post_processing');
function seom_execute_async_post_processing($post_id) {
    seom_autopilot_fill_missing_fields_for_post($post_id);
}

add_action('seom_async_process_attachment', 'seom_execute_async_attachment_processing');
function seom_execute_async_attachment_processing($attachment_id) {
    global $seom_is_manual_save;
    if ( !empty($seom_is_manual_save) ) {
        return;
    }
    seom_autopilot_fill_missing_fields_for_attachment($attachment_id);
}

add_action( 'save_post', 'seom_schedule_async_post_save', 20, 2 );
function seom_schedule_async_post_save( $post_id, $post ) {
    global $seom_is_manual_save;
    if ( !empty($seom_is_manual_save) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || !in_array($post->post_type, seom_get_active_post_types()) ) {
        return;
    }
    wp_schedule_single_event(time(), 'seom_async_process_post', [$post_id]);
}

add_action( 'add_attachment', 'seom_schedule_async_attachment_save', 10, 1 );
function seom_schedule_async_attachment_save( $attachment_id ) {
    global $seom_is_manual_save;
    if ( !empty($seom_is_manual_save) ) return;
    wp_schedule_single_event(time(), 'seom_async_process_attachment', [$attachment_id]);
}

add_action( 'edit_attachment', 'seom_execute_async_attachment_processing', 10, 1 );

function seom_autopilot_fill_missing_fields_for_post($post_id, $post = null) {
    if (!$post) $post = get_post($post_id);

    $options = get_option('seom_settings', []);
    if ( empty($options['autopilot_enabled']) || $options['autopilot_enabled'] !== 'on' ) return;

    if ( !in_array($post->post_status, ['publish', 'draft']) ) return;
    if ( !in_array($post->post_type, seom_get_active_post_types()) ) return;

    $existing_metadata = seom_get_metadata_for_post_id($post_id);
    $generated_metadata = seom_generate_metadata_for_post($post_id);

    if (is_wp_error($generated_metadata)) {
        update_post_meta($post_id, '_seom_optimized', 'error'); 
        return;
    }

    $metadata_to_save = $existing_metadata;
    $has_changed = false;
    foreach ($generated_metadata as $key => $value) {
        $is_field_enabled = !empty($options['autopilot_posts_' . $key]) && $options['autopilot_posts_' . $key] === 'on';
        $is_field_empty = empty(trim($existing_metadata[$key]));
        if ($is_field_enabled && $is_field_empty) {
            $metadata_to_save[$key] = $value;
            $has_changed = true;
        }
    }
    
    if ($has_changed) {
        seom_save_metadata_for_post_id($post_id, $metadata_to_save);
    }
    update_post_meta($post_id, '_seom_optimized', '1');
}

function seom_autopilot_fill_missing_fields_for_attachment($attachment_id) {
    $options = get_option('seom_settings', []);
    if ( empty($options['autopilot_enabled']) || $options['autopilot_enabled'] !== 'on' ) return;
    if ( ! wp_attachment_is_image( $attachment_id ) ) return;
    if ('image/svg+xml' === get_post_mime_type($attachment_id)) { return; }

    $attachment_post = get_post($attachment_id);
    $existing_data = ['title' => $attachment_post->post_title, 'alt_text' => get_post_meta($attachment_id, '_wp_attachment_image_alt', true), 'caption' => $attachment_post->post_excerpt, 'description' => $attachment_post->post_content];
    $generated_data = seom_generate_metadata_for_image($attachment_id);
    if (is_wp_error($generated_data)) {
        return;
    }

    $final_data = $existing_data;
    $data_has_changed = false;
    foreach ($generated_data as $key => $value) {
        $is_field_enabled = !empty($options['autopilot_media_' . $key]) && $options['autopilot_media_' . $key] === 'on';
        $is_field_empty = empty(trim($existing_data[$key]));
        if ($is_field_enabled && $is_field_empty) {
            $final_data[$key] = $value;
            $data_has_changed = true;
        }
    }
    if ($data_has_changed) {
        seom_save_metadata_for_image_id($attachment_id, $final_data);
    }
}

// =============================================================================
// BACKGROUND RECALCULATION WORKER LOGIC
// =============================================================================

add_action('seom_recalculation_cron_hook', 'seom_run_recalculation_worker');

function seom_run_recalculation_worker() {
    $batch_size = 120; 

    $posts_queue = get_option('seom_recalc_posts_queue', []);
    if (!empty($posts_queue)) {
        $items_to_process = array_slice($posts_queue, 0, $batch_size);
        
        foreach ($items_to_process as $post_id) {
            $score = seom_calculate_coverage_for_post_id($post_id);
            update_post_meta($post_id, '_seom_coverage_score', $score);
        }

        $remaining_posts = array_slice($posts_queue, $batch_size);
        update_option('seom_recalc_posts_queue', $remaining_posts, 'no');
        
        $progress = get_option('seom_recalc_progress', []);
        $progress['processed'] = ($progress['total_posts'] - count($remaining_posts));
        $progress['current_step'] = 'posts';
        update_option('seom_recalc_progress', $progress, 'no');
        return; 
    }

    $images_queue = get_option('seom_recalc_images_queue', []);
    if (!empty($images_queue)) {
        $items_to_process = array_slice($images_queue, 0, $batch_size);

        foreach ($items_to_process as $image_id) {
            $score = seom_calculate_coverage_for_image_id($image_id);
            update_post_meta($image_id, '_seom_coverage_score', $score);
        }

        $remaining_images = array_slice($images_queue, $batch_size);
        update_option('seom_recalc_images_queue', $remaining_images, 'no');

        $progress = get_option('seom_recalc_progress', []);
        $progress['processed'] = ($progress['total_images'] - count($remaining_images));
        $progress['current_step'] = 'images';
        update_option('seom_recalc_progress', $progress, 'no');
        return;
    }

    delete_option('seom_recalc_posts_queue');
    delete_option('seom_recalc_images_queue');
    delete_option('seom_recalc_progress');
    wp_clear_scheduled_hook('seom_recalculation_cron_hook');
}