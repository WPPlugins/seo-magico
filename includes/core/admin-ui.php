<?php
/**
 * SEO Magic core module: Admin Ui.
 *
 * Tutorial URLs and lightweight admin translation helpers.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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
			'SEO Magic could not create a temporary image file.' => 'SEO Magic no pudo crear un archivo temporal para la imagen.',
			'This AVIF image could not be converted by the server. Enable AVIF support in Imagick or GD, or upload a JPEG, PNG or WebP copy.' => 'El servidor no pudo convertir esta imagen AVIF. Habilitá compatibilidad con AVIF en Imagick o GD, o subí una copia en JPEG, PNG o WebP.',
			'This image format could not be prepared for AI analysis. Try a JPEG, PNG or WebP image.' => 'Este formato de imagen no pudo prepararse para el análisis con IA. Probá con una imagen JPEG, PNG o WebP.',
			'SEO Magic could not resize this image for AI analysis.' => 'SEO Magic no pudo redimensionar esta imagen para analizarla con IA.',
			'SEO Magic could not convert this AVIF image to JPEG. Check that the server image library supports AVIF decoding.' => 'SEO Magic no pudo convertir esta imagen AVIF a JPEG. Revisá que la biblioteca de imágenes del servidor pueda decodificar AVIF.',
			'SEO Magic could not convert this image to a supported format.' => 'SEO Magic no pudo convertir esta imagen a un formato compatible.',
			'Could not read the converted image data.' => 'No se pudieron leer los datos de la imagen convertida.',
			'The image is still too large for AI analysis after optimization. Try a smaller JPEG, PNG or WebP copy.' => 'La imagen sigue siendo demasiado grande para analizarla con IA después de optimizarla. Probá con una copia JPEG, PNG o WebP más pequeña.',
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
			'SEO Magic standalone metadata is active.' => 'La metadata autónoma de SEO Magic está activa.',
			'No external SEO plugin is required. Metadata is saved by SEO Magic. If you activate a supported SEO plugin, its integration takes over; existing metadata is not copied automatically.' => 'No necesitás otro plugin SEO. SEO Magic guarda la metadata. Si activás un plugin SEO compatible, se utilizará su integración; no se copiarán automáticamente los datos existentes.',
			'You can edit and save metadata manually with SEO Magic or an active supported SEO integration. Connect and validate Gemini only to use AI generation.' => 'Podés editar y guardar la metadata manualmente con SEO Magic o una integración SEO compatible activa. Conectá y validá Gemini solo para generar con IA.',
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

