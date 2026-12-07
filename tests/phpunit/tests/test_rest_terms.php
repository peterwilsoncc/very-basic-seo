<?php
/**
 * Test the plugin's REST API field for terms.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Rest;
use PWCC\VeryBasicSEO\Terms;
use WP_REST_Request;

/**
 * Test the plugin's REST API field for terms.
 *
 * A term's settings are in the plugin's own `very_basic_seo` field, in the
 * shape the field takes for a post: each setting has a raw value, which is
 * the template as it is written, and a rendered value, which is what the
 * term's archive is given. The raw values are only sent to the users who can
 * edit the term, who are the only users who can write them.
 *
 * They are not in the term's meta: meta is sent in the view context, where a
 * raw template would be public.
 */
class Test_Rest_Terms extends Test_Case {

	/**
	 * Set up each test.
	 *
	 * The REST API server is rebuilt for each test, as Test_Rest does: the
	 * plugin's fields are registered on `rest_api_init`.
	 */
	public function set_up() {
		parent::set_up();

		unset( $GLOBALS['wp_rest_server'] );
		rest_get_server();
	}

	/**
	 * Request a term from the REST API.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $context Optional. Request context. Default view.
	 * @param int    $user_id Optional. User making the request. Default none.
	 * @return array The response data.
	 */
	public function get_term_via_rest( $term_id, $context = 'view', $user_id = 0 ) {
		wp_set_current_user( $user_id );

		$request = new WP_REST_Request( 'GET', "/wp/v2/categories/{$term_id}" );
		$request->set_param( 'context', $context );

		return rest_get_server()->dispatch( $request )->get_data();
	}

	/**
	 * Make a REST API request to update a term's settings.
	 *
	 * @param int   $term_id Term ID.
	 * @param mixed $value   The value of the plugin's field.
	 * @param int   $user_id User making the request.
	 * @return \WP_REST_Response The response.
	 */
	public function update_term_via_rest( $term_id, $value, $user_id ) {
		wp_set_current_user( $user_id );

		$request = new WP_REST_Request( 'POST', "/wp/v2/categories/{$term_id}" );
		$request->set_body_params( array( Rest\FIELD_NAME => $value ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Whether a term has one of the plugin's settings stored.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $setting Setting name.
	 * @return bool Whether the meta exists.
	 */
	public function has_stored_setting( $term_id, $setting ) {
		return metadata_exists( 'term', $term_id, Terms\get_setting_meta_key( $setting ) );
	}

	/**
	 * Test the rendered settings are sent in the view context.
	 */
	public function test_rendered_settings_in_view_context() {
		$term_id = self::factory()->category->create( array( 'name' => 'A category' ) );
		update_term_meta( $term_id, Terms\get_setting_meta_key( 'title' ), '%%term_title%% %%sep%% %%sitename%%' );
		update_term_meta( $term_id, Terms\get_setting_meta_key( 'description' ), 'About %%term_title%%.' );

		$data = $this->get_term_via_rest( $term_id );

		$this->assertArrayHasKey( Rest\FIELD_NAME, $data, 'The plugin\'s field should be in the response.' );
		$this->assertSame(
			'A category - ' . get_option( 'blogname' ),
			$data[ Rest\FIELD_NAME ]['title']['rendered'],
			'The title should be sent with its placeholders replaced.'
		);
		$this->assertSame(
			'About A category.',
			$data[ Rest\FIELD_NAME ]['description']['rendered'],
			'The description should be sent with its placeholders replaced.'
		);
		$this->assertStringNotContainsString(
			'noindex',
			$data[ Rest\FIELD_NAME ]['robots']['rendered'],
			'An indexed term should not render the noindex directive.'
		);
	}

	/**
	 * Test the raw templates are not sent in the view context.
	 */
	public function test_raw_settings_not_in_view_context() {
		$term_id = self::factory()->category->create();
		update_term_meta( $term_id, Terms\get_setting_meta_key( 'title' ), '%%term_title%% %%sep%% %%sitename%%' );
		update_term_meta( $term_id, Terms\get_setting_meta_key( 'description' ), '%%term_description%%' );

		$data = $this->get_term_via_rest( $term_id );

		$this->assertArrayNotHasKey( 'raw', $data[ Rest\FIELD_NAME ]['title'], 'The title template should not be sent.' );
		$this->assertArrayNotHasKey( 'raw', $data[ Rest\FIELD_NAME ]['description'], 'The description template should not be sent.' );
		$this->assertArrayNotHasKey( 'raw', $data[ Rest\FIELD_NAME ]['robots'], 'The robots setting should not be sent.' );
		$this->assertStringNotContainsString( '%%', (string) wp_json_encode( $data ), 'No placeholder should be sent in the view context.' );
	}

	/**
	 * Test the term's settings are not sent as term meta.
	 *
	 * @dataProvider data_settings_not_in_meta
	 *
	 * @param string $context Request context.
	 */
	public function test_settings_not_in_meta( $context ) {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$term_id = self::factory()->category->create();
		update_term_meta( $term_id, Terms\get_setting_meta_key( 'title' ), '%%term_title%%' );

		$data = $this->get_term_via_rest( $term_id, $context, $user_id );

		foreach ( array_keys( Terms\get_term_settings() ) as $setting ) {
			$this->assertArrayNotHasKey(
				Terms\get_setting_meta_key( $setting ),
				isset( $data['meta'] ) ? $data['meta'] : array(),
				"The {$setting} setting should not be in the term's meta."
			);
		}
	}

	/**
	 * Data provider for test_settings_not_in_meta.
	 *
	 * @return array[] Test data.
	 */
	public function data_settings_not_in_meta() {
		return array(
			'view context' => array( 'view' ),
			'edit context' => array( 'edit' ),
		);
	}

	/**
	 * Test the raw settings are sent to a user editing the term.
	 */
	public function test_raw_settings_in_edit_context() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$term_id = self::factory()->category->create( array( 'name' => 'A category' ) );
		update_term_meta( $term_id, Terms\get_setting_meta_key( 'title' ), '%%term_title%% %%sep%% %%sitename%%' );
		update_term_meta( $term_id, Terms\get_setting_meta_key( 'description' ), 'About %%term_title%%.' );
		update_term_meta( $term_id, self::NOINDEX_META_KEY, 'noindex' );

		$data = $this->get_term_via_rest( $term_id, 'edit', $user_id );

		$this->assertSame(
			'%%term_title%% %%sep%% %%sitename%%',
			$data[ Rest\FIELD_NAME ]['title']['raw'],
			'The title template should be sent as it is written.'
		);
		$this->assertSame(
			'About %%term_title%%.',
			$data[ Rest\FIELD_NAME ]['description']['raw'],
			'The description template should be sent as it is written.'
		);
		$this->assertSame(
			array( 'noindex' => true ),
			$data[ Rest\FIELD_NAME ]['robots']['raw'],
			'The directives the term sets should be sent.'
		);
		$this->assertStringContainsString(
			'noindex',
			$data[ Rest\FIELD_NAME ]['robots']['rendered'],
			'The rendered directives should be sent too.'
		);
	}

	/**
	 * Test a term without settings sends the values it follows.
	 */
	public function test_raw_settings_empty_without_settings() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$term_id = self::factory()->category->create();

		$data = $this->get_term_via_rest( $term_id, 'edit', $user_id );

		$this->assertSame( '', $data[ Rest\FIELD_NAME ]['title']['raw'], 'The title template should be empty.' );
		$this->assertSame( '', $data[ Rest\FIELD_NAME ]['description']['raw'], 'The description template should be empty.' );
		$this->assertSame(
			array( 'noindex' => null ),
			$data[ Rest\FIELD_NAME ]['robots']['raw'],
			'A term following its taxonomy\'s setting should send null.'
		);
	}

	/**
	 * Test a user editing the term can write its settings.
	 */
	public function test_settings_written_via_rest() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$term_id = self::factory()->category->create();

		$response = $this->update_term_via_rest(
			$term_id,
			array(
				'title'       => array( 'raw' => '%%term_title%% %%sep%% %%sitename%%' ),
				'description' => array( 'raw' => 'About %%term_title%%.' ),
				'robots'      => array( 'raw' => array( 'noindex' => true ) ),
			),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( '%%term_title%% %%sep%% %%sitename%%', Terms\get_term_setting( $term_id, 'title' ), 'The title should be stored.' );
		$this->assertSame( 'About %%term_title%%.', Terms\get_term_setting( $term_id, 'description' ), 'The description should be stored.' );
		$this->assertSame( 'noindex', Terms\get_term_setting( $term_id, 'noindex' ), 'The directive should be stored.' );

		$data = $response->get_data();
		$this->assertSame(
			'%%term_title%% %%sep%% %%sitename%%',
			$data[ Rest\FIELD_NAME ]['title']['raw'],
			'The response should send the stored template back.'
		);
	}

	/**
	 * Test a setting is accepted as a string as well as an object.
	 */
	public function test_setting_written_as_a_string() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$term_id = self::factory()->category->create();

		$response = $this->update_term_via_rest(
			$term_id,
			array( 'description' => 'A description.' ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( 'A description.', Terms\get_term_setting( $term_id, 'description' ), 'The description should be stored.' );
	}

	/**
	 * Test a setting written as empty is deleted rather than stored.
	 *
	 * @dataProvider data_empty_setting_deleted
	 *
	 * @param string $setting Setting name.
	 * @param mixed  $written The raw value written.
	 */
	public function test_empty_setting_deleted( $setting, $written ) {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$term_id = self::factory()->category->create();
		update_term_meta( $term_id, Terms\get_setting_meta_key( $setting ), 'Something of its own.' );

		$response = $this->update_term_via_rest(
			$term_id,
			array( $setting => array( 'raw' => $written ) ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertFalse( $this->has_stored_setting( $term_id, $setting ), 'The setting should not be stored.' );
	}

	/**
	 * Data provider for test_empty_setting_deleted.
	 *
	 * @return array[] Test data.
	 */
	public function data_empty_setting_deleted() {
		return array(
			'empty title'            => array( 'title', '' ),
			'empty description'      => array( 'description', '' ),
			'title written as null'  => array( 'title', null ),
			'description as null'    => array( 'description', null ),
			'whitespace description' => array( 'description', '   ' ),
		);
	}

	/**
	 * Test a directive the term follows is deleted rather than stored.
	 */
	public function test_followed_directive_deleted() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$term_id = self::factory()->category->create();
		update_term_meta( $term_id, self::NOINDEX_META_KEY, 'noindex' );

		$response = $this->update_term_via_rest(
			$term_id,
			array( 'robots' => array( 'raw' => array( 'noindex' => null ) ) ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertFalse( metadata_exists( 'term', $term_id, self::NOINDEX_META_KEY ), 'The directive should not be stored.' );
	}

	/**
	 * Test a term can override a directive its taxonomy gives it.
	 */
	public function test_overridden_directive_written() {
		$this->set_option( 'very_basic_seo', array( 'noindex_taxonomies' => array( 'category' ) ) );

		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$term_id = self::factory()->category->create();

		$response = $this->update_term_via_rest(
			$term_id,
			array( 'robots' => array( 'raw' => array( 'noindex' => false ) ) ),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertSame( 'index', get_term_meta( $term_id, self::NOINDEX_META_KEY, true ), 'The override should be stored.' );

		$data = $this->get_term_via_rest( $term_id, 'edit', $user_id );
		$this->assertStringNotContainsString(
			'noindex',
			$data[ Rest\FIELD_NAME ]['robots']['rendered'],
			'The term should not render the directive it overrides.'
		);
	}

	/**
	 * Test a request writing an invalid setting is rejected.
	 *
	 * @dataProvider data_invalid_settings_rejected
	 *
	 * @param array  $value The value of the plugin's field.
	 * @param string $code  Expected error code.
	 */
	public function test_invalid_settings_rejected( $value, $code ) {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$term_id = self::factory()->category->create();

		$response = $this->update_term_via_rest( $term_id, $value, $user_id );

		$this->assertSame( 400, $response->get_status(), 'The request should be rejected.' );
		$this->assertSame( $code, $response->as_error()->get_error_code(), 'The error should name the setting.' );
		$this->assertFalse( $this->has_stored_setting( $term_id, 'title' ), 'Nothing should be stored.' );
	}

	/**
	 * Data provider for test_invalid_settings_rejected.
	 *
	 * @return array[] Test data.
	 */
	public function data_invalid_settings_rejected() {
		return array(
			'title as an array'       => array(
				array( 'title' => array( 'raw' => array( 'A title' ) ) ),
				'very_basic_seo_invalid_title',
			),
			'description as a number' => array(
				array( 'description' => array( 'raw' => 42 ) ),
				'very_basic_seo_invalid_description',
			),
			'robots as a string'      => array(
				array( 'robots' => array( 'raw' => 'noindex' ) ),
				'very_basic_seo_invalid_robots',
			),
			'an unknown directive'    => array(
				array( 'robots' => array( 'raw' => array( 'nofollow' => true ) ) ),
				'very_basic_seo_invalid_robots',
			),
			'a directive as a string' => array(
				array( 'robots' => array( 'raw' => array( 'noindex' => 'yes' ) ) ),
				'very_basic_seo_invalid_robots',
			),
		);
	}

	/**
	 * Test a request writing nothing is accepted.
	 *
	 * The rendered values are read only: a request sending a response back as
	 * it was given it writes nothing.
	 */
	public function test_rendered_values_are_read_only() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$term_id = self::factory()->category->create();

		$response = $this->update_term_via_rest(
			$term_id,
			array(
				'title'       => array( 'rendered' => 'A rendered title' ),
				'description' => array( 'rendered' => 'A rendered description' ),
				'robots'      => array( 'rendered' => 'noindex, follow' ),
			),
			$user_id
		);

		$this->assertSame( 200, $response->get_status(), 'The request should succeed.' );
		$this->assertFalse( $this->has_stored_setting( $term_id, 'title' ), 'The title should not be stored.' );
		$this->assertFalse( $this->has_stored_setting( $term_id, 'description' ), 'The description should not be stored.' );
		$this->assertFalse( metadata_exists( 'term', $term_id, self::NOINDEX_META_KEY ), 'The directive should not be stored.' );
	}

	/**
	 * Test a user who can not edit the term can not write its settings.
	 *
	 * The REST API turns the request away before the field is written, so the
	 * field's own check is tested directly: it is the check that travels with
	 * the setting.
	 */
	public function test_settings_not_written_without_the_capability() {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$term_id = self::factory()->category->create();

		wp_set_current_user( $user_id );

		$written = Rest\update_term_field(
			array( 'title' => array( 'raw' => 'A title' ) ),
			get_term( $term_id )
		);

		$this->assertWPError( $written, 'The settings should not be written.' );
		$this->assertSame( 'very_basic_seo_cannot_edit', $written->get_error_code(), 'The error should name the capability.' );
		$this->assertFalse( $this->has_stored_setting( $term_id, 'title' ), 'Nothing should be stored.' );
	}

	/**
	 * Test the field is registered for the supported taxonomies.
	 */
	public function test_field_registered_for_supported_taxonomies() {
		$term_id = self::factory()->tag->create( array( 'name' => 'A tag' ) );

		$request = new WP_REST_Request( 'GET', "/wp/v2/tags/{$term_id}" );
		$data    = rest_get_server()->dispatch( $request )->get_data();

		$this->assertArrayHasKey( Rest\FIELD_NAME, $data, 'The field should be sent for a tag.' );
		$this->assertArrayHasKey( 'rendered', $data[ Rest\FIELD_NAME ]['title'], 'The tag\'s title should be rendered.' );
	}
}
