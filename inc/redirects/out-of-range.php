<?php
/**
 * Very Basic SEO: Redirect out of range pages.
 *
 * Requests for a page beyond the last page of a post split by page breaks, or
 * a comment page beyond the last comment page, redirect to page 1 as
 * speculative redirects: a 301 status, the `X-Robots-Tag: noindex, follow`
 * header and a capped `Cache-Control`.
 *
 * - WordPress Core's `redirect_canonical()` performs most of these redirects,
 *   the additional headers are added to them.
 * - Core does not redirect out of range pages of a static front page, eg
 *   /page/4/, or out of range comment pages, these are redirected by the
 *   plugin.
 *
 * The cache is capped as the page may exist in the future, see
 * `Redirects\filter_speculative_redirect_status()`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Redirects\OutOfRange;

use PWCC\VeryBasicSEO\Canonical;
use PWCC\VeryBasicSEO\Redirects;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the out of range redirect functionality.
 */
function bootstrap() {
	// Run late to only record the redirect if other filters have not cancelled it.
	add_filter( 'redirect_canonical', __NAMESPACE__ . '\\record_out_of_range_canonical_redirect', 100 );

	// Run after Core's `redirect_canonical()`, which runs at the default priority.
	add_action( 'template_redirect', __NAMESPACE__ . '\\redirect_out_of_range_request', 11 );
}

/**
 * Record the URL of a redirect by `redirect_canonical()` for an out of range request.
 *
 * Core's `redirect_canonical()` applies this filter immediately before
 * redirecting, the recorded URL is used to identify the redirect in
 * `Redirects\filter_speculative_redirect_status()`.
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
	if ( Redirects\strip_query_and_fragment( $redirect_url ) === Redirects\strip_query_and_fragment( $page_one_url ) ) {
		Redirects\pending_speculative_redirect_url( $redirect_url );
	}

	return $redirect_url;
}

/**
 * Redirect out of range requests not redirected by Core.
 *
 * Core marks out of range pages of posts as 404s and redirects them in
 * `redirect_canonical()`. The following are not redirected by Core so are
 * redirected here:
 *
 * - Out of range pages of a static front page, eg /page/4/, speculatively.
 * - Out of range comment pages, speculatively.
 * - Comment pages with comment pagination disabled and plain permalinks, with
 *   a plain 301 to match Core's redirect with pretty permalinks.
 */
function redirect_out_of_range_request() {
	if ( ! is_singular() || is_preview() ) {
		return;
	}

	$post        = get_out_of_range_post();
	$status      = Redirects\SPECULATIVE_REDIRECT_STATUS;
	$speculative = true;

	if ( ! $post ) {
		$post    = get_queried_object();
		$comment = get_comment_page_redirect( $post );

		if ( ! $comment ) {
			return;
		}

		$status      = $comment['status'];
		$speculative = $comment['speculative'];
	}

	if ( ! $post instanceof WP_Post ) {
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

	if ( $speculative ) {
		/*
		 * Out of range redirect: mark it as speculative to send the additional
		 * headers, see Redirects\filter_speculative_redirect_status().
		 * `wp_safe_redirect()` sanitizes the location before calling
		 * `wp_redirect()`.
		 */
		Redirects\pending_speculative_redirect_url( wp_sanitize_redirect( $location ) );
	}

	if ( wp_safe_redirect( $location, $status, 'Very Basic SEO' ) ) {
		exit;
	}
}

/**
 * Get the redirect for a comment page request.
 *
 * @param WP_Post|mixed $post The queried post.
 * @return array|false {
 *     The redirect, false if the request should not redirect.
 *
 *     @type int  $status      The HTTP status code.
 *     @type bool $speculative Whether the redirect is speculative.
 * }
 */
function get_comment_page_redirect( $post ) {
	if ( ! $post instanceof WP_Post ) {
		return false;
	}

	$comment_page = (int) get_query_var( 'cpage', 0 );
	if ( $comment_page < 1 ) {
		return false;
	}

	/*
	 * With comment pagination disabled the comment pages will not return, so
	 * these redirect permanently without the speculative headers.
	 */
	if ( ! get_option( 'page_comments' ) ) {
		return array(
			'status'      => 301,
			'speculative' => false,
		);
	}

	if ( $comment_page > get_comment_page_count( $post ) ) {
		return array(
			'status'      => Redirects\SPECULATIVE_REDIRECT_STATUS,
			'speculative' => true,
		);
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
