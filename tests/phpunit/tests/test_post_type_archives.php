<?php
/**
 * Test the post type archive templates.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Placeholders;
use PWCC\VeryBasicSEO\Settings;

/**
 * Test the post type archive templates.
 *
 * A post type registered with `has_archive` has an archive of its own, which
 * the Archives tab gives a title and a meta description template. The
 * templates are keyed by post type, in settings of their own: `archive_titles`
 * is keyed by the archives WordPress has no post type for, and a post type is
 * free to be named `date`.
 *
 * The default title is the post type's plural name followed by `Archives`,
 * and the default description is the description the post type was
 * registered with, which is the only description WordPress holds for an
 * archive of them.
 */
class Test_Post_Type_Archives extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Create shared fixtures.
	 *
	 * Three posts, so the archive has a second page: the tests set two posts
	 * to a page.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		$factory->post->create_many( 3, array( 'post_type' => 'vbs_archive' ) );
	}

	/**
	 * Register post types used by the test class.
	 *
	 * Four post types, so the tests cover each way a post type does or does
	 * not have an archive of its own.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_archive',
			array(
				'public'      => true,
				'has_archive' => 'vbs-archives',
				'description' => 'Everything filed as an archive item.',
				'labels'      => array(
					'name'          => 'Archive items',
					'singular_name' => 'Archive item',
				),
			)
		);

		// An archive at the post type's own slug, and no description.
		register_post_type(
			'vbs_default',
			array(
				'public'      => true,
				'has_archive' => true,
				'labels'      => array(
					'name'          => 'Default items',
					'singular_name' => 'Default item',
				),
			)
		);

		// Public, but without an archive of its own.
		register_post_type(
			'vbs_no_archive',
			array(
				'public' => true,
			)
		);

		// An archive that can not be requested.
		register_post_type(
			'vbs_private',
			array(
				'public'      => false,
				'has_archive' => true,
			)
		);
	}

	/**
	 * Set the plugin's settings for the current test.
	 *
	 * @param array $settings Settings, keyed by setting name.
	 */
	public function set_settings( $settings ) {
		$this->set_option( 'very_basic_seo', $settings );
	}

	/**
	 * Replace the `{sitename}` token of an expected value.
	 *
	 * @param string $text The expected value.
	 * @return string The expected value, with the site's title in place.
	 */
	public function replace_sitename( $text ) {
		return str_replace( '{sitename}', (string) get_bloginfo( 'name' ), $text );
	}

	/**
	 * Test which post types have an archive the settings cover.
	 *
	 * @dataProvider data_archive_post_types
	 *
	 * @param string $post_type Post type name.
	 * @param bool   $expected  Whether the post type should have an archive.
	 */
	public function test_archive_post_types( $post_type, $expected ) {
		$post_types = Settings\get_archive_post_types();

		if ( $expected ) {
			$this->assertContains( $post_type, $post_types );
		} else {
			$this->assertNotContains( $post_type, $post_types );
		}
	}

	/**
	 * Data provider for test_archive_post_types.
	 *
	 * @return array[] Test data.
	 */
	public function data_archive_post_types() {
		return array(
			'an archive slug'                        => array( 'vbs_archive', true ),
			'has_archive true'                       => array( 'vbs_default', true ),
			'no archive'                             => array( 'vbs_no_archive', false ),
			'not publicly queryable'                 => array( 'vbs_private', false ),
			'posts, whose archive is the posts page' => array( 'post', false ),
			'pages'                                  => array( 'page', false ),
		);
	}

	/**
	 * Test the document title of a post type archive.
	 *
	 * @dataProvider data_document_title
	 *
	 * @param string $path     Path to request.
	 * @param array  $settings Settings for the test.
	 * @param string $expected Expected document title.
	 */
	public function test_document_title( $path, $settings, $expected ) {
		$this->set_settings( $settings );
		$this->go_to( home_url( $path ) );

		$this->assertTrue( is_post_type_archive(), 'The request should be a post type archive.' );
		$this->assertSame( $this->replace_sitename( $expected ), wp_get_document_title() );
	}

	/**
	 * Data provider for test_document_title.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title() {
		return array(
			'the default template'    => array(
				'/vbs-archives/',
				array(),
				'Archive items Archives - {sitename}',
			),
			'the second page'         => array(
				'/vbs-archives/page/2/',
				array(),
				'Archive items Archives - Page 2 - {sitename}',
			),
			'a template of its own'   => array(
				'/vbs-archives/',
				array( 'post_type_archive_titles' => array( 'vbs_archive' => 'Every %%pt_single%% on %%sitename%%' ) ),
				'Every Archive item on {sitename}',
			),
			'an empty template'       => array(
				'/vbs-archives/',
				array( 'post_type_archive_titles' => array( 'vbs_archive' => '' ) ),
				'Archive items Archives - {sitename}',
			),
			'another post type'       => array(
				'/vbs_default/',
				array( 'post_type_archive_titles' => array( 'vbs_archive' => 'The wrong archive' ) ),
				'Default items Archives - {sitename}',
			),
			'the post type separator' => array(
				'/vbs-archives/',
				array( 'title_separator' => '|' ),
				'Archive items Archives | {sitename}',
			),
		);
	}

	/**
	 * Test the meta description of a post type archive.
	 *
	 * @dataProvider data_meta_description
	 *
	 * @param string       $path     Path to request.
	 * @param array        $settings Settings for the test.
	 * @param string|false $expected Expected meta description, false for none.
	 */
	public function test_meta_description( $path, $settings, $expected ) {
		$this->set_settings( $settings );
		$this->go_to( home_url( $path ) );

		if ( is_string( $expected ) ) {
			$expected = $this->replace_sitename( $expected );
		}

		$this->assertTrue( is_post_type_archive(), 'The request should be a post type archive.' );
		$this->assertSame( $expected, $this->get_current_meta_description() );
	}

	/**
	 * Data provider for test_meta_description.
	 *
	 * @return array[] Test data.
	 */
	public function data_meta_description() {
		return array(
			'the post type description'    => array(
				'/vbs-archives/',
				array(),
				'Everything filed as an archive item.',
			),
			'a post type with none'        => array(
				'/vbs_default/',
				array(),
				false,
			),
			'a template of its own'        => array(
				'/vbs-archives/',
				array( 'post_type_archive_descriptions' => array( 'vbs_archive' => 'Browse the %%pt_plural%% on %%sitename%%.' ) ),
				'Browse the Archive items on {sitename}.',
			),
			'a template using the default' => array(
				'/vbs_default/',
				array( 'post_type_archive_descriptions' => array( 'vbs_default' => 'All our %%pt_plural%%.' ) ),
				'All our Default items.',
			),
			'an empty template'            => array(
				'/vbs-archives/',
				array( 'post_type_archive_descriptions' => array( 'vbs_archive' => '' ) ),
				'Everything filed as an archive item.',
			),
		);
	}

	/**
	 * Test the placeholders of the post type archive context.
	 *
	 * @dataProvider data_context_placeholders
	 *
	 * @param string $placeholder Placeholder name.
	 * @param bool   $expected    Whether the context should offer it.
	 */
	public function test_context_placeholders( $placeholder, $expected ) {
		$placeholders = array_keys( Placeholders\get_context_placeholders( 'post_type_archive' ) );

		if ( $expected ) {
			$this->assertContains( $placeholder, $placeholders );
		} else {
			$this->assertNotContains( $placeholder, $placeholders );
		}
	}

	/**
	 * Data provider for test_context_placeholders.
	 *
	 * @return array[] Test data.
	 */
	public function data_context_placeholders() {
		return array(
			'the post type description' => array( 'pt_description', true ),
			'the post type plural'      => array( 'pt_plural', true ),
			'the post type singular'    => array( 'pt_single', true ),
			'the site title'            => array( 'sitename', true ),
			'the page number'           => array( 'page', true ),
			'a post title'              => array( 'title', false ),
			'a term title'              => array( 'term_title', false ),
		);
	}

	/**
	 * Test the post type description placeholder belongs to its own context.
	 */
	public function test_post_type_description_not_in_the_post_context() {
		$this->assertArrayNotHasKey(
			'pt_description',
			Placeholders\get_context_placeholders( 'post' ),
			'A post is described by its excerpt, not by its post type.'
		);
	}

	/**
	 * Test the templates are sanitized against the post types with an archive.
	 */
	public function test_templates_sanitized() {
		$sanitized = Settings\sanitize_settings(
			array(
				'post_type_archive_titles'       => array(
					'vbs_archive'    => 'Archive items on %%sitename%%',
					'vbs_no_archive' => 'A post type without an archive',
					'vbs_default'    => Settings\get_default_post_type_archive_title(),
				),
				'post_type_archive_descriptions' => array(
					'vbs_archive' => '  Browse the archive items.  ',
				),
			)
		);

		$this->assertSame(
			array( 'vbs_archive' => 'Archive items on %%sitename%%' ),
			$sanitized['post_type_archive_titles'],
			'Only a post type with an archive should keep a template, and not one that is the default.'
		);
		$this->assertSame(
			array( 'vbs_archive' => 'Browse the archive items.' ),
			$sanitized['post_type_archive_descriptions'],
			'The description should be stored trimmed.'
		);
	}

	/**
	 * Test the share images are sanitized against the post types with an archive.
	 */
	public function test_share_images_sanitized() {
		$sanitized = Settings\sanitize_settings(
			array(
				'post_type_archive_share_images' => array(
					'vbs_archive'    => '42',
					'vbs_no_archive' => '7',
					'vbs_default'    => '0',
				),
			)
		);

		$this->assertSame(
			array( 'vbs_archive' => 42 ),
			$sanitized['post_type_archive_share_images'],
			'Only a post type with an archive should keep an image, and not one set to none.'
		);
	}

	/**
	 * Test an archive without an image of its own has none.
	 */
	public function test_share_image_default() {
		$this->assertSame( 0, Settings\get_post_type_archive_share_image( 'vbs_archive' ) );
	}

	/**
	 * Test the share image field is registered on the archives tab.
	 *
	 * The field has no placeholders, so it is not covered by
	 * test_settings_fields_registered().
	 */
	public function test_share_image_field_registered() {
		global $wp_settings_fields;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Settings\register_settings_fields();

		$fields = array();
		foreach ( $wp_settings_fields[ Settings\get_tab_page_slug( 'archives' ) ] ?? array() as $section ) {
			$fields += $section;
		}

		$field_id = 'very_basic_seo_post_type_archive_share_images_vbs_archive';

		$this->assertArrayHasKey( $field_id, $fields, 'The field should be registered.' );
		$this->assertArrayNotHasKey( 'unimplemented', $fields[ $field_id ]['args'], 'The field should not be marked as not implemented.' );
		$this->assertSame( 'post_type_archive_share_images', $fields[ $field_id ]['args']['setting'], 'The field should store the archive share images.' );
		$this->assertSame( 'vbs_archive', $fields[ $field_id ]['args']['key'], 'The field should be keyed by post type.' );
		$this->assertArrayNotHasKey( 'very_basic_seo_post_type_archive_share_images_vbs_no_archive', $fields, 'A post type without an archive should have no field.' );
	}

	/**
	 * Test the templates fall back to the defaults.
	 */
	public function test_templates_default() {
		$this->assertSame(
			'%%pt_plural%% Archives %%sep%% %%page%% %%sep%% %%sitename%%',
			Settings\get_post_type_archive_title( 'vbs_archive' ),
			'The default title should be the post type and its page.'
		);
		$this->assertSame(
			'%%pt_description%%',
			Settings\get_post_type_archive_description( 'vbs_archive' ),
			'The default description should be the post type\'s description.'
		);
	}

	/**
	 * Test the settings fields are registered on the archives tab.
	 *
	 * @dataProvider data_settings_fields_registered
	 *
	 * @param string $field_id ID of the field.
	 */
	public function test_settings_fields_registered( $field_id ) {
		global $wp_settings_fields;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Settings\register_settings_fields();

		$fields = array();
		foreach ( $wp_settings_fields[ Settings\get_tab_page_slug( 'archives' ) ] ?? array() as $section ) {
			$fields += $section;
		}

		$this->assertArrayHasKey( $field_id, $fields, 'The field should be registered.' );
		$this->assertArrayNotHasKey( 'unimplemented', $fields[ $field_id ]['args'], 'The field should not be marked as not implemented.' );
		$this->assertSame( 'post_type_archive', $fields[ $field_id ]['args']['placeholders'], 'The field should offer the archive placeholders.' );
	}

	/**
	 * Data provider for test_settings_fields_registered.
	 *
	 * @return array[] Test data.
	 */
	public function data_settings_fields_registered() {
		return array(
			'the title'       => array( 'very_basic_seo_post_type_archive_titles_vbs_archive' ),
			'the description' => array( 'very_basic_seo_post_type_archive_descriptions_vbs_archive' ),
		);
	}

	/**
	 * Test a post type without an archive has no fields.
	 */
	public function test_settings_fields_not_registered_without_an_archive() {
		global $wp_settings_fields;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Settings\register_settings_fields();

		$fields = array();
		foreach ( $wp_settings_fields[ Settings\get_tab_page_slug( 'archives' ) ] ?? array() as $section ) {
			$fields += $section;
		}

		$this->assertArrayNotHasKey( 'very_basic_seo_post_type_archive_titles_vbs_no_archive', $fields );
		$this->assertArrayNotHasKey( 'very_basic_seo_post_type_archive_titles_vbs_private', $fields );
	}
}
