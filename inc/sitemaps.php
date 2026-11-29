<?php
/**
 * Very Basic SEO: Sitemaps.
 *
 * Removes content hidden from search engines by the robots settings from
 * WordPress Core's sitemaps:
 *
 * - Posts hidden from search engines are excluded from the post type
 *   sitemaps, either by their own setting or their post type's default.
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
	add_filter( 'wp_sitemaps_posts_query_args', __NAMESPACE__ . '\\exclude_noindexed_posts', 10, 2 );
	add_filter( 'wp_sitemaps_add_provider', __NAMESPACE__ . '\\remove_users_provider', 10, 2 );
	add_filter( 'wp_sitemaps_taxonomies', __NAMESPACE__ . '\\remove_noindexed_taxonomies' );
}

/**
 * Exclude posts hidden from search engines from the post type sitemaps.
 *
 * If the post type is indexed by default, posts with the noindex setting are
 * excluded. If it is noindexed by default, only posts with the index setting
 * are included.
 *
 * The query arguments are used for both the sitemap's URLs and its page
 * count, so the sitemap index stays accurate. A sitemap without any posts is
 * left out of the index.
 *
 * @param array  $args      Query arguments for the post type sitemap.
 * @param string $post_type Post type name.
 * @return array Modified query arguments.
 */
function exclude_noindexed_posts( $args, $post_type ) {
	if ( 'noindex' === Robots\get_post_type_robots( $post_type ) ) {
		$exclusion = array(
			array(
				'key'   => Robots\META_KEY,
				'value' => 'index',
			),
		);
	} else {
		$exclusion = array(
			'relation' => 'OR',
			array(
				'key'     => Robots\META_KEY,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => Robots\META_KEY,
				'value'   => 'noindex',
				'compare' => '!=',
			),
		);
	}

	if ( empty( $args['meta_query'] ) ) {
		$args['meta_query'] = array( $exclusion ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sitemap queries are paginated and cached by search engines.
	} else {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sitemap queries are paginated and cached by search engines.
			'relation' => 'AND',
			$args['meta_query'],
			$exclusion,
		);
	}

	return $args;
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
