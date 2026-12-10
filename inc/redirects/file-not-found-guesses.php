<?php
/**
 * Very Basic SEO: 404 redirect guesses.
 *
 * WordPress Core's `redirect_guess_404_permalink()` guesses the URL of a 404
 * request from the requested slug and `redirect_canonical()` redirects to the
 * guess with a 301 status.
 *
 * - Guesses matching the requested slug exactly, eg after a post type or
 *   permalink structure change, retain Core's 301 status.
 * - Guesses matching the requested slug as a prefix only are speculative so
 *   keep the 301 status but add the `X-Robots-Tag: noindex, follow` header
 *   and a `Cache-Control` header capping the cache at a day, allowing the
 *   guess to be revised.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Redirects\FileNotFoundGuesses;

use PWCC\VeryBasicSEO\Redirects;
use PWCC\VeryBasicSEO\Redirects\OutOfRange;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the 404 redirect guess functionality.
 */
function bootstrap() {
	// Run late to only record the redirect if other filters have not cancelled it.
	add_filter( 'redirect_canonical', __NAMESPACE__ . '\\record_prefix_guess_redirect', 100 );
}

/**
 * Record the URL of a 404 redirect guess matching the requested slug as a prefix only.
 *
 * Core's `redirect_guess_404_permalink()` matches posts whose slug starts with
 * the requested slug. Guesses matching the requested slug exactly, eg after a
 * post type or permalink structure change, are reliable and are left alone.
 * Prefix only guesses are marked as speculative redirects, see
 * `Redirects\filter_speculative_redirect_status()`.
 *
 * @param string|false $redirect_url The redirect URL.
 * @return string|false The unmodified redirect URL.
 */
function record_prefix_guess_redirect( $redirect_url ) {
	if ( ! is_string( $redirect_url ) || '' === $redirect_url ) {
		return $redirect_url;
	}

	// Core only guesses for 404 requests with a requested slug.
	$requested_slug = (string) get_query_var( 'name' );
	if ( ! is_404() || '' === $requested_slug ) {
		return $redirect_url;
	}

	// Out of range requests are redirected to the post, not guessed.
	if ( OutOfRange\get_out_of_range_post() ) {
		return $redirect_url;
	}

	$post = get_post( url_to_postid( $redirect_url ) );
	if ( ! $post instanceof WP_Post ) {
		// Unable to determine the guessed post, retain Core's status.
		return $redirect_url;
	}

	if ( $post->post_name !== $requested_slug ) {
		Redirects\pending_speculative_redirect_url( $redirect_url );
	}

	return $redirect_url;
}
