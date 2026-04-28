<?php
/**
 * SEO Magic - Site Health Helpers (NUEVA VERSIÓN POR LOTES)
 *
 * @package SEO_Magic
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NUEVO: Helper para extraer CWV (Core Web Vitals) de los datos de PageSpeed.
 */
function smg_extract_cwv_from_pagespeed( $ps_data ) {
	$metrics = [
		'LCP'          => null,
		'INP'          => null,
		'FID_fallback' => null,
		'CLS'          => null,
	];

	if ( ! is_array( $ps_data ) || ! isset( $ps_data['raw_json']['loadingExperience']['metrics'] ) ) {
		// No hay datos 'FIELD' (mundo real) -> Fallback a 'LAB'
		if ( isset( $ps_data['raw_json']['lighthouseResult']['audits'] ) ) {
			$audits = $ps_data['raw_json']['lighthouseResult']['audits'];

			if ( isset( $audits['largest-contentful-paint']['numericValue'] ) ) {
				$metrics['LCP'] = $audits['largest-contentful-paint']['numericValue'];
			}
			if ( isset( $audits['interaction-to-next-paint']['numericValue'] ) ) {
				$metrics['INP'] = $audits['interaction-to-next-paint']['numericValue'];
			}
			if ( null === $metrics['INP'] && isset( $audits['max-potential-fid']['numericValue'] ) ) {
				$metrics['FID_fallback'] = $audits['max-potential-fid']['numericValue'];
			}
			if ( isset( $audits['cumulative-layout-shift']['numericValue'] ) ) {
				$metrics['CLS'] = $audits['cumulative-layout-shift']['numericValue'];
			}
		}
	} else {
		// Usar datos 'FIELD' (preferidos)
		$field_metrics = $ps_data['raw_json']['loadingExperience']['metrics'];

		if ( isset( $field_metrics['LARGEST_CONTENTFUL_PAINT_MS']['percentile'] ) ) {
			$metrics['LCP'] = $field_metrics['LARGEST_CONTENTFUL_PAINT_MS']['percentile'];
		}
		if ( isset( $field_metrics['INTERACTION_TO_NEXT_PAINT_MS']['percentile'] ) ) {
			$metrics['INP'] = $field_metrics['INTERACTION_TO_NEXT_PAINT_MS']['percentile'];
		}
		if ( null === $metrics['INP'] && isset( $field_metrics['FIRST_INPUT_DELAY_MS']['percentile'] ) ) {
			$metrics['FID_fallback'] = $field_metrics['FIRST_INPUT_DELAY_MS']['percentile'];
		}
		if ( isset( $field_metrics['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile'] ) ) {
			$metrics['CLS'] = $field_metrics['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile'] / 100.0;
		}
	}

	return $metrics;
}

/**
 * RECOLECTOR DE URLS
 */
function smg_sh_collect_urls() {
	$urls = [ home_url( '/' ) ];

	$post_types = function_exists( 'smg_get_active_post_types' ) ? smg_get_active_post_types() : [ 'post', 'page' ];
	if ( empty( $post_types ) ) {
		$post_types = [ 'post', 'page' ];
	}

	$meta_query_args = [];
	if ( function_exists( 'smg_get_noindex_meta_query' ) ) {
		$meta_query_args = smg_get_noindex_meta_query();
	}

	$query_args = [
		'post_type'      => $post_types,
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		'meta_query'     => $meta_query_args,
	];

	$post_ids_query = new WP_Query( $query_args );
	$post_ids       = $post_ids_query->posts;

	$integration = function_exists( 'smg_get_active_seo_integration' ) ? smg_get_active_seo_integration() : 'yoast';

	if ( function_exists( 'smg_is_post_noindex' ) ) {
		foreach ( $post_ids as $post_id ) {
			if ( ! smg_is_post_noindex( $post_id, $integration ) ) {
				$urls[] = get_permalink( $post_id );
			}
		}
	} else {
		foreach ( $post_ids as $post_id ) {
			$urls[] = get_permalink( $post_id );
		}
	}

	return array_unique( $urls );
}
/**
 * CACHÉ DE PAGESPEED
 */
function smg_pagespeed_cached( $url, $strategy = 'mobile', $ttl = DAY_IN_SECONDS * 2 ) {
	$key    = 'smg_ps_' . md5( $url . '|' . $strategy );
	$cached = get_transient( $key );
	if ( $cached ) {
		return $cached;
	}

	if ( function_exists( 'smg_get_pagespeed_insights' ) ) {
		$resp = smg_get_pagespeed_insights( $url, $strategy );

		if ( ! is_wp_error( $resp ) && ! isset( $resp['error'] ) ) {
			 if ( function_exists( 'smg_extract_cwv_from_pagespeed' ) ) {
				 $resp['core_web_vitals'] = smg_extract_cwv_from_pagespeed( $resp );
			 } else {
				 $resp['core_web_vitals'] = [];
			 }
			set_transient( $key, $resp, $ttl );
		}
		return $resp;
	}

	return [ 'error' => 'smg_get_pagespeed_insights function not available' ];
}

/**
 * PROCESADOR DE 1 URL
 */
function smg_sh_process_one( $url, array &$job, array &$delta ) {

	$post_id = url_to_postid( $url );

	if ( ! $post_id ) {
		return;
	}

	$title = get_the_title( $post_id );

	$internal_score = 0;
	if ( function_exists( 'smg_sh_get_internal_score' ) ) {
		$internal_score = smg_sh_get_internal_score( $post_id );
	}

	$job['results']['internal_score_sum'] = ( $job['results']['internal_score_sum'] ?? 0 ) + $internal_score;
	$job['results']['posts_processed']    = ( $job['results']['posts_processed'] ?? 0 ) + 1;

	$delta['prioritized_list_delta'][] = [
		'id'        => $post_id,
		'title'     => $title ?: ( 'Post ID: ' . $post_id ),
		'score'     => $internal_score,
		'post_type' => get_post_type( $post_id ),
	];
}

/**
 * CÁLCULO DE PUNTAJE INTERNO
 */
function smg_sh_get_internal_score( $post_id ) {
	global $wpdb;
	$integration = function_exists( 'smg_get_active_seo_integration' ) ? smg_get_active_seo_integration() : 'yoast';
	$post_score  = 0;

	// (1) Metadata Coverage (30)
	$meta_coverage = intval( get_post_meta( $post_id, '_smg_coverage_score', true ) ?: 0 );
	$post_score   += ( $meta_coverage / 100 ) * 30;

	// (2) SEO Plugin Score (25)
	$plugin_score_raw = null;
	if ( 'aioseo' === $integration ) {
		$table_name = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) ) === $table_name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$plugin_score_raw = $wpdb->get_var( $wpdb->prepare( "SELECT seo_score FROM $table_name WHERE post_id = %d", $post_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	} else {
		$score_meta_key = ( 'rankmath' === $integration ) ? 'rank_math_seo_score' : '_yoast_wpseo_linkdex';
		$meta_value     = get_post_meta( $post_id, $score_meta_key, true );
		if ( '' !== $meta_value ) {
			$plugin_score_raw = $meta_value;
		}
	}
	$plugin_score_num = ( null !== $plugin_score_raw && '' !== $plugin_score_raw ) ? intval( $plugin_score_raw ) : 0;
	$post_score      += ( $plugin_score_num / 100 ) * 25;

	// (3) Content Length (15)
	$word_count = intval( get_post_meta( $post_id, '_smg_word_count', true ) ?: 0 );
	if ( $word_count > 1000 ) {
		$post_score += 15; } elseif ( $word_count > 600 ) {
		$post_score += 10; } elseif ( $word_count >= 300 ) {
			$post_score += 5;  }

		// (4) Internal Links (10)
		$internal_links = intval( get_post_meta( $post_id, '_smg_internal_link_count', true ) ?: 0 );
		if ( $internal_links > 0 ) {
			$post_score += 10; }

		// (5) External Links (10)
		$external_links = intval( get_post_meta( $post_id, '_smg_external_link_count', true ) ?: 0 );
		if ( $external_links > 0 ) {
			$post_score += 10; }

		// (6) Featured Image Alt Text (10)
		$thumb_id = get_post_thumbnail_id( $post_id );
		$has_alt  = false;
		if ( $thumb_id ) {
			$alt_text = get_post_meta( $thumb_id, '_wp_attachment_image_alt', true );
			if ( ! empty( trim( $alt_text ) ) ) {
				$has_alt = true;
			}
		}
		if ( $has_alt ) {
			$post_score += 10; }

		return round( $post_score );
}


/**
 * NUEVA: Función de WP Health Check (para ser llamada por 'start')
 */
function smg_health_run_wp_health_check() {

	if ( ! class_exists( 'WP_Site_Health' ) ) {
		$wp_health_file = ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		if ( file_exists( $wp_health_file ) ) {
			require_once $wp_health_file;
		}
	}

	$wp_health_results = [
		'status_label'       => __( 'Unknown', 'seo-magico' ),
		'critical_issues'    => 0,
		'recommended_issues' => 0,
	];

	try {
		if ( class_exists( 'WP_Site_Health' ) ) {
			$health = null;
			if ( method_exists( 'WP_Site_Health', 'get_instance' ) ) {
				$health = WP_Site_Health::get_instance();
			} else {
				$health = new WP_Site_Health();
			}

			if ( $health && method_exists( $health, 'get_test_rest_availability' ) ) {
				 $health->get_test_rest_availability();
			}
			 if ( $health && method_exists( $health, 'get_test_loopback_requests' ) ) {
				 $health->get_test_loopback_requests();
			}

			$issue_counts = null;
			if ( $health && method_exists( $health, 'get_issue_counts' ) ) {
				$issue_counts = $health->get_issue_counts();
			} elseif ( $health && method_exists( $health, 'get_issues_count' ) ) {
				$issue_counts = $health->get_issues_count();
			}

			$critical    = 0;
			$recommended = 0;
			if ( is_object( $issue_counts ) ) {
				$critical    = isset( $issue_counts->critical ) ? intval( $issue_counts->critical ) : 0;
				$recommended = isset( $issue_counts->recommended ) ? intval( $issue_counts->recommended ) : 0;
			} elseif ( is_array( $issue_counts ) ) {
				$critical    = isset( $issue_counts['critical'] ) ? intval( $issue_counts['critical'] ) : 0;
				$recommended = isset( $issue_counts['recommended'] ) ? intval( $issue_counts['recommended'] ) : 0;
			}

			$wp_health_results['critical_issues']    = $critical;
			$wp_health_results['recommended_issues'] = $recommended;

			if ( $critical > 0 ) {
				$wp_health_results['status_label'] = __( 'Needs attention', 'seo-magico' );
			} elseif ( $recommended > 0 ) {
				$wp_health_results['status_label'] = __( 'Improvements recommended', 'seo-magico' );
			} else {
				$wp_health_results['status_label'] = __( 'Good', 'seo-magico' );
			}
		} else {
			$wp_health_results['status_label'] = __( 'WP_Site_Health class not found', 'seo-magico' );
		}
	} catch ( Throwable $e ) {
		$wp_health_results['status_label'] = __( 'Error while reading Site Health', 'seo-magico' );
	}

	return $wp_health_results;
}
/**
 * NUEVA: Función de Tech SEO (para ser llamada por 'start')
 */
function smg_health_get_tech_seo() {
	$tech_seo = [
		'robots_txt_exists'   => null,
		'is_indexable'        => null,
		'php_version'         => null,
		'is_ssl'              => null,
		'object_cache_status' => null,
		'php_memory_limit'    => null,
	];

	// --- robots.txt: HEAD -> GET -> fallback virtual ---
	try {
		$robots_url = home_url( 'robots.txt' );
		$args       = [
			'timeout'     => 10,
			'redirection' => 10,
			'headers'     => [ 'User-Agent' => 'SMG-SiteHealth/1.0' ],
		];

		// 1) HEAD (rápido)
		$resp = wp_remote_head( $robots_url, $args );
		$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );

		// 2) GET si el HEAD no fue concluyente
		if ( ! $code || ( 200 !== $code && 404 !== $code ) ) {
			$resp = wp_remote_get( $robots_url, $args );
			$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
		}

		if ( 200 === $code ) {
			$tech_seo['robots_txt_exists'] = true;
		} elseif ( 404 === $code ) {
			// 3) Fallback: robots virtual de WP (cuando no hay archivo físico)
			$virtual = '';
			if ( function_exists( 'apply_filters' ) ) {
				// desde WP 6.7 existe el filtro 'robots_txt'. Si no, queda string vacío.
				$virtual = apply_filters( 'robots_txt', '', false );
			}
			$tech_seo['robots_txt_exists'] = ( is_string( $virtual ) && strlen( trim( $virtual ) ) > 0 );
		} else {
			$tech_seo['robots_txt_exists'] = null; // N/A real (bloqueo/red)
		}
	} catch ( Throwable $e ) {
		$tech_seo['robots_txt_exists'] = null;
	}

	// --- Otras métricas rápidas ---
	$tech_seo['is_indexable']     = ( '1' === get_option( 'blog_public' ) );
	$tech_seo['php_version']      = phpversion();
	$tech_seo['is_ssl']           = function_exists( 'is_ssl' ) ? is_ssl() : null;
	$tech_seo['php_memory_limit'] = ini_get( 'memory_limit' );

	// --- Object Cache: detección robusta ---
	try {
		$oc = null;

		if ( function_exists( 'wp_object_cache_is_persistent' ) ) {
			// WP 6.1+: true si hay cache persistente (Redis/Memcached/etc.)
			$oc = wp_object_cache_is_persistent();
		}

		if ( null === $oc && function_exists( 'wp_using_ext_object_cache' ) ) {
			// True si hay drop-in object-cache.php o backend externo
			$oc = wp_using_ext_object_cache();
		}

		if ( null === $oc ) {
			// Drop-in explícito (muchos hostings lo usan)
			$oc = file_exists( WP_CONTENT_DIR . '/object-cache.php' );
		}

		// Si nada aplicó, sin datos → null; si detectamos algo, queda bool
		$tech_seo['object_cache_status'] = $oc;
	} catch ( Throwable $e ) {
		$tech_seo['object_cache_status'] = null;
	}

	return $tech_seo;
}
