<?php
/**
 * Very Basic SEO: rel="prev" and rel="next" navigation links.
 *
 * An archive hidden past its first page is not linked to: while the
 * `noindex_paged_archives` setting is on, an archive renders a navigation
 * link only when it points at the first page, which is the only page offered
 * to search engines. See `remove_noindexed_archive_links()`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\RelNavigation;

use PWCC\VeryBasicSEO\Canonical;
use PWCC\VeryBasicSEO\Settings;
use WP_Post;

use function PWCC\VeryBasicSEO\prepare_output_url;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the rel navigation functionality.
 */
function bootstrap() {
	add_action( 'wp_head', __NAMESPACE__ . '\\render_rel_navigation' );
}

/**
 * Render the rel="prev" and rel="next" links for the current request.
 */
function render_rel_navigation() {
	$links = get_rel_navigation();

	foreach ( $links as $rel => $url ) {
		if ( ! $url ) {
			continue;
		}

		echo '<link rel="' . esc_attr( $rel ) . '" href="' . esc_url( $url ) . '" />' . "\n";
	}
}

/**
 * Get the rel="prev" and rel="next" URLs for the current request.
 *
 * Links are generated for paginated archives and for posts split by page
 * breaks. Comment pagination is not considered.
 *
 * @return array {
 *     The navigation URLs.
 *
 *     @type string|false $prev The previous page URL, false if there is none.
 *     @type string|false $next The next page URL, false if there is none.
 * }
 */
function get_rel_navigation() {
	$links = array(
		'prev' => false,
		'next' => false,
	);

	if ( is_singular() ) {
		$type  = 'singular';
		$links = get_singular_rel_navigation( $links );
	} else {
		$archive = Canonical\get_archive_base_url();
		$type    = $archive ? $archive['type'] : false;
		$links   = get_archive_rel_navigation( $links, $archive );
	}

	/**
	 * Filters the rel="prev" and rel="next" links of the current request.
	 *
	 * Runs on every front end request, including those without pagination,
	 * so links can be added as well as modified or removed. Set a link to an
	 * empty value, eg false, null or an empty string, to prevent it from
	 * being output.
	 *
	 * @param array $links {
	 *     The navigation URLs.
	 *
	 *     @type string|false $prev The previous page URL, false if there is none.
	 *     @type string|false $next The next page URL, false if there is none.
	 * }
	 * @param string|false $type           The request type: singular, or the archive type (home, term,
	 *                                     author, post-type or date). False for other requests,
	 *                                     eg search results and 404s.
	 * @param mixed        $queried_object The queried object.
	 */
	$links = apply_filters( 'very_basic_seo_rel_navigation_links', $links, $type, get_queried_object() );

	return array(
		'prev' => prepare_output_url( isset( $links['prev'] ) ? $links['prev'] : false ),
		'next' => prepare_output_url( isset( $links['next'] ) ? $links['next'] : false ),
	);
}

/**
 * Get the rel="prev" and rel="next" URLs for a post split by page breaks.
 *
 * @param array $links Default navigation URLs.
 * @return array The navigation URLs.
 */
function get_singular_rel_navigation( $links ) {
	$post = get_queried_object();

	if ( ! $post instanceof WP_Post ) {
		return $links;
	}

	$num_pages   = Canonical\get_singular_page_count( $post );
	$page_number = max( 1, (int) get_query_var( 'page', 1 ) );

	if ( $num_pages < 2 || $page_number > $num_pages ) {
		return $links;
	}

	if ( $page_number > 1 ) {
		$links['prev'] = Canonical\get_singular_page_url( $post, $page_number - 1 );
	}

	if ( $page_number < $num_pages ) {
		$links['next'] = Canonical\get_singular_page_url( $post, $page_number + 1 );
	}

	return $links;
}

/**
 * Get the rel="prev" and rel="next" URLs for a paginated archive.
 *
 * @param array       $links   Default navigation URLs.
 * @param array|false $archive Archive details from Canonical\get_archive_base_url().
 * @return array The navigation URLs.
 */
function get_archive_rel_navigation( $links, $archive ) {
	global $wp_query;

	if ( ! $archive ) {
		return $links;
	}

	$paged     = max( 1, (int) get_query_var( 'paged', 1 ) );
	$max_pages = (int) $wp_query->max_num_pages;

	if ( $paged > 1 ) {
		$links['prev'] = Canonical\add_pagination_to_url( $archive['base_url'], $paged - 1 );
	}

	if ( $paged < $max_pages ) {
		$links['next'] = Canonical\add_pagination_to_url( $archive['base_url'], $paged + 1 );
	}

	return remove_noindexed_archive_links( $links, $paged );
}

/**
 * Remove the links of an archive hidden past its first page.
 *
 * While the `noindex_paged_archives` setting is on, every page of an archive
 * after the first is noindexed, so a link is only rendered when it points at
 * the first page: there is nothing to gain from pointing a search engine at a
 * page it is asked not to index.
 *
 * That leaves the first page without its `rel="next"`, the second page with
 * its `rel="prev"` alone, and the pages after it with neither. The links are
 * removed before the filter, so a site can put them back.
 *
 * The pages of a post are not archives, and are left as they are: the setting
 * does not hide them, see `Robots\is_paged_archive_noindexed()`.
 *
 * @param array $links The navigation URLs.
 * @param int   $paged Number of the page being viewed.
 * @return array The navigation URLs.
 */
function remove_noindexed_archive_links( $links, $paged ) {
	if ( ! Settings\get_setting( 'noindex_paged_archives' ) ) {
		return $links;
	}

	// The next page is never the first.
	$links['next'] = false;

	if ( $paged > 2 ) {
		$links['prev'] = false;
	}

	return $links;
}
