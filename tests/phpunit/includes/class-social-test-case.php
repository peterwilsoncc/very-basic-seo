<?php
/**
 * Base test case for the sharing tags.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\SocialProfiles;

/**
 * Base test case for the sharing tags.
 *
 * The fixtures and helpers shared by the test classes of the `Social`
 * namespace, which is split the same way: the tags as a whole, the Open Graph
 * tags, the cards, the share images and the accounts they name.
 *
 * Both sets of tags are off by default, so a test rendering them turns them
 * on with `set_settings()`.
 */
abstract class Social_Test_Case extends Test_Case {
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
}
