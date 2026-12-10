<?php
/**
 * Test the Open Graph and card tags.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\SocialProfiles;

/**
 * Test the Open Graph and card tags.
 *
 * The plugin renders the tags the social networks read when a page is shared,
 * from the data it already renders the page with: the document title, the
 * meta description, the canonical URL and the post's featured image. A post
 * can override the title, the description and the image, for both the Open
 * Graph tags and the card, and can choose the card it is shared as.
 *
 * Both sets of tags are off by default. A network reading a card falls back
 * to the Open Graph tags, so a card only carries the title, description and
 * image when the post overrides them, or when the Open Graph tags are off and
 * there is nothing to fall back to.
 */
class Test_Social extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Meta keys storing a post's sharing settings, keyed by setting.
	 *
	 * Written out rather than read from `Social\POST_SETTINGS`: the tests
	 * store the meta the plugin reads, so the keys are part of what they
	 * check. test_meta_keys asserts the plugin stores them under these keys.
	 *
	 * @var string[]
	 */
	const META_KEYS = array(
		'og_title'            => '_very_basic_seo_og_title',
		'og_description'      => '_very_basic_seo_og_description',
		'og_image'            => '_very_basic_seo_og_image',
		'twitter_card'        => '_very_basic_seo_twitter_card',
		'twitter_title'       => '_very_basic_seo_twitter_title',
		'twitter_description' => '_very_basic_seo_twitter_description',
		'twitter_image'       => '_very_basic_seo_twitter_image',
	);

	/**
	 * Create shared fixtures.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		$date = '2025-06-15 12:00:00';

		self::$ids['category'] = $factory->category->create(
			array(
				'name' => 'A Category',
				'slug' => 'ts-category',
			)
		);

		self::$ids['post'] = $factory->post->create(
			array(
				'post_title'    => 'A post title',
				'post_name'     => 'ts-post',
				'post_excerpt'  => 'The excerpt of the post.',
				'post_date'     => $date,
				'post_modified' => $date,
				'post_category' => array( self::$ids['category'] ),
			)
		);

		self::$ids['author'] = $factory->user->create( array( 'role' => 'author' ) );

		self::$ids['authored_post'] = $factory->post->create(
			array(
				'post_title'  => 'A post by an author',
				'post_name'   => 'ts-authored-post',
				'post_date'   => $date,
				'post_author' => self::$ids['author'],
			)
		);

		self::$ids['protected_post'] = $factory->post->create(
			array(
				'post_title'    => 'A protected post',
				'post_name'     => 'ts-protected-post',
				'post_password' => 'secret',
				'post_date'     => $date,
			)
		);

		self::$ids['page'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'A page',
				'post_name'    => 'ts-page',
				'post_excerpt' => 'The excerpt of the page.',
			)
		);

		self::$ids['static_front'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'A front page',
				'post_name'  => 'ts-static-front',
			)
		);

		self::$ids['blog'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'A posts page',
				'post_name'  => 'ts-blog',
			)
		);

		self::$ids['image']    = self::create_image( $factory, 'post-image.jpg', 'The post image.' );
		self::$ids['cropped']  = self::create_image( $factory, 'cropped.jpg', 'The cropped image.', true );
		self::$ids['featured'] = self::create_image( $factory, 'featured.jpg', 'The featured image.' );
		self::$ids['default']  = self::create_image( $factory, 'default.jpg', 'The default image.' );
		self::$ids['type']     = self::create_image( $factory, 'post-type.jpg', 'The post type image.' );
		self::$ids['archive']  = self::create_image( $factory, 'archive.jpg', 'The archive image.' );

		self::$ids['archived_post'] = $factory->post->create(
			array(
				'post_type'  => 'vbs_social_archive',
				'post_title' => 'An archived post',
				'post_name'  => 'ts-archived-post',
				'post_date'  => $date,
			)
		);
		self::$ids['icon']          = self::create_image( $factory, 'icon.jpg', 'The site icon.' );
	}

	/**
	 * Create an image the tests can share.
	 *
	 * The attachment is given the metadata `wp_get_attachment_image_src()`
	 * reads, so the image has a size without a file being written.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 * @param string               $file    File name of the image.
	 * @param string               $alt     Alternative text of the image.
	 * @param bool                 $shared  Optional. Whether the image has been
	 *                                      made at the share size. Default false.
	 * @return int The attachment ID.
	 */
	public static function create_image( $factory, $file, $alt, $shared = false ) {
		$id = $factory->attachment->create_object(
			$file,
			0,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => $file,
			)
		);

		$metadata = array(
			'file'   => $file,
			'width'  => 2400,
			'height' => 1260,
		);

		if ( $shared ) {
			$metadata['sizes'] = array(
				Social\IMAGE_SIZE => array(
					'file'      => 'cropped-1200x630.jpg',
					'width'     => Social\IMAGE_WIDTH,
					'height'    => Social\IMAGE_HEIGHT,
					'mime-type' => 'image/jpeg',
				),
			);
		}

		wp_update_attachment_metadata( $id, $metadata );

		update_post_meta( $id, '_wp_attachment_image_alt', $alt );

		return $id;
	}

	/**
	 * Register post types used by the test class.
	 *
	 * The sharing meta is registered on init, and the test suite unregisters
	 * every meta key as each test sets up.
	 */
	public function register_post_types() {
		// A post type with an archive of its own, for the archive share image.
		register_post_type(
			'vbs_social_archive',
			array(
				'public'      => true,
				'has_archive' => 'vbs-social-archives',
				'labels'      => array(
					'name'          => 'Archive items',
					'singular_name' => 'Archive item',
				),
			)
		);

		Social\register_social_meta();
		SocialProfiles\register_user_meta();
	}

	/**
	 * Set up each test.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_option( 'blogdescription', 'The site tagline.' );
	}

	/**
	 * Set the plugin's settings for the current test.
	 *
	 * The tags are off by default, so a test rendering them turns them on.
	 *
	 * @param array $settings Settings, keyed by setting name.
	 */
	public function set_settings( $settings ) {
		$this->set_option( 'very_basic_seo', $settings );
	}

	/**
	 * Request a path and return the sharing tags rendered in its head.
	 *
	 * @param string $path Path to request, may contain fixture ID placeholders.
	 * @return string[] The content of each tag, keyed by property or name.
	 *                  A tag rendered more than once is not expected, so each
	 *                  value is the first one rendered.
	 */
	public function get_social_tags( $path ) {
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$tags = array();

		foreach ( $this->get_rendered_meta_tags() as $name => $contents ) {
			if ( 0 === strpos( $name, 'og:' ) || 0 === strpos( $name, 'twitter:' ) || 0 === strpos( $name, 'article:' ) || 0 === strpos( $name, 'fediverse:' ) ) {
				$tags[ $name ] = $contents[0];
			}
		}

		return $tags;
	}

	/**
	 * Get the URL an image is shared as.
	 *
	 * The share size, which WordPress serves at the size the image was
	 * uploaded when the image has not been made at the share size.
	 *
	 * @param string $name Fixture name of the image.
	 * @return string The URL.
	 */
	public function get_image_url( $name ) {
		return wp_get_attachment_image_src( self::$ids[ $name ], Social\IMAGE_SIZE )[0];
	}

	/**
	 * Test that nothing is rendered until the tags are turned on.
	 */
	public function test_tags_are_off_by_default() {
		$this->assertSame( array(), $this->get_social_tags( '/2025/06/15/ts-post/' ) );
	}

	/**
	 * Test the Open Graph tags of a post.
	 */
	public function test_open_graph_tags_of_a_post() {
		$this->set_settings( array( 'opengraph' => true ) );

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertSame(
			array(
				'og:locale'              => 'en_US',
				'og:type'                => 'article',
				'og:title'               => 'A post title - ' . get_bloginfo( 'name' ),
				'og:description'         => 'The excerpt of the post.',
				'og:url'                 => get_permalink( self::$ids['post'] ),
				'og:site_name'           => get_bloginfo( 'name' ),
				'article:published_time' => get_post_time( DATE_W3C, true, self::$ids['post'] ),
				'article:modified_time'  => get_post_modified_time( DATE_W3C, true, self::$ids['post'] ),
			),
			$tags
		);
	}

	/**
	 * Test the type and URL of the requests that are shared.
	 *
	 * @dataProvider data_open_graph_type_and_url
	 *
	 * @param string $path     Path to request, may contain fixture ID placeholders.
	 * @param string $type     Expected `og:type`.
	 * @param string $url      Expected `og:url`, a path of the site.
	 * @param array  $context  Request context, see set_context().
	 */
	public function test_open_graph_type_and_url( $path, $type, $url, $context = array() ) {
		$this->set_settings( array( 'opengraph' => true ) );
		$this->set_context( $context );

		$tags = $this->get_social_tags( $path );

		$this->assertSame( $type, $tags['og:type'], 'The type of the request.' );
		$this->assertSame( home_url( $url ), $tags['og:url'], 'The URL of the request.' );
	}

	/**
	 * Data provider for test_open_graph_type_and_url.
	 *
	 * @return array[] Test data.
	 */
	public function data_open_graph_type_and_url() {
		return array(
			'post'         => array( '/2025/06/15/ts-post/', 'article', '/2025/06/15/ts-post/' ),
			'page'         => array( '/ts-page/', 'article', '/ts-page/' ),
			'category'     => array( '/category/ts-category/', 'website', '/category/ts-category/' ),
			'date archive' => array( '/2025/06/', 'website', '/2025/06/' ),
			'home'         => array( '/', 'website', '/' ),

			// The front page is a website, whichever page displays it.
			'static front' => array( '/ts-static-front/', 'website', '/', array( 'static' => true ) ),
			'posts page'   => array( '/ts-blog/', 'article', '/ts-blog/', array( 'static' => true ) ),
		);
	}

	/**
	 * Test the requests the tags are not rendered for.
	 *
	 * @dataProvider data_requests_without_tags
	 *
	 * @param string $path Path to request, may contain fixture ID placeholders.
	 */
	public function test_requests_without_tags( $path ) {
		$this->set_settings(
			array(
				'opengraph'     => true,
				'twitter_cards' => true,
			)
		);

		$this->assertSame( array(), $this->get_social_tags( $path ) );
	}

	/**
	 * Data provider for test_requests_without_tags.
	 *
	 * @return array[] Test data.
	 */
	public function data_requests_without_tags() {
		return array(
			'search results' => array( '/?s=post' ),
			'a 404'          => array( '/ts-does-not-exist/' ),
			'a feed'         => array( '/feed/' ),
			'protected post' => array( '/2025/06/15/ts-protected-post/' ),
		);
	}

	/**
	 * Test the title and description of an archive.
	 *
	 * The archive's title and description are the ones the plugin renders the
	 * request with, so a template of the settings is shared as it is rendered.
	 */
	public function test_tags_of_an_archive() {
		$this->set_settings(
			array(
				'opengraph'             => true,
				'taxonomy_descriptions' => array( 'category' => 'Posts in %%term_title%%.' ),
			)
		);

		// The term's own description is used before the taxonomy's template.
		wp_update_term( self::$ids['category'], 'category', array( 'description' => '' ) );

		$tags = $this->get_social_tags( '/category/ts-category/' );

		$this->assertSame( 'A Category - ' . get_bloginfo( 'name' ), $tags['og:title'], 'The title of the archive.' );
		$this->assertSame( 'Posts in A Category.', $tags['og:description'], 'The description of the archive.' );
	}

	/**
	 * Test a post's own title and description.
	 *
	 * @dataProvider data_post_title_and_description
	 *
	 * @param array  $meta        The post's sharing meta, keyed by setting.
	 * @param string $title       Expected `og:title`, `{sitename}` for the site's title.
	 * @param string $description Expected `og:description`.
	 */
	public function test_post_title_and_description( $meta, $title, $description ) {
		$this->set_settings( array( 'opengraph' => true ) );

		foreach ( $meta as $setting => $value ) {
			update_post_meta( self::$ids['post'], self::META_KEYS[ $setting ], $value );
		}

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertSame( str_replace( '{sitename}', get_bloginfo( 'name' ), $title ), $tags['og:title'], 'The shared title.' );
		$this->assertSame( $description, $tags['og:description'], 'The shared description.' );
	}

	/**
	 * Data provider for test_post_title_and_description.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_title_and_description() {
		return array(
			'no settings of its own' => array(
				array(),
				'A post title - {sitename}',
				'The excerpt of the post.',
			),
			'a title of its own'     => array(
				array( 'og_title' => 'Shared: %%title%%' ),
				'Shared: A post title',
				'The excerpt of the post.',
			),
			'both of its own'        => array(
				array(
					'og_title'       => '%%title%% %%sep%% %%sitename%%',
					'og_description' => 'Shared: %%excerpt%%',
				),
				'A post title - {sitename}',
				'Shared: The excerpt of the post.',
			),

			// A template replaced by nothing is a post without one.
			'a template left empty'  => array(
				array( 'og_title' => '%%page%%' ),
				'A post title - {sitename}',
				'The excerpt of the post.',
			),

			// HTML is removed after the placeholders are replaced.
			'markup in a template'   => array(
				array( 'og_title' => '<em>%%title%%</em>' ),
				'A post title',
				'The excerpt of the post.',
			),
		);
	}

	/**
	 * Test the image a post is shared with.
	 *
	 * @dataProvider data_shared_image
	 *
	 * @param array       $meta     The post's sharing meta, keyed by setting.
	 * @param array       $settings The plugin's settings, keyed by setting name.
	 * @param bool        $featured Whether the post has a featured image.
	 * @param string|null $expected Fixture name of the expected image, null for no image.
	 * @param array       $options  Optional. Option values to set, keyed by option name.
	 */
	public function test_shared_image( $meta, $settings, $featured, $expected, $options = array() ) {
		foreach ( $options as $option => $value ) {
			$this->set_option( $option, $this->replace_id_placeholders( (string) $value ) );
		}

		foreach ( $settings as $setting => $value ) {
			$settings[ $setting ] = is_array( $value )
				? array_map( array( $this, 'replace_id_placeholders' ), $value )
				: $this->replace_id_placeholders( (string) $value );
		}

		$this->set_settings( array_merge( array( 'opengraph' => true ), $settings ) );

		foreach ( $meta as $setting => $value ) {
			update_post_meta( self::$ids['post'], self::META_KEYS[ $setting ], $this->replace_id_placeholders( (string) $value ) );
		}

		if ( $featured ) {
			set_post_thumbnail( self::$ids['post'], self::$ids['featured'] );
		}

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		if ( null === $expected ) {
			$this->assertArrayNotHasKey( 'og:image', $tags, 'The post should be shared without an image.' );
			return;
		}

		$this->assertSame( $this->get_image_url( $expected ), $tags['og:image'], 'The shared image.' );
	}

	/**
	 * Data provider for test_shared_image.
	 *
	 * @return array[] Test data.
	 */
	public function data_shared_image() {
		return array(
			'no image'                    => array( array(), array(), false, null ),
			'the featured image'          => array( array(), array(), true, 'featured' ),
			'an image of its own'         => array( array( 'og_image' => '{image}' ), array(), true, 'image' ),
			'the default image'           => array( array(), array( 'default_share_image' => '{default}' ), false, 'default' ),
			'before the default'          => array( array(), array( 'default_share_image' => '{default}' ), true, 'featured' ),
			'the site icon'               => array( array(), array(), false, 'icon', array( 'site_icon' => '{icon}' ) ),

			// The post type's default image.
			'the post type image'         => array( array(), array( 'post_type_share_images' => array( 'post' => '{type}' ) ), false, 'type' ),
			'after the featured image'    => array( array(), array( 'post_type_share_images' => array( 'post' => '{type}' ) ), true, 'featured' ),
			'after the post\'s own image' => array(
				array( 'og_image' => '{image}' ),
				array( 'post_type_share_images' => array( 'post' => '{type}' ) ),
				false,
				'image',
			),
			'before the default image'    => array(
				array(),
				array(
					'post_type_share_images' => array( 'post' => '{type}' ),
					'default_share_image'    => '{default}',
				),
				false,
				'type',
			),
			'before the site icon'        => array(
				array(),
				array( 'post_type_share_images' => array( 'post' => '{type}' ) ),
				false,
				'type',
				array( 'site_icon' => '{icon}' ),
			),
			'another post type\'s image'  => array( array(), array( 'post_type_share_images' => array( 'page' => '{type}' ) ), false, null ),
		);
	}

	/**
	 * Test the image a post type archive is shared with.
	 *
	 * The archive is a page of its own, so the posts listed on it are not
	 * looked at: the archive's own image, then the default image of the post
	 * type, then the default image of the settings, then the site icon.
	 *
	 * @dataProvider data_archive_shared_image
	 *
	 * @param array       $settings The plugin's settings, keyed by setting name.
	 * @param string|null $expected Fixture name of the expected image, null for no image.
	 * @param array       $options  Optional. Option values to set, keyed by option name.
	 */
	public function test_archive_shared_image( $settings, $expected, $options = array() ) {
		foreach ( $options as $option => $value ) {
			$this->set_option( $option, $this->replace_id_placeholders( (string) $value ) );
		}

		foreach ( $settings as $setting => $value ) {
			$settings[ $setting ] = is_array( $value )
				? array_map( array( $this, 'replace_id_placeholders' ), $value )
				: $this->replace_id_placeholders( (string) $value );
		}

		$this->set_settings( array_merge( array( 'opengraph' => true ), $settings ) );

		$tags = $this->get_social_tags( '/vbs-social-archives/' );

		if ( null === $expected ) {
			$this->assertArrayNotHasKey( 'og:image', $tags, 'The archive should be shared without an image.' );
			return;
		}

		$this->assertSame( $this->get_image_url( $expected ), $tags['og:image'], 'The shared image.' );
	}

	/**
	 * Data provider for test_archive_shared_image.
	 *
	 * @return array[] Test data.
	 */
	public function data_archive_shared_image() {
		$archive   = array( 'post_type_archive_share_images' => array( 'vbs_social_archive' => '{archive}' ) );
		$post_type = array( 'post_type_share_images' => array( 'vbs_social_archive' => '{type}' ) );
		$default   = array( 'default_share_image' => '{default}' );

		return array(
			'no image'                   => array( array(), null ),
			'the archive image'          => array( $archive, 'archive' ),
			'the post type image'        => array( $post_type, 'type' ),
			'before the post type image' => array( array_merge( $archive, $post_type ), 'archive' ),
			'the default image'          => array( $default, 'default' ),
			'before the default image'   => array( array_merge( $post_type, $default ), 'type' ),
			'the site icon'              => array( array(), 'icon', array( 'site_icon' => '{icon}' ) ),
			'before the site icon'       => array( $archive, 'archive', array( 'site_icon' => '{icon}' ) ),
		);
	}

	/**
	 * Test an archive's share image is not given to the posts it lists.
	 *
	 * The archive setting applies to the archive alone, so a post of the type
	 * falls through it to the post type's own default.
	 */
	public function test_archive_shared_image_not_given_to_a_post() {
		$this->set_settings(
			array(
				'opengraph'                      => true,
				'post_type_archive_share_images' => array( 'vbs_social_archive' => self::$ids['archive'] ),
				'post_type_share_images'         => array( 'vbs_social_archive' => self::$ids['type'] ),
			)
		);

		$tags = $this->get_social_tags( '/vbs_social_archive/ts-archived-post/' );

		$this->assertSame( $this->get_image_url( 'type' ), $tags['og:image'], 'The post should be shared with the post type\'s image.' );
	}

	/**
	 * Test the tags describing the shared image.
	 *
	 * The image is shared at the size the plugin registers, so the dimensions
	 * are the cropped size rather than the size it was uploaded.
	 */
	public function test_image_tags() {
		$this->set_settings( array( 'opengraph' => true ) );
		set_post_thumbnail( self::$ids['post'], self::$ids['cropped'] );

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertStringEndsWith( 'cropped-1200x630.jpg', $tags['og:image'], 'The image, at the share size.' );
		$this->assertSame( (string) Social\IMAGE_WIDTH, $tags['og:image:width'], 'The width of the image.' );
		$this->assertSame( (string) Social\IMAGE_HEIGHT, $tags['og:image:height'], 'The height of the image.' );
		$this->assertSame( 'image/jpeg', $tags['og:image:type'], 'The type of the image.' );
		$this->assertSame( 'The cropped image.', $tags['og:image:alt'], 'The alternative text of the image.' );
	}

	/**
	 * Test an image that has not been made at the share size.
	 *
	 * WordPress only makes the size for images uploaded after it is
	 * registered, so an image without it is shared as it was uploaded.
	 */
	public function test_image_without_the_share_size() {
		$this->set_settings( array( 'opengraph' => true ) );
		set_post_thumbnail( self::$ids['post'], self::$ids['featured'] );

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertStringEndsWith( 'featured.jpg', $tags['og:image'], 'The image, as it was uploaded.' );
		$this->assertSame( '2400', $tags['og:image:width'], 'The width of the image.' );
		$this->assertSame( '1260', $tags['og:image:height'], 'The height of the image.' );
	}

	/**
	 * Test the image size a page is shared at is registered.
	 */
	public function test_image_size_is_registered() {
		Social\register_image_size();

		$sizes = wp_get_additional_image_sizes();

		$this->assertArrayHasKey( Social\IMAGE_SIZE, $sizes, 'The size should be registered.' );
		$this->assertSame(
			array(
				'width'  => Social\IMAGE_WIDTH,
				'height' => Social\IMAGE_HEIGHT,
				'crop'   => true,
			),
			$sizes[ Social\IMAGE_SIZE ],
			'The size should be cropped to the shape the networks lay it out in.'
		);
	}

	/**
	 * Test the image size a page is shared at can be filtered.
	 *
	 * @dataProvider data_image_size_filter
	 *
	 * @param mixed  $filtered The size the filter returns.
	 * @param string $expected The size used.
	 */
	public function test_image_size_filter( $filtered, $expected ) {
		add_filter(
			'very_basic_seo_share_image_size',
			static function () use ( $filtered ) {
				return $filtered;
			}
		);

		$this->assertSame( str_replace( '{size}', Social\IMAGE_SIZE, $expected ), Social\get_image_size() );
	}

	/**
	 * Data provider for test_image_size_filter.
	 *
	 * @return array[] Test data.
	 */
	public function data_image_size_filter() {
		return array(
			'another size'  => array( 'large', 'large' ),
			'an empty size' => array( '', '{size}' ),
			'not a size'    => array( array( 1200, 630 ), '{size}' ),
		);
	}

	/**
	 * Test the card tags rendered alongside the Open Graph tags.
	 *
	 * A card falls back to the Open Graph tags, so only the card type and the
	 * values the post overrides are rendered.
	 */
	public function test_card_tags_beside_open_graph_tags() {
		$this->set_settings(
			array(
				'opengraph'     => true,
				'twitter_cards' => true,
			)
		);

		update_post_meta( self::$ids['post'], self::META_KEYS['twitter_title'], 'On a card: %%title%%' );

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertSame( 'summary', $tags['twitter:card'], 'The card type.' );
		$this->assertSame( 'On a card: A post title', $tags['twitter:title'], 'The title the post overrides.' );
		$this->assertArrayNotHasKey( 'twitter:description', $tags, 'The description should fall back to the Open Graph tags.' );
		$this->assertArrayNotHasKey( 'twitter:image', $tags, 'The image should fall back to the Open Graph tags.' );
	}

	/**
	 * Test the card tags rendered without the Open Graph tags.
	 *
	 * There is nothing to fall back to, so the card carries the page itself.
	 */
	public function test_card_tags_without_open_graph_tags() {
		$this->set_settings( array( 'twitter_cards' => true ) );
		set_post_thumbnail( self::$ids['post'], self::$ids['featured'] );

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertSame(
			array(
				'twitter:card'        => 'summary',
				'twitter:title'       => 'A post title - ' . get_bloginfo( 'name' ),
				'twitter:description' => 'The excerpt of the post.',
				'twitter:image'       => $this->get_image_url( 'featured' ),
				'twitter:image:alt'   => 'The featured image.',
			),
			$tags,
			'The card carries the page itself.'
		);
	}

	/**
	 * Test the card a post is shared as.
	 *
	 * @dataProvider data_card_type
	 *
	 * @param string $setting  The card type setting.
	 * @param string $meta     The post's card type.
	 * @param string $expected The expected `twitter:card`.
	 */
	public function test_card_type( $setting, $meta, $expected ) {
		$this->set_settings(
			array(
				'opengraph'         => true,
				'twitter_cards'     => true,
				'twitter_card_type' => $setting,
			)
		);

		update_post_meta( self::$ids['post'], self::META_KEYS['twitter_card'], $meta );

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertSame( $expected, $tags['twitter:card'] );
	}

	/**
	 * Data provider for test_card_type.
	 *
	 * @return array[] Test data.
	 */
	public function data_card_type() {
		return array(
			'the setting'            => array( 'summary_large_image', '', 'summary_large_image' ),
			'the post\'s own card'   => array( 'summary', 'summary_large_image', 'summary_large_image' ),
			'a card that is not one' => array( 'summary_large_image', 'banner', 'summary_large_image' ),
		);
	}

	/**
	 * Test the meta keys a post's sharing settings are stored under.
	 */
	public function test_meta_keys() {
		$this->assertSameSetsWithIndex(
			self::META_KEYS,
			wp_list_pluck( Social\POST_SETTINGS, 'meta_key_name' )
		);
	}

	/**
	 * Test that a setting the post already has is not stored.
	 *
	 * @dataProvider data_default_is_not_stored
	 *
	 * @param string $setting Setting name.
	 * @param mixed  $value   The value written.
	 */
	public function test_default_is_not_stored( $setting, $value ) {
		$post_id = self::$ids['post'];

		update_post_meta( $post_id, self::META_KEYS[ $setting ], $value );

		$this->assertFalse( metadata_exists( 'post', $post_id, self::META_KEYS[ $setting ] ) );
	}

	/**
	 * Data provider for test_default_is_not_stored.
	 *
	 * @return array[] Test data.
	 */
	public function data_default_is_not_stored() {
		return array(
			'an empty title'         => array( 'og_title', '' ),
			'an empty description'   => array( 'og_description', '' ),
			'no image'               => array( 'og_image', 0 ),
			'an image of nothing'    => array( 'og_image', '0' ),
			'no card'                => array( 'twitter_card', '' ),
			'a card that is not one' => array( 'twitter_card', 'banner' ),
		);
	}

	/**
	 * Test the values a post's sharing settings are stored as.
	 *
	 * @dataProvider data_stored_values
	 *
	 * @param string $setting  Setting name.
	 * @param mixed  $value    The value written.
	 * @param mixed  $expected The value stored.
	 */
	public function test_stored_values( $setting, $value, $expected ) {
		$post_id = self::$ids['post'];

		update_post_meta( $post_id, self::META_KEYS[ $setting ], $this->replace_id_placeholders( (string) $value ) );

		if ( 'image' === Social\POST_SETTINGS[ $setting ]['type'] ) {
			$expected = (int) $this->replace_id_placeholders( (string) $expected );
		}

		$this->assertSame( $expected, Social\get_post_setting( $post_id, $setting ) );
	}

	/**
	 * Data provider for test_stored_values.
	 *
	 * @return array[] Test data.
	 */
	public function data_stored_values() {
		return array(
			'a template'           => array( 'og_title', '%%title%% %%sep%% %%sitename%%', '%%title%% %%sep%% %%sitename%%' ),
			'markup in a template' => array( 'og_title', '<em>%%title%%</em>', '%%title%%' ),
			'an image'             => array( 'og_image', '{image}', '{image}' ),
			'a card'               => array( 'twitter_card', 'summary_large_image', 'summary_large_image' ),
		);
	}

	/**
	 * Test the filter of the Open Graph tags.
	 */
	public function test_open_graph_tags_filter() {
		$this->set_settings( array( 'opengraph' => true ) );

		add_filter(
			'very_basic_seo_open_graph_tags',
			static function ( $tags ) {
				unset( $tags['og:description'] );
				$tags['og:audio'] = 'https://example.org/audio.mp3';

				return $tags;
			}
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertArrayNotHasKey( 'og:description', $tags, 'A tag the filter removes is not rendered.' );
		$this->assertSame( 'https://example.org/audio.mp3', $tags['og:audio'], 'A tag the filter adds is rendered.' );
	}

	/**
	 * Test the filter of the card tags.
	 *
	 * The filter runs on requests the plugin renders no tags for, so a site
	 * can render a card where the plugin does not.
	 */
	public function test_card_tags_filter() {
		add_filter(
			'very_basic_seo_card_tags',
			static function ( $tags ) {
				$tags['twitter:site'] = '@example';

				return $tags;
			}
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertSame( array( 'twitter:site' => '@example' ), $tags );
	}

	/**
	 * Test the Facebook page is named as the publisher of a post.
	 *
	 * @dataProvider data_article_publisher
	 *
	 * @param string      $path     Path to request.
	 * @param array       $profiles The social profiles setting.
	 * @param string|null $expected The expected `article:publisher`, null for no tag.
	 */
	public function test_article_publisher( $path, $profiles, $expected ) {
		$this->set_settings(
			array(
				'opengraph'       => true,
				'social_profiles' => $profiles,
			)
		);

		$tags = $this->get_social_tags( $path );

		if ( null === $expected ) {
			$this->assertArrayNotHasKey( 'article:publisher', $tags );
			return;
		}

		$this->assertSame( $expected, $tags['article:publisher'] );
	}

	/**
	 * Data provider for test_article_publisher.
	 *
	 * @return array[] Test data.
	 */
	public function data_article_publisher() {
		$facebook = array( 'facebook' => 'https://www.facebook.com/example' );

		return array(
			'a post'             => array( '/2025/06/15/ts-post/', $facebook, 'https://www.facebook.com/example' ),
			'no Facebook page'   => array( '/2025/06/15/ts-post/', array( 'x' => 'https://x.com/example' ), null ),
			'no profiles at all' => array( '/2025/06/15/ts-post/', array(), null ),

			// An archive is a website rather than an article.
			'a category archive' => array( '/category/ts-category/', $facebook, null ),
			'the front page'     => array( '/', $facebook, null ),
		);
	}

	/**
	 * Test the site's X account is named on a card.
	 *
	 * @dataProvider data_card_site
	 *
	 * @param string      $url      The X profile URL of the settings.
	 * @param string|null $expected The expected `twitter:site`, null for no tag.
	 */
	public function test_card_site( $url, $expected ) {
		$this->set_settings(
			array(
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => $url ),
			)
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		if ( null === $expected ) {
			$this->assertArrayNotHasKey( 'twitter:site', $tags );
			return;
		}

		$this->assertSame( $expected, $tags['twitter:site'] );
	}

	/**
	 * Data provider for test_card_site.
	 *
	 * @return array[] Test data.
	 */
	public function data_card_site() {
		return array(
			'an X profile'        => array( 'https://x.com/example', '@example' ),
			'a Twitter profile'   => array( 'https://twitter.com/example', '@example' ),
			'a handle in the URL' => array( 'https://x.com/@example', '@example' ),
			'a trailing slash'    => array( 'https://x.com/example/', '@example' ),
			'the site itself'     => array( 'https://x.com/', null ),
			'not a handle'        => array( 'https://x.com/i/communities/123', null ),
			'no profile'          => array( '', null ),
		);
	}

	/**
	 * Test the profiles are linked from the front page.
	 */
	public function test_profile_links() {
		$this->set_settings(
			array(
				'social_profiles' => array(
					'facebook'  => 'https://www.facebook.com/example',
					'x'         => 'https://x.com/example',
					'mastodon'  => 'https://mastodon.example/@example',

					// A profile the settings have no URL for is not linked.
					'instagram' => '',
				),
			)
		);

		$this->go_to( home_url( '/' ) );

		$this->assertSame(
			array(
				'https://www.facebook.com/example',
				'https://x.com/example',
				'https://mastodon.example/@example',
			),
			$this->get_rendered_links()['me']
		);
	}

	/**
	 * Test the profiles are linked from the front page alone.
	 *
	 * @dataProvider data_profile_links_elsewhere
	 *
	 * @param string $path Path to request.
	 */
	public function test_profile_links_elsewhere( $path ) {
		$this->set_settings(
			array( 'social_profiles' => array( 'x' => 'https://x.com/example' ) )
		);

		$this->go_to( home_url( $path ) );

		$this->assertArrayNotHasKey( 'me', $this->get_rendered_links() );
	}

	/**
	 * Data provider for test_profile_links_elsewhere.
	 *
	 * @return array[] Test data.
	 */
	public function data_profile_links_elsewhere() {
		return array(
			'a post'                      => array( '/2025/06/15/ts-post/' ),
			'a category archive'          => array( '/category/ts-category/' ),
			'the second page of the home' => array( '/page/2/' ),
		);
	}

	/**
	 * Test the profiles are linked without the sharing tags.
	 *
	 * The links say who the site is rather than how a page is shared, so they
	 * follow the profiles rather than the tags.
	 */
	public function test_profile_links_without_tags() {
		$this->set_settings(
			array( 'social_profiles' => array( 'x' => 'https://x.com/example' ) )
		);

		$this->go_to( home_url( '/' ) );

		$this->assertSame( array( 'https://x.com/example' ), $this->get_rendered_links()['me'] );
	}

	/**
	 * Test a profile URL that can not be rendered is left out.
	 */
	public function test_profile_links_are_escaped() {
		$this->set_settings(
			array(
				'social_profiles' => array(
					'facebook' => 'javascript:alert(1)',
					'x'        => '  https://x.com/example  ',
				),
			)
		);

		$this->go_to( home_url( '/' ) );

		$this->assertSame( array( 'https://x.com/example' ), $this->get_rendered_links()['me'] );
	}

	/**
	 * Test the Mastodon account is credited as the author of a post.
	 *
	 * @dataProvider data_fediverse_creator
	 *
	 * @param string      $url      The Mastodon profile URL of the settings.
	 * @param string|null $expected The expected `fediverse:creator`, null for no tag.
	 */
	public function test_fediverse_creator( $url, $expected ) {
		$this->set_settings(
			array( 'social_profiles' => array( 'mastodon' => $url ) )
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		if ( null === $expected ) {
			$this->assertArrayNotHasKey( 'fediverse:creator', $tags );
			return;
		}

		$this->assertSame( $expected, $tags['fediverse:creator'] );
	}

	/**
	 * Data provider for test_fediverse_creator.
	 *
	 * @return array[] Test data.
	 */
	public function data_fediverse_creator() {
		return array(
			'a profile'              => array( 'https://mastodon.example/@example', '@example@mastodon.example' ),
			'a trailing slash'       => array( 'https://mastodon.example/@example/', '@example@mastodon.example' ),
			'without the at'         => array( 'https://mastodon.example/example', '@example@mastodon.example' ),
			'an actor URL'           => array( 'https://mastodon.example/users/example', '@example@mastodon.example' ),
			'a subdomain'            => array( 'https://social.example.org/@example', '@example@social.example.org' ),
			'the instance alone'     => array( 'https://mastodon.example/', null ),
			'a post, not an account' => array( 'https://mastodon.example/@example/123456', null ),
			'not an account'         => array( 'https://mastodon.example/about/more', null ),
			'no profile'             => array( '', null ),
		);
	}

	/**
	 * Test the author tags follow the profiles rather than the sharing tags.
	 *
	 * A site rendering the Open Graph tags from its theme is credited all the
	 * same, so the tag is rendered with both sets of tags turned off.
	 */
	public function test_fediverse_creator_without_tags() {
		$this->set_settings(
			array( 'social_profiles' => array( 'mastodon' => 'https://mastodon.example/@example' ) )
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertSame( array( 'fediverse:creator' => '@example@mastodon.example' ), $tags );
	}

	/**
	 * Test the requests the author is named on.
	 *
	 * The tag names the author of a page, so it is rendered for the requests
	 * that render a post.
	 *
	 * @dataProvider data_fediverse_creator_requests
	 *
	 * @param string $path     Path to request.
	 * @param bool   $expected Whether the author is named.
	 * @param array  $context  Request context, see set_context().
	 */
	public function test_fediverse_creator_requests( $path, $expected, $context = array() ) {
		$this->set_settings(
			array( 'social_profiles' => array( 'mastodon' => 'https://mastodon.example/@example' ) )
		);
		$this->set_context( $context );

		$tags = $this->get_social_tags( $path );

		$this->assertSame( $expected, array_key_exists( 'fediverse:creator', $tags ) );
	}

	/**
	 * Data provider for test_fediverse_creator_requests.
	 *
	 * @return array[] Test data.
	 */
	public function data_fediverse_creator_requests() {
		return array(
			'a post'             => array( '/2025/06/15/ts-post/', true ),
			'a page'             => array( '/ts-page/', true ),
			'the posts page'     => array( '/ts-blog/', true, array( 'static' => true ) ),
			'a category archive' => array( '/category/ts-category/', false ),
			'a date archive'     => array( '/2025/06/', false ),
			'the front page'     => array( '/', false ),
			'a protected post'   => array( '/2025/06/15/ts-protected-post/', false ),
			'search results'     => array( '/?s=post', false ),
		);
	}


	/**
	 * Test the site's X account is credited as the author of a post.
	 *
	 * The post's author has no account of their own, so the site's stands in
	 * and the two tags carry the same handle.
	 */
	public function test_card_creator() {
		$this->set_settings(
			array(
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => 'https://x.com/example' ),
			)
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertSame( '@example', $tags['twitter:site'], 'The site is named.' );
		$this->assertSame( '@example', $tags['twitter:creator'], 'The author is named.' );
	}

	/**
	 * Test the requests the X account is credited as the author on.
	 *
	 * The site is named on every page it shares; the author is named on the
	 * pages that render a post.
	 *
	 * @dataProvider data_card_creator_requests
	 *
	 * @param string $path     Path to request.
	 * @param bool   $expected Whether the author is named.
	 */
	public function test_card_creator_requests( $path, $expected ) {
		$this->set_settings(
			array(
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => 'https://x.com/example' ),
			)
		);

		$tags = $this->get_social_tags( $path );

		$this->assertArrayHasKey( 'twitter:site', $tags, 'The site is named on every page.' );
		$this->assertSame( $expected, array_key_exists( 'twitter:creator', $tags ) );
	}

	/**
	 * Data provider for test_card_creator_requests.
	 *
	 * @return array[] Test data.
	 */
	public function data_card_creator_requests() {
		return array(
			'a post'             => array( '/2025/06/15/ts-post/', true ),
			'a page'             => array( '/ts-page/', true ),
			'a category archive' => array( '/category/ts-category/', false ),
			'the front page'     => array( '/', false ),
		);
	}

	/**
	 * Test the author's own X account is credited on their post.
	 */
	public function test_card_creator_of_an_author() {
		$this->set_settings(
			array(
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => 'https://x.com/example' ),
			)
		);

		update_user_meta( self::$ids['author'], SocialProfiles\get_user_meta_key( 'x' ), 'https://x.com/writer' );

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@example', $tags['twitter:site'], 'The site is named.' );
		$this->assertSame( '@writer', $tags['twitter:creator'], 'The author is named.' );
	}

	/**
	 * Test the site's X account stands in for an author without one.
	 */
	public function test_card_creator_of_an_author_without_an_account() {
		$this->set_settings(
			array(
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => 'https://x.com/example' ),
			)
		);

		update_user_meta( self::$ids['author'], SocialProfiles\get_user_meta_key( 'mastodon' ), 'https://mastodon.example/@writer' );

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@example', $tags['twitter:creator'] );
	}

	/**
	 * Test the author's own Mastodon account is credited on their post.
	 */
	public function test_fediverse_creator_of_an_author() {
		$this->set_settings(
			array( 'social_profiles' => array( 'mastodon' => 'https://mastodon.example/@example' ) )
		);

		update_user_meta( self::$ids['author'], SocialProfiles\get_user_meta_key( 'mastodon' ), 'https://social.example.org/@writer' );

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@writer@social.example.org', $tags['fediverse:creator'] );
	}

	/**
	 * Test the site's Mastodon account stands in for an author without one.
	 */
	public function test_fediverse_creator_of_an_author_without_an_account() {
		$this->set_settings(
			array( 'social_profiles' => array( 'mastodon' => 'https://mastodon.example/@example' ) )
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@example@mastodon.example', $tags['fediverse:creator'] );
	}

	/**
	 * Test an author's account is not credited where the URL holds none.
	 *
	 * The site's account stands in: a profile that names no handle is the
	 * same as no profile at all.
	 */
	public function test_card_creator_of_an_unreadable_account() {
		$this->set_settings(
			array(
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => 'https://x.com/example' ),
			)
		);

		update_user_meta( self::$ids['author'], SocialProfiles\get_user_meta_key( 'x' ), 'https://x.com/i/communities/123' );

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@example', $tags['twitter:creator'] );
	}


	/**
	 * Set the profiles of the user the site represents.
	 *
	 * @param array $settings Settings, keyed by setting name.
	 * @param array $profiles URL of each of the user's profiles, keyed by name.
	 */
	public function set_represented_user( $settings, $profiles ) {
		$this->set_settings(
			array_merge(
				array(
					'site_represents' => 'person',
					'person_user_id'  => self::$ids['author'],
				),
				$settings
			)
		);

		foreach ( $profiles as $profile => $url ) {
			update_user_meta( self::$ids['author'], SocialProfiles\get_user_meta_key( $profile ), $url );
		}
	}

	/**
	 * Test the profiles of the person the site represents are the site's.
	 */
	public function test_profiles_of_a_represented_person() {
		$this->set_represented_user(
			array(
				'opengraph'       => true,
				'twitter_cards'   => true,
				'social_profiles' => array(
					'x'        => 'https://x.com/sitewide',
					'facebook' => 'https://www.facebook.com/sitewide',
				),
			),
			array(
				'x'        => 'https://x.com/thewriter',
				'facebook' => 'https://www.facebook.com/thewriter',
			)
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@thewriter', $tags['twitter:site'], 'The site is the person it represents.' );
		$this->assertSame( 'https://www.facebook.com/thewriter', $tags['article:publisher'], 'The publisher is the person it represents.' );
	}

	/**
	 * Test the settings answer for a profile the person has left empty.
	 *
	 * The preference is one profile at a time, so a person who fills in one
	 * network is described by the settings on the rest.
	 */
	public function test_profiles_of_a_represented_person_fall_back() {
		$this->set_represented_user(
			array(
				'opengraph'       => true,
				'twitter_cards'   => true,
				'social_profiles' => array(
					'x'        => 'https://x.com/sitewide',
					'facebook' => 'https://www.facebook.com/sitewide',
				),
			),
			array( 'x' => 'https://x.com/thewriter' )
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@thewriter', $tags['twitter:site'], 'The person answers for the profile they filled in.' );
		$this->assertSame( 'https://www.facebook.com/sitewide', $tags['article:publisher'], 'The settings answer for the rest.' );
	}

	/**
	 * Test a person who has filled in nothing leaves the settings alone.
	 */
	public function test_profiles_of_a_represented_person_without_profiles() {
		$this->set_represented_user(
			array(
				'opengraph'       => true,
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => 'https://x.com/sitewide' ),
			),
			array()
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@sitewide', $tags['twitter:site'] );
	}

	/**
	 * Test a site representing an organization is its settings alone.
	 *
	 * The user is kept when a site goes back to representing an
	 * organization, and is not read while it does.
	 */
	public function test_profiles_of_an_organization() {
		$this->set_represented_user(
			array(
				'site_represents' => 'organization',
				'opengraph'       => true,
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => 'https://x.com/sitewide' ),
			),
			array( 'x' => 'https://x.com/thewriter' )
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@sitewide', $tags['twitter:site'] );
	}

	/**
	 * Test a site representing nobody in particular is its settings alone.
	 */
	public function test_profiles_of_a_person_without_a_user() {
		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => 0,
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => 'https://x.com/sitewide' ),
			)
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@sitewide', $tags['twitter:site'] );
	}

	/**
	 * Test the author of a post is credited over the person the site represents.
	 */
	public function test_author_is_credited_over_the_represented_person() {
		$other = self::factory()->user->create( array( 'role' => 'author' ) );

		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => $other,
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => 'https://x.com/sitewide' ),
			)
		);

		update_user_meta( $other, SocialProfiles\get_user_meta_key( 'x' ), 'https://x.com/theowner' );
		update_user_meta( self::$ids['author'], SocialProfiles\get_user_meta_key( 'x' ), 'https://x.com/thewriter' );

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@theowner', $tags['twitter:site'], 'The site is the person it represents.' );
		$this->assertSame( '@thewriter', $tags['twitter:creator'], 'The author is credited on their own post.' );
	}

	/**
	 * Test the represented person is credited as the author of a post of theirs.
	 */
	public function test_represented_person_is_credited_on_a_post_of_theirs() {
		$this->set_represented_user(
			array(
				'twitter_cards'   => true,
				'social_profiles' => array( 'x' => 'https://x.com/sitewide' ),
			),
			array( 'x' => 'https://x.com/thewriter' )
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-authored-post/' );

		$this->assertSame( '@thewriter', $tags['twitter:site'] );
		$this->assertSame( '@thewriter', $tags['twitter:creator'] );
	}

	/**
	 * Test the front page links the represented person's profiles.
	 */
	public function test_profile_links_of_a_represented_person() {
		$this->set_represented_user(
			array(
				'social_profiles' => array(
					'x'        => 'https://x.com/sitewide',
					'mastodon' => 'https://mastodon.example/@sitewide',
				),
			),
			array( 'x' => 'https://x.com/thewriter' )
		);

		$this->go_to( home_url( '/' ) );

		$this->assertSame(
			array(
				'https://x.com/thewriter',
				'https://mastodon.example/@sitewide',
			),
			$this->get_rendered_links()['me']
		);
	}

	/**
	 * Test the X tags follow the card tags.
	 *
	 * X reads them beside a card, so a site that renders no cards renders
	 * neither account.
	 */
	public function test_card_accounts_follow_the_card_tags() {
		$this->set_settings(
			array(
				'opengraph'       => true,
				'social_profiles' => array( 'x' => 'https://x.com/example' ),
			)
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertArrayNotHasKey( 'twitter:site', $tags );
		$this->assertArrayNotHasKey( 'twitter:creator', $tags );
	}
}
