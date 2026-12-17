<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class SMG_Ajax_Media_Handler {

	public function __construct() {
		add_action( 'wp_ajax_smg_get_media', [ $this, 'get_media' ] );
		add_action( 'wp_ajax_smg_generate_image_seo', [ $this, 'generate_image_seo' ] );
		add_action( 'wp_ajax_smg_get_image_meta', [ $this, 'get_image_meta' ] );
		add_action( 'wp_ajax_smg_save_image_meta', [ $this, 'save_image_meta' ] );
		add_action( 'wp_ajax_smg_generate_image_fields_for_modal', [ $this, 'generate_image_fields_for_modal' ] );
		add_action( 'wp_ajax_smg_generate_single_image_field', [ $this, 'generate_single_image_field' ] );
	}

	/** Return exact stored values used to detect edits made during generation. */
	private function get_bulk_image_values( $attachment_id ) {
		$post = get_post( $attachment_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'invalid_attachment', __( 'The selected image is no longer available.', 'seo-magico' ), [ 'status' => 404, 'retryable' => false ] );
		}

		return [
			'title'       => (string) $post->post_title,
			'alt_text'    => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'caption'     => (string) $post->post_excerpt,
			'description' => (string) $post->post_content,
		];
	}

	private function bulk_value_hash( $value ) {
		return hash( 'sha256', (string) $value );
	}

	private function bulk_receipt_key( $attachment_id, $context ) {
		$scope = implode(
			'|',
			[
				function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1,
				(int) get_current_user_id(),
				(int) $attachment_id,
				$context['job_id'],
				$context['operation_id'],
			]
		);
		return '_smg_media_bulk_' . substr( hash( 'sha256', $scope ), 0, 40 );
	}

	private function get_bulk_context() {
		$job_id       = isset( $_POST['bulk_job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['bulk_job_id'] ) ) : '';
		$operation_id = isset( $_POST['operation_id'] ) ? sanitize_text_field( wp_unslash( $_POST['operation_id'] ) ) : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,100}$/', $job_id ) || ! preg_match( '/^[A-Za-z0-9_-]{8,100}$/', $operation_id ) ) {
			return new WP_Error( 'invalid_bulk_request', __( 'The saved image batch could not be verified. Resume the batch from this browser.', 'seo-magico' ), [ 'status' => 400, 'retryable' => false ] );
		}
		return [ 'job_id' => $job_id, 'operation_id' => $operation_id ];
	}

	private function release_bulk_image_lock( $lock ) {
		if ( is_array( $lock ) && function_exists( 'smg_ai_release_lock_record' ) ) {
			smg_ai_release_lock_record( $lock );
		}
	}

	private function send_bulk_image_error( $error, $lock ) {
		$this->release_bulk_image_lock( $lock );
		smg_send_ajax_error( $error );
	}

	/**
	 * Reconcile a write-ahead result without calling the provider again.
	 * Each field is written only when it still equals its pre-generation value.
	 */
	private function apply_bulk_image_intent( $attachment_id, $receipt, $receipt_key ) {
		$fields  = [ 'title', 'alt_text', 'caption', 'description' ];
		$desired = isset( $receipt['metadata'] ) && is_array( $receipt['metadata'] ) ? $receipt['metadata'] : [];
		$current = $this->get_bulk_image_values( $attachment_id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$sanitized = [
			'title'       => sanitize_text_field( (string) ( $desired['title'] ?? '' ) ),
			'alt_text'    => sanitize_text_field( (string) ( $desired['alt_text'] ?? '' ) ),
			'caption'     => sanitize_text_field( (string) ( $desired['caption'] ?? '' ) ),
			'description' => sanitize_textarea_field( (string) ( $desired['description'] ?? '' ) ),
		];
		$pending = [];
		foreach ( $fields as $field ) {
			$current_hash = $this->bulk_value_hash( $current[ $field ] );
			$desired_hash = $this->bulk_value_hash( $sanitized[ $field ] );
			$baseline     = isset( $receipt['baseline'][ $field ] ) ? (string) $receipt['baseline'][ $field ] : '';
			if ( hash_equals( $desired_hash, $current_hash ) ) {
				continue;
			}
			if ( '' === $baseline || ! hash_equals( $baseline, $current_hash ) ) {
				return new WP_Error( 'bulk_metadata_changed', __( 'This image was edited while the batch was running. Its manual changes were kept; retry this image only after reviewing it.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false ] );
			}
			$pending[] = $field;
		}

		if ( $pending ) {
			$update = [ 'ID' => (int) $attachment_id ];
			if ( in_array( 'title', $pending, true ) ) {
				$update['post_title'] = $sanitized['title'];
			}
			if ( in_array( 'caption', $pending, true ) ) {
				$update['post_excerpt'] = $sanitized['caption'];
			}
			if ( in_array( 'description', $pending, true ) ) {
				$update['post_content'] = $sanitized['description'];
			}

			$previous_manual_saving = isset( $GLOBALS['smg_is_manual_saving'] ) ? $GLOBALS['smg_is_manual_saving'] : false;
			$GLOBALS['smg_is_manual_saving'] = true;
			try {
				if ( count( $update ) > 1 ) {
					$post_result = wp_update_post( wp_slash( $update ), true );
					if ( is_wp_error( $post_result ) || (int) $post_result !== (int) $attachment_id ) {
						return new WP_Error( 'bulk_save_incomplete', __( 'The image result is saved for recovery, but WordPress could not finish updating it. Resume the batch to reconcile safely.', 'seo-magico' ), [ 'status' => 503, 'retryable' => true, 'retry_after' => 2 ] );
					}
				}
				if ( in_array( 'alt_text', $pending, true ) ) {
					update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $sanitized['alt_text'] ) );
				}
			} finally {
				$GLOBALS['smg_is_manual_saving'] = $previous_manual_saving;
			}
		}

		clean_post_cache( $attachment_id );
		$verified = $this->get_bulk_image_values( $attachment_id );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}
		foreach ( $fields as $field ) {
			if ( ! hash_equals( $this->bulk_value_hash( $sanitized[ $field ] ), $this->bulk_value_hash( $verified[ $field ] ) ) ) {
				return new WP_Error( 'bulk_save_incomplete', __( 'The image result is saved for recovery, but WordPress could not verify every field. Resume the batch to reconcile safely.', 'seo-magico' ), [ 'status' => 503, 'retryable' => true, 'retry_after' => 2 ] );
			}
		}

		$coverage = function_exists( 'smg_calculate_coverage_for_image_id' ) ? (int) smg_calculate_coverage_for_image_id( $attachment_id ) : 0;
		update_post_meta( $attachment_id, '_smg_coverage_score', $coverage );
		update_post_meta( $attachment_id, '_smg_autopilot_processed', true );
		$receipt = [
			'version'     => 1,
			'state'       => 'completed',
			'user_id'     => (int) get_current_user_id(),
			'job_id'      => $receipt['job_id'],
			'operation_id'=> $receipt['operation_id'],
			'coverage'    => $coverage,
			'expires_at'  => time() + ( 30 * DAY_IN_SECONDS ),
		];
		update_post_meta( $attachment_id, $receipt_key, $receipt );
		$saved_receipt = get_post_meta( $attachment_id, $receipt_key, true );
		if (
			! is_array( $saved_receipt )
			|| 'completed' !== ( $saved_receipt['state'] ?? '' )
			|| (int) ( $saved_receipt['user_id'] ?? 0 ) !== (int) get_current_user_id()
			|| ( $saved_receipt['job_id'] ?? '' ) !== ( $receipt['job_id'] ?? '' )
			|| ( $saved_receipt['operation_id'] ?? '' ) !== ( $receipt['operation_id'] ?? '' )
		) {
			return new WP_Error( 'bulk_receipt_incomplete', __( 'The image metadata was saved, but WordPress could not confirm the batch receipt. Resume this batch to reconcile safely without generating the image again.', 'seo-magico' ), [ 'status' => 503, 'retryable' => true, 'retry_after' => 2 ] );
		}
		return [ 'coverage' => $coverage, 'title' => $verified['title'] ];
	}

	/** Bulk-only idempotent path; single-image workflows keep their existing behavior. */
	private function generate_bulk_image_seo( $attachment_id, $context ) {
		if ( ! function_exists( 'smg_ai_option_name' ) || ! function_exists( 'smg_ai_claim_option_lock' ) || ! function_exists( 'smg_ai_release_lock_record' ) ) {
			smg_send_ajax_error( new WP_Error( 'bulk_lock_unavailable', __( 'SEO Magic could not safely start this image batch. Please try again.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] ) );
		}

		$token      = function_exists( 'smg_ai_generate_id' ) ? smg_ai_generate_id( 'media-bulk' ) : wp_generate_uuid4();
		$lock_name  = smg_ai_option_name( 'media_bulk_image', ( function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 1 ) . ':' . $attachment_id );
		$lock_value = [ 'token' => $token, 'user_id' => (int) get_current_user_id(), 'resource_id' => (int) $attachment_id, 'expires_at' => time() + 240 ];
		$lock       = [ 'option' => $lock_name, 'token' => $token ];
		if ( ! smg_ai_claim_option_lock( $lock_name, $lock_value ) ) {
			smg_send_ajax_error( new WP_Error( 'ai_resource_busy', __( 'This image is already being processed. The batch is saved and will resume when the current operation finishes.', 'seo-magico' ), [ 'status' => 409, 'retryable' => true, 'retry_after' => 5 ] ) );
		}
		register_shutdown_function( function () use ( $lock ) {
			if ( function_exists( 'smg_ai_release_lock_record' ) ) {
				smg_ai_release_lock_record( $lock );
			}
		} );

		$receipt_key = $this->bulk_receipt_key( $attachment_id, $context );
		$receipt     = get_post_meta( $attachment_id, $receipt_key, true );
		if ( is_array( $receipt ) && isset( $receipt['expires_at'] ) && (int) $receipt['expires_at'] > time() ) {
			if ( (int) ( $receipt['user_id'] ?? 0 ) !== (int) get_current_user_id() || ( $receipt['job_id'] ?? '' ) !== $context['job_id'] || ( $receipt['operation_id'] ?? '' ) !== $context['operation_id'] ) {
				$this->send_bulk_image_error( new WP_Error( 'bulk_state_invalid', __( 'SEO Magic could not verify this saved image operation. Review the image before starting another batch.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false ] ), $lock );
			}
			if ( 'completed' === ( $receipt['state'] ?? '' ) ) {
				$this->release_bulk_image_lock( $lock );
				smg_ai_release_current_operation( 'success_response' );
				wp_send_json_success( [ 'status' => 'already_processed', 'new_coverage' => (int) ( $receipt['coverage'] ?? 0 ), 'title' => get_the_title( $attachment_id ) ] );
			}
			if ( 'saving' === ( $receipt['state'] ?? '' ) && isset( $receipt['metadata'] ) ) {
				$applied = $this->apply_bulk_image_intent( $attachment_id, $receipt, $receipt_key );
				if ( is_wp_error( $applied ) ) {
					$this->send_bulk_image_error( $applied, $lock );
				}
				$this->release_bulk_image_lock( $lock );
				smg_increment_generation_count();
				smg_ai_release_current_operation( 'success_response' );
				wp_send_json_success( [ 'status' => 'already_processed', 'new_coverage' => $applied['coverage'], 'title' => $applied['title'] ] );
			}
			if ( in_array( $receipt['state'] ?? '', [ 'provider_started', 'provider_unknown' ], true ) ) {
				$this->send_bulk_image_error( new WP_Error( 'bulk_outcome_unknown', __( 'The provider may have processed this image, but WordPress did not receive a confirmed result. It was not sent again automatically. Review the image before choosing Retry failed images.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false, 'cause_code' => $receipt['error_code'] ?? '', 'cause_http' => (int) ( $receipt['http_status'] ?? 0 ) ] ), $lock );
			}
			if ( 'provider_failed' === ( $receipt['state'] ?? '' ) && empty( $receipt['retryable'] ) ) {
				$this->send_bulk_image_error( new WP_Error( sanitize_key( $receipt['error_code'] ?? 'provider_request_failed' ), __( 'The previous image request failed and was not repeated. Use Retry failed images if you want to try it again.', 'seo-magico' ), [ 'status' => (int) ( $receipt['http_status'] ?? 502 ), 'retryable' => false ] ), $lock );
			}
			if ( 'provider_failed' === ( $receipt['state'] ?? '' ) && ! empty( $receipt['retryable'] ) ) {
				$baseline_valid = isset( $receipt['baseline'] ) && is_array( $receipt['baseline'] );
				foreach ( [ 'title', 'alt_text', 'caption', 'description' ] as $baseline_field ) {
					$baseline_valid = $baseline_valid && isset( $receipt['baseline'][ $baseline_field ] ) && preg_match( '/^[a-f0-9]{64}$/', (string) $receipt['baseline'][ $baseline_field ] );
				}
				if ( ! $baseline_valid ) {
					$this->send_bulk_image_error( new WP_Error( 'bulk_state_invalid', __( 'SEO Magic could not verify this saved image operation. Review the image before retrying.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false ] ), $lock );
				}
				if ( (int) ( $receipt['attempts'] ?? 1 ) >= 3 ) {
					$this->send_bulk_image_error( new WP_Error( 'bulk_retry_exhausted', __( 'Automatic retries for this image are complete. Review the image before choosing Retry failed images.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false ] ), $lock );
				}
				$receipt['state'] = 'provider_started';
				$receipt['attempts'] = (int) ( $receipt['attempts'] ?? 1 ) + 1;
				$receipt['updated_at'] = time();
				update_post_meta( $attachment_id, $receipt_key, $receipt );
				$retry_receipt = get_post_meta( $attachment_id, $receipt_key, true );
				if ( ! is_array( $retry_receipt ) || 'provider_started' !== ( $retry_receipt['state'] ?? '' ) ) {
					$this->send_bulk_image_error( new WP_Error( 'bulk_state_storage_failed', __( 'SEO Magic could not safely resume this image, so it was not sent again.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] ), $lock );
				}
			}
			if ( ! in_array( $receipt['state'] ?? '', [ 'provider_started', 'provider_failed' ], true ) ) {
				$this->send_bulk_image_error( new WP_Error( 'bulk_state_invalid', __( 'SEO Magic could not verify this saved image operation. Review the image before starting another batch.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false ] ), $lock );
			}
		} else {
			if ( is_array( $receipt ) && isset( $receipt['expires_at'] ) && (int) $receipt['expires_at'] <= time() ) {
				$this->send_bulk_image_error( new WP_Error( 'bulk_operation_expired', __( 'This saved batch has expired. Start a new batch after reviewing the image.', 'seo-magico' ), [ 'status' => 409, 'retryable' => false ] ), $lock );
			}
			$current = $this->get_bulk_image_values( $attachment_id );
			if ( is_wp_error( $current ) ) {
				$this->send_bulk_image_error( $current, $lock );
			}
			$baseline = [];
			foreach ( $current as $field => $value ) {
				$baseline[ $field ] = $this->bulk_value_hash( $value );
			}
			$receipt = [
				'version'      => 1,
				'state'        => 'provider_started',
				'user_id'      => (int) get_current_user_id(),
				'job_id'       => $context['job_id'],
				'operation_id' => $context['operation_id'],
				'baseline'     => $baseline,
				'attempts'     => 1,
				'updated_at'   => time(),
				'expires_at'   => time() + ( 30 * DAY_IN_SECONDS ),
			];
			update_post_meta( $attachment_id, $receipt_key, $receipt );
			$saved_receipt = get_post_meta( $attachment_id, $receipt_key, true );
			if ( ! is_array( $saved_receipt ) || ( $saved_receipt['state'] ?? '' ) !== 'provider_started' ) {
				$this->send_bulk_image_error( new WP_Error( 'bulk_state_storage_failed', __( 'SEO Magic could not safely save this batch state, so no image request was sent.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] ), $lock );
			}
		}

		$values          = $this->get_bulk_image_values( $attachment_id );
		$fields          = [ 'title', 'alt_text', 'caption', 'description' ];
		$current_metadata = [
			'title'       => $values['title'],
			'alt_text'    => $values['alt_text'],
			'caption'     => $values['caption'],
			'description' => $values['description'],
		];
		$current_metadata = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_metadata, $fields ) : $current_metadata;
		$generation_mode  = 'regenerate';
		foreach ( $fields as $field ) {
			if ( '' === trim( (string) ( $current_metadata[ $field ] ?? '' ) ) ) {
				$generation_mode = 'generate';
				break;
			}
		}
		$result = smg_generate_metadata_for_image( $attachment_id, [ 'generation_mode' => $generation_mode, 'current_metadata' => $current_metadata ] );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$data = is_array( $data ) ? $data : [];
			$error_code = sanitize_key( $result->get_error_code() );
			$status = isset( $data['status'] ) ? (int) $data['status'] : 0;
			$transport_unknown = in_array( $error_code, [ 'provider_timeout', 'proxy_connection_error', 'vnext_transport_error', 'service_unavailable', 'service_timeout', 'service_response_invalid', 'vnext_response_too_large', 'vnext_request_failed' ], true ) || 504 === $status || ( 'provider_unavailable' === $error_code && false === ( $data['provider_response_received'] ?? null ) );
			if ( $transport_unknown ) {
				$receipt['state'] = 'provider_unknown';
				$receipt['retryable'] = false;
				$receipt['error_code'] = $error_code;
				$receipt['http_status'] = $status ?: 504;
				$receipt['updated_at'] = time();
				update_post_meta( $attachment_id, $receipt_key, $receipt );
				$this->send_bulk_image_error( new WP_Error( 'bulk_outcome_unknown', __( 'The provider connection ended without a confirmed result. Review this image before retrying.', 'seo-magico' ), [ 'status' => $status >= 400 && $status <= 599 ? $status : 504, 'retryable' => false, 'retry_after' => (int) ($data['retry_after'] ?? 0), 'request_id' => $data['request_id'] ?? '', 'cause_code' => $error_code, 'cause_http' => $status ] ), $lock );
			}
			$retryable = ! empty( $data['retryable'] );
			$receipt['state'] = 'provider_failed';
			$receipt['retryable'] = $retryable;
			$receipt['error_code'] = $error_code;
			$receipt['http_status'] = $status ?: 502;
			$receipt['updated_at'] = time();
			update_post_meta( $attachment_id, $receipt_key, $receipt );
			if ( 'rate_limit_exceeded' === $result->get_error_code() ) {
				$retry_after = isset( $data['retry_after'] ) ? max( 0, min( DAY_IN_SECONDS, absint( $data['retry_after'] ) ) ) : 0;
				$result      = new WP_Error( 'provider_rate_limited', $result->get_error_message(), [ 'status' => 429, 'retryable' => true, 'retry_after' => $retry_after ] );
			}
			$this->send_bulk_image_error( $result, $lock );
		}

		$receipt['state'] = 'saving';
		$receipt['metadata'] = [
			'title'       => (string) ( $result['title'] ?? '' ),
			'alt_text'    => (string) ( $result['alt_text'] ?? '' ),
			'caption'     => (string) ( $result['caption'] ?? '' ),
			'description' => (string) ( $result['description'] ?? '' ),
		];
		$receipt['updated_at'] = time();
		update_post_meta( $attachment_id, $receipt_key, $receipt );
		$saved_receipt = get_post_meta( $attachment_id, $receipt_key, true );
		if ( ! is_array( $saved_receipt ) || ( $saved_receipt['state'] ?? '' ) !== 'saving' || empty( $saved_receipt['metadata'] ) ) {
			$this->send_bulk_image_error( new WP_Error( 'bulk_state_storage_failed', __( 'The provider response could not be saved safely. This image was not written to WordPress.', 'seo-magico' ), [ 'status' => 503, 'retryable' => false ] ), $lock );
		}
		$applied = $this->apply_bulk_image_intent( $attachment_id, $receipt, $receipt_key );
		if ( is_wp_error( $applied ) ) {
			$this->send_bulk_image_error( $applied, $lock );
		}
		$this->release_bulk_image_lock( $lock );
		smg_increment_generation_count();
		smg_ai_release_current_operation( 'success_response' );
		wp_send_json_success(
			[
				'status'          => 'ok',
				'message'         => __( 'Image metadata generated successfully.', 'seo-magico' ),
				'title'           => $applied['title'],
				'new_coverage'    => $applied['coverage'],
				'generation_mode' => $generation_mode,
				'same_suggestion' => false,
			]
		);
	}


	/**
	 * AJAX handler to get a paginated and sortable list of media items.
	 */
	public function get_media() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'You do not have permission to perform this action.', 'seo-magico' ), [ 'status' => 403, 'retryable' => false ] ) );
		}

		$paged           = isset( $_POST['paged'] ) ? intval( wp_unslash( $_POST['paged'] ) ) : 1;
		$order_by        = isset( $_POST['orderBy'] ) && in_array( wp_unslash( $_POST['orderBy'] ), [ 'title', 'coverage' ], true ) ? sanitize_key( wp_unslash( $_POST['orderBy'] ) ) : 'coverage';
		$order_unslashed = isset( $_POST['order'] ) ? wp_unslash( $_POST['order'] ) : 'ASC';
		$order           = in_array( strtoupper( $order_unslashed ), [ 'ASC', 'DESC' ], true ) ? strtoupper( $order_unslashed ) : 'ASC';
		$search_term     = isset( $_POST['search_term'] ) ? sanitize_text_field( wp_unslash( $_POST['search_term'] ) ) : '';

		$query_images_args = [
			'post_type'      => 'attachment',
			'post_mime_type' => smg_get_raster_image_mime_types(),
			'post_status'    => 'inherit',
			'posts_per_page' => 20,
			'paged'          => $paged,
		];

		if ( ! empty( $search_term ) ) {
			$query_images_args['s'] = $search_term;
		}

		$coverage_filter = null;
		if ( 'coverage' === $order_by ) {
			$query_images_args['smg_admin_media_coverage_query'] = 1;
			$query_images_args['orderby'] = 'ID';
			// Keep attachments without a stored score visible as 0%, just like the metadata table.
			$coverage_filter = static function ( $clauses, $query ) use ( $order ) {
				global $wpdb;
				if ( ! $query->get( 'smg_admin_media_coverage_query' ) ) return $clauses;
				$alias = 'smg_media_order_meta';
				$clauses['join'] .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} AS {$alias} ON ({$wpdb->posts}.ID = {$alias}.post_id AND {$alias}.meta_key = %s)", '_smg_coverage_score' );
				$clauses['groupby'] = "{$wpdb->posts}.ID";
				$direction = 'DESC' === $order ? 'DESC' : 'ASC';
				$clauses['orderby'] = "COALESCE(MAX(CAST({$alias}.meta_value AS SIGNED)), 0) {$direction}, {$wpdb->posts}.post_title ASC, {$wpdb->posts}.ID ASC";
				return $clauses;
			};
			add_filter( 'posts_clauses', $coverage_filter, 10, 2 );
		} else {
			$query_images_args['orderby'] = 'title';
			$query_images_args['order']   = $order;
		}

		try {
			$query_images = new WP_Query( $query_images_args );
		} finally {
			if ( $coverage_filter ) remove_filter( 'posts_clauses', $coverage_filter, 10 );
		}
		$data         = [];

		if ( $query_images->have_posts() ) {
			while ( $query_images->have_posts() ) {
				$query_images->the_post();
				$attachment_id = get_the_ID();

				$path = get_attached_file( $attachment_id );
				if ( ! $path || ! file_exists( $path ) ) {
					continue; // Skip if file is missing
				}

				$score  = get_post_meta( $attachment_id, '_smg_coverage_score', true );
				$data[] = [
					'id'             => $attachment_id,
					'title'          => get_the_title(),
					'thumbnail_html' => wp_get_attachment_image( $attachment_id, 'thumbnail', false, [ 'class' => 'smg-media-table-thumbnail' ] ),
					'filename'       => basename( $path ),
					'coverage'       => ( '' !== $score ) ? intval( $score ) : 0,
				];
			}
		}
		wp_reset_postdata();

		wp_send_json_success(
			[
				'images'      => $data,
				'totalPages'  => $query_images->max_num_pages,
				'currentPage' => $paged,
				'totalItems'  => $query_images->found_posts,
			]
		);
	}

	/**
	 * AJAX handler to generate all SEO fields for an image.
	 */
	public function generate_image_seo() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$attachment_id = isset( $_POST['attachment_id'] ) ? intval( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid attachment ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$bulk_requested = isset( $_POST['bulk_job_id'] ) && '' !== trim( (string) wp_unslash( $_POST['bulk_job_id'] ) );
		if ( $bulk_requested ) {
			$context = $this->get_bulk_context();
			if ( is_wp_error( $context ) ) {
				smg_send_ajax_error( $context );
			}
			$this->generate_bulk_image_seo( $attachment_id, $context );
			return;
		}

		$fields           = [ 'title', 'alt_text', 'caption', 'description' ];
		$attachment_post  = get_post( $attachment_id );
		$current_metadata = [
			'title'       => $attachment_post instanceof WP_Post ? $attachment_post->post_title : '',
			'alt_text'    => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'caption'     => $attachment_post instanceof WP_Post ? $attachment_post->post_excerpt : '',
			'description' => $attachment_post instanceof WP_Post ? $attachment_post->post_content : '',
		];
		$current_metadata = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_metadata, $fields ) : $current_metadata;

		$generation_mode = 'regenerate';
		foreach ( $fields as $field ) {
			if ( '' === trim( (string) ( $current_metadata[ $field ] ?? '' ) ) ) {
				$generation_mode = 'generate';
				break;
			}
		}

		$result = smg_generate_metadata_for_image(
			$attachment_id,
			[
				'generation_mode'  => $generation_mode,
				'current_metadata' => $current_metadata,
			]
		);

		if ( is_wp_error( $result ) ) {
			if ( 'rate_limit_exceeded' === $result->get_error_code() ) {
				$result = new WP_Error( 'provider_rate_limited', $result->get_error_message(), [ 'status' => 429, 'retryable' => true, 'retry_after' => max( 0, min( DAY_IN_SECONDS, (int) ( ( (array) $result->get_error_data() )['retry_after'] ?? 0 ) ) ) ] );
			}
			smg_send_ajax_error( $result );
		} else {
			$same_suggestion = 'regenerate' === $generation_mode && function_exists( 'smg_metadata_values_are_same' ) && smg_metadata_values_are_same( $result, $current_metadata, $fields );
			$new_coverage    = smg_save_metadata_for_image_id( $attachment_id, $result );
			if ( is_wp_error( $new_coverage ) ) { smg_send_ajax_error( $new_coverage ); return; }
			smg_increment_generation_count();
			smg_ai_release_current_operation( 'success_response' );
			wp_send_json_success(
				[
					'status'           => 'ok',
					'message'          => $same_suggestion ? __( 'The AI returned the same suggestion. You can try again or edit the fields manually.', 'seo-magico' ) : __( 'Image metadata generated successfully.', 'seo-magico' ),
					'title'            => $result['title'],
					'new_coverage'     => $new_coverage,
					'generation_mode'  => $generation_mode,
					'same_suggestion' => $same_suggestion,
				]
			);
		}
	}

	/**
	 * AJAX handler to get all metadata for a single image (for the modal).
	 */
	public function get_image_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$attachment_id = isset( $_POST['attachment_id'] ) ? intval( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid attachment ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$attachment_post = get_post( $attachment_id );
		$thumbnail_url   = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
		$metadata        = [
			'title'         => $attachment_post->post_title,
			'alt_text'      => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'caption'       => $attachment_post->post_excerpt,
			'description'   => $attachment_post->post_content,
			'thumbnail_url' => $thumbnail_url,
		];
		wp_send_json_success( $metadata );
	}

	/**
	 * AJAX handler to save all metadata for a single image (from the modal).
	 */
	public function save_image_meta() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$attachment_id = isset( $_POST['attachment_id'] ) ? intval( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid attachment ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$metadata     = isset( $_POST['metadata'] ) ? wp_unslash( (array) $_POST['metadata'] ) : [];
		$new_coverage = smg_save_metadata_for_image_id( $attachment_id, $metadata );
		if ( is_wp_error( $new_coverage ) ) { smg_send_ajax_error( $new_coverage ); return; }
		$new_title    = get_the_title( $attachment_id );
		wp_send_json_success(
			[
				'new_coverage' => $new_coverage,
				'new_title'    => $new_title,
			]
		);
	}

	/**
	 * AJAX handler to generate all fields for an image within the modal.
	 */
	public function generate_image_fields_for_modal() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$attachment_id = isset( $_POST['attachment_id'] ) ? intval( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
			smg_send_ajax_error( new WP_Error( 'permission_denied', __( 'Permission denied or invalid attachment ID.', 'seo-magico' ), [ 'status' => 403 ] ) );
		}
		$fields          = [ 'title', 'alt_text', 'caption', 'description' ];
		$generation_mode = isset( $_POST['generation_mode'] ) ? sanitize_key( wp_unslash( $_POST['generation_mode'] ) ) : 'generate';
		$generation_mode = 'regenerate' === $generation_mode ? 'regenerate' : 'generate';
		$current_meta    = isset( $_POST['current_metadata'] ) ? wp_unslash( (array) $_POST['current_metadata'] ) : [];
		$current_meta    = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_meta, $fields ) : [];

		$result = smg_generate_metadata_for_image(
			$attachment_id,
			[
				'generation_mode'  => $generation_mode,
				'current_metadata' => $current_meta,
			]
		);
		if ( is_wp_error( $result ) ) {
			smg_send_ajax_error( $result );
		} else {
			smg_increment_generation_count();
			$same_suggestion = 'regenerate' === $generation_mode && function_exists( 'smg_metadata_values_are_same' ) && smg_metadata_values_are_same( $result, $current_meta, $fields );
			wp_send_json_success( array_merge( $result, [
				'generation_mode'  => $generation_mode,
				'same_suggestion' => $same_suggestion,
				'message'         => $same_suggestion ? __( 'The AI returned the same suggestion. You can try again or edit the fields manually.', 'seo-magico' ) : '',
			] ) );
		}
	}

	/**
	 * AJAX handler to generate a single field for an image within the modal.
	 */
	public function generate_single_image_field() {
		check_ajax_referer( 'smg_main_nonce', 'nonce' );
		$attachment_id = isset( $_POST['attachment_id'] ) ? intval( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		$field_id      = isset( $_POST['field_id'] ) ? sanitize_key( wp_unslash( $_POST['field_id'] ) ) : '';
		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) || empty( $field_id ) ) {
			smg_send_ajax_error( new WP_Error( 'invalid_request', __( 'Insufficient data or permissions denied.', 'seo-magico' ), [ 'status' => 400 ] ) );
		}
		$generated_data = smg_generate_metadata_for_image( $attachment_id );
		if ( is_wp_error( $generated_data ) ) {
			smg_send_ajax_error( $generated_data );
		} else {
			if ( isset( $generated_data[ $field_id ] ) ) {
				smg_increment_generation_count();
				wp_send_json_success( [ 'new_value' => $generated_data[ $field_id ] ] );
			} else {
				smg_send_ajax_error( new WP_Error( 'invalid_parameter', __( 'The requested field is invalid.', 'seo-magico' ), [ 'status' => 400 ] ) );
			}
		}
	}
}

new SMG_Ajax_Media_Handler();
