<?php
/**
 * SEO Magic core module: Archive Context.
 *
 * Archive language, fallback templates, context checks and regeneration comparison helpers.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function smg_get_archive_language_code() {
	return smg_get_default_generation_language_code();
}

function smg_get_archive_language_name( $language = '' ) {
	$language = sanitize_key( (string) $language );
	$names    = function_exists( 'smg_get_supported_generation_languages' ) ? smg_get_supported_generation_languages() : [ 'en' => 'English' ];

	return $names[ $language ] ?? 'English';
}

function smg_get_contextual_archive_fallback_template( $language = 'en' ) {
	$language  = sanitize_key( (string) $language );
	$safe_templates = [
		'es'    => 'Explora contenido relacionado con %1$s en %2$s. Consulta informacion relevante y actualizada desde una sola seccion.',
		'en'    => 'Explore content related to %1$s on %2$s. Find relevant information and updates from one dedicated archive.',
		'pt'    => 'Explore conteudo relacionado a %1$s em %2$s. Encontre informacoes relevantes e atualizadas em uma secao dedicada.',
		'pt-br' => 'Explore conteudo relacionado a %1$s em %2$s. Encontre informacoes relevantes e atualizadas em uma secao dedicada.',
		'pt-pt' => 'Explore conteudo relacionado com %1$s em %2$s. Encontre informacao relevante e atualizada numa secao dedicada.',
		'fr'    => 'Explorez les contenus lies a %1$s sur %2$s. Retrouvez des informations pertinentes dans une archive dediee.',
		'de'    => 'Entdecken Sie Inhalte zu %1$s auf %2$s. Finden Sie relevante Informationen in einem eigenen Archiv.',
		'it'    => 'Esplora contenuti relativi a %1$s su %2$s. Trova informazioni pertinenti in un archivio dedicato.',
	];

	if ( isset( $safe_templates[ $language ] ) ) {
		return $safe_templates[ $language ];
	}

	$templates = [
		'es' => 'Explora contenido sobre %1$s en %2$s. Encuentra recursos, publicaciones y novedades organizadas para consultar fácilmente.',
		'en' => 'Explore content about %1$s on %2$s. Find organized resources, posts and updates for this topic in one place.',
		'fr' => 'Explorez les contenus sur %1$s sur %2$s. Retrouvez des ressources, articles et nouveautés organisés clairement.',
		'de' => 'Entdecken Sie Inhalte zu %1$s auf %2$s. Finden Sie übersichtlich organisierte Beiträge, Ressourcen und Neuigkeiten.',
		'hr' => 'Istražite sadržaj o %1$s na %2$s. Pronađite organizirane objave, resurse i novosti na jednom mjestu.',
		'it' => 'Esplora i contenuti su %1$s in %2$s. Trova risorse, articoli e aggiornamenti organizzati in modo chiaro.',
		'pt' => 'Explore conteúdos sobre %1$s em %2$s. Encontre recursos, publicações e novidades organizadas em um só lugar.',
		'pt-br' => 'Explore conteúdos sobre %1$s em %2$s. Encontre recursos, publicações e novidades organizadas em um só lugar.',
		'pt-pt' => 'Explore conteúdos sobre %1$s em %2$s. Encontre recursos, publicações e novidades organizadas num só lugar.',
		'zh' => '在 %2$s 探索有关 %1$s 的内容。查找清晰整理的资源、文章和最新信息。',
		'zh-cn' => '在 %2$s 探索有关 %1$s 的内容。查找清晰整理的资源、文章和最新信息。',
		'zh-tw' => '在 %2$s 探索有關 %1$s 的內容。查找清楚整理的資源、文章和最新資訊。',
		'ja' => '%2$s で %1$s に関するコンテンツを探せます。整理された記事、リソース、最新情報を確認できます。',
		'ru' => 'Изучайте материалы о %1$s на %2$s. Находите удобно организованные публикации, ресурсы и обновления.',
		'hi' => '%2$s पर %1$s से जुड़ी सामग्री देखें। व्यवस्थित लेख, संसाधन और अपडेट एक ही जगह पाएं।',
		'ar' => 'استكشف محتوى حول %1$s على %2$s. اعثر على موارد ومنشورات وتحديثات منظمة بوضوح.',
	];

	return $templates[ $language ] ?? '%1$s - %2$s';
}

function smg_get_contextual_author_fallback_template( $language = 'en' ) {
	$language  = sanitize_key( (string) $language );
	$safe_templates = [
		'es'    => 'Consulta el archivo de %1$s en %2$s. Encuentra contenido publicado y referencias asociadas a este autor.',
		'en'    => 'View the author archive for %1$s on %2$s. Find published content and related references from this author.',
		'pt'    => 'Consulte o arquivo de %1$s em %2$s. Encontre conteudo publicado e referencias associadas a este autor.',
		'pt-br' => 'Consulte o arquivo de %1$s em %2$s. Encontre conteudo publicado e referencias associadas a este autor.',
		'pt-pt' => 'Consulte o arquivo de %1$s em %2$s. Encontre conteudo publicado e referencias associadas a este autor.',
		'fr'    => 'Consultez les archives de %1$s sur %2$s. Retrouvez les contenus publies et references de cet auteur.',
		'de'    => 'Lesen Sie das Autorenarchiv von %1$s auf %2$s. Finden Sie veroeffentlichte Inhalte und zugehoerige Hinweise.',
		'it'    => 'Consulta l archivio autore di %1$s su %2$s. Trova contenuti pubblicati e riferimenti collegati.',
	];

	if ( isset( $safe_templates[ $language ] ) ) {
		return $safe_templates[ $language ];
	}

	$templates = [
		'es' => 'Lee publicaciones de %1$s en %2$s. Encuentra artículos, recursos y novedades organizadas por autor.',
		'en' => 'Read posts by %1$s on %2$s. Find articles, resources and updates organized by author.',
		'fr' => 'Lisez les publications de %1$s sur %2$s. Retrouvez des articles, ressources et nouveautés par auteur.',
		'de' => 'Lesen Sie Beiträge von %1$s auf %2$s. Finden Sie Artikel, Ressourcen und Neuigkeiten nach Autor.',
		'hr' => 'Čitajte objave autora %1$s na %2$s. Pronađite članke, resurse i novosti organizirane prema autoru.',
		'it' => 'Leggi i contenuti di %1$s su %2$s. Trova articoli, risorse e aggiornamenti organizzati per autore.',
		'pt' => 'Leia publicações de %1$s em %2$s. Encontre artigos, recursos e novidades organizados por autor.',
		'pt-br' => 'Leia publicações de %1$s em %2$s. Encontre artigos, recursos e novidades organizados por autor.',
		'pt-pt' => 'Leia publicações de %1$s em %2$s. Encontre artigos, recursos e novidades organizados por autor.',
		'zh' => '阅读 %1$s 在 %2$s 发布的内容。查找按作者整理的文章、资源和最新信息。',
		'zh-cn' => '阅读 %1$s 在 %2$s 发布的内容。查找按作者整理的文章、资源和最新信息。',
		'zh-tw' => '閱讀 %1$s 在 %2$s 發布的內容。查找按作者整理的文章、資源和最新資訊。',
		'ja' => '%2$s の %1$s による投稿を読めます。著者別の記事、リソース、最新情報を確認できます。',
		'ru' => 'Читайте публикации автора %1$s на %2$s. Находите статьи, ресурсы и обновления по автору.',
		'hi' => '%2$s पर %1$s की पोस्ट पढ़ें। लेखक के अनुसार व्यवस्थित लेख, संसाधन और अपडेट पाएं।',
		'ar' => 'اقرأ منشورات %1$s على %2$s. اعثر على مقالات وموارد وتحديثات منظمة حسب الكاتب.',
	];

	return $templates[ $language ] ?? '%1$s - %2$s';
}

function smg_get_sample_titles_for_term( $term, $limit = 8 ) {
	if ( ! $term instanceof WP_Term ) {
		return [];
	}

	$limit      = max( 1, min( 12, (int) $limit ) );
	$post_types = get_post_types( [ 'public' => true ], 'names' );
	$post_types = array_values( array_diff( $post_types, [ 'attachment' ] ) );

	if ( empty( $post_types ) ) {
		$post_types = [ 'post' ];
	}

	$posts = get_posts( [
		'post_type'              => $post_types,
		'post_status'            => 'publish',
		'posts_per_page'         => $limit,
		'orderby'                => 'date',
		'order'                  => 'DESC',
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
		'tax_query'              => [
			[
				'taxonomy' => $term->taxonomy,
				'field'    => 'term_id',
				'terms'    => [ (int) $term->term_id ],
			],
		],
	] );

	$titles = [];
	foreach ( $posts as $post ) {
		$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
		if ( '' !== $title ) {
			$titles[] = $title;
		}
	}

	return array_values( array_unique( $titles ) );
}


function smg_get_term_archive_context_status( $term, $sample_titles = null ) {
	if ( ! $term instanceof WP_Term ) {
		return [
			'has_context' => false,
			'message'     => __( 'SEO Magic could not read this taxonomy term.', 'seo-magico' ),
		];
	}

	$term_description = smg_sanitize_meta_description( term_description( $term->term_id, $term->taxonomy ), 260 );
	if ( null === $sample_titles ) {
		$sample_titles = smg_get_sample_titles_for_term( $term, 8 );
	}

	$has_description = '' !== trim( (string) $term_description );
	$has_items       = is_array( $sample_titles ) && ! empty( $sample_titles );

	if ( $has_description || $has_items ) {
		return [
			'has_context'      => true,
			'context_level'    => 'full',
			'term_description' => $term_description,
			'sample_titles'    => $sample_titles,
			'message'          => '',
		];
	}

	$term_name = trim( wp_strip_all_tags( (string) $term->name ) );
	if ( '' !== $term_name ) {
		return [
			'has_context'      => true,
			'context_level'    => 'term_name_only',
			'term_description' => '',
			'sample_titles'    => [],
			'message'          => __( 'SEO Magic will generate cautious metadata from the archive name and site context only.', 'seo-magico' ),
		];
	}

	return [
		'has_context'      => false,
		'term_description' => $term_description,
		'sample_titles'    => [],
		'message'          => sprintf(
			/* translators: %s: Archive term name. */
			__( 'SEO Magic needs more content before generating metadata for "%s". Add a term description or assign published content to this archive, then try again. No Gemini request was sent.', 'seo-magico' ),
			$term->name
		),
	];
}

function smg_get_author_archive_context_status( $author_id, $sample_titles = null ) {
	$author_id = (int) $author_id;
	$author    = get_user_by( 'id', $author_id );

	if ( ! $author ) {
		return [
			'has_context' => false,
			'message'     => __( 'SEO Magic could not read this author archive.', 'seo-magico' ),
		];
	}

	$bio = smg_sanitize_meta_description( get_the_author_meta( 'description', $author_id ), 260 );
	if ( null === $sample_titles ) {
		$sample_titles = smg_get_sample_titles_for_author( $author_id, 8 );
	}

	$has_bio   = '' !== trim( (string) $bio );
	$has_posts = is_array( $sample_titles ) && ! empty( $sample_titles );

	if ( $has_bio || $has_posts ) {
		return [
			'has_context'   => true,
			'context_level' => 'full',
			'author_bio'    => $bio,
			'sample_titles' => $sample_titles,
			'message'       => '',
		];
	}

	$author_name = get_the_author_meta( 'display_name', $author_id );
	if ( '' !== trim( (string) $author_name ) ) {
		return [
			'has_context'   => true,
			'context_level' => 'author_name_only',
			'author_bio'    => '',
			'sample_titles' => [],
			'message'       => __( 'SEO Magic will generate cautious metadata from the author name and site context only.', 'seo-magico' ),
		];
	}

	return [
		'has_context'   => false,
		'author_bio'    => $bio,
		'sample_titles' => [],
		'message'       => sprintf(
			/* translators: %s: Author display name. */
			__( 'SEO Magic needs more content before generating metadata for author archive "%s". Add an author bio or publish content for this author, then try again. No Gemini request was sent.', 'seo-magico' ),
			$author_name
		),
	];
}

function smg_get_sample_titles_for_author( $author_id, $limit = 8 ) {
	$author_id = (int) $author_id;
	if ( $author_id <= 0 ) {
		return [];
	}

	$limit      = max( 1, min( 12, (int) $limit ) );
	$post_types = get_post_types( [ 'public' => true ], 'names' );
	$post_types = array_values( array_diff( $post_types, [ 'attachment' ] ) );

	if ( empty( $post_types ) ) {
		$post_types = [ 'post' ];
	}

	$posts = get_posts( [
		'author'                 => $author_id,
		'post_type'              => $post_types,
		'post_status'            => 'publish',
		'posts_per_page'         => $limit,
		'orderby'                => 'date',
		'order'                  => 'DESC',
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	] );

	$titles = [];
	foreach ( $posts as $post ) {
		$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
		if ( '' !== $title ) {
			$titles[] = $title;
		}
	}

	return array_values( array_unique( $titles ) );
}

if ( ! function_exists( 'smg_sanitize_current_metadata_values' ) ) {
	function smg_sanitize_current_metadata_values( $values, $allowed_fields ) {
		$values         = is_array( $values ) ? $values : [];
		$allowed_fields = is_array( $allowed_fields ) ? $allowed_fields : [];
		$clean          = [];

		foreach ( $allowed_fields as $field ) {
			$field = sanitize_key( (string) $field );
			if ( '' === $field ) {
				continue;
			}
			$value = $values[ $field ] ?? '';
			if ( is_array( $value ) || is_object( $value ) ) {
				$value = '';
			}
			$clean[ $field ] = trim( sanitize_textarea_field( wp_unslash( (string) $value ) ) );
		}

		return $clean;
	}
}

if ( ! function_exists( 'smg_normalize_metadata_for_compare' ) ) {
	function smg_normalize_metadata_for_compare( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, get_bloginfo( 'charset' ) ?: 'UTF-8' );
		$value = preg_replace( '/\s+/u', ' ', $value );
		$value = trim( mb_strtolower( (string) $value ) );
		return $value;
	}
}

if ( ! function_exists( 'smg_metadata_values_are_same' ) ) {
	function smg_metadata_values_are_same( $new_values, $current_values, $fields ) {
		$new_values     = is_array( $new_values ) ? $new_values : [];
		$current_values = is_array( $current_values ) ? $current_values : [];
		$fields         = is_array( $fields ) ? $fields : [];

		if ( empty( $fields ) ) {
			return false;
		}

		foreach ( $fields as $field ) {
			$field = sanitize_key( (string) $field );
			if ( smg_normalize_metadata_for_compare( $new_values[ $field ] ?? '' ) !== smg_normalize_metadata_for_compare( $current_values[ $field ] ?? '' ) ) {
				return false;
			}
		}

		return true;
	}
}

if ( ! function_exists( 'smg_build_regeneration_instruction' ) ) {
	function smg_build_regeneration_instruction( $current_values, $fields ) {
		$current_values = smg_sanitize_current_metadata_values( $current_values, $fields );
		$lines          = [
			'Regeneration request: create a fresh alternative for the metadata fields.',
			'Do not repeat the existing metadata literally. Keep the same factual meaning and language, but vary phrasing, structure, and wording naturally.',
			'Existing metadata to avoid repeating:',
		];

		foreach ( $fields as $field ) {
			$field = sanitize_key( (string) $field );
			if ( '' !== ( $current_values[ $field ] ?? '' ) ) {
				$lines[] = '- ' . $field . ': ' . $current_values[ $field ];
			}
		}

		return implode( "\n", $lines );
	}
}

