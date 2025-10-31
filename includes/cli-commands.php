<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    return;
}

/**
 * Manages SEO Magic operations through the command line.
 */
class SEOM_CLI_Commands extends WP_CLI_Command {

    /**
     * Recalculates SEO coverage scores for all posts and images.
     *
     * ## EXAMPLES
     *
     * wp seo-magic recalculate
     *
     */
    public function recalculate( $args, $assoc_args ) {
        WP_CLI::line( __( 'Starting SEO coverage score recalculation...', 'seo-magico' ) );

        $post_ids = get_posts([
            'post_type'      => seom_get_active_post_types(),
            'posts_per_page' => -1,
            'post_status'    => ['publish', 'draft', 'pending'],
            'fields'         => 'ids'
        ]);

        $image_ids = get_posts([
            'post_type'      => 'attachment',
            'post_mime_type' => seom_get_raster_image_mime_types(),
            'post_status'    => 'inherit',
            'posts_per_page' => -1,
            'fields'         => 'ids'
        ]);

        $total_items = count($post_ids) + count($image_ids);

        if ( $total_items === 0 ) {
            WP_CLI::success( __( 'No items found to recalculate.', 'seo-magico' ) );
            return;
        }

        /* translators: %d: total number of items. */
        $progress_label = _n( 'Recalculating %d item', 'Recalculating %d items', $total_items, 'seo-magico' );
        $progress = \WP_CLI\Utils\make_progress_bar( sprintf( $progress_label, $total_items ), $total_items );

        // Process posts
        foreach ( $post_ids as $post_id ) {
            $score = seom_calculate_coverage_for_post_id( $post_id );
            update_post_meta( $post_id, '_seom_coverage_score', $score );
            $progress->tick();
        }

        // Process images
        foreach ( $image_ids as $image_id ) {
            $score = seom_calculate_coverage_for_image_id( $image_id );
            update_post_meta( $image_id, '_seom_coverage_score', $score );
            $progress->tick();
        }

        $progress->finish();
        WP_CLI::success( __( 'Score recalculation completed successfully.', 'seo-magico' ) );
    }

    /**
     * Generates SEO metadata for a specific post or image.
     *
     * ## OPTIONS
     *
     * <id>
     * : The ID of the post or image to generate metadata for.
     *
     * ## EXAMPLES
     *
     * wp seo-magic generate 123
     *
     */
    public function generate( $args, $assoc_args ) {
        $item_id = $args[0] ?? 0;

        if ( ! is_numeric( $item_id ) || $item_id <= 0 ) {
            WP_CLI::error( __( 'Please provide a valid post or image ID.', 'seo-magico' ) );
        }
        $item_id = intval($item_id);

        $post = get_post($item_id);
        if ( ! $post ) {
            /* translators: %d: The ID of the item that was not found. */
            WP_CLI::error( sprintf( __( 'No item found with ID %d.', 'seo-magico' ), $item_id ) );
        }

        $post_type = get_post_type($post);

        if ( 'attachment' === $post_type ) {
            // It's an image
            /* translators: %d: The ID of the image being processed. */
            WP_CLI::line( sprintf( __( 'Generating metadata for image ID %d...', 'seo-magico' ), $item_id ) );
            $result = seom_generate_metadata_for_image($item_id);
            if ( is_wp_error($result) ) {
                WP_CLI::error( $result->get_error_message() );
            }
            seom_save_metadata_for_image_id($item_id, $result);

        } else {
            // It's a post or CPT
            /* translators: %d: The ID of the content item being processed. */
            WP_CLI::line( sprintf( __( 'Generating metadata for content ID %d...', 'seo-magico' ), $item_id ) );
            $result = seom_generate_metadata_for_post($item_id);
            if ( is_wp_error($result) ) {
                WP_CLI::error( $result->get_error_message() );
            }
            seom_save_metadata_for_post_id($item_id, $result);
        }

        seom_increment_generation_count();

        /* translators: %d: The ID of the item that was successfully processed. */
        WP_CLI::success( sprintf( __( 'Metadata generated and saved successfully for item ID %d.', 'seo-magico' ), $item_id ) );
    }
}

// Register commands with WP-CLI
WP_CLI::add_command( 'seo-magico', 'SEOM_CLI_Commands' );

// ELIMINADO: Llave '}' extra
// Se eliminó una llave de cierre '}' que sobraba al final del archivo
// y que causaba un error fatal de PHP.