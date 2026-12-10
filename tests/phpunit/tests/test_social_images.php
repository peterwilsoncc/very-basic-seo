<?php
/**
 * Test the share images.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Social;

/**
 * Test the share images.
 *
 * The image a page is shared with resolves through a chain: a post's own
 * image, then its featured image, then its post type's default, then the
 * default of the settings, then the site icon. A post type archive resolves
 * through the archive's own image, then the post type's, then the same two
 * defaults.
 *
 * Every image is rendered at the share size the plugin registers rather than
 * at the size it was uploaded.
 */
class Test_Social_Images extends Social_Test_Case {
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
		Social\Images\register_image_size();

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

		$this->assertSame( str_replace( '{size}', Social\IMAGE_SIZE, $expected ), Social\Images\get_image_size() );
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
}
