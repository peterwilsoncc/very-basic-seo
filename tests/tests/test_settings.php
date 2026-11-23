<?php
/**
 * Test the settings page.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Settings;

/**
 * Test the settings page.
 */
class Test_Settings extends Test_Case {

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
		self::$ids['administrator'] = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$ids['editor']        = $factory->user->create( array( 'role' => 'editor' ) );
	}

	/**
	 * Admin menu globals modified by the tests.
	 *
	 * @var string[]
	 */
	const ADMIN_GLOBALS = array( 'menu', 'submenu', 'pagenow', 'title', 'plugin_page', '_registered_pages', '_parent_pages' );

	/**
	 * Backup of the admin menu globals, restored after each test.
	 *
	 * @var array
	 */
	public $admin_globals_backup = array();

	/**
	 * Set up each test.
	 *
	 * Backs up the admin menu globals and sets up an empty admin menu, as the
	 * admin menu is not built in the test suite.
	 */
	public function set_up() {
		parent::set_up();

		foreach ( self::ADMIN_GLOBALS as $name ) {
			$this->admin_globals_backup[ $name ] = isset( $GLOBALS[ $name ] ) ? $GLOBALS[ $name ] : null;
		}

		$GLOBALS['menu']    = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the admin.
		$GLOBALS['submenu'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the admin.
	}

	/**
	 * Tear down each test.
	 *
	 * Restores the admin menu globals.
	 */
	public function tear_down() {
		foreach ( $this->admin_globals_backup as $name => $value ) {
			$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restoring the test environment.
		}

		parent::tear_down();
	}

	/**
	 * Test the settings page is registered on the admin menu hook.
	 */
	public function test_settings_page_registered_on_admin_menu() {
		$this->assertSame( 10, has_action( 'admin_menu', 'PWCC\VeryBasicSEO\Settings\register_settings_page' ) );
	}

	/**
	 * Test the settings page is added to the Settings menu for administrators.
	 */
	public function test_settings_page_added_to_settings_menu() {
		global $submenu;

		wp_set_current_user( self::$ids['administrator'] );

		$hook_suffix = Settings\register_settings_page();

		$this->assertIsString( $hook_suffix, 'The settings page should be registered.' );
		$this->assertStringEndsWith( '_page_very-basic-seo', $hook_suffix, 'The hook suffix should include the page slug.' );
		$this->assertContains( 'very-basic-seo', wp_list_pluck( $submenu['options-general.php'], 2 ), 'The settings page should be in the Settings menu.' );
	}

	/**
	 * Test the settings page is not added for users without the capability.
	 */
	public function test_settings_page_not_added_without_capability() {
		wp_set_current_user( self::$ids['editor'] );

		$this->assertFalse( Settings\register_settings_page() );
	}

	/**
	 * Test the settings page renders its title.
	 */
	public function test_settings_page_renders_title() {
		wp_set_current_user( self::$ids['administrator'] );
		Settings\register_settings_page();

		// Simulate a request for the settings page.
		$GLOBALS['pagenow']     = 'options-general.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the settings page request.
		$GLOBALS['plugin_page'] = 'very-basic-seo'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the settings page request.

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );

		$this->assertTrue( $processor->next_tag( array( 'class_name' => 'wrap' ) ), 'The page should be wrapped in the admin wrap class.' );
		$this->assertTrue( $processor->next_tag( 'H1' ), 'The page should have a heading.' );
		$processor->next_token();
		$this->assertSame( 'Very Basic SEO', $processor->get_modifiable_text(), 'The heading should be the page title.' );
	}

	/**
	 * Test the settings page renders nothing for users without the capability.
	 */
	public function test_settings_page_not_rendered_without_capability() {
		wp_set_current_user( self::$ids['editor'] );

		$this->assertSame( '', get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );
	}
}
