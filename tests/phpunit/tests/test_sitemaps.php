<?php
/**
 * Test the sitemaps the plugin removes outright.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

/**
 * Test the sitemaps the plugin removes outright.
 *
 * The users sitemap is removed if author archives are hidden from search
 * engines. The post type and taxonomy sitemaps are filtered rather than
 * removed, see Test_Sitemaps_Posts and Test_Sitemaps_Taxonomies.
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
	 * The author is given a post: Core only lists users who have one.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$ids['author'] = $factory->user->create( array( 'role' => 'author' ) );
		self::$ids['post']   = $factory->post->create( array( 'post_author' => self::$ids['author'] ) );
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
}
