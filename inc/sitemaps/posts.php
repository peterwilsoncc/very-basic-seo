<?php
/**
 * Very Basic SEO: the post type sitemaps.
 *
 * Posts hidden from search engines are excluded from the post type sitemaps,
 * either by their own setting or their post type's default. See
 * `filter_posts_query_args()` for how.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Sitemaps\Posts;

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
 * Bootstrap the post type sitemaps.
 */
function bootstrap() {
	add_filter( 'wp_sitemaps_posts_query_args', __NAMESPACE__ . '\\filter_posts_query_args', 10, 2 );
	add_filter( 'posts_where', __NAMESPACE__ . '\\exclude_noindexed_posts', 10, 2 );
}

/**
 * Modify the post type sitemap queries to account for the robots settings.
 *
 * Post types noindexed by default only include posts with the index setting,
 * via a meta query. The meta_key column is indexed, so the meta_value check
 * only applies to posts with the setting.
 *
 * Post types indexed by default exclude posts with the noindex setting. A
 * meta query would need to join every meta row of each post, so the query is
 * flagged for `exclude_noindexed_posts()` to add a `NOT EXISTS` condition
 * instead.
 *
 * Both are filtered in the query, so Core's sitemap page counts only include
 * the posts listed.
 *
 * @param array  $args      Query arguments for the post type sitemap.
 * @param string $post_type Post type name.
 * @return array Modified query arguments.
 */
function filter_posts_query_args( $args, $post_type ) {
	if ( 'noindex' !== Robots\get_post_type_robots( $post_type ) ) {
		$args[ EXCLUDE_NOINDEXED_QUERY_VAR ] = true;
		return $args;
	}

	$noindex   = Robots\get_directive_storage( 'noindex' );
	$inclusion = array(
		array(
			'key'   => $noindex['meta_key_name'],
			'value' => $noindex['unset'],
		),
	);

	if ( empty( $args['meta_query'] ) ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Narrowed by the indexed meta_key column to posts with the setting.
		$args['meta_query'] = $inclusion;
	} else {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Narrowed by the indexed meta_key column to posts with the setting.
		$args['meta_query'] = array(
			'relation' => 'AND',
			$args['meta_query'],
			$inclusion,
		);
	}

	return $args;
}

/**
 * Exclude posts with the noindex setting from a flagged sitemap query.
 *
 * Uses a correlated `NOT EXISTS` subquery rather than a join. MySQL runs it
 * as an anti-join, reading only the robots settings by the indexed meta_key
 * column once, so the cost doesn't grow with the amount of other post meta.
 *
 * The posts table's ID column is quoted. WP_Query generates the cache key of
 * an `ids` query by replacing every `wp_posts.ID` in its SQL with `wp_posts.*`,
 * so an unquoted reference would change the key.
 *
 * @param string    $where The WHERE clause of the query.
 * @param \WP_Query $query The query.
 * @return string The modified WHERE clause.
 */
function exclude_noindexed_posts( $where, $query ) {
	global $wpdb;

	if ( ! $query->get( EXCLUDE_NOINDEXED_QUERY_VAR ) ) {
		return $where;
	}

	$noindex = Robots\get_directive_storage( 'noindex' );

	$where .= $wpdb->prepare(
		" AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS very_basic_seo_robots WHERE very_basic_seo_robots.post_id = {$wpdb->posts}.`ID` AND very_basic_seo_robots.meta_key = %s AND very_basic_seo_robots.meta_value = %s )",
		$noindex['meta_key_name'],
		$noindex['set']
	);

	return $where;
}
