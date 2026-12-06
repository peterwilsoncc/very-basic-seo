<?php
/**
 * Very Basic SEO: Sitemaps.
 *
 * Removes content hidden from search engines by the robots settings from
 * WordPress Core's sitemaps:
 *
 * - Posts hidden from search engines are excluded from the post type
 *   sitemaps, either by their own setting or their post type's default.
 *   See `filter_posts_query_args()` for how.
 * - Terms hidden from search engines are excluded from the taxonomy
 *   sitemaps, either by their own setting or their taxonomy's default. See
 *   `filter_taxonomies_query_args()` for how.
 * - The users sitemap is removed if author archives are hidden.
 * - The post format sitemap is removed if post format archives are hidden.
 *
 * Core does not include date archives in its sitemaps, so the date archive
 * setting needs no handling.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Sitemaps;

use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;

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
 * Bootstrap the sitemaps functionality.
 */
function bootstrap() {
	add_filter( 'wp_sitemaps_posts_query_args', __NAMESPACE__ . '\\filter_posts_query_args', 10, 2 );
	add_filter( 'posts_where', __NAMESPACE__ . '\\exclude_noindexed_posts', 10, 2 );
	add_filter( 'wp_sitemaps_taxonomies_query_args', __NAMESPACE__ . '\\filter_taxonomies_query_args', 10, 2 );
	add_filter( 'wp_sitemaps_add_provider', __NAMESPACE__ . '\\remove_users_provider', 10, 2 );
	add_filter( 'wp_sitemaps_taxonomies', __NAMESPACE__ . '\\remove_noindexed_taxonomies' );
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
			'key'   => $noindex['meta_key'],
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
 * Modify the taxonomy sitemap queries to account for the robots settings.
 *
 * Taxonomies noindexed by default only include terms with the index setting.
 * Taxonomies indexed by default exclude terms with the noindex setting, which
 * takes a `NOT EXISTS` clause beside it to keep the terms storing no setting
 * at all: a term following its taxonomy stores nothing.
 *
 * Both are filtered in the query, so Core's sitemap page counts only include
 * the terms listed, and a noindexed taxonomy without a single term set to
 * index drops out of the sitemap index of its own accord.
 *
 * Post formats store no term settings, and their sitemap is removed outright
 * by the post format archive setting instead: see
 * `remove_noindexed_taxonomies()`.
 *
 * @param array  $args     Query arguments for the taxonomy sitemap.
 * @param string $taxonomy Taxonomy name.
 * @return array Modified query arguments.
 */
function filter_taxonomies_query_args( $args, $taxonomy ) {
	if ( ! in_array( $taxonomy, Settings\get_supported_taxonomies(), true ) ) {
		return $args;
	}

	$noindex  = Robots\get_directive_storage( 'noindex' );
	$indexed  = array(
		'key'   => $noindex['meta_key'],
		'value' => $noindex['unset'],
	);
	$unstored = array(
		'key'     => $noindex['meta_key'],
		'compare' => 'NOT EXISTS',
	);

	if ( 'noindex' === Robots\get_taxonomy_robots( $taxonomy ) ) {
		$condition = array( $indexed );
	} else {
		$condition = array(
			'relation' => 'OR',
			$unstored,
			$indexed,
		);
	}

	if ( empty( $args['meta_query'] ) ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Narrowed by the indexed meta_key column to terms with the setting.
		$args['meta_query'] = $condition;
	} else {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Narrowed by the indexed meta_key column to terms with the setting.
		$args['meta_query'] = array(
			'relation' => 'AND',
			$args['meta_query'],
			$condition,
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
		$noindex['meta_key'],
		$noindex['set']
	);

	return $where;
}

/**
 * Remove the users sitemap if author archives are hidden from search engines.
 *
 * @param \WP_Sitemaps_Provider|false $provider Sitemap provider, false if already removed.
 * @param string                      $name     Provider name.
 * @return \WP_Sitemaps_Provider|false The provider, false to remove it.
 */
function remove_users_provider( $provider, $name ) {
	if ( 'users' === $name && Settings\get_setting( 'noindex_author_archives' ) ) {
		return false;
	}

	return $provider;
}

/**
 * Remove the post format sitemap if post format archives are hidden.
 *
 * The taxonomies of the `noindex_taxonomies` setting are not removed here:
 * each of their terms can set its own visibility, and the ones set to index
 * belong in the sitemap. A taxonomy left without an indexed term is dropped
 * from the sitemap index by its empty page count instead, see
 * `filter_taxonomies_query_args()`.
 *
 * @param \WP_Taxonomy[] $taxonomies Taxonomies included in the sitemaps, keyed by name.
 * @return \WP_Taxonomy[] Modified taxonomies.
 */
function remove_noindexed_taxonomies( $taxonomies ) {
	if ( Settings\get_setting( 'noindex_post_format_archives' ) ) {
		unset( $taxonomies['post_format'] );
	}

	return $taxonomies;
}
