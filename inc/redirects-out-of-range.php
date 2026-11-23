<?php
/**
 * Very Basic SEO: Redirect out of range pages.
 *
 * Requests for a page beyond the last page of a post split by page breaks
 * redirect to page 1 with a 302 status:
 *
 * - WordPress Core's `redirect_canonical()` performs most of these redirects
 *   with a 301 status, the status is modified to 302.
 * - Core does not redirect out of range pages of a static front page, eg
 *   /page/4/, these are redirected by the plugin.
 *
 * A 302 status is used as the page may exist in the future.
 *
 * Also provides the handling shared with other temporary redirects, eg 404
 * redirect guesses: modifying the status of redirects by `redirect_canonical()`
 * to 302 and sending the `X-Robots-Tag: noindex, follow` header.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Redirects;

use PWCC\VeryBasicSEO\Canonical;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the redirect functionality.
 */
function bootstrap() {
	// Run late to only record the redirect if other filters have not cancelled it.
	add_filter( 'redirect_canonical', __NAMESPACE__ . '\\record_out_of_range_canonical_redirect', 100 );
	add_filter( 'wp_redirect_status', __NAMESPACE__ . '\\filter_out_of_range_redirect_status', 10, 2 );

	// Run after Core's `redirect_canonical()`, which runs at the default priority.
	add_action( 'template_redirect', __NAMESPACE__ . '\\redirect_out_of_range_request', 11 );
}

/**
 * Get or set the URL of a pending out of range redirect.
 *
 * Recorded before `wp_redirect()` is called for out of range redirects,
 * whether by Core's `redirect_canonical()` or by the plugin, so the redirect
 * can be identified in `filter_out_of_range_redirect_status()`.
 *
 * @param string|false|null $url Optional. URL to record, false to clear. Default null to get the URL.
 * @return string|false The recorded URL, false if none is recorded.
 */
function pending_out_of_range_redirect_url( $url = null ) {
	static $recorded_url = false;

	if ( null !== $url ) {
		$recorded_url = $url;
	}

	return $recorded_url;
}

/**
 * Get or set the location of the current out of range redirect.
 *
 * Set by `filter_out_of_range_redirect_status()` for each redirect, the
 * sanitized location of an out of range redirect or false for other
 * redirects.
 *
 * @param string|false|null $location Optional. Location to record, false to clear. Default null to get the location.
 * @return string|false The recorded location, false if none is recorded.
 */
function current_out_of_range_redirect_location( $location = null ) {
	static $recorded_location = false;

	if ( null !== $location ) {
		$recorded_location = $location;
	}

	return $recorded_location;
}

/**
 * Get the additional headers sent with a redirect.
 *
 * Out of range redirects are sent with an `X-Robots-Tag: noindex, follow`
 * header. Other redirects are sent without additional headers.
 *
 * @param int    $status   The HTTP status code.
 * @param string $location The sanitized redirect location.
 * @return string[] Header values keyed by header name.
 */
function get_redirect_headers( $status, $location ) {
	$out_of_range_location = current_out_of_range_redirect_location();

	if ( 302 !== (int) $status || ! $out_of_range_location || $out_of_range_location !== $location ) {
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
 * Record the URL of a redirect by `redirect_canonical()` for an out of range request.
 *
 * Core's `redirect_canonical()` applies this filter immediately before
 * redirecting, the recorded URL is used to identify the redirect in
 * `filter_out_of_range_redirect_status()`.
 *
 * @param string|false $redirect_url The redirect URL.
 * @return string|false The unmodified redirect URL.
 */
function record_out_of_range_canonical_redirect( $redirect_url ) {
	if ( ! is_string( $redirect_url ) || '' === $redirect_url ) {
		return $redirect_url;
	}

	$post = get_out_of_range_post();
	if ( ! $post ) {
		return $redirect_url;
	}

	// Only record redirects to page 1 of the post, ignoring query strings and fragments.
	$page_one_url = Canonical\get_singular_page_url( $post, 1 );
	if ( strip_query_and_fragment( $redirect_url ) === strip_query_and_fragment( $page_one_url ) ) {
		pending_out_of_range_redirect_url( $redirect_url );
	}

	return $redirect_url;
}

/**
 * Modify the status of out of range redirects to 302 and send additional headers.
 *
 * Applies to out of range redirects by `redirect_canonical()`, which uses a
 * 301 status, and those by the plugin. Prefix only 404 redirect guesses are
 * treated as out of range redirects.
 *
 * @param int    $status   The HTTP status code.
 * @param string $location The redirect location.
 * @return int The modified HTTP status code.
 */
function filter_out_of_range_redirect_status( $status, $location ) {
	// Reset for each redirect.
	current_out_of_range_redirect_location( false );

	$recorded_url = pending_out_of_range_redirect_url();

	if ( ! $recorded_url || $recorded_url !== $location ) {
		return $status;
	}

	// Each recorded redirect only applies once.
	pending_out_of_range_redirect_url( false );

	// `wp_redirect()` sanitizes the location after applying this filter.
	$location = wp_sanitize_redirect( $location );
	current_out_of_range_redirect_location( $location );
	send_redirect_headers( get_redirect_headers( 302, $location ) );

	return 302;
}

/**
 * Redirect out of range requests not redirected by Core.
 *
 * Core marks out of range pages of posts as 404s and redirects them in
 * `redirect_canonical()`. The following are not redirected by Core so are
 * redirected here:
 *
 * - Out of range pages of a static front page, eg /page/4/, with a 302.
 * - Out of range comment pages, with a 302.
 * - Comment pages with comment pagination disabled and plain permalinks, with
 *   a 301 to match Core's redirect with pretty permalinks.
 */
function redirect_out_of_range_request() {
	if ( ! is_singular() || is_preview() ) {
		return;
	}

	$post   = get_out_of_range_post();
	$status = 302;

	if ( ! $post ) {
		$post   = get_queried_object();
		$status = get_comment_page_redirect_status( $post );
	}

	if ( ! $post instanceof WP_Post || ! $status ) {
		return;
	}

	$location = Canonical\get_singular_page_url( $post, 1 );

	// Retain the request's query string, as Core does for canonical redirects.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by wp_safe_redirect().
	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$query       = wp_parse_url( $request_uri, PHP_URL_QUERY );
	if ( $query ) {
		$location .= ( false === strpos( $location, '?' ) ? '?' : '&' ) . $query;
		$location  = remove_query_arg( array( 'page', 'paged', 'cpage' ), $location );
	}

	if ( 302 === $status ) {
		/*
		 * Out of range redirect: identify it in filter_out_of_range_redirect_status()
		 * to send the additional headers. `wp_safe_redirect()` sanitizes the
		 * location before calling `wp_redirect()`.
		 */
		pending_out_of_range_redirect_url( wp_sanitize_redirect( $location ) );
	}

	if ( wp_safe_redirect( $location, $status, 'Very Basic SEO' ) ) {
		exit;
	}
}

/**
 * Get the status of the redirect for a comment page request.
 *
 * @param WP_Post|mixed $post The queried post.
 * @return int|false The HTTP status code, false if the request should not redirect.
 */
function get_comment_page_redirect_status( $post ) {
	if ( ! $post instanceof WP_Post ) {
		return false;
	}

	$comment_page = (int) get_query_var( 'cpage', 0 );
	if ( $comment_page < 1 ) {
		return false;
	}

	// With comment pagination disabled, comment pages permanently redirect to the post.
	if ( ! get_option( 'page_comments' ) ) {
		return 301;
	}

	if ( $comment_page > get_comment_page_count( $post ) ) {
		return 302;
	}

	return false;
}

/**
 * Get the number of comment pages of a post.
 *
 * Counts approved comments of all types, as displayed by `comments_template()`.
 * When comments are threaded, only top level comments determine the number of
 * pages.
 *
 * @param WP_Post $post The post.
 * @return int The number of comment pages, 1 if the post has no comments.
 */
function get_comment_page_count( $post ) {
	$per_page = (int) get_option( 'comments_per_page' );
	if ( $per_page < 1 ) {
		return 1;
	}

	$args = array(
		'post_id' => $post->ID,
		'status'  => 'approve',
		'count'   => true,
	);

	if ( get_option( 'thread_comments' ) ) {
		$args['parent'] = 0;
	}

	$count = (int) get_comments( $args );

	return max( 1, (int) ceil( $count / $per_page ) );
}

/**
 * Get the post of an out of range request.
 *
 * A request is out of range if it is for a page beyond the last page of a
 * post split by page breaks, including posts that are not split.
 *
 * Core marks out of range requests as 404s, so the post is determined in the
 * same manner as `redirect_canonical()`: the queried object, falling back to
 * the first post of the query.
 *
 * @return WP_Post|false The post, false if the request is not out of range.
 */
function get_out_of_range_post() {
	global $wp_query;

	if ( ! is_singular() && ! is_404() ) {
		return false;
	}

	$page_number = (int) get_query_var( 'page', 0 );
	if ( $page_number < 2 ) {
		return false;
	}

	if ( $wp_query->queried_object instanceof WP_Post ) {
		$post = $wp_query->queried_object;
	} elseif ( $wp_query->post instanceof WP_Post ) {
		$post = $wp_query->post;
	} else {
		return false;
	}

	if ( $page_number <= Canonical\get_singular_page_count( $post ) ) {
		return false;
	}

	return $post;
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
