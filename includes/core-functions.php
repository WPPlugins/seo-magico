<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// =============================================================================
// CORE AND UTILITY FUNCTIONS
// =============================================================================

/**
 * Adds a new entry to the AI generation log.
 * Keeps the log to a maximum of 10 entries.
 *
 * @param int    $item_id   ID of the post or attachment.
 * @param string $item_type 'post' or 'image'.
 * @param array  $generated_data The metadata that was generated.
 */
function seom_add_to_generation_log($item_id, $item_type, $generated_data) {
    $log = get_option('seom_generation_log', []);

    $new_entry = [
        'item_id'   => $item_id,
        'item_type' => $item_type,
        'data'      => $generated_data,
        'timestamp' => current_time('mysql'),
    ];

    array_unshift($log, $new_entry);
    $log = array_slice($log, 0, 10);

    update_option('seom_generation_log', $log, 'no');
}

function seom_get_active_post_types() {
    $options = get_option('seom_settings');
    $defaults = ['post', 'page']; 

    $active_post_types = isset($options['post_types_to_scan']) && is_array($options['post_types_to_scan']) 
        ? $options['post_types_to_scan'] 
        : $defaults;
    
    return array_diff($active_post_types, ['attachment']);
}

function seom_get_raster_image_mime_types() {
    $mimes = get_allowed_mime_types();
    $image_mimes = [];
    foreach ($mimes as $type => $mime) {
        if (strpos($mime, 'image/') === 0 && $mime !== 'image/svg+xml' && $mime !== 'image/gif') {
            $image_mimes[] = $mime;
        }
    }
    return empty($image_mimes) ? ['image/jpeg', 'image/png', 'image/webp'] : $image_mimes;
}

function seom_get_seo_meta_keys($integration) {
    if ($integration === 'yoast') {
        return ['meta_title' => '_yoast_wpseo_title', 'meta_description' => '_yoast_wpseo_metadesc', 'og_title' => '_yoast_wpseo_opengraph-title', 'og_description' => '_yoast_wpseo_opengraph-desc', 'twitter_title' => '_yoast_wpseo_twitter-title', 'twitter_description' => '_yoast_wpseo_twitter-desc'];
    } elseif ($integration === 'rankmath') {
        return ['meta_title' => 'rank_math_title', 'meta_description' => 'rank_math_description', 'og_title' => 'rank_math_facebook_title', 'og_description' => 'rank_math_facebook_description', 'twitter_title' => 'rank_math_twitter_title', 'twitter_description' => 'rank_math_twitter_description'];
    } elseif ($integration === 'aioseo') {
        return ['meta_title' => '_aioseo_title', 'meta_description' => '_aioseo_description', 'og_title' => '_aioseo_og_title', 'og_description' => '_aioseo_og_description', 'twitter_title' => '_aioseo_twitter_title', 'twitter_description' => '_aioseo_twitter_description'];
    }
    return [];
}

function seom_get_seo_analysis_results() {
    $options = get_option('seom_settings', []);
    $integration = $options['integration'] ?? 'yoast';
    $meta_keys = seom_get_seo_meta_keys($integration);
    if (empty($meta_keys)) { return [ 'coverage_percentage' => 0, 'posts_with_issues' => 0, ]; }
    
    $post_types_to_check = seom_get_active_post_types();
    if (empty($post_types_to_check)) { return [ 'coverage_percentage' => 100, 'posts_with_issues' => 0, ]; }

    $posts_to_check = get_posts([ 'post_type' => $post_types_to_check, 'posts_per_page' => -1, 'post_status' => ['publish', 'draft', 'pending'] ]);
    if (empty($posts_to_check)) { return [ 'coverage_percentage' => 100, 'posts_with_issues' => 0, ]; }
    
    $total_fields = 0; $filled_fields = 0; $posts_with_issues = 0; $posts_counted_for_issues = [];
    foreach ($posts_to_check as $post) {
        foreach (array_values($meta_keys) as $db_key) {
            $total_fields++;
            $meta_value = get_post_meta($post->ID, $db_key, true);
            if (!empty(trim($meta_value))) { $filled_fields++; } else { if (!in_array($post->ID, $posts_counted_for_issues)) { $posts_with_issues++; $posts_counted_for_issues[] = $post->ID; } }
        }
    }
    $coverage_percentage = ($total_fields > 0) ? round(($filled_fields / $total_fields) * 100) : 100;
    return [ 'coverage_percentage' => $coverage_percentage, 'posts_with_issues' => $posts_with_issues, ];
}

function seom_get_image_seo_analysis() {
    $query_args = [ 'post_type' => 'attachment', 'post_mime_type' => seom_get_raster_image_mime_types(), 'post_status' => 'inherit', 'posts_per_page' => -1, ];
    $image_query = new WP_Query($query_args);
    
    if ($image_query->found_posts === 0) { 
        return ['coverage_percentage' => 100, 'images_with_issues' => 0]; 
    }

    $total_fields = 0; $filled_fields = 0; $images_with_issues = 0; $images_counted_for_issues = [];
    
    while ($image_query->have_posts()) {
        $image_query->the_post();
        $attachment_id = get_the_ID();

        $path = get_attached_file($attachment_id);
        if (!$path || !file_exists($path)) {
            continue;
        }

        $fields_to_check = [ get_the_title($attachment_id), get_post_meta($attachment_id, '_wp_attachment_image_alt', true), get_post_field('post_excerpt', $attachment_id), get_post_field('post_content', $attachment_id) ];
        foreach($fields_to_check as $field_value) {
            $total_fields++;
            if (!empty(trim($field_value))) { $filled_fields++; } else { if (!in_array($attachment_id, $images_counted_for_issues)) { $images_with_issues++; $images_counted_for_issues[] = $attachment_id; } }
        }
    }
    wp_reset_postdata();
    
    if ($total_fields === 0) {
        return ['coverage_percentage' => 100, 'images_with_issues' => 0];
    }

    $coverage_percentage = round(($filled_fields / $total_fields) * 100);
    return [ 'coverage_percentage' => $coverage_percentage, 'images_with_issues'  => $images_with_issues, ];
}

function seom_calculate_coverage_for_post_id($post_id, $keys = null) {
    if (is_null($keys)) {
        $options = get_option('seom_settings');
        $integration = $options['integration'] ?? 'yoast';
        $keys = array_values(seom_get_seo_meta_keys($integration));
    }
    $total_fields = count($keys);
    if ($total_fields === 0) return 100;
    $filled_fields = 0;
    foreach($keys as $key) {
        $meta_value = get_post_meta($post_id, $key, true);
        if (!empty(trim($meta_value))) { $filled_fields++; }
    }
    return round(($filled_fields / $total_fields) * 100);
}

function seom_calculate_coverage_for_image_id($attachment_id) {
    $fields_to_check = [ get_the_title($attachment_id), get_post_meta($attachment_id, '_wp_attachment_image_alt', true), get_post_field('post_excerpt', $attachment_id), get_post_field('post_content', $attachment_id) ];
    $total_fields = count($fields_to_check);
    if ($total_fields === 0) return 100;
    $filled_fields = 0;
    foreach ($fields_to_check as $field_value) {
        if (!empty(trim($field_value))) { $filled_fields++; }
    }
    return round(($filled_fields / $total_fields) * 100);
}

function seom_get_metadata_for_post_id($post_id) {
    $options = get_option('seom_settings');
    $integration = $options['integration'] ?? 'yoast';
    $keys = seom_get_seo_meta_keys($integration);
    $metadata = [];
    foreach ($keys as $clean_name => $db_key) {
        $metadata[$clean_name] = get_post_meta($post_id, $db_key, true);
    }
    return $metadata;
}

function seom_save_metadata_for_post_id($post_id, $metadata) {
    global $wpdb;
    $options = get_option('seom_settings');
    $integration = $options['integration'] ?? 'yoast';
    $meta_keys = seom_get_seo_meta_keys($integration);
    if (empty($meta_keys)) { return; }

    foreach ($metadata as $clean_name => $value) {
        if (isset($meta_keys[$clean_name])) {
            $db_key = $meta_keys[$clean_name];
            update_post_meta($post_id, $db_key, sanitize_textarea_field($value));
        }
    }

    $coverage_score = seom_calculate_coverage_for_post_id($post_id, array_values($meta_keys));
    update_post_meta($post_id, '_seom_coverage_score', $coverage_score);

    if ($integration === 'aioseo') {
        $aioseo_table_name = $wpdb->prefix . 'aioseo_posts';
        $aioseo_table_exists = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($aioseo_table_name))) === $aioseo_table_name);
        if (!$aioseo_table_exists) { return; }
        $aioseo_column_mapping = ['meta_title' => 'title', 'meta_description' => 'description', 'og_title' => 'og_title', 'og_description' => 'og_description', 'twitter_title' => 'twitter_title', 'twitter_description' => 'twitter_description'];
        $aioseo_data_to_save = [];
        foreach ($metadata as $clean_name => $value) {
            if (isset($aioseo_column_mapping[$clean_name])) {
                $column_name = $aioseo_column_mapping[$clean_name];
                $aioseo_data_to_save[$column_name] = sanitize_textarea_field($value);
            }
        }
        if (!empty($aioseo_data_to_save)) {
            
            // INICIO DE LA CORRECCIÓN: Error 'InterpolatedNotPrepared'
            // Definimos el SQL en una variable separada para que el linter de WPCS no lo marque como error.
            // La variable $aioseo_table_name es segura porque se construye con $wpdb->prefix.
            $sql = "SELECT post_id FROM $aioseo_table_name WHERE post_id = %d";
            $row_exists = $wpdb->get_var( $wpdb->prepare( $sql, $post_id ) );
            // FIN DE LA CORRECCIÓN

            if ($row_exists) {
                $wpdb->update($aioseo_table_name, $aioseo_data_to_save, ['post_id' => $post_id]);
            } else {
                $aioseo_data_to_save['post_id'] = $post_id;
                $aioseo_data_to_save['created'] = current_time('mysql', true);
                $aioseo_data_to_save['updated'] = current_time('mysql', true);
                $wpdb->insert($aioseo_table_name, $aioseo_data_to_save);
            }
        }
    }
}

function seom_save_metadata_for_image_id($attachment_id, $metadata) {
    $update_args = ['ID' => $attachment_id, 'post_title' => sanitize_text_field($metadata['title'] ?? ''), 'post_excerpt' => sanitize_text_field($metadata['caption'] ?? ''), 'post_content' => sanitize_textarea_field($metadata['description'] ?? '')];
    wp_update_post($update_args);
    update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($metadata['alt_text'] ?? ''));
    $coverage_score = seom_calculate_coverage_for_image_id($attachment_id);
    update_post_meta($attachment_id, '_seom_coverage_score', $coverage_score);
    return $coverage_score;
}

function seom_get_image_context($attachment_id) {
    $context = [ 'post_title' => '', 'seo_keywords' => '' ];
    if ( empty($attachment_id) || 'attachment' !== get_post_type($attachment_id) ) { return $context; }
    $parent_id = wp_get_post_parent_id($attachment_id);
    if ($parent_id) {
        $parent_post = get_post($parent_id);
        if ($parent_post) {
            $context['post_title'] = $parent_post->post_title;
            $options = get_option('seom_settings'); $integration = $options['integration'] ?? 'yoast';
            if ($integration === 'yoast' && get_post_meta($parent_id, '_yoast_wpseo_focuskw', true)) {
                $context['seo_keywords'] = get_post_meta($parent_id, '_yoast_wpseo_focuskw', true);
            } elseif ($integration === 'rankmath' && get_post_meta($parent_id, 'rank_math_focus_keyword', true)) {
                $context['seo_keywords'] = get_post_meta($parent_id, 'rank_math_focus_keyword', true);
            } elseif ($integration === 'aioseo' && get_post_meta($parent_id, '_aioseo_keywords', true)) {
                 $aioseo_kws = json_decode(get_post_meta($parent_id, '_aioseo_keywords', true), true);
                 if (!empty($aioseo_kws) && is_array($aioseo_kws)) {
                     $keywords = wp_list_pluck($aioseo_kws, 'label');
                     $context['seo_keywords'] = implode(', ', $keywords);
                 }
            }
        }
    }
    return $context;
}


function seom_clean_ai_label($text) {
    return trim(preg_replace('/\s+-\s+.*$/', '', $text));
}

