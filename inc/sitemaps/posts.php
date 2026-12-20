<?php
/**
 * Very Basic SEO: the post type sitemaps.
 *
 * Posts hidden from search engines are excluded from the post type sitemaps,
 * either by their own setting or their post type's default. The queries are
 * flagged in `filter_posts_query_args()` and filtered in
 * `filter_posts_where()`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Sitemaps\Posts;

use PWCC\VeryBasicSEO\DataStore;
use PWCC\VeryBasicSEO\Robots;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Query variable flagging a sitemap query to exclude posts with the noindex setting.
 *
 * @var string
 */
const EXCLUDE_NOINDEXED_QUERY_VAR = 'very_basic_seo_exclude_noindexed';

/**
 * Query variable flagging a sitemap query to only include posts with the index setting.
 *
 * @var string
 */
const INCLUDE_INDEXED_QUERY_VAR = 'very_basic_seo_include_indexed';

/**
 * Bootstrap the post type sitemaps.
 */
function bootstrap() {
	add_filter( 'wp_sitemaps_posts_query_args', __NAMESPACE__ . '\\filter_posts_query_args', 10, 2 );
	add_filter( 'posts_where', __NAMESPACE__ . '\\filter_posts_where', 10, 2 );
}

/**
 * Modify the post type sitemap queries to account for the robots settings.
 *
 * Post types noindexed by default only include posts with the index setting,
 * post types indexed by default exclude posts with the noindex setting.
 * Either way the query is flagged for `filter_posts_where()`, which asks the
 * data store rather than the post meta: see `inc/data-store.php` for why.
 *
 * Both are filtered in the query, so Core's sitemap page counts only include
 * the posts listed.
 *
 * @param array  $args      Query arguments for the post type sitemap.
 * @param string $post_type Post type name.
 * @return array Modified query arguments.
 */
function filter_posts_query_args( $args, $post_type ) {
	if ( 'noindex' === Robots\get_post_type_robots( $post_type ) ) {
		$args[ INCLUDE_INDEXED_QUERY_VAR ] = true;
	} else {
		$args[ EXCLUDE_NOINDEXED_QUERY_VAR ] = true;
	}

	return $args;
}

/**
 * Filter a flagged sitemap query by the posts' robots settings.
 *
 * The table and its ID column are passed to the clause separately so each is
 * quoted on its own. WP_Query generates the cache key of an `ids` query by
 * replacing the literal `wp_posts.ID` in its SQL with `wp_posts.*`, so an
 * unquoted reference here would change the key.
 *
 * @param string    $where The WHERE clause of the query.
 * @param \WP_Query $query The query.
 * @return string The modified WHERE clause.
 */
function filter_posts_where( $where, $query ) {
	global $wpdb;

	$exclude = (bool) $query->get( EXCLUDE_NOINDEXED_QUERY_VAR );
	$include = (bool) $query->get( INCLUDE_INDEXED_QUERY_VAR );

	if ( ! $exclude && ! $include ) {
		return $where;
	}

	$noindex   = Robots\get_directive_storage( 'noindex' );
	$directive = $exclude ? $noindex['set'] : $noindex['unset'];

	return $where . DataStore\get_exists_clause( 'post', $directive, $wpdb->posts, 'ID', $include );
}
