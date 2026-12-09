<?php
/**
 * Very Basic SEO: Redirects.
 *
 * Handling shared by the plugin's redirects.
 *
 * Temporary redirects are redirected with a 302 status and the
 * `X-Robots-Tag: noindex, follow` header. A redirect is marked as temporary by
 * recording its URL with `pending_temporary_redirect_url()` before
 * `wp_redirect()` is called. This allows the status of redirects performed by
 * WordPress Core's `redirect_canonical()`, which uses a 301 status, to be
 * modified via its `redirect_canonical` filter.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the redirect functionality.
 */
function bootstrap() {
	add_filter( 'wp_redirect_status', __NAMESPACE__ . '\\filter_temporary_redirect_status', 10, 2 );

	OutOfRange\bootstrap();
	FileNotFoundGuesses\bootstrap();
}

/**
 * Get or set the URL of a pending temporary redirect.
 *
 * Recorded before `wp_redirect()` is called for temporary redirects, whether
 * by Core's `redirect_canonical()` or by the plugin, so the redirect can be
 * identified in `filter_temporary_redirect_status()`.
 *
 * @param string|false|null $url Optional. URL to record, false to clear. Default null to get the URL.
 * @return string|false The recorded URL, false if none is recorded.
 */
function pending_temporary_redirect_url( $url = null ) {
	static $recorded_url = false;

	if ( null !== $url ) {
		$recorded_url = $url;
	}

	return $recorded_url;
}

/**
 * Get or set the location of the current temporary redirect.
 *
 * Set by `filter_temporary_redirect_status()` for each redirect, the
 * sanitized location of a temporary redirect or false for other redirects.
 *
 * @param string|false|null $location Optional. Location to record, false to clear. Default null to get the location.
 * @return string|false The recorded location, false if none is recorded.
 */
function current_temporary_redirect_location( $location = null ) {
	static $recorded_location = false;

	if ( null !== $location ) {
		$recorded_location = $location;
	}

	return $recorded_location;
}

/**
 * Get the additional headers sent with a redirect.
 *
 * Temporary redirects are sent with an `X-Robots-Tag: noindex, follow`
 * header. Other redirects are sent without additional headers.
 *
 * @param int    $status   The HTTP status code.
 * @param string $location The sanitized redirect location.
 * @return string[] Header values keyed by header name.
 */
function get_redirect_headers( $status, $location ) {
	$temporary_location = current_temporary_redirect_location();

	if ( 302 !== (int) $status || ! $temporary_location || $temporary_location !== $location ) {
		return array();
	}

	return array(
		'X-Robots-Tag' => 'noindex, follow',
	);
}

/**
 * Send additional redirect headers.
 *
 * Headers are not sent if output has started.
 *
 * @param string[] $headers Header values keyed by header name.
 */
function send_redirect_headers( $headers ) {
	if ( headers_sent() ) {
		return;
	}

	foreach ( $headers as $name => $value ) {
		header( "{$name}: {$value}" );
	}
}

/**
 * Modify the status of temporary redirects to 302 and send additional headers.
 *
 * @param int    $status   The HTTP status code.
 * @param string $location The redirect location.
 * @return int The modified HTTP status code.
 */
function filter_temporary_redirect_status( $status, $location ) {
	// Reset for each redirect.
	current_temporary_redirect_location( false );

	$recorded_url = pending_temporary_redirect_url();

	if ( ! $recorded_url || $recorded_url !== $location ) {
		return $status;
	}

	// Each recorded redirect only applies once.
	pending_temporary_redirect_url( false );

	// `wp_redirect()` sanitizes the location after applying this filter.
	$location = wp_sanitize_redirect( $location );
	current_temporary_redirect_location( $location );
	send_redirect_headers( get_redirect_headers( 302, $location ) );

	return 302;
}

/**
 * Remove the query string and fragment from a URL.
 *
 * @param string $url The URL.
 * @return string The URL without the query string and fragment.
 */
function strip_query_and_fragment( $url ) {
	return preg_replace( '/[?#].*$/', '', $url );
}
