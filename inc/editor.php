<?php
/**
 * Very Basic SEO: Block editor integration.
 *
 * Enqueues the block editor script built from src/editor.js by
 * `@wordpress/scripts`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Editor;

use PWCC\VeryBasicSEO\Fields;
use PWCC\VeryBasicSEO\Placeholders;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Handle of the block editor script.
 *
 * @var string
 */
const SCRIPT_HANDLE = 'very-basic-seo-editor';

/**
 * Handle of the block editor stylesheet.
 *
 * @var string
 */
const STYLE_HANDLE = 'very-basic-seo-editor';

/**
 * Bootstrap the block editor functionality.
 */
function bootstrap() {
	add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\enqueue_editor_assets' );
}

/**
 * Get the path of the build directory.
 *
 * @return string Path of the build directory, with a trailing slash.
 */
function get_build_dir() {
	return dirname( __DIR__ ) . '/build/';
}

/**
 * Get the path of the block editor script's asset file.
 *
 * @return string Path of the asset file.
 */
function get_asset_file() {
	return get_build_dir() . 'editor.asset.php';
}

/**
 * Whether the block editor script has been built.
 *
 * A checkout that `npm run build` has not been run in has no script to
 * enqueue. The plugin's entity fields are built into that script, so they are
 * not registered either, see `PWCC\VeryBasicSEO\Fields\bootstrap()`.
 *
 * @return bool Whether the script has been built.
 */
function has_build() {
	return file_exists( get_asset_file() );
}

/**
 * Get the data passed to the block editor script.
 *
 * @return array {
 *     Editor data.
 *
 *     @type bool     $hasEntityFields      Whether the settings are fields of the post, which the editor shows itself.
 *     @type string[] $postTypeRobots       Default robots setting, index or noindex, keyed by post type.
 *     @type bool     $siteDiscouraged      Whether the site is discouraging search engines, which overrides every setting.
 *     @type string[] $postTypeTitles       Title template of the post type, keyed by post type.
 *     @type string[] $postTypeDescriptions Description template of the post type, keyed by post type.
 *     @type string   $separator            The title separator, the value of the `%%sep%%` placeholder.
 *     @type string   $cardType             The card type of the settings, which a post is shared as unless it chooses another.
 *     @type string[] $cardTypes            Label of each card a post can be shared as, keyed by card type.
 *     @type string   $defaultImage         URL of the default share image of the settings, an empty string if there is none.
 *     @type string[] $postTypeShareImages  URL of the default share image of the post type, keyed by post type, an empty string where there is none.
 *     @type string   $imageSize            Name of the image size a page is shared at.
 *     @type string[] $placeholders         Value of every placeholder of the post context, keyed by token.
 *     @type array[]  $placeholderLabels    Token and label of every placeholder of the post context, in order.
 * }
 */
function get_editor_data() {
	$post_type_robots       = array();
	$post_type_titles       = array();
	$post_type_descriptions = array();
	$post_type_schema_types = array();
	$post_type_share_images = array();

	foreach ( Robots\get_supported_post_types() as $post_type ) {
		$post_type_robots[ $post_type ]       = Robots\get_post_type_robots( $post_type );
		$post_type_titles[ $post_type ]       = Settings\get_post_type_title( $post_type );
		$post_type_descriptions[ $post_type ] = Settings\get_post_type_description( $post_type );
		$post_type_schema_types[ $post_type ] = Settings\get_post_type_schema_type( $post_type );
		$post_type_share_images[ $post_type ] = Social\Images\get_image_url( Settings\get_post_type_share_image( $post_type ) );
	}

	return array(
		'hasEntityFields'      => Fields\is_supported(),
		'postTypeRobots'       => $post_type_robots,
		'siteDiscouraged'      => Robots\does_site_discourage_search_indexing(),
		'postTypeTitles'       => $post_type_titles,
		'postTypeDescriptions' => $post_type_descriptions,
		'postTypeSchemaTypes'  => $post_type_schema_types,
		'schemaTypes'          => Settings\get_schema_types(),
		'separator'            => (string) Settings\get_setting( 'title_separator' ),
		'cardType'             => (string) Settings\get_setting( 'twitter_card_type' ),
		'cardTypes'            => Settings\get_twitter_card_types(),
		'defaultImage'         => Social\Images\get_image_url( (int) Settings\get_setting( 'default_share_image' ) ),
		'postTypeShareImages'  => $post_type_share_images,
		'imageSize'            => Social\Images\get_image_size(),
		'placeholders'         => Placeholders\get_context_values( 'post', get_post() ),
		'placeholderLabels'    => get_placeholder_labels(),
	);
}

/**
 * Get the placeholders a post's description can use, with their labels.
 *
 * The editor shows a placeholder as a pill carrying its label, and offers
 * the same labels in the menu that inserts one, as the settings page does.
 *
 * @return array[] {
 *     The placeholders, in the order they are offered.
 *
 *     @type string $token Token of the placeholder, eg `%%title%%`.
 *     @type string $label Label of the placeholder, eg `Title`.
 * }
 */
function get_placeholder_labels() {
	$labels = array();

	foreach ( Placeholders\get_context_placeholders( 'post' ) as $name => $placeholder ) {
		$labels[] = array(
			'token' => Placeholders\get_token( $name ),
			'label' => $placeholder['label'],
		);
	}

	return $labels;
}

/**
 * Enqueue the block editor script and stylesheet.
 *
 * Neither is enqueued if it has not been built, eg when running from a
 * repository checkout without running `npm run build`.
 *
 * The editor data is available to the script as `veryBasicSeoEditor`.
 */
function enqueue_editor_assets() {
	if ( ! has_build() ) {
		return;
	}

	$asset = require get_asset_file();

	wp_enqueue_script(
		SCRIPT_HANDLE,
		plugins_url( 'build/editor.js', dirname( __DIR__ ) . '/very-basic-seo.php' ),
		$asset['dependencies'],
		$asset['version'],
		true
	);

	wp_add_inline_script(
		SCRIPT_HANDLE,
		'var veryBasicSeoEditor = ' . wp_json_encode( get_editor_data() ) . ';',
		'before'
	);

	wp_set_script_translations( SCRIPT_HANDLE, 'very-basic-seo' );

	$style_file = get_build_dir() . 'editor.css';

	if ( ! file_exists( $style_file ) ) {
		return;
	}

	wp_enqueue_style(
		STYLE_HANDLE,
		plugins_url( 'build/editor.css', dirname( __DIR__ ) . '/very-basic-seo.php' ),
		array(),
		$asset['version']
	);
}
