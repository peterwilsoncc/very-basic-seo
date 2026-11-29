<?php
/**
 * Test the robots meta tag.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Robots;
use WP_REST_Request;

/**
 * Test the robots meta tag.
 *
 * - Posts have a robots setting of default, index or noindex, stored in post
 *   meta and updated via the REST API. The default is not stored.
 * - Date, author and post format archives can be hidden from search engines
 *   via the settings, off by default.
 */
class Test_Robots extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Create shared fixtures.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		$date = '2025-06-15 12:00:00';

		self::$ids['administrator'] = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$ids['author']        = $factory->user->create(
			array(
				'role'          => 'author',
				'user_nicename' => 'robots-author',
			)
		);
		self::$ids['other_author']  = $factory->user->create( array( 'role' => 'author' ) );

		foreach ( array( 'default', 'index', 'noindex' ) as $setting ) {
			self::$ids[ "post_{$setting}" ] = $factory->post->create(
				array(
					'post_name'   => "robots-post-{$setting}",
					'post_date'   => $date,
					'post_author' => self::$ids['author'],
				)
			);
			set_post_format( self::$ids[ "post_{$setting}" ], 'aside' );

			self::$ids[ "page_{$setting}" ] = $factory->post->create(
				array(
					'post_type' => 'page',
					'post_name' => "robots-page-{$setting}",
				)
			);

			if ( 'default' !== $setting ) {
				update_post_meta( self::$ids[ "post_{$setting}" ], Robots\META_KEY, $setting );
				update_post_meta( self::$ids[ "page_{$setting}" ], Robots\META_KEY, $setting );
			}
		}

		self::$ids['static_front'] = self::$ids['page_noindex'];
		self::$ids['blog']         = self::$ids['page_index'];
	}

	/**
	 * Register post types used by the test class.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_robots',
			array(
				'public'       => true,
				'show_in_rest' => true,
			)
		);
		register_post_type(
			'vbs_robots_private',
			array(
				'public' => false,
			)
		);
		register_post_type(
			'vbs_robots_noview',
			array(
				'public'             => true,
				'publicly_queryable' => false,
			)
		);

		// The robots meta is registered on init, before the test post types.
		Robots\register_robots_meta();
	}

	/**
	 * Get the robots directives rendered in the head of the current request.
	 *
	 * @return string[] The directives, eg noindex or follow.
	 */
	public function get_rendered_robots_directives() {
		$meta = $this->get_rendered_meta_tags();
		$this->assertArrayHasKey( 'robots', $meta, 'The robots meta tag should be rendered.' );
		$this->assertCount( 1, $meta['robots'], 'There should be one robots meta tag.' );

		return array_map( 'trim', explode( ',', $meta['robots'][0] ) );
	}

	/**
	 * Make a REST API request to update a post's robots setting.
	 *
	 * @param int   $post_id Post ID.
	 * @param mixed $value   Robots setting.
	 * @param int   $user_id User making the request.
	 * @return \WP_REST_Response The response.
	 */
	public function update_robots_via_rest( $post_id, $value, $user_id ) {
		wp_set_current_user( $user_id );

		$post    = get_post( $post_id );
		$base    = 'page' === $post->post_type ? 'pages' : 'posts';
		$request = new WP_REST_Request( 'POST', "/wp/v2/{$base}/{$post_id}" );
		$request->set_body_params( array( 'meta' => array( Robots\META_KEY => $value ) ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Test the robots meta is registered for public post types.
	 *
	 * @dataProvider data_robots_meta_registered
	 *
	 * @param string $post_type Post type.
	 */
	public function test_robots_meta_registered( $post_type ) {
		$registered = get_registered_meta_keys( 'post', $post_type );

		$this->assertArrayHasKey( Robots\META_KEY, $registered, 'The robots meta should be registered.' );
		$this->assertTrue( $registered[ Robots\META_KEY ]['single'], 'The robots meta should be single.' );
		$this->assertSame( '', $registered[ Robots\META_KEY ]['default'], 'The default should be an empty string.' );
		$this->assertSame( array( '', 'index', 'noindex' ), $registered[ Robots\META_KEY ]['show_in_rest']['schema']['enum'], 'The REST API should accept the default, index and noindex.' );
		$this->assertTrue( post_type_supports( $post_type, 'custom-fields' ), 'The post type should support custom fields so the meta is in the REST API.' );
	}

	/**
	 * Data provider for test_robots_meta_registered.
	 *
	 * @return array[] Test data.
	 */
	public function data_robots_meta_registered() {
		return array(
			'post'               => array( 'post' ),
			'page'               => array( 'page' ),
			'public custom type' => array( 'vbs_robots' ),
		);
	}

	/**
	 * Test the robots meta is not registered for other post types.
	 *
	 * @dataProvider data_robots_meta_not_registered
	 *
	 * @param string $post_type Post type.
	 */
	public function test_robots_meta_not_registered( $post_type ) {
		$this->assertArrayNotHasKey( Robots\META_KEY, get_registered_meta_keys( 'post', $post_type ) );
	}

	/**
	 * Data provider for test_robots_meta_not_registered.
	 *
	 * @return array[] Test data.
	 */
	public function data_robots_meta_not_registered() {
		return array(
			'attachment'               => array( 'attachment' ),
			'non-public post type'     => array( 'vbs_robots_private' ),
			'non-viewable public type' => array( 'vbs_robots_noview' ),
		);
	}

	/**
	 * Test index and noindex are stored.
	 *
	 * @dataProvider data_valid_robots_meta_stored
	 *
	 * @param string $value Robots setting.
	 */
	public function test_valid_robots_meta_stored( $value ) {
		$post_id = self::factory()->post->create();

		update_post_meta( $post_id, Robots\META_KEY, $value );

		$this->assertSame( array( $value ), get_post_meta( $post_id, Robots\META_KEY, false ), 'Only one value should be stored.' );
		$this->assertSame( $value, Robots\get_post_robots( $post_id ) );
	}

	/**
	 * Data provider for test_valid_robots_meta_stored.
	 *
	 * @return array[] Test data.
	 */
	public function data_valid_robots_meta_stored() {
		return array(
			'index'   => array( 'index' ),
			'noindex' => array( 'noindex' ),
		);
	}

	/**
	 * Test the default robots setting is not stored.
	 *
	 * Any value other than index or noindex is the default.
	 *
	 * @dataProvider data_default_robots_meta_not_stored
	 *
	 * @param mixed $value Robots setting.
	 */
	public function test_default_robots_meta_not_stored( $value ) {
		$post_id = self::factory()->post->create();

		update_post_meta( $post_id, Robots\META_KEY, $value );
		add_post_meta( $post_id, Robots\META_KEY, $value );

		$this->assertFalse( metadata_exists( 'post', $post_id, Robots\META_KEY ), 'The default should not be stored.' );
		$this->assertSame( '', Robots\get_post_robots( $post_id ), 'The setting should be the default.' );
	}

	/**
	 * Test setting a stored robots setting to the default deletes it.
	 *
	 * @dataProvider data_default_robots_meta_not_stored
	 *
	 * @param mixed $value Robots setting.
	 */
	public function test_default_robots_meta_deletes_stored_setting( $value ) {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, Robots\META_KEY, 'noindex' );

		update_post_meta( $post_id, Robots\META_KEY, $value );

		$this->assertFalse( metadata_exists( 'post', $post_id, Robots\META_KEY ) );
	}

	/**
	 * Data provider for:
	 * - test_default_robots_meta_not_stored
	 * - test_default_robots_meta_deletes_stored_setting
	 *
	 * @return array[] Test data.
	 */
	public function data_default_robots_meta_not_stored() {
		return array(
			'empty string'   => array( '' ),
			'default string' => array( 'default' ),
			'invalid string' => array( 'nofollow' ),
			'uppercase'      => array( 'NOINDEX' ),
			'boolean'        => array( true ),
			'array'          => array( array( 'noindex' ) ),
		);
	}

	/**
	 * Test the robots setting can be updated via the REST API.
	 *
	 * @dataProvider data_update_robots_via_rest
	 *
	 * @param string|null $initial  Initial robots setting, null for the default.
	 * @param string|null $value    Robots setting to save.
	 * @param string      $expected Expected robots setting.
	 */
	public function test_update_robots_via_rest( $initial, $value, $expected ) {
		$post_id = self::factory()->post->create( array( 'post_author' => self::$ids['author'] ) );
		if ( null !== $initial ) {
			update_post_meta( $post_id, Robots\META_KEY, $initial );
		}

		$response = $this->update_robots_via_rest( $post_id, $value, self::$ids['author'] );

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( $expected, $response->get_data()['meta'][ Robots\META_KEY ], 'The response should include the setting.' );
		$this->assertSame( $expected, Robots\get_post_robots( $post_id ), 'The setting should be saved.' );
		$this->assertSame( '' !== $expected, metadata_exists( 'post', $post_id, Robots\META_KEY ), 'Only index and noindex should be stored.' );
	}

	/**
	 * Data provider for test_update_robots_via_rest.
	 *
	 * @return array[] Test data.
	 */
	public function data_update_robots_via_rest() {
		return array(
			'set noindex'                => array( null, 'noindex', 'noindex' ),
			'set index'                  => array( null, 'index', 'index' ),
			'set default'                => array( null, '', '' ),
			'noindex to index'           => array( 'noindex', 'index', 'index' ),
			'noindex to default'         => array( 'noindex', '', '' ),
			'index to default'           => array( 'index', '', '' ),
			'noindex to default as null' => array( 'noindex', null, '' ),
		);
	}

	/**
	 * Test the robots setting can be updated for pages via the REST API.
	 */
	public function test_update_page_robots_via_rest() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$response = $this->update_robots_via_rest( $page_id, 'noindex', self::$ids['administrator'] );

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( 'noindex', Robots\get_post_robots( $page_id ) );
	}

	/**
	 * Test the REST API rejects invalid robots settings.
	 */
	public function test_update_robots_via_rest_invalid_value() {
		$post_id = self::factory()->post->create( array( 'post_author' => self::$ids['author'] ) );

		$response = $this->update_robots_via_rest( $post_id, 'nofollow', self::$ids['author'] );

		$this->assertSame( 400, $response->get_status(), 'The request should be rejected.' );
		$this->assertFalse( metadata_exists( 'post', $post_id, Robots\META_KEY ), 'Nothing should be stored.' );
	}

	/**
	 * Test users who can't edit a post can't update its robots setting.
	 */
	public function test_update_robots_via_rest_requires_permission() {
		$post_id = self::factory()->post->create( array( 'post_author' => self::$ids['author'] ) );

		$response = $this->update_robots_via_rest( $post_id, 'noindex', self::$ids['other_author'] );

		$this->assertSame( 403, $response->get_status(), 'The request should be forbidden.' );
		$this->assertFalse( metadata_exists( 'post', $post_id, Robots\META_KEY ), 'Nothing should be stored.' );
	}

	/**
	 * Test the robots setting is included in REST API responses.
	 *
	 * @dataProvider data_robots_in_rest_response
	 *
	 * @param string $fixture  Fixture name.
	 * @param string $expected Expected robots setting.
	 */
	public function test_robots_in_rest_response( $fixture, $expected ) {
		wp_set_current_user( self::$ids['administrator'] );

		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . self::$ids[ $fixture ] );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( $expected, $response->get_data()['meta'][ Robots\META_KEY ] );
	}

	/**
	 * Data provider for test_robots_in_rest_response.
	 *
	 * @return array[] Test data.
	 */
	public function data_robots_in_rest_response() {
		return array(
			'default' => array( 'post_default', '' ),
			'index'   => array( 'post_index', 'index' ),
			'noindex' => array( 'post_noindex', 'noindex' ),
		);
	}

	/**
	 * Test the robots meta tag of posts and pages.
	 *
	 * @dataProvider data_singular_robots
	 *
	 * @param string $path             Path to request.
	 * @param bool   $expected_noindex Whether the request should be noindexed.
	 * @param array  $context          Request context, see set_context().
	 */
	public function test_singular_robots( $path, $expected_noindex, $context ) {
		$this->set_context( $context );
		$this->go_to( home_url( $path ) );

		$directives = $this->get_rendered_robots_directives();

		if ( $expected_noindex ) {
			$this->assertContains( 'noindex', $directives, 'The request should be noindexed.' );
			$this->assertContains( 'follow', $directives, 'Links should be followed.' );
		} else {
			$this->assertNotContains( 'noindex', $directives, 'The request should be indexed.' );
		}
	}

	/**
	 * Data provider for test_singular_robots.
	 *
	 * @return array[] Test data.
	 */
	public function data_singular_robots() {
		$static = array( 'static' => true );

		return array(
			'post, default'                   => array( '/2025/06/15/robots-post-default/', false, array() ),
			'post, index'                     => array( '/2025/06/15/robots-post-index/', false, array() ),
			'post, noindex'                   => array( '/2025/06/15/robots-post-noindex/', true, array() ),
			'post, noindex, plain permalinks' => array( '/?name=robots-post-noindex', true, array( 'permalinks' => 'plain' ) ),
			'page, default'                   => array( '/robots-page-default/', false, array() ),
			'page, index'                     => array( '/robots-page-index/', false, array() ),
			'page, noindex'                   => array( '/robots-page-noindex/', true, array() ),
			'static front page, noindex'      => array( '/', true, $static ),
			'posts page, index'               => array( '/robots-page-index/', false, $static ),
		);
	}

	/**
	 * Test posts using the default setting follow their post type's setting.
	 *
	 * @dataProvider data_post_type_default_robots
	 *
	 * @param string   $path             Path to request.
	 * @param string[] $post_types       Post types hidden by default.
	 * @param bool     $expected_noindex Whether the request should be noindexed.
	 */
	public function test_post_type_default_robots( $path, $post_types, $expected_noindex ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => $post_types ) );
		$this->go_to( home_url( $path ) );

		$directives = $this->get_rendered_robots_directives();

		if ( $expected_noindex ) {
			$this->assertContains( 'noindex', $directives, 'The request should be noindexed.' );
			$this->assertContains( 'follow', $directives, 'Links should be followed.' );
		} else {
			$this->assertNotContains( 'noindex', $directives, 'The request should be indexed.' );
		}
	}

	/**
	 * Data provider for test_post_type_default_robots.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_type_default_robots() {
		return array(
			// The default follows the post type.
			'post, default, posts hidden'  => array( '/2025/06/15/robots-post-default/', array( 'post' ), true ),
			'page, default, pages hidden'  => array( '/robots-page-default/', array( 'page' ), true ),
			'post, default, pages hidden'  => array( '/2025/06/15/robots-post-default/', array( 'page' ), false ),
			'page, default, posts hidden'  => array( '/robots-page-default/', array( 'post' ), false ),

			// The post's own setting takes priority.
			'post, index, posts hidden'    => array( '/2025/06/15/robots-post-index/', array( 'post' ), false ),
			'post, noindex, none hidden'   => array( '/2025/06/15/robots-post-noindex/', array(), true ),

			// Archives are not affected.
			'author archive, posts hidden' => array( '/author/robots-author/', array( 'post' ), false ),
			'home, posts hidden'           => array( '/', array( 'post' ), false ),
		);
	}

	/**
	 * Test the posts page follows the page post type's setting.
	 */
	public function test_posts_page_follows_post_type_default() {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => array( 'page' ) ) );
		$this->set_option( 'show_on_front', 'page' );
		$this->set_option( 'page_on_front', self::$ids['page_index'] );
		$this->set_option( 'page_for_posts', self::$ids['page_default'] );
		$this->go_to( get_permalink( self::$ids['page_default'] ) );

		$this->assertTrue( is_home(), 'The request should be the posts page.' );
		$this->assertContains( 'noindex', $this->get_rendered_robots_directives() );
	}

	/**
	 * Test the post type's default robots setting.
	 *
	 * @dataProvider data_get_post_type_robots
	 *
	 * @param mixed  $setting   The stored post types setting.
	 * @param string $post_type Post type.
	 * @param string $expected  Expected robots setting.
	 */
	public function test_get_post_type_robots( $setting, $post_type, $expected ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => $setting ) );

		$this->assertSame( $expected, Robots\get_post_type_robots( $post_type ) );
	}

	/**
	 * Data provider for test_get_post_type_robots.
	 *
	 * @return array[] Test data.
	 */
	public function data_get_post_type_robots() {
		return array(
			'hidden'         => array( array( 'post', 'page' ), 'page', 'noindex' ),
			'not hidden'     => array( array( 'post' ), 'page', 'index' ),
			'none hidden'    => array( array(), 'post', 'index' ),
			'invalid stored' => array( 'post', 'post', 'index' ),
		);
	}

	/**
	 * Test the posts page's robots setting applies to the posts page.
	 */
	public function test_posts_page_noindex() {
		$this->set_option( 'show_on_front', 'page' );
		$this->set_option( 'page_on_front', self::$ids['page_default'] );
		$this->set_option( 'page_for_posts', self::$ids['page_noindex'] );
		$this->go_to( get_permalink( self::$ids['page_noindex'] ) );

		$this->assertTrue( is_home(), 'The request should be the posts page.' );
		$this->assertContains( 'noindex', $this->get_rendered_robots_directives() );
	}

	/**
	 * Test the archive robots settings.
	 *
	 * @dataProvider data_archive_robots
	 *
	 * @param string $path             Path to request.
	 * @param string $setting          Archive setting to enable, empty for none.
	 * @param bool   $expected_noindex Whether the request should be noindexed.
	 */
	public function test_archive_robots( $path, $setting, $expected_noindex ) {
		if ( $setting ) {
			$this->set_option( 'very_basic_seo', array( $setting => true ) );
		}
		$this->go_to( home_url( $path ) );

		$directives = $this->get_rendered_robots_directives();

		if ( $expected_noindex ) {
			$this->assertContains( 'noindex', $directives, 'The request should be noindexed.' );
			$this->assertContains( 'follow', $directives, 'Links should be followed.' );
		} else {
			$this->assertNotContains( 'noindex', $directives, 'The request should be indexed.' );
		}
	}

	/**
	 * Data provider for test_archive_robots.
	 *
	 * @return array[] Test data.
	 */
	public function data_archive_robots() {
		return array(
			// Off by default.
			'date archive, default'             => array( '/2025/06/', '', false ),
			'author archive, default'           => array( '/author/robots-author/', '', false ),
			'post format archive, default'      => array( '/type/aside/', '', false ),

			// Enabled.
			'year archive'                      => array( '/2025/', 'noindex_date_archives', true ),
			'month archive'                     => array( '/2025/06/', 'noindex_date_archives', true ),
			'day archive'                       => array( '/2025/06/15/', 'noindex_date_archives', true ),
			'date archive, page 2'              => array( '/2025/06/page/2/', 'noindex_date_archives', true ),
			'author archive'                    => array( '/author/robots-author/', 'noindex_author_archives', true ),
			'author archive, page 2'            => array( '/author/robots-author/page/2/', 'noindex_author_archives', true ),
			'post format archive'               => array( '/type/aside/', 'noindex_post_format_archives', true ),
			'post format archive, page 2'       => array( '/type/aside/page/2/', 'noindex_post_format_archives', true ),

			// Each setting only applies to its archive.
			'date archive, author setting'      => array( '/2025/06/', 'noindex_author_archives', false ),
			'author archive, date setting'      => array( '/author/robots-author/', 'noindex_date_archives', false ),
			'post format archive, date setting' => array( '/type/aside/', 'noindex_date_archives', false ),
			'category, date setting'            => array( '/category/uncategorized/', 'noindex_date_archives', false ),
			'home, date setting'                => array( '/', 'noindex_date_archives', false ),

			// Archive settings don't apply to posts in the archive.
			'post in author archive'            => array( '/2025/06/15/robots-post-default/', 'noindex_author_archives', false ),
		);
	}

	/**
	 * Test the site-wide "Discourage search engines" setting takes priority.
	 *
	 * An index setting does not remove WordPress Core's noindex, and follow is
	 * not added alongside Core's nofollow.
	 *
	 * @dataProvider data_discourage_search_engines
	 *
	 * @param string $path Path to request.
	 */
	public function test_discourage_search_engines( $path ) {
		$this->set_option( 'blog_public', '0' );
		$this->go_to( home_url( $path ) );

		$directives = $this->get_rendered_robots_directives();

		$this->assertContains( 'noindex', $directives, 'The request should be noindexed.' );
		$this->assertContains( 'nofollow', $directives, 'Links should not be followed.' );
		$this->assertNotContains( 'follow', $directives, 'Follow should not be added alongside nofollow.' );
	}

	/**
	 * Data provider for test_discourage_search_engines.
	 *
	 * @return array[] Test data.
	 */
	public function data_discourage_search_engines() {
		return array(
			'post, index'   => array( '/2025/06/15/robots-post-index/' ),
			'post, noindex' => array( '/2025/06/15/robots-post-noindex/' ),
		);
	}

	/**
	 * Test Core's noindex of search results is retained.
	 */
	public function test_search_results_noindexed() {
		$this->go_to( home_url( '/?s=robots' ) );

		$this->assertContains( 'noindex', $this->get_rendered_robots_directives() );
	}
}
