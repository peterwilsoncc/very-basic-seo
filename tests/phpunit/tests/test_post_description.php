<?php
/**
 * Test a post's own meta description.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\MetaDescription;

/**
 * Test a post's own meta description.
 *
 * The description is written in the block editor and stored in post meta. It
 * is a template: its placeholders are replaced when the post is rendered.
 *
 * A description matching the post type's description setting is what the post
 * has without one of its own, so it is not stored, and a stored description
 * is deleted when it is changed to the post type's.
 *
 * The REST API is tested in Test_Rest: the meta holds a template, which is
 * not sent to users who can not edit the post, so it is read and written
 * through the plugin's own field rather than through `meta`.
 */
class Test_Post_Description extends Test_Case {

	/**
	 * The default description of a post type with no setting of its own.
	 *
	 * @var string
	 */
	const DEFAULT_TEMPLATE = '%%excerpt%%';

	/**
	 * Register post types used by the test class.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_description',
			array(
				'public'       => true,
				'show_in_rest' => true,
			)
		);
		register_post_type(
			'vbs_desc_private',
			array(
				'public' => false,
			)
		);

		// The description meta is registered on init, before the test post types.
		MetaDescription\register_description_meta();
	}

	/**
	 * Whether a post has a description stored.
	 *
	 * The registered default is an empty string, so a post without a
	 * description reads the same as one with an empty one.
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether the meta exists.
	 */
	public function has_stored_description( $post_id ) {
		return metadata_exists( 'post', $post_id, MetaDescription\META_KEY );
	}

	/**
	 * Test the description meta is registered for public post types.
	 *
	 * @dataProvider data_description_meta_registered
	 *
	 * @param string $post_type Post type.
	 */
	public function test_description_meta_registered( $post_type ) {
		$registered = get_registered_meta_keys( 'post', $post_type );

		$this->assertArrayHasKey( MetaDescription\META_KEY, $registered, 'The description meta should be registered.' );
		$this->assertTrue( $registered[ MetaDescription\META_KEY ]['single'], 'The description meta should be single.' );
		$this->assertSame( '', $registered[ MetaDescription\META_KEY ]['default'], 'The default should be an empty string.' );
		$this->assertFalse( $registered[ MetaDescription\META_KEY ]['show_in_rest'], 'The description template should not be in the REST API as meta.' );
	}

	/**
	 * Data provider for test_description_meta_registered.
	 *
	 * @return array[] Test data.
	 */
	public function data_description_meta_registered() {
		return array(
			'post'               => array( 'post' ),
			'page'               => array( 'page' ),
			'public custom type' => array( 'vbs_description' ),
		);
	}

	/**
	 * Test the description meta is not registered for other post types.
	 *
	 * @dataProvider data_description_meta_not_registered
	 *
	 * @param string $post_type Post type.
	 */
	public function test_description_meta_not_registered( $post_type ) {
		$this->assertArrayNotHasKey( MetaDescription\META_KEY, get_registered_meta_keys( 'post', $post_type ) );
	}

	/**
	 * Data provider for test_description_meta_not_registered.
	 *
	 * @return array[] Test data.
	 */
	public function data_description_meta_not_registered() {
		return array(
			'attachment'           => array( 'attachment' ),
			'non-public post type' => array( 'vbs_desc_private' ),
		);
	}

	/**
	 * Test the description meta is registered on init after the post types.
	 */
	public function test_description_meta_registered_late_on_init() {
		$this->assertSame( 100, has_action( 'init', 'PWCC\VeryBasicSEO\MetaDescription\register_description_meta' ) );
	}

	/**
	 * Test a description of the post's own is stored.
	 */
	public function test_description_stored() {
		$post_id = self::factory()->post->create();

		update_post_meta( $post_id, MetaDescription\META_KEY, 'The post\'s own description.' );

		$this->assertSame( 'The post\'s own description.', get_post_meta( $post_id, MetaDescription\META_KEY, true ) );
	}

	/**
	 * Test a description the post already has is not stored.
	 *
	 * @dataProvider data_default_description_not_stored
	 *
	 * @param mixed $value The description.
	 */
	public function test_default_description_not_stored( $value ) {
		$post_id = self::factory()->post->create();

		update_post_meta( $post_id, MetaDescription\META_KEY, $value );

		$this->assertFalse( $this->has_stored_description( $post_id ), 'The description should not be stored.' );
	}

	/**
	 * Data provider for:
	 * - test_default_description_not_stored
	 * - test_default_description_deletes_stored_description
	 *
	 * @return array[] Test data.
	 */
	public function data_default_description_not_stored() {
		return array(
			'empty string'      => array( '' ),
			'whitespace'        => array( "  \n " ),
			'post type default' => array( self::DEFAULT_TEMPLATE ),
			'padded default'    => array( '  ' . self::DEFAULT_TEMPLATE . '  ' ),
		);
	}

	/**
	 * Test a description the post already has deletes one that is stored.
	 *
	 * @dataProvider data_default_description_not_stored
	 *
	 * @param mixed $value The description.
	 */
	public function test_default_description_deletes_stored_description( $value ) {
		$post_id = self::factory()->post->create();

		update_post_meta( $post_id, MetaDescription\META_KEY, 'The post\'s own description.' );
		$this->assertTrue( $this->has_stored_description( $post_id ), 'The description should be stored to start with.' );

		update_post_meta( $post_id, MetaDescription\META_KEY, $value );

		$this->assertFalse( $this->has_stored_description( $post_id ), 'The stored description should be deleted.' );
	}

	/**
	 * Test the post type's own description setting is the default that is not stored.
	 */
	public function test_post_type_description_setting_not_stored() {
		$this->set_option(
			'very_basic_seo',
			array( 'post_type_descriptions' => array( 'post' => 'Read %%title%% on %%sitename%%.' ) )
		);
		$post_id = self::factory()->post->create();

		update_post_meta( $post_id, MetaDescription\META_KEY, 'Read %%title%% on %%sitename%%.' );

		$this->assertFalse( $this->has_stored_description( $post_id ), 'The post type\'s description should not be stored.' );
	}

	/**
	 * Test the setting's default is stored once the post type has one of its own.
	 *
	 * The default only belongs to a post type that has no setting, so it is a
	 * description like any other once the post type has one.
	 */
	public function test_setting_default_stored_when_post_type_has_a_description() {
		$this->set_option(
			'very_basic_seo',
			array( 'post_type_descriptions' => array( 'post' => 'Read %%title%% on %%sitename%%.' ) )
		);
		$post_id = self::factory()->post->create();

		update_post_meta( $post_id, MetaDescription\META_KEY, self::DEFAULT_TEMPLATE );

		$this->assertSame( self::DEFAULT_TEMPLATE, get_post_meta( $post_id, MetaDescription\META_KEY, true ) );
	}

	/**
	 * Test a description is stored with its placeholders intact.
	 *
	 * `sanitize_text_field()` takes a bite out of the tokens, so the template
	 * sanitizer is used instead.
	 */
	public function test_description_sanitized_with_placeholders_intact() {
		$post_id = self::factory()->post->create();

		update_post_meta( $post_id, MetaDescription\META_KEY, '<b>Posted</b> on %%date%% by %%author%%.' );

		$this->assertSame( 'Posted on %%date%% by %%author%%.', get_post_meta( $post_id, MetaDescription\META_KEY, true ) );
	}

	/**
	 * Test a post's description is its meta description.
	 */
	public function test_description_is_the_meta_description() {
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => 'The post\'s own excerpt.',
				'post_content' => 'Content that would otherwise be the description.',
			)
		);
		update_post_meta( $post_id, MetaDescription\META_KEY, 'The description written in the editor.' );

		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( 'The description written in the editor.', $this->get_current_meta_description() );
	}

	/**
	 * Test a post's description has its placeholders replaced.
	 */
	public function test_description_placeholders_replaced() {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'A described post',
				'post_excerpt' => 'The post\'s own excerpt.',
			)
		);
		update_post_meta( $post_id, MetaDescription\META_KEY, 'Read %%title%% on %%sitename%%.' );

		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame(
			'Read A described post on ' . get_option( 'blogname' ) . '.',
			$this->get_current_meta_description()
		);
	}

	/**
	 * Test a description of placeholders with no value falls back to the excerpt.
	 *
	 * A description replaced by nothing describes the post no better than no
	 * description at all.
	 */
	public function test_description_replaced_by_nothing_falls_back() {
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => 'The post\'s own excerpt.',
			)
		);
		update_post_meta( $post_id, MetaDescription\META_KEY, '%%term_title%%' );

		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( 'The post\'s own excerpt.', $this->get_current_meta_description() );
	}

	/**
	 * Test a password protected post has no description.
	 */
	public function test_password_protected_post_has_no_description() {
		$post_id = self::factory()->post->create(
			array(
				'post_password' => 'secret',
			)
		);
		update_post_meta( $post_id, MetaDescription\META_KEY, 'The description written in the editor.' );

		$this->go_to( get_permalink( $post_id ) );

		$this->assertFalse( $this->get_current_meta_description() );
	}

	/**
	 * Test the generated excerpt ignores the post's own excerpt.
	 */
	public function test_generated_excerpt_ignores_the_excerpt() {
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => 'The post\'s own excerpt.',
				'post_content' => 'Content that becomes the generated excerpt.',
			)
		);

		$this->assertSame(
			'Content that becomes the generated excerpt.',
			MetaDescription\get_generated_excerpt( $post_id )
		);
	}
}
