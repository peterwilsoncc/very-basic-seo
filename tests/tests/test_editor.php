<?php
/**
 * Test the block editor integration.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Editor;

/**
 * Test the block editor integration.
 *
 * The editor script is only enqueued once it has been built with
 * `npm run build`. The test for each state is skipped when the build is in
 * the other state, eg the built script is not available in CI.
 */
class Test_Editor extends Test_Case {

	/**
	 * Tear down each test.
	 */
	public function tear_down() {
		wp_dequeue_script( Editor\SCRIPT_HANDLE );
		wp_deregister_script( Editor\SCRIPT_HANDLE );
		wp_dequeue_style( Editor\STYLE_HANDLE );
		wp_deregister_style( Editor\STYLE_HANDLE );

		parent::tear_down();
	}

	/**
	 * Get the path of the built script's asset file.
	 *
	 * @return string Path of the asset file.
	 */
	public function get_asset_file() {
		return Editor\get_build_dir() . 'editor.asset.php';
	}

	/**
	 * Test the editor assets are enqueued on the block editor assets hook.
	 */
	public function test_editor_assets_enqueued_on_block_editor_assets() {
		$this->assertSame( 10, has_action( 'enqueue_block_editor_assets', 'PWCC\VeryBasicSEO\Editor\enqueue_editor_assets' ) );
	}

	/**
	 * Test the built editor script is enqueued with its asset file's dependencies and version.
	 */
	public function test_editor_script_enqueued_when_built() {
		if ( ! file_exists( $this->get_asset_file() ) ) {
			$this->markTestSkipped( 'The editor script has not been built.' );
		}

		$asset = require $this->get_asset_file();

		Editor\enqueue_editor_assets();

		$this->assertTrue( wp_script_is( Editor\SCRIPT_HANDLE, 'enqueued' ), 'The editor script should be enqueued.' );

		$script = wp_scripts()->registered[ Editor\SCRIPT_HANDLE ];
		$this->assertStringEndsWith( '/build/editor.js', $script->src, 'The built script should be enqueued.' );
		$this->assertSame( $asset['dependencies'], $script->deps, 'The dependencies should be read from the asset file.' );
		$this->assertSame( $asset['version'], $script->ver, 'The version should be read from the asset file.' );

		$before = (string) wp_scripts()->get_inline_script_data( Editor\SCRIPT_HANDLE, 'before' );
		$this->assertStringContainsString( 'var veryBasicSeoEditor = ' . wp_json_encode( Editor\get_editor_data() ) . ';', $before, 'The editor data should be output before the script.' );
	}

	/**
	 * Test the built editor stylesheet is enqueued with the asset file's version.
	 */
	public function test_editor_style_enqueued_when_built() {
		if ( ! file_exists( $this->get_asset_file() ) ) {
			$this->markTestSkipped( 'The editor script has not been built.' );
		}

		$asset = require $this->get_asset_file();

		Editor\enqueue_editor_assets();

		$this->assertTrue( wp_style_is( Editor\STYLE_HANDLE, 'enqueued' ), 'The editor stylesheet should be enqueued.' );

		$style = wp_styles()->registered[ Editor\STYLE_HANDLE ];
		$this->assertStringEndsWith( '/build/editor.css', $style->src, 'The built stylesheet should be enqueued.' );
		$this->assertSame( $asset['version'], $style->ver, 'The version should be read from the asset file.' );
	}

	/**
	 * Test the editor stylesheet is not enqueued when it has not been built.
	 */
	public function test_editor_style_not_enqueued_when_not_built() {
		if ( file_exists( $this->get_asset_file() ) ) {
			$this->markTestSkipped( 'The editor script has been built.' );
		}

		Editor\enqueue_editor_assets();

		$this->assertFalse( wp_style_is( Editor\STYLE_HANDLE, 'registered' ) );
	}

	/**
	 * Test the editor data includes each supported post type's default robots setting.
	 */
	public function test_editor_data() {
		register_post_type( 'vbs_editor', array( 'public' => true ) );
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => array( 'page', 'vbs_editor' ) ) );

		$data = Editor\get_editor_data();

		$this->assertSame( 'index', $data['postTypeRobots']['post'], 'Posts should be indexed by default.' );
		$this->assertSame( 'noindex', $data['postTypeRobots']['page'], 'Pages should be hidden by default.' );
		$this->assertSame( 'noindex', $data['postTypeRobots']['vbs_editor'], 'The custom post type should be hidden by default.' );
		$this->assertArrayNotHasKey( 'attachment', $data['postTypeRobots'], 'Attachments should not be included.' );
	}

	/**
	 * Test the editor script is not enqueued when it has not been built.
	 */
	public function test_editor_script_not_enqueued_when_not_built() {
		if ( file_exists( $this->get_asset_file() ) ) {
			$this->markTestSkipped( 'The editor script has been built.' );
		}

		Editor\enqueue_editor_assets();

		$this->assertFalse( wp_script_is( Editor\SCRIPT_HANDLE, 'registered' ) );
	}
}
