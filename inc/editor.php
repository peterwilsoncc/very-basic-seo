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
 * Enqueue the block editor script.
 *
 * The script is not enqueued if it has not been built, eg when running from
 * a repository checkout without running `npm run build`.
 */
function enqueue_editor_assets() {
	$asset_file = get_build_dir() . 'editor.asset.php';

	if ( ! file_exists( $asset_file ) ) {
		return;
	}

	$asset = require $asset_file;

	wp_enqueue_script(
		SCRIPT_HANDLE,
		plugins_url( 'build/editor.js', dirname( __DIR__ ) . '/very-basic-seo.php' ),
		$asset['dependencies'],
		$asset['version'],
		true
	);

	wp_set_script_translations( SCRIPT_HANDLE, 'very-basic-seo' );
}
