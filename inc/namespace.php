<?php
/**
 * Very Basic SEO
 *
 * @package           VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

const PLUGIN_VERSION = '0.1.0';

/**
 * Bootstrap the plugin.
 */
function bootstrap() {
	Canonical\bootstrap();
	RelNavigation\bootstrap();
	MetaDescription\bootstrap();
	Titles\bootstrap();
	Robots\bootstrap();
	DataStore\bootstrap();
	Terms\bootstrap();
	Social\bootstrap();
	Schema\bootstrap();
	Sitemaps\bootstrap();
	Settings\bootstrap();
	Editor\bootstrap();
	Fields\bootstrap();
	Rest\bootstrap();
	Redirects\bootstrap();
	WPCLI\bootstrap();
}

/**
 * Prepare a URL for output in a tag, rejecting empty values.
 *
 * Empty values include null, false, empty and whitespace only strings,
 * non-strings and URLs that are emptied by escaping, eg `javascript:` URLs.
 *
 * @param mixed $url The URL.
 * @return string|false The trimmed URL, false if the URL is empty.
 */
function prepare_output_url( $url ) {
	if ( empty( $url ) || ! is_string( $url ) ) {
		return false;
	}

	$url = trim( $url );

	if ( '' === esc_url( $url ) ) {
		return false;
	}

	return $url;
}
