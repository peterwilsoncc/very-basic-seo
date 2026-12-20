<?php
/**
 * Base test case for Very Basic SEO.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use Exception;
use WP_UnitTestCase;

/**
 * Base test case for Very Basic SEO.
 *
 * Provides helpers common to the plugin's test suites:
 *
 * - Setting options and request context, eg permalinks and a static front page.
 * - Replacing fixture ID placeholders in paths.
 * - Parsing the link tags rendered by `wp_head`.
 * - Capturing redirects and response headers.
 * - Resetting the sitemaps server.
 *
 * Test classes define their fixture IDs in their own `$ids` property, the
 * helpers access them via `static::$ids`.
 */
abstract class Test_Case extends WP_UnitTestCase {

	/**
	 * Pretty permalink structure used by the tests.
	 *
	 * @var string
	 */
	const PERMALINK_STRUCTURE = '/%year%/%monthnum%/%day%/%postname%/';

	/**
	 * Message of the exception thrown to intercept redirects.
	 *
	 * @var string
	 */
	const REDIRECT_INTERCEPTED = 'Very Basic SEO tests: redirect intercepted.';

	/**
	 * The HTTP status code of the plugin's speculative redirects.
	 *
	 * @var int
	 */
	const SPECULATIVE_REDIRECT_STATUS = 301;

	/**
	 * The additional headers sent with the plugin's speculative redirects.
	 *
	 * @var string[]
	 */
	const SPECULATIVE_REDIRECT_HEADERS = array(
		'Cache-Control' => 'max-age=' . DAY_IN_SECONDS,
	);

	/**
	 * Meta key storing a post's noindex directive.
	 *
	 * Written out rather than read from `Robots\POST_SETTINGS`: the tests
	 * store the meta the plugin reads, so the key is part of what they check.
	 * Test_Robots asserts the plugin stores the directive under it.
	 *
	 * @var string
	 */
	const NOINDEX_META_KEY = '_very_basic_seo_robots_noindex';

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * Test classes redeclare this property so their fixtures are not shared.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * The intercepted redirect, false if there was none.
	 *
	 * @var array|false
	 */
	public $redirect = false;

	/**
	 * Response headers of the most recent request, null if none was made.
	 *
	 * @var string[]|null
	 */
	public $response_headers = null;

	/**
	 * Leave the next test class an empty robots index.
	 *
	 * The suite empties the core tables between classes with direct SQL, so
	 * the hooks keeping the index in step never run and it is left holding
	 * rows for objects that are gone. Those IDs are handed out again to the
	 * next class's fixtures, which would inherit a setting they never asked
	 * for.
	 *
	 * It has to happen here rather than before a class: `set_up_before_class()`
	 * reconnects to the database, which throws away anything uncommitted, and
	 * by the time it has reconnected it has also created the class's own
	 * shared fixtures, which should keep their rows. On a real site the
	 * equivalent of this is the reindex command, see `inc/wpcli/robots.php`.
	 */
	public static function tear_down_after_class() {
		global $wpdb;

		parent::tear_down_after_class();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, which nothing caches.
		$wpdb->query( "DELETE FROM {$wpdb->prefix}very_basic_seo_robots" );

		self::commit_transaction();
	}

	/**
	 * Set up each test.
	 *
	 * - Two posts per page and five comments per page.
	 * - Pretty permalinks.
	 * - Taxonomies and post types registered after the permalink structure is
	 *   set, as they only add their rewrite rules if pretty permalinks are
	 *   enabled when they are registered.
	 */
	public function set_up() {
		parent::set_up();

		$this->redirect         = false;
		$this->response_headers = null;
		add_filter( 'wp_headers', array( $this, 'capture_response_headers' ), 100 );

		$this->set_option( 'posts_per_page', 2 );
		$this->set_option( 'page_comments', 1 );
		$this->set_option( 'comments_per_page', 5 );

		$this->set_permalink_structure( self::PERMALINK_STRUCTURE );

		create_initial_taxonomies();
		$this->register_post_types();
		flush_rewrite_rules();
	}

	/**
	 * Register post types used by the test class.
	 *
	 * Runs during set up, after the permalink structure is set.
	 */
	public function register_post_types() {
	}

	/**
	 * Reset the sitemaps server.
	 */
	public function reset_sitemap_server() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Resetting Core's sitemaps server.
		$GLOBALS['wp_sitemaps'] = null;
	}

	/**
	 * Set an option's value for the current test.
	 *
	 * Uses the `pre_option_{$option}` filter rather than updating the database.
	 * Hooks are reset during tear down, so the value only applies to the
	 * current test.
	 *
	 * @param string           $option Option name.
	 * @param string|int|array $value  Option value. Scalar values are cast to a string as if read from the database.
	 */
	public function set_option( $option, $value ) {
		if ( is_scalar( $value ) ) {
			$value = (string) $value;
		}
		add_filter(
			"pre_option_{$option}",
			static function () use ( $value ) {
				return $value;
			}
		);
	}

	/**
	 * Configure the site to display a static front page and a posts page.
	 *
	 * Requires the `static_front` and `blog` fixture IDs.
	 */
	public function set_static_front_page() {
		$this->set_option( 'show_on_front', 'page' );
		$this->set_option( 'page_on_front', static::$ids['static_front'] );
		$this->set_option( 'page_for_posts', static::$ids['blog'] );
	}

	/**
	 * Configure the request context for a test.
	 *
	 * @param array $context {
	 *     Optional. Request context.
	 *
	 *     @type string $permalinks Permalink structure, pretty or plain. Default pretty.
	 *     @type bool   $static     Whether to display a static front page. Default false.
	 *     @type array  $options    Option values to set, keyed by option name. Default empty.
	 * }
	 */
	public function set_context( $context ) {
		$context = wp_parse_args(
			$context,
			array(
				'permalinks' => 'pretty',
				'static'     => false,
				'options'    => array(),
			)
		);

		if ( 'plain' === $context['permalinks'] ) {
			$this->set_permalink_structure( '' );
		}

		if ( $context['static'] ) {
			$this->set_static_front_page();
		}

		foreach ( $context['options'] as $option => $value ) {
			$this->set_option( $option, $value );
		}
	}

	/**
	 * Replace fixture ID placeholders, eg `{paged_post}`, in a string.
	 *
	 * @param string $text String containing placeholders.
	 * @return string String with placeholders replaced.
	 */
	public function replace_id_placeholders( $text ) {
		foreach ( static::$ids as $name => $id ) {
			$text = str_replace( '{' . $name . '}', (string) $id, $text );
		}

		return $text;
	}

	/**
	 * Get the link tags rendered in the head of the current request.
	 *
	 * Fires the `wp_head` action and parses the output with the HTML API.
	 * Links with multiple rel values are included for each value.
	 *
	 * @return array[] The link URLs, decoded, keyed by lowercase rel value.
	 */
	public function get_rendered_links() {
		$processor = new \WP_HTML_Tag_Processor( get_echo( 'wp_head' ) );
		$links     = array();

		while ( $processor->next_tag( 'LINK' ) ) {
			$rel = $processor->get_attribute( 'rel' );
			if ( ! is_string( $rel ) ) {
				continue;
			}

			foreach ( preg_split( '/\s+/', strtolower( trim( $rel ) ) ) as $rel_value ) {
				$links[ $rel_value ][] = $processor->get_attribute( 'href' );
			}
		}

		return $links;
	}

	/**
	 * Get the meta tags rendered in the head of the current request.
	 *
	 * Fires the `wp_head` action and parses the output with the HTML API.
	 * Meta tags are keyed by their `name` attribute, or `property` attribute
	 * if there is no name, eg `description` or `og:title`.
	 *
	 * @return array[] The meta tag contents, decoded, keyed by lowercase name or property.
	 */
	public function get_rendered_meta_tags() {
		$processor = new \WP_HTML_Tag_Processor( get_echo( 'wp_head' ) );
		$meta      = array();

		while ( $processor->next_tag( 'META' ) ) {
			$name = $processor->get_attribute( 'name' );
			if ( ! is_string( $name ) ) {
				$name = $processor->get_attribute( 'property' );
			}
			if ( ! is_string( $name ) ) {
				continue;
			}

			$content = $processor->get_attribute( 'content' );

			$meta[ strtolower( trim( $name ) ) ][] = is_string( $content ) ? $content : '';
		}

		return $meta;
	}

	/**
	 * Get the meta descriptions rendered in the head of the current request.
	 *
	 * @return string[] The meta descriptions, decoded.
	 */
	public function get_rendered_meta_descriptions() {
		$meta = $this->get_rendered_meta_tags();

		return isset( $meta['description'] ) ? $meta['description'] : array();
	}

	/**
	 * Get the meta description rendered in the head of the current request.
	 *
	 * @return string|false The meta description, false if there is none.
	 */
	public function get_current_meta_description() {
		$descriptions = $this->get_rendered_meta_descriptions();
		$this->assertLessThanOrEqual( 1, count( $descriptions ), 'There should be no more than one meta description.' );

		return $descriptions ? $descriptions[0] : false;
	}

	/**
	 * Capture the response headers of a request via the `wp_headers` filter.
	 *
	 * Headers sent by `header()` can not be observed in the test suite as output
	 * has already started. The `wp_headers` filter is applied by
	 * `WP::send_headers()` during `go_to()`.
	 *
	 * @param string[] $headers Header values keyed by header name.
	 * @return string[] The unmodified headers.
	 */
	public function capture_response_headers( $headers ) {
		$this->response_headers = $headers;
		return $headers;
	}

	/**
	 * Get a response header of the most recent request.
	 *
	 * @param string $name Header name, case insensitive.
	 * @return string|null The header value, null if the header is not sent.
	 */
	public function get_response_header( $name ) {
		$this->assertIsArray( $this->response_headers, 'The response headers should be captured.' );

		$headers = array_change_key_case( $this->response_headers, CASE_LOWER );
		$name    = strtolower( $name );

		return isset( $headers[ $name ] ) ? $headers[ $name ] : null;
	}

	/**
	 * Intercept a redirect via the `x_redirect_by` filter.
	 *
	 * Records the redirect then throws an exception to prevent `wp_redirect()`
	 * sending headers and the caller exiting.
	 *
	 * Headers sent by `header()` can not be observed in the test suite as output
	 * has already started, so the additional headers the plugin sends with the
	 * redirect are recorded via `Redirects\get_redirect_headers()`. The headers
	 * are recorded as null if the function does not exist.
	 *
	 * @throws Exception Always, to halt the redirect.
	 *
	 * @param string|false $x_redirect_by The application doing the redirect.
	 * @param int          $status        Status code to use.
	 * @param string       $location      The path to redirect to.
	 */
	public function intercept_redirect( $x_redirect_by, $status, $location ) {
		$headers_function = 'PWCC\VeryBasicSEO\Redirects\get_redirect_headers';

		$this->redirect = array(
			'x_redirect_by' => $x_redirect_by,
			'status'        => $status,
			'location'      => $location,
			'headers'       => function_exists( $headers_function ) ? call_user_func( $headers_function, $status, $location ) : null,
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test suite, never output.
		throw new Exception( self::REDIRECT_INTERCEPTED );
	}

	/**
	 * Get the redirect performed by a callback.
	 *
	 * @throws Exception Exceptions thrown by the callback, other than intercepted redirects.
	 *
	 * @param callable $callback Callback that may redirect.
	 * @return array|false {
	 *     The redirect, false if there was none.
	 *
	 *     @type string|false  $x_redirect_by The application doing the redirect.
	 *     @type int           $status        The HTTP status code.
	 *     @type string        $location      The redirect location.
	 *     @type string[]|null $headers       Additional headers sent by the plugin.
	 * }
	 */
	public function get_redirect( $callback ) {
		$this->redirect = false;
		add_filter( 'x_redirect_by', array( $this, 'intercept_redirect' ), 100, 3 );

		try {
			call_user_func( $callback );
		} catch ( Exception $e ) {
			if ( self::REDIRECT_INTERCEPTED !== $e->getMessage() ) {
				throw $e;
			}
		} finally {
			remove_filter( 'x_redirect_by', array( $this, 'intercept_redirect' ), 100 );
		}

		return $this->redirect;
	}

	/**
	 * Request a path and get the redirect performed during `template_redirect`.
	 *
	 * The response headers of the request are captured, see get_response_header().
	 *
	 * @param string $path Path to request, may contain fixture ID placeholders.
	 * @return array|false The redirect, false if there was none. See get_redirect().
	 */
	public function get_template_redirect( $path ) {
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		return $this->get_redirect(
			static function () {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Simulating the WordPress Core hook.
				do_action( 'template_redirect' );
			}
		);
	}

	/**
	 * Assert the redirect matches the expected redirect.
	 *
	 * @param string $expected_location Expected location path, may contain fixture ID placeholders.
	 * @param int    $expected_status   Expected HTTP status code.
	 * @param string $expected_by       Expected X-Redirect-By value.
	 * @param mixed  $redirect          The redirect, see get_redirect().
	 */
	public function assert_redirect( $expected_location, $expected_status, $expected_by, $redirect ) {
		$this->assertIsArray( $redirect, 'The request should redirect.' );
		$this->assertSame( home_url( $this->replace_id_placeholders( $expected_location ) ), $redirect['location'], 'Unexpected redirect location.' );
		$this->assertSame( $expected_status, $redirect['status'], 'Unexpected redirect status.' );
		$this->assertSame( $expected_by, $redirect['x_redirect_by'], 'Unexpected X-Redirect-By value.' );
	}

	/**
	 * Set the plugin's settings for the current test.
	 *
	 * @param array $settings Settings, keyed by setting name.
	 */
	public function set_settings( $settings ) {
		$this->set_option( 'very_basic_seo', $settings );
	}

	/**
	 * Request a path and return the structured data graph rendered in its head.
	 *
	 * @param string $path Path to request, may contain fixture ID placeholders.
	 * @return array|null The decoded graph, null when none is rendered.
	 */
	public function get_graph( $path = '/' ) {
		$encoded = $this->get_encoded_graph( $path );

		return null === $encoded ? null : json_decode( $encoded, true );
	}

	/**
	 * Request a path and return the structured data graph as it is rendered.
	 *
	 * @param string $path Path to request, may contain fixture ID placeholders.
	 * @return string|null The graph as it is encoded, null when none is rendered.
	 */
	public function get_encoded_graph( $path = '/' ) {
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$head = get_echo( 'wp_head' );

		if ( ! preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $head, $matches ) ) {
			return null;
		}

		return trim( $matches[1] );
	}

	/**
	 * Get one node of a structured data graph by its type.
	 *
	 * @param array  $graph The decoded graph.
	 * @param string $type  The node's type.
	 * @return array|null The node, null when the graph has none of that type.
	 */
	public function get_node( $graph, $type ) {
		foreach ( $graph['@graph'] as $node ) {
			if ( $type === $node['@type'] ) {
				return $node;
			}
		}

		return null;
	}

	/**
	 * Get every node of a structured data graph of one type.
	 *
	 * @param array  $graph The decoded graph.
	 * @param string $type  The nodes' type.
	 * @return array[] The nodes.
	 */
	public function get_nodes( $graph, $type ) {
		return array_values(
			array_filter(
				$graph['@graph'],
				static function ( $node ) use ( $type ) {
					return $type === $node['@type'];
				}
			)
		);
	}
}
