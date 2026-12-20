<?php
/**
 * Very Basic SEO: the taxonomy sitemaps.
 *
 * Terms hidden from search engines are excluded from the taxonomy sitemaps,
 * either by their own setting or their taxonomy's default. The queries are
 * flagged in `filter_taxonomies_query_args()` and filtered in
 * `filter_term_clauses()`, which reads the plugin's data store.
 *
 * Post formats store no settings of their own: their sitemap is removed
 * outright by the post format archive setting, see
 * `remove_noindexed_taxonomies()`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Sitemaps\Taxonomies;

use PWCC\VeryBasicSEO\DataStore;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Query variable flagging a term query to exclude terms with the noindex setting.
 *
 * @var string
 */
const EXCLUDE_NOINDEXED_QUERY_VAR = 'very_basic_seo_exclude_noindexed_terms';

/**
 * Query variable flagging a term query to only include terms with the index setting.
 *
 * @var string
 */
const INCLUDE_INDEXED_QUERY_VAR = 'very_basic_seo_include_indexed_terms';

/**
 * Bootstrap the taxonomy sitemaps.
 */
function bootstrap() {
	add_filter( 'wp_sitemaps_taxonomies_query_args', __NAMESPACE__ . '\\filter_taxonomies_query_args', 10, 2 );
	add_filter( 'terms_clauses', __NAMESPACE__ . '\\filter_term_clauses', 10, 3 );
	add_filter( 'wp_sitemaps_taxonomies', __NAMESPACE__ . '\\remove_noindexed_taxonomies' );
}

/**
 * Flag the taxonomy sitemap queries to account for the robots settings.
 *
 * Taxonomies noindexed by default only include terms with the index setting,
 * taxonomies indexed by default exclude terms with the noindex setting. Both
 * are flagged for `filter_term_clauses()` to add a condition to the query
 * rather than being given a meta query: see there for why.
 *
 * Core builds a taxonomy sitemap's page count from these arguments too, so
 * the counts only include the terms listed, and a noindexed taxonomy without
 * a single term set to index drops out of the sitemap index of its own
 * accord.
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

	if ( 'noindex' === Robots\get_taxonomy_robots( $taxonomy ) ) {
		$args[ INCLUDE_INDEXED_QUERY_VAR ] = true;
	} else {
		$args[ EXCLUDE_NOINDEXED_QUERY_VAR ] = true;
	}

	return $args;
}

/**
 * Filter a flagged term query by the terms' robots settings.
 *
 * Asks the plugin's data store rather than the term meta, with a correlated
 * subquery rather than the meta query the arguments could carry: see
 * `inc/data-store.php` for the measurements behind both choices.
 *
 * A meta query is not an option here whatever it cost. It joins the term meta
 * table, and `wp_count_terms()` then counts the rows of the join rather than
 * the terms:
 *
 * - Excluding the noindexed terms needs a term with no setting at all to
 *   match, which a meta query can only express as `NOT EXISTS` OR `= index`.
 *   That is two `LEFT JOIN`s, the second of them unrestricted by meta key, so
 *   a term is counted once for every meta row it holds. Measured on 20,000
 *   terms carrying five other meta rows each, the count came back 88,400
 *   rather than 18,000: Core would have listed 45 sitemap pages where there
 *   were 9, the rest of them empty.
 * - Including only the indexed terms is a single `INNER JOIN`, which counts a
 *   term once for each duplicate setting it holds.
 *
 * The subquery adds no join for `DISTINCT` or `GROUP BY` to undo.
 *
 * @param string[] $clauses    The clauses of the term query.
 * @param string[] $taxonomies The taxonomies being queried.
 * @param array    $args       The query arguments.
 * @return string[] The modified clauses.
 */
function filter_term_clauses( $clauses, $taxonomies, $args ) {
	$exclude = ! empty( $args[ EXCLUDE_NOINDEXED_QUERY_VAR ] );
	$include = ! empty( $args[ INCLUDE_INDEXED_QUERY_VAR ] );

	if ( ! $exclude && ! $include ) {
		return $clauses;
	}

	$noindex   = Robots\get_directive_storage( 'noindex' );
	$directive = $exclude ? $noindex['set'] : $noindex['unset'];

	$clauses['where'] .= DataStore\get_exists_clause( 'term', $directive, 't', 'term_id', $include );

	return $clauses;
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
