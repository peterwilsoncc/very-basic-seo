<?php
/**
 * Very Basic SEO: Entity fields.
 *
 * From WordPress 7.2 the post settings sidebar is a form built from the
 * fields of the post type, and a plugin adds its settings by registering
 * fields rather than by rendering a panel. Each of the plugin's settings for
 * a post is registered here as a field of its own, and the form of each post
 * type is given rows for them, so they sit among the post's own settings:
 *
 * - Search: the title, the description, the robots setting and the
 *   Schema.org type.
 * - Social: the Open Graph image, title and description, with the settings
 *   of an X card folded away under them.
 *
 * A field is declared in two halves. The half that is plain data (its id,
 * label, type and options) is declared here. The half that is JavaScript
 * (how it reads and writes the post, and the control of the fields that need
 * one of their own) is in src/editor/entity-fields.js.
 *
 * WordPress before 7.2 has no fields to register: the plugin's settings are
 * in a modal there, see src/editor/seo-panel.js.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Fields;

use PWCC\VeryBasicSEO\Editor;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;
use WP_View_Config_Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Origin the fields are registered with, and prefix of their ids.
 *
 * @var string
 */
const ORIGIN = 'very-basic-seo';

/**
 * Id of the script module providing the JavaScript half of the fields.
 *
 * @var string
 */
const SCRIPT_MODULE = 'very-basic-seo/entity-fields';

/**
 * Name of the script module, as it is built from src/entity-fields.module.js.
 *
 * @var string
 */
const SCRIPT_NAME = 'entity-fields.module';

/**
 * Value of the option that leaves a setting on its default.
 *
 * A post stores nothing for a setting it leaves alone, which the REST API
 * sends as an empty string. The form's own controls read an empty value as
 * no choice at all, so the default is offered under a value of its own.
 *
 * @var string
 */
const DEFAULT_VALUE = 'default';

/**
 * Bootstrap the entity fields.
 *
 * Nothing is registered where the block editor script has not been built: the
 * JavaScript half of every field is built into that script, which the field's
 * script module reads them from, see src/entity-fields.module.js. Registering
 * the fields without it would give the sidebar rows that cannot be edited.
 */
function bootstrap() {
	if ( ! is_active() ) {
		return;
	}

	add_action( 'init', __NAMESPACE__ . '\\register_script_module' );
	add_action( 'wp_entity_fields_api_init', __NAMESPACE__ . '\\register_fields' );
	add_action( 'init', __NAMESPACE__ . '\\add_form_filters', 100 );
}

/**
 * Whether WordPress has the Entity Fields API.
 *
 * @return bool Whether fields can be registered.
 */
function is_supported() {
	return function_exists( 'wp_register_entity_fields' );
}

/**
 * Whether the plugin's settings are registered as fields of the post.
 *
 * What `bootstrap()` registers them on, and what the editor is told so it
 * knows whether to put the settings in a modal of its own instead. The two
 * have to answer alike: were the editor told the settings are fields where
 * none had been registered, they would have nowhere to be edited at all.
 *
 * @return bool Whether the settings are fields.
 */
function is_active() {
	return is_supported() && Editor\has_build();
}

/**
 * Get the id of one of the plugin's fields.
 *
 * @param string $setting Name of the setting, eg `og_title`.
 * @return string Id of the field.
 */
function get_field_id( $setting ) {
	return 'very_basic_seo_' . $setting;
}

/**
 * Register the script module providing the JavaScript half of the fields.
 *
 * The module is a bridge and nothing more: `@wordpress/scripts` can not yet
 * build a script module that uses the editor's packages, so the fields are
 * built into the block editor script, which the module exports them from.
 */
function register_script_module() {
	$asset = Editor\get_asset( SCRIPT_NAME );

	if ( null === $asset ) {
		return;
	}

	wp_register_script_module(
		SCRIPT_MODULE,
		plugins_url( 'build/entity-fields.module.js', dirname( __DIR__ ) . '/very-basic-seo.php' ),
		array(),
		$asset['version']
	);
}

/**
 * Register the plugin's fields for the supported post types.
 */
function register_fields() {
	foreach ( Robots\get_supported_post_types() as $post_type ) {
		wp_register_entity_fields(
			ORIGIN,
			'postType',
			$post_type,
			get_fields( $post_type ),
			SCRIPT_MODULE
		);
	}
}

/**
 * Get the definitions of the plugin's fields for a post type.
 *
 * None of the fields can be sorted or filtered by: their values are
 * templates, or settings a post mostly leaves on the default.
 *
 * @param string $post_type Post type name.
 * @return array[] The field definitions.
 */
function get_fields( $post_type ) {
	$fields = array(
		array(
			'id'    => get_field_id( 'title' ),
			'type'  => 'text',
			'label' => __( 'Search title', 'very-basic-seo' ),
		),
		array(
			'id'    => get_field_id( 'description' ),
			'type'  => 'text',
			'label' => __( 'Search description', 'very-basic-seo' ),
		),
		array(
			'id'       => get_field_id( 'robots' ),
			'type'     => 'text',
			'label'    => __( 'Search visibility', 'very-basic-seo' ),
			'elements' => get_robots_elements( $post_type ),
		),
		array(
			'id'    => get_field_id( 'og_image' ),
			'type'  => 'media',
			'label' => __( 'Share image', 'very-basic-seo' ),
		),
		array(
			'id'    => get_field_id( 'og_title' ),
			'type'  => 'text',
			'label' => __( 'Share title', 'very-basic-seo' ),
		),
		array(
			'id'    => get_field_id( 'og_description' ),
			'type'  => 'text',
			'label' => __( 'Share description', 'very-basic-seo' ),
		),
		array(
			'id'       => get_field_id( 'twitter_card' ),
			'type'     => 'text',
			'label'    => __( 'Card type', 'very-basic-seo' ),
			'elements' => get_card_elements(),
		),
		array(
			'id'    => get_field_id( 'twitter_image' ),
			'type'  => 'media',
			'label' => __( 'Card image', 'very-basic-seo' ),
		),
		array(
			'id'    => get_field_id( 'twitter_title' ),
			'type'  => 'text',
			'label' => __( 'Card title', 'very-basic-seo' ),
		),
		array(
			'id'    => get_field_id( 'twitter_description' ),
			'type'  => 'text',
			'label' => __( 'Card description', 'very-basic-seo' ),
		),
		array(
			'id'       => get_field_id( 'schema_type' ),
			'type'     => 'text',
			'label'    => __( 'Structured data', 'very-basic-seo' ),
			'elements' => get_schema_elements( $post_type ),
		),
	);

	foreach ( $fields as &$field ) {
		$field['enableSorting'] = false;
		$field['filterBy']      = false;
	}

	return $fields;
}

/**
 * Get the robots settings a post can use.
 *
 * The default's label names the post type's setting, so the result of
 * leaving the post on its default is clear.
 *
 * @param string $post_type Post type name.
 * @return array[] The settings, as the elements of a field.
 */
function get_robots_elements( $post_type ) {
	return array(
		array(
			'value' => DEFAULT_VALUE,
			'label' => 'noindex' === Robots\get_post_type_robots( $post_type )
				? __( 'Default (hidden from search results)', 'very-basic-seo' )
				: __( 'Default (shown in search results)', 'very-basic-seo' ),
		),
		array(
			'value' => 'index',
			'label' => __( 'Show in search results', 'very-basic-seo' ),
		),
		array(
			'value' => 'noindex',
			'label' => __( 'Hide from search results', 'very-basic-seo' ),
		),
	);
}

/**
 * Get the cards a post can be shared as.
 *
 * @return array[] The cards, as the elements of a field.
 */
function get_card_elements() {
	$types = Settings\get_twitter_card_types();
	$card  = (string) Settings\get_setting( 'twitter_card_type' );

	return get_elements_with_default( $types, $types[ $card ] ?? '' );
}

/**
 * Get the Schema.org types a post can be described as.
 *
 * @param string $post_type Post type name.
 * @return array[] The types, as the elements of a field.
 */
function get_schema_elements( $post_type ) {
	$types = Settings\get_schema_types();

	return get_elements_with_default( $types, $types[ Settings\get_post_type_schema_type( $post_type ) ] ?? '' );
}

/**
 * Get the elements of a field that offers a default ahead of its options.
 *
 * @param string[] $options  Labels of the options, keyed by value.
 * @param string   $fallback Label of the option the default comes to, an empty string if it is unknown.
 * @return array[] The elements.
 */
function get_elements_with_default( $options, $fallback ) {
	$elements = array(
		array(
			'value' => DEFAULT_VALUE,
			'label' => '' === $fallback
				? __( 'Default', 'very-basic-seo' )
				/* translators: %s: Label of the option the default comes to, eg Summary. */
				: sprintf( __( 'Default (%s)', 'very-basic-seo' ), $fallback ),
		),
	);

	foreach ( $options as $value => $label ) {
		$elements[] = array(
			'value' => (string) $value,
			'label' => $label,
		);
	}

	return $elements;
}

/**
 * Add the plugin's rows to the form of each supported post type.
 *
 * Runs late on `init`, once the post types are registered.
 *
 * The filter of an entity is named for its kind and its name, in lower case:
 * the form of the `page` post type is filtered on
 * `get_entity_view_config_posttype_page`. WordPress has a function that
 * builds the name, `wp_get_entity_view_config_hook_name()`, which is not used
 * here: Plugin Check reads a call to it as the plugin requiring the version
 * it was added in, whatever the call is guarded by.
 */
function add_form_filters() {
	foreach ( Robots\get_supported_post_types() as $post_type ) {
		add_filter(
			strtolower( "get_entity_view_config_posttype_{$post_type}" ),
			__NAMESPACE__ . '\\filter_view_config'
		);
	}
}

/**
 * Add the plugin's rows to the form of a post type.
 *
 * Two rows, as WordPress groups its own settings under Status and
 * Discussion: each is summarised in a word or two, and opens the settings
 * that are read together.
 *
 * The configuration is not type checked against `WP_View_Config_Data`: the
 * Gutenberg plugin filters the configuration with a class of its own,
 * `Gutenberg_View_Config_Data`, which carries the same methods without
 * extending the class WordPress ships. Checking for the method the rows are
 * added with takes the configuration from either.
 *
 * @param WP_View_Config_Data $data The view configuration of the post type.
 * @return WP_View_Config_Data The view configuration, with the plugin's rows.
 */
function filter_view_config( $data ) {
	if ( ! is_object( $data ) || ! method_exists( $data, 'merge' ) ) {
		return $data;
	}

	return $data->merge(
		array(
			'form' => array(
				'fields' => array(
					array(
						'id'       => get_field_id( 'search' ),
						'label'    => __( 'Search', 'very-basic-seo' ),
						'layout'   => array(
							'type'    => 'panel',
							'summary' => get_field_id( 'robots' ),
						),
						'children' => array(
							get_field_id( 'title' ),
							get_field_id( 'description' ),
							get_field_id( 'robots' ),
							get_field_id( 'schema_type' ),
						),
					),
					array(
						'id'       => get_field_id( 'social' ),
						'label'    => __( 'Social', 'very-basic-seo' ),
						'layout'   => array(
							'type'    => 'panel',
							'summary' => get_field_id( 'og_image' ),
						),
						'children' => array(
							get_field_id( 'og_image' ),
							get_field_id( 'og_title' ),
							get_field_id( 'og_description' ),
							array(
								'id'       => get_field_id( 'card' ),
								'label'    => __( 'X card', 'very-basic-seo' ),
								'layout'   => array(
									'type'    => 'details',
									'summary' => __( 'X card', 'very-basic-seo' ),
								),
								'children' => array(
									get_field_id( 'twitter_image' ),
									get_field_id( 'twitter_card' ),
									get_field_id( 'twitter_title' ),
									get_field_id( 'twitter_description' ),
								),
							),
						),
					),
				),
			),
		),
		1
	);
}
