<?php
/**
 * Loads the modular SEO Magic core.
 *
 * Core functionality is grouped by responsibility under includes/core/ so
 * schema, integrations, metadata, statistics and security can evolve without
 * returning to a single monolithic file.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smg_core_modules = [
	'security-secrets.php',
	'ajax-capabilities.php',
	'admin-ui.php',
	'license.php',
	'content-settings.php',
	'languages.php',
	'archive-context.php',
	'archive-generation.php',
	'archive-stats.php',
	'seo-integrations.php',
	'image-ai.php',
	'dashboard-stats.php',
	'metadata.php',
	'native-metadata-output.php',
	'schema-integrations.php',
	'content-analysis.php',
	'schema-output.php',
	'social-meta-tags.php',
	'schema-person.php',
	'media-autopilot.php',
	'stopwords.php',
	'noindex.php',
];

foreach ( $smg_core_modules as $smg_core_module ) {
	require_once __DIR__ . '/core/' . $smg_core_module;
}

unset( $smg_core_module, $smg_core_modules );
