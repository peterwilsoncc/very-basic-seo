<?php
/**
 * Test the robots meta tag.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Robots;

/**
 * Test the robots meta tag.
 *
 * - Posts have a robots setting of default, index or noindex, stored in post
 *   meta. The default is not stored. The REST API is tested in Test_Rest: the
 *   setting is read and written through the plugin's own field rather than
 *   through `meta`.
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
				update_post_meta( self::$ids[ "post_{$setting}" ], self::NOINDEX_META_KEY, $setting );
				update_post_meta( self::$ids[ "page_{$setting}" ], self::NOINDEX_META_KEY, $setting );
			}
		}

		self::$ids['static_front'] = self::$ids['page_noindex'];
		self::$ids['blog']         = self::$ids['page_index'];

		// A post of the post type with an archive, so the archive is not empty.
		self::$ids['archive_post'] = $factory->post->create(
			array(
				'post_type' => 'vbs_robots_archive',
				'post_name' => 'robots-archive-item',
			)
		);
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
			'vbs_robots_archive',
			array(
				'public'      => true,
				'has_archive' => 'vbs-robots-archives',
			)
		);
		register_post_type(
			'vbs_robots_other',
			array(
				'public'      => true,
				'has_archive' => 'vbs-robots-others',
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
	 * Test the robots meta is registered for public post types.
	 *
	 * @dataProvider data_robots_meta_registered
	 *
	 * @param string $post_type Post type.
	 */
	public function test_robots_meta_registered( $post_type ) {
		$registered = get_registered_meta_keys( 'post', $post_type );

		$this->assertArrayHasKey( self::NOINDEX_META_KEY, $registered, 'The robots meta should be registered.' );
		$this->assertTrue( $registered[ self::NOINDEX_META_KEY ]['single'], 'The robots meta should be single.' );
		$this->assertSame( '', $registered[ self::NOINDEX_META_KEY ]['default'], 'The default should be an empty string.' );
		$this->assertFalse( $registered[ self::NOINDEX_META_KEY ]['show_in_rest'], 'The robots setting should not be in the REST API as meta.' );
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
		$this->assertArrayNotHasKey( self::NOINDEX_META_KEY, get_registered_meta_keys( 'post', $post_type ) );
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

		update_post_meta( $post_id, self::NOINDEX_META_KEY, $value );

		$this->assertSame( array( $value ), get_post_meta( $post_id, self::NOINDEX_META_KEY, false ), 'Only one value should be stored.' );
		$this->assertSame( $value, Robots\get_stored_directive( $post_id, 'noindex' ) );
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

		update_post_meta( $post_id, self::NOINDEX_META_KEY, $value );
		add_post_meta( $post_id, self::NOINDEX_META_KEY, $value );

		$this->assertFalse( metadata_exists( 'post', $post_id, self::NOINDEX_META_KEY ), 'The default should not be stored.' );
		$this->assertSame( '', Robots\get_stored_directive( $post_id, 'noindex' ), 'The setting should be the default.' );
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
		update_post_meta( $post_id, self::NOINDEX_META_KEY, 'noindex' );

		update_post_meta( $post_id, self::NOINDEX_META_KEY, $value );

		$this->assertFalse( metadata_exists( 'post', $post_id, self::NOINDEX_META_KEY ) );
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
	 * Test the noindex directive is stored under its own meta key.
	 *
	 * The key is a directive's own, rather than one key holding whichever
	 * directive a post sets, so a directive added later is stored alongside
	 * this one rather than changing how it is stored.
	 */
	public function test_noindex_stored_under_its_own_meta_key() {
		$this->assertSame( self::NOINDEX_META_KEY, Robots\get_directive_meta_key( 'noindex' ) );
	}

	/**
	 * Test every directive a post can set is stored under a key of its own.
	 *
	 * @dataProvider data_every_directive_is_stored
	 *
	 * @param string $directive The directive.
	 * @param array  $storage   How the directive is stored.
	 */
	public function test_every_directive_is_stored( $directive, $storage ) {
		$this->assertSameSets( array( 'meta_key_name', 'set', 'unset' ), array_keys( $storage ), 'A directive should say how it is stored.' );
		$this->assertNotSame( $storage['set'], $storage['unset'], 'A directive set and overridden should be stored differently.' );
		$this->assertSame( $directive, Robots\get_meta_key_directive( $storage['meta_key_name'] ), 'The meta key should be the directive\'s own.' );
		$this->assertSameSets( array( $storage['set'], $storage['unset'] ), Robots\get_directive_values( $directive ), 'The stored values should be the directive set and overridden.' );
	}

	/**
	 * Data provider for test_every_directive_is_stored.
	 *
	 * @return array[] Test data.
	 */
	public function data_every_directive_is_stored() {
		$data = array();

		foreach ( Robots\POST_SETTINGS as $directive => $storage ) {
			$data[ $directive ] = array( $directive, $storage );
		}

		return $data;
	}

	/**
	 * Test a directive a post sets is stored and read back.
	 *
	 * @dataProvider data_directive_round_trips
	 *
	 * @param bool|null $set      The directive as it is set.
	 * @param bool      $stored   Whether the directive should be stored.
	 * @param bool|null $expected The directive as it should be read back.
	 */
	public function test_directive_round_trips( $set, $stored, $expected ) {
		$post_id = self::factory()->post->create();

		$this->assertTrue( Robots\set_post_robots_setting( $post_id, 'noindex', $set ), 'The directive should be one a post can set.' );
		$this->assertSame( $stored, metadata_exists( 'post', $post_id, self::NOINDEX_META_KEY ), 'Only a directive the post sets should be stored.' );
		$this->assertSame( $expected, Robots\get_post_robots_setting( $post_id, 'noindex' ), 'The directive should be read back.' );
		$this->assertSame( array( 'noindex' => $expected ), Robots\get_post_robots_settings( $post_id ), 'The post should report every directive it can set.' );
	}

	/**
	 * Data provider for test_directive_round_trips.
	 *
	 * @return array[] Test data.
	 */
	public function data_directive_round_trips() {
		return array(
			'set'       => array( true, true, true ),
			'overidden' => array( false, true, false ),
			'followed'  => array( null, false, null ),
		);
	}

	/**
	 * Test a directive a post can not set is not stored.
	 *
	 * @dataProvider data_unknown_directive_not_stored
	 *
	 * @param mixed $directive The directive.
	 */
	public function test_unknown_directive_not_stored( $directive ) {
		$post_id = self::factory()->post->create();

		$this->assertFalse( Robots\set_post_robots_setting( $post_id, $directive, true ), 'The directive should be refused.' );
		$this->assertNull( Robots\get_post_robots_setting( $post_id, $directive ), 'The directive should follow what the post is given.' );
		$this->assertSame( '', Robots\get_directive_meta_key( $directive ), 'The directive should have no meta key.' );
	}

	/**
	 * Data provider for test_unknown_directive_not_stored.
	 *
	 * @return array[] Test data.
	 */
	public function data_unknown_directive_not_stored() {
		return array(
			'a directive the plugin does not store' => array( 'nofollow' ),
			'a meta key'                            => array( self::NOINDEX_META_KEY ),
			'an empty string'                       => array( '' ),
			'not a string'                          => array( 0 ),
		);
	}

	/**
	 * Test other post meta is stored as it is.
	 *
	 * The default is prevented from being stored by a filter given every post
	 * meta, so it has to leave meta of its own alone.
	 *
	 * @dataProvider data_other_post_meta_stored
	 *
	 * @param string $meta_key The meta key.
	 * @param mixed  $value    The meta value.
	 */
	public function test_other_post_meta_stored( $meta_key, $value ) {
		$post_id = self::factory()->post->create();

		update_post_meta( $post_id, $meta_key, $value );

		$this->assertSame( $value, get_post_meta( $post_id, $meta_key, true ) );
	}

	/**
	 * Data provider for test_other_post_meta_stored.
	 *
	 * @return array[] Test data.
	 */
	public function data_other_post_meta_stored() {
		return array(
			'another plugin\'s meta'        => array( 'vbs_robots_other', 'noindex' ),
			'a key the directive prefixes'  => array( self::NOINDEX_META_KEY . '_extra', 'index' ),
			'a key prefixing the directive' => array( '_very_basic_seo_robots', 'noindex' ),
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
	 * Test the post type archive robots setting.
	 *
	 * The setting is a list of post types rather than a boolean, so it is
	 * tested apart from the archives WordPress has no post type for.
	 *
	 * @dataProvider data_post_type_archive_robots
	 *
	 * @param string   $path             Path to request.
	 * @param string[] $noindexed        Post types whose archive is hidden.
	 * @param bool     $expected_noindex Whether the request should be noindexed.
	 */
	public function test_post_type_archive_robots( $path, $noindexed, $expected_noindex ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_type_archives' => $noindexed ) );
		$this->go_to( home_url( $path ) );

		$directives = $this->get_rendered_robots_directives();

		if ( $expected_noindex ) {
			$this->assertTrue( is_post_type_archive(), 'The request should be a post type archive.' );
			$this->assertContains( 'noindex', $directives, 'The request should be noindexed.' );
			$this->assertContains( 'follow', $directives, 'Links should be followed.' );
		} else {
			$this->assertNotContains( 'noindex', $directives, 'The request should be indexed.' );
		}
	}

	/**
	 * Data provider for test_post_type_archive_robots.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_type_archive_robots() {
		return array(
			// Off by default.
			'archive, no post type listed'          => array( '/vbs-robots-archives/', array(), false ),

			// Listed.
			'archive, listed'                       => array( '/vbs-robots-archives/', array( 'vbs_robots_archive' ), true ),
			'archive, listed with another'          => array( '/vbs-robots-archives/', array( 'vbs_robots_other', 'vbs_robots_archive' ), true ),

			// The setting names one archive, not every archive.
			'archive, another post type listed'     => array( '/vbs-robots-archives/', array( 'vbs_robots_other' ), false ),
			'other archive, this one listed'        => array( '/vbs-robots-others/', array( 'vbs_robots_archive' ), false ),
			'date archive, post type listed'        => array( '/2025/06/', array( 'vbs_robots_archive' ), false ),
			'home, post type listed'                => array( '/', array( 'vbs_robots_archive' ), false ),

			// The archive is hidden, the posts in it are not.
			'post of the post type, archive hidden' => array( '/vbs_robots_archive/robots-archive-item/', array( 'vbs_robots_archive' ), false ),
		);
	}

	/**
	 * Test the paged archives setting.
	 *
	 * @dataProvider data_paged_archive_robots
	 *
	 * @param string $path             Path to request.
	 * @param bool   $expected_noindex Whether the request should be noindexed.
	 */
	public function test_paged_archive_robots( $path, $expected_noindex ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_paged_archives' => true ) );
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$directives = $this->get_rendered_robots_directives();

		if ( $expected_noindex ) {
			$this->assertContains( 'noindex', $directives, 'The request should be noindexed.' );
			$this->assertContains( 'follow', $directives, 'Links should be followed.' );
		} else {
			$this->assertNotContains( 'noindex', $directives, 'The request should be indexed.' );
		}
	}

	/**
	 * Data provider for test_paged_archive_robots.
	 *
	 * @return array[] Test data.
	 */
	public function data_paged_archive_robots() {
		return array(
			// The first page of an archive is offered as it was.
			'date archive'                => array( '/2025/06/', false ),
			'author archive'              => array( '/author/robots-author/', false ),
			'category archive'            => array( '/category/uncategorized/', false ),
			'post format archive'         => array( '/type/aside/', false ),
			'home'                        => array( '/', false ),

			// Every archive is hidden past its first page.
			'date archive, page 2'        => array( '/2025/06/page/2/', true ),
			'year archive, page 2'        => array( '/2025/page/2/', true ),
			'author archive, page 2'      => array( '/author/robots-author/page/2/', true ),
			'category archive, page 2'    => array( '/category/uncategorized/page/2/', true ),
			'post format archive, page 2' => array( '/type/aside/page/2/', true ),
			'home, page 2'                => array( '/page/2/', true ),

			// Singular requests are pages of a post, not of an archive.
			'a post'                      => array( '/2025/06/15/robots-post-default/', false ),
			'a page'                      => array( '/?page_id=%%page_default%%', false ),
		);
	}

	/**
	 * Test the paged archives setting is off by default.
	 *
	 * @dataProvider data_paged_archives_indexed_without_the_setting
	 *
	 * @param string $path Path to request.
	 */
	public function test_paged_archives_indexed_without_the_setting( $path ) {
		$this->go_to( home_url( $path ) );

		$this->assertNotContains( 'noindex', $this->get_rendered_robots_directives() );
	}

	/**
	 * Data provider for test_paged_archives_indexed_without_the_setting.
	 *
	 * @return array[] Test data.
	 */
	public function data_paged_archives_indexed_without_the_setting() {
		return array(
			'date archive, page 2'     => array( '/2025/06/page/2/' ),
			'category archive, page 2' => array( '/category/uncategorized/page/2/' ),
			'home, page 2'             => array( '/page/2/' ),
		);
	}

	/**
	 * Test a split post is not hidden by the paged archives setting.
	 *
	 * The pages of a post are the post's, and the setting is for archives.
	 */
	public function test_split_post_not_noindexed() {
		$this->set_option( 'very_basic_seo', array( 'noindex_paged_archives' => true ) );

		$post_id = self::factory()->post->create(
			array(
				'post_name'    => 'robots-split-post',
				'post_content' => "Page one.\n<!--nextpage-->\nPage two.",
				'post_date'    => '2025-06-15 12:00:00',
			)
		);

		$this->go_to( get_permalink( $post_id ) . '2/' );

		$this->assertTrue( is_singular(), 'The request should be singular.' );
		$this->assertSame( 2, (int) $GLOBALS['page'], 'The request should be the second page of the post.' );
		$this->assertNotContains( 'noindex', $this->get_rendered_robots_directives() );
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
			'post, index'           => array( '/2025/06/15/robots-post-index/' ),
			'post, noindex'         => array( '/2025/06/15/robots-post-noindex/' ),
			'page, index'           => array( '/robots-page-index/' ),
			'the front page'        => array( '/' ),
			'a date archive'        => array( '/2025/06/15/' ),
			'an author archive'     => array( '/author/robots-author/' ),
			'a post format archive' => array( '/type/aside/' ),
		);
	}

	/**
	 * Test the site is only discouraged while the setting says so.
	 *
	 * @dataProvider data_does_site_discourage_search_indexing
	 *
	 * @param mixed $blog_public The blog_public option.
	 * @param bool  $expected    Whether the site should be discouraged.
	 */
	public function test_does_site_discourage_search_indexing( $blog_public, $expected ) {
		$this->set_option( 'blog_public', $blog_public );

		$this->assertSame( $expected, Robots\does_site_discourage_search_indexing() );
	}

	/**
	 * Data provider for test_does_site_discourage_search_indexing.
	 *
	 * @return array[] Test data.
	 */
	public function data_does_site_discourage_search_indexing() {
		return array(
			'discouraged' => array( '0', true ),
			'public'      => array( '1', false ),
		);
	}

	/**
	 * Test a discouraged site reports every post as noindexed.
	 *
	 * The setting overrides the post's own setting and its post type's, so the
	 * state the plugin reports, eg to the block editor, is the state the post
	 * is rendered in.
	 *
	 * @dataProvider data_discouraged_site_noindexes_every_post
	 *
	 * @param string $name Name of the post fixture.
	 */
	public function test_discouraged_site_noindexes_every_post( $name ) {
		$this->set_option( 'blog_public', '0' );

		$post = get_post( self::$ids[ $name ] );

		$this->assertTrue( Robots\is_post_noindexed( $post ), 'The post should be noindexed.' );
		$this->assertStringContainsString( 'noindex', Robots\get_rendered_robots( $post ), 'The rendered directives should hold noindex.' );
	}

	/**
	 * Data provider for test_discouraged_site_noindexes_every_post.
	 *
	 * @return array[] Test data.
	 */
	public function data_discouraged_site_noindexes_every_post() {
		return array(
			'post, default' => array( 'post_default' ),
			'post, index'   => array( 'post_index' ),
			'post, noindex' => array( 'post_noindex' ),
			'page, index'   => array( 'page_index' ),
		);
	}

	/**
	 * Test a discouraged site reports the current request as noindexed.
	 */
	public function test_discouraged_site_noindexes_the_request() {
		$this->set_option( 'blog_public', '0' );
		$this->go_to( home_url( '/2025/06/15/robots-post-index/' ) );

		$this->assertTrue( Robots\is_noindexed() );
	}

	/**
	 * Test a discouraged site keeps the settings it is given.
	 *
	 * The settings stay editable while the site is discouraged, so turning the
	 * setting off gives back the indexing the posts were set to.
	 */
	public function test_discouraged_site_keeps_the_settings() {
		$this->set_option( 'blog_public', '0' );

		$post = get_post( self::$ids['post_index'] );

		$this->assertSame( 'index', get_post_meta( $post->ID, self::NOINDEX_META_KEY, true ), 'The setting should be stored as it was.' );
		$this->assertFalse( Robots\get_post_robots_setting( $post, 'noindex' ), 'The post should still be set to index.' );

		$this->set_option( 'blog_public', '1' );

		$this->assertFalse( Robots\is_post_noindexed( $post ), 'The post should be indexed once the site is public again.' );
	}

	/**
	 * Test Core's noindex of search results is retained.
	 */
	public function test_search_results_noindexed() {
		$this->go_to( home_url( '/?s=robots' ) );

		$this->assertContains( 'noindex', $this->get_rendered_robots_directives() );
	}
}
