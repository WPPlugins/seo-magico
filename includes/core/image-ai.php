<?php
/**
 * SEO Magic core module: AI image preparation.
 *
 * Normalizes WordPress media files before they are sent to the AI provider.
 * Unsupported formats such as AVIF are converted to a provider-compatible
 * temporary JPEG while the original Media Library file remains untouched.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the image MIME types accepted by the AI image-analysis endpoint.
 *
 * @return string[]
 */
function smg_get_ai_supported_image_mime_types() {
	$mime_types = [
		'image/jpeg',
		'image/png',
		'image/webp',
		'image/heic',
		'image/heif',
	];

	/**
	 * Filters image MIME types that may be sent to the AI provider unchanged.
	 *
	 * AVIF is intentionally omitted because Gemini image input does not accept
	 * image/avif. SEO Magic converts it to a temporary JPEG instead.
	 *
	 * @param string[] $mime_types Supported MIME types.
	 */
	$mime_types = apply_filters( 'smg_ai_supported_image_mime_types', $mime_types );

	return array_values( array_unique( array_filter( array_map( 'sanitize_mime_type', (array) $mime_types ) ) ) );
}

/**
 * Detects the actual MIME type of an image file.
 *
 * @param string $file_path Absolute path to the image.
 * @return string
 */
function smg_detect_image_mime_type( $file_path ) {
	$mime_type = '';

	if ( function_exists( 'wp_get_image_mime' ) ) {
		$mime_type = (string) wp_get_image_mime( $file_path );
	}

	if ( '' === $mime_type && function_exists( 'mime_content_type' ) ) {
		$detected = mime_content_type( $file_path );
		if ( is_string( $detected ) ) {
			$mime_type = $detected;
		}
	}

	if ( '' === $mime_type ) {
		$extension = strtolower( (string) pathinfo( $file_path, PATHINFO_EXTENSION ) );
		$mime_map  = [
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'webp' => 'image/webp',
			'avif' => 'image/avif',
			'heic' => 'image/heic',
			'heif' => 'image/heif',
			'gif'  => 'image/gif',
			'bmp'  => 'image/bmp',
			'tif'  => 'image/tiff',
			'tiff' => 'image/tiff',
		];
		$mime_type = $mime_map[ $extension ] ?? '';
	}

	return sanitize_mime_type( $mime_type );
}

/**
 * Returns a writable temporary filename for an AI image conversion.
 *
 * @param string $extension Target extension without a leading dot.
 * @return string|WP_Error
 */
function smg_get_ai_image_temp_filename( $extension = 'jpg' ) {
	$extension = sanitize_key( $extension );
	$extension = $extension ?: 'jpg';

	if ( ! function_exists( 'wp_tempnam' ) && defined( 'ABSPATH' ) ) {
		$file_functions = ABSPATH . 'wp-admin/includes/file.php';
		if ( file_exists( $file_functions ) ) {
			require_once $file_functions;
		}
	}

	$temp_path = function_exists( 'wp_tempnam' ) ? wp_tempnam( 'seo-magic-ai-image.' . $extension ) : tempnam( get_temp_dir(), 'smg_ai_' );
	if ( ! $temp_path ) {
		return new WP_Error(
			'image_temp_file_failed',
			__( 'SEO Magic could not create a temporary image file.', 'seo-magico' ),
			[ 'status' => 500, 'retryable' => false ]
		);
	}

	$desired_path = preg_replace( '/\.[a-z0-9]+$/i', '', $temp_path ) . '.' . $extension;
	if ( $desired_path !== $temp_path ) {
		// This path was created by PHP in the local writable temporary directory.
		// Use the direct filesystem implementation, never FTP credentials or an
		// arbitrary global filesystem instance that could address another host.
		if ( ! class_exists( 'WP_Filesystem_Base' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		}
		if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		}
		$filesystem = new WP_Filesystem_Direct( null );
		if ( ! $filesystem->move( $temp_path, $desired_path, false ) ) {
			wp_delete_file( $temp_path );
			return new WP_Error( 'image_temp_file_failed', __( 'SEO Magic could not create a temporary image file.', 'seo-magico' ), [ 'status' => 500, 'retryable' => false ] );
		}
		// The direct implementation may copy then delete. Clean a leftover
		// source if deletion failed; never delete the original attachment.
		if ( file_exists( $temp_path ) ) {
			wp_delete_file( $temp_path );
		}
		$temp_path = $desired_path;
	}

	return $temp_path;
}

/**
 * Cleans up one or more temporary files.
 *
 * @param string[] $paths File paths.
 * @return void
 */
function smg_delete_ai_image_temp_files( $paths ) {
	foreach ( array_unique( array_filter( (array) $paths ) ) as $path ) {
		if ( is_string( $path ) && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}
}

/**
 * Converts or optimizes an image for the AI provider.
 *
 * The returned data is ready for base64 encoding. The original attachment is
 * never replaced or modified.
 *
 * @param string $file_path    Absolute source path.
 * @param int    $attachment_id Optional attachment ID for diagnostics.
 * @return array{image_data:string,mime_type:string,converted:bool,source_mime_type:string}|WP_Error
 */
function smg_prepare_image_for_ai( $file_path, $attachment_id = 0 ) {
	$file_path    = (string) $file_path;
	$attachment_id = absint( $attachment_id );

	if ( '' === $file_path || ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
		return new WP_Error(
			'file_not_found',
			__( 'Image file not found or is not readable.', 'seo-magico' ),
			[ 'status' => 404, 'retryable' => false ]
		);
	}

	$source_mime_type = smg_detect_image_mime_type( $file_path );
	if ( '' === $source_mime_type || 0 !== strpos( $source_mime_type, 'image/' ) ) {
		return new WP_Error(
			'invalid_image_type',
			__( 'The selected attachment is not a valid image.', 'seo-magico' ),
			[ 'status' => 422, 'retryable' => false ]
		);
	}

	$max_payload_size = (int) apply_filters( 'smg_ai_image_max_payload_bytes', 3 * MB_IN_BYTES, $attachment_id );
	$max_payload_size = max( 512 * KB_IN_BYTES, $max_payload_size );
	$source_size      = (int) filesize( $file_path );
	$supported_mimes  = smg_get_ai_supported_image_mime_types();
	$must_convert     = ! in_array( $source_mime_type, $supported_mimes, true );
	$must_optimize    = $source_size > $max_payload_size;

	if ( ! $must_convert && ! $must_optimize ) {
		$image_data = file_get_contents( $file_path );
		if ( false === $image_data || '' === $image_data ) {
			return new WP_Error(
				'empty_image_data',
				__( 'Could not read image data.', 'seo-magico' ),
				[ 'status' => 422, 'retryable' => false ]
			);
		}

		return [
			'image_data'       => $image_data,
			'mime_type'        => $source_mime_type,
			'converted'        => false,
			'source_mime_type' => $source_mime_type,
		];
	}

	$editor = wp_get_image_editor( $file_path );
	if ( is_wp_error( $editor ) ) {
		$is_avif = 'image/avif' === $source_mime_type;
		$message = $is_avif
			? __( 'This AVIF image could not be converted by the server. Enable AVIF support in Imagick or GD, or upload a JPEG, PNG or WebP copy.', 'seo-magico' )
			: __( 'This image format could not be prepared for AI analysis. Try a JPEG, PNG or WebP image.', 'seo-magico' );

		return new WP_Error(
			'image_conversion_unavailable',
			$message,
			[
				'status'           => 422,
				'retryable'        => false,
				'source_mime_type' => $source_mime_type,
			]
		);
	}

	$max_dimension = (int) apply_filters( 'smg_ai_image_max_dimension', 2048, $attachment_id );
	$max_dimension = max( 512, $max_dimension );
	$size          = $editor->get_size();
	if ( is_array( $size ) && ( (int) ( $size['width'] ?? 0 ) > $max_dimension || (int) ( $size['height'] ?? 0 ) > $max_dimension ) ) {
		$resized = $editor->resize( $max_dimension, $max_dimension, false );
		if ( is_wp_error( $resized ) ) {
			return new WP_Error(
				'image_resize_failed',
				__( 'SEO Magic could not resize this image for AI analysis.', 'seo-magico' ),
				[ 'status' => 422, 'retryable' => false ]
			);
		}
	}

	$editor->set_quality( 82 );
	$temp_path = smg_get_ai_image_temp_filename( 'jpg' );
	if ( is_wp_error( $temp_path ) ) {
		return $temp_path;
	}

	$temp_files = [ $temp_path ];
	$saved      = $editor->save( $temp_path, 'image/jpeg' );
	if ( is_wp_error( $saved ) ) {
		smg_delete_ai_image_temp_files( $temp_files );
		return new WP_Error(
			'image_conversion_failed',
			'image/avif' === $source_mime_type
				? __( 'SEO Magic could not convert this AVIF image to JPEG. Check that the server image library supports AVIF decoding.', 'seo-magico' )
				: __( 'SEO Magic could not convert this image to a supported format.', 'seo-magico' ),
			[ 'status' => 422, 'retryable' => false ]
		);
	}

	$saved_path = isset( $saved['path'] ) ? (string) $saved['path'] : $temp_path;
	$temp_files[] = $saved_path;
	$image_data = file_exists( $saved_path ) ? file_get_contents( $saved_path ) : false;

	// A very detailed source can still exceed the proxy payload after the first
	// conversion. Apply a second, smaller pass instead of forwarding an oversized
	// request that would fail without a useful explanation.
	if ( is_string( $image_data ) && strlen( $image_data ) > $max_payload_size ) {
		$second_editor = wp_get_image_editor( $saved_path );
		if ( ! is_wp_error( $second_editor ) ) {
			$second_editor->resize( 1600, 1600, false );
			$second_editor->set_quality( 72 );
			$second_path = smg_get_ai_image_temp_filename( 'jpg' );
			if ( ! is_wp_error( $second_path ) ) {
				$temp_files[] = $second_path;
				$second_saved = $second_editor->save( $second_path, 'image/jpeg' );
				if ( ! is_wp_error( $second_saved ) ) {
					$second_saved_path = isset( $second_saved['path'] ) ? (string) $second_saved['path'] : $second_path;
					$temp_files[]      = $second_saved_path;
					$second_data       = file_exists( $second_saved_path ) ? file_get_contents( $second_saved_path ) : false;
					if ( is_string( $second_data ) && '' !== $second_data && strlen( $second_data ) < strlen( $image_data ) ) {
						$image_data = $second_data;
					}
				}
			}
		}
	}

	smg_delete_ai_image_temp_files( $temp_files );

	if ( ! is_string( $image_data ) || '' === $image_data ) {
		return new WP_Error(
			'empty_image_data',
			__( 'Could not read the converted image data.', 'seo-magico' ),
			[ 'status' => 422, 'retryable' => false ]
		);
	}

	if ( strlen( $image_data ) > $max_payload_size ) {
		return new WP_Error(
			'image_payload_too_large',
			__( 'The image is still too large for AI analysis after optimization. Try a smaller JPEG, PNG or WebP copy.', 'seo-magico' ),
			[ 'status' => 413, 'retryable' => false ]
		);
	}

	return [
		'image_data'       => $image_data,
		'mime_type'        => 'image/jpeg',
		'converted'        => true,
		'source_mime_type' => $source_mime_type,
	];
}
