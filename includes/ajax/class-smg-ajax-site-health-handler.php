<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'SMG_Site_Health_Ajax' ) ) {

	class SMG_Site_Health_Ajax {

		public function __construct() {
			// Reemplazamos la acción vieja por las nuevas
			add_action( 'wp_ajax_smg_sh_start', [ $this, 'start' ] );
			add_action( 'wp_ajax_smg_sh_next_batch', [ $this, 'next_batch' ] );

			// Apuntamos la acción vieja al nuevo 'start'
			add_action( 'wp_ajax_smg_run_site_health_analysis', [ $this, 'start' ] );
		}

		/**
		 * AJAX Handler: Inicia el Job (smg_sh_start)
		 */
		public function start() {
			check_ajax_referer( 'smg_main_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
			}
			if ( function_exists( 'smg_is_pro_version_active' ) && ! smg_is_pro_version_active() ) {
				wp_send_json_error( [ 'message' => __( 'PRO version required to run Site Health Audit.', 'seo-magico' ) ] );
			}

			$job_id = wp_generate_uuid4();
			$urls   = function_exists( 'smg_sh_collect_urls' ) ? smg_sh_collect_urls() : [ home_url( '/' ) ];

			// 1. Ejecutar PageSpeed para la Home (LENTO)
			$homepage_url = home_url( '/' );
			$ps_mobile    = null;
			if ( function_exists( 'smg_pagespeed_cached' ) ) {
				$ps_mobile = smg_pagespeed_cached( $homepage_url, 'mobile' );
			}

			// 2. Ejecutar WP Health Check (RÁPIDO)
			$wp_health_data = null;
			if ( function_exists( 'smg_health_run_wp_health_check' ) ) {
				$wp_health_data = smg_health_run_wp_health_check();
			}

			// 3. Ejecutar Tech SEO Check (RÁPIDO)
			$tech_seo_data = null;
			if ( function_exists( 'smg_health_get_tech_seo' ) ) {
				$tech_seo_data = smg_health_get_tech_seo();
			}

			$job = [
				'id'       => $job_id,
				'created'  => time(),
				'status'   => 'running',
				'cursor'   => 0,
				'urls'     => $urls,
				'ps_count' => $ps_mobile ? 1 : 0,
				'caps'     => [
					'max_pagespeed' => (int) get_option( 'smg_sh_max_psi_per_run', 50 ),
				],
				'results'  => [
					'prioritized_list'      => [],
					'internal_score_sum'    => 0,
					'posts_processed'       => 0,
					'pagespeed_mobile'      => $ps_mobile,
					'internal_data_summary' => [
						'technical_seo'  => $tech_seo_data,
						'wp_site_health' => $wp_health_data,
					],
				],
			];

			set_transient( 'smg_sh_job_' . $job_id, $job, HOUR_IN_SECONDS );

			if ( function_exists( 'smg_get_seo_quality_analysis' ) ) {
				$seo_scores = smg_get_seo_quality_analysis( true );
				update_option( 'smg_last_seo_quality_analysis', $seo_scores );
			}

			wp_send_json_success( [
				'job_id'       => $job_id,
				'initial_data' => $job['results'],
				'progress'     => [
					'processed' => 0,
					'total'     => count( $urls ),
				],
			] );
		}

		/**
		 * AJAX Handler: Procesa el siguiente lote (smg_sh_next_batch)
		 */
		public function next_batch() {
			check_ajax_referer( 'smg_main_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'seo-magico' ) ] );
			}

			$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
			$job    = get_transient( 'smg_sh_job_' . $job_id );

			if ( ! $job || 'running' !== $job['status'] ) {
				wp_send_json_error( [ 'message' => __( 'Invalid or finished job.', 'seo-magico' ) ] );
			}

			// --- LÓGICA DE LOTE POR CONTEO ---
			$batch_size               = 20;
			$processed_count_in_batch = 0;

			$delta = [
				'prioritized_list_delta' => [],
			];

			$total_urls = count( $job['urls'] );
			$window     = array_slice( $job['urls'], $job['cursor'], $batch_size );

			foreach ( $window as $url ) {
				if ( function_exists( 'smg_sh_process_one' ) ) {
					smg_sh_process_one( $url, $job, $delta );
				}
				$processed_count_in_batch++;
			}

			$job['cursor'] += $processed_count_in_batch;
			if ( $job['cursor'] >= $total_urls ) {
				$job['status'] = 'done';
			}

			set_transient( 'smg_sh_job_' . $job_id, $job, HOUR_IN_SECONDS );

			// --- Calcular promedios parciales ---
			$avg_internal_score = 0;
			if ( $job['results']['posts_processed'] > 0 ) {
				$avg_internal_score = round( $job['results']['internal_score_sum'] / $job['results']['posts_processed'] );
			}

			$overall_score        = 0;
			$ps_mobile_perf_score = 0;

			if ( isset( $job['results']['pagespeed_mobile']['scores']['PERFORMANCE'] ) && is_numeric( $job['results']['pagespeed_mobile']['scores']['PERFORMANCE'] ) ) {
				 $ps_mobile_perf_score = $job['results']['pagespeed_mobile']['scores']['PERFORMANCE'];
			}

			if ( $avg_internal_score > 0 ) {
				 if ( $ps_mobile_perf_score > 0 ) {
					 $overall_score = round( ( $avg_internal_score * 0.7 ) + ( $ps_mobile_perf_score * 0.3 ) );
				 } else {
					 $overall_score = $avg_internal_score; // Fallback
				 }
			}

			if ( 'done' === $job['status'] ) {
				update_option( 'smg_last_overall_site_score', $overall_score );
			}

			wp_send_json_success( [
				'status'   => $job['status'],
				'progress' => [
					'processed' => $job['cursor'],
					'total'     => $total_urls,
				],
				'partial'  => [
					'overall_site_score'     => $overall_score > 0 ? $overall_score : null,
					'average_internal_score' => $avg_internal_score > 0 ? $avg_internal_score : null,
					'prioritized_list_delta' => $delta['prioritized_list_delta'],
				],
			] );
		}

	} // Fin de la clase

}


// Inicializar
add_action( 'init', static function () {
	if ( is_admin() ) {
		new SMG_Site_Health_Ajax();
	}
} );