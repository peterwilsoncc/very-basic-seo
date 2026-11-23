<?php
/**
 * Test out of range page requests redirect to page 1.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use Exception;
use WP_UnitTestCase;

/**
 * Test out of range page requests redirect to page 1.
 *
 * Posts split by page breaks redirect to page 1 with a 302 status when a page
 * beyond the last page is requested:
 *
 * - WordPress Core's `redirect_canonical()` performs most of these redirects
 *   with a 301 status, the plugin modifies the status to 302.
 * - Core does not redirect out of range pages of a static front page, eg
 *   /page/4/, the plugin performs these redirects.
 *
 * Redirects are intercepted via the `x_redirect_by` filter, which throws an
 * exception to prevent `wp_redirect()` sending headers and the caller exiting.
 */
class Test_Out_Of_Range_Redirects extends WP_UnitTestCase {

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
	 * Fixture IDs, keyed by name.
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
	 * Create shared fixtures.
	 *
	 * The paged post, paged page and static front page each have three pages.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		$date        = '2025-06-15 12:00:00';
		$three_pages = "Page one.\n<!--nextpage-->\nPage two.\n<!--nextpage-->\nPage three.";

		self::$ids['paged_post'] = $factory->post->create(
			array(
				'post_name'    => 'rp-paged-post',
				'post_date'    => $date,
				'post_content' => $three_pages,
			)
		);

		self::$ids['paged_page'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'rp-paged-page',
				'post_content' => $three_pages,
			)
		);

		self::$ids['static_front'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'rp-static-front',
				'post_content' => $three_pages,
			)
		);

		self::$ids['blog'] = $factory->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'rp-blog',
			)
		);

		self::$ids['single_post'] = $factory->post->create(
			array(
				'post_name' => 'rp-single-post',
				'post_date' => $date,
			)
		);
		$factory->comment->create_post_comments( self::$ids['single_post'], 10 );

		// Additional posts so the blog index is paginated.
		$factory->post->create_many( 3, array( 'post_date' => $date ) );
	}

	/**
	 * Set up each test.
	 */
	public function set_up() {
		parent::set_up();

		$this->redirect = false;

		$this->set_option( 'posts_per_page', 2 );
		$this->set_option( 'page_comments', 1 );
		$this->set_option( 'comments_per_page', 5 );

		$this->set_permalink_structure( self::PERMALINK_STRUCTURE );
	}

	/**
	 * Set an option's value for the current test.
	 *
	 * Uses the `pre_option_{$option}` filter rather than updating the database.
	 * Hooks are reset during tear down, so the value only applies to the
	 * current test.
	 *
	 * @param string     $option Option name.
	 * @param string|int $value  Option value, cast to a string as if read from the database.
	 */
	public function set_option( $option, $value ) {
		$value = (string) $value;
		add_filter(
			"pre_option_{$option}",
			static function () use ( $value ) {
				return $value;
			}
		);
	}

	/**
	 * Configure the site to display a static front page and a posts page.
	 */
	public function set_static_front_page() {
		$this->set_option( 'show_on_front', 'page' );
		$this->set_option( 'page_on_front', self::$ids['static_front'] );
		$this->set_option( 'page_for_posts', self::$ids['blog'] );
	}

	/**
	 * Replace fixture ID placeholders, eg `{paged_post}`, in a string.
	 *
	 * @param string $text String containing placeholders.
	 * @return string String with placeholders replaced.
	 */
	public function replace_id_placeholders( $text ) {
		foreach ( self::$ids as $name => $id ) {
			$text = str_replace( '{' . $name . '}', (string) $id, $text );
		}

		return $text;
	}

	/**
	 * Intercept a redirect via the `x_redirect_by` filter.
	 *
	 * Records the redirect then throws an exception to prevent `wp_redirect()`
	 * sending headers and the caller exiting.
	 *
	 * @throws Exception Always, to halt the redirect.
	 *
	 * @param string|false $x_redirect_by The application doing the redirect.
	 * @param int          $status        Status code to use.
	 * @param string       $location      The path to redirect to.
	 */
	public function intercept_redirect( $x_redirect_by, $status, $location ) {
		$this->redirect = array(
			'x_redirect_by' => $x_redirect_by,
			'status'        => $status,
			'location'      => $location,
		);

		throw new Exception( self::REDIRECT_INTERCEPTED ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test suite, never output.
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
	 *     @type string|false $x_redirect_by The application doing the redirect.
	 *     @type int          $status        The HTTP status code.
	 *     @type string       $location      The redirect location.
	 * }
	 */
	public function get_redirect( $callback ) {
		$this->redirect = false;
		add_filter( 'x_redirect_by', array( $this, 'intercept_redirect' ), PHP_INT_MAX, 3 );

		try {
			call_user_func( $callback );
		} catch ( Exception $e ) {
			if ( self::REDIRECT_INTERCEPTED !== $e->getMessage() ) {
				throw $e;
			}
		} finally {
			remove_filter( 'x_redirect_by', array( $this, 'intercept_redirect' ), PHP_INT_MAX );
		}

		return $this->redirect;
	}

	/**
	 * Request a path and get the redirect performed during `template_redirect`.
	 *
	 * @param string $path Path to request, may contain fixture ID placeholders.
	 * @return array|false The redirect, false if there was none. See get_redirect().
	 */
	public function get_template_redirect( $path ) {
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		return $this->get_redirect(
			static function () {
				do_action( 'template_redirect' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Simulating the WordPress Core hook.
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
	 * Test out of range pages redirect to page 1 with a 302 status.
	 *
	 * @dataProvider data_out_of_range_redirect
	 *
	 * @param string $path              Path to request.
	 * @param string $expected_location Expected location path.
	 */
	public function test_out_of_range_redirect( $path, $expected_location ) {
		$this->assert_redirect( $expected_location, 302, 'WordPress', $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_out_of_range_redirect.
	 *
	 * @return array[] Test data.
	 */
	public function data_out_of_range_redirect() {
		return array(
			'paged post, page 4'                 => array( '/2025/06/15/rp-paged-post/4/', '/2025/06/15/rp-paged-post/' ),
			'paged post, page 99'                => array( '/2025/06/15/rp-paged-post/99/', '/2025/06/15/rp-paged-post/' ),
			'paged post, page 4, no trailing /'  => array( '/2025/06/15/rp-paged-post/4', '/2025/06/15/rp-paged-post/' ),
			'paged page, page 4'                 => array( '/rp-paged-page/4/', '/rp-paged-page/' ),
			'single post, page 2'                => array( '/2025/06/15/rp-single-post/2/', '/2025/06/15/rp-single-post/' ),
			'static front page via slug, page 4' => array( '/rp-static-front/4/', '/rp-static-front/' ),

			// Query strings are retained.
			'paged post, page 4, query string'   => array( '/2025/06/15/rp-paged-post/4/?param=value', '/2025/06/15/rp-paged-post/?param=value' ),
			'paged post, page 4, query strings'  => array( '/2025/06/15/rp-paged-post/4/?param=value&other=value2', '/2025/06/15/rp-paged-post/?param=value&other=value2' ),
			'paged post, page 4, no trailing /, query string' => array( '/2025/06/15/rp-paged-post/4?param=value', '/2025/06/15/rp-paged-post/?param=value' ),
			'paged page, page 4, query string'   => array( '/rp-paged-page/4/?param=value', '/rp-paged-page/?param=value' ),
		);
	}

	/**
	 * Test out of range pages redirect to page 1 with a 302 status with a static front page.
	 *
	 * @dataProvider data_out_of_range_redirect_static_front_page
	 *
	 * @param string $path              Path to request.
	 * @param string $expected_location Expected location path.
	 * @param string $expected_by       Expected X-Redirect-By value.
	 */
	public function test_out_of_range_redirect_static_front_page( $path, $expected_location, $expected_by ) {
		$this->set_static_front_page();

		$this->assert_redirect( $expected_location, 302, $expected_by, $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_out_of_range_redirect_static_front_page.
	 *
	 * @return array[] Test data.
	 */
	public function data_out_of_range_redirect_static_front_page() {
		return array(
			// Not redirected by WordPress Core, redirected by the plugin.
			'front page, page 4'                        => array( '/page/4/', '/', 'Very Basic SEO' ),
			'front page, page 99'                       => array( '/page/99/', '/', 'Very Basic SEO' ),
			'front page, page 4, query string'          => array( '/page/4/?param=value', '/?param=value', 'Very Basic SEO' ),
			'front page, page 4, query strings'         => array( '/page/4/?param=value&other=value2', '/?param=value&other=value2', 'Very Basic SEO' ),

			// Redirected by WordPress Core.
			'front page via slug, page 4'               => array( '/rp-static-front/4/', '/', 'WordPress' ),
			'paged page, page 4'                        => array( '/rp-paged-page/4/', '/rp-paged-page/', 'WordPress' ),
			'front page via slug, page 4, query string' => array( '/rp-static-front/4/?param=value', '/?param=value', 'WordPress' ),
		);
	}

	/**
	 * Test out of range pages redirect to page 1 with a 302 status with plain permalinks.
	 *
	 * @dataProvider data_out_of_range_redirect_plain_permalinks
	 *
	 * @param string $path              Path to request, may contain fixture ID placeholders.
	 * @param string $expected_location Expected location path, may contain fixture ID placeholders.
	 */
	public function test_out_of_range_redirect_plain_permalinks( $path, $expected_location ) {
		$this->set_permalink_structure( '' );

		$this->assert_redirect( $expected_location, 302, 'WordPress', $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_out_of_range_redirect_plain_permalinks.
	 *
	 * @return array[] Test data.
	 */
	public function data_out_of_range_redirect_plain_permalinks() {
		return array(
			'paged post, page 4'               => array( '/?p={paged_post}&page=4', '/?p={paged_post}' ),
			'paged page, page 4'               => array( '/?page_id={paged_page}&page=4', '/?page_id={paged_page}' ),
			'paged post, page 4, query string' => array( '/?p={paged_post}&page=4&param=value', '/?p={paged_post}&param=value' ),
		);
	}

	/**
	 * Test out of range pages of a static front page redirect to page 1 with plain permalinks.
	 *
	 * @dataProvider data_out_of_range_redirect_static_front_page_plain_permalinks
	 *
	 * @param string $path              Path to request, may contain fixture ID placeholders.
	 * @param string $expected_location Expected location path, may contain fixture ID placeholders.
	 */
	public function test_out_of_range_redirect_static_front_page_plain_permalinks( $path, $expected_location ) {
		$this->set_permalink_structure( '' );
		$this->set_static_front_page();

		$this->assert_redirect( $expected_location, 302, 'WordPress', $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_out_of_range_redirect_static_front_page_plain_permalinks.
	 *
	 * @return array[] Test data.
	 */
	public function data_out_of_range_redirect_static_front_page_plain_permalinks() {
		return array(
			'front page, page 4'               => array( '/?page=4', '/' ),
			'front page via ID, page 4'        => array( '/?page_id={static_front}&page=4', '/' ),
			'front page, page 4, query string' => array( '/?page=4&param=value', '/?param=value' ),
		);
	}

	/**
	 * Test in range pages and other requests do not redirect.
	 *
	 * @dataProvider data_no_redirect
	 *
	 * @param string $path Path to request.
	 */
	public function test_no_redirect( $path ) {
		$this->assertFalse( $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_no_redirect.
	 *
	 * @return array[] Test data.
	 */
	public function data_no_redirect() {
		return array(
			'paged post'                       => array( '/2025/06/15/rp-paged-post/' ),
			'paged post, page 2'               => array( '/2025/06/15/rp-paged-post/2/' ),
			'paged post, last page'            => array( '/2025/06/15/rp-paged-post/3/' ),
			'paged page, last page'            => array( '/rp-paged-page/3/' ),
			'single post'                      => array( '/2025/06/15/rp-single-post/' ),
			'comment page, last page'          => array( '/2025/06/15/rp-single-post/comment-page-2/' ),
			'comment page, past last'          => array( '/2025/06/15/rp-single-post/comment-page-99/' ),
			'home, page 2'                     => array( '/page/2/' ),
			'home, past last page (404)'       => array( '/page/999/' ),
			'paged post, page 2, query string' => array( '/2025/06/15/rp-paged-post/2/?param=value' ),
			'single post, query string'        => array( '/2025/06/15/rp-single-post/?param=value' ),
		);
	}

	/**
	 * Test in range pages do not redirect with a static front page.
	 *
	 * @dataProvider data_no_redirect_static_front_page
	 *
	 * @param string $path Path to request.
	 */
	public function test_no_redirect_static_front_page( $path ) {
		$this->set_static_front_page();

		$this->assertFalse( $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_no_redirect_static_front_page.
	 *
	 * @return array[] Test data.
	 */
	public function data_no_redirect_static_front_page() {
		return array(
			'front page'                       => array( '/' ),
			'front page, page 2'               => array( '/page/2/' ),
			'front page, last page'            => array( '/page/3/' ),
			'posts page'                       => array( '/rp-blog/' ),
			'posts page, page 2'               => array( '/rp-blog/page/2/' ),
			'front page, page 2, query string' => array( '/page/2/?param=value' ),
		);
	}

	/**
	 * Test the status of other canonical redirects is not modified.
	 *
	 * @dataProvider data_canonical_redirect_status_unchanged
	 *
	 * @param string $path              Path to request, may contain fixture ID placeholders.
	 * @param string $expected_location Expected location path.
	 */
	public function test_canonical_redirect_status_unchanged( $path, $expected_location ) {
		$this->assert_redirect( $expected_location, 301, 'WordPress', $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_canonical_redirect_status_unchanged.
	 *
	 * @return array[] Test data.
	 */
	public function data_canonical_redirect_status_unchanged() {
		return array(
			'missing trailing slash'               => array( '/2025/06/15/rp-single-post', '/2025/06/15/rp-single-post/' ),
			'in range page, no trailing slash'     => array( '/2025/06/15/rp-paged-post/2', '/2025/06/15/rp-paged-post/2/' ),
			'post ID query string'                 => array( '/?p={single_post}', '/2025/06/15/rp-single-post/' ),
			'missing trailing slash, query string' => array( '/2025/06/15/rp-single-post?param=value', '/2025/06/15/rp-single-post/?param=value' ),
		);
	}

	/**
	 * Test the status of other canonical redirects is not modified with a static front page.
	 *
	 * @dataProvider data_canonical_redirect_status_unchanged_static_front_page
	 *
	 * @param string $path              Path to request.
	 * @param string $expected_location Expected location path.
	 */
	public function test_canonical_redirect_status_unchanged_static_front_page( $path, $expected_location ) {
		$this->set_static_front_page();

		$this->assert_redirect( $expected_location, 301, 'WordPress', $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_canonical_redirect_status_unchanged_static_front_page.
	 *
	 * @return array[] Test data.
	 */
	public function data_canonical_redirect_status_unchanged_static_front_page() {
		return array(
			'front page via slug'                       => array( '/rp-static-front/', '/' ),
			'front page via slug, page 2'               => array( '/rp-static-front/2/', '/page/2/' ),
			'front page via slug, page 2, query string' => array( '/rp-static-front/2/?param=value', '/page/2/?param=value' ),
		);
	}

	/**
	 * Test the status of redirects outside redirect_canonical() is not modified.
	 *
	 * The status is only modified for redirects performed by `redirect_canonical()`,
	 * other redirects during an out of range request retain their status.
	 *
	 * @dataProvider data_redirect_status_unchanged_outside_redirect_canonical
	 *
	 * @param int $status HTTP status code of the redirect.
	 */
	public function test_redirect_status_unchanged_outside_redirect_canonical( $status ) {
		$this->go_to( home_url( '/2025/06/15/rp-paged-post/4/' ) );

		$redirect = $this->get_redirect(
			static function () use ( $status ) {
				wp_redirect( home_url( '/elsewhere/' ), $status ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Testing the redirect.
			}
		);

		$this->assert_redirect( '/elsewhere/', $status, 'WordPress', $redirect );
	}

	/**
	 * Data provider for test_redirect_status_unchanged_outside_redirect_canonical.
	 *
	 * @return array[] Test data.
	 */
	public function data_redirect_status_unchanged_outside_redirect_canonical() {
		return array(
			'301' => array( 301 ),
			'302' => array( 302 ),
			'307' => array( 307 ),
			'308' => array( 308 ),
		);
	}
}
