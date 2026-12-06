<?php
/**
 * Very Basic SEO: the taxonomy sitemaps.
 *
 * Terms hidden from search engines are excluded from the taxonomy sitemaps,
 * either by their own setting or their taxonomy's default. See
 * `filter_taxonomies_query_args()` for how.
 *
 * Post formats store no settings of their own: their sitemap is removed
 * outright by the post format archive setting, see
 * `remove_noindexed_taxonomies()`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Sitemaps\Taxonomies;

use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the taxonomy sitemaps.
 */
function bootstrap() {
	add_filter( 'wp_sitemaps_taxonomies_query_args', __NAMESPACE__ . '\\filter_taxonomies_query_args', 10, 2 );
	add_filter( 'wp_sitemaps_taxonomies', __NAMESPACE__ . '\\remove_noindexed_taxonomies' );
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
