<?php
/**
 * Very Basic SEO: Redirects.
 *
 * Handling shared by the plugin's redirects.
 *
 * Speculative redirects are redirected with a 301 status and a `Cache-Control`
 * header capping the cache at a day. The 301 consolidates search engine
 * signals on to the destination, the capped cache allows the redirect to be
 * revised should the requested URL come to exist.
 *
 * A redirect is marked as speculative by recording its URL with
 * `pending_speculative_redirect_url()` before `wp_redirect()` is called. This
 * allows the redirects performed by WordPress Core's `redirect_canonical()` to
 * be identified via its `redirect_canonical` filter.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * The HTTP status code of a speculative redirect.
 */
const SPECULATIVE_REDIRECT_STATUS = 301;

/**
 * The number of seconds a speculative redirect may be cached for.
 */
const SPECULATIVE_REDIRECT_MAX_AGE = DAY_IN_SECONDS;

/**
 * Bootstrap the redirect functionality.
 */
function bootstrap() {
	add_filter( 'wp_redirect_status', __NAMESPACE__ . '\\filter_speculative_redirect_status', 10, 2 );

	OutOfRange\bootstrap();
	FileNotFoundGuesses\bootstrap();
}

/**
 * Get or set the URL of a pending speculative redirect.
 *
 * Recorded before `wp_redirect()` is called for speculative redirects, whether
 * by Core's `redirect_canonical()` or by the plugin, so the redirect can be
 * identified in `filter_speculative_redirect_status()`.
 *
 * @param string|false|null $url Optional. URL to record, false to clear. Default null to get the URL.
 * @return string|false The recorded URL, false if none is recorded.
 */
function pending_speculative_redirect_url( $url = null ) {
	static $recorded_url = false;

	if ( null !== $url ) {
		$recorded_url = $url;
	}

	return $recorded_url;
}

/**
 * Get or set the location of the current speculative redirect.
 *
 * Set by `filter_speculative_redirect_status()` for each redirect, the
 * sanitized location of a speculative redirect or false for other redirects.
 *
 * @param string|false|null $location Optional. Location to record, false to clear. Default null to get the location.
 * @return string|false The recorded location, false if none is recorded.
 */
function current_speculative_redirect_location( $location = null ) {
	static $recorded_location = false;

	if ( null !== $location ) {
		$recorded_location = $location;
	}

	return $recorded_location;
}

/**
 * Get the additional headers sent with a redirect.
 *
 * Speculative redirects are sent with a `Cache-Control` header capping the
 * cache at `SPECULATIVE_REDIRECT_MAX_AGE`. Other redirects, including the
 * plugin's own permanent redirects and Core's, are sent without additional
 * headers.
 *
 * @param int    $status   The HTTP status code.
 * @param string $location The sanitized redirect location.
 * @return string[] Header values keyed by header name.
 */
function get_redirect_headers( $status, $location ) {
	$speculative_location = current_speculative_redirect_location();

	if ( SPECULATIVE_REDIRECT_STATUS !== (int) $status || ! $speculative_location || $speculative_location !== $location ) {
		return array();
	}

	return array(
		'Cache-Control' => 'max-age=' . SPECULATIVE_REDIRECT_MAX_AGE,
	);
}

/**
 * Send the additional headers of a redirect.
 *
 * The headers are the ones `get_redirect_headers()` gives for the redirect,
 * so a header is sent as the plugin built it rather than as a caller named
 * it.
 *
 * Nothing is sent if output has started.
 *
 * @param int    $status   The HTTP status code.
 * @param string $location The sanitized redirect location.
 */
function send_redirect_headers( $status, $location ) {
	if ( headers_sent() ) {
		return;
	}

	foreach ( get_redirect_headers( $status, $location ) as $name => $value ) {
		header( "{$name}: {$value}" );
	}
}

/**
 * Set the status of speculative redirects and send their additional headers.
 *
 * @param int    $status   The HTTP status code.
 * @param string $location The redirect location.
 * @return int The modified HTTP status code.
 */
function filter_speculative_redirect_status( $status, $location ) {
	// Reset for each redirect.
	current_speculative_redirect_location( false );

	$recorded_url = pending_speculative_redirect_url();

	if ( ! $recorded_url || $recorded_url !== $location ) {
		return $status;
	}

	// Each recorded redirect only applies once.
	pending_speculative_redirect_url( false );

	// `wp_redirect()` sanitizes the location after applying this filter.
	$location = wp_sanitize_redirect( $location );
	current_speculative_redirect_location( $location );
	send_redirect_headers( SPECULATIVE_REDIRECT_STATUS, $location );

	return SPECULATIVE_REDIRECT_STATUS;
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
