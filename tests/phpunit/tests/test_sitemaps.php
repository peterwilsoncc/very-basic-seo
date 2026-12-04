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
	 * Create shared fixtures.
	 *
	 * Each post type has a post with each robots setting: default, index and
	 * noindex.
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
	}

	/**
	 * Register post types used by the test class.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_sitemaps',
			array(
				'public' => true,
			)
		);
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
}
