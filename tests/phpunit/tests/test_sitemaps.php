<?php
/**
 * Test the sitemaps.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Sitemaps;

/**
 * Test the sitemaps.
 *
 * - Posts with a noindex setting are excluded from the post type sitemaps,
 *   including their page counts.
 * - Terms with a noindex setting are excluded from the taxonomy sitemaps,
 *   including their page counts.
 * - The users sitemap is removed if author archives are hidden.
 * - The post format sitemap is removed if post format archives are hidden.
 */
class Test_Sitemaps extends Test_Case {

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
	 * Each post type has a post with each robots setting: default, index and
	 * noindex, and so does the test class's taxonomy. Every term is given a
	 * post, as Core only lists terms that have one.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$ids['author'] = $factory->user->create( array( 'role' => 'author' ) );

		foreach ( array( 'post', 'page', 'vbs_sitemaps' ) as $post_type ) {
			foreach ( array( 'default', 'index', 'noindex' ) as $setting ) {
				$id = $factory->post->create(
					array(
						'post_type'   => $post_type,
						'post_author' => self::$ids['author'],
					)
				);

				if ( 'default' !== $setting ) {
					update_post_meta( $id, self::NOINDEX_META_KEY, $setting );
				}

				self::$ids[ "{$post_type}_{$setting}" ] = $id;
			}
		}

		set_post_format( self::$ids['post_default'], 'aside' );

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

			wp_set_object_terms( self::$ids['post_default'], array( $term_id ), self::TAXONOMY, true );
		}

		self::$ids['category_noindex'] = $factory->category->create( array( 'name' => 'Hidden category' ) );
		update_term_meta( self::$ids['category_noindex'], self::NOINDEX_META_KEY, 'noindex' );
		wp_set_post_terms( self::$ids['post_default'], array( self::$ids['category_noindex'] ), 'category', true );
	}

	/**
	 * Register the taxonomy used by the test class.
	 *
	 * Registered for the fixtures as well as for each test: the fixtures are
	 * created before the test class's post types and taxonomies are.
	 */
	public static function register_taxonomy() {
		register_taxonomy(
			self::TAXONOMY,
			array( 'post', 'vbs_sitemaps' ),
			array(
				'public' => true,
			)
		);
	}

	/**
	 * Register post types and taxonomies used by the test class.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_sitemaps',
			array(
				'public' => true,
			)
		);

		self::register_taxonomy();
	}

	/**
	 * Reset the sitemaps server after each test.
	 */
	public function tear_down() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Resetting Core's sitemaps server.
		$GLOBALS['wp_sitemaps'] = null;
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
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Resetting Core's sitemaps server.
		$GLOBALS['wp_sitemaps'] = null;
		return wp_sitemaps_get_server();
	}

	/**
	 * Get the URLs in the first page of a post type's sitemap.
	 *
	 * @param string $post_type Post type.
	 * @return string[] The URLs.
	 */
	public function get_post_type_sitemap_urls( $post_type ) {
		$provider = $this->get_sitemaps_server()->registry->get_provider( 'posts' );

		return wp_list_pluck( $provider->get_url_list( 1, $post_type ), 'loc' );
	}

	/**
	 * Test the post type sitemaps list exactly the indexed posts.
	 *
	 * @dataProvider data_post_type_sitemap_urls
	 *
	 * @param string   $post_type Post type.
	 * @param bool     $hidden    Whether the post type is hidden by default.
	 * @param string[] $expected  Fixture names of the expected posts.
	 */
	public function test_post_type_sitemap_urls( $post_type, $hidden, $expected ) {
		if ( $hidden ) {
			$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => array( $post_type ) ) );
		}

		$expected_urls = array_map(
			static function ( $name ) use ( $post_type ) {
				return get_permalink( self::$ids[ "{$post_type}_{$name}" ] );
			},
			$expected
		);

		// Core lists the home page in the page sitemap if it shows the latest posts.
		if ( 'page' === $post_type && 'posts' === get_option( 'show_on_front' ) ) {
			array_unshift( $expected_urls, home_url( '/' ) );
		}

		$this->assertSameSets( $expected_urls, $this->get_post_type_sitemap_urls( $post_type ) );
	}

	/**
	 * Data provider for test_post_type_sitemap_urls.
	 *
	 * Shown post types list posts with the default and index settings. Hidden
	 * post types list posts with the index setting only.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_type_sitemap_urls() {
		return array(
			'post, shown'              => array( 'post', false, array( 'default', 'index' ) ),
			'page, shown'              => array( 'page', false, array( 'default', 'index' ) ),
			'custom post type, shown'  => array( 'vbs_sitemaps', false, array( 'default', 'index' ) ),
			'post, hidden'             => array( 'post', true, array( 'index' ) ),
			'page, hidden'             => array( 'page', true, array( 'index' ) ),
			'custom post type, hidden' => array( 'vbs_sitemaps', true, array( 'index' ) ),
		);
	}

	/**
	 * Test hiding a post type doesn't affect other post types' sitemaps.
	 */
	public function test_hidden_post_type_does_not_affect_others() {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => array( 'page' ) ) );

		$urls = $this->get_post_type_sitemap_urls( 'post' );

		$this->assertContains( get_permalink( self::$ids['post_default'] ), $urls, 'Posts with the default setting should be included.' );
		$this->assertNotContains( get_permalink( self::$ids['post_noindex'] ), $urls, 'Posts with the noindex setting should be excluded.' );
	}

	/**
	 * Test a hidden post type's sitemap is left out of the index if it has no indexed posts.
	 */
	public function test_hidden_post_type_without_indexed_posts_not_in_index() {
		delete_post_meta( self::$ids['vbs_sitemaps_index'], self::NOINDEX_META_KEY );
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => array( 'vbs_sitemaps' ) ) );

		$index = wp_list_pluck( $this->get_sitemaps_server()->index->get_sitemap_list(), 'loc' );

		$this->assertNotContains( home_url( '/wp-sitemap-posts-vbs_sitemaps-1.xml' ), $index, 'The hidden post type should not be in the index.' );
		$this->assertContains( home_url( '/wp-sitemap-posts-post-1.xml' ), $index, 'Other post types should be in the index.' );
	}

	/**
	 * Test a shown post type's sitemap excludes noindexed posts in the query.
	 *
	 * The query uses a `NOT EXISTS` condition rather than joining the post
	 * meta table, and the posts' meta isn't queried separately. The condition
	 * quotes the posts table's ID column so WP_Query's cache key for `ids`
	 * queries isn't changed by it.
	 */
	public function test_shown_post_type_query_excludes_noindexed() {
		global $wpdb;

		wp_cache_flush();

		$requests = array();
		add_filter(
			'posts_request',
			static function ( $request ) use ( &$requests ) {
				$requests[] = $request;
				return $request;
			}
		);

		$meta_queries = array();
		add_filter(
			'query',
			static function ( $query ) use ( &$meta_queries, $wpdb ) {
				if ( str_contains( $query, $wpdb->postmeta ) ) {
					$meta_queries[] = $query;
				}
				return $query;
			}
		);

		$this->get_post_type_sitemap_urls( 'post' );

		$this->assertCount( 1, $requests, 'There should be one posts query.' );
		$this->assertStringContainsString( "NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta}", $requests[0], 'The query should exclude noindexed posts with a NOT EXISTS condition.' );
		$this->assertStringContainsString( "very_basic_seo_robots.post_id = {$wpdb->posts}.`ID` AND", $requests[0], 'The condition should quote the ID column.' );
		$this->assertStringNotContainsString( "JOIN {$wpdb->postmeta}", $requests[0], 'The query should not join the post meta table.' );
		$this->assertStringNotContainsString( 'GROUP BY', $requests[0], 'The query should not be grouped.' );
		$this->assertCount( 1, $meta_queries, 'Only the sitemap query should reference the post meta table.' );
	}

	/**
	 * Test the noindex condition only applies to flagged queries.
	 */
	public function test_noindex_condition_only_applies_to_flagged_queries() {
		$args = array(
			'post_type'        => 'post',
			'fields'           => 'ids',
			'suppress_filters' => false,
		);

		$this->assertContains( self::$ids['post_noindex'], get_posts( $args ), 'Unflagged queries should include noindexed posts.' );

		$args[ Sitemaps\EXCLUDE_NOINDEXED_QUERY_VAR ] = true;

		$flagged = get_posts( $args );

		$this->assertNotContains( self::$ids['post_noindex'], $flagged, 'Flagged queries should exclude noindexed posts.' );
		$this->assertContains( self::$ids['post_default'], $flagged, 'Flagged queries should include posts with the default setting.' );
		$this->assertContains( self::$ids['post_index'], $flagged, 'Flagged queries should include posts with the index setting.' );
	}

	/**
	 * Test changing a post's robots setting updates the sitemap.
	 *
	 * The sitemap is generated before and after the change, so cached query
	 * results must be invalidated.
	 *
	 * @dataProvider data_changed_setting_updates_sitemap
	 *
	 * @param string[] $noindex_post_types Post types hidden by default.
	 * @param string   $fixture            Fixture name of the post to change.
	 * @param string   $setting            New robots setting, empty for the default.
	 * @param bool     $expected           Whether the post should be listed after the change.
	 */
	public function test_changed_setting_updates_sitemap( $noindex_post_types, $fixture, $setting, $expected ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => $noindex_post_types ) );
		$post_id = self::$ids[ "post_{$fixture}" ];

		$this->assertSame( ! $expected, in_array( get_permalink( $post_id ), $this->get_post_type_sitemap_urls( 'post' ), true ), 'The post should start in the opposite state.' );

		if ( '' === $setting ) {
			delete_post_meta( $post_id, self::NOINDEX_META_KEY );
		} else {
			update_post_meta( $post_id, self::NOINDEX_META_KEY, $setting );
		}

		$this->assertSame( $expected, in_array( get_permalink( $post_id ), $this->get_post_type_sitemap_urls( 'post' ), true ), 'The sitemap should reflect the changed setting.' );
	}

	/**
	 * Data provider for test_changed_setting_updates_sitemap.
	 *
	 * @return array[] Test data.
	 */
	public function data_changed_setting_updates_sitemap() {
		return array(
			'shown, default to noindex' => array( array(), 'default', 'noindex', false ),
			'shown, noindex to default' => array( array(), 'noindex', '', true ),
			'shown, noindex to index'   => array( array(), 'noindex', 'index', true ),
			'hidden, default to index'  => array( array( 'post' ), 'default', 'index', true ),
			'hidden, index to default'  => array( array( 'post' ), 'index', '', false ),
			'hidden, index to noindex'  => array( array( 'post' ), 'index', 'noindex', false ),
		);
	}

	/**
	 * Test posts with several meta rows are listed once.
	 *
	 * Guards against joins on the post meta table duplicating posts, including
	 * posts with duplicate robots settings.
	 *
	 * @dataProvider data_posts_listed_once
	 *
	 * @param string[] $noindex_post_types Post types hidden by default.
	 * @param string[] $expected           Fixture names of the expected posts.
	 */
	public function test_posts_listed_once( $noindex_post_types, $expected ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => $noindex_post_types ) );

		foreach ( array( 'default', 'index', 'noindex' ) as $name ) {
			add_post_meta( self::$ids[ "post_{$name}" ], 'vbs_sitemaps_extra', 'one' );
			add_post_meta( self::$ids[ "post_{$name}" ], 'vbs_sitemaps_extra', 'two' );
		}
		add_post_meta( self::$ids['post_index'], self::NOINDEX_META_KEY, 'index' );
		add_post_meta( self::$ids['post_noindex'], self::NOINDEX_META_KEY, 'noindex' );

		$expected_urls = array_map(
			static function ( $name ) {
				return get_permalink( self::$ids[ "post_{$name}" ] );
			},
			$expected
		);

		$this->assertSameSets( $expected_urls, $this->get_post_type_sitemap_urls( 'post' ) );
	}

	/**
	 * Data provider for test_posts_listed_once.
	 *
	 * @return array[] Test data.
	 */
	public function data_posts_listed_once() {
		return array(
			'post type shown'  => array( array(), array( 'default', 'index' ) ),
			'post type hidden' => array( array( 'post' ), array( 'index' ) ),
		);
	}

	/**
	 * Test a hidden post type's sitemap doesn't query each post's meta.
	 *
	 * The query only includes posts with the index setting, so the posts'
	 * robots settings aren't checked.
	 */
	public function test_hidden_post_type_meta_not_queried_per_post() {
		global $wpdb;

		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => array( 'post' ) ) );
		wp_cache_flush();

		$meta_queries = array();
		add_filter(
			'query',
			static function ( $query ) use ( &$meta_queries, $wpdb ) {
				if ( str_contains( $query, $wpdb->postmeta ) ) {
					$meta_queries[] = $query;
				}
				return $query;
			}
		);

		$this->get_post_type_sitemap_urls( 'post' );

		$this->assertCount( 1, $meta_queries, 'Only the sitemap query should reference the post meta table.' );
	}

	/**
	 * Test noindexed posts are excluded from a shown post type's pages and page count.
	 *
	 * Each page is full and no page is left empty by noindexed posts.
	 */
	public function test_shown_post_type_pages() {
		add_filter(
			'wp_sitemaps_max_urls',
			static function () {
				return 1;
			}
		);

		// One post per page, ordered by ID: default, index, noindex.
		$provider = $this->get_sitemaps_server()->registry->get_provider( 'posts' );

		$this->assertSame( 2, $provider->get_max_num_pages( 'post' ), 'Noindexed posts should not be counted.' );
		$this->assertSameSets( array( get_permalink( self::$ids['post_default'] ) ), wp_list_pluck( $provider->get_url_list( 1, 'post' ), 'loc' ), 'The first page should list the post with the default setting.' );
		$this->assertSameSets( array( get_permalink( self::$ids['post_index'] ) ), wp_list_pluck( $provider->get_url_list( 2, 'post' ), 'loc' ), 'The second page should list the indexed post.' );
		$this->assertSameSets( array(), $provider->get_url_list( 3, 'post' ), 'There should be no third page.' );
	}

	/**
	 * Test noindexed posts are excluded from a hidden post type's page count.
	 */
	public function test_hidden_post_type_page_count() {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => array( 'post' ) ) );
		add_filter(
			'wp_sitemaps_max_urls',
			static function () {
				return 1;
			}
		);

		$provider = $this->get_sitemaps_server()->registry->get_provider( 'posts' );

		$this->assertSame( 1, $provider->get_max_num_pages( 'post' ), 'Only the index post should be counted.' );
	}

	/**
	 * Test an existing meta query in the sitemap query is retained.
	 *
	 * @dataProvider data_existing_meta_query_retained
	 *
	 * @param string[] $noindex_post_types Post types hidden by default.
	 */
	public function test_existing_meta_query_retained( $noindex_post_types ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => $noindex_post_types ) );
		update_post_meta( self::$ids['post_index'], 'vbs_sitemaps_extra', '1' );
		update_post_meta( self::$ids['post_noindex'], 'vbs_sitemaps_extra', '1' );

		add_filter(
			'wp_sitemaps_posts_query_args',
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

		$urls = $this->get_post_type_sitemap_urls( 'post' );

		$this->assertSameSets( array( get_permalink( self::$ids['post_index'] ) ), $urls, 'Only the indexed post matching the existing meta query should be included.' );
	}

	/**
	 * Data provider for test_existing_meta_query_retained.
	 *
	 * @return array[] Test data.
	 */
	public function data_existing_meta_query_retained() {
		return array(
			'post type shown'  => array( array() ),
			'post type hidden' => array( array( 'post' ) ),
		);
	}

	/**
	 * Test a sitemap short-circuited by another plugin is not modified.
	 */
	public function test_short_circuited_url_list_not_modified() {
		$short_circuit = array( array( 'loc' => 'https://example.org/' ), array() );
		add_filter(
			'wp_sitemaps_posts_pre_url_list',
			static function () use ( $short_circuit ) {
				return $short_circuit;
			},
			5
		);

		$provider = $this->get_sitemaps_server()->registry->get_provider( 'posts' );

		$this->assertSame( $short_circuit, $provider->get_url_list( 1, 'post' ) );
	}

	/**
	 * Test the sitemap providers and taxonomies for each archive setting.
	 *
	 * @dataProvider data_archive_settings
	 *
	 * @param string $setting                Archive setting to enable, empty for none.
	 * @param bool   $expected_users         Whether the users sitemap should be included.
	 * @param bool   $expected_post_format   Whether the post format sitemap should be included.
	 */
	public function test_archive_settings( $setting, $expected_users, $expected_post_format ) {
		if ( $setting ) {
			$this->set_option( 'very_basic_seo', array( $setting => true ) );
		}

		$server     = $this->get_sitemaps_server();
		$taxonomies = $server->registry->get_provider( 'taxonomies' )->get_object_subtypes();
		$index      = wp_list_pluck( $server->index->get_sitemap_list(), 'loc' );
		$users_url  = home_url( '/wp-sitemap-users-1.xml' );
		$format_url = home_url( '/wp-sitemap-taxonomies-post_format-1.xml' );

		// Taxonomies included by default should remain.
		$this->assertArrayHasKey( 'category', $taxonomies, 'The category sitemap should be included.' );

		if ( $expected_users ) {
			$this->assertNotFalse( $server->registry->get_provider( 'users' ), 'The users provider should be registered.' );
			$this->assertContains( $users_url, $index, 'The users sitemap should be in the index.' );
		} else {
			$this->assertNull( $server->registry->get_provider( 'users' ), 'The users provider should not be registered.' );
			$this->assertNotContains( $users_url, $index, 'The users sitemap should not be in the index.' );
		}

		if ( $expected_post_format ) {
			$this->assertArrayHasKey( 'post_format', $taxonomies, 'The post format sitemap should be included.' );
			$this->assertContains( $format_url, $index, 'The post format sitemap should be in the index.' );
		} else {
			$this->assertArrayNotHasKey( 'post_format', $taxonomies, 'The post format sitemap should not be included.' );
			$this->assertNotContains( $format_url, $index, 'The post format sitemap should not be in the index.' );
		}
	}

	/**
	 * Data provider for test_archive_settings.
	 *
	 * @return array[] Test data.
	 */
	public function data_archive_settings() {
		return array(
			'default'                     => array( '', true, true ),
			'author archives hidden'      => array( 'noindex_author_archives', false, true ),
			'post format archives hidden' => array( 'noindex_post_format_archives', true, false ),
			'date archives hidden'        => array( 'noindex_date_archives', true, true ),
		);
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
