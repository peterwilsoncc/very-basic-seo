<?php
/**
 * Test the sharing tags and the settings a post stores for them.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Social;

/**
 * Test the sharing tags and the settings a post stores for them.
 *
 * Covers what both sets of tags rest on: that they are off until they are
 * turned on, the requests the plugin shares, and the post meta a post's own
 * values are stored in. The tags themselves have test classes of their own,
 * see Test_Social_Open_Graph, Test_Social_Cards, Test_Social_Images and
 * Test_Social_Accounts.
 */
class Test_Social extends Social_Test_Case {
	/**
	 * Test that nothing is rendered until the tags are turned on.
	 */
	public function test_tags_are_off_by_default() {
		$this->assertSame( array(), $this->get_social_tags( '/2025/06/15/ts-post/' ) );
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
}
