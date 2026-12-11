<?php
/**
 * Test the settings page.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Editor;
use PWCC\VeryBasicSEO\Placeholders;
use PWCC\VeryBasicSEO\Robots;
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

		/*
		 * The tests are of the form. The page built by `@wordpress/build`
		 * takes its place wherever the plugin has been built, so it is turned
		 * off for the tests to be of the same page either way.
		 */
		add_filter( 'very_basic_seo_use_boot_settings_page', '__return_false' );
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
	 * Test the form is the settings page where the built page is turned off.
	 */
	public function test_form_is_settings_page_without_boot_page() {
		$this->assertFalse( Settings\is_boot_page_available(), 'The built page should be turned off.' );
		$this->assertSame( Settings\PAGE_SLUG, Settings\get_page_slug(), 'The settings page should be the form.' );
	}

	/**
	 * Test the built page is the settings page where it is available.
	 */
	public function test_boot_page_added_to_settings_menu() {
		global $submenu;

		remove_filter( 'very_basic_seo_use_boot_settings_page', '__return_false' );

		if ( ! Settings\is_boot_page_available() ) {
			$this->markTestSkipped( 'The settings page has not been built, or WordPress has no boot package.' );
		}

		wp_set_current_user( self::$ids['administrator'] );

		$hook_suffix = Settings\register_settings_page();

		$this->assertIsString( $hook_suffix, 'The settings page should be registered.' );
		$this->assertStringEndsWith( '_page_' . Settings\BOOT_PAGE_SLUG, $hook_suffix, 'The hook suffix should include the slug of the built page.' );
		$this->assertSame( $hook_suffix, Settings\get_settings_page_hook_suffix(), 'The hook suffix should be the one of the built page.' );
		$this->assertContains( Settings\BOOT_PAGE_SLUG, wp_list_pluck( $submenu['options-general.php'], 2 ), 'The built page should be in the Settings menu.' );
		$this->assertNotContains( Settings\PAGE_SLUG, wp_list_pluck( $submenu['options-general.php'], 2 ), 'The form should not be in the Settings menu.' );
		$this->assertTrue( function_exists( 'pwcc_very_basic_seo_wp_admin_render_page' ), 'The files of the built page should be loaded.' );
	}

	/**
	 * Test the form's assets are not enqueued for the built page.
	 */
	public function test_settings_assets_not_enqueued_for_boot_page() {
		remove_filter( 'very_basic_seo_use_boot_settings_page', '__return_false' );

		if ( ! Settings\is_boot_page_available() ) {
			$this->markTestSkipped( 'The settings page has not been built, or WordPress has no boot package.' );
		}

		// Styles and scripts enqueued by an earlier test are not reset.
		wp_dequeue_script( Settings\ASSET_HANDLE );
		wp_dequeue_style( Settings\ASSET_HANDLE );

		Settings\enqueue_settings_assets( Settings\get_settings_page_hook_suffix() );

		$this->assertFalse( wp_script_is( Settings\ASSET_HANDLE, 'enqueued' ), 'The script should not be enqueued.' );
		$this->assertFalse( wp_style_is( Settings\ASSET_HANDLE, 'enqueued' ), 'The styles should not be enqueued.' );
	}

	/**
	 * Test the data of the built page covers what the form does.
	 */
	public function test_boot_page_data() {
		$data = Settings\get_boot_page_data();

		$this->assertSameSets( Robots\get_supported_post_types(), wp_list_pluck( $data['postTypes'], 'name' ), 'Every supported post type should be listed.' );
		$this->assertSameSets( Settings\get_supported_taxonomies(), wp_list_pluck( $data['taxonomies'], 'name' ), 'Every supported taxonomy should be listed.' );
		$this->assertSameSets( array_keys( Settings\get_archive_settings() ), wp_list_pluck( $data['archives'], 'setting' ), 'Every archive should be listed.' );
		$this->assertSame( Settings\get_default_post_type_title(), $data['postTypes'][0]['defaults']['title'], 'A post type should carry the template its titles fall back to.' );
		$this->assertSameSets( Placeholders\get_contexts(), array_keys( $data['placeholders'] ), 'The placeholders of every context should be listed.' );
		$this->assertSameSetsWithIndex(
			array(
				'token' => Placeholders\get_token( 'sitename' ),
				'label' => 'Site title',
			),
			$data['placeholders']['home'][0],
			'A placeholder should be its token and its label.'
		);
	}

	/**
	 * Test the built page previews a post type with its latest post.
	 */
	public function test_boot_page_previews_post_type_with_latest_post() {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'A post to preview',
				'post_excerpt' => 'What the post is about.',
			)
		);

		$data    = Settings\get_boot_page_data();
		$preview = $data['postTypes'][0]['preview'];

		$this->assertSame( 'post', $data['postTypes'][0]['name'], 'The first post type should be posts.' );
		$this->assertSame( 'A post to preview', $preview['label'], 'The preview should be named after the post.' );
		$this->assertSame( get_permalink( $post_id ), $preview['url'], 'The preview should be of the post\'s URL.' );
		$this->assertSame( 'A post to preview', $preview['values'][ Placeholders\get_token( 'title' ) ], 'The title should be the post\'s.' );
		$this->assertSame( 'What the post is about.', $preview['values'][ Placeholders\get_token( 'excerpt' ) ], 'The excerpt should be the post\'s.' );
	}

	/**
	 * Test the built page has no preview for a post type without posts.
	 */
	public function test_boot_page_has_no_preview_without_posts() {
		$data = Settings\get_boot_page_data();

		$this->assertNull( $data['postTypes'][0]['preview'] );
	}

	/**
	 * Test the built page previews the date archive of this month.
	 */
	public function test_boot_page_previews_date_archive() {
		$preview = Settings\get_boot_page_archive_preview( 'date' );

		$this->assertSame( wp_date( 'F Y' ), $preview['label'], 'The preview should be named after the month.' );
		$this->assertSame( wp_date( 'F Y' ), $preview['values'][ Placeholders\get_token( 'date' ) ], 'The date should be the month.' );
	}

	/**
	 * Test the front page falls back to the tagline when it displays the latest posts.
	 */
	public function test_default_home_description_is_tagline() {
		update_option( 'show_on_front', 'posts' );
		update_option( 'blogdescription', 'Just another site.' );

		$this->assertSame( 'Just another site.', Settings\get_default_home_description() );
	}

	/**
	 * Test the built page preloads the setting and the images it names.
	 */
	public function test_boot_page_preloads_settings_and_images() {
		update_option(
			'very_basic_seo',
			array(
				'default_share_image'    => 12,
				'post_type_share_images' => array( 'post' => 34 ),
			)
		);

		$paths = Settings\preload_boot_page_settings( array( '/' ) );

		$this->assertContains( '/', $paths, 'The paths already preloaded should be kept.' );
		$this->assertContains( '/wp/v2/settings', $paths, 'The setting should be preloaded.' );
		$this->assertContains( '/wp/v2/media/12?context=edit', $paths, 'The default share image should be preloaded.' );
		$this->assertContains( '/wp/v2/media/34?context=edit', $paths, 'The share image of a post type should be preloaded.' );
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
	 * Register post types used by the test class.
	 *
	 * One post type with an archive of its own, so the settings a post type
	 * archive has have a post type to be rendered and sanitized against.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_settings_arch',
			array(
				'public'      => true,
				'has_archive' => 'vbs-settings-archives',
			)
		);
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
		$this->assertSame( Settings\get_default_settings(), $registered['very_basic_seo']['default'], 'The setting should have defaults.' );

		$properties = $registered['very_basic_seo']['show_in_rest']['schema']['properties'];

		$this->assertSameSets( array_keys( Settings\get_default_settings() ), array_keys( $properties ), 'Each setting should be available to the REST API.' );
		$this->assertFalse( $registered['very_basic_seo']['show_in_rest']['schema']['additionalProperties'], 'Unknown settings should be rejected by the REST API.' );
	}

	/**
	 * Test each setting's REST API schema matches its default.
	 *
	 * @dataProvider data_setting_schema_types
	 *
	 * @param string $setting Setting name.
	 * @param string $type    Expected schema type.
	 */
	public function test_setting_schema_types( $setting, $type ) {
		$properties = Settings\get_rest_schema_properties();

		$this->assertArrayHasKey( $setting, $properties, 'The setting should have a schema.' );
		$this->assertSame( $type, $properties[ $setting ]['type'], 'The schema should have the setting\'s type.' );
	}

	/**
	 * Data provider for test_setting_schema_types.
	 *
	 * @return array[] Test data.
	 */
	public function data_setting_schema_types() {
		$types = array(
			'string'  => 'string',
			'boolean' => 'boolean',
			'integer' => 'integer',
			'array'   => 'array',
			'object'  => 'object',
		);

		$data = array();

		foreach ( Settings\get_default_settings() as $setting => $default ) {
			$type = gettype( $default );

			if ( 'array' === $type ) {
				// Lists of names are arrays, text keyed by name is an object.
				$type = in_array( $setting, array( 'noindex_post_types', 'noindex_taxonomies', 'noindex_post_type_archives' ), true ) ? 'array' : 'object';
			}

			$data[ $setting ] = array( $setting, $types[ $type ] );
		}

		return $data;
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
	 * Test the home page title falls back to its default template.
	 *
	 * The default is the site's title, the page of the front page being
	 * viewed, and the site's tagline. It is not stored: a site that has not
	 * written a title of its own is given the default, so it follows a change
	 * to the site's title or tagline.
	 *
	 * @dataProvider data_get_home_title
	 *
	 * @param mixed  $option   Stored option value, null if not stored.
	 * @param string $expected Expected home page title template.
	 */
	public function test_get_home_title( $option, $expected ) {
		if ( null !== $option ) {
			update_option( 'very_basic_seo', $option );
		}

		$this->assertSame( $expected, Settings\get_home_title() );
	}

	/**
	 * Data provider for test_get_home_title.
	 *
	 * @return array[] Test data.
	 */
	public function data_get_home_title() {
		$default = '%%sitename%% %%sep%% %%page%% %%sep%% %%sitedesc%%';

		return array(
			'not stored' => array( null, $default ),
			'empty'      => array( array( 'home_title' => '' ), $default ),
			'whitespace' => array( array( 'home_title' => '  ' ), $default ),
			'stored'     => array( array( 'home_title' => 'A home page title' ), 'A home page title' ),
			'a template' => array( array( 'home_title' => '%%sitename%% %%sep%% %%page%%' ), '%%sitename%% %%sep%% %%page%%' ),
		);
	}

	/**
	 * Test the home page title is sanitized as a title template.
	 *
	 * Titles are a single line, and the percent encoded characters of a
	 * placeholder survive.
	 *
	 * @dataProvider data_home_title_sanitized
	 *
	 * @param mixed  $value    The home page title submitted.
	 * @param string $expected Expected stored value.
	 */
	public function test_home_title_sanitized( $value, $expected ) {
		update_option( 'very_basic_seo', array( 'home_title' => $value ) );

		$this->assertSame( $expected, get_option( 'very_basic_seo' )['home_title'] );
	}

	/**
	 * Data provider for test_home_title_sanitized.
	 *
	 * @return array[] Test data.
	 */
	public function data_home_title_sanitized() {
		return array(
			'plain text'    => array( 'A home page title', 'A home page title' ),
			'placeholders'  => array( '%%sitename%% %%sep%% %%sitedesc%%', '%%sitename%% %%sep%% %%sitedesc%%' ),
			'HTML removed'  => array( '<em>A</em> title', 'A title' ),
			'a single line' => array( "Line one.\nLine two.", 'Line one. Line two.' ),
			'trimmed'       => array( '  A title  ', 'A title' ),
			'a non-string'  => array( array( 'value' ), '' ),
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
			'plain text'                       => array( array( 'home_description' => 'A description.' ), array( 'home_description' => 'A description.' ) ),
			'HTML removed'                     => array( array( 'home_description' => '<p>A <strong>bold</strong> description.</p>' ), array( 'home_description' => 'A bold description.' ) ),
			'line breaks kept'                 => array( array( 'home_description' => "  Line one.\nLine two.  " ), array( 'home_description' => "Line one.\nLine two." ) ),
			'unknown removed'                  => array(
				array(
					'home_description' => 'A description.',
					'unknown'          => 'value',
				),
				array( 'home_description' => 'A description.' ),
			),
			'non-string'                       => array( array( 'home_description' => array( 'value' ) ), array( 'home_description' => '' ) ),
			'not an array'                     => array( 'a string', array( 'home_description' => '' ) ),
			'checkboxes on'                    => array(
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
			'checkboxes off'                   => array(
				array(
					'noindex_date_archives'        => '0',
					'noindex_author_archives'      => false,
					'noindex_post_format_archives' => '',
				),
				array(),
			),
			'checkboxes unset'                 => array( array( 'home_description' => 'A description.' ), array( 'home_description' => 'A description.' ) ),
			'post types'                       => array(
				array( 'noindex_post_types' => array( 'page', 'post' ) ),
				array( 'noindex_post_types' => array( 'post', 'page' ) ),
			),
			'post types, unsupported removed'  => array(
				array( 'noindex_post_types' => array( 'post', 'attachment', 'revision', 'unregistered', array( 'page' ), 1 ) ),
				array( 'noindex_post_types' => array( 'post' ) ),
			),
			'post types, not an array'         => array( array( 'noindex_post_types' => 'post' ), array() ),
			'post type archives'               => array(
				array( 'noindex_post_type_archives' => array( 'vbs_settings_arch' ) ),
				array( 'noindex_post_type_archives' => array( 'vbs_settings_arch' ) ),
			),
			'post type archives, without an archive removed' => array(
				array( 'noindex_post_type_archives' => array( 'vbs_settings_arch', 'post', 'page', 'unregistered' ) ),
				array( 'noindex_post_type_archives' => array( 'vbs_settings_arch' ) ),
			),
			'title separator'                  => array( array( 'title_separator' => '—' ), array( 'title_separator' => '—' ) ),
			'title separator, unknown'         => array( array( 'title_separator' => '%' ), array() ),
			'site represents'                  => array( array( 'site_represents' => 'person' ), array( 'site_represents' => 'person' ) ),
			'site represents, unknown'         => array( array( 'site_represents' => 'robot' ), array() ),
			'person user ID'                   => array( array( 'person_user_id' => '42' ), array( 'person_user_id' => 42 ) ),
			'person user ID, not a number'     => array( array( 'person_user_id' => 'twelve' ), array( 'person_user_id' => 0 ) ),
			'card type'                        => array( array( 'twitter_card_type' => 'summary_large_image' ), array( 'twitter_card_type' => 'summary_large_image' ) ),
			'card type, unknown'               => array( array( 'twitter_card_type' => 'player' ), array() ),
			'attachment ID'                    => array( array( 'organization_logo' => '42' ), array( 'organization_logo' => 42 ) ),
			'attachment ID, not a number'      => array( array( 'organization_logo' => 'twelve' ), array( 'organization_logo' => 0 ) ),
			'text map'                         => array(
				array( 'post_type_titles' => array( 'post' => '  A <strong>title</strong>  ' ) ),
				array( 'post_type_titles' => array( 'post' => 'A title' ) ),
			),
			'text map, empty removed'          => array(
				array(
					'post_type_titles' => array(
						'post' => '   ',
						'page' => 'A title',
					),
				),
				array( 'post_type_titles' => array( 'page' => 'A title' ) ),
			),
			'text map, unknown key removed'    => array(
				array(
					'post_type_titles' => array(
						'unregistered' => 'A title',
						'post'         => 'A post title',
					),
				),
				array( 'post_type_titles' => array( 'post' => 'A post title' ) ),
			),
			'text map, not an array'           => array( array( 'post_type_titles' => 'A title' ), array() ),
			'template tokens kept'             => array(
				array( 'post_type_descriptions' => array( 'post' => 'Read %%title%% on %%sitename%%, %%date%%.' ) ),
				array( 'post_type_descriptions' => array( 'post' => 'Read %%title%% on %%sitename%%, %%date%%.' ) ),
			),
			'home template tokens kept'        => array(
				array( 'home_description' => 'Welcome to %%sitename%% on %%date%%.' ),
				array( 'home_description' => 'Welcome to %%sitename%% on %%date%%.' ),
			),
			'title template is one line'       => array(
				array( 'post_type_titles' => array( 'post' => "%%title%%\n%%sep%%  %%sitename%%" ) ),
				array( 'post_type_titles' => array( 'post' => '%%title%% %%sep%% %%sitename%%' ) ),
			),
			'description keeps line breaks'    => array(
				array( 'post_type_descriptions' => array( 'post' => "Line one.\nLine two." ) ),
				array( 'post_type_descriptions' => array( 'post' => "Line one.\nLine two." ) ),
			),
			'social profiles'                  => array(
				array(
					'social_profiles' => array(
						'mastodon' => 'https://example.com/@example',
						'unknown'  => 'https://example.com/',
					),
				),
				array( 'social_profiles' => array( 'mastodon' => 'https://example.com/@example' ) ),
			),
			'share image'                      => array(
				array( 'post_type_share_images' => array( 'post' => '42' ) ),
				array( 'post_type_share_images' => array( 'post' => 42 ) ),
			),
			'share image, not a number'        => array(
				array( 'post_type_share_images' => array( 'post' => 'twelve' ) ),
				array(),
			),
			'share image, none removed'        => array(
				array(
					'post_type_share_images' => array(
						'post' => '0',
						'page' => '42',
					),
				),
				array( 'post_type_share_images' => array( 'page' => 42 ) ),
			),
			'share image, unknown key removed' => array(
				array(
					'post_type_share_images' => array(
						'unregistered' => '42',
						'post'         => '7',
					),
				),
				array( 'post_type_share_images' => array( 'post' => 7 ) ),
			),
			'share image, not an array'        => array( array( 'post_type_share_images' => '42' ), array() ),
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

		$processor = new \WP_HTML_Tag_Processor(
			get_echo(
				'PWCC\VeryBasicSEO\Settings\render_textarea_field',
				array(
					array(
						'label_for' => 'very_basic_seo_home_description',
						'setting'   => 'home_description',
					),
				)
			)
		);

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

		$this->assertTrue( $processor->next_tag( 'LABEL' ), 'The checkbox should be labelled.' );
		$this->assertSame( "very_basic_seo_{$setting}", $processor->get_attribute( 'for' ), 'The label should target the checkbox.' );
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

	/**
	 * Test the settings page's assets are enqueued on the admin assets hook.
	 */
	public function test_settings_assets_registered_on_admin_enqueue_scripts() {
		$this->assertSame( 10, has_action( 'admin_enqueue_scripts', 'PWCC\VeryBasicSEO\Settings\enqueue_settings_assets' ) );
	}

	/**
	 * Test the settings page's hook suffix matches the registered page's.
	 */
	public function test_settings_page_hook_suffix() {
		wp_set_current_user( self::$ids['administrator'] );

		$this->assertSame( Settings\register_settings_page(), Settings\get_settings_page_hook_suffix() );
	}

	/**
	 * Test package.json declares the settings page's capability.
	 *
	 * `@wordpress/build` takes the capability of a page from
	 * `wpPlugin.pages[0].capability` and bakes it into the page it generates,
	 * so it can not be read from `Settings\CAPABILITY` at build time. The
	 * build's documentation asks for the two to be matched by hand, which is
	 * what this pins.
	 *
	 * package.json is not part of an installed plugin, which is what the
	 * build branch is, so its absence passes.
	 */
	public function test_capability_declared_for_the_build() {
		$package_file = __DIR__ . '/../../../package.json';

		if ( ! file_exists( $package_file ) ) {
			$this->markTestSkipped( 'The plugin has no package.json.' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Fine for the tests.
		$package_data = json_decode( file_get_contents( $package_file ), true );
		$page         = $package_data['wpPlugin']['pages'][0];

		$this->assertSame( Settings\BOOT_PAGE_ID, $page['id'], 'The page of package.json should be the settings page.' );
		$this->assertSame( Settings\CAPABILITY, $page['capability'], 'The capability in package.json should be the capability the settings page is registered with.' );
	}

	/**
	 * Test the built page is generated with the settings page's capability.
	 *
	 * The page package.json's capability reaches is the one that takes over
	 * the whole screen, which enforces the capability itself because it
	 * renders outside the menu page callback flow. The plugin does not load
	 * it, see `Settings\get_boot_page_files()`, but it is shipped, so a build
	 * made against a stale package.json is worth catching.
	 */
	public function test_capability_matches_the_built_page() {
		$page_file = Editor\get_build_dir() . 'pages/' . Settings\BOOT_PAGE_ID . '/page.php';

		if ( ! file_exists( $page_file ) ) {
			$this->markTestSkipped( 'The settings page has not been built.' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Fine for the tests.
		$page = file_get_contents( $page_file );

		$this->assertStringContainsString(
			"current_user_can( '" . Settings\CAPABILITY . "' )",
			$page,
			'The built page should check the capability the settings page is registered with.'
		);
	}

	/**
	 * Test the script and styles are enqueued on the settings page.
	 */
	public function test_settings_assets_enqueued_on_settings_page() {
		if ( null === Editor\get_asset( Settings\ASSET_NAME ) ) {
			$this->markTestSkipped( 'The settings form assets have not been built.' );
		}

		Settings\enqueue_settings_assets( Settings\get_settings_page_hook_suffix() );

		$this->assertTrue( wp_script_is( Settings\ASSET_HANDLE, 'enqueued' ), 'The script should be enqueued.' );
		$this->assertTrue( wp_style_is( Settings\ASSET_HANDLE, 'enqueued' ), 'The styles should be enqueued.' );
		$this->assertSame( 'replace', wp_styles()->get_data( Settings\ASSET_HANDLE, 'rtl' ), 'The right to left stylesheet should replace them.' );
	}

	/**
	 * Test the script and styles are not enqueued on other admin pages.
	 */
	public function test_settings_assets_not_enqueued_on_other_pages() {
		// Styles and scripts enqueued by an earlier test are not reset.
		wp_dequeue_script( Settings\ASSET_HANDLE );
		wp_dequeue_style( Settings\ASSET_HANDLE );

		Settings\enqueue_settings_assets( 'options-general.php' );

		$this->assertFalse( wp_script_is( Settings\ASSET_HANDLE, 'enqueued' ), 'The script should not be enqueued.' );
		$this->assertFalse( wp_style_is( Settings\ASSET_HANDLE, 'enqueued' ), 'The styles should not be enqueued.' );
	}

	/**
	 * Test each tab registers its sections on its own settings page.
	 */
	public function test_tab_sections_registered() {
		global $wp_settings_sections;

		$this->go_to_settings_page();

		foreach ( array_keys( Settings\get_tabs() ) as $tab ) {
			$page = Settings\get_tab_page_slug( $tab );

			$this->assertArrayHasKey( $page, $wp_settings_sections, "The {$tab} tab should have sections." );
			$this->assertNotEmpty( $wp_settings_sections[ $page ], "The {$tab} tab should have sections." );
		}
	}

	/**
	 * Test the settings page renders a tab for each of its tabs.
	 *
	 * The first tab is the active one, each tab controls its own panel, and
	 * the tabs are links to their panel for when the script has not run.
	 */
	public function test_settings_page_renders_tabs() {
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );

		$rendered = array();
		while ( $processor->next_tag( array( 'class_name' => 'nav-tab' ) ) ) {
			$rendered[ (string) $processor->get_attribute( 'data-very-basic-seo-tab' ) ] = array(
				'id'       => $processor->get_attribute( 'id' ),
				'href'     => $processor->get_attribute( 'href' ),
				'role'     => $processor->get_attribute( 'role' ),
				'controls' => $processor->get_attribute( 'aria-controls' ),
				'selected' => $processor->get_attribute( 'aria-selected' ),
				'active'   => $processor->has_class( 'nav-tab-active' ),
			);
		}

		$tabs = Settings\get_tabs();

		$this->assertSameSets( array_keys( $tabs ), array_keys( $rendered ), 'Each tab should be rendered.' );

		$first = array_key_first( $tabs );

		foreach ( array_keys( $tabs ) as $tab ) {
			$panel_id = Settings\get_tab_panel_id( $tab );

			$this->assertSame( Settings\get_tab_link_id( $tab ), $rendered[ $tab ]['id'], "The {$tab} tab should have the ID its panel is labelled by." );
			$this->assertSame( 'tab', $rendered[ $tab ]['role'], "The {$tab} tab should be a tab." );
			$this->assertSame( $panel_id, $rendered[ $tab ]['controls'], "The {$tab} tab should control its panel." );
			$this->assertSame( "#{$panel_id}", $rendered[ $tab ]['href'], "The {$tab} tab should link to its panel." );
			$this->assertSame( $tab === $first, $rendered[ $tab ]['active'], 'Only the first tab should be active.' );
			$this->assertSame( $tab === $first ? 'true' : 'false', $rendered[ $tab ]['selected'], 'Only the first tab should be selected.' );
		}
	}

	/**
	 * Test the settings page renders a panel for each of its tabs.
	 */
	public function test_settings_page_renders_tab_panels() {
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );

		$rendered = array();
		while ( $processor->next_tag( array( 'class_name' => 'very-basic-seo-tab-panel' ) ) ) {
			$rendered[ (string) $processor->get_attribute( 'id' ) ] = array(
				'role'       => $processor->get_attribute( 'role' ),
				'labelledby' => $processor->get_attribute( 'aria-labelledby' ),
			);
		}

		$tabs = Settings\get_tabs();

		$this->assertSameSets(
			array_map( 'PWCC\VeryBasicSEO\Settings\get_tab_panel_id', array_keys( $tabs ) ),
			array_keys( $rendered ),
			'Each tab should have a panel.'
		);

		foreach ( array_keys( $tabs ) as $tab ) {
			$panel = $rendered[ Settings\get_tab_panel_id( $tab ) ];

			$this->assertSame( 'tabpanel', $panel['role'], "The {$tab} panel should be a tab panel." );
			$this->assertSame( Settings\get_tab_link_id( $tab ), $panel['labelledby'], "The {$tab} panel should be labelled by its tab." );
		}
	}

	/**
	 * Test the settings page notes the features that are not implemented.
	 *
	 * @dataProvider data_unimplemented_sections
	 *
	 * @param string $section_id ID of the section.
	 */
	public function test_settings_page_notes_unimplemented_sections( $section_id ) {
		$this->go_to_settings_page();

		$section = Settings\get_unimplemented_sections()[ $section_id ];
		$html    = get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' );

		$this->assertStringContainsString( esc_html( $section['title'] ), $html, 'The section should be rendered.' );
		$this->assertStringContainsString( esc_html( $section['note'] ), $html, 'The section should note what is not implemented.' );
	}

	/**
	 * Data provider for test_settings_page_notes_unimplemented_sections.
	 *
	 * @return array[] Test data.
	 */
	public function data_unimplemented_sections() {
		$data = array();

		foreach ( array_keys( Settings\get_unimplemented_sections() ) as $section_id ) {
			$data[ $section_id ] = array( $section_id );
		}

		return $data;
	}

	/**
	 * Test the settings page explains the settings shown in red.
	 */
	public function test_unimplemented_legend_rendered() {
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );

		$notes = 0;
		while ( $processor->next_tag( array( 'class_name' => 'very-basic-seo-not-implemented' ) ) ) {
			++$notes;
		}

		// The legend, and a note for each section that has no settings yet.
		$this->assertSame( 1 + count( Settings\get_unimplemented_sections() ), $notes, 'The page should explain the settings shown in red.' );
	}

	/**
	 * Test the rows of the fields that are not implemented are marked up.
	 */
	public function test_unimplemented_rows_marked_up() {
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );

		$rows = 0;
		while ( $processor->next_tag( array( 'class_name' => 'very-basic-seo-not-implemented-row' ) ) ) {
			$this->assertSame( 'TR', $processor->get_tag(), 'The class should be on the field row.' );
			++$rows;
		}

		$this->assertSame( $this->count_unimplemented_fields(), $rows, 'Each unimplemented field should have a marked up row.' );
	}

	/**
	 * Count the registered fields of features that are not implemented.
	 *
	 * @return int Number of fields.
	 */
	public function count_unimplemented_fields() {
		global $wp_settings_fields;

		$count = 0;

		foreach ( array_keys( Settings\get_tabs() ) as $tab ) {
			$page = Settings\get_tab_page_slug( $tab );

			foreach ( $wp_settings_fields[ $page ] ?? array() as $section ) {
				foreach ( $section as $field ) {
					if ( ! empty( $field['args']['unimplemented'] ) ) {
						++$count;
					}
				}
			}
		}

		return $count;
	}

	/**
	 * Test the settings page has a field for each setting.
	 *
	 * The page is a checklist of the plugin's features: a setting of a feature
	 * that is not implemented is still saved.
	 *
	 * @dataProvider data_settings_have_fields
	 *
	 * @param string $setting Setting name.
	 */
	public function test_settings_have_fields( $setting ) {
		register_taxonomy( 'vbs_settings_tax', 'post', array( 'public' => true ) );
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );

		$found = false;
		while ( $processor->next_tag() ) {
			$name = $processor->get_attribute( 'name' );

			if ( is_string( $name ) && str_starts_with( $name, "very_basic_seo[{$setting}]" ) ) {
				$found = true;
				break;
			}
		}

		$this->assertTrue( $found, "The settings page should have a field for the {$setting} setting." );
	}

	/**
	 * Data provider for test_settings_have_fields.
	 *
	 * @return array[] Test data.
	 */
	public function data_settings_have_fields() {
		$data = array();

		foreach ( array_keys( Settings\get_default_settings() ) as $setting ) {
			$data[ $setting ] = array( $setting );
		}

		return $data;
	}

	/**
	 * Test the fields that take placeholders render a variable picker.
	 *
	 * @dataProvider data_placeholder_pickers
	 *
	 * @param string $field   ID of the field's control.
	 * @param string $context Placeholder context of the field.
	 */
	public function test_placeholder_pickers( $field, $context ) {
		$this->go_to_settings_page();

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'PWCC\VeryBasicSEO\Settings\render_settings_page' ) );

		$toggle = null;
		while ( $processor->next_tag( array( 'class_name' => 'very-basic-seo-variables-toggle' ) ) ) {
			if ( $field === $processor->get_attribute( 'data-very-basic-seo-field' ) ) {
				$toggle = array(
					'controls' => $processor->get_attribute( 'aria-controls' ),
					'hidden'   => null !== $processor->get_attribute( 'hidden' ),
				);
				break;
			}
		}

		$this->assertIsArray( $toggle, "The {$field} field should have a variable picker." );
		$this->assertSame( "{$field}_variables", $toggle['controls'], 'The button should control the list.' );
		$this->assertTrue( $toggle['hidden'], 'The button should be hidden until the script shows it.' );

		$variables = array();
		while ( $processor->next_tag( array( 'class_name' => 'very-basic-seo-variable' ) ) ) {
			$variables[] = $processor->get_attribute( 'data-very-basic-seo-variable' );
		}

		$expected = array_map(
			'PWCC\VeryBasicSEO\Placeholders\get_token',
			array_keys( Placeholders\get_context_placeholders( $context ) )
		);

		$this->assertSame( $expected, array_slice( $variables, 0, count( $expected ) ), 'The list should hold the context\'s variables.' );
	}

	/**
	 * Data provider for test_placeholder_pickers.
	 *
	 * @return array[] Test data.
	 */
	public function data_placeholder_pickers() {
		return array(
			'home page description'   => array( 'very_basic_seo_home_description', 'home' ),
			'post type title'         => array( 'very_basic_seo_post_type_titles_post', 'post' ),
			'post type description'   => array( 'very_basic_seo_post_type_descriptions_post', 'post' ),
			'taxonomy title'          => array( 'very_basic_seo_taxonomy_titles_category', 'taxonomy' ),
			'date archive title'      => array( 'very_basic_seo_archive_titles_date', 'date' ),
			'author archive title'    => array( 'very_basic_seo_archive_titles_author', 'author' ),
			'post format title'       => array( 'very_basic_seo_archive_titles_post_format', 'post_format' ),
			'post format description' => array( 'very_basic_seo_archive_descriptions_post_format', 'post_format' ),
		);
	}

	/**
	 * Test the default post type title is built from the expected variables.
	 */
	public function test_default_post_type_title() {
		$this->assertSame(
			'%%title%% %%sep%% %%page%% %%sep%% %%sitename%%',
			Settings\get_default_post_type_title()
		);
	}

	/**
	 * Test a post type without a title of its own has the default.
	 *
	 * @dataProvider data_post_type_title_default
	 *
	 * @param mixed $titles The saved post type titles.
	 */
	public function test_post_type_title_default( $titles ) {
		if ( null !== $titles ) {
			$this->set_option( 'very_basic_seo', array( 'post_type_titles' => $titles ) );
		}

		$this->assertSame(
			Settings\get_default_post_type_title(),
			Settings\get_post_type_title( 'post' )
		);
	}

	/**
	 * Data provider for test_post_type_title_default.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_type_title_default() {
		return array(
			'nothing saved'           => array( null ),
			'no post types'           => array( array() ),
			'another post type'       => array( array( 'page' => 'A page title' ) ),
			'an empty title'          => array( array( 'post' => '' ) ),
			'a title of spaces'       => array( array( 'post' => '   ' ) ),
			'a title of a tab'        => array( array( 'post' => "\t" ) ),
			'titles are not an array' => array( 'A title' ),
		);
	}

	/**
	 * Test a post type with a title of its own has that title.
	 */
	public function test_post_type_title_saved() {
		$this->set_option(
			'very_basic_seo',
			array( 'post_type_titles' => array( 'post' => '%%title%% %%sep%% %%sitename%%' ) )
		);

		$this->assertSame(
			'%%title%% %%sep%% %%sitename%%',
			Settings\get_post_type_title( 'post' ),
			'The saved title should be used.'
		);
		$this->assertSame(
			Settings\get_default_post_type_title(),
			Settings\get_post_type_title( 'page' ),
			'A post type without a title of its own should have the default.'
		);
	}

	/**
	 * Test a post type title's field shows the title the post type has.
	 */
	public function test_post_type_title_field_value() {
		$this->set_option(
			'very_basic_seo',
			array( 'post_type_titles' => array( 'post' => 'A post title' ) )
		);

		$args = array(
			'setting' => 'post_type_titles',
			'key'     => 'post',
		);

		$this->assertSame( 'A post title', Settings\get_field_value( $args ), 'A saved title should be shown.' );

		$args['key'] = 'page';

		$this->assertSame(
			Settings\get_default_post_type_title(),
			Settings\get_field_value( $args ),
			'The default should be shown for a post type without a title of its own.'
		);
	}

	/**
	 * Test the default post type title is not saved.
	 */
	public function test_default_post_type_title_not_saved() {
		$sanitized = Settings\sanitize_settings(
			array(
				'post_type_titles' => array(
					'post' => Settings\get_default_post_type_title(),
					'page' => '%%title%% %%sep%% %%sitename%%',
				),
			)
		);

		$this->assertSameSetsWithIndex(
			array( 'page' => '%%title%% %%sep%% %%sitename%%' ),
			$sanitized['post_type_titles'],
			'Only the title that differs from the default should be saved.'
		);
	}

	/**
	 * Test a post type title that is the default once tidied is not saved.
	 */
	public function test_tidied_default_post_type_title_not_saved() {
		$sanitized = Settings\sanitize_settings(
			array(
				'post_type_titles' => array(
					'post' => "  %%title%%   %%sep%%\n%%page%%  %%sep%%  %%sitename%%  ",
				),
			)
		);

		$this->assertSame(
			array(),
			$sanitized['post_type_titles'],
			'The default should not be saved, however it is spaced.'
		);
	}

	/**
	 * Test the default post type description is the post's excerpt.
	 */
	public function test_default_post_type_description() {
		$this->assertSame( '%%excerpt%%', Settings\get_default_post_type_description() );
	}

	/**
	 * Test a post type without a description of its own has the default.
	 *
	 * @dataProvider data_post_type_title_default
	 *
	 * @param mixed $templates The saved post type descriptions.
	 */
	public function test_post_type_description_default( $templates ) {
		if ( null !== $templates ) {
			$this->set_option( 'very_basic_seo', array( 'post_type_descriptions' => $templates ) );
		}

		$this->assertSame(
			Settings\get_default_post_type_description(),
			Settings\get_post_type_description( 'post' )
		);
	}

	/**
	 * Test a post type with a description of its own has that description.
	 */
	public function test_post_type_description_saved() {
		$this->set_option(
			'very_basic_seo',
			array( 'post_type_descriptions' => array( 'post' => 'Read %%title%%.' ) )
		);

		$this->assertSame(
			'Read %%title%%.',
			Settings\get_post_type_description( 'post' ),
			'The saved description should be used.'
		);
		$this->assertSame(
			Settings\get_default_post_type_description(),
			Settings\get_post_type_description( 'page' ),
			'A post type without a description of its own should have the default.'
		);
	}

	/**
	 * Test a post type description's field shows the description it has.
	 */
	public function test_post_type_description_field_value() {
		$this->set_option(
			'very_basic_seo',
			array( 'post_type_descriptions' => array( 'post' => 'A post description' ) )
		);

		$args = array(
			'setting' => 'post_type_descriptions',
			'key'     => 'post',
		);

		$this->assertSame( 'A post description', Settings\get_field_value( $args ), 'A saved description should be shown.' );

		$args['key'] = 'page';

		$this->assertSame(
			Settings\get_default_post_type_description(),
			Settings\get_field_value( $args ),
			'The default should be shown for a post type without a description of its own.'
		);
	}

	/**
	 * Test the default post type description is not saved.
	 */
	public function test_default_post_type_description_not_saved() {
		$sanitized = Settings\sanitize_settings(
			array(
				'post_type_descriptions' => array(
					'post' => '  ' . Settings\get_default_post_type_description() . '  ',
					'page' => 'Read %%title%%.',
				),
			)
		);

		$this->assertSameSetsWithIndex(
			array( 'page' => 'Read %%title%%.' ),
			$sanitized['post_type_descriptions'],
			'Only the description that differs from the default should be saved.'
		);
	}

	/**
	 * Test the default taxonomy title is built from the expected variables.
	 */
	public function test_default_taxonomy_title() {
		$this->assertSame(
			'%%term_title%% %%sep%% %%page%% %%sep%% %%sitename%%',
			Settings\get_default_taxonomy_title()
		);
	}

	/**
	 * Test the default taxonomy description is the term's description.
	 */
	public function test_default_taxonomy_description() {
		$this->assertSame( '%%term_description%%', Settings\get_default_taxonomy_description() );
	}

	/**
	 * Test a taxonomy without templates of its own has the defaults.
	 *
	 * @dataProvider data_post_type_title_default
	 *
	 * @param mixed $templates The saved taxonomy templates.
	 */
	public function test_taxonomy_templates_default( $templates ) {
		if ( null !== $templates ) {
			$this->set_option(
				'very_basic_seo',
				array(
					'taxonomy_titles'       => $templates,
					'taxonomy_descriptions' => $templates,
				)
			);
		}

		$this->assertSame(
			Settings\get_default_taxonomy_title(),
			Settings\get_taxonomy_title( 'category' ),
			'The title should be the default.'
		);
		$this->assertSame(
			Settings\get_default_taxonomy_description(),
			Settings\get_taxonomy_description( 'category' ),
			'The description should be the default.'
		);
	}

	/**
	 * Test a taxonomy with templates of its own has those templates.
	 */
	public function test_taxonomy_templates_saved() {
		$this->set_option(
			'very_basic_seo',
			array(
				'taxonomy_titles'       => array( 'category' => '%%term_title%% %%sep%% %%sitename%% %%page%%' ),
				'taxonomy_descriptions' => array( 'category' => 'Posts about %%term_title%%.' ),
			)
		);

		$this->assertSame(
			'%%term_title%% %%sep%% %%sitename%% %%page%%',
			Settings\get_taxonomy_title( 'category' ),
			'The saved title should be used.'
		);
		$this->assertSame(
			'Posts about %%term_title%%.',
			Settings\get_taxonomy_description( 'category' ),
			'The saved description should be used.'
		);
		$this->assertSame(
			Settings\get_default_taxonomy_title(),
			Settings\get_taxonomy_title( 'post_tag' ),
			'A taxonomy without a title of its own should have the default.'
		);
	}

	/**
	 * Test a taxonomy's fields show the templates the taxonomy has.
	 */
	public function test_taxonomy_field_values() {
		$this->set_option(
			'very_basic_seo',
			array( 'taxonomy_titles' => array( 'category' => 'A category title' ) )
		);

		$args = array(
			'setting' => 'taxonomy_titles',
			'key'     => 'category',
		);

		$this->assertSame( 'A category title', Settings\get_field_value( $args ), 'A saved title should be shown.' );

		$args['key'] = 'post_tag';

		$this->assertSame(
			Settings\get_default_taxonomy_title(),
			Settings\get_field_value( $args ),
			'The default should be shown for a taxonomy without a title of its own.'
		);

		$this->assertSame(
			Settings\get_default_taxonomy_description(),
			Settings\get_field_value(
				array(
					'setting' => 'taxonomy_descriptions',
					'key'     => 'category',
				)
			),
			'The default description should be shown.'
		);
	}

	/**
	 * Test the default taxonomy templates are not saved.
	 */
	public function test_default_taxonomy_templates_not_saved() {
		$sanitized = Settings\sanitize_settings(
			array(
				'taxonomy_titles'       => array(
					'category' => '  ' . Settings\get_default_taxonomy_title() . '  ',
					'post_tag' => '%%term_title%%',
				),
				'taxonomy_descriptions' => array(
					'category' => Settings\get_default_taxonomy_description(),
					'post_tag' => 'Posts tagged %%term_title%%.',
				),
			)
		);

		$this->assertSameSetsWithIndex(
			array( 'post_tag' => '%%term_title%%' ),
			$sanitized['taxonomy_titles'],
			'Only the title that differs from the default should be saved.'
		);
		$this->assertSameSetsWithIndex(
			array( 'post_tag' => 'Posts tagged %%term_title%%.' ),
			$sanitized['taxonomy_descriptions'],
			'Only the description that differs from the default should be saved.'
		);
	}

	/**
	 * Test each archive's default title is built from the expected variables.
	 *
	 * @dataProvider data_default_archive_title
	 *
	 * @param string $key      The archive key.
	 * @param string $expected The expected default title.
	 */
	public function test_default_archive_title( $key, $expected ) {
		$this->assertSame( $expected, Settings\get_default_archive_title( $key ) );
	}

	/**
	 * Data provider for test_default_archive_title.
	 *
	 * @return array[] Test data.
	 */
	public function data_default_archive_title() {
		return array(
			'date'           => array( 'date', '%%date%% Archives %%sep%% %%page%% %%sep%% %%sitename%%' ),
			'author'         => array( 'author', '%%author%% Archives %%sep%% %%page%% %%sep%% %%sitename%%' ),
			'post format'    => array( 'post_format', '%%pf_plural%% Archives %%sep%% %%page%% %%sep%% %%sitename%%' ),
			'not an archive' => array( 'nonsense', '' ),
		);
	}

	/**
	 * Test each archive's default description is the archive's own text.
	 *
	 * @dataProvider data_default_archive_description
	 *
	 * @param string $key      The archive key.
	 * @param string $expected The expected default description.
	 */
	public function test_default_archive_description( $key, $expected ) {
		$this->assertSame( $expected, Settings\get_default_archive_description( $key ) );
	}

	/**
	 * Data provider for test_default_archive_description.
	 *
	 * @return array[] Test data.
	 */
	public function data_default_archive_description() {
		return array(
			'date'           => array( 'date', 'Posts from %%date%%' ),
			'author'         => array( 'author', '%%author_bio%%' ),
			'post format'    => array( 'post_format', '%%term_description%%' ),
			'not an archive' => array( 'nonsense', '' ),
		);
	}

	/**
	 * Test an archive without templates of its own has the defaults.
	 *
	 * @dataProvider data_post_type_title_default
	 *
	 * @param mixed $templates The saved archive templates.
	 */
	public function test_archive_templates_default( $templates ) {
		if ( null !== $templates ) {
			$this->set_option(
				'very_basic_seo',
				array(
					'archive_titles'       => $templates,
					'archive_descriptions' => $templates,
				)
			);
		}

		$this->assertSame(
			Settings\get_default_archive_title( 'date' ),
			Settings\get_archive_title( 'date' ),
			'The title should be the default.'
		);
		$this->assertSame(
			Settings\get_default_archive_description( 'author' ),
			Settings\get_archive_description( 'author' ),
			'The description should be the default.'
		);
		$this->assertSame(
			Settings\get_default_archive_description( 'date' ),
			Settings\get_archive_description( 'date' ),
			'A date archive should be described by its date.'
		);
	}

	/**
	 * Test an archive with templates of its own has those templates.
	 */
	public function test_archive_templates_saved() {
		$this->set_option(
			'very_basic_seo',
			array(
				'archive_titles'       => array( 'date' => 'Archive for %%date%%' ),
				'archive_descriptions' => array( 'date' => 'Posts from %%date%%.' ),
			)
		);

		$this->assertSame(
			'Archive for %%date%%',
			Settings\get_archive_title( 'date' ),
			'The saved title should be used.'
		);
		$this->assertSame(
			'Posts from %%date%%.',
			Settings\get_archive_description( 'date' ),
			'The saved description should be used.'
		);
		$this->assertSame(
			Settings\get_default_archive_title( 'author' ),
			Settings\get_archive_title( 'author' ),
			'An archive without a title of its own should have the default.'
		);
	}

	/**
	 * Test an archive's fields show the templates the archive has.
	 */
	public function test_archive_field_values() {
		$this->set_option(
			'very_basic_seo',
			array( 'archive_titles' => array( 'date' => 'A date title' ) )
		);

		$args = array(
			'setting' => 'archive_titles',
			'key'     => 'date',
		);

		$this->assertSame( 'A date title', Settings\get_field_value( $args ), 'A saved title should be shown.' );

		$args['key'] = 'author';

		$this->assertSame(
			Settings\get_default_archive_title( 'author' ),
			Settings\get_field_value( $args ),
			'The default should be shown for an archive without a title of its own.'
		);

		$this->assertSame(
			Settings\get_default_archive_description( 'post_format' ),
			Settings\get_field_value(
				array(
					'setting' => 'archive_descriptions',
					'key'     => 'post_format',
				)
			),
			'The default description should be shown.'
		);
	}

	/**
	 * Test the default archive templates are not saved.
	 */
	public function test_default_archive_templates_not_saved() {
		$sanitized = Settings\sanitize_settings(
			array(
				'archive_titles'       => array(
					'date'        => '  ' . Settings\get_default_archive_title( 'date' ) . '  ',
					'author'      => Settings\get_default_archive_title( 'author' ),
					'post_format' => '%%term_title%%',
				),
				'archive_descriptions' => array(
					'date'        => Settings\get_default_archive_description( 'date' ),
					'author'      => Settings\get_default_archive_description( 'author' ),
					'post_format' => 'Posts in the %%term_title%% format.',
				),
			)
		);

		$this->assertSameSetsWithIndex(
			array( 'post_format' => '%%term_title%%' ),
			$sanitized['archive_titles'],
			'Only the title that differs from the default should be saved.'
		);
		$this->assertSameSetsWithIndex(
			array( 'post_format' => 'Posts in the %%term_title%% format.' ),
			$sanitized['archive_descriptions'],
			'Only the description that differs from the default should be saved.'
		);
	}

	/**
	 * Test an archive's default title is not saved for another archive.
	 */
	public function test_archive_defaults_are_their_own() {
		$sanitized = Settings\sanitize_settings(
			array(
				'archive_titles' => array(
					'date'   => Settings\get_default_archive_title( 'author' ),
					'author' => Settings\get_default_archive_title( 'date' ),
				),
			)
		);

		$this->assertSameSetsWithIndex(
			array(
				'date'   => Settings\get_default_archive_title( 'author' ),
				'author' => Settings\get_default_archive_title( 'date' ),
			),
			$sanitized['archive_titles'],
			'Another archive\'s default should be saved.'
		);
	}

	/**
	 * Test the settings of features that are not implemented are saved.
	 */
	public function test_unimplemented_settings_saved() {
		register_taxonomy( 'vbs_settings_tax', 'post', array( 'public' => true ) );

		update_option(
			'very_basic_seo',
			array(
				'title_separator'       => '—',
				'organization_name'     => 'Example Organisation',
				'organization_logo'     => '42',
				'opengraph'             => '1',
				'twitter_card_type'     => 'summary_large_image',
				'noindex_taxonomies'    => array( 'vbs_settings_tax' ),
				'post_type_titles'      => array( 'post' => 'A post title' ),
				'taxonomy_descriptions' => array( 'vbs_settings_tax' => 'A taxonomy description' ),
				'archive_titles'        => array( 'author' => 'An author title' ),
				'social_profiles'       => array( 'mastodon' => 'https://example.com/@example' ),
			)
		);

		$settings = Settings\get_all_settings();

		$this->assertSame( '—', $settings['title_separator'], 'The title separator should be saved.' );
		$this->assertSame( 'Example Organisation', $settings['organization_name'], 'The organisation name should be saved.' );
		$this->assertSame( 42, $settings['organization_logo'], 'The organisation logo should be saved.' );
		$this->assertTrue( $settings['opengraph'], 'The Open Graph setting should be saved.' );
		$this->assertSame( 'summary_large_image', $settings['twitter_card_type'], 'The card type should be saved.' );
		$this->assertSameSets( array( 'vbs_settings_tax' ), $settings['noindex_taxonomies'], 'The hidden taxonomies should be saved.' );
		$this->assertSameSetsWithIndex( array( 'post' => 'A post title' ), $settings['post_type_titles'], 'The post type title should be saved.' );
		$this->assertSameSetsWithIndex( array( 'vbs_settings_tax' => 'A taxonomy description' ), $settings['taxonomy_descriptions'], 'The taxonomy description should be saved.' );
		$this->assertSameSetsWithIndex( array( 'author' => 'An author title' ), $settings['archive_titles'], 'The archive title should be saved.' );
		$this->assertSameSetsWithIndex( array( 'mastodon' => 'https://example.com/@example' ), $settings['social_profiles'], 'The social profile should be saved.' );
	}

	/**
	 * Test what a site can represent.
	 */
	public function test_site_representations() {
		$this->assertSame( array( 'organization', 'person' ), array_keys( Settings\get_site_representations() ) );
	}

	/**
	 * Test a site represents an organisation until it is told otherwise.
	 */
	public function test_site_represents_an_organisation_by_default() {
		$this->assertSame( 'organization', Settings\get_setting( 'site_represents' ) );
		$this->assertSame( 0, Settings\get_setting( 'person_user_id' ) );
		$this->assertFalse( Settings\get_represented_user() );
	}

	/**
	 * Test the user a site represents.
	 */
	public function test_represented_user() {
		update_option(
			'very_basic_seo',
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['editor'],
			)
		);

		$user = Settings\get_represented_user();

		$this->assertInstanceOf( 'WP_User', $user );
		$this->assertSame( self::$ids['editor'], $user->ID );
	}

	/**
	 * Test no user represents a site that represents an organisation.
	 *
	 * The setting is kept, so the user comes back when the site is set to
	 * represent a person again.
	 */
	public function test_represented_user_of_an_organisation() {
		update_option(
			'very_basic_seo',
			array(
				'site_represents' => 'organization',
				'person_user_id'  => self::$ids['editor'],
			)
		);

		$this->assertFalse( Settings\get_represented_user() );
		$this->assertSame( self::$ids['editor'], Settings\get_setting( 'person_user_id' ) );
	}

	/**
	 * Test a user who no longer exists represents nobody.
	 */
	public function test_represented_user_who_is_gone() {
		update_option(
			'very_basic_seo',
			array(
				'site_represents' => 'person',
				'person_user_id'  => 999999,
			)
		);

		$this->assertFalse( Settings\get_represented_user() );
	}

	/**
	 * Test the posts of a deleted user name the user representing the site.
	 */
	public function test_deleted_user_is_replaced_by_the_user_taking_their_posts() {
		$going = self::factory()->user->create( array( 'role' => 'author' ) );

		update_option(
			'very_basic_seo',
			array(
				'site_represents' => 'person',
				'person_user_id'  => $going,
			)
		);

		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $going, self::$ids['editor'] );

		$this->assertSame( self::$ids['editor'], Settings\get_setting( 'person_user_id' ) );
	}

	/**
	 * Test a deleted user whose posts go too leaves the site representing nobody.
	 */
	public function test_deleted_user_without_a_replacement() {
		$going = self::factory()->user->create( array( 'role' => 'author' ) );

		update_option(
			'very_basic_seo',
			array(
				'site_represents' => 'person',
				'person_user_id'  => $going,
			)
		);

		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $going );

		$this->assertSame( 0, Settings\get_setting( 'person_user_id' ) );
		$this->assertFalse( Settings\get_represented_user() );
	}

	/**
	 * Test deleting another user leaves the setting alone.
	 */
	public function test_deleting_another_user() {
		$going = self::factory()->user->create( array( 'role' => 'author' ) );

		update_option(
			'very_basic_seo',
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['editor'],
			)
		);

		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $going, self::$ids['administrator'] );

		$this->assertSame( self::$ids['editor'], Settings\get_setting( 'person_user_id' ) );
	}

	/**
	 * Test the settings page offers every user the site can represent.
	 */
	public function test_user_field_is_rendered() {
		ob_start();
		Settings\render_user_field(
			array(
				'label_for' => 'very_basic_seo_person_user_id',
				'setting'   => 'person_user_id',
			)
		);
		$rendered = ob_get_clean();

		// `wp_dropdown_users()` writes its attributes in single quotes.
		$this->assertStringContainsString( "name='very_basic_seo[person_user_id]'", $rendered, 'The field should store the setting.' );
		$this->assertStringContainsString( "id='very_basic_seo_person_user_id'", $rendered, 'The field should carry its ID.' );
		$this->assertStringContainsString( "value='0'", $rendered, 'The field should offer no user at all.' );
		$this->assertStringContainsString( "value='" . self::$ids['editor'] . "'", $rendered, 'The field should offer each user.' );
	}

	/**
	 * Test the fields of each representation carry the class the script reads.
	 *
	 * @dataProvider data_representation_field_classes
	 *
	 * @param string $field          ID of the field.
	 * @param string $representation Representation the field belongs to.
	 */
	public function test_representation_field_classes( $field, $representation ) {
		wp_set_current_user( self::$ids['administrator'] );

		set_current_screen( 'options-general' );
		Settings\register_settings_fields();

		$fields = $GLOBALS['wp_settings_fields'][ Settings\get_tab_page_slug( 'general' ) ]['very_basic_seo_knowledge_graph'];

		$this->assertArrayHasKey( $field, $fields, 'The field should be registered.' );
		$this->assertStringContainsString(
			'very-basic-seo-represents-' . $representation,
			$fields[ $field ]['args']['class'],
			'The field should carry the class of its representation.'
		);
	}

	/**
	 * Data provider for test_representation_field_classes.
	 *
	 * @return array[] Test data.
	 */
	public function data_representation_field_classes() {
		return array(
			'the person' => array( 'very_basic_seo_person_user_id', 'person' ),
			'the name'   => array( 'very_basic_seo_organization_name', 'organization' ),
			'the logo'   => array( 'very_basic_seo_organization_logo', 'organization' ),
		);
	}

	/**
	 * Test a field keeps the classes it already carries.
	 */
	public function test_representation_keeps_other_classes() {
		$args = Settings\represents( array( 'class' => 'an-existing-class' ), 'person' );

		$this->assertSame( 'an-existing-class very-basic-seo-represents-person', $args['class'] );
	}

	/**
	 * Test which note the Social tab is rendered with.
	 *
	 * Both notes are always rendered: the script chooses between them as the
	 * settings are changed, and each is hidden unless the saved settings call
	 * for it, which is what is left without the script.
	 *
	 * @dataProvider data_represented_person_notices
	 *
	 * @param string $represents What the site represents.
	 * @param bool   $with_user  Whether a user is chosen.
	 * @param string $shown      Class of the note that is shown, empty for neither.
	 */
	public function test_represented_person_notices( $represents, $with_user, $shown ) {
		update_option(
			'very_basic_seo',
			array(
				'site_represents' => $represents,
				'person_user_id'  => $with_user ? self::$ids['editor'] : 0,
			)
		);

		ob_start();
		Settings\render_represented_person_notice();
		$rendered = ob_get_clean();

		foreach ( array( 'very-basic-seo-person-notice', 'very-basic-seo-no-person-notice' ) as $class ) {
			$this->assertStringContainsString( $class, $rendered, "The {$class} note should be rendered." );

			$note = $this->get_rendered_note( $rendered, $class );

			if ( $class === $shown ) {
				$this->assertStringNotContainsString( 'hidden', $note, "The {$class} note should be shown." );
			} else {
				$this->assertStringContainsString( 'hidden', $note, "The {$class} note should be hidden." );
			}
		}
	}

	/**
	 * Data provider for test_represented_person_notices.
	 *
	 * @return array[] Test data.
	 */
	public function data_represented_person_notices() {
		return array(
			'a person with a user'           => array( 'person', true, 'very-basic-seo-person-notice' ),
			'a person without a user'        => array( 'person', false, 'very-basic-seo-no-person-notice' ),
			'an organisation'                => array( 'organization', false, '' ),

			// The user is kept, so the note the script shows describes them.
			'an organisation keeping a user' => array( 'organization', true, '' ),
		);
	}

	/**
	 * Get one note of the rendered markup, up to the end of its opening tag.
	 *
	 * @param string $rendered   The rendered notes.
	 * @param string $note_class Class of the note to read.
	 * @return string The note's opening tag.
	 */
	public function get_rendered_note( $rendered, $note_class ) {
		$start = strpos( $rendered, $note_class );
		$end   = strpos( $rendered, '>', $start );

		return substr( $rendered, $start, $end - $start );
	}

	/**
	 * Test the note names the user and links to their profile.
	 */
	public function test_represented_person_notice_names_the_user() {
		update_option(
			'very_basic_seo',
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['editor'],
			)
		);

		ob_start();
		Settings\render_represented_person_notice();
		$rendered = ob_get_clean();

		$this->assertStringContainsString( get_userdata( self::$ids['editor'] )->display_name, $rendered, 'The note should name the user.' );
		$this->assertStringContainsString( 'user_id=' . self::$ids['editor'], $rendered, 'The note should link to their profile.' );
		$this->assertStringContainsString( 'data-user-link=', $rendered, 'The note should carry the link template the script rebuilds from.' );
	}

	/**
	 * Test the link to a user's profile screen.
	 *
	 * `user-edit.php` serves a user their own profile as readily as anyone
	 * else's, so one link template serves every user.
	 */
	public function test_represented_user_link() {
		$this->assertSame(
			admin_url( 'user-edit.php?user_id=' . self::$ids['editor'] ),
			Settings\get_represented_user_link( self::$ids['editor'] )
		);

		$this->assertSame( '', Settings\get_represented_user_link( 0 ) );
	}
}
