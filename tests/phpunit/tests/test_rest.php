<?php
/**
 * Test the plugin's REST API field.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Rest;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Schema;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\Titles;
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
 *
 * The robots setting is in the same field, in the same shape for a different
 * reason: a post sets a directive, overrides one it would inherit, or follows
 * what it is given, and only the rendered directives say what following them
 * comes to. Its raw value is an object of directives, so a directive added
 * later is a property rather than a shape to change.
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

		// The meta is registered on init, before the test post types.
		MetaDescription\register_description_meta();
		Titles\register_title_meta();
		Social\register_social_meta();
		Schema\register_schema_meta();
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
	 * Whether a post has a title template stored.
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether the meta exists.
	 */
	public function has_stored_title( $post_id ) {
		return metadata_exists( 'post', $post_id, Titles\META_KEY );
	}

	/**
	 * Whether a post has a robots setting stored.
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether the meta exists.
	 */
	public function has_stored_robots( $post_id ) {
		return metadata_exists( 'post', $post_id, self::NOINDEX_META_KEY );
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
	 * Test a description reading as the post type's is stored via the REST API.
	 *
	 * The field shows the post type's description as its placeholder, but a
	 * description the writer typed is the post's own, whatever it says.
	 */
	public function test_description_matching_the_post_type_stored_via_rest() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_post_meta( $post_id, MetaDescription\META_KEY, 'Saved from the editor.' );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'description' => array( 'raw' => '%%excerpt%%' ) ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( '%%excerpt%%', get_post_meta( $post_id, MetaDescription\META_KEY, true ), 'The description should be stored.' );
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
	 * Test the rendered robots directives are sent in the view context.
	 *
	 * @dataProvider data_rendered_robots_in_view_context
	 *
	 * @param string $setting  The post's robots setting.
	 * @param string $expected Expected rendered directives.
	 */
	public function test_rendered_robots_in_view_context( $setting, $expected ) {
		$post_id = self::factory()->post->create();

		if ( '' !== $setting ) {
			update_post_meta( $post_id, self::NOINDEX_META_KEY, $setting );
		}

		$data = $this->get_post_via_rest( $post_id );

		$this->assertSame( $expected, $data[ Rest\FIELD_NAME ]['robots']['rendered'] );
	}

	/**
	 * Data provider for test_rendered_robots_in_view_context.
	 *
	 * @return array[] Test data.
	 */
	public function data_rendered_robots_in_view_context() {
		return array(
			'default' => array( '', 'max-image-preview:large' ),
			'index'   => array( 'index', 'max-image-preview:large' ),
			'noindex' => array( 'noindex', 'max-image-preview:large, noindex, follow' ),
		);
	}

	/**
	 * Test the post's own robots setting is not sent in the view context.
	 */
	public function test_raw_robots_not_in_view_context() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, self::NOINDEX_META_KEY, 'noindex' );

		$data = $this->get_post_via_rest( $post_id );

		$this->assertArrayNotHasKey( 'raw', $data[ Rest\FIELD_NAME ]['robots'] );
	}

	/**
	 * Test the directives a post sets are sent to a user editing the post.
	 *
	 * @dataProvider data_raw_robots_in_edit_context
	 *
	 * @param string    $setting  The post's robots setting, as it is stored.
	 * @param bool|null $expected Expected value of the post's noindex directive.
	 */
	public function test_raw_robots_in_edit_context( $setting, $expected ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		if ( '' !== $setting ) {
			update_post_meta( $post_id, self::NOINDEX_META_KEY, $setting );
		}

		$data = $this->get_post_via_rest( $post_id, 'edit', $user_id );

		$this->assertSame(
			array( 'noindex' => $expected ),
			$data[ Rest\FIELD_NAME ]['robots']['raw'],
			'The post should send every directive it can set.'
		);
	}

	/**
	 * Data provider for test_raw_robots_in_edit_context.
	 *
	 * @return array[] Test data.
	 */
	public function data_raw_robots_in_edit_context() {
		return array(
			'default' => array( '', null ),
			'index'   => array( 'index', false ),
			'noindex' => array( 'noindex', true ),
		);
	}

	/**
	 * Test the robots setting is not sent as post meta.
	 *
	 * @dataProvider data_description_not_in_meta
	 *
	 * @param string $context Request context.
	 */
	public function test_robots_not_in_meta( $context ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_post_meta( $post_id, self::NOINDEX_META_KEY, 'noindex' );

		$data = $this->get_post_via_rest( $post_id, $context, $user_id );

		$this->assertArrayNotHasKey( self::NOINDEX_META_KEY, $data['meta'] );
	}

	/**
	 * Test the rendered directives are the directives rendered for the post.
	 *
	 * @dataProvider data_rendered_robots_matches_the_meta_tag
	 *
	 * @param string $setting The post's robots setting.
	 */
	public function test_rendered_robots_matches_the_meta_tag( $setting ) {
		$post_id = self::factory()->post->create();

		if ( '' !== $setting ) {
			update_post_meta( $post_id, self::NOINDEX_META_KEY, $setting );
		}

		$data = $this->get_post_via_rest( $post_id );

		$this->go_to( get_permalink( $post_id ) );
		$rendered = $this->get_rendered_meta_tags();

		$this->assertSame(
			$rendered['robots'][0],
			$data[ Rest\FIELD_NAME ]['robots']['rendered']
		);
	}

	/**
	 * Data provider for test_rendered_robots_matches_the_meta_tag.
	 *
	 * @return array[] Test data.
	 */
	public function data_rendered_robots_matches_the_meta_tag() {
		return array(
			'default' => array( '' ),
			'index'   => array( 'index' ),
			'noindex' => array( 'noindex' ),
		);
	}

	/**
	 * Test the rendered directives follow the post type's setting.
	 */
	public function test_rendered_robots_follows_the_post_type_setting() {
		$this->set_option( 'very_basic_seo', array( 'noindex_post_types' => array( 'post' ) ) );
		$post_id = self::factory()->post->create();

		$data = $this->get_post_via_rest( $post_id );

		$this->assertSame(
			'max-image-preview:large, noindex, follow',
			$data[ Rest\FIELD_NAME ]['robots']['rendered'],
			'A post on its default should follow its post type.'
		);
	}

	/**
	 * Test a post's robots directives are saved via the REST API.
	 *
	 * @dataProvider data_robots_saved_via_rest
	 *
	 * @param string|null $initial  Initial robots setting, null for the default.
	 * @param mixed       $value    The value of the robots setting in the request.
	 * @param string      $expected Expected robots setting, as it is stored.
	 */
	public function test_robots_saved_via_rest( $initial, $value, $expected ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		if ( null !== $initial ) {
			update_post_meta( $post_id, self::NOINDEX_META_KEY, $initial );
		}

		$response = $this->update_post_via_rest( $post_id, array( 'robots' => $value ), $user_id );

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( $expected, Robots\get_stored_directive( $post_id, 'noindex' ), 'The setting should be saved.' );
		$this->assertSame( '' !== $expected, $this->has_stored_robots( $post_id ), 'A directive the post does not set should not be stored.' );
		$this->assertSame(
			Robots\get_post_robots_settings( $post_id ),
			$response->get_data()[ Rest\FIELD_NAME ]['robots']['raw'],
			'The response should send the directives back.'
		);
	}

	/**
	 * Data provider for test_robots_saved_via_rest.
	 *
	 * @return array[] Test data.
	 */
	public function data_robots_saved_via_rest() {
		return array(
			'set noindex'        => array( null, array( 'raw' => array( 'noindex' => true ) ), 'noindex' ),
			'override noindex'   => array( null, array( 'raw' => array( 'noindex' => false ) ), 'index' ),
			'follow the default' => array( null, array( 'raw' => array( 'noindex' => null ) ), '' ),
			'noindex to index'   => array( 'noindex', array( 'raw' => array( 'noindex' => false ) ), 'index' ),
			'noindex to default' => array( 'noindex', array( 'raw' => array( 'noindex' => null ) ), '' ),
			'index to default'   => array( 'index', array( 'raw' => array( 'noindex' => null ) ), '' ),
			'raw as null'        => array( 'noindex', array( 'raw' => null ), 'noindex' ),
		);
	}

	/**
	 * Test a request only writes the directives it names.
	 *
	 * The directives are the post's to set one at a time, so a request
	 * writing one leaves the rest as they are.
	 */
	public function test_robots_directives_left_alone_by_a_save() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_post_meta( $post_id, self::NOINDEX_META_KEY, 'noindex' );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'robots' => array( 'raw' => array() ) ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( 'noindex', Robots\get_stored_directive( $post_id, 'noindex' ), 'The directive should be left as it is.' );
	}

	/**
	 * Test the REST API rejects an invalid robots setting.
	 *
	 * @dataProvider data_invalid_robots_rejected
	 *
	 * @param mixed $value The value of the robots setting in the request.
	 */
	public function test_invalid_robots_rejected( $value ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest( $post_id, array( 'robots' => $value ), $user_id );

		$this->assertSame( 400, $response->get_status(), 'The request should be rejected.' );
		$this->assertFalse( $this->has_stored_robots( $post_id ), 'Nothing should be stored.' );
	}

	/**
	 * Data provider for test_invalid_robots_rejected.
	 *
	 * @return array[] Test data.
	 */
	public function data_invalid_robots_rejected() {
		return array(
			'a directive the post can not set' => array( array( 'raw' => array( 'nofollow' => true ) ) ),
			'a directive that is not boolean'  => array( array( 'raw' => array( 'noindex' => 'noindex' ) ) ),
			'a string'                         => array( array( 'raw' => 'noindex' ) ),
			'a string without the object'      => array( 'noindex' ),
		);
	}

	/**
	 * Test a setting is not saved when another in the same request is invalid.
	 */
	public function test_nothing_saved_when_a_setting_is_invalid() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array(
				'description' => array( 'raw' => 'Saved from the editor.' ),
				'robots'      => array( 'raw' => array( 'noindex' => 'noindex' ) ),
			),
			$user_id
		);

		$this->assertSame( 400, $response->get_status(), 'The request should be rejected.' );
		$this->assertFalse( $this->has_stored_description( $post_id ), 'The description should not be stored.' );
	}

	/**
	 * Test the REST API rejects a description that is not a string.
	 */
	public function test_invalid_description_rejected() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'description' => array( 'raw' => array( 'Not a string.' ) ) ),
			$user_id
		);

		$this->assertSame( 400, $response->get_status(), 'The request should be rejected.' );
		$this->assertFalse( $this->has_stored_description( $post_id ), 'Nothing should be stored.' );
	}

	/**
	 * Test a user who can not edit the post can not save its robots setting.
	 */
	public function test_robots_not_saved_without_edit_capability() {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id  = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'robots' => array( 'raw' => array( 'noindex' => true ) ) ),
			$other_id
		);

		$this->assertGreaterThanOrEqual( 400, $response->get_status(), 'The request should fail.' );
		$this->assertFalse( $this->has_stored_robots( $post_id ), 'Nothing should be stored.' );
	}

	/**
	 * Test the description and the robots setting are saved together.
	 */
	public function test_description_and_robots_saved_together() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array(
				'description' => array( 'raw' => 'Saved from the editor.' ),
				'robots'      => array( 'raw' => array( 'noindex' => true ) ),
			),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( 'Saved from the editor.', get_post_meta( $post_id, MetaDescription\META_KEY, true ) );
		$this->assertSame( 'noindex', Robots\get_stored_directive( $post_id, 'noindex' ) );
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
		$this->assertSameSets( array( 'edit' ), $field['properties']['title']['properties']['raw']['context'], 'The title template should be in the edit context alone.' );
		$this->assertSameSets( array( 'view', 'edit' ), $field['properties']['title']['properties']['rendered']['context'], 'The rendered title should be in the view and edit contexts.' );
		$this->assertTrue( $field['properties']['title']['properties']['rendered']['readonly'], 'The rendered title should be read only.' );
		$raw = $field['properties']['robots']['properties']['raw'];

		$this->assertSameSets( array( 'edit' ), $raw['context'], 'The directives a post sets should be in the edit context alone.' );
		$this->assertSame( 'object', $raw['type'], 'The directives a post sets should be an object.' );
		$this->assertFalse( $raw['additionalProperties'], 'A directive the post can not set should be rejected.' );
		$this->assertSameSets( array_keys( Robots\POST_SETTINGS ), array_keys( $raw['properties'] ), 'Every directive a post can set should be in the schema.' );
		$this->assertSame( array( 'boolean', 'null' ), $raw['properties']['noindex']['type'], 'A directive should be true, false or null.' );
		$this->assertSameSets( array( 'view', 'edit' ), $field['properties']['robots']['properties']['rendered']['context'], 'The rendered directives should be in the view and edit contexts.' );
		$this->assertTrue( $field['properties']['robots']['properties']['rendered']['readonly'], 'The rendered directives should be read only.' );
		$this->assertSameSets( array( 'edit' ), $field['properties']['generated_excerpt']['context'], 'The generated excerpt should be in the edit context alone.' );
		$this->assertTrue( $field['properties']['generated_excerpt']['readonly'], 'The generated excerpt should be read only.' );
	}

	/**
	 * Test the rendered title is sent in the view context.
	 */
	public function test_rendered_title_in_view_context() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'A titled post' ) );
		update_post_meta( $post_id, Titles\META_KEY, '%%title%% %%sep%% %%sitename%%' );

		$data = $this->get_post_via_rest( $post_id );

		$this->assertSame(
			'A titled post - ' . get_bloginfo( 'name' ),
			$data[ Rest\FIELD_NAME ]['title']['rendered'],
			'The title should be sent with its placeholders replaced.'
		);
	}

	/**
	 * Test the rendered title of a post without a template of its own.
	 *
	 * The title is the one the post type's template gives it, which is the
	 * title the post is rendered with.
	 */
	public function test_rendered_title_without_a_template() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'A titled post' ) );

		$data = $this->get_post_via_rest( $post_id );

		$this->assertSame(
			'A titled post - ' . get_bloginfo( 'name' ),
			$data[ Rest\FIELD_NAME ]['title']['rendered']
		);
	}

	/**
	 * Test the raw title template is not sent in the view context.
	 */
	public function test_raw_title_not_in_view_context() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, Titles\META_KEY, '%%title%% %%sep%% %%sitename%%' );

		$data = $this->get_post_via_rest( $post_id );

		$this->assertArrayNotHasKey( 'raw', $data[ Rest\FIELD_NAME ]['title'], 'The template should not be sent.' );
	}

	/**
	 * Test the title template is not sent as post meta.
	 *
	 * @dataProvider data_description_not_in_meta
	 *
	 * @param string $context Request context.
	 */
	public function test_title_not_in_meta( $context ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_post_meta( $post_id, Titles\META_KEY, '%%title%% %%sep%% %%sitename%%' );

		$data = $this->get_post_via_rest( $post_id, $context, $user_id );

		$this->assertArrayNotHasKey( Titles\META_KEY, $data['meta'] );
	}

	/**
	 * Test the raw title template is sent to a user editing the post.
	 */
	public function test_raw_title_in_edit_context() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_author' => $user_id,
				'post_title'  => 'A titled post',
			)
		);
		update_post_meta( $post_id, Titles\META_KEY, '%%title%% %%sep%% %%sitename%%' );

		$data = $this->get_post_via_rest( $post_id, 'edit', $user_id );

		$this->assertSame(
			'%%title%% %%sep%% %%sitename%%',
			$data[ Rest\FIELD_NAME ]['title']['raw'],
			'The template should be sent as it is written.'
		);
		$this->assertSame(
			'A titled post - ' . get_bloginfo( 'name' ),
			$data[ Rest\FIELD_NAME ]['title']['rendered'],
			'The rendered title should be sent too.'
		);
	}

	/**
	 * Test a post without a title template sends an empty template.
	 */
	public function test_raw_title_empty_without_a_template() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$data = $this->get_post_via_rest( $post_id, 'edit', $user_id );

		$this->assertSame( '', $data[ Rest\FIELD_NAME ]['title']['raw'] );
	}

	/**
	 * Test the rendered title is the title the post is rendered with.
	 */
	public function test_rendered_title_matches_the_document_title() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'A titled post' ) );
		update_post_meta( $post_id, Titles\META_KEY, '%%title%% %%sep%% %%sitename%%' );

		$data = $this->get_post_via_rest( $post_id );

		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( wp_get_document_title(), $data[ Rest\FIELD_NAME ]['title']['rendered'] );
	}

	/**
	 * Test a title template is saved through the plugin's field.
	 *
	 * @dataProvider data_title_saved_via_rest
	 *
	 * @param mixed  $value    The value of the plugin's field.
	 * @param string $expected Expected stored template.
	 */
	public function test_title_saved_via_rest( $value, $expected ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest( $post_id, $value, $user_id );

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( $expected, Titles\get_post_title_template( $post_id ) );
	}

	/**
	 * Data provider for test_title_saved_via_rest.
	 *
	 * @return array[] Test data.
	 */
	public function data_title_saved_via_rest() {
		return array(
			'an object'           => array( array( 'title' => array( 'raw' => 'The SEO title' ) ), 'The SEO title' ),
			'the raw value alone' => array( array( 'title' => 'The SEO title' ), 'The SEO title' ),
			'a template'          => array( array( 'title' => array( 'raw' => '%%title%% %%sep%% %%sitename%%' ) ), '%%title%% %%sep%% %%sitename%%' ),
			'an empty template'   => array( array( 'title' => array( 'raw' => '' ) ), '' ),
			'a null template'     => array( array( 'title' => array( 'raw' => null ) ), '' ),
			'with a description'  => array(
				array(
					'title'       => array( 'raw' => 'The SEO title' ),
					'description' => array( 'raw' => 'The description' ),
				),
				'The SEO title',
			),
		);
	}

	/**
	 * Test a title template that is the post type's is stored via the REST API.
	 *
	 * The field shows the post type's title as its placeholder, but a title
	 * the writer typed is the post's own, whatever it says.
	 */
	public function test_title_matching_the_post_type_stored_via_rest() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_option( 'very_basic_seo', array( 'post_type_titles' => array( 'post' => 'The post type title' ) ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'title' => array( 'raw' => 'The post type title' ) ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( 'The post type title', get_post_meta( $post_id, Titles\META_KEY, true ), 'The title should be stored.' );
	}

	/**
	 * Test a title template is deleted by saving an empty one.
	 */
	public function test_title_deleted_via_rest() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_post_meta( $post_id, Titles\META_KEY, 'The SEO title' );

		$response = $this->update_post_via_rest( $post_id, array( 'title' => array( 'raw' => '' ) ), $user_id );

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertFalse( $this->has_stored_title( $post_id ), 'The stored template should be deleted.' );
	}

	/**
	 * Test the rendered title is read only.
	 */
	public function test_rendered_title_not_saved() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'title' => array( 'rendered' => 'Written to the rendered value.' ) ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertFalse( $this->has_stored_title( $post_id ), 'Nothing should be stored.' );
	}

	/**
	 * Test a title that is not a string is rejected.
	 */
	public function test_invalid_title_rejected() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest( $post_id, array( 'title' => array( 'raw' => array( 'An array' ) ) ), $user_id );

		$this->assertSame( 400, $response->get_status(), 'The request should be rejected.' );
		$this->assertFalse( $this->has_stored_title( $post_id ), 'Nothing should be stored.' );
	}

	/**
	 * Test a user who can not edit the post can not save a title.
	 */
	public function test_title_not_saved_without_edit_capability() {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$other_id  = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );

		$response = $this->update_post_via_rest(
			$post_id,
			array( 'title' => array( 'raw' => 'Not mine to write.' ) ),
			$other_id
		);

		$this->assertGreaterThanOrEqual( 400, $response->get_status(), 'The request should fail.' );
		$this->assertFalse( $this->has_stored_title( $post_id ), 'The title should not be stored.' );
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

	/**
	 * Whether a post has one of its sharing settings stored.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $setting Setting name, a key of `Social\POST_SETTINGS`.
	 * @return bool Whether the meta exists.
	 */
	public function has_stored_social( $post_id, $setting ) {
		return metadata_exists( 'post', $post_id, Social\get_setting_meta_key( $setting ) );
	}

	/**
	 * Test the rendered sharing settings are sent in the view context.
	 */
	public function test_rendered_social_in_view_context() {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'A shared post',
				'post_excerpt' => 'The excerpt of the post.',
			)
		);

		$field = $this->get_post_via_rest( $post_id )[ Rest\FIELD_NAME ];

		$this->assertSame(
			'A shared post - ' . get_bloginfo( 'name' ),
			$field['og_title']['rendered'],
			'The title the post is shared with is the title it is rendered with.'
		);
		$this->assertSame(
			'The excerpt of the post.',
			$field['og_description']['rendered'],
			'The description the post is shared with is the description it is rendered with.'
		);
		$this->assertSame(
			'summary',
			$field['twitter_card']['rendered'],
			'The card the post is shared as is the card type of the settings.'
		);
		$this->assertSame(
			'A shared post - ' . get_bloginfo( 'name' ),
			$field['twitter_title']['rendered'],
			'A card falls back to the title the post is shared with.'
		);
	}

	/**
	 * Test the raw sharing settings are not sent in the view context.
	 *
	 * @dataProvider data_raw_social_not_in_view_context
	 *
	 * @param string $setting Setting name, a key of `Social\POST_SETTINGS`.
	 */
	public function test_raw_social_not_in_view_context( $setting ) {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, Social\get_setting_meta_key( $setting ), 'og_image' === $setting ? 12 : 'summary_large_image' );

		$field = $this->get_post_via_rest( $post_id )[ Rest\FIELD_NAME ];

		$this->assertArrayHasKey( 'rendered', $field[ $setting ], 'The rendered value is public.' );
		$this->assertArrayNotHasKey( 'raw', $field[ $setting ], 'The raw value is not.' );
	}

	/**
	 * Data provider for test_raw_social_not_in_view_context.
	 *
	 * @return array[] Test data.
	 */
	public function data_raw_social_not_in_view_context() {
		return array(
			'a template' => array( 'og_title' ),
			'an image'   => array( 'og_image' ),
			'a card'     => array( 'twitter_card' ),
		);
	}

	/**
	 * Test the raw sharing settings are sent to a user editing the post.
	 */
	public function test_raw_social_in_edit_context() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create(
			array(
				'post_author' => $user_id,
				'post_title'  => 'A shared post',
			)
		);

		update_post_meta( $post_id, Social\get_setting_meta_key( 'og_title' ), 'Shared: %%title%%' );
		update_post_meta( $post_id, Social\get_setting_meta_key( 'twitter_card' ), 'summary_large_image' );

		$field = $this->get_post_via_rest( $post_id, 'edit', $user_id )[ Rest\FIELD_NAME ];

		$this->assertSame( 'Shared: %%title%%', $field['og_title']['raw'], 'The template is sent as it is written.' );
		$this->assertSame( 'Shared: A shared post', $field['og_title']['rendered'], 'The rendered title is sent too.' );
		$this->assertSame( 'summary_large_image', $field['twitter_card']['raw'], 'The card the post sets.' );
		$this->assertSame( 0, $field['og_image']['raw'], 'A post without an image of its own sends none.' );
		$this->assertSame( '', $field['og_description']['raw'], 'A post without a template of its own sends an empty one.' );
	}

	/**
	 * Test the sharing settings are not in the post's meta.
	 *
	 * @dataProvider data_social_not_in_meta
	 *
	 * @param string $context Request context.
	 */
	public function test_social_not_in_meta( $context ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_post_meta( $post_id, Social\get_setting_meta_key( 'og_title' ), 'Shared: %%title%%' );

		$data = $this->get_post_via_rest( $post_id, $context, $user_id );

		foreach ( Social\POST_SETTINGS as $storage ) {
			$this->assertArrayNotHasKey( $storage['meta_key_name'], $data['meta'] );
		}
	}

	/**
	 * Data provider for test_social_not_in_meta.
	 *
	 * @return array[] Test data.
	 */
	public function data_social_not_in_meta() {
		return array(
			'view context' => array( 'view' ),
			'edit context' => array( 'edit' ),
		);
	}

	/**
	 * Test a sharing setting is saved through the plugin's field.
	 *
	 * @dataProvider data_social_saved_via_rest
	 *
	 * @param string $setting  Setting name, a key of `Social\POST_SETTINGS`.
	 * @param mixed  $value    The value sent.
	 * @param mixed  $expected The value stored.
	 */
	public function test_social_saved_via_rest( $setting, $value, $expected ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest( $post_id, array( $setting => array( 'raw' => $value ) ), $user_id );

		$this->assertSame( 200, $response->get_status(), 'The request should be saved.' );
		$this->assertSame( $expected, Social\get_post_setting( $post_id, $setting ) );
	}

	/**
	 * Data provider for test_social_saved_via_rest.
	 *
	 * @return array[] Test data.
	 */
	public function data_social_saved_via_rest() {
		return array(
			'a template'           => array( 'og_title', 'Shared: %%title%%', 'Shared: %%title%%' ),
			'a description'        => array( 'og_description', 'Shared: %%excerpt%%', 'Shared: %%excerpt%%' ),
			'an image'             => array( 'og_image', 12, 12 ),
			'an image as a string' => array( 'og_image', '12', 12 ),
			'a card'               => array( 'twitter_card', 'summary_large_image', 'summary_large_image' ),
			'a card title'         => array( 'twitter_title', 'On a card', 'On a card' ),
		);
	}

	/**
	 * Test a sharing setting the post already has is not stored.
	 *
	 * @dataProvider data_default_social_not_stored_via_rest
	 *
	 * @param string $setting Setting name, a key of `Social\POST_SETTINGS`.
	 * @param mixed  $value   The value sent.
	 */
	public function test_default_social_not_stored_via_rest( $setting, $value ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest( $post_id, array( $setting => array( 'raw' => $value ) ), $user_id );

		$this->assertSame( 200, $response->get_status(), 'The request should be saved.' );
		$this->assertFalse( $this->has_stored_social( $post_id, $setting ), 'The default should not be stored.' );
	}

	/**
	 * Data provider for test_default_social_not_stored_via_rest.
	 *
	 * @return array[] Test data.
	 */
	public function data_default_social_not_stored_via_rest() {
		return array(
			'an empty template'  => array( 'og_title', '' ),
			'a template as null' => array( 'og_title', null ),
			'no image'           => array( 'og_image', 0 ),
			'no card'            => array( 'twitter_card', '' ),
		);
	}

	/**
	 * Test a stored sharing setting is deleted when it is written as nothing.
	 */
	public function test_social_deleted_via_rest() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_post_meta( $post_id, Social\get_setting_meta_key( 'og_title' ), 'Shared: %%title%%' );

		$this->update_post_via_rest( $post_id, array( 'og_title' => array( 'raw' => '' ) ), $user_id );

		$this->assertFalse( $this->has_stored_social( $post_id, 'og_title' ) );
	}

	/**
	 * Test a sharing setting the post can not store is rejected.
	 *
	 * @dataProvider data_invalid_social_rejected
	 *
	 * @param string $setting Setting name, a key of `Social\POST_SETTINGS`.
	 * @param mixed  $value   The value sent.
	 */
	public function test_invalid_social_rejected( $setting, $value ) {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest( $post_id, array( $setting => array( 'raw' => $value ) ), $user_id );

		$this->assertSame( 400, $response->get_status(), 'The request should be refused.' );
		$this->assertFalse( $this->has_stored_social( $post_id, $setting ), 'Nothing should be stored.' );
	}

	/**
	 * Data provider for test_invalid_social_rejected.
	 *
	 * @return array[] Test data.
	 */
	public function data_invalid_social_rejected() {
		return array(
			'a template as a number'        => array( 'og_title', 12 ),
			'a template as an array'        => array( 'og_title', array( 'raw' => 'A title' ) ),
			'an image that is not a number' => array( 'og_image', 'twelve' ),
			'a card that is not one'        => array( 'twitter_card', 'banner' ),
		);
	}

	/**
	 * Test the type a post is described as is public.
	 */
	public function test_rendered_schema_type_in_view_context() {
		$post_id = self::factory()->post->create();

		$field = $this->get_post_via_rest( $post_id )[ Rest\FIELD_NAME ];

		$this->assertSame( 'BlogPosting', $field['schema_type']['rendered'], 'A post is a blog entry.' );
		$this->assertArrayNotHasKey( 'raw', $field['schema_type'], 'What the post overrides is not public.' );
	}

	/**
	 * Test the type a post overrides its post type with is sent to its editor.
	 */
	public function test_raw_schema_type_in_edit_context() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		update_post_meta( $post_id, Schema\POST_META_KEY, 'NewsArticle' );

		$field = $this->get_post_via_rest( $post_id, 'edit', $user_id )[ Rest\FIELD_NAME ];

		$this->assertSame( 'NewsArticle', $field['schema_type']['raw'] );
		$this->assertSame( 'NewsArticle', $field['schema_type']['rendered'] );
	}

	/**
	 * Test the type a post is described as is saved through the plugin's field.
	 */
	public function test_schema_type_saved_via_rest() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest( $post_id, array( 'schema_type' => array( 'raw' => 'Article' ) ), $user_id );

		$this->assertSame( 200, $response->get_status(), 'The request should be saved.' );
		$this->assertSame( 'Article', Schema\get_post_setting( $post_id ) );
	}

	/**
	 * Test a post described as its post type would describe it is not stored.
	 */
	public function test_default_schema_type_not_stored_via_rest() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest( $post_id, array( 'schema_type' => array( 'raw' => '' ) ), $user_id );

		$this->assertSame( 200, $response->get_status(), 'The request should be saved.' );
		$this->assertFalse( metadata_exists( 'post', $post_id, Schema\POST_META_KEY ), 'Nothing should be stored.' );
	}

	/**
	 * Test a type a post can not be described as is refused.
	 */
	public function test_invalid_schema_type_rejected() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$response = $this->update_post_via_rest( $post_id, array( 'schema_type' => array( 'raw' => 'Recipe' ) ), $user_id );

		$this->assertSame( 400, $response->get_status(), 'The request should be refused.' );
		$this->assertFalse( metadata_exists( 'post', $post_id, Schema\POST_META_KEY ), 'Nothing should be stored.' );
	}

	/**
	 * Test the rendered sharing settings are read only.
	 */
	public function test_rendered_social_not_saved() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $user_id ) );

		$this->update_post_via_rest( $post_id, array( 'og_title' => array( 'rendered' => 'A rendered title' ) ), $user_id );

		$this->assertFalse( $this->has_stored_social( $post_id, 'og_title' ) );
	}
}
