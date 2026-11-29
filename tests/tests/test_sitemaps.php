<?php
/**
 * Test the sitemaps.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Robots;

/**
 * Test the sitemaps.
 *
 * - Posts with a noindex setting are excluded from the post type sitemaps.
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
					update_post_meta( $id, Robots\META_KEY, $setting );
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
		$GLOBALS['wp_sitemaps'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Resetting Core's sitemaps server.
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
		$GLOBALS['wp_sitemaps'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Resetting Core's sitemaps server.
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
	 * Test noindexed posts are excluded from the post type sitemaps.
	 *
	 * @dataProvider data_noindexed_posts_excluded
	 *
	 * @param string $post_type Post type.
	 */
	public function test_noindexed_posts_excluded( $post_type ) {
		$urls = $this->get_post_type_sitemap_urls( $post_type );

		$this->assertContains( get_permalink( self::$ids[ "{$post_type}_default" ] ), $urls, 'Posts with the default setting should be included.' );
		$this->assertContains( get_permalink( self::$ids[ "{$post_type}_index" ] ), $urls, 'Posts with the index setting should be included.' );
		$this->assertNotContains( get_permalink( self::$ids[ "{$post_type}_noindex" ] ), $urls, 'Posts with the noindex setting should be excluded.' );
	}

	/**
	 * Data provider for:
	 * - test_noindexed_posts_excluded
	 * - test_hidden_post_type_includes_indexed_posts_only
	 *
	 * @return array[] Test data.
	 */
	public function data_noindexed_posts_excluded() {
		return array(
			'post'             => array( 'post' ),
			'page'             => array( 'page' ),
			'custom post type' => array( 'vbs_sitemaps' ),
		);
	}

	/**
	 * Test only posts with the index setting are included for hidden post types.
	 *
	 * @dataProvider data_noindexed_posts_excluded
	 *
	 * @param string $post_type Post type.
	 */
	public function test_hidden_post_type_includes_indexed_posts_only( $post_type ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => array( $post_type ) ) );

		$urls = $this->get_post_type_sitemap_urls( $post_type );

		$this->assertContains( get_permalink( self::$ids[ "{$post_type}_index" ] ), $urls, 'Posts with the index setting should be included.' );
		$this->assertNotContains( get_permalink( self::$ids[ "{$post_type}_default" ] ), $urls, 'Posts with the default setting should be excluded.' );
		$this->assertNotContains( get_permalink( self::$ids[ "{$post_type}_noindex" ] ), $urls, 'Posts with the noindex setting should be excluded.' );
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
		delete_post_meta( self::$ids['vbs_sitemaps_index'], Robots\META_KEY );
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => array( 'vbs_sitemaps' ) ) );

		$index = wp_list_pluck( $this->get_sitemaps_server()->index->get_sitemap_list(), 'loc' );

		$this->assertNotContains( home_url( '/wp-sitemap-posts-vbs_sitemaps-1.xml' ), $index, 'The hidden post type should not be in the index.' );
		$this->assertContains( home_url( '/wp-sitemap-posts-post-1.xml' ), $index, 'Other post types should be in the index.' );
	}

	/**
	 * Test the sitemap query for a shown post type has no meta condition.
	 *
	 * Noindexed posts are removed from the entries rather than the query, so
	 * the query doesn't join the post meta table.
	 */
	public function test_shown_post_type_query_has_no_meta_condition() {
		global $wpdb;

		$requests = array();
		add_filter(
			'posts_request',
			static function ( $request ) use ( &$requests ) {
				$requests[] = $request;
				return $request;
			}
		);

		$this->get_post_type_sitemap_urls( 'post' );

		$this->assertCount( 1, $requests, 'There should be one posts query.' );
		$this->assertStringNotContainsString( $wpdb->postmeta, $requests[0], 'The query should not reference the post meta table.' );
		$this->assertStringNotContainsString( 'GROUP BY', $requests[0], 'The query should not be grouped.' );
	}

	/**
	 * Test the post meta of a shown post type's sitemap is queried once.
	 *
	 * The meta cache is primed by the sitemap query, so checking each post's
	 * robots setting doesn't query the database.
	 */
	public function test_shown_post_type_meta_queried_once() {
		global $wpdb;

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

		$this->assertCount( 1, $meta_queries, 'The post meta should be queried once, to prime the cache.' );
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
	 * Test noindexed posts leave no empty entries in a shown post type's sitemap.
	 *
	 * Noindexed posts are included in the page count, so a page containing
	 * only noindexed posts is empty.
	 */
	public function test_shown_post_type_empty_entries_removed() {
		add_filter(
			'wp_sitemaps_max_urls',
			static function () {
				return 1;
			}
		);

		// One post per page, ordered by ID: default, index, noindex.
		$provider = $this->get_sitemaps_server()->registry->get_provider( 'posts' );

		$this->assertSame( 3, $provider->get_max_num_pages( 'post' ), 'Noindexed posts should be included in the page count.' );
		$this->assertSame( array( get_permalink( self::$ids['post_index'] ) ), wp_list_pluck( $provider->get_url_list( 2, 'post' ), 'loc' ), 'The page of the indexed post should list it.' );
		$this->assertSame( array(), $provider->get_url_list( 3, 'post' ), 'The page of the noindexed post should be empty, without an empty entry.' );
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
				$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Test query.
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

		$this->assertSame( array( get_permalink( self::$ids['post_index'] ) ), $urls, 'Only the indexed post matching the existing meta query should be included.' );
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
