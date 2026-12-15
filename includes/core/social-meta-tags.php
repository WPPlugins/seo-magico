<?php
/**
 * SEO Magic core module: Social Meta Tags.
 *
 * Open Graph and Twitter image metadata output.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filters the Open Graph image for Yoast SEO.
 */
function smg_custom_og_image_for_yoast( $image_url ) {
	if ( is_singular() ) {
		$post_id            = get_the_ID();
		$custom_og_image_id = get_post_meta( $post_id, '_smg_og_image_id', true );
		if ( ! empty( $custom_og_image_id ) ) {
			$custom_image_url = wp_get_attachment_image_url( $custom_og_image_id, 'large' );
			if ( $custom_image_url ) {
				return $custom_image_url;
			}
		}
	}
	return $image_url;
}

/**
 * Filters the Open Graph image for Rank Math.
 */
function smg_custom_og_image_for_rank_math( $image_url, $object = null ) {
	if ( is_singular() ) {
		$post_id = get_the_ID();
		if ( $post_id ) {
			 $custom_og_image_id = get_post_meta( $post_id, '_smg_og_image_id', true );
			if ( ! empty( $custom_og_image_id ) ) {
				$custom_image_url = wp_get_attachment_image_url( $custom_og_image_id, 'large' );
				if ( $custom_image_url ) {
					return $custom_image_url;
				}
			}
		}
	}
	return $image_url;
}

/** Preserve Rank Math's explicit Twitter image; inherit the custom OG image only when requested. */
function smg_custom_twitter_image_for_rank_math( $image_url, $object = null ) {
	if ( ! is_singular() ) {
		return $image_url;
	}
	$post_id = get_the_ID();
	if ( ! $post_id || 'on' !== get_post_meta( $post_id, 'rank_math_twitter_use_facebook', true ) ) {
		return $image_url;
	}
	if ( get_post_meta( $post_id, 'rank_math_twitter_image_id', true ) || get_post_meta( $post_id, 'rank_math_twitter_image', true ) ) {
		return $image_url;
	}
	return smg_custom_og_image_for_rank_math( $image_url, $object );
}

/**
 * Directly outputs the Open Graph tags for the custom image.
 */
function smg_output_custom_og_image_tag() {
	if ( ! is_singular() ) {
		return;
	}

	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return;
	}

	$custom_og_image_id = get_post_meta( $post_id, '_smg_og_image_id', true );

	if ( empty( $custom_og_image_id ) ) {
		return;
	}

	$image_url = wp_get_attachment_image_url( $custom_og_image_id, 'large' );

	if ( $image_url ) {
		echo '<meta property="og:image" content="' . esc_url( $image_url ) . '" />' . "\n";

		if ( strpos( $image_url, 'https://' ) === 0 ) {
			echo '<meta property="og:image:secure_url" content="' . esc_url( $image_url ) . '" />' . "\n";
		}

		$image_meta = wp_get_attachment_metadata( $custom_og_image_id );
		if ( $image_meta ) {
			if ( isset( $image_meta['width'] ) ) {
				echo '<meta property="og:image:width" content="' . esc_attr( $image_meta['width'] ) . '" />' . "\n";
			}
			if ( isset( $image_meta['height'] ) ) {
				echo '<meta property="og:image:height" content="' . esc_attr( $image_meta['height'] ) . '" />' . "\n";
			}
			$mime_type = get_post_mime_type( $custom_og_image_id );
			if ( $mime_type ) {
				echo '<meta property="og:image:type" content="' . esc_attr( $mime_type ) . '" />' . "\n";
			}
		}

		 $alt_text = get_post_meta( $custom_og_image_id, '_wp_attachment_image_alt', true );
		if ( ! empty( $alt_text ) ) {
			echo '<meta property="og:image:alt" content="' . esc_attr( $alt_text ) . '" />' . "\n";
		}

		echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
		echo '<meta name="twitter:image" content="' . esc_url( $image_url ) . '" />' . "\n";
		if ( ! empty( $alt_text ) ) {
			echo '<meta name="twitter:image:alt" content="' . esc_attr( $alt_text ) . '" />' . "\n";
		}
	}

}

