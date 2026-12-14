<?php
/**
 * Test the social networks a profile can be held on.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Social;

/**
 * Test the social networks a profile can be held on.
 *
 * One filterable array describes every network the site and its users can
 * hold an account on: the label both screens offer it under, the tags naming
 * the account, and the pattern and format a handle is read and written with.
 *
 * Where the accounts are stored is covered by Test_Social_User_Accounts, and
 * which of them a tag names by Test_Social_Accounts.
 */
class Test_Social_Networks extends Test_Case {
	/**
	 * Test every profile carries the members the screens and tags read.
	 */
	public function test_profiles_are_described() {
		$members = array( 'label', 'site_tag', 'author_tag', 'handle_pattern', 'handle_format' );

		foreach ( Social\Networks\get_profiles() as $name => $profile ) {
			$this->assertSameSets( $members, array_keys( $profile ), "The {$name} profile should carry each member." );

			foreach ( $members as $member ) {
				$this->assertIsString( $profile[ $member ], "The {$name} profile's {$member} should be a string." );
			}

			$this->assertNotSame( '', $profile['label'], "The {$name} profile should have a label." );
		}
	}

	/**
	 * The networks the plugin ships, in the order they are offered.
	 *
	 * Written out rather than read from `Social\Networks\get_profiles()`: the
	 * list and its order are what this class checks. The user meta key of each
	 * is Test_Social_User_Accounts::META_KEYS.
	 *
	 * @var string[]
	 */
	const NETWORKS = array(
		'facebook',
		'x',
		'mastodon',
		'bluesky',
		'instagram',
		'linkedin',
		'youtube',
		'github',
		'wikipedia',
	);

	/**
	 * Test the networks the plugin ships.
	 */
	public function test_profiles_shipped() {
		$this->assertSame( self::NETWORKS, Social\Networks\get_profile_names() );
	}

	/**
	 * Test the tags naming an account.
	 */
	public function test_profile_tags() {
		$profiles = Social\Networks\get_profiles();

		$this->assertSame( 'article:publisher', $profiles['facebook']['site_tag'] );
		$this->assertSame( 'twitter:site', $profiles['x']['site_tag'] );
		$this->assertSame( 'twitter:creator', $profiles['x']['author_tag'] );
		$this->assertSame( 'fediverse:creator', $profiles['mastodon']['author_tag'] );
	}

	/**
	 * Test a handle is read from a profile URL.
	 *
	 * @dataProvider data_handle
	 *
	 * @param string $profile  Name of the profile.
	 * @param string $url      URL of the account.
	 * @param string $expected The expected handle.
	 */
	public function test_handle( $profile, $url, $expected ) {
		$this->assertSame( $expected, Social\Networks\get_handle( $profile, $url ) );
	}

	/**
	 * Data provider for test_handle.
	 *
	 * @return array[] Test data.
	 */
	public function data_handle() {
		return array(
			'an X profile'               => array( 'x', 'https://x.com/example', '@example' ),
			'a Twitter profile'          => array( 'x', 'https://twitter.com/example', '@example' ),
			'an X handle in the URL'     => array( 'x', 'https://x.com/@example', '@example' ),
			'an X trailing slash'        => array( 'x', 'https://x.com/example/', '@example' ),
			'X itself'                   => array( 'x', 'https://x.com/', '' ),
			'not an X handle'            => array( 'x', 'https://x.com/i/communities/123', '' ),
			'an X handle too long'       => array( 'x', 'https://x.com/abcdefghijklmnop', '' ),
			'a Mastodon profile'         => array( 'mastodon', 'https://mastodon.example/@example', '@example@mastodon.example' ),
			'a Mastodon actor URL'       => array( 'mastodon', 'https://mastodon.example/users/example', '@example@mastodon.example' ),
			'a Mastodon without the at'  => array( 'mastodon', 'https://mastodon.example/example', '@example@mastodon.example' ),
			'a Mastodon subdomain'       => array( 'mastodon', 'https://social.example.org/@example', '@example@social.example.org' ),
			'a Mastodon instance'        => array( 'mastodon', 'https://mastodon.example/', '' ),
			'a Mastodon post'            => array( 'mastodon', 'https://mastodon.example/@example/123456', '' ),
			'a profile without a handle' => array( 'facebook', 'https://www.facebook.com/example', '' ),
			'a profile that is unknown'  => array( 'unknown', 'https://example.com/example', '' ),
			'no URL'                     => array( 'x', '', '' ),
			'a URL that is emptied'      => array( 'x', 'javascript:alert(1)', '' ),
		);
	}

	/**
	 * Test the profiles can be filtered.
	 */
	public function test_profiles_filter() {
		add_filter(
			'very_basic_seo_social_profiles',
			static function ( $profiles ) {
				unset( $profiles['wikipedia'] );

				$profiles['tumblr'] = array(
					'label'          => 'Tumblr URL',
					'handle_pattern' => '#^/(?P<handle>[A-Za-z0-9_-]+)/?$#',
					'handle_format'  => '{handle}',
				);

				return $profiles;
			}
		);

		$names = Social\Networks\get_profile_names();

		$this->assertContains( 'tumblr', $names, 'A filtered profile should be offered.' );
		$this->assertNotContains( 'wikipedia', $names, 'A removed profile should not be offered.' );

		$this->assertSame( 'very_basic_seo_tumblr', Social\UserAccounts\get_user_meta_key( 'tumblr' ) );
		$this->assertSame( 'example', Social\Networks\get_handle( 'tumblr', 'https://example.tumblr.com/example' ) );
	}

	/**
	 * Test a filtered profile is given the members it leaves out.
	 */
	public function test_profiles_filter_defaults() {
		add_filter(
			'very_basic_seo_social_profiles',
			static function ( $profiles ) {
				$profiles['tumblr'] = array( 'label' => 'Tumblr URL' );

				return $profiles;
			}
		);

		$this->assertSameSetsWithIndex(
			array(
				'label'          => 'Tumblr URL',
				'site_tag'       => '',
				'author_tag'     => '',
				'handle_pattern' => '',
				'handle_format'  => '',
			),
			Social\Networks\get_profiles()['tumblr']
		);
	}
}
