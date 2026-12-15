<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'SMG_ASSISTANT_ASYNC_JOB_TTL' ) ) {
	define( 'SMG_ASSISTANT_ASYNC_JOB_TTL', 900 );
}

if ( ! defined( 'SMG_ASSISTANT_ASYNC_LEASE_TTL' ) ) {
	define( 'SMG_ASSISTANT_ASYNC_LEASE_TTL', 90 );
}

if ( ! defined( 'SMG_ASSISTANT_ASYNC_STALL_GRACE' ) ) {
	define( 'SMG_ASSISTANT_ASYNC_STALL_GRACE', 60 );
}

if ( ! function_exists( 'smg_assistant_async_optimize_enabled' ) ) {
	/**
	 * The async route is enabled for authorized pilot administrators and
	 * otherwise remains opt-in. External cron setups can override via filter.
	 */
	function smg_assistant_async_optimize_enabled() {
		$qa_opt_in = function_exists( 'current_user_can' ) && current_user_can( 'manage_options' )
			&& function_exists( 'is_admin' ) && is_admin()
			&& isset( $_GET['smg_qa'] ) && is_string( $_GET['smg_qa'] ) && '1' === wp_unslash( $_GET['smg_qa'] );
		// The authorized pilot uses the existing job runner by default to keep
		// a slow provider response outside the browser/hosting gateway deadline.
		$pilot = function_exists( 'smg_assistant_single_pass_enabled' ) && smg_assistant_single_pass_enabled()
			&& is_admin() && current_user_can( 'manage_options' )
			&& ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON );
		return (bool) apply_filters( 'smg_assistant_async_optimize_enabled', $qa_opt_in || $pilot );
	}
}

if ( ! function_exists( 'smg_assistant_async_job_id' ) ) {
	function smg_assistant_async_job_id() {
		if ( function_exists( 'smg_ai_generate_id' ) ) {
			return smg_ai_generate_id( 'job' );
		}
		return 'job-' . wp_generate_uuid4();
	}
}

if ( ! function_exists( 'smg_assistant_async_job_key' ) ) {
	function smg_assistant_async_job_key( $job_id ) {
		return 'smg_assistant_job_' . substr( hash( 'sha256', (string) $job_id ), 0, 40 );
	}
}

if ( ! function_exists( 'smg_assistant_async_active_key' ) ) {
	function smg_assistant_async_active_key( $user_id, $post_id ) {
		return 'smg_assistant_active_' . substr( hash( 'sha256', absint( $user_id ) . ':' . absint( $post_id ) ), 0, 40 );
	}
}

if ( ! function_exists( 'smg_assistant_async_runner_key' ) ) {
	function smg_assistant_async_runner_key( $job_id ) {
		return 'smg_assistant_runner_' . substr( hash( 'sha256', (string) $job_id ), 0, 40 );
	}
}

if ( ! function_exists( 'smg_assistant_async_get_job' ) ) {
	function smg_assistant_async_get_job( $job_id ) {
		$job_id = sanitize_text_field( (string) $job_id );
		if ( '' === $job_id || ! function_exists( 'get_transient' ) ) {
			return null;
		}
		$job = get_transient( smg_assistant_async_job_key( $job_id ) );
		return is_array( $job ) && hash_equals( (string) ( $job['job_id'] ?? '' ), $job_id ) ? $job : null;
	}
}

if ( ! function_exists( 'smg_assistant_async_get_job_read_only' ) ) {
	/**
	 * Read a job without calling get_transient(). WordPress may delete an
	 * expired database transient as a side effect of get_transient(), which is
	 * not acceptable for the polling endpoint. The runner remains responsible
	 * for expiry cleanup and lock release.
	 */
	function smg_assistant_async_get_job_read_only( $job_id ) {
		$job_id = sanitize_text_field( (string) $job_id );
		if ( '' === $job_id ) {
			return null;
		}

		$key = smg_assistant_async_job_key( $job_id );
		$job = false;

		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_get' ) ) {
			$job = wp_cache_get( $key, 'transient' );
		}

		if ( false === $job && function_exists( 'get_option' ) ) {
			$timeout = get_option( '_transient_timeout_' . $key, false );
			$job     = get_option( '_transient_' . $key, false );
			if ( false !== $job && false !== $timeout && absint( $timeout ) > 0 && absint( $timeout ) <= time() ) {
				return null;
			}
		}

		// Non-WordPress unit-test fallback only. A real WordPress request always
		// has get_option(), so polling never reaches get_transient() in production.
		if ( false === $job && ! function_exists( 'get_option' ) && function_exists( 'get_transient' ) ) {
			$job = get_transient( $key );
		}

		return is_array( $job ) && hash_equals( (string) ( $job['job_id'] ?? '' ), $job_id ) ? $job : null;
	}
}

if ( ! function_exists( 'smg_assistant_async_save_job' ) ) {
	function smg_assistant_async_save_job( array $job ) {
		if ( ! function_exists( 'set_transient' ) || empty( $job['job_id'] ) ) {
			return false;
		}
		$job['updated_at'] = time();
		return (bool) set_transient( smg_assistant_async_job_key( $job['job_id'] ), $job, SMG_ASSISTANT_ASYNC_JOB_TTL );
	}
}

if ( ! function_exists( 'smg_assistant_async_release_active_lock' ) ) {
	function smg_assistant_async_release_active_lock( array $job, $allow_without_runner = false ) {
		$runner_context = $GLOBALS['smg_assistant_async_runner_context'] ?? null;
		$runner_owned   = is_array( $runner_context ) && (string) ( $runner_context['job_id'] ?? '' ) === (string) ( $job['job_id'] ?? '' );
		if ( ! $allow_without_runner && ! $runner_owned ) {
			return false;
		}
		if ( ! empty( $job['active_lock'] ) && function_exists( 'smg_ai_release_lock_record' ) ) {
			smg_ai_release_lock_record( $job['active_lock'] );
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'smg_assistant_async_fail_job' ) ) {
	function smg_assistant_async_fail_job( array $job, $error_code, $message, $status = 500, $retryable = false ) {
		$job['status'] = 'failed';
		$job['phase']  = 'failed';
		$job['error']  = [
			'error_code' => sanitize_key( (string) $error_code ),
			'message'    => sanitize_text_field( (string) $message ),
			'status'     => max( 400, min( 599, (int) $status ) ),
			'retryable'  => (bool) $retryable,
			'request_id' => sanitize_text_field( (string) ( $job['request_id'] ?? '' ) ),
		];
		smg_assistant_async_release_active_lock( $job );
		smg_assistant_async_save_job( $job );
		return $job;
	}
}

if ( ! function_exists( 'smg_assistant_async_schedule_tick' ) ) {
	function smg_assistant_async_record_schedule( $job_id, $kind, $due_at, $scheduled ) {
		$job = smg_assistant_async_get_job( $job_id );
		if ( ! is_array( $job ) ) {
			return;
		}
		$prefix = 'recovery' === $kind ? 'recovery' : 'tick';
		$now = time();
		$job[ $prefix . '_scheduled_at' ] = $now;
		$job[ $prefix . '_schedule_status' ] = $scheduled ? 'scheduled' : 'failed';
		$job[ $prefix . '_due_at' ] = $scheduled ? max( $now, absint( $due_at ) ) : 0;
		if ( $scheduled ) {
			unset( $job[ $prefix . '_schedule_failed_at' ] );
		} else {
			$job[ $prefix . '_schedule_failed_at' ] = $now;
		}
		smg_assistant_async_save_job( $job );
	}

	function smg_assistant_async_schedule_tick( $job_id, $delay = 1 ) {
		if ( ! function_exists( 'wp_schedule_single_event' ) ) {
			smg_assistant_async_record_schedule( $job_id, 'tick', 0, false );
			return false;
		}
		$timestamp = time() + max( 1, min( 30, absint( $delay ) ) );
		$next = function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( 'smg_assistant_async_optimize_tick', [ $job_id ] ) : false;
		if ( $next ) {
			smg_assistant_async_record_schedule( $job_id, 'tick', $next, true );
			return true;
		}
		$scheduled = false !== wp_schedule_single_event( $timestamp, 'smg_assistant_async_optimize_tick', [ $job_id ] );
		smg_assistant_async_record_schedule( $job_id, 'tick', $timestamp, $scheduled );
		return $scheduled;
	}
}

if ( ! function_exists( 'smg_assistant_async_schedule_recovery' ) ) {
	function smg_assistant_async_schedule_recovery( $job_id, $delay = 91 ) {
		if ( ! function_exists( 'wp_schedule_single_event' ) ) {
			smg_assistant_async_record_schedule( $job_id, 'recovery', 0, false );
			return false;
		}
		$timestamp = time() + max( 1, min( 180, absint( $delay ) ) );
		$next = function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( 'smg_assistant_async_optimize_recover', [ $job_id ] ) : false;
		if ( $next ) {
			smg_assistant_async_record_schedule( $job_id, 'recovery', $next, true );
			return true;
		}
		$scheduled = false !== wp_schedule_single_event( $timestamp, 'smg_assistant_async_optimize_recover', [ $job_id ] );
		smg_assistant_async_record_schedule( $job_id, 'recovery', $timestamp, $scheduled );
		return $scheduled;
	}
}

if ( ! function_exists( 'smg_assistant_async_public_state' ) ) {
	function smg_assistant_async_computed_state( array $job, $now = null ) {
		$now = null === $now ? time() : absint( $now );
		$status = sanitize_key( (string) ( $job['status'] ?? 'failed' ) );
		$phase = sanitize_key( (string) ( $job['phase'] ?? 'failed' ) );
		if ( in_array( $status, [ 'ready', 'failed' ], true ) ) {
			return [ 'status' => $status, 'phase' => $phase, 'reason' => '' ];
		}
		if ( absint( $job['expires_at'] ?? 0 ) > 0 && absint( $job['expires_at'] ) <= $now ) {
			return [ 'status' => 'expired', 'phase' => 'expired', 'reason' => 'job_ttl' ];
		}
		if ( ! empty( $job['tick_schedule_failed_at'] ) || ! empty( $job['recovery_schedule_failed_at'] ) ) {
			return [ 'status' => 'stalled', 'phase' => 'stalled', 'reason' => 'scheduler_unavailable' ];
		}

		$running = substr( $phase, -8 ) === '_running';
		$lease_until = absint( $job['lease_until'] ?? 0 );
		if ( $running && $lease_until > 0 && $lease_until <= $now ) {
			$recovery_due = absint( $job['recovery_due_at'] ?? 0 );
			if ( 0 === $recovery_due || $recovery_due + SMG_ASSISTANT_ASYNC_STALL_GRACE <= $now ) {
				return [ 'status' => 'stalled', 'phase' => 'stalled', 'reason' => 'tick_lease_expired' ];
			}
		}

		$due_at = absint( $job['tick_due_at'] ?? 0 );
		if ( $due_at > 0 && $due_at + SMG_ASSISTANT_ASYNC_STALL_GRACE <= $now ) {
			return [ 'status' => 'stalled', 'phase' => 'stalled', 'reason' => 'wp_cron_not_executing' ];
		}
		$updated_at = absint( $job['updated_at'] ?? 0 );
		if ( ! $running && 0 === $due_at && $updated_at > 0 && $updated_at + SMG_ASSISTANT_ASYNC_STALL_GRACE <= $now ) {
			return [ 'status' => 'stalled', 'phase' => 'stalled', 'reason' => 'tick_not_registered' ];
		}
		return [ 'status' => $status, 'phase' => $phase, 'reason' => '' ];
	}

	function smg_assistant_async_public_state( array $job ) {
		$computed = smg_assistant_async_computed_state( $job );
		$public = [
			'job_id'     => sanitize_text_field( (string) ( $job['job_id'] ?? '' ) ),
			'status'     => $computed['status'],
			'phase'      => $computed['phase'],
			'attempt'    => absint( $job['rewrite_attempts'] ?? 0 ),
			'updated_at' => absint( $job['updated_at'] ?? 0 ),
			'expires_at' => absint( $job['expires_at'] ?? 0 ),
			'tick'       => [
				'scheduled_at' => absint( $job['tick_scheduled_at'] ?? 0 ),
				'due_at'       => absint( $job['tick_due_at'] ?? 0 ),
				'last_executed_at' => absint( $job['tick_last_executed_at'] ?? 0 ),
				'heartbeat_at' => absint( $job['tick_heartbeat_at'] ?? 0 ),
				'count'        => absint( $job['tick_count'] ?? 0 ),
				'schedule_status' => sanitize_key( (string) ( $job['tick_schedule_status'] ?? '' ) ),
			],
		];
		if ( '' !== $computed['reason'] ) {
			$public['stalled_reason'] = $computed['reason'];
		}
		if ( in_array( $computed['status'], [ 'stalled', 'expired' ], true ) && ! isset( $public['error'] ) ) {
			$public['error'] = [
				'error_code' => 'expired' === $computed['status'] ? 'async_job_expired' : 'async_job_stalled',
				'message'    => 'expired' === $computed['status']
					? __( 'The optimization job expired before it completed.', 'seo-magico' )
					: __( 'The optimization runner did not execute the scheduled tick.', 'seo-magico' ),
				'status'     => 'expired' === $computed['status'] ? 410 : 503,
				'retryable'  => false,
				'request_id' => sanitize_text_field( (string) ( $job['request_id'] ?? '' ) ),
			];
		}
		if ( 'ready' === $public['status'] && isset( $job['result'] ) && is_array( $job['result'] ) ) {
			$public['result'] = $job['result'];
		}
		if ( 'failed' === $public['status'] && isset( $job['error'] ) && is_array( $job['error'] ) ) {
			$public['error'] = $job['error'];
		}
		return $public;
	}
}

if ( ! function_exists( 'smg_assistant_async_run_tick' ) ) {
	function smg_assistant_async_run_tick( $job_id ) {
		$job = smg_assistant_async_get_job( $job_id );
		if ( ! is_array( $job ) || in_array( $job['status'] ?? '', [ 'ready', 'failed', 'expired' ], true ) ) {
			return;
		}

		$token = function_exists( 'smg_ai_generate_id' ) ? smg_ai_generate_id( 'lease' ) : wp_generate_uuid4();
		$runner = [
			'job_id'    => $job_id,
			'token'     => $token,
			'timestamp' => time(),
			'expires_at'=> time() + SMG_ASSISTANT_ASYNC_LEASE_TTL,
			'ttl'       => SMG_ASSISTANT_ASYNC_LEASE_TTL,
		];
		$runner_record = [ 'option' => smg_assistant_async_runner_key( $job_id ), 'token' => $token ];
		if ( ! function_exists( 'smg_ai_claim_option_lock' ) || ! smg_ai_claim_option_lock( $runner_record['option'], $runner ) ) {
			return;
		}

		$previous_runner_context = $GLOBALS['smg_assistant_async_runner_context'] ?? null;
		$GLOBALS['smg_assistant_async_runner_context'] = [
			'job_id' => $job_id,
			'token'  => $token,
		];
		try {
			$job = smg_assistant_async_get_job( $job_id );
			if ( ! is_array( $job ) || in_array( $job['status'] ?? '', [ 'ready', 'failed', 'expired' ], true ) ) {
				return;
			}
			$now = time();
			$job['tick_last_executed_at'] = $now;
			$job['tick_heartbeat_at'] = $now;
			$job['tick_count'] = absint( $job['tick_count'] ?? 0 ) + 1;
			$job['tick_last_hook'] = function_exists( 'current_filter' ) ? sanitize_key( (string) current_filter() ) : 'smg_assistant_async_optimize_tick';
			if ( absint( $job['tick_due_at'] ?? 0 ) <= $now ) {
				$job['tick_due_at'] = 0;
			}
			if ( absint( $job['recovery_due_at'] ?? 0 ) <= $now ) {
				$job['recovery_due_at'] = 0;
			}
			if ( ! smg_assistant_async_save_job( $job ) ) {
				return;
			}
			if ( absint( $job['expires_at'] ?? 0 ) <= $now ) {
				smg_assistant_async_fail_job( $job, 'async_job_expired', __( 'The optimization job expired before it completed.', 'seo-magico' ), 410, false );
				return;
			}
			$handler = $GLOBALS['smg_ajax_assistant_handler'] ?? null;
			if ( is_object( $handler ) && method_exists( $handler, 'process_async_optimize_job' ) ) {
				$handler->process_async_optimize_job( $job_id );
			} else {
				smg_assistant_async_fail_job( $job, 'async_handler_unavailable', __( 'The asynchronous Content Assistant handler is unavailable.', 'seo-magico' ), 503, false );
			}
		} finally {
			if ( function_exists( 'smg_ai_release_lock_record' ) ) {
				smg_ai_release_lock_record( $runner_record );
			}
			if ( null === $previous_runner_context ) {
				unset( $GLOBALS['smg_assistant_async_runner_context'] );
			} else {
				$GLOBALS['smg_assistant_async_runner_context'] = $previous_runner_context;
			}
		}
	}
}

add_action( 'smg_assistant_async_optimize_tick', 'smg_assistant_async_run_tick', 10, 1 );
add_action( 'smg_assistant_async_optimize_recover', 'smg_assistant_async_run_tick', 10, 1 );
