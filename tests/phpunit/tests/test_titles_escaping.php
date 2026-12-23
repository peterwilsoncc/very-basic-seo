<?php
/**
 * Test the document title is escaped.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Rest;
use PWCC\VeryBasicSEO\Schema;
use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\Terms;
use PWCC\VeryBasicSEO\Titles;
use WP_REST_Request;

/**
 * Test the document title is escaped.
 *
 * WordPress stores titles, names and settings with their HTML entities
 * encoded, so a value can hold `&lt;/title&gt;` as text. The plugin converts
 * the title to plain text, decoding the entities, and returns it on
 * `pre_get_document_title`. Core returns a title from that filter as it is,
 * without the escaping it gives a title it builds itself, and prints it in
 * the `<title>` element. A decoded `</title>` would close the element and
 * whatever follows would be markup.
 *
 * Each test stores a value the way the interface that writes it does, then
 * renders the page that value is titled with:
 *
 * - Posts, pages and other post types: the post's title and its SEO title.
 *   The block editor on WordPress 7.2 and later (entity fields) and the
 *   panel on 7.1 and earlier both write the SEO title through the post's
 *   `very_basic_seo` REST API field, sending the field with the raw value
 *   of the setting replaced, so one request covers both interfaces.
 * - Terms of each supported taxonomy: the term's name and its SEO title. The
 *   SEO title is written by the term screens' form on every version, and by
 *   the term's `very_basic_seo` REST API field.
 * - Authors: the user's display name.
 * - The title templates of the settings, for every page they title. The
 *   settings page on WordPress 7.2 and later saves through the REST API's
 *   settings endpoint, the form on 7.1 and earlier through `options.php`.
 * - The front page: the site's title and tagline.
 *
 * Search results and 404s are titled by Core, and are tested to stay that
 * way.
 *
 * The meta description is tested for the post types and taxonomies that have
 * one of their own, through each interface that writes it.
 */
class Test_Titles_Escaping extends Test_Case {

	/**
	 * A value as WordPress stores it: text holding markup, with its entities
	 * encoded.
	 *
	 * @var string
	 */
	const PAYLOAD = '&lt;/title&gt;&lt;script id=probe&gt;window.probe=1&lt;/script&gt;';

	/**
	 * The value as text, with its entities decoded.
	 *
	 * @var string
	 */
	const PAYLOAD_TEXT = '</title><script id=probe>window.probe=1</script>';

	/**
	 * A value as WordPress stores it, holding quotes that would end an
	 * attribute's value.
	 *
	 * The meta description is an attribute's value. It is converted to plain
	 * text twice, and the second conversion removes the script of `PAYLOAD`
	 * along with its text, so its description would be empty.
	 *
	 * @var string
	 */
	const ATTRIBUTE_PAYLOAD = '&quot; data-probe=&quot;1';

	/**
	 * The attribute payload as text, with its entities decoded.
	 *
	 * @var string
	 */
	const ATTRIBUTE_PAYLOAD_TEXT = '" data-probe="1';

	/**
	 * The test post type, which has an archive.
	 *
	 * @var string
	 */
	const POST_TYPE = 'vbs_escaping';

	/**
	 * The test taxonomy.
	 *
	 * @var string
	 */
	const TAXONOMY = 'vbs_escaping_tax';

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Create shared fixtures.
	 *
	 * The test post type and taxonomy are registered first, as fixtures
	 * created before the tests set up.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::register_test_types();

		$date = '2025-06-15 12:00:00';

		self::$ids['subscriber'] = $factory->user->create( array( 'role' => 'subscriber' ) );
		self::$ids['editor']     = $factory->user->create( array( 'role' => 'editor' ) );
		self::$ids['admin']      = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$ids['author']     = $factory->user->create(
			array(
				'role'          => 'author',
				'user_login'    => 'te-author',
				'user_nicename' => 'te-author',
				'display_name'  => 'A T Author',
			)
		);

		self::$ids['category'] = $factory->category->create(
			array(
				'name' => 'A Category',
				'slug' => 'te-category',
			)
		);

		self::$ids['tag'] = $factory->tag->create(
			array(
				'name' => 'A Tag',
				'slug' => 'te-tag',
			)
		);

		self::$ids['term'] = $factory->term->create(
			array(
				'taxonomy' => self::TAXONOMY,
				'name'     => 'A Term',
				'slug'     => 'te-term',
			)
		);

		self::$ids['post'] = $factory->post->create(
			array(
				'post_title'    => 'A post',
				'post_name'     => 'te-post',
				'post_date'     => $date,
				'post_author'   => self::$ids['author'],
				'post_category' => array( self::$ids['category'] ),
				'tags_input'    => array( 'te-tag' ),
			)
		);
		wp_set_object_terms( self::$ids['post'], array( self::$ids['term'] ), self::TAXONOMY );

		self::$ids['aside'] = $factory->post->create(
			array(
				'post_title'  => 'An aside',
				'post_name'   => 'te-aside',
				'post_date'   => $date,
				'post_author' => self::$ids['author'],
			)
		);
		set_post_format( self::$ids['aside'], 'aside' );

		self::$ids['item'] = $factory->post->create(
			array(
				'post_type'   => self::POST_TYPE,
				'post_title'  => 'An item',
				'post_name'   => 'te-item',
				'post_author' => self::$ids['author'],
			)
		);

		self::$ids['page'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'A page',
				'post_name'  => 'te-page',
			)
		);

		self::$ids['static_front'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'A front page',
				'post_name'  => 'te-static-front',
			)
		);

		self::$ids['blog'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'A posts page',
				'post_name'  => 'te-blog',
			)
		);
	}

	/**
	 * Register the test post type and taxonomy.
	 */
	public static function register_test_types() {
		register_post_type(
			self::POST_TYPE,
			array(
				'public'       => true,
				'show_in_rest' => true,
				'has_archive'  => 'te-items',
				'rewrite'      => array( 'slug' => 'te-items' ),
				'supports'     => array( 'title', 'editor', 'author' ),
			)
		);

		register_taxonomy(
			self::TAXONOMY,
			'post',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'rewrite'      => array( 'slug' => 'te-terms' ),
			)
		);
	}

	/**
	 * Register the post types and taxonomy used by the test class.
	 *
	 * The plugin registers its meta, term screens and REST API fields for the
	 * post types and taxonomies of `init`, which ran before the test types
	 * were registered.
	 */
	public function register_post_types() {
		self::register_test_types();

		MetaDescription\register_description_meta();
		Titles\register_title_meta();
		Social\register_social_meta();
		Schema\register_schema_meta();
		Terms\register_term_meta();
		Terms\add_term_screens();
	}

	/**
	 * Set up each test.
	 *
	 * The REST API server is reset so the plugin's fields are registered for
	 * the test types on `rest_api_init`.
	 */
	public function set_up() {
		parent::set_up();

		unset( $GLOBALS['wp_rest_server'] );
		rest_get_server();
	}

	/**
	 * Tear down each test.
	 *
	 * Removes the request data of the term screen's form.
	 */
	public function tear_down() {
		$_POST    = array();
		$_REQUEST = array();

		parent::tear_down();
	}

	/**
	 * Dispatch a REST API request as a user.
	 *
	 * The request is expected to succeed: a failure is a fault of the test's
	 * set up, not of the title.
	 *
	 * @param string $method  HTTP method.
	 * @param string $route   Route.
	 * @param array  $params  Body parameters.
	 * @param int    $user_id User to make the request as.
	 * @param array  $query   Optional. Query parameters.
	 * @return array The response data.
	 */
	public function rest( $method, $route, $params, $user_id, $query = array() ) {
		wp_set_current_user( $user_id );

		$request = new WP_REST_Request( $method, $route );
		$request->set_query_params( $query );
		$request->set_body_params( $params );

		$response = rest_get_server()->dispatch( $request );

		$this->assertLessThan(
			400,
			$response->get_status(),
			"The request to {$route} should succeed: " . wp_json_encode( $response->get_data() )
		);

		return $response->get_data();
	}

	/**
	 * Write the plugin's settings of a post or term as the block editor does.
	 *
	 * Both versions of the block editor's interface read the object's
	 * `very_basic_seo` REST API field, replace the raw value of the settings
	 * they change, and send the whole field back. The term's field has the
	 * same shape.
	 *
	 * @param string   $route    Route of the post or term.
	 * @param int      $user_id  User to write as.
	 * @param string[] $settings The raw values written, keyed by setting.
	 */
	public function write_seo_field( $route, $user_id, $settings ) {
		$object = $this->rest( 'GET', $route, array(), $user_id, array( 'context' => 'edit' ) );
		$field  = $object[ Rest\FIELD_NAME ];

		$this->assertIsArray( $field, 'The REST API field should be sent to a user who can edit.' );

		foreach ( $settings as $setting => $value ) {
			$field[ $setting ]        = isset( $field[ $setting ] ) ? $field[ $setting ] : array();
			$field[ $setting ]['raw'] = $value;
		}

		$this->rest( 'POST', $route, array( Rest\FIELD_NAME => $field ), $user_id );
	}

	/**
	 * Write a post's title, as the block editor does.
	 *
	 * @param string $post    Fixture name of the post.
	 * @param string $user    Fixture name of the user writing it.
	 */
	public function write_post_title( $post, $user ) {
		$this->rest( 'POST', rest_get_route_for_post( self::$ids[ $post ] ), array( 'title' => self::PAYLOAD ), self::$ids[ $user ] );
	}

	/**
	 * Write a post's SEO title, as the block editor does on every version.
	 *
	 * @param string $post Fixture name of the post.
	 * @param string $user Fixture name of the user writing it.
	 */
	public function write_post_seo_title( $post, $user ) {
		$this->write_seo_field( rest_get_route_for_post( self::$ids[ $post ] ), self::$ids[ $user ], array( 'title' => self::PAYLOAD ) );
	}

	/**
	 * Write a post's meta description, as the block editor does on every version.
	 *
	 * @param string $post Fixture name of the post.
	 * @param string $user Fixture name of the user writing it.
	 */
	public function write_post_seo_description( $post, $user ) {
		$this->write_seo_field( rest_get_route_for_post( self::$ids[ $post ] ), self::$ids[ $user ], array( 'description' => self::ATTRIBUTE_PAYLOAD ) );
	}

	/**
	 * Write a user's display name, as a user editing their own profile does.
	 *
	 * @param string $user Fixture name of the user.
	 */
	public function write_display_name( $user ) {
		$this->rest( 'POST', '/wp/v2/users/me', array( 'name' => self::PAYLOAD ), self::$ids[ $user ] );
	}

	/**
	 * Write a term's name through the REST API.
	 *
	 * @param string $term Fixture name of the term.
	 */
	public function write_term_name( $term ) {
		$this->rest( 'POST', rest_get_route_for_term( self::$ids[ $term ] ), array( 'name' => self::PAYLOAD ), self::$ids['editor'] );
	}

	/**
	 * Write a term's setting through its REST API field.
	 *
	 * @param string $term    Fixture name of the term.
	 * @param string $setting The setting, title or description.
	 * @param string $value   Optional. The value written. Default the payload.
	 */
	public function write_term_setting_rest( $term, $setting, $value = self::PAYLOAD ) {
		$this->write_seo_field( rest_get_route_for_term( self::$ids[ $term ] ), self::$ids['editor'], array( $setting => $value ) );
	}

	/**
	 * Write a term's setting through the term screen's form.
	 *
	 * The form is the same on every version of WordPress. It is submitted to
	 * Core, which updates the term and fires the action the plugin saves its
	 * settings on.
	 *
	 * @param string $term    Fixture name of the term.
	 * @param string $setting The setting, title or description.
	 * @param string $value   Optional. The value written. Default the payload.
	 */
	public function write_term_setting_screen( $term, $setting, $value = self::PAYLOAD ) {
		wp_set_current_user( self::$ids['editor'] );

		$term_object = get_term( self::$ids[ $term ] );

		$_POST = array(
			Terms\NONCE_NAME => wp_create_nonce( Terms\NONCE_ACTION ),
			'very_basic_seo' => array( $setting => $value ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Submitting the form, whose nonce the plugin verifies.
		$_REQUEST = $_POST;

		wp_update_term( $term_object->term_id, $term_object->taxonomy );

		$this->assertSame(
			$value,
			Terms\get_term_setting( $term_object, $setting ),
			'The term screen should store the setting.'
		);
	}

	/**
	 * Replace the `{payload}` token of the settings.
	 *
	 * @param array $settings Settings, which may hold the token.
	 * @return array The settings, with the payload in place.
	 */
	public function replace_payload( $settings ) {
		array_walk_recursive(
			$settings,
			static function ( &$value ) {
				$value = str_replace( '{payload}', self::PAYLOAD, $value );
			}
		);

		return $settings;
	}

	/**
	 * Write the plugin's settings as the settings page on WordPress 7.2 and later does.
	 *
	 * @param array $settings Settings, which may hold the `{payload}` token.
	 */
	public function write_settings_route( $settings ) {
		$this->rest( 'POST', '/wp/v2/settings', array( Settings\OPTION_NAME => $this->replace_payload( $settings ) ), self::$ids['admin'] );
	}

	/**
	 * Write the plugin's settings as the settings form on WordPress 7.1 and earlier does.
	 *
	 * The form is submitted to `options.php`, which updates the option the
	 * form's fields are named after.
	 *
	 * @param array $settings Settings, which may hold the `{payload}` token.
	 */
	public function write_settings_form( $settings ) {
		wp_set_current_user( self::$ids['admin'] );

		update_option( Settings\OPTION_NAME, $this->replace_payload( $settings ) );
	}

	/**
	 * Write the site's title and tagline through the REST API's settings endpoint.
	 *
	 * Core escapes the HTML of both as it saves them, so the markup is typed
	 * as it is meant to be read.
	 */
	public function write_site_route() {
		$this->rest(
			'POST',
			'/wp/v2/settings',
			array(
				'title'       => self::PAYLOAD_TEXT,
				'description' => self::PAYLOAD_TEXT,
			),
			self::$ids['admin']
		);
	}

	/**
	 * Write the site's title and tagline as the General Settings screen does.
	 *
	 * Core escapes the HTML of both as it saves them, so the markup is typed
	 * as it is meant to be read.
	 */
	public function write_site_form() {
		wp_set_current_user( self::$ids['admin'] );

		update_option( 'blogname', self::PAYLOAD_TEXT );
		update_option( 'blogdescription', self::PAYLOAD_TEXT );
	}

	/**
	 * Get the title element Core renders in the head of the current request.
	 *
	 * @return string The rendered title element.
	 */
	public function get_rendered_title_element() {
		$features = $GLOBALS['_wp_theme_features'];

		/*
		 * Set rather than added: `add_theme_support()` is for a theme loading,
		 * and notices that it is called after `wp_loaded`.
		 */
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating a theme that supports the title tag.
		$GLOBALS['_wp_theme_features']['title-tag'] = true;

		$rendered = get_echo( '_wp_render_title_tag' );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the theme's features.
		$GLOBALS['_wp_theme_features'] = $features;

		return $rendered;
	}

	/**
	 * Assert the rendered title element holds the payload as text.
	 *
	 * The element is parsed with the HTML API: an escaped title is a single
	 * element holding the payload as its text, an unescaped one is closed by
	 * the payload and followed by a script.
	 *
	 * @param string $rendered The rendered title element.
	 */
	public function assert_title_holds_payload_as_text( $rendered ) {
		$processor = new \WP_HTML_Tag_Processor( $rendered );
		$tags      = array();
		$text      = null;

		while ( $processor->next_token() ) {
			if ( '#tag' !== $processor->get_token_type() || $processor->is_tag_closer() ) {
				continue;
			}

			$tags[] = $processor->get_tag();

			if ( 'TITLE' === $processor->get_tag() && null === $text ) {
				$text = $processor->get_modifiable_text();
			}
		}

		$this->assertStringNotContainsString( '<script', $rendered, 'The title should not render a script.' );
		$this->assertSame( array( 'TITLE' ), $tags, 'The title should be rendered as a single element, with no other markup.' );
		$this->assertStringContainsString( self::PAYLOAD_TEXT, (string) $text, 'The title should hold the stored value as text.' );
	}

	/**
	 * Test a stored value is escaped in the document title.
	 *
	 * @dataProvider data_document_title_escaped
	 *
	 * @param string $path    Path to request.
	 * @param string $writer  Method storing the value.
	 * @param array  $args    Arguments of the method.
	 * @param array  $context Request context, see set_context().
	 */
	public function test_document_title_escaped( $path, $writer, $args, $context ) {
		$this->set_context( $context );

		if ( $writer ) {
			$this->{$writer}( ...$args );
		}

		wp_set_current_user( 0 );
		$this->go_to( home_url( $path ) );

		$this->assert_title_holds_payload_as_text( $this->get_rendered_title_element() );
	}

	/**
	 * Data provider for test_document_title_escaped.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title_escaped() {
		$static  = array( 'static' => true );
		$item    = self::POST_TYPE;
		$primary = array(
			'options' => array(
				'very_basic_seo' => array( 'post_type_titles' => array( 'post' => '%%primary_category%%' ) ),
			),
		);

		$cases = array(
			// The title of each supported post type, as the default template includes it.
			'post: title'                        => array( '/2025/06/15/te-post/', 'write_post_title', array( 'post', 'author' ), array() ),
			'page: title'                        => array( '/te-page/', 'write_post_title', array( 'page', 'editor' ), array() ),
			'custom post type: title'            => array( '/te-items/te-item/', 'write_post_title', array( 'item', 'author' ), array() ),
			'posts page: title'                  => array( '/te-blog/', 'write_post_title', array( 'blog', 'editor' ), $static ),

			// The SEO title of each supported post type, from either version of the block editor.
			'post: SEO title'                    => array( '/2025/06/15/te-post/', 'write_post_seo_title', array( 'post', 'author' ), array() ),
			'page: SEO title'                    => array( '/te-page/', 'write_post_seo_title', array( 'page', 'editor' ), array() ),
			'custom post type: SEO title'        => array( '/te-items/te-item/', 'write_post_seo_title', array( 'item', 'author' ), array() ),
			'posts page: SEO title'              => array( '/te-blog/', 'write_post_seo_title', array( 'blog', 'editor' ), $static ),

			// The name of each supported taxonomy's terms, as the default template includes it.
			'category: name'                     => array( '/category/te-category/', 'write_term_name', array( 'category' ), array() ),
			'tag: name'                          => array( '/tag/te-tag/', 'write_term_name', array( 'tag' ), array() ),
			'custom taxonomy: name'              => array( '/te-terms/te-term/', 'write_term_name', array( 'term' ), array() ),

			// The SEO title of each supported taxonomy's terms, from the term screens.
			'category: SEO title, screen'        => array( '/category/te-category/', 'write_term_setting_screen', array( 'category', 'title' ), array() ),
			'tag: SEO title, screen'             => array( '/tag/te-tag/', 'write_term_setting_screen', array( 'tag', 'title' ), array() ),
			'custom taxonomy: SEO title, screen' => array( '/te-terms/te-term/', 'write_term_setting_screen', array( 'term', 'title' ), array() ),

			// The SEO title of each supported taxonomy's terms, from the REST API.
			'category: SEO title, REST'          => array( '/category/te-category/', 'write_term_setting_rest', array( 'category', 'title' ), array() ),
			'tag: SEO title, REST'               => array( '/tag/te-tag/', 'write_term_setting_rest', array( 'tag', 'title' ), array() ),
			'custom taxonomy: SEO title, REST'   => array( '/te-terms/te-term/', 'write_term_setting_rest', array( 'term', 'title' ), array() ),

			// A term's name in the title of a post, from a template naming its category.
			'post: primary category'             => array( '/2025/06/15/te-post/', 'write_term_name', array( 'category' ), $primary ),

			// The author's display name, as the default template includes it.
			'author: display name'               => array( '/author/te-author/', 'write_display_name', array( 'author' ), array() ),

			// The site's title and tagline, as the home page's default template includes them.
			'front page: site, route'            => array( '/', 'write_site_route', array(), array() ),
			'front page: site, form'             => array( '/', 'write_site_form', array(), array() ),
			'static front page: site, route'     => array( '/', 'write_site_route', array(), $static ),
			'static front page: site, form'      => array( '/', 'write_site_form', array(), $static ),
			'post: site, route'                  => array( '/2025/06/15/te-post/', 'write_site_route', array(), array() ),
			'post: site, form'                   => array( '/2025/06/15/te-post/', 'write_site_form', array(), array() ),

			// Search results and 404s are titled by Core.
			'search: query'                      => array( '/?s=' . rawurlencode( self::PAYLOAD_TEXT ), '', array(), array() ),
		);

		// The title templates of the settings, for each page they title, from either version of the settings page.
		$templates = array(
			'front page'          => array( '/', array( 'home_title' => '{payload}' ), array() ),
			'static front page'   => array( '/', array( 'home_title' => '{payload}' ), $static ),
			'post'                => array( '/2025/06/15/te-post/', array( 'post_type_titles' => array( 'post' => '{payload}' ) ), array() ),
			'page'                => array( '/te-page/', array( 'post_type_titles' => array( 'page' => '{payload}' ) ), array() ),
			'custom post type'    => array( '/te-items/te-item/', array( 'post_type_titles' => array( $item => '{payload}' ) ), array() ),
			'posts page'          => array( '/te-blog/', array( 'post_type_titles' => array( 'page' => '{payload}' ) ), $static ),
			'category'            => array( '/category/te-category/', array( 'taxonomy_titles' => array( 'category' => '{payload}' ) ), array() ),
			'tag'                 => array( '/tag/te-tag/', array( 'taxonomy_titles' => array( 'post_tag' => '{payload}' ) ), array() ),
			'custom taxonomy'     => array( '/te-terms/te-term/', array( 'taxonomy_titles' => array( self::TAXONOMY => '{payload}' ) ), array() ),
			'post type archive'   => array( '/te-items/', array( 'post_type_archive_titles' => array( $item => '{payload}' ) ), array() ),
			'author archive'      => array( '/author/te-author/', array( 'archive_titles' => array( 'author' => '{payload}' ) ), array() ),
			'date archive'        => array( '/2025/06/', array( 'archive_titles' => array( 'date' => '{payload}' ) ), array() ),
			'post format archive' => array( '/type/aside/', array( 'archive_titles' => array( 'post_format' => '{payload}' ) ), array() ),
		);

		foreach ( $templates as $name => $template ) {
			list( $path, $settings, $context ) = $template;

			$cases[ "{$name}: template, route" ] = array( $path, 'write_settings_route', array( $settings ), $context );
			$cases[ "{$name}: template, form" ]  = array( $path, 'write_settings_form', array( $settings ), $context );
		}

		return $cases;
	}

	/**
	 * Test a 404 is titled by Core, escaped.
	 *
	 * The requested path is not in Core's title of a 404, so the payload is
	 * in the site's title.
	 */
	public function test_not_found_title_escaped() {
		$this->write_site_form();

		wp_set_current_user( 0 );
		$this->go_to( home_url( '/te-missing/' ) );

		$this->assertTrue( is_404(), 'The request should be a 404.' );
		$this->assert_title_holds_payload_as_text( $this->get_rendered_title_element() );
	}

	/**
	 * Test a stored meta description is escaped.
	 *
	 * The description is an attribute's value: the tag is parsed with the
	 * HTML API, and the quotes of the payload are text of the value rather
	 * than the end of it.
	 *
	 * @dataProvider data_meta_description_escaped
	 *
	 * @param string $path   Path to request.
	 * @param string $writer Method storing the description.
	 * @param array  $args   Arguments of the method.
	 */
	public function test_meta_description_escaped( $path, $writer, $args ) {
		$this->{$writer}( ...$args );

		wp_set_current_user( 0 );
		$this->go_to( home_url( $path ) );

		$processor = new \WP_HTML_Tag_Processor( get_echo( 'wp_head' ) );
		$found     = 0;

		while ( $processor->next_tag( 'META' ) ) {
			if ( 'description' !== $processor->get_attribute( 'name' ) ) {
				continue;
			}

			++$found;

			$this->assertNull( $processor->get_attribute( 'data-probe' ), 'The description should not add an attribute.' );
			$this->assertStringContainsString( self::ATTRIBUTE_PAYLOAD_TEXT, (string) $processor->get_attribute( 'content' ), 'The description should hold the stored value as text.' );
		}

		$this->assertSame( 1, $found, 'There should be one meta description.' );
	}

	/**
	 * Data provider for test_meta_description_escaped.
	 *
	 * @return array[] Test data.
	 */
	public function data_meta_description_escaped() {
		return array(
			// From either version of the block editor.
			'post'                    => array( '/2025/06/15/te-post/', 'write_post_seo_description', array( 'post', 'author' ) ),
			'page'                    => array( '/te-page/', 'write_post_seo_description', array( 'page', 'editor' ) ),
			'custom post type'        => array( '/te-items/te-item/', 'write_post_seo_description', array( 'item', 'author' ) ),

			// From the term screens.
			'category, screen'        => array( '/category/te-category/', 'write_term_setting_screen', array( 'category', 'description', self::ATTRIBUTE_PAYLOAD ) ),
			'tag, screen'             => array( '/tag/te-tag/', 'write_term_setting_screen', array( 'tag', 'description', self::ATTRIBUTE_PAYLOAD ) ),
			'custom taxonomy, screen' => array( '/te-terms/te-term/', 'write_term_setting_screen', array( 'term', 'description', self::ATTRIBUTE_PAYLOAD ) ),

			// From the REST API.
			'category, REST'          => array( '/category/te-category/', 'write_term_setting_rest', array( 'category', 'description', self::ATTRIBUTE_PAYLOAD ) ),
			'tag, REST'               => array( '/tag/te-tag/', 'write_term_setting_rest', array( 'tag', 'description', self::ATTRIBUTE_PAYLOAD ) ),
			'custom taxonomy, REST'   => array( '/te-terms/te-term/', 'write_term_setting_rest', array( 'term', 'description', self::ATTRIBUTE_PAYLOAD ) ),
		);
	}
}
