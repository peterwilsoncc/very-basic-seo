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
 * Bootstrap the sitemaps functionality.
 */
function bootstrap() {
	add_filter( 'wp_sitemaps_posts_query_args', __NAMESPACE__ . '\\filter_posts_query_args', 10, 2 );
	add_filter( 'wp_sitemaps_posts_pre_url_list', __NAMESPACE__ . '\\filter_posts_pre_url_list', 10, 3 );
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
 * Post types indexed by default are not filtered in the query: excluding
 * posts with the noindex setting needs either a meta query joining every
 * meta row of each post, or a subquery that can't be limited to the post
 * type without a join. Instead the post meta cache is primed so
 * `filter_posts_entry()` can check each post without further queries; see
 * `filter_posts_pre_url_list()`.
 *
 * As noindexed posts of post types indexed by default are included in the
 * query, they are included in the sitemap's page count. Pages may have fewer
 * entries than the maximum, or none.
 *
 * @param array  $args      Query arguments for the post type sitemap.
 * @param string $post_type Post type name.
 * @return array Modified query arguments.
 */
function filter_posts_query_args( $args, $post_type ) {
	if ( 'noindex' !== Robots\get_post_type_robots( $post_type ) ) {
		$args['update_post_meta_cache'] = true;
		return $args;
	}

	$inclusion = array(
		array(
			'key'   => Robots\META_KEY,
			'value' => 'index',
		),
	);

	if ( empty( $args['meta_query'] ) ) {
		$args['meta_query'] = $inclusion; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Narrowed by the indexed meta_key column to posts with the setting.
	} else {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Narrowed by the indexed meta_key column to posts with the setting.
			'relation' => 'AND',
			$args['meta_query'],
			$inclusion,
		);
	}

	return $args;
}

/**
 * Generate the URL list of post types indexed by default without noindexed posts.
 *
 * Noindexed posts are emptied by `filter_posts_entry()`, added for the
 * duration. WordPress Core renders an empty `<url>` element for empty entries
 * and doesn't filter the full URL list, so the list is generated here with
 * this filter removed, and the empty entries removed from it.
 *
 * Post types noindexed by default are left to Core, as their query only
 * includes posts with the index setting.
 *
 * @param array[]|null $url_list  The URL list, null to generate it.
 * @param string       $post_type Post type name.
 * @param int          $page_num  Page of results.
 * @return array[]|null The URL list without noindexed posts, or the unmodified value.
 */
function filter_posts_pre_url_list( $url_list, $post_type, $page_num ) {
	if ( null !== $url_list || 'noindex' === Robots\get_post_type_robots( $post_type ) ) {
		return $url_list;
	}

	$provider = wp_sitemaps_get_server()->registry->get_provider( 'posts' );

	if ( ! $provider instanceof \WP_Sitemaps_Provider ) {
		return $url_list;
	}

	remove_filter( 'wp_sitemaps_posts_pre_url_list', __NAMESPACE__ . '\\filter_posts_pre_url_list', 10 );
	add_filter( 'wp_sitemaps_posts_entry', __NAMESPACE__ . '\\filter_posts_entry', 10, 2 );

	try {
		$url_list = $provider->get_url_list( $page_num, $post_type );
	} finally {
		remove_filter( 'wp_sitemaps_posts_entry', __NAMESPACE__ . '\\filter_posts_entry', 10 );
		add_filter( 'wp_sitemaps_posts_pre_url_list', __NAMESPACE__ . '\\filter_posts_pre_url_list', 10, 3 );
	}

	return array_values( array_filter( $url_list ) );
}

/**
 * Empty the sitemap entries of posts with the noindex setting.
 *
 * Only added while `filter_posts_pre_url_list()` generates the URL list of a
 * post type indexed by default, so only the post's own setting needs
 * checking. The post meta cache is primed by `filter_posts_query_args()`.
 *
 * @param array    $entry Sitemap entry for the post.
 * @param \WP_Post $post  Post object.
 * @return array The entry, an empty array if the post has the noindex setting.
 */
function filter_posts_entry( $entry, $post ) {
	if ( 'noindex' === Robots\get_post_robots( $post ) ) {
		return array();
	}

	return $entry;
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
 * Remove taxonomies hidden from search engines from the taxonomy sitemaps.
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
