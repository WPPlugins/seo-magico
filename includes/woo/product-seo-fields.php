<?php
/** Manual SEO title and description for WooCommerce products in standalone mode.
 * @package SeoMagico
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function smg_register_product_seo_fields( $post ) {
	if ( ! function_exists( 'smg_get_metadata_provider' ) || 'standalone' !== smg_get_metadata_provider() || ! current_user_can( 'edit_post', $post->ID ) ) { return; }
	add_meta_box( 'smg-product-seo-fields', __( 'SEO Magic — Product SEO', 'seo-magico' ), 'smg_render_product_seo_fields', 'product', 'normal', 'default' );
}
add_action( 'add_meta_boxes_product', 'smg_register_product_seo_fields' );

function smg_render_product_seo_fields( $post ) {
	if ( 'standalone' !== smg_get_metadata_provider() || ! current_user_can( 'edit_post', $post->ID ) ) { return; }
	$metadata = smg_get_metadata_for_post_id( $post->ID );
	wp_nonce_field( 'smg_save_product_seo_' . $post->ID, 'smg_product_seo_nonce' );
	?>
	<p class="description"><?php esc_html_e( 'Set your product search title and description independently of the product name and sales description. No AI key is required. Leave a field empty to remove its custom SEO value.', 'seo-magico' ); ?></p>
	<p><label for="smg-product-meta-title"><strong><?php esc_html_e( 'SEO title', 'seo-magico' ); ?></strong></label><br>
	<input type="text" class="widefat" id="smg-product-meta-title" name="smg_product_seo[meta_title]" value="<?php echo esc_attr( $metadata['meta_title'] ?? '' ); ?>"></p>
	<p><label for="smg-product-meta-description"><strong><?php esc_html_e( 'Meta description', 'seo-magico' ); ?></strong></label><br>
	<textarea class="widefat" id="smg-product-meta-description" name="smg_product_seo[meta_description]" rows="3"><?php echo esc_textarea( $metadata['meta_description'] ?? '' ); ?></textarea></p>
	<p class="description"><?php esc_html_e( 'Save or update the product to apply these fields. If a supported SEO plugin is active, use its product SEO controls instead.', 'seo-magico' ); ?></p>
	<?php
}

function smg_save_product_seo_fields( $post_id, $post ) {
	if ( ! $post || 'product' !== $post->post_type || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
	if ( ! isset( $_POST['smg_product_seo_nonce'] ) || ! is_string( $_POST['smg_product_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smg_product_seo_nonce'] ) ), 'smg_save_product_seo_' . $post_id ) ) { return; }
	if ( ! function_exists( 'smg_get_metadata_provider' ) || 'standalone' !== smg_get_metadata_provider() || ! isset( $_POST['smg_product_seo'] ) || ! is_array( $_POST['smg_product_seo'] ) ) { return; }
	$metadata = [];
	// Explicit fields only. Missing values (quick edit, REST, imports) never clear metadata.
	if ( isset( $_POST['smg_product_seo']['meta_title'] ) && is_string( $_POST['smg_product_seo']['meta_title'] ) ) {
		$metadata['meta_title'] = sanitize_text_field( wp_unslash( $_POST['smg_product_seo']['meta_title'] ) );
	}
	if ( isset( $_POST['smg_product_seo']['meta_description'] ) && is_string( $_POST['smg_product_seo']['meta_description'] ) ) {
		$metadata['meta_description'] = sanitize_textarea_field( wp_unslash( $_POST['smg_product_seo']['meta_description'] ) );
	}
	if ( $metadata ) { smg_save_metadata_for_post_id( $post_id, $metadata ); }
}
add_action( 'save_post_product', 'smg_save_product_seo_fields', 20, 2 );
