<?php
/**
 * Test the taxonomy sitemaps.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\DataStore;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Sitemaps\Taxonomies;

/**
 * Test the taxonomy sitemaps.
 *
 * Terms with a noindex setting are excluded from the taxonomy sitemaps,
 * including their page counts: terms of a taxonomy shown by default are
 * excluded by their own setting, and a taxonomy hidden by default only lists
 * the terms set to index. The post format sitemap is removed outright if post
 * format archives are hidden.
 */
class Test_Sitemaps_Taxonomies extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Taxonomy used by the test class.
	 *
	 * @var string
	 */
	const TAXONOMY = 'vbs_sitemaps_tax';

	/**
	 * Create shared fixtures.
	 *
	 * The test class's taxonomy has a term with each visibility setting:
	 * default, index and noindex, as does the category taxonomy. Every term
	 * is given a post, as Core only lists terms that have one.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$ids['post'] = $factory->post->create();

		self::register_taxonomy();

		foreach ( array( 'default', 'index', 'noindex' ) as $setting ) {
			$term_id = $factory->term->create(
				array(
					'taxonomy' => self::TAXONOMY,
					'name'     => "Term {$setting}",
				)
			);

			if ( 'default' !== $setting ) {
				update_term_meta( $term_id, self::NOINDEX_META_KEY, $setting );
			}

			self::$ids[ "term_{$setting}" ] = $term_id;

			wp_set_object_terms( self::$ids['post'], array( $term_id ), self::TAXONOMY, true );
		}

		self::$ids['category_noindex'] = $factory->category->create( array( 'name' => 'Hidden category' ) );
		update_term_meta( self::$ids['category_noindex'], self::NOINDEX_META_KEY, 'noindex' );
		wp_set_post_terms( self::$ids['post'], array( self::$ids['category_noindex'] ), 'category', true );

		set_post_format( self::$ids['post'], 'aside' );
	}

	/**
	 * Register the taxonomy used by the test class.
	 *
	 * Registered for the fixtures as well as for each test: the fixtures are
	 * created before the test class's taxonomies are.
	 */
	public static function register_taxonomy() {
		register_taxonomy(
			self::TAXONOMY,
			array( 'post' ),
			array(
				'public' => true,
			)
		);
	}

	/**
	 * Register the taxonomies used by the test class.
	 */
	public function register_post_types() {
		self::register_taxonomy();
	}

	/**
	 * Reset the sitemaps server after each test.
	 */
	public function tear_down() {
		$this->reset_sitemap_server();
		parent::tear_down();
	}

	/**
	 * Get a fresh sitemaps server.
	 *
	 * The providers are registered when the server is created, so settings
	 * must be set before calling this.
	 *
	 * @return \WP_Sitemaps The sitemaps server.
	 */
	public function get_sitemaps_server() {
		$this->reset_sitemap_server();
		return wp_sitemaps_get_server();
	}

	/**
	 * Get the URLs in a page of a taxonomy's sitemap.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $page_num Optional. Page of results. Default 1.
	 * @return string[] The URLs.
	 */
	public function get_taxonomy_sitemap_urls( $taxonomy, $page_num = 1 ) {
		$provider = $this->get_sitemaps_server()->registry->get_provider( 'taxonomies' );

		return wp_list_pluck( $provider->get_url_list( $page_num, $taxonomy ), 'loc' );
	}

	/**
	 * Get the URLs of term fixtures.
	 *
	 * @param string[] $names Fixture names, without their `term_` prefix.
	 * @return string[] The term links.
	 */
	public function get_term_urls( $names ) {
		return array_map(
			static function ( $name ) {
				return get_term_link( self::$ids[ "term_{$name}" ] );
			},
			$names
		);
	}

	/**
	 * Test the taxonomy sitemaps list exactly the indexed terms.
	 *
	 * @dataProvider data_taxonomy_sitemap_urls
	 *
	 * @param bool     $hidden   Whether the taxonomy is hidden by default.
	 * @param string[] $expected Fixture names of the expected terms.
	 */
	public function test_taxonomy_sitemap_urls( $hidden, $expected ) {
		if ( $hidden ) {
			$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => array( self::TAXONOMY ) ) );
		}

		$this->assertSameSets( $this->get_term_urls( $expected ), $this->get_taxonomy_sitemap_urls( self::TAXONOMY ) );
	}

	/**
	 * Data provider for test_taxonomy_sitemap_urls.
	 *
	 * Shown taxonomies list terms with the default and index settings. Hidden
	 * taxonomies list terms with the index setting only.
	 *
	 * @return array[] Test data.
	 */
	public function data_taxonomy_sitemap_urls() {
		return array(
			'taxonomy shown'  => array( false, array( 'default', 'index' ) ),
			'taxonomy hidden' => array( true, array( 'index' ) ),
		);
	}

	/**
	 * Test a noindexed term is excluded from a built-in taxonomy's sitemap.
	 */
	public function test_noindexed_category_excluded() {
		$urls = $this->get_taxonomy_sitemap_urls( 'category' );

		$this->assertContains( get_term_link( (int) get_option( 'default_category' ) ), $urls, 'Categories with the default setting should be included.' );
		$this->assertNotContains( get_term_link( self::$ids['category_noindex'] ), $urls, 'Categories with the noindex setting should be excluded.' );
	}

	/**
	 * Test hiding a taxonomy doesn't affect other taxonomies' sitemaps.
	 */
	public function test_hidden_taxonomy_does_not_affect_others() {
		$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => array( 'category' ) ) );

		$this->assertSameSets( $this->get_term_urls( array( 'default', 'index' ) ), $this->get_taxonomy_sitemap_urls( self::TAXONOMY ) );
	}

	/**
	 * Test a hidden taxonomy's sitemap is left out of the index if it has no indexed terms.
	 */
	public function test_hidden_taxonomy_without_indexed_terms_not_in_index() {
		delete_term_meta( self::$ids['term_index'], self::NOINDEX_META_KEY );
		$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => array( self::TAXONOMY ) ) );

		$index = wp_list_pluck( $this->get_sitemaps_server()->index->get_sitemap_list(), 'loc' );

		$this->assertNotContains( home_url( '/wp-sitemap-taxonomies-' . self::TAXONOMY . '-1.xml' ), $index, 'The hidden taxonomy should not be in the index.' );
		$this->assertContains( home_url( '/wp-sitemap-taxonomies-category-1.xml' ), $index, 'Other taxonomies should be in the index.' );
	}

	/**
	 * Test changing a term's visibility setting updates the sitemap.
	 *
	 * The sitemap is generated before and after the change, so cached query
	 * results must be invalidated.
	 *
	 * @dataProvider data_changed_term_setting_updates_sitemap
	 *
	 * @param string[] $noindex_taxonomies Taxonomies hidden by default.
	 * @param string   $fixture            Fixture name of the term to change.
	 * @param string   $setting            New visibility setting, empty for the default.
	 * @param bool     $expected           Whether the term should be listed after the change.
	 */
	public function test_changed_term_setting_updates_sitemap( $noindex_taxonomies, $fixture, $setting, $expected ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => $noindex_taxonomies ) );
		$term_id = self::$ids[ "term_{$fixture}" ];

		$this->assertSame( ! $expected, in_array( get_term_link( $term_id ), $this->get_taxonomy_sitemap_urls( self::TAXONOMY ), true ), 'The term should start in the opposite state.' );

		if ( '' === $setting ) {
			delete_term_meta( $term_id, self::NOINDEX_META_KEY );
		} else {
			update_term_meta( $term_id, self::NOINDEX_META_KEY, $setting );
		}

		$this->assertSame( $expected, in_array( get_term_link( $term_id ), $this->get_taxonomy_sitemap_urls( self::TAXONOMY ), true ), 'The sitemap should reflect the changed setting.' );
	}

	/**
	 * Data provider for test_changed_term_setting_updates_sitemap.
	 *
	 * @return array[] Test data.
	 */
	public function data_changed_term_setting_updates_sitemap() {
		return array(
			'shown, default to noindex' => array( array(), 'default', 'noindex', false ),
			'shown, noindex to default' => array( array(), 'noindex', '', true ),
			'shown, noindex to index'   => array( array(), 'noindex', 'index', true ),
			'hidden, default to index'  => array( array( self::TAXONOMY ), 'default', 'index', true ),
			'hidden, index to default'  => array( array( self::TAXONOMY ), 'index', '', false ),
			'hidden, index to noindex'  => array( array( self::TAXONOMY ), 'index', 'noindex', false ),
		);
	}

	/**
	 * Test terms with several meta rows are listed once.
	 *
	 * Guards against the meta query duplicating terms, including terms with
	 * duplicate visibility settings.
	 *
	 * @dataProvider data_terms_listed_once
	 *
	 * @param string[] $noindex_taxonomies Taxonomies hidden by default.
	 * @param string[] $expected           Fixture names of the expected terms.
	 */
	public function test_terms_listed_once( $noindex_taxonomies, $expected ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => $noindex_taxonomies ) );

		foreach ( array( 'default', 'index', 'noindex' ) as $name ) {
			add_term_meta( self::$ids[ "term_{$name}" ], 'vbs_sitemaps_extra', 'one' );
			add_term_meta( self::$ids[ "term_{$name}" ], 'vbs_sitemaps_extra', 'two' );
		}
		add_term_meta( self::$ids['term_index'], self::NOINDEX_META_KEY, 'index' );
		add_term_meta( self::$ids['term_noindex'], self::NOINDEX_META_KEY, 'noindex' );

		$this->assertSameSets( $this->get_term_urls( $expected ), $this->get_taxonomy_sitemap_urls( self::TAXONOMY ) );
	}

	/**
	 * Data provider for test_terms_listed_once.
	 *
	 * @return array[] Test data.
	 */
	public function data_terms_listed_once() {
		return array(
			'taxonomy shown'  => array( array(), array( 'default', 'index' ) ),
			'taxonomy hidden' => array( array( self::TAXONOMY ), array( 'index' ) ),
		);
	}

	/**
	 * Test noindexed terms are excluded from a taxonomy's pages and page count.
	 *
	 * Each page is full and no page is left empty by noindexed terms. Terms
	 * are ordered by ID: default, index, noindex.
	 *
	 * @dataProvider data_taxonomy_pages
	 *
	 * @param string[] $noindex_taxonomies Taxonomies hidden by default.
	 * @param int      $expected_pages     Expected number of pages.
	 * @param string[] $expected           Fixture names of the expected terms, one per page.
	 */
	public function test_taxonomy_pages( $noindex_taxonomies, $expected_pages, $expected ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => $noindex_taxonomies ) );
		add_filter(
			'wp_sitemaps_max_urls',
			static function () {
				return 1;
			}
		);

		$provider = $this->get_sitemaps_server()->registry->get_provider( 'taxonomies' );

		$this->assertSame( $expected_pages, $provider->get_max_num_pages( self::TAXONOMY ), 'Noindexed terms should not be counted.' );

		foreach ( $expected as $page => $name ) {
			$this->assertSameSets( $this->get_term_urls( array( $name ) ), $this->get_taxonomy_sitemap_urls( self::TAXONOMY, $page + 1 ), 'Each page should list its indexed term.' );
		}

		$this->assertSameSets( array(), $this->get_taxonomy_sitemap_urls( self::TAXONOMY, count( $expected ) + 1 ), 'There should be no further page.' );
	}

	/**
	 * Data provider for test_taxonomy_pages.
	 *
	 * @return array[] Test data.
	 */
	public function data_taxonomy_pages() {
		return array(
			'taxonomy shown'  => array( array(), 2, array( 'default', 'index' ) ),
			'taxonomy hidden' => array( array( self::TAXONOMY ), 1, array( 'index' ) ),
		);
	}

	/**
	 * Test other term meta doesn't inflate a taxonomy's page count.
	 *
	 * The terms are filtered by a subquery rather than by a meta query, which
	 * would join the term meta table and have `wp_count_terms()` count a term
	 * once per meta row it holds.
	 *
	 * @dataProvider data_page_count_ignores_other_meta
	 *
	 * @param string[] $noindex_taxonomies Taxonomies hidden by default.
	 * @param int      $expected_pages     Expected number of pages.
	 */
	public function test_page_count_ignores_other_meta( $noindex_taxonomies, $expected_pages ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => $noindex_taxonomies ) );

		foreach ( array( 'default', 'index', 'noindex' ) as $name ) {
			for ( $i = 0; $i < 5; $i++ ) {
				add_term_meta( self::$ids[ "term_{$name}" ], "vbs_sitemaps_extra_{$i}", 'value' );
			}
		}

		// Duplicate settings must not be counted twice either.
		add_term_meta( self::$ids['term_index'], self::NOINDEX_META_KEY, 'index' );
		add_term_meta( self::$ids['term_noindex'], self::NOINDEX_META_KEY, 'noindex' );

		add_filter(
			'wp_sitemaps_max_urls',
			static function () {
				return 1;
			}
		);

		$provider = $this->get_sitemaps_server()->registry->get_provider( 'taxonomies' );

		$this->assertSame( $expected_pages, $provider->get_max_num_pages( self::TAXONOMY ), 'The page count should count each listed term once.' );
	}

	/**
	 * Data provider for test_page_count_ignores_other_meta.
	 *
	 * @return array[] Test data.
	 */
	public function data_page_count_ignores_other_meta() {
		return array(
			'taxonomy shown'  => array( array(), 2 ),
			'taxonomy hidden' => array( array( self::TAXONOMY ), 1 ),
		);
	}

	/**
	 * Test the taxonomy sitemap query filters the terms with a subquery.
	 *
	 * The robots index is read once by its covering index, and is not joined,
	 * so the cost doesn't grow with the amount of term meta a site holds and
	 * the terms need no deduplicating. The term meta is not read at all.
	 *
	 * @dataProvider data_taxonomy_query_uses_subquery
	 *
	 * @param string[] $noindex_taxonomies Taxonomies hidden by default.
	 * @param string   $expected           The expected condition.
	 */
	public function test_taxonomy_query_uses_subquery( $noindex_taxonomies, $expected ) {
		global $wpdb;

		$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => $noindex_taxonomies ) );
		wp_cache_flush();

		$index = DataStore\get_table_name();

		$queries      = array();
		$meta_queries = array();
		add_filter(
			'query',
			static function ( $query ) use ( &$queries, &$meta_queries, $wpdb, $index ) {
				if ( str_contains( $query, $index ) ) {
					$queries[] = $query;
				}
				if ( str_contains( $query, $wpdb->termmeta ) ) {
					$meta_queries[] = $query;
				}
				return $query;
			}
		);

		$this->get_taxonomy_sitemap_urls( self::TAXONOMY );

		$this->assertCount( 0, $meta_queries, 'The sitemap should not read the term meta at all.' );
		$this->assertNotEmpty( $queries, 'The sitemap should read the robots index.' );
		$this->assertStringContainsString( "{$expected} ( SELECT 1 FROM {$index}", $queries[0], 'The terms should be filtered by a subquery.' );
		$this->assertStringContainsString( 'very_basic_seo_robots.directive', $queries[0], 'The subquery should read the index by its directive.' );
		$this->assertStringNotContainsString( "JOIN {$index}", $queries[0], 'The query should not join the robots index.' );
		$this->assertStringNotContainsString( 'DISTINCT', $queries[0], 'The query should not need deduplicating.' );
	}

	/**
	 * Data provider for test_taxonomy_query_uses_subquery.
	 *
	 * @return array[] Test data.
	 */
	public function data_taxonomy_query_uses_subquery() {
		return array(
			'taxonomy shown'  => array( array(), 'NOT EXISTS' ),
			'taxonomy hidden' => array( array( self::TAXONOMY ), 'EXISTS' ),
		);
	}

	/**
	 * Test the conditions only apply to flagged term queries.
	 *
	 * @dataProvider data_conditions_only_apply_to_flagged_queries
	 *
	 * @param string   $query_var Query variable flagging the query.
	 * @param string[] $expected  Fixture names of the expected terms.
	 */
	public function test_conditions_only_apply_to_flagged_queries( $query_var, $expected ) {
		$args = array(
			'taxonomy'   => self::TAXONOMY,
			'fields'     => 'ids',
			'hide_empty' => false,
		);

		$this->assertSameSets(
			array( self::$ids['term_default'], self::$ids['term_index'], self::$ids['term_noindex'] ),
			get_terms( $args ),
			'Unflagged queries should include every term.'
		);

		$args[ $query_var ] = true;

		$expected_ids = array_map(
			static function ( $name ) {
				return self::$ids[ "term_{$name}" ];
			},
			$expected
		);

		$this->assertSameSets( $expected_ids, get_terms( $args ), 'Flagged queries should be filtered by the terms\' settings.' );
	}

	/**
	 * Data provider for test_conditions_only_apply_to_flagged_queries.
	 *
	 * @return array[] Test data.
	 */
	public function data_conditions_only_apply_to_flagged_queries() {
		return array(
			'exclude noindexed' => array( Taxonomies\EXCLUDE_NOINDEXED_QUERY_VAR, array( 'default', 'index' ) ),
			'include indexed'   => array( Taxonomies\INCLUDE_INDEXED_QUERY_VAR, array( 'index' ) ),
		);
	}

	/**
	 * Test an existing meta query in the taxonomy sitemap query is retained.
	 *
	 * @dataProvider data_existing_term_meta_query_retained
	 *
	 * @param string[] $noindex_taxonomies Taxonomies hidden by default.
	 */
	public function test_existing_term_meta_query_retained( $noindex_taxonomies ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => $noindex_taxonomies ) );
		update_term_meta( self::$ids['term_index'], 'vbs_sitemaps_extra', '1' );
		update_term_meta( self::$ids['term_noindex'], 'vbs_sitemaps_extra', '1' );

		add_filter(
			'wp_sitemaps_taxonomies_query_args',
			static function ( $args ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Test query.
				$args['meta_query'] = array(
					array(
						'key'     => 'vbs_sitemaps_extra',
						'compare' => 'EXISTS',
					),
				);
				return $args;
			},
			5
		);

		$this->assertSameSets( $this->get_term_urls( array( 'index' ) ), $this->get_taxonomy_sitemap_urls( self::TAXONOMY ), 'Only the indexed term matching the existing meta query should be included.' );
	}

	/**
	 * Data provider for test_existing_term_meta_query_retained.
	 *
	 * @return array[] Test data.
	 */
	public function data_existing_term_meta_query_retained() {
		return array(
			'taxonomy shown'  => array( array() ),
			'taxonomy hidden' => array( array( self::TAXONOMY ) ),
		);
	}

	/**
	 * Test the post format sitemap is removed if post format archives are hidden.
	 *
	 * @dataProvider data_post_format_sitemap_removed
	 *
	 * @param bool $hidden   Whether post format archives are hidden.
	 * @param bool $expected Whether the post format sitemap should be included.
	 */
	public function test_post_format_sitemap_removed( $hidden, $expected ) {
		if ( $hidden ) {
			$this->set_option( 'very_basic_seo', array( 'noindex_post_format_archives' => true ) );
		}

		$server     = $this->get_sitemaps_server();
		$taxonomies = $server->registry->get_provider( 'taxonomies' )->get_object_subtypes();
		$index      = wp_list_pluck( $server->index->get_sitemap_list(), 'loc' );
		$format_url = home_url( '/wp-sitemap-taxonomies-post_format-1.xml' );

		// Taxonomies the setting does not apply to should remain.
		$this->assertArrayHasKey( 'category', $taxonomies, 'The category sitemap should be included.' );

		if ( $expected ) {
			$this->assertArrayHasKey( 'post_format', $taxonomies, 'The post format sitemap should be included.' );
			$this->assertContains( $format_url, $index, 'The post format sitemap should be in the index.' );
		} else {
			$this->assertArrayNotHasKey( 'post_format', $taxonomies, 'The post format sitemap should not be included.' );
			$this->assertNotContains( $format_url, $index, 'The post format sitemap should not be in the index.' );
		}
	}

	/**
	 * Data provider for test_post_format_sitemap_removed.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_format_sitemap_removed() {
		return array(
			'post format archives shown'  => array( false, true ),
			'post format archives hidden' => array( true, false ),
		);
	}

	/**
	 * Test the post format sitemap is not filtered by the term settings.
	 *
	 * Post formats store no settings of their own, so their query is left
	 * alone: the sitemap is removed outright by its own setting instead.
	 */
	public function test_post_format_sitemap_not_filtered() {
		global $wpdb;

		$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => array( 'post_format' ) ) );
		wp_cache_flush();

		$meta_queries = array();
		add_filter(
			'query',
			static function ( $query ) use ( &$meta_queries, $wpdb ) {
				if ( str_contains( $query, $wpdb->termmeta ) ) {
					$meta_queries[] = $query;
				}
				return $query;
			}
		);

		$urls = $this->get_taxonomy_sitemap_urls( 'post_format' );

		$this->assertSame( array( get_term_link( 'post-format-aside', 'post_format' ) ), $urls, 'The post format should be listed.' );
		$this->assertSame( array(), $meta_queries, 'The query should not reference the term meta table.' );
	}

	/**
	 * Test a taxonomy sitemap short-circuited by another plugin is not modified.
	 */
	public function test_short_circuited_taxonomy_url_list_not_modified() {
		$short_circuit = array( array( 'loc' => 'https://example.org/' ), array() );
		add_filter(
			'wp_sitemaps_taxonomies_pre_url_list',
			static function () use ( $short_circuit ) {
				return $short_circuit;
			},
			5
		);

		$provider = $this->get_sitemaps_server()->registry->get_provider( 'taxonomies' );

		$this->assertSame( $short_circuit, $provider->get_url_list( 1, self::TAXONOMY ) );
	}
}
