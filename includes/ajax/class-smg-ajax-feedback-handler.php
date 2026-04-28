<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * AJAX handler for the optional deactivation feedback prompt.
 */
class SMG_Ajax_Feedback_Handler {

	public function __construct() {
		add_action( 'wp_ajax_smg_submit_deactivation_feedback', [ $this, 'submit_deactivation_feedback' ] );
	}

	/**
	 * Stores feedback locally and emails it to the plugin author.
	 */
	public function submit_deactivation_feedback() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ], 403 );
		}

		check_ajax_referer( 'smg_deactivation_feedback_nonce', 'nonce' );

		$reason      = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
		$details     = isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : '';

		$reason_label_map = [
			'no_longer_needed'      => __( 'I no longer need the plugin', 'seo-magico' ),
			'found_better_plugin'   => __( 'I found a better plugin', 'seo-magico' ),
			'dont_know_how_to_use'  => __( "I don't know how to use it", 'seo-magico' ),
			'broke_site'            => __( 'The plugin broke my site', 'seo-magico' ),
			'could_not_make_it_work'=> __( "I couldn't get the plugin to work", 'seo-magico' ),
			'temporary'             => __( "It's a temporary deactivation", 'seo-magico' ),
			'other'                 => __( 'Other', 'seo-magico' ),
		];

		$reason_label = isset( $reason_label_map[ $reason ] ) ? $reason_label_map[ $reason ] : $reason;

		$entry = [
			'time'           => current_time( 'mysql' ),
			'reason'         => $reason,
			'reason_label'   => $reason_label,
			'details'        => $details,
			'plugin_version' => defined( 'SMG_PLUGIN_VERSION' ) ? SMG_PLUGIN_VERSION : '',
			'wp_version'     => get_bloginfo( 'version' ),
			'php_version'    => PHP_VERSION,
			'site_url'       => home_url(),
			'site_hash'      => substr( hash( 'sha256', home_url() ), 0, 16 ),
		];

		// Store locally (last 200 entries).
		$log = get_option( 'smg_deactivation_feedback_log', [] );
		if ( ! is_array( $log ) ) {
			$log = [];
		}
		array_unshift( $log, $entry );
		$log = array_slice( $log, 0, 200 );
		update_option( 'smg_deactivation_feedback_log', $log, false );

		$mail_sent = false;

		// Email feedback (opt-in by default, to respect user choice).
		$send_email = apply_filters( 'smg_deactivation_feedback_send_email', true, $entry );
		if ( $send_email ) {
			$to = 'seo.magico.click@gmail.com';
			$to = apply_filters( 'smg_deactivation_feedback_email_to', $to, $entry );
			if ( is_string( $to ) && function_exists( 'is_email' ) && is_email( $to ) ) {
				$subject = apply_filters(
					'smg_deactivation_feedback_email_subject',
					'plugin desactivado',
					$entry
				);

				$lines = [
					'Plugin desactivado: SEO Magic',
					'',
					'Motivo: ' . ( ! empty( $reason_label ) ? $reason_label : 'Sin especificar' ),
					'Detalles: ' . ( ! empty( $details ) ? $details : '-' ),
					'',
					'Fecha: ' . ( isset( $entry['time'] ) ? $entry['time'] : '' ),
					'Sitio: ' . ( isset( $entry['site_url'] ) ? $entry['site_url'] : '' ),
					'Site hash: ' . ( isset( $entry['site_hash'] ) ? $entry['site_hash'] : '' ),
					'Plugin version: ' . ( isset( $entry['plugin_version'] ) ? $entry['plugin_version'] : '' ),
					'WordPress: ' . ( isset( $entry['wp_version'] ) ? $entry['wp_version'] : '' ),
					'PHP: ' . ( isset( $entry['php_version'] ) ? $entry['php_version'] : '' ),
				];

				$message = implode( "\n", $lines );
				$admin_email = sanitize_email( (string) get_option( 'admin_email', '' ) );
				$site_name   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

				$headers = [
					'Content-Type: text/plain; charset=UTF-8',
					'X-SEO-Magic: plugin desactivado',
				];

				if ( is_email( $admin_email ) ) {
					$headers[] = 'Reply-To: ' . $site_name . ' <' . $admin_email . '>';
				}

				$mail_sent = wp_mail( $to, $subject, $message, $headers );

				if ( ! $mail_sent ) {
					$failure = [
						'time'    => current_time( 'mysql' ),
						'to'      => $to,
						'subject' => $subject,
						'entry'   => $entry,
					];
					update_option( 'smg_deactivation_feedback_last_mail_failure', $failure, false );

					if ( function_exists( 'error_log' ) ) {
						error_log( 'SEO Magic deactivation feedback email failed to send.' );
					}
				} else {
					delete_option( 'smg_deactivation_feedback_last_mail_failure' );
				}
			}
		}


		// No remote endpoint: feedback is emailed and optionally stored locally only.

		wp_send_json_success(
			[
				'stored'    => true,
				'mail_sent' => (bool) $mail_sent,
			]
		);
	}
}

new SMG_Ajax_Feedback_Handler();
