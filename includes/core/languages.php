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

