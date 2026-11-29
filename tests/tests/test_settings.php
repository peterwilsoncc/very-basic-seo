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
	const ADMIN_GLOBALS = array( 'menu', 'submenu', 'pagenow', 'title', 'plugin_page', '_registered_pages', '_parent_pages', 'wp_settings_sections', 'wp_settings_fields' );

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

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the admin.
		$GLOBALS['menu'] = array();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the admin.
		$GLOBALS['submenu'] = array();
	}

	/**
	 * Tear down each test.
	 *
	 * Restores the admin menu globals.
	 */
	public function tear_down() {
		foreach ( $this->admin_globals_backup as $name => $value ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restoring the test environment.
			$GLOBALS[ $name ] = $value;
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
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the settings page request.
		$GLOBALS['pagenow'] = 'options-general.php';
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the settings page request.
		$GLOBALS['plugin_page'] = 'very-basic-seo';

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
	/**
	 * Simulate a request for the settings page.
	 *
	 * Registers the page, its sections and fields as an administrator.
	 */
	public function go_to_settings_page() {
		wp_set_current_user( self::$ids['administrator'] );
		Settings\register_settings_page();
		Settings\register_settings_fields();

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the settings page request.
		$GLOBALS['pagenow'] = 'options-general.php';
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the settings page request.
		$GLOBALS['plugin_page'] = 'very-basic-seo';
	}

	/**
	 * Test the setting is registered.
	 */
	public function test_setting_registered() {
		$registered = get_registered_settings();

		$this->assertArrayHasKey( 'very_basic_seo', $registered, 'The setting should be registered.' );
		$this->assertSame( 'very_basic_seo', $registered['very_basic_seo']['group'], 'The setting should be in the plugin group.' );
		$this->assertSame(
			array(
				'home_description'             => '',
				'noindex_date_archives'        => false,
				'noindex_author_archives'      => false,
				'noindex_post_format_archives' => false,
				'noindex_post_types'           => array(),
			),
			$registered['very_basic_seo']['default'],
			'The setting should have defaults.'
		);

		$properties = $registered['very_basic_seo']['show_in_rest']['schema']['properties'];
		$this->assertSame( array( 'type' => 'string' ), $properties['home_description'], 'The home page description should be available to the REST API.' );
		$this->assertSame( array( 'type' => 'boolean' ), $properties['noindex_date_archives'], 'The date archive setting should be available to the REST API.' );
		$this->assertSame( array( 'type' => 'boolean' ), $properties['noindex_author_archives'], 'The author archive setting should be available to the REST API.' );
		$this->assertSame( array( 'type' => 'boolean' ), $properties['noindex_post_format_archives'], 'The post format archive setting should be available to the REST API.' );
		$this->assertSame(
			array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
			$properties['noindex_post_types'],
			'The post types setting should be available to the REST API.'
		);
	}

	/**
	 * Test getting a setting.
	 *
	 * @dataProvider data_get_setting
	 *
	 * @param mixed  $option   Stored option value, null if not stored.
	 * @param string $expected Expected home page description setting.
	 */
	public function test_get_setting( $option, $expected ) {
		if ( null !== $option ) {
			update_option( 'very_basic_seo', $option );
		}

		$this->assertSame( $expected, Settings\get_setting( 'home_description' ) );
	}

	/**
	 * Data provider for test_get_setting.
	 *
	 * @return array[] Test data.
	 */
	public function data_get_setting() {
		return array(
			'not stored'      => array( null, '' ),
			'stored'          => array( array( 'home_description' => 'Stored description.' ), 'Stored description.' ),
			'missing setting' => array( array( 'other' => 'value' ), '' ),
		);
	}

	/**
	 * Test getting an unknown setting returns null.
	 */
	public function test_get_unknown_setting() {
		$this->assertNull( Settings\get_setting( 'unknown' ) );
	}

	/**
	 * Test the settings are sanitized when saved.
	 *
	 * @dataProvider data_settings_sanitized
	 *
	 * @param mixed $value    Value to save.
	 * @param array $expected Expected stored settings.
	 */
	public function test_settings_sanitized( $value, $expected ) {
		update_option( 'very_basic_seo', $value );

		// Settings not included in the expected value are their default.
		$this->assertSame( array_merge( Settings\get_default_settings(), $expected ), get_option( 'very_basic_seo' ) );
	}

	/**
	 * Data provider for test_settings_sanitized.
	 *
	 * @return array[] Test data.
	 */
	public function data_settings_sanitized() {
		return array(
			'plain text'                      => array( array( 'home_description' => 'A description.' ), array( 'home_description' => 'A description.' ) ),
			'HTML removed'                    => array( array( 'home_description' => '<p>A <strong>bold</strong> description.</p>' ), array( 'home_description' => 'A bold description.' ) ),
			'line breaks kept'                => array( array( 'home_description' => "  Line one.\nLine two.  " ), array( 'home_description' => "Line one.\nLine two." ) ),
			'unknown removed'                 => array(
				array(
					'home_description' => 'A description.',
					'unknown'          => 'value',
				),
				array( 'home_description' => 'A description.' ),
			),
			'non-string'                      => array( array( 'home_description' => array( 'value' ) ), array( 'home_description' => '' ) ),
			'not an array'                    => array( 'a string', array( 'home_description' => '' ) ),
			'checkboxes on'                   => array(
				array(
					'noindex_date_archives'        => '1',
					'noindex_author_archives'      => 'on',
					'noindex_post_format_archives' => true,
				),
				array(
					'noindex_date_archives'        => true,
					'noindex_author_archives'      => true,
					'noindex_post_format_archives' => true,
				),
			),
			'checkboxes off'                  => array(
				array(
					'noindex_date_archives'        => '0',
					'noindex_author_archives'      => false,
					'noindex_post_format_archives' => '',
				),
				array(),
			),
			'checkboxes unset'                => array( array( 'home_description' => 'A description.' ), array( 'home_description' => 'A description.' ) ),
			'post types'                      => array(
				array( 'noindex_post_types' => array( 'page', 'post' ) ),
				array( 'noindex_post_types' => array( 'post', 'page' ) ),
			),
			'post types, unsupported removed' => array(
				array( 'noindex_post_types' => array( 'post', 'attachment', 'revision', 'unregistered', array( 'page' ), 1 ) ),
				array( 'noindex_post_types' => array( 'post' ) ),
			),
			'post types, not an array'        => array( array( 'noindex_post_types' => 'post' ), array() ),
		);
	}

	/**
	 * Test the settings page renders a checkbox for each supported post type.
	 */
	public function test_post_types_field() {
		register_post_type( 'vbs_settings', array( 'public' => true ) );
		register_post_type( 'vbs_settings_private', array( 'public' => false ) );
		update_option( 'very_basic_seo', array( 'noindex_post_types' => array( 'page' ) ) );
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );

		$checkboxes = array();
		while ( $processor->next_tag( 'INPUT' ) ) {
			if ( 'very_basic_seo[noindex_post_types][]' !== $processor->get_attribute( 'name' ) ) {
				continue;
			}

			$value = $processor->get_attribute( 'value' );
			$this->assertSame( 'checkbox', $processor->get_attribute( 'type' ), "The {$value} field should be a checkbox." );
			$this->assertSame( "very_basic_seo_noindex_post_types_{$value}", $processor->get_attribute( 'id' ), "The {$value} checkbox should have the ID its label targets." );
			$checkboxes[ $value ] = null !== $processor->get_attribute( 'checked' );
		}

		$this->assertSame( false, $checkboxes['post'] ?? null, 'Posts should have an unchecked checkbox.' );
		$this->assertSame( true, $checkboxes['page'] ?? null, 'Pages should have a checked checkbox.' );
		$this->assertSame( false, $checkboxes['vbs_settings'] ?? null, 'The public custom post type should have an unchecked checkbox.' );
		$this->assertArrayNotHasKey( 'vbs_settings_private', $checkboxes, 'Non-public post types should not have a checkbox.' );
		$this->assertArrayNotHasKey( 'attachment', $checkboxes, 'Attachments should not have a checkbox.' );
	}

	/**
	 * Test the settings page renders a settings form.
	 */
	public function test_settings_page_renders_form() {
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );

		$this->assertTrue( $processor->next_tag( 'FORM' ), 'The page should have a form.' );
		$this->assertSame( 'options.php', $processor->get_attribute( 'action' ), 'The form should submit to options.php.' );
		$this->assertSame( 'post', $processor->get_attribute( 'method' ), 'The form should use the post method.' );

		$found = array();
		while ( $processor->next_tag() ) {
			$name = $processor->get_attribute( 'name' );
			if ( is_string( $name ) ) {
				$found[ $name ] = $processor->get_attribute( 'value' );
			}
			if ( 'submit' === $processor->get_attribute( 'type' ) ) {
				$found['submit'] = true;
			}
		}

		$this->assertArrayHasKey( 'option_page', $found, 'The form should include the settings fields.' );
		$this->assertSame( 'very_basic_seo', $found['option_page'], 'The form should save the plugin settings group.' );
		$this->assertArrayHasKey( 'very_basic_seo[home_description]', $found, 'The form should include the home page description field.' );
		$this->assertArrayHasKey( 'submit', $found, 'The form should have a submit button.' );
	}

	/**
	 * Test the home page description field renders the stored setting.
	 */
	public function test_home_description_field_renders_setting() {
		update_option( 'very_basic_seo', array( 'home_description' => 'A "quoted" & stored description.' ) );
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_home_description_field' ) );

		$this->assertTrue( $processor->next_tag( 'TEXTAREA' ), 'The field should be a textarea.' );
		$this->assertSame( 'very_basic_seo_home_description', $processor->get_attribute( 'id' ), 'The textarea should have the ID its label targets.' );
		$this->assertSame( 'very_basic_seo[home_description]', $processor->get_attribute( 'name' ), 'The textarea should save to the setting.' );
		$this->assertSame( 'A "quoted" & stored description.', $processor->get_modifiable_text(), 'The textarea should contain the stored setting.' );
	}

	/**
	 * Test the settings page renders the archive checkboxes.
	 *
	 * @dataProvider data_archive_checkbox_fields
	 *
	 * @param string $setting Setting name.
	 */
	public function test_archive_checkbox_fields( $setting ) {
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );

		$checkbox = null;
		while ( $processor->next_tag( 'INPUT' ) ) {
			if ( "very_basic_seo[{$setting}]" === $processor->get_attribute( 'name' ) ) {
				$checkbox = array(
					'type'    => $processor->get_attribute( 'type' ),
					'id'      => $processor->get_attribute( 'id' ),
					'value'   => $processor->get_attribute( 'value' ),
					'checked' => null !== $processor->get_attribute( 'checked' ),
				);
				break;
			}
		}

		$this->assertIsArray( $checkbox, 'The settings page should include the checkbox.' );
		$this->assertSame( 'checkbox', $checkbox['type'], 'The field should be a checkbox.' );
		$this->assertSame( "very_basic_seo_{$setting}", $checkbox['id'], 'The checkbox should have the ID its label targets.' );
		$this->assertSame( '1', $checkbox['value'], 'The checkbox should submit a value of 1.' );
		$this->assertFalse( $checkbox['checked'], 'The checkbox should be unchecked by default.' );
	}

	/**
	 * Test the archive checkboxes are checked when their setting is on.
	 *
	 * @dataProvider data_archive_checkbox_fields
	 *
	 * @param string $setting Setting name.
	 */
	public function test_archive_checkbox_fields_checked( $setting ) {
		update_option( 'very_basic_seo', array( $setting => true ) );
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor(
			get_echo(
				'PWCC\VeryBasicSEO\Settings\render_checkbox_field',
				array(
					array(
						'label_for' => "very_basic_seo_{$setting}",
						'setting'   => $setting,
						'label'     => 'Label',
					),
				)
			)
		);

		$this->assertTrue( $processor->next_tag( 'INPUT' ), 'The field should be an input.' );
		$this->assertNotNull( $processor->get_attribute( 'checked' ), 'The checkbox should be checked.' );
	}

	/**
	 * Data provider for:
	 * - test_archive_checkbox_fields
	 * - test_archive_checkbox_fields_checked
	 *
	 * @return array[] Test data.
	 */
	public function data_archive_checkbox_fields() {
		return array(
			'date archives'        => array( 'noindex_date_archives' ),
			'author archives'      => array( 'noindex_author_archives' ),
			'post format archives' => array( 'noindex_post_format_archives' ),
		);
	}
}
