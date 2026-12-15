<?php
/**
 * SEO Magic core module: Languages.
 *
 * Supported generation languages and site-language resolution.
 *
 * @package SeoMagico
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'smg_get_supported_generation_languages' ) ) {
	function smg_get_supported_generation_languages( $localized = false ) {
		return [
		'af' => $localized ? __( 'Afrikaans', 'seo-magico' ) : 'Afrikaans',
		'sq' => $localized ? __( 'Albanian', 'seo-magico' ) : 'Albanian',
		'am' => $localized ? __( 'Amharic', 'seo-magico' ) : 'Amharic',
		'ar' => $localized ? __( 'Arabic', 'seo-magico' ) : 'Arabic',
		'hy' => $localized ? __( 'Armenian', 'seo-magico' ) : 'Armenian',
		'az' => $localized ? __( 'Azerbaijani', 'seo-magico' ) : 'Azerbaijani',
		'eu' => $localized ? __( 'Basque', 'seo-magico' ) : 'Basque',
		'be' => $localized ? __( 'Belarusian', 'seo-magico' ) : 'Belarusian',
		'bn' => $localized ? __( 'Bengali', 'seo-magico' ) : 'Bengali',
		'bs' => $localized ? __( 'Bosnian', 'seo-magico' ) : 'Bosnian',
		'bg' => $localized ? __( 'Bulgarian', 'seo-magico' ) : 'Bulgarian',
		'ca' => $localized ? __( 'Catalan', 'seo-magico' ) : 'Catalan',
		'ceb' => $localized ? __( 'Cebuano', 'seo-magico' ) : 'Cebuano',
		'zh' => $localized ? __( 'Chinese', 'seo-magico' ) : 'Chinese',
		'zh-cn' => $localized ? __( 'Chinese (Simplified)', 'seo-magico' ) : 'Chinese (Simplified)',
		'zh-tw' => $localized ? __( 'Chinese (Traditional)', 'seo-magico' ) : 'Chinese (Traditional)',
		'co' => $localized ? __( 'Corsican', 'seo-magico' ) : 'Corsican',
		'hr' => $localized ? __( 'Croatian', 'seo-magico' ) : 'Croatian',
		'cs' => $localized ? __( 'Czech', 'seo-magico' ) : 'Czech',
		'da' => $localized ? __( 'Danish', 'seo-magico' ) : 'Danish',
		'nl' => $localized ? __( 'Dutch', 'seo-magico' ) : 'Dutch',
		'en' => $localized ? __( 'English', 'seo-magico' ) : 'English',
		'eo' => $localized ? __( 'Esperanto', 'seo-magico' ) : 'Esperanto',
		'et' => $localized ? __( 'Estonian', 'seo-magico' ) : 'Estonian',
		'fi' => $localized ? __( 'Finnish', 'seo-magico' ) : 'Finnish',
		'fr' => $localized ? __( 'French', 'seo-magico' ) : 'French',
		'fy' => $localized ? __( 'Frisian', 'seo-magico' ) : 'Frisian',
		'gl' => $localized ? __( 'Galician', 'seo-magico' ) : 'Galician',
		'ka' => $localized ? __( 'Georgian', 'seo-magico' ) : 'Georgian',
		'de' => $localized ? __( 'German', 'seo-magico' ) : 'German',
		'el' => $localized ? __( 'Greek', 'seo-magico' ) : 'Greek',
		'gu' => $localized ? __( 'Gujarati', 'seo-magico' ) : 'Gujarati',
		'ht' => $localized ? __( 'Haitian Creole', 'seo-magico' ) : 'Haitian Creole',
		'ha' => $localized ? __( 'Hausa', 'seo-magico' ) : 'Hausa',
		'haw' => $localized ? __( 'Hawaiian', 'seo-magico' ) : 'Hawaiian',
		'he' => $localized ? __( 'Hebrew', 'seo-magico' ) : 'Hebrew',
		'hi' => $localized ? __( 'Hindi', 'seo-magico' ) : 'Hindi',
		'hmn' => $localized ? __( 'Hmong', 'seo-magico' ) : 'Hmong',
		'hu' => $localized ? __( 'Hungarian', 'seo-magico' ) : 'Hungarian',
		'is' => $localized ? __( 'Icelandic', 'seo-magico' ) : 'Icelandic',
		'ig' => $localized ? __( 'Igbo', 'seo-magico' ) : 'Igbo',
		'id' => $localized ? __( 'Indonesian', 'seo-magico' ) : 'Indonesian',
		'ga' => $localized ? __( 'Irish', 'seo-magico' ) : 'Irish',
		'it' => $localized ? __( 'Italian', 'seo-magico' ) : 'Italian',
		'ja' => $localized ? __( 'Japanese', 'seo-magico' ) : 'Japanese',
		'jv' => $localized ? __( 'Javanese', 'seo-magico' ) : 'Javanese',
		'kn' => $localized ? __( 'Kannada', 'seo-magico' ) : 'Kannada',
		'kk' => $localized ? __( 'Kazakh', 'seo-magico' ) : 'Kazakh',
		'km' => $localized ? __( 'Khmer', 'seo-magico' ) : 'Khmer',
		'rw' => $localized ? __( 'Kinyarwanda', 'seo-magico' ) : 'Kinyarwanda',
		'ko' => $localized ? __( 'Korean', 'seo-magico' ) : 'Korean',
		'ku' => $localized ? __( 'Kurdish', 'seo-magico' ) : 'Kurdish',
		'ky' => $localized ? __( 'Kyrgyz', 'seo-magico' ) : 'Kyrgyz',
		'lo' => $localized ? __( 'Lao', 'seo-magico' ) : 'Lao',
		'la' => $localized ? __( 'Latin', 'seo-magico' ) : 'Latin',
		'lv' => $localized ? __( 'Latvian', 'seo-magico' ) : 'Latvian',
		'lt' => $localized ? __( 'Lithuanian', 'seo-magico' ) : 'Lithuanian',
		'lb' => $localized ? __( 'Luxembourgish', 'seo-magico' ) : 'Luxembourgish',
		'mk' => $localized ? __( 'Macedonian', 'seo-magico' ) : 'Macedonian',
		'mg' => $localized ? __( 'Malagasy', 'seo-magico' ) : 'Malagasy',
		'ms' => $localized ? __( 'Malay', 'seo-magico' ) : 'Malay',
		'ml' => $localized ? __( 'Malayalam', 'seo-magico' ) : 'Malayalam',
		'mt' => $localized ? __( 'Maltese', 'seo-magico' ) : 'Maltese',
		'mi' => $localized ? __( 'Māori', 'seo-magico' ) : 'Māori',
		'mr' => $localized ? __( 'Marathi', 'seo-magico' ) : 'Marathi',
		'mn' => $localized ? __( 'Mongolian', 'seo-magico' ) : 'Mongolian',
		'my' => $localized ? __( 'Myanmar (Burmese)', 'seo-magico' ) : 'Myanmar (Burmese)',
		'ne' => $localized ? __( 'Nepali', 'seo-magico' ) : 'Nepali',
		'no' => $localized ? __( 'Norwegian', 'seo-magico' ) : 'Norwegian',
		'ny' => $localized ? __( 'Nyanja', 'seo-magico' ) : 'Nyanja',
		'or' => $localized ? __( 'Odia', 'seo-magico' ) : 'Odia',
		'ps' => $localized ? __( 'Pashto', 'seo-magico' ) : 'Pashto',
		'fa' => $localized ? __( 'Persian', 'seo-magico' ) : 'Persian',
		'pl' => $localized ? __( 'Polish', 'seo-magico' ) : 'Polish',
		'pt' => $localized ? __( 'Portuguese', 'seo-magico' ) : 'Portuguese',
		'pt-br' => $localized ? __( 'Portuguese (Brazil)', 'seo-magico' ) : 'Portuguese (Brazil)',
		'pt-pt' => $localized ? __( 'Portuguese (Portugal)', 'seo-magico' ) : 'Portuguese (Portugal)',
		'pa' => $localized ? __( 'Punjabi', 'seo-magico' ) : 'Punjabi',
		'ro' => $localized ? __( 'Romanian', 'seo-magico' ) : 'Romanian',
		'ru' => $localized ? __( 'Russian', 'seo-magico' ) : 'Russian',
		'sm' => $localized ? __( 'Samoan', 'seo-magico' ) : 'Samoan',
		'gd' => $localized ? __( 'Scottish Gaelic', 'seo-magico' ) : 'Scottish Gaelic',
		'sr' => $localized ? __( 'Serbian', 'seo-magico' ) : 'Serbian',
		'st' => $localized ? __( 'Sesotho', 'seo-magico' ) : 'Sesotho',
		'sn' => $localized ? __( 'Shona', 'seo-magico' ) : 'Shona',
		'sd' => $localized ? __( 'Sindhi', 'seo-magico' ) : 'Sindhi',
		'si' => $localized ? __( 'Sinhala', 'seo-magico' ) : 'Sinhala',
		'sk' => $localized ? __( 'Slovak', 'seo-magico' ) : 'Slovak',
		'sl' => $localized ? __( 'Slovenian', 'seo-magico' ) : 'Slovenian',
		'so' => $localized ? __( 'Somali', 'seo-magico' ) : 'Somali',
		'es' => $localized ? __( 'Spanish', 'seo-magico' ) : 'Spanish',
		'su' => $localized ? __( 'Sundanese', 'seo-magico' ) : 'Sundanese',
		'sw' => $localized ? __( 'Swahili', 'seo-magico' ) : 'Swahili',
		'sv' => $localized ? __( 'Swedish', 'seo-magico' ) : 'Swedish',
		'tl' => $localized ? __( 'Tagalog', 'seo-magico' ) : 'Tagalog',
		'tg' => $localized ? __( 'Tajik', 'seo-magico' ) : 'Tajik',
		'ta' => $localized ? __( 'Tamil', 'seo-magico' ) : 'Tamil',
		'tt' => $localized ? __( 'Tatar', 'seo-magico' ) : 'Tatar',
		'te' => $localized ? __( 'Telugu', 'seo-magico' ) : 'Telugu',
		'th' => $localized ? __( 'Thai', 'seo-magico' ) : 'Thai',
		'tr' => $localized ? __( 'Turkish', 'seo-magico' ) : 'Turkish',
		'tk' => $localized ? __( 'Turkmen', 'seo-magico' ) : 'Turkmen',
		'uk' => $localized ? __( 'Ukrainian', 'seo-magico' ) : 'Ukrainian',
		'ur' => $localized ? __( 'Urdu', 'seo-magico' ) : 'Urdu',
		'ug' => $localized ? __( 'Uyghur', 'seo-magico' ) : 'Uyghur',
		'uz' => $localized ? __( 'Uzbek', 'seo-magico' ) : 'Uzbek',
		'vi' => $localized ? __( 'Vietnamese', 'seo-magico' ) : 'Vietnamese',
		'cy' => $localized ? __( 'Welsh', 'seo-magico' ) : 'Welsh',
		'xh' => $localized ? __( 'Xhosa', 'seo-magico' ) : 'Xhosa',
		'yi' => $localized ? __( 'Yiddish', 'seo-magico' ) : 'Yiddish',
		'yo' => $localized ? __( 'Yoruba', 'seo-magico' ) : 'Yoruba',
		'zu' => $localized ? __( 'Zulu', 'seo-magico' ) : 'Zulu',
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

