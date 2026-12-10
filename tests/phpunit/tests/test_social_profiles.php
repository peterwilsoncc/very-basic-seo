<?php
/**
 * Test the social profiles.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Social;


/**
 * Test the social profiles.
 *
 * One filterable array describes every profile the site and its users can
 * hold: the label both screens offer it under, the tags naming the account,
 * and the pattern and format a handle is read and written with.
 *
 * A user's profiles are user meta, one key per profile, edited at the foot of
 * the user profile screen.
 */
class Test_Social_Profiles extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * The profiles the plugin ships, and the user meta key of each.
	 *
	 * Written out rather than read from `Social\Networks\get_profiles()`: the
	 * tests store the meta the plugin reads, so the keys are part of what
	 * they check.
	 *
	 * @var string[]
	 */
	const META_KEYS = array(
		'facebook'  => 'very_basic_seo_facebook',
		'x'         => 'very_basic_seo_x',
		'mastodon'  => 'very_basic_seo_mastodon',
		'bluesky'   => 'very_basic_seo_bluesky',
		'instagram' => 'very_basic_seo_instagram',
		'linkedin'  => 'very_basic_seo_linkedin',
		'youtube'   => 'very_basic_seo_youtube',
		'wikipedia' => 'very_basic_seo_wikipedia',
	);

	/**
	 * Create shared fixtures.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$ids['user']  = $factory->user->create( array( 'role' => 'author' ) );
		self::$ids['admin'] = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Register the user meta the tests read.
	 *
	 * The meta is registered on init, and the test suite unregisters every
	 * meta key as each test sets up.
	 */
	public function register_post_types() {
		Social\UserAccounts\register_user_meta();
	}

	/**
	 * Submit the user profile screen's social profile fields.
	 *
	 * @param int      $user_id  ID of the user being saved.
	 * @param string[] $profiles URL of each profile, keyed by profile name.
	 */
	public function submit_user_fields( $user_id, $profiles ) {
		$nonce = wp_create_nonce( 'update-user_' . $user_id );

		$_POST['_wpnonce']                = $nonce;
		$_REQUEST['_wpnonce']             = $nonce;
		$_POST['very_basic_seo_profiles'] = wp_slash( $profiles );

		Social\UserAccounts\save_user_fields( $user_id );

		unset( $_POST['_wpnonce'], $_REQUEST['_wpnonce'], $_POST['very_basic_seo_profiles'] );
	}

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
	 * Test the profiles the plugin ships.
	 */
	public function test_profiles_shipped() {
		$this->assertSame( array_keys( self::META_KEYS ), Social\Networks\get_profile_names() );
	}

	/**
	 * Test a user's profile is stored under the meta key of its name.
	 */
	public function test_user_meta_keys() {
		foreach ( self::META_KEYS as $name => $meta_key ) {
			$this->assertSame( $meta_key, Social\UserAccounts\get_user_meta_key( $name ) );
		}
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
	 * Test the profiles a user has are read, and the rest left out.
	 */
	public function test_user_urls() {
		update_user_meta( self::$ids['user'], self::META_KEYS['x'], 'https://x.com/example' );
		update_user_meta( self::$ids['user'], self::META_KEYS['mastodon'], 'https://mastodon.example/@example' );
		update_user_meta( self::$ids['user'], self::META_KEYS['facebook'], '   ' );

		$this->assertSameSetsWithIndex(
			array(
				'x'        => 'https://x.com/example',
				'mastodon' => 'https://mastodon.example/@example',
			),
			Social\UserAccounts\get_user_urls( self::$ids['user'] )
		);
	}

	/**
	 * Test a user without profiles has none.
	 */
	public function test_user_urls_without_profiles() {
		$this->assertSame( array(), Social\UserAccounts\get_user_urls( self::$ids['user'] ) );
	}

	/**
	 * Test a request without a user has no profiles.
	 */
	public function test_user_urls_without_a_user() {
		$this->assertSame( array(), Social\UserAccounts\get_user_urls( 0 ) );
	}

	/**
	 * Test one of a user's profiles is read by name.
	 */
	public function test_user_url() {
		update_user_meta( self::$ids['user'], self::META_KEYS['x'], 'https://x.com/example' );

		$this->assertSame( 'https://x.com/example', Social\UserAccounts\get_user_url( self::$ids['user'], 'x' ) );
		$this->assertSame( '', Social\UserAccounts\get_user_url( self::$ids['user'], 'mastodon' ) );
	}

	/**
	 * Test the user profile screen stores the profiles submitted.
	 */
	public function test_user_fields_are_saved() {
		wp_set_current_user( self::$ids['admin'] );

		$this->submit_user_fields(
			self::$ids['user'],
			array(
				'x'        => 'https://x.com/example',
				'mastodon' => 'https://mastodon.example/@example',
			)
		);

		$this->assertSame( 'https://x.com/example', get_user_meta( self::$ids['user'], self::META_KEYS['x'], true ) );
		$this->assertSame( 'https://mastodon.example/@example', get_user_meta( self::$ids['user'], self::META_KEYS['mastodon'], true ) );
	}

	/**
	 * Test a profile submitted empty is removed rather than stored empty.
	 */
	public function test_user_fields_are_removed() {
		wp_set_current_user( self::$ids['admin'] );

		update_user_meta( self::$ids['user'], self::META_KEYS['x'], 'https://x.com/example' );

		$this->submit_user_fields( self::$ids['user'], array( 'x' => '' ) );

		$this->assertSame( '', get_user_meta( self::$ids['user'], self::META_KEYS['x'], true ) );
	}

	/**
	 * Test a submitted profile is sanitized.
	 */
	public function test_user_fields_are_sanitized() {
		wp_set_current_user( self::$ids['admin'] );

		$this->submit_user_fields( self::$ids['user'], array( 'x' => 'https://x.com/exa mple' ) );

		$this->assertSame( 'https://x.com/exa%20mple', get_user_meta( self::$ids['user'], self::META_KEYS['x'], true ) );
	}

	/**
	 * Test a user who cannot edit the profile stores nothing.
	 */
	public function test_user_fields_need_the_capability() {
		wp_set_current_user( self::$ids['user'] );

		$this->submit_user_fields( self::$ids['admin'], array( 'x' => 'https://x.com/example' ) );

		$this->assertSame( '', get_user_meta( self::$ids['admin'], self::META_KEYS['x'], true ) );
	}

	/**
	 * Test the user profile screen offers a field for each profile.
	 */
	public function test_user_fields_are_rendered() {
		wp_set_current_user( self::$ids['admin'] );

		ob_start();
		Social\UserAccounts\render_user_fields( get_userdata( self::$ids['user'] ) );
		$rendered = ob_get_clean();

		foreach ( Social\Networks\get_profiles() as $name => $profile ) {
			$this->assertStringContainsString( 'name="very_basic_seo_profiles[' . $name . ']"', $rendered, "The {$name} profile should have a field." );
			$this->assertStringContainsString( $profile['label'], $rendered, "The {$name} profile should be labelled." );
		}
	}

	/**
	 * Test a stored profile is rendered in its field.
	 */
	public function test_user_fields_render_the_stored_value() {
		wp_set_current_user( self::$ids['admin'] );

		update_user_meta( self::$ids['user'], self::META_KEYS['x'], 'https://x.com/example' );

		ob_start();
		Social\UserAccounts\render_user_fields( get_userdata( self::$ids['user'] ) );
		$rendered = ob_get_clean();

		$this->assertStringContainsString( 'value="https://x.com/example"', $rendered );
	}

	/**
	 * Test the fields are rendered in the container the script moves.
	 */
	public function test_user_fields_are_in_a_container() {
		wp_set_current_user( self::$ids['admin'] );

		ob_start();
		Social\UserAccounts\render_user_fields( get_userdata( self::$ids['user'] ) );
		$rendered = ob_get_clean();

		$this->assertStringContainsString( 'id="' . Social\UserAccounts\SECTION_ID . '"', $rendered );
	}

	/**
	 * Test the script is enqueued on the user profile screens alone.
	 *
	 * @dataProvider data_script_screens
	 *
	 * @param string $hook_suffix Hook suffix of the screen.
	 * @param bool   $expected    Whether the script is enqueued.
	 */
	public function test_script_screens( $hook_suffix, $expected ) {
		// The queue is global, and a test before this one may have filled it.
		wp_dequeue_script( Social\UserAccounts\ASSET_HANDLE );

		Social\UserAccounts\enqueue_user_assets( $hook_suffix );

		$this->assertSame( $expected, wp_script_is( Social\UserAccounts\ASSET_HANDLE, 'enqueued' ) );
	}

	/**
	 * Data provider for test_script_screens.
	 *
	 * @return array[] Test data.
	 */
	public function data_script_screens() {
		return array(
			'your own profile'  => array( 'profile.php', true ),
			'another user'      => array( 'user-edit.php', true ),
			'the dashboard'     => array( 'index.php', false ),
			'the settings page' => array( 'settings_page_very-basic-seo', false ),
		);
	}

	/**
	 * Test a user who cannot edit the profile is offered no fields.
	 */
	public function test_user_fields_are_not_rendered_without_the_capability() {
		wp_set_current_user( self::$ids['user'] );

		ob_start();
		Social\UserAccounts\render_user_fields( get_userdata( self::$ids['admin'] ) );

		$this->assertSame( '', ob_get_clean() );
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
