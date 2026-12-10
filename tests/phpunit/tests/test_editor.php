<?php
/**
 * Test the block editor integration.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Editor;
use PWCC\VeryBasicSEO\Placeholders;
use PWCC\VeryBasicSEO\Social;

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
		$this->assertSame( 'replace', wp_styles()->get_data( Editor\STYLE_HANDLE, 'rtl' ), 'The right to left stylesheet should replace it.' );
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
	 * Test the editor data includes each supported post type's title template.
	 *
	 * The editor shows the post type's template as the SEO title field's
	 * placeholder, and resolves it for the preview when the post has no title
	 * of its own.
	 */
	public function test_editor_data_post_type_titles() {
		register_post_type( 'vbs_editor', array( 'public' => true ) );
		$this->set_option(
			'very_basic_seo',
			array( 'post_type_titles' => array( 'page' => 'The page title' ) )
		);

		$data    = Editor\get_editor_data();
		$default = '%%title%% %%sep%% %%page%% %%sep%% %%sitename%%';

		$this->assertSame( $default, $data['postTypeTitles']['post'], 'Posts should have the default template.' );
		$this->assertSame( 'The page title', $data['postTypeTitles']['page'], 'Pages should have their own template.' );
		$this->assertSame( $default, $data['postTypeTitles']['vbs_editor'], 'The custom post type should have the default template.' );
		$this->assertArrayNotHasKey( 'attachment', $data['postTypeTitles'], 'Attachments should not be included.' );
	}

	/**
	 * Test the editor data includes each supported post type's share image.
	 *
	 * The editor resolves the share image chain for its previews, so a post
	 * type's default has to reach it as a URL.
	 */
	public function test_editor_data_post_type_share_images() {
		register_post_type( 'vbs_editor', array( 'public' => true ) );

		$image = self::factory()->attachment->create_object(
			array(
				'file'           => 'post-type.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);

		$this->set_option(
			'very_basic_seo',
			array( 'post_type_share_images' => array( 'page' => $image ) )
		);

		$data = Editor\get_editor_data();

		$this->assertSame( '', $data['postTypeShareImages']['post'], 'Posts should have no share image.' );
		$this->assertSame( wp_get_attachment_image_url( $image, Social\IMAGE_SIZE ), $data['postTypeShareImages']['page'], 'Pages should have their own share image.' );
		$this->assertSame( '', $data['postTypeShareImages']['vbs_editor'], 'The custom post type should have no share image.' );
		$this->assertArrayNotHasKey( 'attachment', $data['postTypeShareImages'], 'Attachments should not be included.' );
	}

	/**
	 * Test the editor data includes each supported post type's description template.
	 */
	public function test_editor_data_post_type_descriptions() {
		register_post_type( 'vbs_editor', array( 'public' => true ) );
		$this->set_option(
			'very_basic_seo',
			array( 'post_type_descriptions' => array( 'page' => 'The page description.' ) )
		);

		$data = Editor\get_editor_data();

		$this->assertSame( '%%excerpt%%', $data['postTypeDescriptions']['post'], 'Posts should have the default template.' );
		$this->assertSame( 'The page description.', $data['postTypeDescriptions']['page'], 'Pages should have their own template.' );
		$this->assertSame( '%%excerpt%%', $data['postTypeDescriptions']['vbs_editor'], 'The custom post type should have the default template.' );
		$this->assertArrayNotHasKey( 'attachment', $data['postTypeDescriptions'], 'Attachments should not be included.' );
	}

	/**
	 * Test the editor data includes the placeholders of the post context.
	 *
	 * The editor replaces the placeholders of a description so it can be
	 * previewed, using the values PHP gives it rather than a list of its own.
	 */
	public function test_editor_data_placeholders() {
		$this->set_option( 'very_basic_seo', array( 'title_separator' => '|' ) );
		$post_id = self::factory()->post->create( array( 'post_title' => 'A previewed post' ) );

		// The post being edited is the global post, as it is on the editor screen.
		$this->go_to( get_permalink( $post_id ) );

		$data = Editor\get_editor_data();

		$this->assertSame( '|', $data['separator'], 'The separator should be the title separator setting.' );
		$this->assertSame( '|', $data['placeholders']['%%sep%%'], 'The separator placeholder should have the setting as its value.' );
		$this->assertSame( 'A previewed post', $data['placeholders']['%%title%%'], 'The title placeholder should have the post\'s title.' );
		$this->assertSame( get_option( 'blogname' ), $data['placeholders']['%%sitename%%'], 'The site name placeholder should have the site\'s title.' );
		$this->assertArrayNotHasKey( '%%term_title%%', $data['placeholders'], 'Placeholders of other contexts should not be included.' );
	}

	/**
	 * Test every placeholder of the post context is passed to the editor.
	 *
	 * The editor removes a token it has no value for, so a placeholder left
	 * out would be dropped from a preview that PHP renders.
	 */
	public function test_editor_data_has_every_post_placeholder() {
		$data   = Editor\get_editor_data();
		$tokens = array_map(
			'PWCC\VeryBasicSEO\Placeholders\get_token',
			array_keys( Placeholders\get_context_placeholders( 'post' ) )
		);

		$this->assertSameSets( $tokens, array_keys( $data['placeholders'] ) );
	}

	/**
	 * Test the editor data includes the label of every post placeholder.
	 *
	 * The editor shows a placeholder as a pill carrying its label, and offers
	 * the labels in the menu that inserts one.
	 */
	public function test_editor_data_placeholder_labels() {
		$labels = Editor\get_placeholder_labels();
		$tokens = array_map(
			'PWCC\VeryBasicSEO\Placeholders\get_token',
			array_keys( Placeholders\get_context_placeholders( 'post' ) )
		);

		$this->assertSame( $tokens, wp_list_pluck( $labels, 'token' ), 'The placeholders should be in the order they are registered.' );

		foreach ( $labels as $label ) {
			$this->assertNotEmpty( $label['label'], "The {$label['token']} placeholder should have a label." );
		}
	}

	/**
	 * Test the labels and the values cover the same placeholders.
	 *
	 * A placeholder with no value would be removed from a preview; one with
	 * no label would be shown as its token rather than as a pill.
	 */
	public function test_editor_data_labels_match_values() {
		$data = Editor\get_editor_data();

		$this->assertSameSets(
			array_keys( $data['placeholders'] ),
			wp_list_pluck( $data['placeholderLabels'], 'token' )
		);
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
