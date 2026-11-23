<?php
/**
 * Very Basic SEO: Canonical URLs.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Canonical;

use WP_Post;
use WP_Post_Type;
use WP_Term;
use WP_User;

use function PWCC\VeryBasicSEO\prepare_output_url;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the canonical URL functionality.
 */
function bootstrap() {
	add_filter( 'get_canonical_url', __NAMESPACE__ . '\\filter_singular_canonical_url', 10, 2 );
	add_filter( 'get_canonical_url', __NAMESPACE__ . '\\filter_empty_canonical_url', 100 );
	add_action( 'wp_head', __NAMESPACE__ . '\\render_archive_canonical_url' );
}

/**
 * Prevent output of singular canonical URLs filtered to an empty value.
 *
 * WordPress Core's `rel_canonical()` skips falsey values but renders an
 * empty `href` for values such as whitespace. Runs late to catch values
 * returned by other filters.
 *
 * @param mixed $canonical_url The post's canonical URL.
 * @return string|false The trimmed canonical URL, false if it is empty.
 */
function filter_empty_canonical_url( $canonical_url ) {
	return prepare_output_url( $canonical_url );
}

/**
 * Filter the canonical URL of singular posts.
 *
 * WordPress Core generates the canonical URL for singular posts. This
 * modifies it to:
 *
 * - use the `/page/N/` form for paginated static front pages, and
 * - ignore comment pagination, so all comment pages canonicalize to the post.
 *
 * @param string  $canonical_url The post's canonical URL.
 * @param WP_Post $post          Post object.
 * @return string Modified canonical URL.
 */
function filter_singular_canonical_url( $canonical_url, $post ) {
	if ( ! $post instanceof WP_Post || get_queried_object_id() !== $post->ID ) {
		// Only modify the canonical URL of the current request.
		return $canonical_url;
	}

	// Rebuild from the permalink, discarding Core's comment pagination.
	return get_singular_page_url( $post, (int) get_query_var( 'page', 0 ) );
}

/**
 * Get the number of pages of a post split by page breaks.
 *
 * @param WP_Post $post The post.
 * @return int The number of pages, 1 if the post is not split.
 */
function get_singular_page_count( $post ) {
	global $wp_query;

	$post_data = $wp_query->generate_postdata( $post );

	return $post_data ? max( 1, (int) $post_data['numpages'] ) : 1;
}

/**
 * Get the URL of a page of a post split by page breaks.
 *
 * @param WP_Post $post        The post.
 * @param int     $page_number The page number.
 * @return string The URL of the page.
 */
function get_singular_page_url( $post, $page_number ) {
	global $wp, $wp_rewrite;

	$url = get_permalink( $post );

	if ( $page_number < 2 ) {
		return $url;
	}

	if ( ! $wp_rewrite->using_permalinks() ) {
		return add_query_arg( 'page', $page_number, $url );
	}

	/*
	 * Static front pages are paginated as /page/N/ rather than /N/.
	 *
	 * WP_Query moves the `paged` query var to `page` for static front pages
	 * but the original request's query vars retain the `paged` value.
	 *
	 * The front page can also be requested via its own permalink, eg
	 * /front-page/2/, so the front page ID is checked too.
	 */
	$is_static_front_page = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID;
	if ( ! empty( $wp->query_vars['paged'] ) || $is_static_front_page ) {
		return trailingslashit( $url ) . user_trailingslashit( "{$wp_rewrite->pagination_base}/{$page_number}", 'single_paged' );
	}

	return trailingslashit( $url ) . user_trailingslashit( (string) $page_number, 'single_paged' );
}

/**
 * Render the canonical URL for archive pages.
 *
 * Singular canonical URLs are rendered by WordPress Core's `rel_canonical()`.
 */
function render_archive_canonical_url() {
	$canonical_url = prepare_output_url( get_archive_canonical_url() );

	if ( ! $canonical_url ) {
		return;
	}

	echo '<link rel="canonical" href="' . esc_url( $canonical_url ) . '" />' . "\n";
}

/**
 * Get the canonical URL for the current archive page.
 *
 * Search results and 404 pages do not have a canonical URL.
 *
 * @return string|false The canonical URL, false if the request is not a supported archive.
 */
function get_archive_canonical_url() {
	$archive = get_archive_base_url();

	if ( ! $archive ) {
		return false;
	}

	list( 'type' => $type, 'base_url' => $base_url, 'object' => $object ) = $archive;

	$paged         = max( 1, (int) get_query_var( 'paged', 1 ) );
	$canonical_url = add_pagination_to_url( $base_url, $paged );

	/**
	 * Filters the canonical URL of an archive page.
	 *
	 * The dynamic portion of the hook name, `$type`, refers to the archive
	 * type. Possible hook names include:
	 *
	 * - `very_basic_seo_home-archive_canonical_url`
	 * - `very_basic_seo_term-archive_canonical_url`
	 * - `very_basic_seo_author-archive_canonical_url`
	 * - `very_basic_seo_post-type-archive_canonical_url`
	 * - `very_basic_seo_date-archive_canonical_url`
	 *
	 * Return an empty value, eg false, null or an empty string, to prevent
	 * the canonical URL from being output.
	 *
	 * @param string|false $canonical_url  The canonical URL.
	 * @param int          $paged          The current page number.
	 * @param string       $base_url       The URL of the first page of the archive.
	 * @param mixed        $queried_object The queried object, null for the home and date archives.
	 */
	return apply_filters( "very_basic_seo_{$type}-archive_canonical_url", $canonical_url, $paged, $base_url, $object );
}

/**
 * Get the URL of the first page of the current archive.
 *
 * Search results and 404 pages are not supported archives.
 *
 * @return array|false {
 *     The archive details, false if the request is not a supported archive.
 *
 *     @type string $type     The archive type: home, term, author, post-type or date.
 *     @type string $base_url The URL of the first page of the archive.
 *     @type mixed  $object   The queried object, null for the home and date archives.
 * }
 */
function get_archive_base_url() {
	if ( is_singular() || is_search() || is_404() || is_feed() || is_embed() ) {
		return false;
	}

	$type     = false;
	$base_url = false;
	$object   = get_queried_object();

	if ( is_home() ) {
		$type           = 'home';
		$page_for_posts = (int) get_option( 'page_for_posts' );
		$base_url       = ( 'page' === get_option( 'show_on_front' ) && $page_for_posts )
			? get_permalink( $page_for_posts )
			: home_url( '/' );
	} elseif ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
		$type     = 'term';
		$base_url = get_term_link( $object );
	} elseif ( is_author() && $object instanceof WP_User ) {
		$type     = 'author';
		$base_url = get_author_posts_url( $object->ID, $object->user_nicename );
	} elseif ( is_post_type_archive() && $object instanceof WP_Post_Type ) {
		$type     = 'post-type';
		$base_url = get_post_type_archive_link( $object->name );
	} elseif ( is_date() ) {
		$type     = 'date';
		$base_url = get_date_archive_url();
	}

	if ( ! $type || ! $base_url || is_wp_error( $base_url ) ) {
		return false;
	}

	return array(
		'type'     => $type,
		'base_url' => $base_url,
		'object'   => $object,
	);
}

/**
 * Get the URL of the first page of the current date archive.
 *
 * @return string|false The date archive URL, false if it can not be determined.
 */
function get_date_archive_url() {
	$year  = (int) get_query_var( 'year' );
	$month = (int) get_query_var( 'monthnum' );
	$day   = (int) get_query_var( 'day' );

	// Plain permalinks may use the `m` query var, eg ?m=20261122.
	$m = preg_replace( '|[^0-9]|', '', (string) get_query_var( 'm' ) );
	if ( ! $year && strlen( $m ) >= 4 ) {
		$year  = (int) substr( $m, 0, 4 );
		$month = (int) substr( $m, 4, 2 );
		$day   = (int) substr( $m, 6, 2 );
	}

	if ( is_day() && $year && $month && $day ) {
		return get_day_link( $year, $month, $day );
	}

	if ( is_month() && $year && $month ) {
		return get_month_link( $year, $month );
	}

	if ( is_year() && $year ) {
		return get_year_link( $year );
	}

	return false;
}

/**
 * Add the page number to an archive URL.
 *
 * @param string $url   The URL of the first page of the archive.
 * @param int    $paged The page number.
 * @return string The URL of the requested page.
 */
function add_pagination_to_url( $url, $paged ) {
	global $wp_rewrite;

	if ( $paged < 2 ) {
		return $url;
	}

	if ( ! $wp_rewrite->using_permalinks() || false !== strpos( $url, '?' ) ) {
		return add_query_arg( 'paged', $paged, $url );
	}

	return trailingslashit( $url ) . user_trailingslashit( "{$wp_rewrite->pagination_base}/{$paged}", 'paged' );
}
