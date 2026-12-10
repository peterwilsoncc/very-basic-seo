<?php
/**
 * Test the accounts the sharing tags name.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\SocialProfiles;

/**
 * Test the accounts the sharing tags name.
 *
 * The site's own profiles are whoever it represents, and the tags naming the
 * author of a page read the post author's profiles first, falling back to the
 * site's. Covers `article:publisher`, `twitter:site`, `twitter:creator`,
 * `fediverse:creator` and the `rel="me"` links of the front page.
 *
 * Covers the `Social\Profiles` namespace, `inc/social/profiles.php`. The
 * profiles themselves - their names, patterns and user meta, the
 * `SocialProfiles` namespace - are covered by Test_Social_Profiles.
 */
class Test_Social_Accounts extends Social_Test_Case {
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
