<?php
/**
 * Native singular metadata output. Supported third-party SEO providers own
 * their own output; no native metadata is printed while any is active.
 *
 * @package SeoMagico
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function smg_native_metadata_for_current_post() {
	if ( is_admin() || ! is_singular() || is_feed() || is_preview() || 'standalone' !== smg_get_metadata_provider() ) {
		return [];
	}
	$post_id = get_queried_object_id();
	if ( ! $post_id || post_password_required( $post_id ) || 'publish' !== get_post_status( $post_id ) ) {
		return [];
	}
	return smg_get_metadata_for_post_id( $post_id );
}

function smg_native_metadata_document_title( $title ) {
	$metadata = smg_native_metadata_for_current_post();
	return isset( $metadata['meta_title'] ) && '' !== trim( $metadata['meta_title'] ) ? esc_html( $metadata['meta_title'] ) : $title;
}
// WordPress renders the title tag; escape the short-circuit value here.
add_filter( 'pre_get_document_title', 'smg_native_metadata_document_title', 20 );

function smg_output_native_metadata() {
	$metadata = smg_native_metadata_for_current_post();
	$tags = [
		'meta_description'    => [ 'name', 'description' ],
		'og_title'            => [ 'property', 'og:title' ],
		'og_description'      => [ 'property', 'og:description' ],
		'twitter_title'       => [ 'name', 'twitter:title' ],
		'twitter_description' => [ 'name', 'twitter:description' ],
	];
	foreach ( $tags as $field => $tag ) {
		if ( ! isset( $metadata[ $field ] ) || '' === trim( $metadata[ $field ] ) ) {
			continue;
		}
		printf( "<meta %s=\"%s\" content=\"%s\">\n", esc_attr( $tag[0] ), esc_attr( $tag[1] ), esc_attr( $metadata[ $field ] ) );
	}
}
add_action( 'wp_head', 'smg_output_native_metadata', 5 );
