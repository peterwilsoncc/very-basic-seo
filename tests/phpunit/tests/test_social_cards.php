<?php
/**
 * Test the card tags.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

/**
 * Test the card tags.
 *
 * A network reading a card falls back to the Open Graph tags, so a card only
 * carries the title, description and image when the post overrides them, or
 * when the Open Graph tags are off and there is nothing to fall back to.
 *
 * The accounts a card names are resolved from the social profiles, so they
 * are covered by Test_Social_Accounts.
 */
class Test_Social_Cards extends Social_Test_Case {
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
}
