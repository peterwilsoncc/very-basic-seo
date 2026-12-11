<?php
/**
 * Test the entity fields.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Editor;
use PWCC\VeryBasicSEO\Fields;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;
use WP_View_Config_Data;

/**
 * Test the entity fields.
 *
 * The fields are what the post settings sidebar is built from in WordPress
 * 7.2 and later. The half of each field that is plain data is declared in
 * inc/fields.php and tested here; the half that is JavaScript is in
 * src/editor/entity-fields.js.
 *
 * Most of what the file does is plain data and is tested on every supported
 * version of WordPress. The tests that need the Entity Fields API itself, or
 * the view configuration object the form is filtered through, skip where
 * WordPress does not have them.
 */
class Test_Fields extends Test_Case {

	/**
	 * Tear down each test.
	 */
	public function tear_down() {
		if ( function_exists( 'wp_deregister_script_module' ) ) {
			wp_dequeue_script_module( Fields\SCRIPT_MODULE );
			wp_deregister_script_module( Fields\SCRIPT_MODULE );
		}

		parent::tear_down();
	}

	/**
	 * Test each field's id is the setting's name, prefixed.
	 *
	 * @dataProvider data_field_id
	 *
	 * @param string $setting Name of the setting.
	 * @param string $expected Expected field id.
	 */
	public function test_field_id( $setting, $expected ) {
		$this->assertSame( $expected, Fields\get_field_id( $setting ) );
	}

	/**
	 * Data provider for test_field_id.
	 *
	 * @return array[] Test data.
	 */
	public function data_field_id() {
		return array(
			'a setting'         => array( 'og_title', 'very_basic_seo_og_title' ),
			'a row of the form' => array( 'search', 'very_basic_seo_search' ),
			'an empty name'     => array( '', 'very_basic_seo_' ),
		);
	}

	/**
	 * Test a field is declared for each of the post's settings.
	 */
	public function test_fields_declared_for_each_setting() {
		$expected = array(
			'very_basic_seo_title',
			'very_basic_seo_description',
			'very_basic_seo_robots',
			'very_basic_seo_og_image',
			'very_basic_seo_og_title',
			'very_basic_seo_og_description',
			'very_basic_seo_twitter_card',
			'very_basic_seo_twitter_image',
			'very_basic_seo_twitter_title',
			'very_basic_seo_twitter_description',
			'very_basic_seo_schema_type',
		);

		$this->assertSameSets( $expected, wp_list_pluck( Fields\get_fields( 'post' ), 'id' ) );
	}

	/**
	 * Test every field is labelled, typed, and neither sorted nor filtered by.
	 *
	 * The values are templates, or settings a post mostly leaves on the
	 * default, so none of them is worth sorting a list of posts by.
	 */
	public function test_fields_are_not_sorted_or_filtered_by() {
		foreach ( Fields\get_fields( 'post' ) as $field ) {
			$this->assertArrayHasKey( 'label', $field, "The {$field['id']} field should be labelled." );
			$this->assertArrayHasKey( 'type', $field, "The {$field['id']} field should have a type." );
			$this->assertFalse( $field['enableSorting'], "The {$field['id']} field should not be sorted by." );
			$this->assertFalse( $field['filterBy'], "The {$field['id']} field should not be filtered by." );
		}
	}

	/**
	 * Test the robots field offers the post type's setting as the default.
	 *
	 * @dataProvider data_robots_elements
	 *
	 * @param string[] $noindexed Post types hidden from search results.
	 * @param string   $expected  Expected label of the default.
	 */
	public function test_robots_elements( $noindexed, $expected ) {
		$this->set_settings( array( 'noindex_post_types' => $noindexed ) );

		$elements = Fields\get_robots_elements( 'post' );

		$this->assertSame(
			array( Fields\DEFAULT_VALUE, 'index', 'noindex' ),
			wp_list_pluck( $elements, 'value' ),
			'The default should be offered ahead of the settings themselves.'
		);
		$this->assertSame( $expected, $elements[0]['label'], 'The default should name the post type setting.' );
	}

	/**
	 * Data provider for test_robots_elements.
	 *
	 * @return array[] Test data.
	 */
	public function data_robots_elements() {
		return array(
			'shown in search results'    => array( array(), 'Default (shown in search results)' ),
			'another post type hidden'   => array( array( 'page' ), 'Default (shown in search results)' ),
			'hidden from search results' => array( array( 'post' ), 'Default (hidden from search results)' ),
		);
	}

	/**
	 * Test the post type's own setting is the robots default.
	 *
	 * The label is built from `Robots\get_post_type_robots()`, which is what
	 * a post left on its default is treated as.
	 */
	public function test_robots_elements_follow_the_post_type() {
		$this->set_settings( array( 'noindex_post_types' => array( 'page' ) ) );

		$this->assertSame( 'noindex', Robots\get_post_type_robots( 'page' ) );
		$this->assertSame(
			'Default (hidden from search results)',
			Fields\get_robots_elements( 'page' )[0]['label']
		);
	}

	/**
	 * Test the default of a field is offered ahead of its options.
	 *
	 * @dataProvider data_elements_with_default
	 *
	 * @param string[] $options  Labels of the options, keyed by value.
	 * @param string   $fallback Label of the option the default comes to.
	 * @param array[]  $expected Expected elements.
	 */
	public function test_elements_with_default( $options, $fallback, $expected ) {
		$this->assertSame( $expected, Fields\get_elements_with_default( $options, $fallback ) );
	}

	/**
	 * Data provider for test_elements_with_default.
	 *
	 * @return array[] Test data.
	 */
	public function data_elements_with_default() {
		return array(
			'a known fallback'    => array(
				array( 'summary' => 'Summary' ),
				'Summary',
				array(
					array(
						'value' => 'default',
						'label' => 'Default (Summary)',
					),
					array(
						'value' => 'summary',
						'label' => 'Summary',
					),
				),
			),
			'an unknown fallback' => array(
				array( 'summary' => 'Summary' ),
				'',
				array(
					array(
						'value' => 'default',
						'label' => 'Default',
					),
					array(
						'value' => 'summary',
						'label' => 'Summary',
					),
				),
			),
			'no options'          => array(
				array(),
				'',
				array(
					array(
						'value' => 'default',
						'label' => 'Default',
					),
				),
			),
			'a numeric value'     => array(
				array( 7 => 'Seven' ),
				'Seven',
				array(
					array(
						'value' => 'default',
						'label' => 'Default (Seven)',
					),
					array(
						'value' => '7',
						'label' => 'Seven',
					),
				),
			),
		);
	}

	/**
	 * Test the card field offers the setting's card as the default.
	 */
	public function test_card_elements() {
		$this->set_settings( array( 'twitter_card_type' => 'summary_large_image' ) );

		$elements = Fields\get_card_elements();

		$this->assertSame(
			array_merge( array( Fields\DEFAULT_VALUE ), array_keys( Settings\get_twitter_card_types() ) ),
			wp_list_pluck( $elements, 'value' ),
			'Every card should be offered, behind the default.'
		);
		$this->assertSame( 'Default (Summary with large image)', $elements[0]['label'] );
	}

	/**
	 * Test the card default is offered unnamed where the setting names no card.
	 *
	 * The setting is sanitized to a card the plugin offers, so this is the
	 * state of a setting stored by a version that offered another one.
	 */
	public function test_card_elements_with_an_unknown_card() {
		$this->set_settings( array( 'twitter_card_type' => 'player' ) );

		$this->assertSame( 'Default', Fields\get_card_elements()[0]['label'] );
	}

	/**
	 * Test the structured data field offers the post type's type as the default.
	 *
	 * @dataProvider data_schema_elements
	 *
	 * @param string $post_type Post type name.
	 * @param array  $settings  Settings to store.
	 * @param string $expected  Expected label of the default.
	 */
	public function test_schema_elements( $post_type, $settings, $expected ) {
		$this->set_settings( $settings );

		$elements = Fields\get_schema_elements( $post_type );

		$this->assertSame(
			array_merge( array( Fields\DEFAULT_VALUE ), array_keys( Settings\get_schema_types() ) ),
			wp_list_pluck( $elements, 'value' ),
			'Every type should be offered, behind the default.'
		);
		$this->assertSame( $expected, $elements[0]['label'] );
	}

	/**
	 * Data provider for test_schema_elements.
	 *
	 * @return array[] Test data.
	 */
	public function data_schema_elements() {
		return array(
			'the default of a post' => array( 'post', array(), 'Default (Blog entry)' ),
			'the default of a page' => array( 'page', array(), 'Default (Web page)' ),
			'a post type setting'   => array(
				'post',
				array( 'post_type_schema_types' => array( 'post' => 'NewsArticle' ) ),
				'Default (News article)',
			),
		);
	}

	/**
	 * Test the form of each supported post type is filtered.
	 */
	public function test_form_filters_added() {
		Fields\add_form_filters();

		foreach ( Robots\get_supported_post_types() as $post_type ) {
			$this->assertSame(
				10,
				has_filter( "get_entity_view_config_posttype_{$post_type}", 'PWCC\VeryBasicSEO\Fields\filter_view_config' ),
				"The form of the {$post_type} post type should be filtered."
			);
		}
	}

	/**
	 * Test a value that is not a view configuration is returned untouched.
	 *
	 * The filter is added on every supported version of WordPress, and the
	 * configuration object only exists in those that have the form.
	 *
	 * @dataProvider data_filter_view_config_leaves_other_values_alone
	 *
	 * @param mixed $value Value passed to the filter.
	 */
	public function test_filter_view_config_leaves_other_values_alone( $value ) {
		$this->assertSame( $value, Fields\filter_view_config( $value ) );
	}

	/**
	 * Data provider for test_filter_view_config_leaves_other_values_alone.
	 *
	 * @return array[] Test data.
	 */
	public function data_filter_view_config_leaves_other_values_alone() {
		return array(
			'null'           => array( null ),
			'an array'       => array( array( 'form' => array() ) ),
			'a string'       => array( 'form' ),
			'another object' => array( new \stdClass() ),
		);
	}

	/**
	 * Test the Search and Social rows are added to a post type's form.
	 */
	public function test_filter_view_config_adds_the_rows() {
		if ( ! class_exists( 'WP_View_Config_Data' ) ) {
			$this->markTestSkipped( 'WordPress has no view configuration.' );
		}

		$data = new WP_View_Config_Data( array( 'form' => array( 'fields' => array() ) ) );

		$config = Fields\filter_view_config( $data )->apply_filters( 'postType', 'very-basic-seo-not-a-post-type' );
		$rows   = wp_list_pluck( $config['form']['fields'], 'id' );

		$this->assertSameSets(
			array( Fields\get_field_id( 'search' ), Fields\get_field_id( 'social' ) ),
			$rows,
			'The form should be given a row for each group of settings.'
		);
	}

	/**
	 * Test each row opens the settings that are read together.
	 */
	public function test_filter_view_config_rows_hold_the_fields() {
		if ( ! class_exists( 'WP_View_Config_Data' ) ) {
			$this->markTestSkipped( 'WordPress has no view configuration.' );
		}

		$data = new WP_View_Config_Data( array( 'form' => array( 'fields' => array() ) ) );

		$config = Fields\filter_view_config( $data )->apply_filters( 'postType', 'very-basic-seo-not-a-post-type' );
		$rows   = array_combine( wp_list_pluck( $config['form']['fields'], 'id' ), $config['form']['fields'] );

		$search = $rows[ Fields\get_field_id( 'search' ) ];
		$this->assertSame( Fields\get_field_id( 'robots' ), $search['layout']['summary'], 'The Search row should be summarised by the robots setting.' );
		$this->assertSame(
			array(
				Fields\get_field_id( 'title' ),
				Fields\get_field_id( 'description' ),
				Fields\get_field_id( 'robots' ),
				Fields\get_field_id( 'schema_type' ),
			),
			$search['children'],
			'The Search row should hold the settings of a search result.'
		);

		$social = $rows[ Fields\get_field_id( 'social' ) ];
		$this->assertSame( Fields\get_field_id( 'og_image' ), $social['layout']['summary'], 'The Social row should be summarised by the share image.' );

		$card = end( $social['children'] );
		$this->assertSame( Fields\get_field_id( 'card' ), $card['id'], 'The card settings should be folded away under the Social row.' );
		$this->assertSame( 'details', $card['layout']['type'], 'The card settings should be folded away.' );
	}

	/**
	 * Test the script module is registered with its built source and version.
	 */
	public function test_script_module_registered() {
		if ( ! function_exists( 'wp_register_script_module' ) ) {
			$this->markTestSkipped( 'WordPress has no script modules.' );
		}

		$asset = Editor\get_asset( Fields\SCRIPT_NAME );

		if ( null === $asset ) {
			$this->markTestSkipped( 'The script module has not been built.' );
		}

		Fields\register_script_module();
		wp_enqueue_script_module( Fields\SCRIPT_MODULE );

		ob_start();
		wp_script_modules()->print_enqueued_script_modules();
		$printed = ob_get_clean();

		$this->assertStringContainsString(
			'build/entity-fields.module.js?ver=' . $asset['version'],
			$printed,
			'The built module should be printed with the version of its asset file.'
		);
	}

	/**
	 * Test nothing is registered where WordPress has no Entity Fields API.
	 */
	public function test_bootstrap_registers_nothing_without_the_api() {
		if ( Fields\is_supported() ) {
			$this->markTestSkipped( 'WordPress has the Entity Fields API.' );
		}

		Fields\bootstrap();

		$this->assertFalse( has_action( 'wp_entity_fields_api_init', 'PWCC\VeryBasicSEO\Fields\register_fields' ), 'No fields should be registered.' );
		$this->assertFalse( has_action( 'init', 'PWCC\VeryBasicSEO\Fields\add_form_filters' ), 'No form should be filtered.' );
	}
}
