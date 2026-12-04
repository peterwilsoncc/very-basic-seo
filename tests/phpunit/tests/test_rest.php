<?php
/**
 * Test the plugin's REST API field.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Rest;
use WP_REST_Request;

/**
 * Test the plugin's REST API field.
 *
 * A post's description is a template: it holds the placeholders that are
 * replaced when the post is rendered. The template is the plugin's working
 * rather than the post's description, so it is only sent to the users who can
 * write it, while the rendered description is public.
 *
 * The description is in the plugin's own `very_basic_seo` field, following
 * Core's pattern of `{ raw, rendered }` for the fields that are rendered
 * before they are shown. It is not in the post's meta: meta is sent in the
 * view context, where the raw template would be public.
 */
class Test_Rest extends Test_Case {

	/**
	 * Set up each test.
	 *
	 * The REST API server is rebuilt for each test, as the Core test suite
	 * does: the filters the REST API adds on `rest_api_init` are removed
	 * during tear down, so a server built by an earlier test is left without
	 * them. Dropping the server has `rest_get_server()` build another, which
	 * fires `rest_api_init` again.
	 */
	public function set_up() {
		parent::set_up();

		unset( $GLOBALS['wp_rest_server'] );
		rest_get_server();
	}

	/**
	 * Register post types used by the test class.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_rest',
			array(
				'public'       => true,
				'show_in_rest' => true,
			)
		);
		register_post_type(
			'vbs_rest_private',
			array(
				'public' => false,
			)
		);

		// The description meta is registered on init, before the test post types.
		MetaDescription\register_description_meta();
	}

	/**
	 * Request a post from the REST API.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $context Optional. Request context. Default view.
	 * @param int    $user_id Optional. User making the request. Default none.
	 * @return array The response data.
	 */
	public function get_post_via_rest( $post_id, $context = 'view', $user_id = 0 ) {
		wp_set_current_user( $user_id );

		$request = new WP_REST_Request( 'GET', "/wp/v2/posts/{$post_id}" );
		$request->set_param( 'context', $context );

		return rest_get_server()->dispatch( $request )->get_data();
	}

	/**
	 * Make a REST API request to update a post's description.
	 *
	 * @param int   $post_id Post ID.
	 * @param mixed $value   The value of the plugin's field.
	 * @param int   $user_id User making the request.
	 * @return \WP_REST_Response The response.
	 */
	public function update_post_via_rest( $post_id, $value, $user_id ) {
		wp_set_current_user( $user_id );

		$request = new WP_REST_Request( 'POST', "/wp/v2/posts/{$post_id}" );
		$request->set_body_params( array( Rest\FIELD_NAME => $value ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Whether a post has a description stored.
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether the meta exists.
	 */
	public function has_stored_description( $post_id ) {
		return metadata_exists( 'post', $post_id, MetaDescription\META_KEY );
	}

	/**
	 * Test the rendered description is sent in the view context.
	 */
	public function test_rendered_description_in_view_context() {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'A described post',
				'post_excerpt' => 'The excerpt of the post.',
			)
		);
		update_post_meta( $post_id, MetaDescription\META_KEY, '%%excerpt%% %%sep%% %%title%%' );

		$data = $this->get_post_via_rest( $post_id );

		$this->assertArrayHasKey( Rest\FIELD_NAME, $data, 'The plugin\'s field should be in the response.' );
		$this->assertSame(
			'The excerpt of the post. - A described post',
			$data[ Rest\FIELD_NAME ]['description']['rendered'],
			'The description should be sent with its placeholders replaced.'
		);
	}

	/**
	 * Test the raw description template is not sent in the view context.
	 */
	public function test_raw_description_not_in_view_context() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, MetaDescription\META_KEY, '%%excerpt%% %%sep%% %%title%%' );

		$data = $this->get_post_via_rest( $post_id );

		$this->assertArrayNotHasKey( 'raw', $data[ Rest\FIELD_NAME ]['description'], 'The template should not be sent.' );
		$this->assertArrayNotHasKey( 'generated_excerpt', $data[ Rest\FIELD_NAME ], 'The generated excerpt should not be sent.' );
	}

	/**
	 * Test no placeholder is sent to a user who is not editing the post.
	 *
	 * The whole response is checked rather than the plugin's field alone: a
	 * template is the plugin's working, and no part of it belongs in a public
	 * response.
	 */
	public function test_no_placeholders_sent_in_view_context() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, MetaDescription\META_KEY, '%%excerpt%% %%sep%% %%title%%' );

		$data = $this->get_post_via_rest( $post_id );

		$this->assertStringNotContainsString( '%%', (string) wp_json_encode( $data ) );
	}

	/**
	 * Test the description template is not sent as post meta.
	 *
	 * @dataProvider data_description_not_in_meta
	 *
	 * @param string $context Request context.
	 */
	public function test_description_not_in_meta( $context ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_post_meta( $post_id, MetaDescription\META_KEY, '%%excerpt%% %%sep%% %%title%%' );

		$data = $this->get_post_via_rest( $post_id, $context, $user_id );

		$this->assertArrayNotHasKey( MetaDescription\META_KEY, $data['meta'] );
	}

	/**
	 * Data provider for test_description_not_in_meta.
	 *
	 * @return array[] Test data.
	 */
	public function data_description_not_in_meta() {
		return array(
			'view context' => array( 'view' ),
			'edit context' => array( 'edit' ),
		);
	}

	/**
	 * Test the raw description template is sent to a user editing the post.
	 */
	public function test_raw_description_in_edit_context() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $user_id,
				'post_title'   => 'A described post',
				'post_excerpt' => 'The excerpt of the post.',
			)
		);
		update_post_meta( $post_id, MetaDescription\META_KEY, '%%excerpt%% %%sep%% %%title%%' );

		$data = $this->get_post_via_rest( $post_id, 'edit', $user_id );

		$this->assertSame(
			'%%excerpt%% %%sep%% %%title%%',
			$data[ Rest\FIELD_NAME ]['description']['raw'],
			'The template should be sent as it is written.'
		);
		$this->assertSame(
			'The excerpt of the post. - A described post',
			$data[ Rest\FIELD_NAME ]['description']['rendered'],
			'The rendered description should be sent too.'
		);
	}

	/**
	 * Test a post without a description sends an empty template.
	 */
	public function test_raw_description_empty_without_a_description() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$data = $this->get_post_via_rest( $post_id, 'edit', $user_id );

		$this->assertSame( '', $data[ Rest\FIELD_NAME ]['description']['raw'] );
	}

	/**
	 * Test a single post is not served in the edit context without the capability.
	 *
	 * The REST API refuses the context rather than serving a response
	 * without the template, so the whole request fails.
	 */
	public function test_edit_context_refused_without_edit_capability() {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id  = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );
		update_post_meta( $post_id, MetaDescription\META_KEY, '%%excerpt%% %%sep%% %%title%%' );

		wp_set_current_user( $other_id );
		$request = new WP_REST_Request( 'GET', "/wp/v2/posts/{$post_id}" );
		$request->set_param( 'context', 'edit' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status(), 'The request should be refused.' );
		$this->assertStringNotContainsString( '%%', (string) wp_json_encode( $response->get_data() ), 'No template should be sent.' );
	}

	/**
	 * Test the raw template is only prepared for a user editing the post.
	 *
	 * The capability is checked for the post itself rather than taken from
	 * the context of the request, so the template is only ever prepared for
	 * a user who can write it.
	 */
	public function test_raw_description_prepared_with_the_edit_capability() {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id  = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );
		update_post_meta( $post_id, MetaDescription\META_KEY, '%%excerpt%% %%sep%% %%title%%' );

		$request = new WP_REST_Request( 'GET', "/wp/v2/posts/{$post_id}" );
		$request->set_param( 'context', 'edit' );

		wp_set_current_user( $other_id );
		$field = Rest\get_post_field( array( 'id' => $post_id ), Rest\FIELD_NAME, $request );

		$this->assertArrayNotHasKey( 'raw', $field['description'], 'The template should not be prepared for another author.' );
		$this->assertArrayNotHasKey( 'generated_excerpt', $field, 'The generated excerpt should not be prepared for another author.' );

		wp_set_current_user( $author_id );
		$field = Rest\get_post_field( array( 'id' => $post_id ), Rest\FIELD_NAME, $request );

		$this->assertArrayHasKey( 'raw', $field['description'], 'The template should be prepared for the post\'s author.' );
	}

	/**
	 * Test the rendered description is the description rendered for the post.
	 */
	public function test_rendered_description_matches_the_meta_tag() {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'A described post',
				'post_excerpt' => 'The excerpt of the post.',
			)
		);
		update_post_meta( $post_id, MetaDescription\META_KEY, '%%title%% %%sep%% %%sitename%%' );

		$data = $this->get_post_via_rest( $post_id );

		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame(
			$this->get_current_meta_description(),
			$data[ Rest\FIELD_NAME ]['description']['rendered']
		);
	}

	/**
	 * Test a password protected post has no rendered description.
	 */
	public function test_rendered_description_empty_for_password_protected_post() {
		$post_id = self::factory()->post->create(
			array(
				'post_password' => 'secret',
				'post_excerpt'  => 'The excerpt of the post.',
			)
		);
		update_post_meta( $post_id, MetaDescription\META_KEY, '%%excerpt%%' );

		$data = $this->get_post_via_rest( $post_id );

		$this->assertSame( '', $data[ Rest\FIELD_NAME ]['description']['rendered'] );
	}

	/**
	 * Test the generated excerpt is sent to a user editing the post.
	 */
	public function test_generated_excerpt_in_edit_context() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $user_id,
				'post_excerpt' => '',
				'post_content' => 'Content that becomes the generated excerpt.',
			)
		);

		$data = $this->get_post_via_rest( $post_id, 'edit', $user_id );

		$this->assertSame(
			'Content that becomes the generated excerpt.',
			$data[ Rest\FIELD_NAME ]['generated_excerpt']
		);
	}

	/**
	 * Test a post's description is saved via the REST API.
	 */
	public function test_description_saved_via_rest() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'description' => array( 'raw' => 'Saved from the editor.' ) ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( 'Saved from the editor.', get_post_meta( $post_id, MetaDescription\META_KEY, true ) );
	}

	/**
	 * Test a post's description is saved when it is sent as a string.
	 *
	 * Core accepts the content and the excerpt of a post either way.
	 */
	public function test_description_saved_as_a_string() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'description' => 'Saved as a string.' ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( 'Saved as a string.', get_post_meta( $post_id, MetaDescription\META_KEY, true ) );
	}

	/**
	 * Test the rendered description sent back is the description saved.
	 */
	public function test_rendered_description_updated_by_a_save() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_author' => $user_id,
				'post_title'  => 'A described post',
			)
		);

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'description' => array( 'raw' => 'About %%title%%.' ) ),
			$user_id
		);
		$data     = $response->get_data();

		$this->assertSame( 'About A described post.', $data[ Rest\FIELD_NAME ]['description']['rendered'] );
	}

	/**
	 * Test a description the post already has is deleted via the REST API.
	 */
	public function test_default_description_deleted_via_rest() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_post_meta( $post_id, MetaDescription\META_KEY, 'Saved from the editor.' );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'description' => array( 'raw' => '%%excerpt%%' ) ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertFalse( $this->has_stored_description( $post_id ), 'The stored description should be deleted.' );
	}

	/**
	 * Test the rendered description is read only.
	 */
	public function test_rendered_description_not_saved() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'description' => array( 'rendered' => 'Written to the rendered value.' ) ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertFalse( $this->has_stored_description( $post_id ), 'Nothing should be stored.' );
	}

	/**
	 * Test a user who can not edit the post can not save a description.
	 */
	public function test_description_not_saved_without_edit_capability() {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id  = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'description' => array( 'raw' => 'Not mine to write.' ) ),
			$other_id
		);

		$this->assertGreaterThanOrEqual( 400, $response->get_status(), 'The request should fail.' );
		$this->assertFalse( $this->has_stored_description( $post_id ), 'The description should not be stored.' );
	}

	/**
	 * Test the field is in the schema of the supported post types.
	 *
	 * @dataProvider data_field_in_schema
	 *
	 * @param string $rest_base REST base of the post type.
	 */
	public function test_field_in_schema( $rest_base ) {
		$request = new WP_REST_Request( 'OPTIONS', "/wp/v2/{$rest_base}" );
		$data    = rest_get_server()->dispatch( $request )->get_data();

		$this->assertArrayHasKey( Rest\FIELD_NAME, $data['schema']['properties'], 'The field should be in the schema.' );

		$field = $data['schema']['properties'][ Rest\FIELD_NAME ];

		$this->assertSameSets( array( 'view', 'edit' ), $field['context'], 'The field should be in the view and edit contexts.' );
		$this->assertSameSets( array( 'edit' ), $field['properties']['description']['properties']['raw']['context'], 'The template should be in the edit context alone.' );
		$this->assertSameSets( array( 'view', 'edit' ), $field['properties']['description']['properties']['rendered']['context'], 'The rendered description should be in the view and edit contexts.' );
		$this->assertTrue( $field['properties']['description']['properties']['rendered']['readonly'], 'The rendered description should be read only.' );
		$this->assertSameSets( array( 'edit' ), $field['properties']['generated_excerpt']['context'], 'The generated excerpt should be in the edit context alone.' );
		$this->assertTrue( $field['properties']['generated_excerpt']['readonly'], 'The generated excerpt should be read only.' );
	}

	/**
	 * Data provider for test_field_in_schema.
	 *
	 * @return array[] Test data.
	 */
	public function data_field_in_schema() {
		return array(
			'posts'              => array( 'posts' ),
			'pages'              => array( 'pages' ),
			'public custom type' => array( 'vbs_rest' ),
		);
	}

	/**
	 * Test the field is not registered for unsupported post types.
	 *
	 * @dataProvider data_field_not_registered
	 *
	 * @param string $post_type Post type.
	 */
	public function test_field_not_registered( $post_type ) {
		global $wp_rest_additional_fields;

		// The fields are registered on the REST API's own hook.
		rest_get_server();

		$fields = isset( $wp_rest_additional_fields[ $post_type ] ) ? $wp_rest_additional_fields[ $post_type ] : array();

		$this->assertArrayNotHasKey( Rest\FIELD_NAME, $fields );
	}

	/**
	 * Data provider for test_field_not_registered.
	 *
	 * @return array[] Test data.
	 */
	public function data_field_not_registered() {
		return array(
			'attachment'           => array( 'attachment' ),
			'non-public post type' => array( 'vbs_rest_private' ),
		);
	}
}
