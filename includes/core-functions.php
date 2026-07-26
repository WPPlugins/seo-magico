<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}


if ( ! defined( 'SMG_STATUS_OPTION_NAME' ) ) {
	define( 'SMG_STATUS_OPTION_NAME', 'smg_core_data_hash' );
}

if ( ! defined( 'SMG_VALID_HASH' ) ) {
	define( 'SMG_VALID_HASH', 'e2a9f2a6b5c29f3' );
}

if ( ! defined( 'SMG_PRO_LICENSE_STATE_OPTION' ) ) {
	define( 'SMG_PRO_LICENSE_STATE_OPTION', 'smg_pro_license_state' );
}

if ( ! function_exists( 'smg_get_tutorial_video_url' ) ) {
	function smg_get_tutorial_video_url( $topic ) {
		$videos = [
			'gemini_api' => 'https://www.youtube.com/watch?v=4282c41Ute8',
			'media'      => 'https://www.youtube.com/watch?v=m6z2lMA-v48',
			'metadata'   => 'https://www.youtube.com/watch?v=eA5WpSup0pY',
		];

		$topic = sanitize_key( (string) $topic );

		return $videos[ $topic ] ?? '';
	}
}

if ( ! function_exists( 'smg_maybe_get_spanish_admin_text' ) ) {
	function smg_maybe_get_spanish_admin_text( $translation, $text, $domain ) {
		if ( 'seo-magico' !== $domain || ! is_admin() ) {
			return $translation;
		}

		$user_locale = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
		$site_locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$is_spanish  = 0 === strpos( (string) $user_locale, 'es' ) || 0 === strpos( (string) $site_locale, 'es' );

		if ( ! $is_spanish ) {
			return $translation;
		}

		$map = [
			'Settings' => 'Ajustes',
			'Settings saved.' => 'Ajustes guardados.',
			'Privacy note:' => 'Nota de privacidad:',
			'AI requests send selected content/context to Gemini through SEO Magic proxy Workers. Secrets are not printed on the frontend or included in normal settings exports. Review AI output before publishing.' => 'Las solicitudes de IA envían el contenido/contexto seleccionado a Gemini mediante los Workers proxy de SEO Magic. Las claves y tokens no se imprimen en el frontend ni se incluyen en las exportaciones normales. Revisá la salida de IA antes de publicar.',

			'Google Gemini API Key' => 'Clave API de Google Gemini',
			'Main Site Topic' => 'Tema principal del sitio',
			'Default AI Model' => 'Modelo de IA predeterminado',
			'Models by Action' => 'Modelos por acción',
			'Generation Language' => 'Idioma de generación',
			'Choose the default language for AI generations.' => 'Elegí el idioma predeterminado para las generaciones con IA.',
			'SEO Plugin Integration' => 'Integración con plugin SEO',
			'Choose the SEO plugin where the data will be saved. Only active plugins are selectable.' => 'Elegí el plugin SEO donde se guardarán los datos. Sólo se pueden seleccionar plugins activos.',
			'No compatible SEO plugin detected (Yoast, Rank Math, or AIOSEO).' => 'No se detectó un plugin SEO compatible (Yoast, Rank Math o AIOSEO).',
			'Please install and activate a compatible plugin for SEO Magic to save the generated metadata.' => 'Instalá y activá un plugin compatible para que SEO Magic pueda guardar la metadata generada.',
			'No plugin detected' => 'No se detectó ningún plugin',
			'We have detected and auto-selected the active SEO plugin.' => 'Detectamos y seleccionamos automáticamente el plugin SEO activo.',
			'(Inactive)' => '(Inactivo)',
			'Warning: More than one active SEO plugin detected. It is recommended to use only one to avoid conflicts.' => 'Advertencia: se detectó más de un plugin SEO activo. Se recomienda usar sólo uno para evitar conflictos.',

			'Scan Content Types' => 'Escanear tipos de contenido',
			'Select the content types you want the plugin to manage.' => 'Seleccioná los tipos de contenido que querés que gestione el plugin.',
			'Scan Taxonomies and Archives' => 'Escanear taxonomías y archivos',
			'Categories' => 'Categorías',
			'Tags' => 'Etiquetas',
			'Other public taxonomies' => 'Otras taxonomías públicas',
			'Public custom taxonomies' => 'Taxonomías públicas personalizadas',
			'Authors' => 'Autores',
			'Select the taxonomy and author archive pages you want SEO Magic to manage separately from content types. Product categories follow Categories, product tags follow Tags, and Other public taxonomies excludes category/tag-like archives.' => 'Seleccioná las taxonomías y archivos de autor que querés que SEO Magic gestione por separado. Las categorías de producto siguen Categorías, las etiquetas de producto siguen Etiquetas, y Otras taxonomías públicas excluye archivos similares a categorías o etiquetas.',
			'Data Cleanup' => 'Limpieza de datos',
			'Delete all plugin data upon deactivation.' => 'Eliminar todos los datos del plugin al desactivarlo.',
			'Warning: This action is irreversible and will remove all settings, logs, and scores.' => 'Advertencia: esta acción es irreversible y eliminará todos los ajustes, registros y puntuaciones.',

			'Google API Settings' => 'Ajustes de API de Google',
			'Centralize Google API keys for advanced features like high-authority external linking.' => 'Centralizá las claves API de Google para funciones avanzadas como enlaces externos de alta autoridad.',
			'Google Search API Key' => 'Clave API de Google Search',
			'Enter your Google API Key' => 'Ingresá tu clave API de Google',
			'Required for Auto-Linking, Backlink Audit (Safe Browsing), and Site Health Audit (PageSpeed). Get one from the <a href="%s" target="_blank">Google Cloud Console</a> and ensure you have enabled the <strong>Custom Search JSON API</strong>, <strong>Safe Browsing API</strong>, and <strong>PageSpeed Insights API</strong> for the same Google project.' => 'Requerida para Auto-Linking, Backlink Audit (Safe Browsing) y Site Health Audit (PageSpeed). Obtené una en <a href="%s" target="_blank">Google Cloud Console</a> y asegurate de habilitar <strong>Custom Search JSON API</strong>, <strong>Safe Browsing API</strong> y <strong>PageSpeed Insights API</strong> en el mismo proyecto de Google.',
			'Programmable Search Engine ID' => 'ID de Programmable Search Engine',
			'Enter your Programmable Search Engine ID' => 'Ingresá el ID de Programmable Search Engine',
			'Required for the Auto-Linking Assistant to find external links. Create one at <a href="%s" target="_blank">Programmable Search Engine</a> and make sure it is used with the same Google project where Custom Search JSON API is enabled.' => 'Requerido para que el asistente de Auto-Linking encuentre enlaces externos. Crealo en <a href="%s" target="_blank">Programmable Search Engine</a> y asegurate de usar el mismo proyecto de Google donde está habilitada Custom Search JSON API.',
			'Google OAuth Client ID' => 'ID de cliente OAuth de Google',
			'Enter your OAuth Client ID' => 'Ingresá tu ID de cliente OAuth',
			'Required for the Backlink Audit tool. Create credentials in the <a href="%s" target="_blank">Google Cloud Console</a> and ensure you have enabled the <strong>Google Search Console API</strong>.' => 'Requerido para la herramienta Backlink Audit. Creá las credenciales en <a href="%s" target="_blank">Google Cloud Console</a> y asegurate de habilitar <strong>Google Search Console API</strong>.',
			'You MUST add the following URL as an "Authorized redirect URI" in your Google Cloud credentials:' => 'Debés agregar la siguiente URL como "Authorized redirect URI" en tus credenciales de Google Cloud:',
			'Google OAuth Client Secret' => 'Secreto de cliente OAuth de Google',
			'Enter your OAuth Client Secret' => 'Ingresá tu secreto de cliente OAuth',
			'The Client Secret for your OAuth 2.0 credentials.' => 'El secreto de cliente de tus credenciales OAuth 2.0.',
			'(More information)' => '(Más información)',
			'More information about this feature.' => 'Más información sobre esta función.',
			'See SEO Magic Pro' => 'Ver SEO Magic Pro',

			'Autopilot' => 'Autopilot',
			'Autopilot (Automatic Generation)' => 'Autopilot (generación automática)',
			'Autopilot Icon' => 'Icono de Autopilot',
			'Configure Autopilot' => 'Configurar Autopilot',
			'Autopilot has not been configured yet. Enable it in the settings to start optimizing content automatically.' => 'Autopilot todavía no está configurado. Activá la función en los ajustes para empezar a optimizar contenido automáticamente.',
			'Autopilot is configured to manage specific fields automatically.' => 'Autopilot está configurado para gestionar campos específicos automáticamente.',
			'Use the main switch to enable or disable the feature. When active, select which specific fields you want the AI to generate automatically.' => 'Usá el interruptor principal para activar o desactivar la función. Cuando esté activa, seleccioná qué campos específicos querés que genere la IA automáticamente.',
			'Enable Autopilot' => 'Activar Autopilot',
			'Enabled' => 'Activado',
			'Master switch for all Autopilot functionality.' => 'Interruptor principal para toda la funcionalidad de Autopilot.',
			'Scan Frequency' => 'Frecuencia de escaneo',
			'Hourly' => 'Cada hora',
			'Every 12 hours' => 'Cada 12 horas',
			'Once a day' => 'Una vez por día',
			'How often Autopilot will scan for new content to optimize.' => 'Cada cuánto Autopilot escaneará contenido nuevo para optimizar.',
			'On Image Upload' => 'Al subir imágenes',
			'Generate metadata (Alt Text, Title, etc.) automatically when a new image is uploaded.' => 'Generar metadata (texto alternativo, título, etc.) automáticamente cuando se sube una imagen nueva.',
			'This feature will process any new image added to the Media Library.' => 'Esta función procesará cualquier imagen nueva agregada a la Biblioteca de medios.',
			'Content Fields' => 'Campos de contenido',
			'Image Fields' => 'Campos de imagen',
			'Meta Title' => 'Título meta',
			'Meta Description' => 'Meta description',
			'Facebook Title' => 'Título de Facebook',
			'Facebook Description' => 'Descripción de Facebook',
			'Twitter Title' => 'Título de Twitter',
			'Twitter Description' => 'Descripción de Twitter',
			'Alt Text' => 'Texto alternativo',
			'Caption' => 'Leyenda',
			'Description' => 'Descripción',

			'AI Model Rules (Advanced)' => 'Reglas de modelo IA (avanzado)',
			'Define rules to use a specific AI model based on content type or category. Rules are applied in order of priority (the first one that matches will be used). If no rule matches, the default model will be used.' => 'Definí reglas para usar un modelo de IA específico según el tipo de contenido o la categoría. Las reglas se aplican por orden de prioridad; se usará la primera que coincida. Si no coincide ninguna, se usará el modelo predeterminado.',
			'Condition' => 'Condición',
			'Value' => 'Valor',
			'AI Model' => 'Modelo de IA',
			'No rules defined.' => 'No hay reglas definidas.',
			'Add Rule' => 'Agregar regla',
			'Content Type' => 'Tipo de contenido',
			'Category' => 'Categoría',
			'Tag' => 'Etiqueta',
			'Use default model' => 'Usar modelo predeterminado',
			'Assign a specific model to each action. If you leave an action empty, SEO Magic will use the default model.' => 'Asigná un modelo específico a cada acción. Si dejás una acción vacía, SEO Magic usará el modelo predeterminado.',
			'FAQ, Schema and Interlinking model selection unlock with the Pro add-on.' => 'La selección de modelo para FAQ, Schema e Interlinking se desbloquea con el Add-on Pro.',
			'Available with the Pro add-on. <a href="%s" target="_blank" rel="noopener noreferrer">Learn more</a>.' => 'Disponible con el Add-on Pro. <a href="%s" target="_blank" rel="noopener noreferrer">Más información</a>.',

			'Import / Export Settings' => 'Importar / exportar ajustes',
			'Export your settings to a file for backup or to migrate them to another site.' => 'Exportá tus ajustes a un archivo para backup o para migrarlos a otro sitio.',
			'Security note:' => 'Nota de seguridad:',
			'The default export excludes API keys and OAuth secrets. Only export secrets if you need a full migration file and can store it securely.' => 'La exportación predeterminada excluye API keys y secretos OAuth. Exportá secretos sólo si necesitás un archivo de migración completo y podés guardarlo de forma segura.',
			'Download Settings File' => 'Descargar archivo de ajustes',
			'Export with secrets' => 'Exportar con secretos',
			'Import' => 'Importar',
			'Export' => 'Exportar',
			'Import settings from a .json file. Current settings will be overwritten.' => 'Importá ajustes desde un archivo .json. Los ajustes actuales se sobrescribirán.',
			'Import Settings' => 'Importar ajustes',
			'If you like our plugin, a' => 'Si te gusta nuestro plugin, una',
			'will help us a lot, thanks in advance!' => 'nos ayuda muchísimo. ¡Gracias de antemano!',

			'Content Fields Coverage' => 'Cobertura de campos de contenido',
			'Needs attention' => 'Necesita atención',
			'No items currently require attention.' => 'Actualmente no hay elementos que necesiten atención.',
			'Percentage of completed SEO fields in content, taxonomies and author archives.' => 'Porcentaje de campos SEO completos en contenidos, taxonomías y archivos de autor.',
			'Image SEO Coverage' => 'Cobertura SEO de imágenes',
			'Bulk actions' => 'Acciones en lote',
			'Generate SEO with AI' => 'Generar SEO con IA',
			'Apply' => 'Aplicar',
			'Search by title...' => 'Buscar por título...',
			'All' => 'Todos',
			'Taxonomies' => 'Taxonomías',
			'Title' => 'Título',
			'File Title' => 'Título del archivo',
			'SEO Coverage' => 'Cobertura SEO',
			'Actions' => 'Acciones',
			'Loading content...' => 'Cargando contenido...',
			'No content of this type found.' => 'No se encontró contenido de este tipo.',
			'No posts found.' => 'No se encontraron entradas.',
			'Error loading content.' => 'Error al cargar contenido.',
			'Communication error.' => 'Error de comunicación.',
			'Edit manually' => 'Editar manualmente',
			'Generate with AI' => 'Generar con IA',
			'Icon' => 'Icono',
			'Save Changes' => 'Guardar cambios',
			'Cancel' => 'Cancelar',
			'Loading...' => 'Cargando...',
			'Saving...' => 'Guardando...',
			'Error' => 'Error',
			'Needs content' => 'Necesita contenido',
			'SEO Magic will generate cautious metadata from the archive name and site context only.' => 'SEO Magic va a generar metadata prudente usando solo el nombre del archivo y el contexto del sitio.',
			'SEO Magic will generate cautious metadata from the author name and site context only.' => 'SEO Magic va a generar metadata prudente usando solo el nombre del autor y el contexto del sitio.',
			'SEO Magic needs more content before generating metadata for "%s". Add post content, an excerpt, or configured ACF text fields, then try again. No Gemini request was sent.' => 'SEO Magic necesita mas contenido antes de generar metadata para "%s". Agrega contenido, un extracto o campos ACF configurados y volve a intentarlo. No se envio ninguna solicitud a Gemini.',
			'SEO Magic needs more content before generating metadata for "%s". Add a term description or assign published content to this archive, then try again. No Gemini request was sent.' => 'SEO Magic necesita mas contenido antes de generar metadata para "%s". Agrega una descripcion o asigna contenido publicado a este archivo y volve a intentarlo. No se envio ninguna solicitud a Gemini.',
			'SEO Magic needs more content before generating metadata for author archive "%s". Add an author bio or publish content for this author, then try again. No Gemini request was sent.' => 'SEO Magic necesita mas contenido antes de generar metadata para el archivo de autor "%s". Agrega una biografia o publica contenido de este autor y volve a intentarlo. No se envio ninguna solicitud a Gemini.',
			'The AI did not return a usable meta description for this archive.' => 'La IA no devolvio una meta description util para este archivo.',
			'The AI did not return a usable meta description for this author archive.' => 'La IA no devolvio una meta description util para este archivo de autor.',
			'Search Posts:' => 'Buscar contenidos:',
			'Toggle Theme' => 'Cambiar tema',
			'Metadata SEO' => 'Metadata SEO',
			'AI Content Assistant' => 'Asistente de contenido IA',
			'Write new content or load an existing post. Use the panel on the right to analyze and optimize it in real-time.' => 'Escribí contenido nuevo o cargá una entrada existente. Usá el panel derecho para analizarlo y optimizarlo en tiempo real.',
			'Post Title' => 'Título de la entrada',
			'Update Post & Continue' => 'Actualizar entrada y continuar',
			'Save as Draft & Continue' => 'Guardar borrador y continuar',
			'Optimize Content & Review Metadata' => 'Optimizar contenido y revisar metadata',
			'Load an Existing Post to Edit' => 'Cargar contenido existente para editar',
			'Content type' => 'Tipo de contenido',
			'Status' => 'Estado',
			'All statuses' => 'Todos los estados',
			'Published' => 'Publicado',
			'Draft' => 'Borrador',
			'Pending' => 'Pendiente',
			'Scheduled' => 'Programado',
			'Private' => 'Privado',
			'Words' => 'Palabras',
			'Title words in content' => 'Palabras del título en el contenido',
			'Load for Editing' => 'Cargar para editar',
			'The Content Assistant loads editable posts and pages. Categories, tags and authors are managed from Metadata SEO; products are optimized from the WooCommerce Pro tools.' => 'El Asistente de contenido carga entradas y páginas editables. Las categorías, etiquetas y autores se gestionan desde Metadata SEO; los productos se optimizan desde las herramientas WooCommerce Pro.',
			'Products are optimized from the WooCommerce Pro tools, not from the free Content Assistant.' => 'Los productos se optimizan desde las herramientas WooCommerce Pro, no desde el asistente de contenido Free.',
			'word' => 'palabra',
			'words' => 'palabras',
		];

		if ( isset( $map[ $text ] ) ) {
			return $map[ $text ];
		}

		return $translation;
	}

	add_filter( 'gettext', 'smg_maybe_get_spanish_admin_text', 20, 3 );
}

if ( ! function_exists( 'smg_get_current_license_domain' ) ) {
	function smg_get_current_license_domain() {
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$host = strtolower( trim( (string) $host ) );
		return preg_replace( '/^www\./', '', $host );
	}
}

if ( ! function_exists( 'smg_hash_license_key' ) ) {
	function smg_hash_license_key( $license_key ) {
		if ( defined( 'AUTH_KEY' ) || defined( 'AUTH_SALT' ) ) {
			$salt = ( defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '' ) . ( defined( 'AUTH_SALT' ) ? (string) AUTH_SALT : '' );
			return hash_hmac( 'sha256', trim( (string) $license_key ), $salt );
		}

		if ( function_exists( 'wp_salt' ) ) {
			return hash_hmac( 'sha256', trim( (string) $license_key ), wp_salt( 'auth' ) );
		}

		$salt = defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : ( defined( 'ABSPATH' ) ? ABSPATH : __DIR__ );
		return hash_hmac( 'sha256', trim( (string) $license_key ), $salt );
	}
}

if ( ! function_exists( 'smg_get_pro_license_state' ) ) {
	function smg_get_pro_license_state() {
		$state = get_option( SMG_PRO_LICENSE_STATE_OPTION, [] );
		return is_array( $state ) ? $state : [];
	}
}

if ( ! function_exists( 'smg_update_pro_license_state' ) ) {
	function smg_update_pro_license_state( $state ) {
		$defaults = [
			'license_key_hash' => '',
			'status'           => 'inactive',
			'product'          => 'seo-magic-pro',
			'product_id'       => '',
			'domain'           => smg_get_current_license_domain(),
			'expires_at'       => '',
			'issued_at'        => '',
			'last_checked'     => current_time( 'mysql', true ),
			'signature'        => '',
			'legacy_migrated'  => false,
		];

		$state = wp_parse_args( is_array( $state ) ? $state : [], $defaults );
		unset( $state['license_key'] );

		update_option( SMG_PRO_LICENSE_STATE_OPTION, $state, 'no' );
		return $state;
	}
}

if ( ! function_exists( 'smg_verify_pro_license_signature' ) ) {
	function smg_verify_pro_license_signature( $state, $license_key ) {
		$state     = is_array( $state ) ? $state : [];
		$signature = (string) ( $state['signature'] ?? '' );

		/*
		 * Phase 2B prepares the verification point without requiring a new license
		 * server response yet. A future server-side signer should hook this filter
		 * and validate signature over license_key_hash, domain, product, status,
		 * expires_at and issued_at.
		 */
		return (bool) apply_filters( 'smg_verify_pro_license_signature', true, $state, $license_key, $signature );
	}
}

if ( ! function_exists( 'smg_maybe_migrate_legacy_pro_state' ) ) {
	function smg_maybe_migrate_legacy_pro_state() {
		$state = smg_get_pro_license_state();
		if ( ! empty( $state ) ) {
			return $state;
		}

		$legacy_status = get_option( SMG_STATUS_OPTION_NAME, 'invalid' );
		$license_key   = get_option( 'smg_license_key', '' );

		if ( SMG_VALID_HASH !== $legacy_status || '' === trim( (string) $license_key ) ) {
			return [];
		}

		return smg_update_pro_license_state(
			[
				'license_key_hash' => smg_hash_license_key( $license_key ),
				'status'           => 'active',
				'product'          => 'seo-magic-pro',
				'product_id'       => get_option( 'smg_active_product_id', 'legacy' ),
				'domain'           => smg_get_current_license_domain(),
				'last_checked'     => '',
				'legacy_migrated'  => true,
			]
		);
	}
}

if ( ! function_exists( 'smg_is_pro_active' ) ) {
	function smg_is_pro_active() {
		$state       = smg_maybe_migrate_legacy_pro_state();
		$license_key = get_option( 'smg_license_key', '' );
		$is_active   = false;

		if ( defined( 'SMG_PRO_ADDON_VERSION' ) && is_array( $state ) && 'active' === ( $state['status'] ?? '' ) && '' !== trim( (string) $license_key ) ) {
			$current_hash = smg_hash_license_key( $license_key );
			$stored_hash  = (string) ( $state['license_key_hash'] ?? '' );
			$legacy_hash  = hash( 'sha256', trim( (string) $license_key ) );
			$domain       = (string) ( $state['domain'] ?? '' );
			$expires_at   = (string) ( $state['expires_at'] ?? '' );
			$product_id   = (string) ( $state['product_id'] ?? '' );

			$is_active = true;

			if ( '' !== $stored_hash && ! hash_equals( $stored_hash, $current_hash ) && ! hash_equals( $stored_hash, $legacy_hash ) ) {
				$is_active = false;
			}

			if ( '' !== $domain && smg_get_current_license_domain() !== $domain ) {
				$is_active = false;
			}

			if ( '' !== $expires_at ) {
				$expires_ts = strtotime( $expires_at );
				if ( $expires_ts && $expires_ts < time() ) {
					$is_active = false;
				}
			}

			if ( '' !== $product_id && ! in_array( $product_id, [ '71', '348', 'legacy' ], true ) ) {
				$is_active = false;
			}

			if ( $is_active && ! smg_verify_pro_license_signature( $state, $license_key ) ) {
				$is_active = false;
			}
		}

		return (bool) apply_filters( 'smg_is_pro_active', $is_active, $state );
	}
}

if ( ! function_exists( 'smg_get_pro_required_error_payload' ) ) {
	function smg_get_pro_required_error_payload( $message = '' ) {
		$message = $message ? $message : __( 'This feature requires SEO Magic Pro.', 'seo-magico' );

		return [
			'error_code' => 'pro_required',
			'message'    => $message,
			'hint'       => __( 'Please activate a valid Pro license to use this feature.', 'seo-magico' ),
			'retryable'  => false,
		];
	}
}

if ( ! function_exists( 'smg_require_pro_ajax' ) ) {
	function smg_require_pro_ajax( $message = '' ) {
		if ( smg_is_pro_active() ) {
			return true;
		}

		$payload = smg_get_pro_required_error_payload( $message );
		$code    = defined( 'SMG_PRO_ADDON_VERSION' ) ? 'license_inactive' : 'pro_required';
		if ( function_exists( 'smg_send_ajax_error' ) ) {
			smg_send_ajax_error(
				new WP_Error(
					$code,
					$payload['message'],
					[ 'status' => 403, 'retryable' => false, 'request_id' => smg_ai_get_request_id() ]
				)
			);
		}

		wp_send_json_error( $payload, 403 );
	}
}

if ( ! function_exists( 'smg_require_pro_or_send_json_error' ) ) {
	function smg_require_pro_or_send_json_error( $message = '' ) {
		return smg_require_pro_ajax( $message );
	}
}


function smg_is_pro_version_active() {
	// Unified PRO check: use the secure license handler if available.
	if ( function_exists( 'smg_is_pro_active' ) ) {
		return (bool) smg_is_pro_active();
	}
	return false;
}

/**
 * Returns the canonical SEO Magic website URL used for documentation and commercial CTAs.
 *
 * @return string
 */
if ( ! function_exists( 'smg_get_pro_upgrade_url' ) ) {
	function smg_get_pro_upgrade_url() {
		return 'https://seomagic.click/';
	}
}

if ( ! function_exists( 'smg_get_documentation_url' ) ) {
	function smg_get_documentation_url() {
		return 'https://seomagic.click/documentation/';
	}
}

if ( ! function_exists( 'smg_get_gemini_api_documentation_url' ) ) {
	function smg_get_gemini_api_documentation_url() {
		return 'https://aistudio.google.com/api-keys';
	}
}

if ( ! function_exists( 'smg_is_gemini_api_configured' ) ) {
	function smg_is_gemini_api_configured() {
		if ( function_exists( 'smg_get_gemini_api_validation_state' ) ) {
			$validation_state = smg_get_gemini_api_validation_state();
			return isset( $validation_state['status'] ) && 'valid' === $validation_state['status'];
		}

		return false;
	}
}

if ( ! function_exists( 'smg_get_settings_page_url' ) ) {
	function smg_get_settings_page_url() {
		return admin_url( 'admin.php?page=smg-settings' );
	}
}

function smg_add_to_generation_log( $item_id, $item_type, $generated_data ) {
	$log = get_option( 'smg_generation_log', [] );

	$new_entry = [
		'item_id'   => $item_id,
		'item_type' => $item_type,
		'data'      => $generated_data,
		'timestamp' => current_time( 'mysql' ),
	];

	array_unshift( $log, $new_entry );
	$log = array_slice( $log, 0, 10 );

	update_option( 'smg_generation_log', $log, 'no' );
}

/**
 * Retrieves content from selected ACF text-based fields for a given post,
 * respecting the plugin's settings.
 *
 * @param int $post_id The ID of the post.
 * @return string A concatenated string of "Label: Value." from selected ACF fields.
 */
function smg_get_acf_content_for_post( $post_id ) {
	if ( ! function_exists( 'get_field' ) ) {
		return '';
	}

	$post_type = get_post_type( $post_id );
	if ( ! $post_type ) {
		return '';
	}

	$options        = get_option( 'smg_settings' );
	$allowed_fields = $options['acf_selected_fields'][ $post_type ] ?? [];

	if ( empty( $allowed_fields ) ) {
		return '';
	}

	$acf_content = '';

	foreach ( $allowed_fields as $field_name ) {
		$field_object = get_field_object( $field_name, $post_id, false );

		if ( $field_object && isset( $field_object['value'] ) && ! empty( $field_object['value'] ) ) {
			$value = $field_object['value'];

			if ( is_string( $value ) || is_numeric( $value ) ) {
				$label        = $field_object['label'] ?? $field_name;
				$acf_content .= $label . ': ' . wp_strip_all_tags( $value ) . ". \n";
			}
		}
	}

	$sanitized_acf_content = str_replace( '`', "'", $acf_content );
	$sanitized_acf_content = trim( preg_replace( '/\s+/', ' ', $sanitized_acf_content ) );

	return $sanitized_acf_content;
}


function smg_get_active_post_types() {
	$options  = get_option( 'smg_settings' );
	$defaults = [ 'post', 'page' ];

	$active_post_types = isset( $options['post_types_to_scan'] ) && is_array( $options['post_types_to_scan'] )
		? $options['post_types_to_scan']
		: $defaults;

	$active_post_types = array_values( array_filter( array_map( 'sanitize_key', (array) $active_post_types ) ) );

	if ( post_type_exists( 'product' ) && ! in_array( 'product', $active_post_types, true ) ) {
		$active_post_types[] = 'product';
	}

	return array_values( array_diff( $active_post_types, [ 'attachment' ] ) );
}

function smg_get_assistant_allowed_post_types() {
	$options  = get_option( 'smg_settings', [] );
	$defaults = [ 'post', 'page' ];

	$post_types = isset( $options['post_types_to_scan'] ) && is_array( $options['post_types_to_scan'] )
		? $options['post_types_to_scan']
		: $defaults;

	$post_types = array_values( array_filter( array_map( 'sanitize_key', (array) $post_types ) ) );
	$post_types = array_values( array_diff( $post_types, [ 'attachment', 'product' ] ) );

	return array_values(
		array_filter(
			$post_types,
			static function( $post_type ) {
				$post_type_object = get_post_type_object( $post_type );
				return $post_type_object && ! empty( $post_type_object->public );
			}
		)
	);
}

function smg_get_active_archive_options() {
	$options  = get_option( 'smg_settings', [] );
	$defaults = [ 'category', 'post_tag', 'custom_taxonomies', 'author' ];

	if ( isset( $options['archives_to_scan'] ) && is_array( $options['archives_to_scan'] ) ) {
		return array_values( array_intersect( array_map( 'sanitize_key', $options['archives_to_scan'] ), $defaults ) );
	}

	return $defaults;
}

function smg_is_category_like_taxonomy( $taxonomy ) {
	$taxonomy = sanitize_key( (string) $taxonomy );

	if ( in_array( $taxonomy, [ 'category', 'product_cat' ], true ) ) {
		return true;
	}

	return '_cat' === substr( $taxonomy, -4 ) || '_category' === substr( $taxonomy, -9 );
}

function smg_is_tag_like_taxonomy( $taxonomy ) {
	$taxonomy = sanitize_key( (string) $taxonomy );

	if ( in_array( $taxonomy, [ 'post_tag', 'product_tag' ], true ) ) {
		return true;
	}

	return '_tag' === substr( $taxonomy, -4 );
}

function smg_get_active_archive_taxonomies_by_group( $group = 'all' ) {
	$group            = sanitize_key( (string) $group );
	$archive_options  = smg_get_active_archive_options();
	$public_taxonomies = get_taxonomies( [ 'public' => true ], 'names' );
	$taxonomies       = [];

	foreach ( $public_taxonomies as $taxonomy ) {
		$taxonomy = sanitize_key( $taxonomy );
		if ( '' === $taxonomy || 'post_format' === $taxonomy ) {
			continue;
		}

		$is_category_like = smg_is_category_like_taxonomy( $taxonomy );
		$is_tag_like      = smg_is_tag_like_taxonomy( $taxonomy );

		if ( $is_category_like ) {
			if ( in_array( 'category', $archive_options, true ) && in_array( $group, [ 'all', 'category' ], true ) ) {
				$taxonomies[] = $taxonomy;
			}
			continue;
		}

		if ( $is_tag_like ) {
			if ( in_array( 'post_tag', $archive_options, true ) && in_array( $group, [ 'all', 'post_tag' ], true ) ) {
				$taxonomies[] = $taxonomy;
			}
			continue;
		}

		if ( in_array( 'custom_taxonomies', $archive_options, true ) && in_array( $group, [ 'all', 'custom_taxonomies' ], true ) ) {
			$taxonomies[] = $taxonomy;
		}
	}

	return array_values( array_unique( $taxonomies ) );
}

function smg_get_active_archive_taxonomies() {
	return smg_get_active_archive_taxonomies_by_group( 'all' );
}

function smg_sanitize_meta_description( $description, $max_length = 160 ) {
	$description = strip_shortcodes( (string) $description );
	$description = wp_strip_all_tags( $description, true );
	$description = preg_replace( '/\s+/', ' ', $description );
	$description = sanitize_text_field( trim( (string) $description ) );

	if ( '' === $description ) {
		return '';
	}

	$text_length = function_exists( 'mb_strlen' ) ? mb_strlen( $description ) : strlen( $description );
	if ( $text_length <= $max_length ) {
		return $description;
	}

	$trimmed = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, $max_length ) : substr( $description, 0, $max_length );
	$space   = function_exists( 'mb_strrpos' ) ? mb_strrpos( $trimmed, ' ' ) : strrpos( $trimmed, ' ' );
	if ( false !== $space && $space > 120 ) {
		$trimmed = function_exists( 'mb_substr' ) ? mb_substr( $trimmed, 0, $space ) : substr( $trimmed, 0, $space );
	}

	return rtrim( $trimmed, " \t\n\r\0\x0B.,;:-" );
}


if ( ! function_exists( 'smg_get_supported_generation_languages' ) ) {
	function smg_get_supported_generation_languages() {
		return [
		'af' => 'Afrikaans',
		'sq' => 'Albanian',
		'am' => 'Amharic',
		'ar' => 'Arabic',
		'hy' => 'Armenian',
		'az' => 'Azerbaijani',
		'eu' => 'Basque',
		'be' => 'Belarusian',
		'bn' => 'Bengali',
		'bs' => 'Bosnian',
		'bg' => 'Bulgarian',
		'ca' => 'Catalan',
		'ceb' => 'Cebuano',
		'zh' => 'Chinese',
		'zh-cn' => 'Chinese (Simplified)',
		'zh-tw' => 'Chinese (Traditional)',
		'co' => 'Corsican',
		'hr' => 'Croatian',
		'cs' => 'Czech',
		'da' => 'Danish',
		'nl' => 'Dutch',
		'en' => 'English',
		'eo' => 'Esperanto',
		'et' => 'Estonian',
		'fi' => 'Finnish',
		'fr' => 'French',
		'fy' => 'Frisian',
		'gl' => 'Galician',
		'ka' => 'Georgian',
		'de' => 'German',
		'el' => 'Greek',
		'gu' => 'Gujarati',
		'ht' => 'Haitian Creole',
		'ha' => 'Hausa',
		'haw' => 'Hawaiian',
		'he' => 'Hebrew',
		'hi' => 'Hindi',
		'hmn' => 'Hmong',
		'hu' => 'Hungarian',
		'is' => 'Icelandic',
		'ig' => 'Igbo',
		'id' => 'Indonesian',
		'ga' => 'Irish',
		'it' => 'Italian',
		'ja' => 'Japanese',
		'jv' => 'Javanese',
		'kn' => 'Kannada',
		'kk' => 'Kazakh',
		'km' => 'Khmer',
		'rw' => 'Kinyarwanda',
		'ko' => 'Korean',
		'ku' => 'Kurdish',
		'ky' => 'Kyrgyz',
		'lo' => 'Lao',
		'la' => 'Latin',
		'lv' => 'Latvian',
		'lt' => 'Lithuanian',
		'lb' => 'Luxembourgish',
		'mk' => 'Macedonian',
		'mg' => 'Malagasy',
		'ms' => 'Malay',
		'ml' => 'Malayalam',
		'mt' => 'Maltese',
		'mi' => 'Māori',
		'mr' => 'Marathi',
		'mn' => 'Mongolian',
		'my' => 'Myanmar (Burmese)',
		'ne' => 'Nepali',
		'no' => 'Norwegian',
		'ny' => 'Nyanja',
		'or' => 'Odia',
		'ps' => 'Pashto',
		'fa' => 'Persian',
		'pl' => 'Polish',
		'pt' => 'Portuguese',
		'pt-br' => 'Portuguese (Brazil)',
		'pt-pt' => 'Portuguese (Portugal)',
		'pa' => 'Punjabi',
		'ro' => 'Romanian',
		'ru' => 'Russian',
		'sm' => 'Samoan',
		'gd' => 'Scottish Gaelic',
		'sr' => 'Serbian',
		'st' => 'Sesotho',
		'sn' => 'Shona',
		'sd' => 'Sindhi',
		'si' => 'Sinhala',
		'sk' => 'Slovak',
		'sl' => 'Slovenian',
		'so' => 'Somali',
		'es' => 'Spanish',
		'su' => 'Sundanese',
		'sw' => 'Swahili',
		'sv' => 'Swedish',
		'tl' => 'Tagalog',
		'tg' => 'Tajik',
		'ta' => 'Tamil',
		'tt' => 'Tatar',
		'te' => 'Telugu',
		'th' => 'Thai',
		'tr' => 'Turkish',
		'tk' => 'Turkmen',
		'uk' => 'Ukrainian',
		'ur' => 'Urdu',
		'ug' => 'Uyghur',
		'uz' => 'Uzbek',
		'vi' => 'Vietnamese',
		'cy' => 'Welsh',
		'xh' => 'Xhosa',
		'yi' => 'Yiddish',
		'yo' => 'Yoruba',
		'zu' => 'Zulu',
	];
	}
}

if ( ! function_exists( 'smg_get_supported_generation_language_codes' ) ) {
	function smg_get_supported_generation_language_codes() {
		return array_keys( smg_get_supported_generation_languages() );
	}
}

if ( ! function_exists( 'smg_get_site_generation_language_code' ) ) {
	function smg_get_site_generation_language_code() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$locale = strtolower( str_replace( '_', '-', (string) $locale ) );
		$locale = preg_replace( '/[^a-z0-9-]/', '', $locale );

		if ( '' === $locale ) {
			return 'en';
		}

		$allowed_languages = function_exists( 'smg_get_supported_generation_language_codes' ) ? smg_get_supported_generation_language_codes() : [ 'en' ];
		$candidates        = [ $locale ];
		$primary           = strtok( $locale, '-' );

		if ( $primary && $primary !== $locale ) {
			$candidates[] = $primary;
		}

		foreach ( $candidates as $candidate ) {
			if ( in_array( $candidate, $allowed_languages, true ) ) {
				return $candidate;
			}
		}

		return 'en';
	}
}

if ( ! function_exists( 'smg_get_default_generation_language_code' ) ) {
	function smg_get_default_generation_language_code( $options = null ) {
		if ( null === $options ) {
			$options = get_option( 'smg_settings', [] );
		}

		$options           = is_array( $options ) ? $options : [];
		$allowed_languages = function_exists( 'smg_get_supported_generation_language_codes' ) ? smg_get_supported_generation_language_codes() : [ 'en' ];
		$language          = isset( $options['language'] ) ? sanitize_key( (string) $options['language'] ) : '';

		if ( '' !== $language && in_array( $language, $allowed_languages, true ) ) {
			return $language;
		}

		return smg_get_site_generation_language_code();
	}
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

function smg_generate_term_meta_description( $term ) {
	if ( ! $term instanceof WP_Term ) {
		return '';
	}

	$term_description = term_description( $term->term_id, $term->taxonomy );
	$term_description = smg_sanitize_meta_description( $term_description );

	if ( '' !== $term_description ) {
		return $term_description;
	}

	$language    = smg_get_archive_language_code();
	$site_name   = get_bloginfo( 'name' );
	$term_name   = $term->name;
	$template    = smg_get_contextual_archive_fallback_template( $language );
	$description = sprintf( $template, $term_name, $site_name );

	return smg_sanitize_meta_description( $description );
}

function smg_generate_term_meta_description_with_ai( $term, $generation_args = [] ) {
	if ( ! $term instanceof WP_Term ) {
		return '';
	}

	if ( function_exists( 'smg_ai_set_resource_context' ) ) {
		smg_ai_set_resource_context( 'term', $term->term_id );
	}

	$language       = smg_get_archive_language_code();
	$language_name  = smg_get_archive_language_name( $language );
	$options        = get_option( 'smg_settings', [] );
	$options        = is_array( $options ) ? $options : [];
	$site_topic     = sanitize_text_field( (string) ( $options['site_topic'] ?? '' ) );
	$model          = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'meta' ) : ( $options['model_selection'] ?? '' );
	$site_name      = get_bloginfo( 'name' );
	$taxonomy       = get_taxonomy( $term->taxonomy );
	$taxonomy_label = $taxonomy && ! empty( $taxonomy->labels->singular_name ) ? $taxonomy->labels->singular_name : $term->taxonomy;
	$term_url       = get_term_link( $term );
	$term_url       = is_wp_error( $term_url ) ? '' : $term_url;
	$sample_titles  = smg_get_sample_titles_for_term( $term, 8 );
	$context_status = smg_get_term_archive_context_status( $term, $sample_titles );
	if ( empty( $context_status['has_context'] ) ) {
		return new WP_Error( 'smg_insufficient_archive_context', $context_status['message'] );
	}

	$term_desc       = $context_status['term_description'] ?? '';
	$context_level   = $context_status['context_level'] ?? 'full';
	$generation_mode = isset( $generation_args['generation_mode'] ) ? sanitize_key( (string) $generation_args['generation_mode'] ) : 'generate';
	$generation_mode = 'regenerate' === $generation_mode ? 'regenerate' : 'generate';
	$current_values  = isset( $generation_args['current_metadata'] ) && is_array( $generation_args['current_metadata'] ) ? $generation_args['current_metadata'] : [];
	$archive_fields  = [ 'meta_description' ];
	$current_values  = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_values, $archive_fields ) : [];

	$context_lines = [
		'Create SEO metadata for a WordPress archive page, not for a single article.',
		'Return a natural meta description for the archive in the requested language.',
		'Do not use generic filler. Do not mention that the content is organized unless the provided context supports it.',
		'Do not translate names, brands, product names, locations, or proper nouns.',
		'Use only confirmed context. Do not invent products, prices, stock, offers, brands, authors, reviews, guarantees, locations, phone numbers, or claims.',
		'Preferred meta description length: 120 to 155 characters.',
		'Context quality: ' . $context_level,
		'Site name: ' . $site_name,
		'Site topic: ' . $site_topic,
		'Archive type: ' . $taxonomy_label,
		'Taxonomy slug: ' . $term->taxonomy,
		'Term name: ' . $term->name,
		'Term URL: ' . $term_url,
		'Term description: ' . $term_desc,
	];

	if ( ! empty( $sample_titles ) ) {
		$context_lines[] = 'Recent items in this archive:';
		foreach ( $sample_titles as $title ) {
			$context_lines[] = '- ' . $title;
		}
	} else {
		$context_lines[] = 'Recent items in this archive: none provided.';
		$context_lines[] = 'If context quality is limited, write a cautious description based only on the term name, archive type, site name, and site topic.';
	}

	$context_lines[] = 'Language: ' . $language_name . ' (' . $language . ')';
	if ( 'regenerate' === $generation_mode && function_exists( 'smg_build_regeneration_instruction' ) ) {
		$context_lines[] = smg_build_regeneration_instruction( $current_values, $archive_fields );
	}

	$proxy_data = [
		'content'          => implode( "\n", array_filter( $context_lines, static function( $line ) { return '' !== trim( (string) $line ); } ) ),
		'language'         => $language,
		'site_topic'       => $site_topic,
		'generation_mode'  => $generation_mode,
		'current_metadata' => $current_values,
	];

	if ( function_exists( 'smg_call_ai_proxy' ) ) {
		$json_data = smg_call_ai_proxy( 'post_metadata', $proxy_data, $model );
		if ( is_wp_error( $json_data ) ) {
			return $json_data;
		}

		if ( is_array( $json_data ) ) {
			$description = smg_clean_ai_label( $json_data['meta_description'] ?? '' );
			$description = smg_sanitize_meta_description( $description );
			if ( '' !== $description ) {
				return $description;
			}
		}
	}

	$fallback = smg_generate_term_meta_description( $term );
	if ( '' !== $fallback ) {
		return $fallback;
	}

	return new WP_Error(
		'smg_empty_ai_archive_response',
		__( 'The AI did not return a usable meta description for this archive.', 'seo-magico' )
	);
}

function smg_get_term_meta_description( $term_id ) {
	$description = get_term_meta( (int) $term_id, '_smg_meta_description', true );

	return smg_sanitize_meta_description( $description );
}

function smg_save_term_meta_description( $term_id, $description ) {
	$description = smg_sanitize_meta_description( $description );
	if ( '' === $description ) {
		return false;
	}

	return update_term_meta( (int) $term_id, '_smg_meta_description', $description );
}

function smg_generate_author_meta_description( $author_id ) {
	$author_id   = (int) $author_id;
	$site_name   = get_bloginfo( 'name' );
	$author_name = get_the_author_meta( 'display_name', $author_id );
	$bio         = get_the_author_meta( 'description', $author_id );

	if ( '' !== trim( (string) $bio ) ) {
		$description = $bio;
	} else {
		$language    = smg_get_archive_language_code();
		$template    = smg_get_contextual_author_fallback_template( $language );
		$description = sprintf( $template, $author_name, $site_name );
	}

	return smg_sanitize_meta_description( $description );
}

function smg_generate_author_meta_description_with_ai( $author_id, $generation_args = [] ) {
	$author_id = (int) $author_id;
	$author    = get_user_by( 'id', $author_id );

	if ( ! $author ) {
		return '';
	}

	if ( function_exists( 'smg_ai_set_resource_context' ) ) {
		smg_ai_set_resource_context( 'author', $author_id );
	}

	$language      = smg_get_archive_language_code();
	$language_name = smg_get_archive_language_name( $language );
	$options       = get_option( 'smg_settings', [] );
	$options       = is_array( $options ) ? $options : [];
	$site_topic    = sanitize_text_field( (string) ( $options['site_topic'] ?? '' ) );
	$model         = function_exists( 'smg_get_action_ai_model' ) ? smg_get_action_ai_model( 'meta' ) : ( $options['model_selection'] ?? '' );
	$site_name     = get_bloginfo( 'name' );
	$author_name   = get_the_author_meta( 'display_name', $author_id );
	$sample_titles  = smg_get_sample_titles_for_author( $author_id, 8 );
	$context_status = smg_get_author_archive_context_status( $author_id, $sample_titles );
	if ( empty( $context_status['has_context'] ) ) {
		return new WP_Error( 'smg_insufficient_archive_context', $context_status['message'] );
	}

	$bio             = $context_status['author_bio'] ?? '';
	$context_level   = $context_status['context_level'] ?? 'full';
	$generation_mode = isset( $generation_args['generation_mode'] ) ? sanitize_key( (string) $generation_args['generation_mode'] ) : 'generate';
	$generation_mode = 'regenerate' === $generation_mode ? 'regenerate' : 'generate';
	$current_values  = isset( $generation_args['current_metadata'] ) && is_array( $generation_args['current_metadata'] ) ? $generation_args['current_metadata'] : [];
	$archive_fields  = [ 'meta_description' ];
	$current_values  = function_exists( 'smg_sanitize_current_metadata_values' ) ? smg_sanitize_current_metadata_values( $current_values, $archive_fields ) : [];

	$context_lines = [
		'Create SEO metadata for a WordPress author archive page, not for a single article.',
		'Return a natural meta description for the author archive in the requested language.',
		'Do not use generic filler. Do not invent expertise, credentials, locations, or claims.',
		'Do not translate names, brands, product names, locations, or proper nouns.',
		'Use only confirmed context. If only the author name is available, describe the author archive cautiously without inventing expertise or publication volume.',
		'Preferred meta description length: 120 to 155 characters.',
		'Context quality: ' . $context_level,
		'Site name: ' . $site_name,
		'Site topic: ' . $site_topic,
		'Author name: ' . $author_name,
		'Author bio: ' . $bio,
	];

	if ( ! empty( $sample_titles ) ) {
		$context_lines[] = 'Recent posts by this author:';
		foreach ( $sample_titles as $title ) {
			$context_lines[] = '- ' . $title;
		}
	} else {
		$context_lines[] = 'Recent posts by this author: none provided.';
	}

	$context_lines[] = 'Language: ' . $language_name . ' (' . $language . ')';
	if ( 'regenerate' === $generation_mode && function_exists( 'smg_build_regeneration_instruction' ) ) {
		$context_lines[] = smg_build_regeneration_instruction( $current_values, $archive_fields );
	}

	$proxy_data = [
		'content'          => implode( "\n", array_filter( $context_lines, static function( $line ) { return '' !== trim( (string) $line ); } ) ),
		'language'         => $language,
		'site_topic'       => $site_topic,
		'generation_mode'  => $generation_mode,
		'current_metadata' => $current_values,
	];

	if ( function_exists( 'smg_call_ai_proxy' ) ) {
		$json_data = smg_call_ai_proxy( 'post_metadata', $proxy_data, $model );
		if ( is_wp_error( $json_data ) ) {
			return $json_data;
		}

		if ( is_array( $json_data ) ) {
			$description = smg_clean_ai_label( $json_data['meta_description'] ?? '' );
			$description = smg_sanitize_meta_description( $description );
			if ( '' !== $description ) {
				return $description;
			}
		}
	}

	$fallback = smg_generate_author_meta_description( $author_id );
	if ( '' !== $fallback ) {
		return $fallback;
	}

	return new WP_Error(
		'smg_empty_ai_archive_response',
		__( 'The AI did not return a usable meta description for this author archive.', 'seo-magico' )
	);
}

function smg_get_author_meta_description( $author_id ) {
	$description = get_user_meta( (int) $author_id, '_smg_meta_description', true );

	return smg_sanitize_meta_description( $description );
}

function smg_save_author_meta_description( $author_id, $description ) {
	$description = smg_sanitize_meta_description( $description );
	if ( '' === $description ) {
		return false;
	}

	return update_user_meta( (int) $author_id, '_smg_meta_description', $description );
}

function smg_get_current_archive_meta_description( $persist_fallback = false ) {
	if ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term ) {
			return '';
		}

		if ( ! in_array( $term->taxonomy, smg_get_active_archive_taxonomies(), true ) ) {
			return '';
		}

		$description = smg_get_term_meta_description( $term->term_id );
		if ( '' !== $description ) {
			return $description;
		}

		$description = smg_generate_term_meta_description( $term );
		if ( $persist_fallback && '' !== $description ) {
			smg_save_term_meta_description( $term->term_id, $description );
		}

		return $description;
	}

	if ( is_author() ) {
		if ( ! in_array( 'author', smg_get_active_archive_options(), true ) ) {
			return '';
		}

		$author = get_queried_object();
		if ( ! $author || empty( $author->ID ) ) {
			return '';
		}

		$author_id   = (int) $author->ID;
		$description = smg_get_author_meta_description( $author_id );
		if ( '' !== $description ) {
			return $description;
		}

		$description = smg_generate_author_meta_description( $author_id );
		if ( $persist_fallback && '' !== $description ) {
			smg_save_author_meta_description( $author_id, $description );
		}

		return $description;
	}

	return '';
}

function smg_calculate_coverage_for_term_id( $term_id ) {
	return '' !== smg_get_term_meta_description( $term_id ) ? 100 : 0;
}

function smg_calculate_coverage_for_author_id( $author_id ) {
	return '' !== smg_get_author_meta_description( $author_id ) ? 100 : 0;
}

function smg_get_metadata_for_archive_item( $archive_id, $archive_type ) {
	$archive_id   = (int) $archive_id;
	$archive_type = sanitize_key( (string) $archive_type );

	if ( 'term' === $archive_type ) {
		return [
			'meta_description' => smg_get_term_meta_description( $archive_id ),
		];
	}

	if ( 'author' === $archive_type ) {
		return [
			'meta_description' => smg_get_author_meta_description( $archive_id ),
		];
	}

	return [ 'meta_description' => '' ];
}

function smg_save_metadata_for_archive_item( $archive_id, $archive_type, $metadata ) {
	$archive_id   = (int) $archive_id;
	$archive_type = sanitize_key( (string) $archive_type );
	$description  = is_array( $metadata ) ? ( $metadata['meta_description'] ?? '' ) : '';
	$description  = smg_sanitize_meta_description( $description );

	if ( $archive_id <= 0 || '' === $description ) {
		return new WP_Error(
			'invalid_archive_metadata',
			__( 'A valid meta description is required before saving.', 'seo-magico' ),
			[ 'status' => 400, 'retryable' => false ]
		);
	}

	if ( 'term' === $archive_type ) {
		$term = get_term( $archive_id );
		if ( ! $term instanceof WP_Term ) {
			return new WP_Error(
				'invalid_term',
				__( 'Could not find the taxonomy term.', 'seo-magico' ),
				[ 'status' => 404, 'retryable' => false ]
			);
		}

		$saved = smg_save_term_meta_description( $archive_id, $description );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		clean_term_cache( $archive_id, $term->taxonomy );
		wp_cache_delete( $archive_id, 'term_meta' );
		$stored = smg_get_term_meta_description( $archive_id );

		if ( $stored !== $description ) {
			return new WP_Error(
				'archive_metadata_not_saved',
				__( 'SEO Magic could not verify that the taxonomy metadata was saved.', 'seo-magico' ),
				[ 'status' => 500, 'retryable' => true ]
			);
		}

		$coverage = smg_calculate_coverage_for_term_id( $archive_id );
		update_term_meta( $archive_id, '_smg_coverage_score', $coverage );
		smg_invalidate_content_attention_snapshot();
		return $coverage;
	}

	if ( 'author' === $archive_type ) {
		$author = get_user_by( 'id', $archive_id );
		if ( ! $author ) {
			return new WP_Error(
				'invalid_author',
				__( 'Could not find the author.', 'seo-magico' ),
				[ 'status' => 404, 'retryable' => false ]
			);
		}

		$saved = smg_save_author_meta_description( $archive_id, $description );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		wp_cache_delete( $archive_id, 'user_meta' );
		$stored = smg_get_author_meta_description( $archive_id );

		if ( $stored !== $description ) {
			return new WP_Error(
				'archive_metadata_not_saved',
				__( 'SEO Magic could not verify that the author metadata was saved.', 'seo-magico' ),
				[ 'status' => 500, 'retryable' => true ]
			);
		}

		$coverage = smg_calculate_coverage_for_author_id( $archive_id );
		update_user_meta( $archive_id, '_smg_coverage_score', $coverage );
		smg_invalidate_content_attention_snapshot();
		return $coverage;
	}

	return new WP_Error(
		'invalid_archive_type',
		__( 'Invalid archive type.', 'seo-magico' ),
		[ 'status' => 400, 'retryable' => false ]
	);
}

function smg_generate_metadata_for_archive_item( $archive_id, $archive_type, $generation_args = [] ) {
	$archive_id   = (int) $archive_id;
	$archive_type = sanitize_key( (string) $archive_type );

	if ( 'term' === $archive_type ) {
		$term = get_term( $archive_id );
		if ( ! $term || is_wp_error( $term ) || ! $term instanceof WP_Term ) {
			return new WP_Error( 'invalid_term', __( 'Could not find the taxonomy term.', 'seo-magico' ) );
		}

		$description = smg_generate_term_meta_description_with_ai( $term, $generation_args );
		if ( is_wp_error( $description ) ) {
			return $description;
		}

		return [
			'meta_description' => $description,
		];
	}

	if ( 'author' === $archive_type ) {
		$author = get_user_by( 'id', $archive_id );
		if ( ! $author ) {
			return new WP_Error( 'invalid_author', __( 'Could not find the author.', 'seo-magico' ) );
		}

		$description = smg_generate_author_meta_description_with_ai( $archive_id, $generation_args );
		if ( is_wp_error( $description ) ) {
			return $description;
		}

		return [
			'meta_description' => $description,
		];
	}

	return new WP_Error( 'invalid_archive_type', __( 'Invalid archive type.', 'seo-magico' ) );
}

function smg_get_archive_items_for_admin( $archive_filter = 'archives', $search_term = '' ) {
	$archive_filter = sanitize_key( (string) $archive_filter );
	$search_term    = trim( (string) $search_term );
	$items          = [];

	$taxonomies = [];

	if ( in_array( $archive_filter, [ 'all', 'archives', 'archive_all' ], true ) ) {
		$taxonomies = smg_get_active_archive_taxonomies_by_group( 'all' );
	} elseif ( 'archive_category' === $archive_filter ) {
		$taxonomies = smg_get_active_archive_taxonomies_by_group( 'category' );
	} elseif ( 'archive_post_tag' === $archive_filter ) {
		$taxonomies = smg_get_active_archive_taxonomies_by_group( 'post_tag' );
	} elseif ( 'archive_taxonomies' === $archive_filter ) {
		$taxonomies = smg_get_active_archive_taxonomies_by_group( 'custom_taxonomies' );
	}

	if ( ! empty( $taxonomies ) ) {
		$terms = get_terms( [
			'taxonomy'   => $taxonomies,
			'hide_empty' => false,
		] );

		if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( ! $term instanceof WP_Term ) {
					continue;
				}

				$taxonomy_object = get_taxonomy( $term->taxonomy );
				$taxonomy_label  = $taxonomy_object && ! empty( $taxonomy_object->labels->singular_name ) ? $taxonomy_object->labels->singular_name : $term->taxonomy;
				$title           = sprintf(
					/* translators: 1: Taxonomy label. 2: Term name. */
					__( '%1$s: %2$s', 'seo-magico' ),
					$taxonomy_label,
					$term->name
				);

				if ( '' !== $search_term && false === stripos( $title, $search_term ) ) {
					continue;
				}

				$items[] = [
					'id'           => (int) $term->term_id,
					'uid'          => 'term-' . (int) $term->term_id,
					'item_type'    => 'archive',
					'archive_type' => 'term',
					'taxonomy'     => $term->taxonomy,
					'title'        => esc_html( $title ),
					'link'         => esc_url( get_edit_term_link( $term->term_id, $term->taxonomy ) ),
					'coverage'     => smg_calculate_coverage_for_term_id( $term->term_id ),
				];
			}
		}
	}

	$include_authors = in_array( $archive_filter, [ 'all', 'archives', 'archive_all', 'archive_authors' ], true )
		&& in_array( 'author', smg_get_active_archive_options(), true );

	if ( $include_authors ) {
		$authors = get_users( [
			'has_published_posts' => true,
			'fields'              => [ 'ID', 'display_name' ],
		] );

		foreach ( $authors as $author ) {
			$author_id   = isset( $author->ID ) ? (int) $author->ID : 0;
			$author_name = isset( $author->display_name ) ? $author->display_name : '';
			if ( $author_id <= 0 || '' === $author_name ) {
				continue;
			}

			$title = sprintf(
				/* translators: %s: Author display name. */
				__( 'Author: %s', 'seo-magico' ),
				$author_name
			);

			if ( '' !== $search_term && false === stripos( $title, $search_term ) ) {
				continue;
			}

			$items[] = [
				'id'           => $author_id,
				'uid'          => 'author-' . $author_id,
				'item_type'    => 'archive',
				'archive_type' => 'author',
				'taxonomy'     => '',
				'title'        => esc_html( $title ),
				'link'         => esc_url( get_edit_user_link( $author_id ) ),
				'coverage'     => smg_calculate_coverage_for_author_id( $author_id ),
			];
		}
	}

	return $items;
}

function smg_get_archive_recalculation_items() {
	return array_map(
		function ( $item ) {
			return [
				'id'           => (int) $item['id'],
				'archive_type' => sanitize_key( $item['archive_type'] ?? '' ),
			];
		},
		smg_get_archive_items_for_admin( 'archives' )
	);
}

function smg_get_archive_seo_analysis_results() {
	$items             = smg_get_archive_items_for_admin( 'archives' );
	$total_items       = count( $items );
	$items_with_issues = 0;
	$filled_fields     = 0;

	foreach ( $items as $item ) {
		if ( ! empty( $item['coverage'] ) ) {
			++$filled_fields;
		} else {
			++$items_with_issues;
		}
	}

	return [
		'total_fields'        => $total_items,
		'filled_fields'       => $filled_fields,
		'items_with_issues'   => $items_with_issues,
		'total_archive_items' => $total_items,
	];
}

function smg_get_raster_image_mime_types() {
	$mimes       = get_allowed_mime_types();
	$image_mimes = [];
	foreach ( $mimes as $type => $mime ) {
		if ( strpos( $mime, 'image/' ) === 0 && 'image/svg+xml' !== $mime && 'image/gif' !== $mime ) {
			$image_mimes[] = $mime;
		}
	}
	return empty( $image_mimes ) ? [ 'image/jpeg', 'image/png', 'image/webp' ] : $image_mimes;
}

if ( ! function_exists( 'smg_get_supported_seo_plugins' ) ) {
	function smg_get_supported_seo_plugins() {
		return [
			'yoast'    => [ 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ],
			'rankmath' => [ 'seo-by-rank-math/rank-math.php' ],
			'aioseo'   => [
				'all-in-one-seo-pack/all_in_one_seo_pack.php',
				'all-in-one-seo-pack-pro/all_in_one_seo_pack.php',
				'all-in-one-seo-pro/all_in_one_seo_pack.php',
			],
		];
	}
}

if ( ! function_exists( 'smg_get_active_seo_integrations' ) ) {
	function smg_get_active_seo_integrations() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			return [];
		}

		$active_integrations = [];
		foreach ( smg_get_supported_seo_plugins() as $slug => $plugin_paths ) {
			foreach ( $plugin_paths as $plugin_path ) {
				$is_active = is_plugin_active( $plugin_path );
				if ( ! $is_active && function_exists( 'is_plugin_active_for_network' ) ) {
					$is_active = is_plugin_active_for_network( $plugin_path );
				}

				if ( $is_active ) {
					$active_integrations[] = $slug;
					break;
				}
			}
		}

		return array_values( array_unique( $active_integrations ) );
	}
}

if ( ! function_exists( 'smg_get_active_seo_integration' ) ) {
	function smg_get_active_seo_integration() {
		$options            = get_option( 'smg_settings', [] );
		$allowed_integrations = [ 'yoast', 'rankmath', 'aioseo' ];
		$saved_integration  = isset( $options['integration'] ) && in_array( $options['integration'], $allowed_integrations, true )
			? $options['integration']
			: '';
		$active_integrations = smg_get_active_seo_integrations();

		if ( $saved_integration && in_array( $saved_integration, $active_integrations, true ) ) {
			return $saved_integration;
		}

		if ( 1 === count( $active_integrations ) ) {
			return $active_integrations[0];
		}

		// With several SEO plugins active, never guess which provider owns the metadata.
		// The saved provider remains authoritative only while that provider is active.
		if ( count( $active_integrations ) > 1 ) {
			return '';
		}

		return '';
	}
}

if ( ! function_exists( 'smg_get_seo_integration_labels' ) ) {
	function smg_get_seo_integration_labels() {
		return [
			'yoast'    => 'Yoast SEO',
			'rankmath' => 'Rank Math',
			'aioseo'   => 'All in One SEO',
		];
	}
}

if ( ! function_exists( 'smg_maybe_show_seo_provider_conflict_notice' ) ) {
	function smg_maybe_show_seo_provider_conflict_notice() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$active = smg_get_active_seo_integrations();
		if ( count( $active ) < 2 ) {
			return;
		}

		$labels = smg_get_seo_integration_labels();
		$names  = array_map(
			static function( $slug ) use ( $labels ) {
				return isset( $labels[ $slug ] ) ? $labels[ $slug ] : $slug;
			},
			$active
		);

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: active SEO plugin names. */
					__( 'SEO Magic detected multiple active SEO plugins (%s). Select the intended provider in SEO Magic settings before generating or saving metadata. SEO Magic will not guess a provider.', 'seo-magico' ),
					implode( ', ', $names )
				)
			)
		);
	}
}
add_action( 'admin_notices', 'smg_maybe_show_seo_provider_conflict_notice' );

if ( ! function_exists( 'smg_get_aioseo_column_mapping' ) ) {
	function smg_get_aioseo_column_mapping() {
		return [
			'meta_title'          => 'title',
			'meta_description'    => 'description',
			'og_title'            => 'og_title',
			'og_description'      => 'og_description',
			'twitter_title'       => 'twitter_title',
			'twitter_description' => 'twitter_description',
		];
	}
}

if ( ! function_exists( 'smg_get_aioseo_row_for_post' ) ) {
	function smg_get_aioseo_row_for_post( $post_id ) {
		global $wpdb;

		static $table_exists = null;
		static $rows_cache = [];

		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return [];
		}

		if ( null === $table_exists ) {
			$table_name   = $wpdb->prefix . 'aioseo_posts';
			$table_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) ) === $table_name );
		}

		if ( ! $table_exists ) {
			return [];
		}

		if ( array_key_exists( $post_id, $rows_cache ) ) {
			return $rows_cache[ $post_id ];
		}

		$table_name = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT title, description, og_title, og_description, twitter_title, twitter_description FROM {$table_name} WHERE post_id = %d", $post_id ), ARRAY_A );
		$rows_cache[ $post_id ] = is_array( $row ) ? $row : [];

		return $rows_cache[ $post_id ];
	}
}

if ( ! function_exists( 'smg_get_seo_meta_value' ) ) {
	function smg_get_seo_meta_value( $post_id, $clean_name, $integration = null ) {
		$integration = $integration ?: smg_get_active_seo_integration();
		$meta_keys   = smg_get_seo_meta_keys( $integration );

		if ( ! isset( $meta_keys[ $clean_name ] ) ) {
			return '';
		}

		$meta_value = get_post_meta( $post_id, $meta_keys[ $clean_name ], true );
		if ( is_string( $meta_value ) && '' !== trim( $meta_value ) ) {
			return $meta_value;
		}

		if ( 'aioseo' !== $integration ) {
			return is_string( $meta_value ) ? $meta_value : '';
		}

		$column_mapping = smg_get_aioseo_column_mapping();
		if ( ! isset( $column_mapping[ $clean_name ] ) ) {
			return is_string( $meta_value ) ? $meta_value : '';
		}

		$aioseo_row = smg_get_aioseo_row_for_post( $post_id );
		$column     = $column_mapping[ $clean_name ];

		if ( isset( $aioseo_row[ $column ] ) && null !== $aioseo_row[ $column ] ) {
			return (string) $aioseo_row[ $column ];
		}

		return is_string( $meta_value ) ? $meta_value : '';
	}
}

if ( ! function_exists( 'smg_normalize_seo_fields_to_check' ) ) {
	function smg_normalize_seo_fields_to_check( $keys, $integration ) {
		$meta_keys   = smg_get_seo_meta_keys( $integration );
		$normalized  = [];

		if ( is_null( $keys ) ) {
			return $meta_keys;
		}

		foreach ( (array) $keys as $maybe_clean_name => $maybe_db_key ) {
			if ( is_string( $maybe_clean_name ) && isset( $meta_keys[ $maybe_clean_name ] ) ) {
				$normalized[ $maybe_clean_name ] = $meta_keys[ $maybe_clean_name ];
				continue;
			}

			$clean_name = array_search( $maybe_db_key, $meta_keys, true );
			if ( false !== $clean_name ) {
				$normalized[ $clean_name ] = $maybe_db_key;
			}
		}

		return $normalized;
	}
}

function smg_get_seo_meta_keys( $integration ) {
	if ( 'yoast' === $integration ) {
		return [
			'meta_title'          => '_yoast_wpseo_title',
			'meta_description'    => '_yoast_wpseo_metadesc',
			'og_title'            => '_yoast_wpseo_opengraph-title',
			'og_description'      => '_yoast_wpseo_opengraph-desc',
			'twitter_title'       => '_yoast_wpseo_twitter-title',
			'twitter_description' => '_yoast_wpseo_twitter-desc',
		];
	} elseif ( 'rankmath' === $integration ) {
		return [
			'meta_title'          => 'rank_math_title',
			'meta_description'    => 'rank_math_description',
			'og_title'            => 'rank_math_facebook_title',
			'og_description'      => 'rank_math_facebook_description',
			'twitter_title'       => 'rank_math_twitter_title',
			'twitter_description' => 'rank_math_twitter_description',
		];
	} elseif ( 'aioseo' === $integration ) {
		return [
			'meta_title'          => '_aioseo_title',
			'meta_description'    => '_aioseo_description',
			'og_title'            => '_aioseo_og_title',
			'og_description'      => '_aioseo_og_description',
			'twitter_title'       => '_aioseo_twitter_title',
			'twitter_description' => '_aioseo_twitter_description',
		];
	}
	return [];
}

if ( ! function_exists( 'smg_mark_review_notice_completed' ) ) {
	/**
	 * Persists the completed-review choice for the current site and user.
	 *
	 * @param int $user_id WordPress user ID. Defaults to the current user.
	 * @return bool True when the choice can be read back from both stores.
	 */
	function smg_mark_review_notice_completed( $user_id = 0 ) {
		$user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}

		update_user_meta( $user_id, '_smg_review_notice_dismissed', '1' );
		update_option( 'smg_review_notice_completed', '1', false );

		wp_cache_delete( $user_id, 'user_meta' );
		wp_cache_delete( 'smg_review_notice_completed', 'options' );

		return '1' === (string) get_user_meta( $user_id, '_smg_review_notice_dismissed', true )
			&& '1' === (string) get_option( 'smg_review_notice_completed', '' );
	}
}

if ( ! function_exists( 'smg_invalidate_content_attention_snapshot' ) ) {
	function smg_invalidate_content_attention_snapshot() {
		delete_transient( 'smg_content_attention_snapshot_v1' );
	}
}

if ( ! function_exists( 'smg_invalidate_content_attention_on_post_change' ) ) {
	function smg_invalidate_content_attention_on_post_change( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		smg_invalidate_content_attention_snapshot();
	}
	add_action( 'save_post', 'smg_invalidate_content_attention_on_post_change', 20, 1 );
}

if ( ! function_exists( 'smg_invalidate_content_attention_on_term_change' ) ) {
	function smg_invalidate_content_attention_on_term_change() {
		smg_invalidate_content_attention_snapshot();
	}
	add_action( 'created_term', 'smg_invalidate_content_attention_on_term_change', 20, 0 );
	add_action( 'edited_term', 'smg_invalidate_content_attention_on_term_change', 20, 0 );
	add_action( 'delete_term', 'smg_invalidate_content_attention_on_term_change', 20, 0 );
	add_action( 'profile_update', 'smg_invalidate_content_attention_on_term_change', 20, 0 );
}

if ( ! function_exists( 'smg_get_content_attention_snapshot' ) ) {
	/**
	 * Builds a live, reusable snapshot of content items whose SEO metadata is incomplete.
	 *
	 * The dashboard and the Metadata SEO "Needs attention" filter consume the same
	 * snapshot so the headline count can always be traced to visible rows.
	 *
	 * @param bool $force_refresh Whether to ignore the short-lived cached snapshot.
	 * @return array<string,mixed>
	 */
	function smg_get_content_attention_snapshot( $force_refresh = false ) {
		$cache_key          = 'smg_content_attention_snapshot_v1';
		$integration        = smg_get_active_seo_integration();
		$meta_keys          = smg_get_seo_meta_keys( $integration );
		$active_post_types  = array_values( array_filter( array_map( 'sanitize_key', (array) smg_get_active_post_types() ), 'post_type_exists' ) );
		$archive_options    = array_values( array_map( 'sanitize_key', (array) smg_get_active_archive_options() ) );
		$signature          = md5( wp_json_encode( [ $integration, $active_post_types, $archive_options ] ) );

		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) && isset( $cached['signature'] ) && hash_equals( (string) $cached['signature'], $signature ) ) {
				return $cached;
			}
		}

		$post_issue_ids    = [];
		$archive_issue_uids = [];
		$total_fields      = 0;
		$filled_fields     = 0;
		$total_items       = 0;

		if ( ! empty( $meta_keys ) && ! empty( $active_post_types ) ) {
			$post_ids = get_posts(
				[
					'post_type'              => $active_post_types,
					'posts_per_page'         => -1,
					'post_status'            => [ 'publish', 'draft', 'pending', 'future', 'private' ],
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'meta_query'             => [ smg_get_noindex_meta_query() ],
				]
			);

			$total_items += count( $post_ids );
			foreach ( $post_ids as $post_id ) {
				$filled_for_post = 0;
				foreach ( $meta_keys as $clean_name => $db_key ) {
					++$total_fields;
					$value = smg_get_seo_meta_value( $post_id, $clean_name, $integration );
					if ( is_string( $value ) && '' !== trim( $value ) ) {
						++$filled_fields;
						++$filled_for_post;
					}
				}

				$score        = count( $meta_keys ) > 0 ? (int) round( ( $filled_for_post / count( $meta_keys ) ) * 100 ) : 100;
				$cached_score = get_post_meta( $post_id, '_smg_coverage_score', true );
				if ( '' === $cached_score || (int) $cached_score !== $score ) {
					update_post_meta( $post_id, '_smg_coverage_score', $score );
				}
				if ( $score < 100 ) {
					$post_issue_ids[] = (int) $post_id;
				}
			}
		}

		$archive_items = function_exists( 'smg_get_archive_items_for_admin' ) ? smg_get_archive_items_for_admin( 'archives' ) : [];
		foreach ( $archive_items as $archive_item ) {
			++$total_items;
			++$total_fields;
			$coverage = isset( $archive_item['coverage'] ) ? (int) $archive_item['coverage'] : 0;
			if ( $coverage >= 100 ) {
				++$filled_fields;
			} elseif ( ! empty( $archive_item['uid'] ) ) {
				$archive_issue_uids[] = sanitize_text_field( (string) $archive_item['uid'] );
			}
		}

		$snapshot = [
			'signature'             => $signature,
			'generated_at'          => time(),
			'post_issue_ids'        => array_values( array_unique( $post_issue_ids ) ),
			'archive_issue_uids'    => array_values( array_unique( $archive_issue_uids ) ),
			'content_issues'        => count( $post_issue_ids ),
			'archive_issues'        => count( $archive_issue_uids ),
			'items_with_issues'     => count( $post_issue_ids ) + count( $archive_issue_uids ),
			'total_fields'          => $total_fields,
			'filled_fields'         => $filled_fields,
			'total_items'           => $total_items,
			'coverage_percentage'   => $total_fields > 0 ? (int) round( ( $filled_fields / $total_fields ) * 100 ) : 100,
		];

		set_transient( $cache_key, $snapshot, 5 * MINUTE_IN_SECONDS );
		return $snapshot;
	}
}

function smg_get_seo_analysis_results() {
	$snapshot = smg_get_content_attention_snapshot( true );

	return [
		'coverage_percentage' => (int) $snapshot['coverage_percentage'],
		'posts_with_issues'   => (int) $snapshot['items_with_issues'],
		'content_issues'      => (int) $snapshot['content_issues'],
		'archive_issues'      => (int) $snapshot['archive_issues'],
		'total_posts'         => (int) $snapshot['total_items'],
	];
}

function smg_get_image_seo_analysis() {
	$query_args  = [
		'post_type'      => 'attachment',
		'post_mime_type' => smg_get_raster_image_mime_types(),
		'post_status'    => 'inherit',
		'posts_per_page' => -1,
	];
	$image_query = new WP_Query( $query_args );

	if ( 0 === $image_query->found_posts ) {
		return [
			'coverage_percentage' => 100,
			'images_with_issues'  => 0,
		];
	}

	$total_fields = 0;
	$filled_fields = 0;
	$images_with_issues = 0;
	$images_counted_for_issues = [];

	while ( $image_query->have_posts() ) {
		$image_query->the_post();
		$attachment_id = get_the_ID();

		$path = get_attached_file( $attachment_id );
		if ( ! $path || ! file_exists( $path ) ) {
			continue;
		}

		$fields_to_check = [ get_the_title( $attachment_id ), get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ), get_post_field( 'post_excerpt', $attachment_id ), get_post_field( 'post_content', $attachment_id ) ];
		foreach ( $fields_to_check as $field_value ) {
			$total_fields++;
			if ( ! empty( trim( $field_value ) ) ) {
				$filled_fields++;
			} else {
				if ( ! in_array( $attachment_id, $images_counted_for_issues, true ) ) {
					$images_with_issues++;
					$images_counted_for_issues[] = $attachment_id;
				}
			}
		}
	}
	wp_reset_postdata();

	if ( 0 === $total_fields ) {
		return [
			'coverage_percentage' => 100,
			'images_with_issues'  => 0,
		];
	}

	$coverage_percentage = round( ( $filled_fields / $total_fields ) * 100 );
	return [
		'coverage_percentage' => $coverage_percentage,
		'images_with_issues'  => $images_with_issues,
	];
}

function smg_calculate_coverage_for_post_id( $post_id, $keys = null ) {
	$integration = smg_get_active_seo_integration();
	$fields      = smg_normalize_seo_fields_to_check( $keys, $integration );
	$total_fields = count( $fields );
	if ( 0 === $total_fields ) {
		return 100;
	}
	$filled_fields = 0;
	foreach ( $fields as $clean_name => $db_key ) {
		$meta_value = smg_get_seo_meta_value( $post_id, $clean_name, $integration );
		if ( ! empty( trim( $meta_value ) ) ) {
			$filled_fields++;
		}
	}
	return round( ( $filled_fields / $total_fields ) * 100 );
}

function smg_get_display_coverage_for_post_id( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id <= 0 ) {
		return 0;
	}

	$cached_score = get_post_meta( $post_id, '_smg_coverage_score', true );
	$needs_recalc = ( '' === $cached_score || null === $cached_score );

	if ( ! $needs_recalc && 0 === (int) $cached_score ) {
		$metadata = smg_get_metadata_for_post_id( $post_id );
		foreach ( $metadata as $value ) {
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$needs_recalc = true;
				break;
			}
		}
	}

	if ( $needs_recalc ) {
		$live_score = smg_calculate_coverage_for_post_id( $post_id );
		update_post_meta( $post_id, '_smg_coverage_score', $live_score );
		return (int) $live_score;
	}

	return max( 0, min( 100, (int) $cached_score ) );
}

function smg_calculate_coverage_for_image_id( $attachment_id ) {
	$fields_to_check = [ get_the_title( $attachment_id ), get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ), get_post_field( 'post_excerpt', $attachment_id ), get_post_field( 'post_content', $attachment_id ) ];
	$total_fields    = count( $fields_to_check );
	if ( 0 === $total_fields ) {
		return 100;
	}
	$filled_fields = 0;
	foreach ( $fields_to_check as $field_value ) {
		if ( ! empty( trim( $field_value ) ) ) {
			$filled_fields++;
		}
	}
	return round( ( $filled_fields / $total_fields ) * 100 );
}

function smg_get_metadata_for_post_id( $post_id ) {
	$integration = smg_get_active_seo_integration();
	$keys        = smg_get_seo_meta_keys( $integration );
	$metadata    = [];
	foreach ( $keys as $clean_name => $db_key ) {
		$metadata[ $clean_name ] = smg_get_seo_meta_value( $post_id, $clean_name, $integration );
	}
	return $metadata;
}

function smg_save_metadata_for_post_id( $post_id, $metadata ) {
	global $wpdb;
	$integration = smg_get_active_seo_integration();
	$meta_keys   = smg_get_seo_meta_keys( $integration );

	if ( empty( $meta_keys ) ) {
		return;
	}

	foreach ( $metadata as $clean_name => $value ) {
		if ( isset( $meta_keys[ $clean_name ] ) ) {
			$db_key = $meta_keys[ $clean_name ];
			update_post_meta( $post_id, $db_key, sanitize_textarea_field( $value ) );
		}
	}

	$coverage_score = smg_calculate_coverage_for_post_id( $post_id, array_values( $meta_keys ) );
	update_post_meta( $post_id, '_smg_coverage_score', $coverage_score );
	smg_invalidate_content_attention_snapshot();

	if ( 'aioseo' === $integration ) {
		$aioseo_table_name = $wpdb->prefix . 'aioseo_posts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$aioseo_table_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $aioseo_table_name ) ) ) === $aioseo_table_name );

		if ( ! $aioseo_table_exists ) {
			return;
		}

		$aioseo_column_mapping = [
			'meta_title'          => 'title',
			'meta_description'    => 'description',
			'og_title'            => 'og_title',
			'og_description'      => 'og_description',
			'twitter_title'       => 'twitter_title',
			'twitter_description' => 'twitter_description',
		];

		$aioseo_data_to_save = [];
		foreach ( $metadata as $clean_name => $value ) {
			if ( isset( $aioseo_column_mapping[ $clean_name ] ) ) {
				$column_name                         = $aioseo_column_mapping[ $clean_name ];
				$aioseo_data_to_save[ $column_name ] = sanitize_textarea_field( $value );
			}
		}

		if ( ! empty( $aioseo_data_to_save ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row_exists = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$aioseo_table_name} WHERE post_id = %d", $post_id ) );

			if ( $row_exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $aioseo_table_name, $aioseo_data_to_save, [ 'post_id' => $post_id ] );
			} else {
				$aioseo_data_to_save['post_id'] = $post_id;
				$aioseo_data_to_save['created'] = current_time( 'mysql', true );
				$aioseo_data_to_save['updated'] = current_time( 'mysql', true );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->insert( $aioseo_table_name, $aioseo_data_to_save );
			}
		}
	}
}

/**
 * This function is for MANUAL saves (magic wand, modal, etc.)
 * It sets a global lock so that Autopilot doesn't interfere.
 *
 * @param int $attachment_id The ID of the attachment.
 * @param array $metadata The metadata array to save.
 * @return int The coverage score after saving.
 */
function smg_save_metadata_for_image_id( $attachment_id, $metadata ) {
	// 1. Set the "lock"
	global $smg_is_manual_saving;
	$smg_is_manual_saving = true;

	$update_args = [
		'ID'           => $attachment_id,
		'post_title'   => sanitize_text_field( $metadata['title'] ?? '' ),
		'post_excerpt' => sanitize_text_field( $metadata['caption'] ?? '' ),
		'post_content' => sanitize_textarea_field( $metadata['description'] ?? '' ),
	];

	// 2. Perform all updates.
	// The 'wp_update_attachment_metadata' hook will fire, but the global lock will stop it.
	wp_update_post( $update_args );
	update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $metadata['alt_text'] ?? '' ) );
	$coverage_score = smg_calculate_coverage_for_image_id( $attachment_id );
	update_post_meta( $attachment_id, '_smg_coverage_score', $coverage_score );
	update_post_meta( $attachment_id, '_smg_autopilot_processed', true ); // Mark as processed

	// 3. Remove the "lock"
	$smg_is_manual_saving = false;

	return $coverage_score;
}


function smg_get_image_context( $attachment_id ) {
	$context = [
		'post_title'   => '',
		'seo_keywords' => '',
	];
	if ( empty( $attachment_id ) || 'attachment' !== get_post_type( $attachment_id ) ) {
		return $context;
	}
	$parent_id = wp_get_post_parent_id( $attachment_id );
	if ( $parent_id ) {
		$parent_post = get_post( $parent_id );
		if ( $parent_post ) {
			$context['post_title'] = $parent_post->post_title;
			$integration           = smg_get_active_seo_integration();
			if ( 'yoast' === $integration && get_post_meta( $parent_id, '_yoast_wpseo_focuskw', true ) ) {
				$context['seo_keywords'] = get_post_meta( $parent_id, '_yoast_wpseo_focuskw', true );
			} elseif ( 'rankmath' === $integration && get_post_meta( $parent_id, 'rank_math_focus_keyword', true ) ) {
				$context['seo_keywords'] = get_post_meta( $parent_id, 'rank_math_focus_keyword', true );
			} elseif ( 'aioseo' === $integration && get_post_meta( $parent_id, '_aioseo_keywords', true ) ) {
				 $aioseo_kws = json_decode( get_post_meta( $parent_id, '_aioseo_keywords', true ), true );
				if ( ! empty( $aioseo_kws ) && is_array( $aioseo_kws ) ) {
					$keywords                = wp_list_pluck( $aioseo_kws, 'label' );
					$context['seo_keywords'] = implode( ', ', $keywords );
				}
			}
		}
	}
	return $context;
}

function smg_get_magic_wand_svg_icon() {
	return '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: middle; margin-top: -2px; margin-right: 2px;"><path d="m21.64 3.64-1.28-1.28a1.21 1.21 0 0 0-1.72 0L2.36 17.64a1.21 1.21 0 0 0 0 1.72l1.28 1.28a1.21 1.21 0 0 0 1.72 0L21.64 5.36a1.21 1.21 0 0 0 0-1.72Z"/><path d="m14 7 3 3"/><path d="M5 6v4"/><path d="M19 14v4"/><path d="M10 2v2"/><path d="M7 8H3"/><path d="M21 16h-4"/><path d="M11 3H9"/></svg>';
}

add_action( 'save_post', 'smg_update_word_count_meta', 10, 2 );
function smg_update_word_count_meta( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ! in_array( $post->post_type, smg_get_active_post_types(), true ) ) {
		return;
	}
	$word_count = str_word_count( wp_strip_all_tags( $post->post_content ) );
	update_post_meta( $post_id, '_smg_word_count', $word_count );
}

// =============================================================================
// PLUGIN INTEGRATIONS (HOOKS & FILTERS)
// =============================================================================

function smg_get_schema_output_mode() {
	$mode = apply_filters( 'smg_schema_output_mode', '' );
	if ( in_array( $mode, [ 'seo_plugin_integration', 'standalone', 'disabled' ], true ) ) {
		return $mode;
	}

	$active_integrations = function_exists( 'smg_get_active_seo_integrations' ) ? smg_get_active_seo_integrations() : [];
	return empty( $active_integrations ) ? 'standalone' : 'seo_plugin_integration';
}

function smg_schema_type_matches( $schema, $type ) {
	$schema_type = $schema['@type'] ?? '';
	if ( is_array( $schema_type ) ) {
		return in_array( $type, $schema_type, true );
	}

	return $schema_type === $type;
}

function smg_is_custom_schema_approved_for_output( $post_id ) {
	$state = get_post_meta( $post_id, '_smg_schema_state', true );

	if ( in_array( $state, [ 'draft', 'disabled' ], true ) ) {
		return false;
	}

	if ( 'approved' === $state ) {
		return true;
	}

	/*
	 * Legacy compatibility: schema saved before the Pro draft/approval workflow
	 * did not have a state meta. Keep valid legacy schema visible unless a site
	 * opts into stricter behavior with this filter.
	 */
	return (bool) apply_filters( 'smg_allow_legacy_schema_without_state', true, $post_id );
}

function smg_validate_schema_node_for_output( $schema ) {
	if ( ! is_array( $schema ) || empty( $schema['@type'] ) ) {
		return false;
	}

	if ( smg_schema_type_matches( $schema, 'FAQPage' ) ) {
		if ( empty( $schema['mainEntity'] ) || ! is_array( $schema['mainEntity'] ) ) {
			return false;
		}

		foreach ( $schema['mainEntity'] as $question ) {
			if ( empty( $question['name'] ) || empty( $question['acceptedAnswer']['text'] ) ) {
				return false;
			}
		}
	}

	if ( smg_schema_type_matches( $schema, 'HowTo' ) ) {
		if ( empty( $schema['step'] ) || ! is_array( $schema['step'] ) ) {
			return false;
		}
	}

	if ( smg_schema_type_matches( $schema, 'Product' ) ) {
		if ( empty( $schema['name'] ) ) {
			return false;
		}

		if ( empty( $schema['offers'] ) ) {
			return false;
		}

		$offers       = isset( $schema['offers'][0] ) ? $schema['offers'] : [ $schema['offers'] ];
		$valid_offers = [];
		foreach ( $offers as $offer ) {
			if ( is_array( $offer ) && ! empty( $offer['price'] ) && ! empty( $offer['priceCurrency'] ) && ! empty( $offer['availability'] ) ) {
				$valid_offers[] = $offer;
			}
		}

		if ( empty( $valid_offers ) ) {
			return false;
		}

		$schema['offers'] = 1 === count( $valid_offers ) ? $valid_offers[0] : $valid_offers;

		if ( isset( $schema['aggregateRating'] ) && ( empty( $schema['aggregateRating']['ratingValue'] ) || ( empty( $schema['aggregateRating']['reviewCount'] ) && empty( $schema['aggregateRating']['ratingCount'] ) ) ) ) {
			unset( $schema['aggregateRating'] );
		}

		if ( isset( $schema['review'] ) ) {
			$reviews       = isset( $schema['review'][0] ) ? $schema['review'] : [ $schema['review'] ];
			$valid_reviews = [];
			foreach ( $reviews as $review ) {
				if ( is_array( $review ) && ! empty( $review['reviewRating']['ratingValue'] ) && ! empty( $review['author']['name'] ) ) {
					$valid_reviews[] = $review;
				}
			}
			if ( empty( $valid_reviews ) ) {
				unset( $schema['review'] );
			} else {
				$schema['review'] = 1 === count( $valid_reviews ) ? $valid_reviews[0] : $valid_reviews;
			}
		}
	}

	return $schema;
}

function smg_validate_custom_schema_for_output( $custom_schema ) {
	if ( empty( $custom_schema ) ) {
		return false;
	}

	if ( is_string( $custom_schema ) ) {
		$custom_schema = json_decode( trim( $custom_schema ), true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $custom_schema ) ) {
			return false;
		}
	}

	if ( ! is_array( $custom_schema ) ) {
		return false;
	}

	if ( isset( $custom_schema['@graph'] ) && is_array( $custom_schema['@graph'] ) ) {
		$valid_graph = [];
		foreach ( $custom_schema['@graph'] as $node ) {
			$valid_node = smg_validate_schema_node_for_output( $node );
			if ( false !== $valid_node ) {
				$valid_graph[] = $valid_node;
			}
		}

		if ( empty( $valid_graph ) ) {
			return false;
		}

		$custom_schema['@graph'] = $valid_graph;
		return $custom_schema;
	}

	return smg_validate_schema_node_for_output( $custom_schema );
}

add_action( 'plugins_loaded', 'smg_setup_integrations' );
/**
 * Detects the active SEO plugin and adds the corresponding filters for the schema.
 */
function smg_setup_integrations() {
	$integration = smg_get_active_seo_integration();

	switch ( $integration ) {
		case 'yoast':
			add_filter( 'wpseo_metadesc', 'smg_filter_archive_meta_description', 20, 1 );
			add_filter( 'wpseo_schema_graph', 'smg_modify_yoast_schema_graph', 99, 2 );
			add_filter( 'wpseo_opengraph_image', 'smg_custom_og_image_for_yoast', 20, 1 );
			break;
		case 'rankmath':
			add_filter( 'rank_math/frontend/description', 'smg_filter_archive_meta_description', 20, 1 );
			add_filter( 'rank_math/json_ld', 'smg_modify_rank_math_schema', 99, 2 );
			add_filter( 'rank_math/opengraph/facebook/image', 'smg_custom_og_image_for_rank_math', 20, 2 );
			break;
		case 'aioseo':
			add_filter( 'aioseo_description', 'smg_filter_archive_meta_description', 20, 1 );
			add_filter( 'aioseo_meta_description', 'smg_filter_archive_meta_description', 20, 1 );
			add_filter( 'aioseo_frontend_description', 'smg_filter_archive_meta_description', 20, 1 );
			// AIOSEO expects graph class names here, not raw JSON-LD arrays. Keep its schema untouched in this hotfix.
			add_action( 'wp_head', 'smg_output_custom_og_image_tag', 5 );
			break;
	}
}

function smg_filter_archive_meta_description( $description ) {
	$archive_description = smg_get_current_archive_meta_description( false );
	if ( '' === $archive_description ) {
		return $description;
	}

	return $archive_description;
}

function smg_output_archive_meta_description() {
	if ( is_admin() ) {
		return;
	}

	$active_integrations = function_exists( 'smg_get_active_seo_integrations' ) ? smg_get_active_seo_integrations() : [];
	if ( ! empty( $active_integrations ) ) {
		return;
	}

	static $printed = false;
	if ( $printed ) {
		return;
	}

	$description = smg_get_current_archive_meta_description( false );
	if ( '' === $description ) {
		return;
	}

	$printed = true;
	echo "\n" . '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";
}
add_action( 'wp_head', 'smg_output_archive_meta_description', 1 );


function smg_modify_yoast_schema_graph( $graph_pieces, $context ) {
	if ( ! is_object( $context ) || ! property_exists( $context, 'id' ) || ! property_exists( $context, 'canonical' ) ) {
		return $graph_pieces;
	}

	$post_id = $context->id;
	if ( ! smg_is_custom_schema_approved_for_output( $post_id ) ) {
		return $graph_pieces;
	}

	$custom_schema = smg_validate_custom_schema_for_output( get_post_meta( $post_id, '_smg_custom_schema', true ) );

	if ( ! empty( $custom_schema ) && is_array( $custom_schema ) ) {
		$custom_schema['@id'] = $context->canonical . '#smg-schema';

		$main_piece_key = null;
		foreach ( $graph_pieces as $key => $piece ) {
			if ( isset( $piece['@type'] ) && in_array( $piece['@type'], [ 'Article', 'WebPage' ], true ) ) {
				$main_piece_key = $key;
				break;
			}
		}

		if ( null !== $main_piece_key && isset( $custom_schema['@type'] ) && $custom_schema['@type'] === $graph_pieces[ $main_piece_key ]['@type'] ) {
			$graph_pieces[ $main_piece_key ] = $custom_schema;
		} else {
			$graph_pieces[] = $custom_schema;
		}
	}

	return $graph_pieces;
}


function smg_modify_rank_math_schema( $data, $jsonld ) {
	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return $data;
	}

	if ( ! smg_is_custom_schema_approved_for_output( $post_id ) ) {
		return $data;
	}

	$custom_schema = smg_validate_custom_schema_for_output( get_post_meta( $post_id, '_smg_custom_schema', true ) );

	if ( ! empty( $custom_schema ) && is_array( $custom_schema ) ) {
		if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
			foreach ( $data['@graph'] as $key => $graph_piece ) {
				if ( isset( $graph_piece['@type'] ) && in_array( $graph_piece['@type'], [ 'Article', 'WebPage', 'NewsArticle' ], true ) ) {
					$data['@graph'][ $key ] = $custom_schema;
					return $data;
				}
			}
		}

		if ( ! isset( $data['@graph'] ) || ! is_array( $data['@graph'] ) ) {
			$data['@graph'] = [];
		}
		$data['@graph'][] = $custom_schema;
	}

	return $data;
}



// =============================================================================
// DEBUG & HELPER FUNCTIONS
// =============================================================================

/**
 * Checks if a text string is "readable" (not just random characters).
 * @param string $text The text to check.
 * @return bool True if readable, false otherwise.
 */
if ( ! function_exists( 'smg_is_human_readable' ) ) {
	function smg_is_human_readable( $text ) {
		if ( empty( $text ) || mb_strlen( $text ) < 3 ) {
			return false; // Too short
		}

		// Clean the text of common extensions, hyphens, etc. for analysis
		$text_to_check = preg_replace( '/\.[^.]+$/', '', $text ); // Remove extension
		$text_to_check = str_replace( [ '-', '_' ], ' ', $text_to_check ); // Replace hyphens with spaces
		$text_to_check = trim( $text_to_check );

		if ( empty( $text_to_check ) ) {
			return false;
		}

		// 1. Not just a number
		if ( preg_match( '/^\d+$/', $text_to_check ) ) {
			return false;
		}

		// 2. Not a hash or UUID
		if ( preg_match( '/^[a-f0-9]{8,}(-[a-f0-9]{4,}){3,}-[a-f0-9]{12,}$/i', $text_to_check ) ) {
			return false;
		}

		// 3. Not just a long string of characters without vowels (like 'g-RDpW-f')
		if ( preg_match( '/^[^aeiouAEIOU\s]{5,}$/', $text_to_check ) ) {
			return false;
		}

		// 4. Not a simple alphanumeric string that looks like a code (e.g. Ylh77d)
		if ( preg_match( '/^[a-z0-9]{5,10}$/i', $text_to_check ) && ! preg_match( '/[a-z]{3,}/i', $text_to_check ) ) {
			 return false;
		}

		// 5. Contains at least two letters (to filter "123-456")
		if ( ! preg_match( '/[a-zA-Z]{2,}/', $text_to_check ) ) {
			return false;
		}

		// 6. Known keywords that indicate readability
		if ( strpos( strtolower( $text_to_check ), 'elenco' ) !== false ||
			strpos( strtolower( $text_to_check ), 'dramaaddict' ) !== false ||
			strpos( strtolower( $text_to_check ), 'teaser' ) !== false ||
			strpos( strtolower( $text_to_check ), 'noticias' ) !== false ||
			strpos( strtolower( $text_to_check ), 'social' ) !== false ) {
			 return true;
		}

		return true;
	}
}


function smg_clean_ai_label( $text ) {
	return trim( preg_replace( '/\s+-\s+.*$/', '', $text ) );
}

function smg_log_to_file( $message, $label = '' ) {
	// Debug logging disabled for production.
	// This function is kept empty to prevent errors in other files that call it.
}



/**
 * Analyzes the content of a post to count internal and external links.
 */
function smg_count_links_in_content( $content ) {
	$internal_links = 0;
	$external_links = 0;

	$site_url = preg_replace( '#^https?://#', '', home_url() );

	if ( preg_match_all( '/<a\s[^>]*href=([\'"])(.*?)\1/', $content, $matches ) ) {
		foreach ( $matches[2] as $link ) {
			if ( empty( $link ) || strpos( $link, '#' ) === 0 ) {
				continue;
			}

			if ( strpos( $link, 'http' ) === false || strpos( $link, $site_url ) !== false ) {
				$internal_links++;
			} else {
				$external_links++;
			}
		}
	}

	return [
		'internal' => $internal_links,
		'external' => $external_links,
	];
}


function smg_update_link_counts_meta( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}
	if ( ! in_array( $post->post_type, smg_get_active_post_types(), true ) ) {
		return;
	}

	$link_counts = smg_count_links_in_content( $post->post_content );
	update_post_meta( $post_id, '_smg_internal_link_count', $link_counts['internal'] );
	update_post_meta( $post_id, '_smg_external_link_count', $link_counts['external'] );
}
add_action( 'save_post', 'smg_update_link_counts_meta', 10, 2 );

/**
 * Keeps SEO Magic's internal coverage data current whenever content changes.
 *
 * This makes new or edited content appear in the Metadata SEO screen without
 * requiring a manual "Analyze and Recalculate" run.
 */
function smg_update_content_scan_meta_on_save( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}

	if ( ! $post || ! in_array( $post->post_type, smg_get_active_post_types(), true ) ) {
		return;
	}

	if ( in_array( $post->post_status, [ 'auto-draft', 'trash' ], true ) ) {
		return;
	}

	$coverage_score = smg_calculate_coverage_for_post_id( $post_id );
	update_post_meta( $post_id, '_smg_coverage_score', $coverage_score );

	$word_count = str_word_count( wp_strip_all_tags( $post->post_content ) );
	update_post_meta( $post_id, '_smg_word_count', $word_count );

	$link_counts = smg_count_links_in_content( $post->post_content );
	update_post_meta( $post_id, '_smg_internal_link_count', $link_counts['internal'] );
	update_post_meta( $post_id, '_smg_external_link_count', $link_counts['external'] );

	$author_id = (int) $post->post_author;
	if ( $author_id > 0 && in_array( 'author', smg_get_active_archive_options(), true ) ) {
		update_user_meta( $author_id, '_smg_coverage_score', smg_calculate_coverage_for_author_id( $author_id ) );
	}
}
add_action( 'save_post', 'smg_update_content_scan_meta_on_save', 25, 2 );

function smg_update_term_scan_meta_on_change( $term_id, $tt_id = 0, $taxonomy = '' ) {
	$taxonomy = sanitize_key( (string) $taxonomy );
	if ( '' === $taxonomy || ! in_array( $taxonomy, smg_get_active_archive_taxonomies(), true ) ) {
		return;
	}

	update_term_meta( (int) $term_id, '_smg_coverage_score', smg_calculate_coverage_for_term_id( $term_id ) );
}
add_action( 'created_term', 'smg_update_term_scan_meta_on_change', 10, 3 );
add_action( 'edited_term', 'smg_update_term_scan_meta_on_change', 10, 3 );

function smg_update_author_scan_meta_on_change( $user_id ) {
	if ( ! in_array( 'author', smg_get_active_archive_options(), true ) ) {
		return;
	}

	update_user_meta( (int) $user_id, '_smg_coverage_score', smg_calculate_coverage_for_author_id( $user_id ) );
}
add_action( 'user_register', 'smg_update_author_scan_meta_on_change', 10, 1 );
add_action( 'profile_update', 'smg_update_author_scan_meta_on_change', 10, 1 );

function smg_update_image_scan_meta_on_change( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
		return;
	}

	$mime_type = get_post_mime_type( $attachment_id );
	if ( ! $mime_type || ! in_array( $mime_type, smg_get_raster_image_mime_types(), true ) ) {
		return;
	}

	update_post_meta( $attachment_id, '_smg_coverage_score', smg_calculate_coverage_for_image_id( $attachment_id ) );
}
add_action( 'add_attachment', 'smg_update_image_scan_meta_on_change', 20, 1 );
add_action( 'edit_attachment', 'smg_update_image_scan_meta_on_change', 20, 1 );

function smg_update_image_scan_meta_after_metadata_generation( $metadata, $attachment_id ) {
	smg_update_image_scan_meta_on_change( $attachment_id );
	return $metadata;
}
add_filter( 'wp_update_attachment_metadata', 'smg_update_image_scan_meta_after_metadata_generation', 120, 2 );


/**
 * Analyzes the SEO quality scores from the integrated SEO plugin.
 * NOW uses CACHE that is updated by the Site Health Audit.
 *
 * @param bool $force_recalc Force a recalculation instead of reading the cache.
 * @return array An array with counts for 'good', 'ok', 'poor', 'not_scored', and 'total'.
 */
function smg_get_seo_quality_analysis( $force_recalc = false ) {

	// Read from cache
	if ( ! $force_recalc ) {
		$cached_scores = get_option( 'smg_last_seo_quality_analysis' );
		if ( ! empty( $cached_scores ) && is_array( $cached_scores ) ) {
			return $cached_scores; // Return saved data
		}
	}
	// If no cache or forced recalculation, calculate everything again...
	global $wpdb;
	$integration         = smg_get_active_seo_integration();
	$post_types_to_check = smg_get_active_post_types();

	if ( empty( $post_types_to_check ) ) {
		return [
			'good'       => 0,
			'ok'         => 0,
			'poor'       => 0,
			'not_scored' => 0,
			'total'      => 0,
		];
	}

	// Exclude 'noindex' posts (Simple query, does not crash)
	$query_args = [
		'post_type'      => $post_types_to_check,
		'posts_per_page' => -1,
		'post_status'    => 'publish', // Only published posts for the score
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		'meta_query'     => [ smg_get_noindex_meta_query() ],
	];
	$posts      = get_posts( $query_args );

	// PHP filtering for AIOSEO
	$final_posts_to_process = [];
	if ( 'aioseo' === $integration && function_exists( 'smg_is_post_noindex' ) ) {
		foreach ( $posts as $post ) {
			if ( ! smg_is_post_noindex( $post->ID, $integration ) ) {
				$final_posts_to_process[] = $post;
			}
		}
	} else {
		$final_posts_to_process = $posts;
	}

	$results = [
		'good'       => 0,
		'ok'         => 0,
		'poor'       => 0,
		'not_scored' => 0,
		'total'      => count( $final_posts_to_process ),
	];
	if ( empty( $final_posts_to_process ) ) {
		update_option( 'smg_last_seo_quality_analysis', $results ); // Save empty result
		return $results;
	}

	foreach ( $final_posts_to_process as $post ) { // Loop modified
		$score = null;
		if ( 'aioseo' === $integration ) {
			$table_name = $wpdb->prefix . 'aioseo_posts';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) ) === $table_name ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$score = $wpdb->get_var( $wpdb->prepare( "SELECT seo_score FROM $table_name WHERE post_id = %d", $post->ID ) );
			}
		} else {
			$score_meta_key = '';
			if ( 'rankmath' === $integration ) {
				$score_meta_key = 'rank_math_seo_score';
			} elseif ( 'yoast' === $integration ) {
				$score_meta_key = '_yoast_wpseo_linkdex';
			}
			if ( $score_meta_key ) {
				$score_value = get_post_meta( $post->ID, $score_meta_key, true );
				if ( '' !== $score_value ) {
					$score = $score_value;
				}
			}
		}

		if ( null === $score || '' === $score ) {
			$results['not_scored']++;
			continue;
		}

		$score = intval( $score );

		if ( $score >= 81 ) {
			$results['good']++;
		} elseif ( $score >= 51 ) {
			$results['ok']++;
		} else {
			$results['poor']++;
		}
	}

	update_option( 'smg_last_seo_quality_analysis', $results ); // Save new results
	return $results;
}



/**
 * Analyzes content to find posts with zero internal links.
 */
function smg_get_autolinking_analysis() {
	$post_types_to_check = smg_get_active_post_types();
	if ( empty( $post_types_to_check ) ) {
		return [
			'posts_needing_links' => 0,
			'total_posts'         => 0,
		];
	}

	$posts = get_posts( [
		'post_type'      => $post_types_to_check,
		'posts_per_page' => -1,
		'post_status'    => 'publish',
		'fields'         => 'ids',
	] );

	if ( empty( $posts ) ) {
		return [
			'posts_needing_links' => 0,
			'total_posts'         => 0,
		];
	}

	$posts_needing_links = 0;
	foreach ( $posts as $post_id ) {
		$count = get_post_meta( $post_id, '_smg_internal_link_count', true );
		if ( '' === $count || 0 === intval( $count ) ) {
			$posts_needing_links++;
		}
	}

	return [
		'posts_needing_links' => $posts_needing_links,
		'total_posts'         => count( $posts ),
	];
}


// =============================================================================
// AIOSEO COMPATIBILITY FIX: CUSTOM SCHEMA INJECTION
// =============================================================================

/**
 * Filters the AIOSEO schema graphs.
 */
function smg_modify_aioseo_schema_graph( $graphs ) {
	// AIOSEO's `aioseo_schema_graphs` filter expects graph class names. Returning JSON-LD arrays causes PHP warnings.
	return $graphs;
}

/**
 * Directly outputs the custom schema to the wp_head action.
 */
function smg_output_custom_schema_to_head() {
	if ( ! is_singular() ) {
		return;
	}

	$schema_output_mode  = smg_get_schema_output_mode();
	$active_integrations = function_exists( 'smg_get_active_seo_integrations' ) ? smg_get_active_seo_integrations() : [];

	/*
	 * AIOSEO does not accept raw JSON-LD arrays through its schema graph filter.
	 * If SEO Magic kept waiting for an integration filter here, approved custom
	 * schema was saved in the admin but never printed on the frontend. Keep AIOSEO
	 * untouched and print the approved SEO Magic schema as a separate JSON-LD block.
	 */
	$allow_aioseo_standalone_schema = ( 'seo_plugin_integration' === $schema_output_mode && in_array( 'aioseo', $active_integrations, true ) );

	if ( 'standalone' !== $schema_output_mode && ! $allow_aioseo_standalone_schema ) {
		return;
	}

	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return;
	}

	if ( ! smg_is_custom_schema_approved_for_output( $post_id ) ) {
		return;
	}

	$custom_schema = smg_validate_custom_schema_for_output( get_post_meta( $post_id, '_smg_custom_schema', true ) );
	if ( empty( $custom_schema ) ) {
		return;
	}

	$json_ld = wp_json_encode( $custom_schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

	if ( empty( $json_ld ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "\n<script type=\"application/ld+json\" class=\"smg-custom-schema\">" . $json_ld . "</script>\n";
}
add_action( 'wp_head', 'smg_output_custom_schema_to_head', 1 );

/**
 * Filters the Open Graph image for Yoast SEO.
 */
function smg_custom_og_image_for_yoast( $image_url ) {
	if ( is_singular() ) {
		$post_id            = get_the_ID();
		$custom_og_image_id = get_post_meta( $post_id, '_smg_og_image_id', true );
		if ( ! empty( $custom_og_image_id ) ) {
			$custom_image_url = wp_get_attachment_image_url( $custom_og_image_id, 'large' );
			if ( $custom_image_url ) {
				return $custom_image_url;
			}
		}
	}
	return $image_url;
}

/**
 * Filters the Open Graph image for Rank Math.
 */
function smg_custom_og_image_for_rank_math( $image_url, $object = null ) {
	if ( is_singular() ) {
		$post_id = get_the_ID();
		if ( $post_id ) {
			 $custom_og_image_id = get_post_meta( $post_id, '_smg_og_image_id', true );
			if ( ! empty( $custom_og_image_id ) ) {
				$custom_image_url = wp_get_attachment_image_url( $custom_og_image_id, 'large' );
				if ( $custom_image_url ) {
					return $custom_image_url;
				}
			}
		}
	}
	return $image_url;
}

/**
 * Directly outputs the Open Graph tags for the custom image.
 */
function smg_output_custom_og_image_tag() {
	if ( ! is_singular() ) {
		return;
	}

	$post_id = get_the_ID();
	if ( ! $post_id ) {
		return;
	}

	$custom_og_image_id = get_post_meta( $post_id, '_smg_og_image_id', true );

	if ( empty( $custom_og_image_id ) ) {
		return;
	}

	$image_url = wp_get_attachment_image_url( $custom_og_image_id, 'large' );

	if ( $image_url ) {
		echo '<meta property="og:image" content="' . esc_url( $image_url ) . '" />' . "\n";

		if ( strpos( $image_url, 'https://' ) === 0 ) {
			echo '<meta property="og:image:secure_url" content="' . esc_url( $image_url ) . '" />' . "\n";
		}

		$image_meta = wp_get_attachment_metadata( $custom_og_image_id );
		if ( $image_meta ) {
			if ( isset( $image_meta['width'] ) ) {
				echo '<meta property="og:image:width" content="' . esc_attr( $image_meta['width'] ) . '" />' . "\n";
			}
			if ( isset( $image_meta['height'] ) ) {
				echo '<meta property="og:image:height" content="' . esc_attr( $image_meta['height'] ) . '" />' . "\n";
			}
			$mime_type = get_post_mime_type( $custom_og_image_id );
			if ( $mime_type ) {
				echo '<meta property="og:image:type" content="' . esc_attr( $mime_type ) . '" />' . "\n";
			}
		}

		 $alt_text = get_post_meta( $custom_og_image_id, '_wp_attachment_image_alt', true );
		if ( ! empty( $alt_text ) ) {
			echo '<meta property="og:image:alt" content="' . esc_attr( $alt_text ) . '" />' . "\n";
		}

		echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
		echo '<meta name="twitter:image" content="' . esc_url( $image_url ) . '" />' . "\n";
		if ( ! empty( $alt_text ) ) {
			echo '<meta name="twitter:image:alt" content="' . esc_attr( $alt_text ) . '" />' . "\n";
		}
	}

}

if ( ! function_exists( 'smg_fix_person_schema' ) ) {
	function smg_fix_person_schema( $schema ) {

		$fix_person_node = function ( array $node ) {

			// ... (the code for @language, jobTitle, and birthName remains the same) ...
			// 1) Deduplicate jobTitle... (existing code)
			if ( isset( $node['jobTitle'] ) ) {
				if ( is_array( $node['jobTitle'] ) ) {
					$titles = array_values( array_filter( array_map( 'trim', $node['jobTitle'] ) ) );
					if ( ! empty( $titles ) ) {
						$node['jobTitle'] = $titles[0];
						$extras           = array_slice( $titles, 1 );
						if ( ! empty( $extras ) ) {
							$has_occ = isset( $node['hasOccupation'] ) && is_array( $node['hasOccupation'] ) ? $node['hasOccupation'] : [];
							foreach ( $extras as $extra ) {
								$has_occ[] = [
									'@type' => 'Occupation',
									'name'  => $extra,
								];
							}
							$node['hasOccupation'] = $has_occ;
						}
					} else {
						unset( $node['jobTitle'] );
					}
				} else {
					$node['jobTitle'] = trim( (string) $node['jobTitle'] );
				}
			}

			// 2) birthName -> alternateName... (existing code)
			if ( isset( $node['birthName'] ) ) {
				$alts = [];
				if ( isset( $node['alternateName'] ) ) {
					$alts = is_array( $node['alternateName'] ) ? $node['alternateName'] : [ $node['alternateName'] ];
				}
				$birth = $node['birthName'];
				if ( is_array( $birth ) ) {
					foreach ( $birth as $bn ) {
						$bn = trim( (string) $bn );
						if ( '' !== $bn ) {
							$alts[] = $bn; }
					}
				} else {
					$bn = trim( (string) $birth );
					if ( '' !== $bn ) {
						$alts[] = $bn; }
				}
				$alts = array_values( array_unique( array_filter( $alts, 'strlen' ) ) );
				if ( ! empty( $alts ) ) {
					$node['alternateName'] = ( 1 === count( $alts ) ) ? $alts[0] : $alts;
				}
				unset( $node['birthName'] );
			}

			// 3) Unify and clean up works (knownFor, notableWork, subjectOf)
			$collect = [];
			if ( isset( $node['knownFor'] ) ) {
				$collect = array_merge( $collect, (array) $node['knownFor'] );
				unset( $node['knownFor'] );
			}
			if ( isset( $node['notableWork'] ) ) {
				$collect = array_merge( $collect, (array) $node['notableWork'] );
				unset( $node['notableWork'] );
			}
			if ( isset( $node['subjectOf'] ) ) { // Also collect subjectOf
				$collect = array_merge( $collect, (array) $node['subjectOf'] );
				unset( $node['subjectOf'] );
			}

			if ( ! empty( $collect ) ) {
				$subject_of         = [];
				$allowed_work_types = [ 'Article', 'Movie', 'TVSeries', 'CreativeWork', 'Book' ]; // Types that Google DOES understand

				foreach ( $collect as $obra ) {
					if ( is_array( $obra ) ) {
						$type = ! empty( $obra['@type'] ) ? $obra['@type'] : 'CreativeWork';

						// If the type is not one of the allowed ones (e.g., MusicVideo), force it to CreativeWork
						if ( ! in_array( $type, $allowed_work_types, true ) ) {
							$type = 'CreativeWork';
						}

						$item = [ '@type' => $type ];
						if ( ! empty( $obra['name'] ) ) {
							$item['name'] = (string) $obra['name']; }
						if ( ! empty( $obra['url'] ) ) {
							$item['url'] = esc_url_raw( $obra['url'] ); }
						if ( ! empty( $obra['sameAs'] ) ) {
							$item['sameAs'] = esc_url_raw( $obra['sameAs'] ); }
						$subject_of[] = $item;
					} else {
						$title = trim( (string) $obra );
						if ( '' !== $title ) {
							$subject_of[] = [
								'@type' => 'CreativeWork',
								'name'  => $title,
							];
						}
					}
				}
				if ( ! empty( $subject_of ) ) {
					$node['subjectOf'] = $subject_of; } // Save everything in subjectOf
			}

			// 4) Eliminate the 'award' property
			if ( isset( $node['award'] ) ) {
				unset( $node['award'] );
			}

			return $node;
		};

		// ... (the rest of the $normalize function remains the same) ...
		$normalize = function ( $any ) use ( $fix_person_node, &$normalize ) {
			if ( is_array( $any ) && isset( $any['@type'] ) ) {
				$type      = $any['@type'];
				$is_person = ( is_string( $type ) && 'Person' === $type )
						  || ( is_array( $type ) && in_array( 'Person', $type, true ) );
				if ( $is_person ) {
					return $fix_person_node( $any );
				}
			}
			if ( is_array( $any ) && isset( $any['@graph'] ) && is_array( $any['@graph'] ) ) {
				$graph = [];
				foreach ( $any['@graph'] as $piece ) {
					$graph[] = is_array( $piece ) ? $normalize( $piece ) : $piece;
				}
				$any['@graph'] = $graph;
				return $any;
			}
			return $any;
		};

		return $normalize( $schema );
	}
}


/**
 * Hooks into the upload of a new attachment.
 *
 * @param int $attachment_id The ID of the attachment.
 */
function smg_autopilot_handle_image_upload( $attachment_id ) {
	// 1. Check for global lock. If manually saving, do nothing.
	global $smg_is_manual_saving;
	if ( ! empty( $smg_is_manual_saving ) && true === $smg_is_manual_saving ) {
		return;
	}

	// Check if it's a handled image type
	$mime_type    = get_post_mime_type( $attachment_id );
	$raster_mimes = smg_get_raster_image_mime_types();
	if ( ! $mime_type || ! in_array( $mime_type, $raster_mimes, true ) ) {
		return;
	}

	// Load options and check if the function is enabled
	$options                      = get_option( 'smg_settings', [] );
	$is_master_enabled            = ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
	$is_upload_generation_enabled = ! empty( $options['autopilot_image_upload_generation'] ) && 'on' === $options['autopilot_image_upload_generation'];

	if ( ! $is_master_enabled || ! $is_upload_generation_enabled ) {
		return;
	}

	smg_log_to_file( "Autopilot: Starting metadata generation for new image ID {$attachment_id}.", 'Autopilot Upload' );

	$result = smg_generate_metadata_for_image( $attachment_id );

	if ( is_wp_error( $result ) ) {
		smg_log_to_file( "Autopilot: Error generating metadata for ID {$attachment_id}. Error: " . $result->get_error_message(), 'Autopilot Upload Error' );
		return;
	}

	update_post_meta( $attachment_id, '_smg_autopilot_processed', true );
	smg_save_metadata_for_image_id( $attachment_id, $result );
	smg_log_to_file( "Autopilot: Metadata successfully generated and saved for ID {$attachment_id}.", 'Autopilot Upload Success' );
}
add_action( 'add_attachment', 'smg_autopilot_handle_image_upload', 10, 1 );


/**
 * Hooks into metadata generation when an image is updated.
 *
 * @param array $metadata The attachment metadata array.
 * @param int $attachment_id The ID of the attachment.
 * @return array The filtered metadata array.
 */
function smg_autopilot_handle_image_update( $metadata, $attachment_id ) {
	// 1. Check the global lock. If manually saving, do nothing.
	global $smg_is_manual_saving;
	if ( ! empty( $smg_is_manual_saving ) && true === $smg_is_manual_saving ) {
		return $metadata; // Stop loop: manual save in progress.
	}

	// Check 2: Did we just process it?
	if ( get_post_meta( $attachment_id, '_smg_autopilot_processed', true ) ) {
		delete_post_meta( $attachment_id, '_smg_autopilot_processed' );
		return $metadata;
	}

	// Check 3: Is Autopilot enabled?
	$options                      = get_option( 'smg_settings', [] );
	$is_master_enabled            = ! empty( $options['autopilot_enabled'] ) && 'on' === $options['autopilot_enabled'];
	$is_upload_generation_enabled = ! empty( $options['autopilot_image_upload_generation'] ) && 'on' === $options['autopilot_image_upload_generation'];

	if ( ! $is_master_enabled || ! $is_upload_generation_enabled ) {
		return $metadata; // Autopilot disabled
	}

	// Check 4: Is it a valid image?
	$mime_type    = get_post_mime_type( $attachment_id );
	$raster_mimes = smg_get_raster_image_mime_types();
	if ( ! $mime_type || ! in_array( $mime_type, $raster_mimes, true ) ) {
		return $metadata; // Not a raster image
	}

	// Mark as processed BEFORE calling the AI
	update_post_meta( $attachment_id, '_smg_autopilot_processed', true );

	$result = smg_generate_metadata_for_image( $attachment_id );

	if ( is_wp_error( $result ) ) {
		smg_log_to_file( "Autopilot (update): Error generating metadata for ID {$attachment_id}. Error: " . $result->get_error_message(), 'Autopilot Upload Error' );
		return $metadata;
	}

	// Save data (without calling the main save function to prevent loops)
	$update_args = [
		'ID'           => $attachment_id,
		'post_title'   => sanitize_text_field( $result['title'] ?? '' ),
		'post_excerpt' => sanitize_text_field( $result['caption'] ?? '' ),
		'post_content' => sanitize_textarea_field( $result['description'] ?? '' ),
	];

	wp_update_post( $update_args );
	update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $result['alt_text'] ?? '' ) );
	$coverage_score = smg_calculate_coverage_for_image_id( $attachment_id );
	update_post_meta( $attachment_id, '_smg_coverage_score', $coverage_score );

	smg_log_to_file( "Autopilot (update): Metadata successfully generated and saved for ID {$attachment_id}.", 'Autopilot Upload Success' );

	return $metadata;
}
add_filter( 'wp_update_attachment_metadata', 'smg_autopilot_handle_image_update', 99, 2 );


/**
 * Returns an array of stopwords for a given language code.
 *
 * @param string $lang_code The language code (e.g., 'es', 'en', 'fr').
 * @return array The list of stopwords.
 */
if ( ! function_exists( 'smg_get_stopwords_for_language' ) ) {
	function smg_get_stopwords_for_language( $lang_code = 'en' ) {
		$stopwords = [];

		// English stopwords (basic)
		$stopwords['en'] = [
			'a',
			'an',
			'and',
			'are',
			'as',
			'at',
			'be',
			'by',
			'for',
			'from',
			'has',
			'he',
			'in',
			'is',
			'it',
			'its',
			'of',
			'on',
			'that',
			'the',
			'to',
			'was',
			'were',
			'will',
			'with',
			'what',
			'who',
			'when',
			'where',
			'why',
			'how',
		];

		// Spanish stopwords (basic)
		$stopwords['es'] = [
			'a',
			'un',
			'una',
			'el',
			'la',
			'los',
			'las',
			'de',
			'del',
			'en',
			'y',
			'o',
			'con',
			'por',
			'para',
			'su',
			'sus',
			'que',
			'se',
			'es',
			'no',
			'al',
			'lo',
			'como',
			'más',
			'pero',
			'le',
			'ya',
			'este',
			'esta',
			'estos',
			'estas',
			'son',
			'del',
		];

		// French stopwords (basic)
		$stopwords['fr'] = [
			'a',
			'la',
			'le',
			'les',
			'de',
			'des',
			'du',
			'en',
			'et',
			'est',
			'pour',
			'par',
			'que',
			'qui',
			'sur',
			'un',
			'une',
		];

		// German stopwords (basic)
		$stopwords['de'] = [
			'ein',
			'eine',
			'einer',
			'eines',
			'am',
			'an',
			'auf',
			'aus',
			'bei',
			'das',
			'der',
			'die',
			'des',
			'dem',
			'den',
			'dass',
			'daß',
			'du',
			'er',
			'es',
			'für',
			'im',
			'in',
			'ist',
			'mit',
			'nach',
			'sind',
			'und',
			'von',
			'zu',
			'wie',
		];

		// Italian stopwords (basic)
		$stopwords['it'] = [
			'a',
			'ad',
			'al',
			'allo',
			'che',
			'chi',
			'ci',
			'con',
			'da',
			'dal',
			'dalla',
			'dalle',
			'degli',
			'del',
			'dell',
			'dello',
			'di',
			'e',
			'è',
			'ed',
			'gli',
			'i',
			'il',
			'in',
			'la',
			'le',
			'lo',
			'ma',
			'ne',
			'nel',
			'nella',
			'no',
			'non',
			'o',
			'per',
			'se',
			'su',
			'un',
			'una',
		];

		// Portuguese stopwords (basic)
		$stopwords['pt'] = [
			'a',
			'ao',
			'aos',
			'as',
			'com',
			'da',
			'das',
			'de',
			'do',
			'dos',
			'e',
			'em',
			'entre',
			'esta',
			'este',
			'na',
			'nas',
			'no',
			'nos',
			'o',
			'os',
			'ou',
			'para',
			'por',
			'que',
			'se',
			'sem',
			'sob',
			'sobre',
			'seu',
			'seus',
			'sua',
			'suas',
			'um',
			'uma',
		];

		// Croatian stopwords (basic)
		$stopwords['hr'] = [
			'a',
			'ali',
			'bez',
			'bi',
			'bio',
			'biti',
			'će',
			'ćemo',
			'ćeš',
			'da',
			'do',
			'ga',
			'ih',
			'ili',
			'iz',
			'ja',
			'je',
			'jedan',
			'jer',
			'još',
			'kao',
			'koja',
			'koje',
			'koji',
			'kroz',
			'li',
			'me',
			'mi',
			'na',
			'nad',
			'ne',
			'nego',
			'no',
			'o',
			'od',
			'on',
			'ona',
			'oni',
			'ovo',
			'po',
			'pod',
			'prema',
			'pri',
			's',
			'sa',
			'sam',
			'se',
			'si',
			'smo',
			'su',
			'te',
			'to',
			'u',
			'uz',
			'vam',
			'vas',
			'za',
			'zbog',
		];

		// Returns the list for the requested language, or English if not found.
		return $stopwords[ $lang_code ] ?? $stopwords['en'];
	}
}

/**
 * Returns the meta_query array to exclude 'noindex' posts
 * based on the active SEO integration.
 *
 * @return array The meta_query array.
 */
if ( ! function_exists( 'smg_get_noindex_meta_query' ) ) {
	function smg_get_noindex_meta_query() {
		$integration = smg_get_active_seo_integration();

		$key     = '_yoast_wpseo_meta-robots-noindex'; // Default for Yoast
		$value   = '1';
		$compare = '!=';

		if ( 'aioseo' === $integration ) {
			$key     = '_aioseo_robots_noindex';
			$value   = '1'; // AIOSEO uses '1' for noindex
			$compare = '!=';
		} elseif ( 'rankmath' === $integration ) {
			$key     = 'rank_math_robots';
			$value   = 'noindex';
			$compare = 'NOT LIKE'; // Rank Math uses an array, 'NOT LIKE' is safer
		}

		// This query is simple and does not crash.
		// Although not perfect for AIOSEO, we will filter it in PHP.
		return [
			'relation' => 'OR',
			[
				'key'     => $key,
				'compare' => 'NOT EXISTS',
			],
			[
				'key'     => $key,
				'value'   => $value,
				'compare' => $compare,
			],
		];
	}
}


/**
 * Checks if a post is 'noindex' according to the active SEO plugin.
 * This is a PHP-level check that is more reliable than a meta_query.
 *
 * @param int $post_id The post ID.
 * @param string $integration The active integration ('aioseo', 'yoast', 'rankmath').
 * @return bool True if the post is 'noindex', false otherwise.
 */
if ( ! function_exists( 'smg_is_post_noindex' ) ) {
	function smg_is_post_noindex( $post_id, $integration ) {

		if ( 'aioseo' === $integration ) {
			// AIOSEO is complex and depends on its global settings.
			// The most reliable way is to use its internal API if it exists.
			if ( function_exists( 'aioseo' ) ) {
				try {
					// getMetaData consolidates post settings AND global settings.
					$meta_data = aioseo()->meta->metaData->getMetaData( $post_id );
					if ( $meta_data && ! empty( $meta_data->robots_noindex ) ) {
						return true; // AIOSEO (global or per-post) says NOINDEX
					}
					if ( $meta_data && isset( $meta_data->robots_default ) && ! $meta_data->robots_default && empty( $meta_data->robots_noindex ) ) {
						 return false; // Per-post is INDEX (noindex is empty)
					}
					if ( $meta_data && ! empty( $meta_data->robots_default ) ) {
						 return false; // Uses default, and the line above did not detect noindex.
					}
				} catch ( Exception $e ) {
					// Fail silently if AIOSEO is not ready
				}
			}

			// Fallback if the AIOSEO API fails or doesn't exist:
			// Check only the post meta (less accurate, but safe)
			if ( '0' === get_post_meta( $post_id, '_aioseo_robots_default', true ) || 0 === get_post_meta( $post_id, '_aioseo_robots_default', true ) ) {
				if ( '1' === get_post_meta( $post_id, '_aioseo_robots_noindex', true ) || true === get_post_meta( $post_id, '_aioseo_robots_noindex', true ) ) {
					return true; // Per-post setting is NOINDEX
				}
			}
			// If it uses default (default='1' or key doesn't exist), we can't know for sure
			// without the API, so we assume INDEX to avoid false positives.
			return false;

		} elseif ( 'rankmath' === $integration ) {
			$robots = get_post_meta( $post_id, 'rank_math_robots', true );
			if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
				return true;
			}
		} else { // Yoast (default)
			if ( '1' === get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
				return true;
			}
		}

		return false;
	}
}
