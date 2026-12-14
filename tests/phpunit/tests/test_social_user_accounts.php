<?php
/**
 * Test each user's own social accounts.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Editor;
use PWCC\VeryBasicSEO\Social;

/**
 * Test each user's own social accounts.
 *
 * A user's accounts are user meta, one key per network, edited at the foot of
 * the user profile screen.
 *
 * The networks themselves are covered by Test_Social_Networks, and which
 * account a tag names by Test_Social_Accounts.
 */
class Test_Social_User_Accounts extends Test_Case {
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
		'github'    => 'very_basic_seo_github',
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
	 * Test a user's profile is stored under the meta key of its name.
	 */
	public function test_user_meta_keys() {
		foreach ( self::META_KEYS as $name => $meta_key ) {
			$this->assertSame( $meta_key, Social\UserAccounts\get_user_meta_key( $name ) );
		}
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
		if ( $expected && null === Editor\get_asset( Social\UserAccounts\ASSET_NAME ) ) {
			$this->markTestSkipped( 'The user profile script has not been built.' );
		}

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
}
