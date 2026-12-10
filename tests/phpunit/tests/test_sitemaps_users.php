<?php
/**
 * Test the users sitemap.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Sitemaps\Users;

/**
 * Test the users sitemap.
 *
 * The sitemap is removed if author archives are hidden from search engines,
 * and, where the setting asks for it, on a site written by a single author.
 * The post type and taxonomy sitemaps are filtered rather than removed, see
 * Test_Sitemaps_Posts and Test_Sitemaps_Taxonomies.
 */
class Test_Sitemaps_Users extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Create shared fixtures.
	 *
	 * The author is given a post: Core only lists users who have one.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$ids['author'] = $factory->user->create( array( 'role' => 'author' ) );
		self::$ids['post']   = $factory->post->create( array( 'post_author' => self::$ids['author'] ) );
	}

	/**
	 * Register the post type used to test the post types the sitemap counts.
	 */
	public function register_post_types() {
		register_post_type( 'vbs_sitemap_cpt', array( 'public' => true ) );
	}

	/**
	 * Reset the sitemaps server after each test.
	 */
	public function tear_down() {
		$this->reset_sitemap_server();
		parent::tear_down();
	}

	/**
	 * Assert whether the users sitemap is offered.
	 *
	 * The sitemap is in the index when it has a page, and its own URL is a
	 * 404 when it has none, so the pages are asserted beside the index.
	 *
	 * @param bool   $expected Whether the users sitemap should be offered.
	 * @param string $message  Message describing the site being tested.
	 */
	public function assert_users_sitemap( $expected, $message ) {
		$server = $this->get_sitemaps_server();
		$index  = wp_list_pluck( $server->index->get_sitemap_list(), 'loc' );
		$url    = home_url( '/wp-sitemap-users-1.xml' );

		if ( $expected ) {
			$this->assertContains( $url, $index, "The users sitemap should be in the index: {$message}." );
			$this->assertSame( 1, $this->get_users_max_num_pages(), "The users sitemap should have a page: {$message}." );

			return;
		}

		$this->assertNotContains( $url, $index, "The users sitemap should not be in the index: {$message}." );
	}

	/**
	 * Get the number of pages the users sitemap has.
	 *
	 * Zero pages leaves the sitemap out of the index and 404s its URL.
	 *
	 * @return int Number of pages, zero where the provider is not registered.
	 */
	public function get_users_max_num_pages() {
		$provider = $this->get_sitemaps_server()->registry->get_provider( 'users' );

		return $provider ? $provider->get_max_num_pages() : 0;
	}

	/**
	 * Turn the single author setting on.
	 */
	public function remove_single_author_sitemap() {
		$this->set_settings( array( 'remove_single_author_users_sitemap' => true ) );
	}

	/**
	 * Create a user with a published post.
	 *
	 * @param string $post_type Optional. Post type of the post. Default `post`.
	 * @return int The user's ID.
	 */
	public function create_author( $post_type = 'post' ) {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );

		self::factory()->post->create(
			array(
				'post_author' => $author,
				'post_type'   => $post_type,
			)
		);

		return $author;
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
	 * Test the users sitemap for each archive setting.
	 *
	 * @dataProvider data_users_sitemap
	 *
	 * @param string $setting  Archive setting to enable, empty for none.
	 * @param bool   $expected Whether the users sitemap should be included.
	 */
	public function test_users_sitemap( $setting, $expected ) {
		if ( $setting ) {
			$this->set_option( 'very_basic_seo', array( $setting => true ) );
		}

		$server    = $this->get_sitemaps_server();
		$index     = wp_list_pluck( $server->index->get_sitemap_list(), 'loc' );
		$users_url = home_url( '/wp-sitemap-users-1.xml' );

		if ( $expected ) {
			$this->assertNotFalse( $server->registry->get_provider( 'users' ), 'The users provider should be registered.' );
			$this->assertContains( $users_url, $index, 'The users sitemap should be in the index.' );
		} else {
			$this->assertNull( $server->registry->get_provider( 'users' ), 'The users provider should not be registered.' );
			$this->assertNotContains( $users_url, $index, 'The users sitemap should not be in the index.' );
		}

		// Sitemaps the setting does not apply to should remain.
		$this->assertContains( home_url( '/wp-sitemap-posts-post-1.xml' ), $index, 'The post sitemap should be in the index.' );
		$this->assertContains( home_url( '/wp-sitemap-taxonomies-category-1.xml' ), $index, 'The category sitemap should be in the index.' );
	}

	/**
	 * Data provider for test_users_sitemap.
	 *
	 * @return array[] Test data.
	 */
	public function data_users_sitemap() {
		return array(
			'default'                     => array( '', true ),
			'author archives hidden'      => array( 'noindex_author_archives', false ),
			'date archives hidden'        => array( 'noindex_date_archives', true ),
			'post format archives hidden' => array( 'noindex_post_format_archives', true ),
		);
	}

	/**
	 * Test the users sitemap is not offered on a site with one author.
	 */
	public function test_users_sitemap_removed_on_a_single_author_site() {
		$this->remove_single_author_sitemap();

		$this->assert_users_sitemap( false, 'one author' );
		$this->assertSame( 0, $this->get_users_max_num_pages(), 'The sitemap should have no pages.' );
	}

	/**
	 * Test the provider is left registered on a single author site.
	 *
	 * The sitemap is answered as a count of pages when one is rendered, not
	 * by taking the provider away as it is registered, so that a request that
	 * is not for a sitemap never asks how many authors the site has.
	 */
	public function test_the_provider_is_left_registered_on_a_single_author_site() {
		$this->remove_single_author_sitemap();

		$this->assertInstanceOf(
			'WP_Sitemaps_Users',
			$this->get_sitemaps_server()->registry->get_provider( 'users' ),
			'The users provider should still be registered.'
		);
	}

	/**
	 * Test the users sitemap is offered once a second author has published.
	 */
	public function test_users_sitemap_kept_with_a_second_author() {
		$this->remove_single_author_sitemap();
		$this->create_author();

		$this->assert_users_sitemap( true, 'two authors' );
	}

	/**
	 * Test a user without a published post is not an author.
	 *
	 * Core only lists users with something published, so a user with nothing
	 * but a draft leaves the site written by one author.
	 */
	public function test_users_sitemap_removed_when_a_second_user_has_nothing_published() {
		$this->remove_single_author_sitemap();

		$user = self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create(
			array(
				'post_author' => $user,
				'post_status' => 'draft',
			)
		);

		$this->assert_users_sitemap( false, 'the second user has only a draft' );
	}

	/**
	 * Test a user with nothing but pages is not an author.
	 *
	 * Core's users sitemap has no author pages for attachments or pages, so
	 * neither does the count of the site's authors.
	 */
	public function test_users_sitemap_removed_when_a_second_user_only_has_pages() {
		$this->remove_single_author_sitemap();
		$this->create_author( 'page' );

		$this->assert_users_sitemap( false, 'the second user has only a page' );
	}

	/**
	 * Test a user with a post of another public post type is an author.
	 */
	public function test_users_sitemap_kept_when_a_second_author_has_a_custom_post_type() {
		$this->remove_single_author_sitemap();
		$this->create_author( 'vbs_sitemap_cpt' );

		$this->assert_users_sitemap( true, 'the second author has a custom post type post' );
	}

	/**
	 * Test a site with nothing published at all is not offered the sitemap.
	 */
	public function test_users_sitemap_removed_when_nothing_is_published() {
		$this->remove_single_author_sitemap();

		wp_trash_post( self::$ids['post'] );

		$this->assert_users_sitemap( false, 'nothing is published' );
	}

	/**
	 * Test the authors counted follow Core's users sitemap query arguments.
	 */
	public function test_users_sitemap_follows_the_query_args_filter() {
		$this->remove_single_author_sitemap();
		$this->create_author( 'vbs_sitemap_cpt' );

		add_filter(
			'wp_sitemaps_users_query_args',
			static function ( $args ) {
				$args['has_published_posts'] = array( 'post' );

				return $args;
			}
		);

		$this->assert_users_sitemap( false, 'the filter leaves out the second author\'s post type' );
	}

	/**
	 * Test the authors are read from the cache Core's own query fills.
	 *
	 * The arguments are Core's, so the two queries are the same query and
	 * share a `user-queries` cache entry: a sitemap request makes one trip to
	 * the database for the authors rather than two.
	 */
	public function test_the_authors_share_cores_cache() {
		global $wpdb;

		$this->create_author();

		$provider = $this->get_sitemaps_server()->registry->get_provider( 'users' );
		$provider->get_url_list( 1 );

		$queries = $wpdb->num_queries;
		$authors = Users\get_authors();

		$this->assertCount( 2, $authors, 'Both authors should be found.' );
		$this->assertSame( $queries, $wpdb->num_queries, 'The authors should have come from the cache Core filled.' );
	}

	/**
	 * Test the site is not looked at when the setting is off.
	 *
	 * The page count is left as it was given, so Core counts the pages as it
	 * would without the plugin.
	 */
	public function test_the_site_is_not_looked_at_without_the_setting() {
		$this->assertNull(
			Users\remove_single_author_sitemap( null ),
			'The page count should be left alone.'
		);
	}

	/**
	 * Test a page count another plugin has already given is left alone.
	 */
	public function test_a_page_count_already_given_is_left_alone() {
		$this->remove_single_author_sitemap();

		$this->assertSame(
			5,
			Users\remove_single_author_sitemap( 5 ),
			'The page count should be left alone.'
		);
	}

	/**
	 * Test hidden author archives take the provider away outright.
	 */
	public function test_hidden_author_archives_remove_the_provider() {
		$this->set_settings(
			array(
				'noindex_author_archives'            => true,
				'remove_single_author_users_sitemap' => true,
			)
		);
		$this->create_author();

		$this->assertNull(
			$this->get_sitemaps_server()->registry->get_provider( 'users' ),
			'The users provider should not be registered.'
		);
		$this->assert_users_sitemap( false, 'author archives are hidden' );
	}
}
