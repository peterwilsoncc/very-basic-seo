<?php
/**
 * Test 404 redirect guesses.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

/**
 * Test 404 redirect guesses.
 *
 * WordPress Core's `redirect_guess_404_permalink()` guesses the URL of a 404
 * request from the requested slug, matching published posts of any viewable
 * post type whose slug starts with the requested slug. `redirect_canonical()`
 * redirects to the guess with a 301 status.
 *
 * - Guesses matching the requested slug exactly, eg after a post type or
 *   permalink structure change, retain the 301 status.
 * - Guesses matching the requested slug as a prefix only are speculative so
 *   keep the 301 status and add the `X-Robots-Tag: noindex, follow` header and
 *   a `Cache-Control` header capping the cache at a day.
 *
 * Core's guess does not order its results, so where multiple posts match the
 * tests accept any of them.
 */
class Test_404_Guess_Redirects extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Create shared fixtures.
	 *
	 * All fixtures are published on 2025-06-15, the date used in the requested
	 * URLs as Core refines its guess by the requested date.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		$date        = '2025-06-15 12:00:00';
		$three_pages = "Page one.\n<!--nextpage-->\nPage two.\n<!--nextpage-->\nPage three.";

		// Exact matches in other post types.
		self::$ids['exact_page'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'guess-exact-page',
				'post_date'    => $date,
				'post_content' => $three_pages,
			)
		);

		self::$ids['exact_cpt'] = $factory->post->create(
			array(
				'post_type' => 'vbs_guess',
				'post_name' => 'guess-cpt-item',
				'post_date' => $date,
			)
		);

		// Single prefix match: requested as guess-prefix.
		self::$ids['prefix_post'] = $factory->post->create(
			array(
				'post_name' => 'guess-prefix-only-match',
				'post_date' => $date,
			)
		);

		// Multiple prefix matches: requested as guess-multi.
		self::$ids['multi_alpha'] = $factory->post->create(
			array(
				'post_name' => 'guess-multi-alpha',
				'post_date' => $date,
			)
		);
		self::$ids['multi_beta']  = $factory->post->create(
			array(
				'post_name' => 'guess-multi-beta',
				'post_date' => $date,
			)
		);

		// Exact and prefix matches: requested as guess-both.
		self::$ids['both_exact']  = $factory->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'guess-both',
				'post_date' => $date,
			)
		);
		self::$ids['both_prefix'] = $factory->post->create(
			array(
				'post_name' => 'guess-both-extended',
				'post_date' => $date,
			)
		);

		// Renamed post: redirected from its old slug by wp_old_slug_redirect().
		self::$ids['renamed'] = $factory->post->create(
			array(
				'post_name' => 'guess-renamed',
				'post_date' => $date,
			)
		);
		add_post_meta( self::$ids['renamed'], '_wp_old_slug', 'guess-original-name' );
	}

	/**
	 * Register post types used by the test class.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_guess',
			array(
				'public'  => true,
				'rewrite' => array( 'slug' => 'guess-items' ),
			)
		);
	}

	/**
	 * Assert a redirect has the expected additional headers.
	 *
	 * @param string[] $expected Expected header values keyed by header name.
	 * @param mixed    $redirect The redirect, see get_redirect().
	 */
	public function assert_redirect_headers( $expected, $redirect ) {
		$this->assertIsArray( $redirect, 'The request should redirect.' );
		$this->assertSameSetsWithIndex( $expected, $redirect['headers'], 'Unexpected additional headers.' );
	}

	/**
	 * Test guesses matching the requested slug exactly redirect with a plain 301.
	 *
	 * @dataProvider data_exact_guess_redirect
	 *
	 * @param string $path              Path to request, may contain fixture ID placeholders.
	 * @param string $expected_location Expected location path, may contain fixture ID placeholders.
	 * @param array  $context           Request context, see set_context().
	 */
	public function test_exact_guess_redirect( $path, $expected_location, $context ) {
		$this->set_context( $context );

		$redirect = $this->get_template_redirect( $path );

		$this->assert_redirect( $expected_location, 301, 'WordPress', $redirect );
		$this->assert_redirect_headers( array(), $redirect );
	}

	/**
	 * Data provider for test_exact_guess_redirect.
	 *
	 * @return array[] Test data.
	 */
	public function data_exact_guess_redirect() {
		$plain = array( 'permalinks' => 'plain' );

		return array(
			'page requested as a post'             => array( '/2025/06/15/guess-exact-page/', '/guess-exact-page/', array() ),
			'page requested as a post, query'      => array( '/2025/06/15/guess-exact-page/?param=value', '/guess-exact-page/?param=value', array() ),
			'page requested as a post, page 2'     => array( '/2025/06/15/guess-exact-page/2/', '/guess-exact-page/2/', array() ),
			'custom post type requested as a post' => array( '/2025/06/15/guess-cpt-item/', '/guess-items/guess-cpt-item/', array() ),
			'page requested by name, plain'        => array( '/?name=guess-exact-page', '/?page_id={exact_page}', $plain ),
			'custom post type by name, plain'      => array( '/?name=guess-cpt-item', '/?vbs_guess=guess-cpt-item', $plain ),
		);
	}

	/**
	 * Test guesses matching the requested slug as a prefix send the speculative headers.
	 *
	 * @dataProvider data_prefix_guess_redirect
	 *
	 * @param string $path              Path to request, may contain fixture ID placeholders.
	 * @param string $expected_location Expected location path, may contain fixture ID placeholders.
	 * @param array  $context           Request context, see set_context().
	 */
	public function test_prefix_guess_redirect( $path, $expected_location, $context ) {
		$this->set_context( $context );

		$redirect = $this->get_template_redirect( $path );

		$this->assert_redirect( $expected_location, self::SPECULATIVE_REDIRECT_STATUS, 'WordPress', $redirect );
		$this->assert_redirect_headers( self::SPECULATIVE_REDIRECT_HEADERS, $redirect );
	}

	/**
	 * Data provider for test_prefix_guess_redirect.
	 *
	 * @return array[] Test data.
	 */
	public function data_prefix_guess_redirect() {
		return array(
			'prefix match'                => array( '/2025/06/15/guess-prefix/', '/2025/06/15/guess-prefix-only-match/', array() ),
			'prefix match, query string'  => array( '/2025/06/15/guess-prefix/?param=value', '/2025/06/15/guess-prefix-only-match/?param=value', array() ),
			'prefix match, query strings' => array( '/2025/06/15/guess-prefix/?param=value&other=value2', '/2025/06/15/guess-prefix-only-match/?param=value&other=value2', array() ),
			'prefix match, partial word'  => array( '/2025/06/15/guess-prefix-on/', '/2025/06/15/guess-prefix-only-match/', array() ),
			'prefix match, plain'         => array( '/?name=guess-prefix', '/?p={prefix_post}', array( 'permalinks' => 'plain' ) ),
		);
	}

	/**
	 * Test a prefix guess with multiple matches redirects to one of them speculatively.
	 *
	 * Core's guess does not order its results so any match is accepted.
	 */
	public function test_prefix_guess_redirect_multiple_matches() {
		$redirect = $this->get_template_redirect( '/2025/06/15/guess-multi/' );

		$this->assertIsArray( $redirect, 'The request should redirect.' );
		$this->assertContains(
			$redirect['location'],
			array(
				get_permalink( self::$ids['multi_alpha'] ),
				get_permalink( self::$ids['multi_beta'] ),
			),
			'The redirect should be to one of the matching posts.'
		);
		$this->assertSame( self::SPECULATIVE_REDIRECT_STATUS, $redirect['status'], 'Unexpected redirect status.' );
		$this->assertSame( 'WordPress', $redirect['x_redirect_by'], 'Unexpected X-Redirect-By value.' );
		$this->assert_redirect_headers( self::SPECULATIVE_REDIRECT_HEADERS, $redirect );
	}

	/**
	 * Test the headers of a guess with exact and prefix matches depend on the post guessed.
	 *
	 * Both redirect with a 301, so the additional headers are what separates
	 * them. Core's guess does not order its results so either post may be
	 * guessed:
	 *
	 * - The exact match, a page, redirects without additional headers.
	 * - The prefix match, a post, redirects with the speculative headers.
	 */
	public function test_guess_redirect_exact_and_prefix_matches() {
		$redirect = $this->get_template_redirect( '/2025/06/15/guess-both/' );

		$exact_url  = get_permalink( self::$ids['both_exact'] );
		$prefix_url = get_permalink( self::$ids['both_prefix'] );

		$this->assertIsArray( $redirect, 'The request should redirect.' );
		$this->assertContains( $redirect['location'], array( $exact_url, $prefix_url ), 'The redirect should be to one of the matching posts.' );
		$this->assertSame( 'WordPress', $redirect['x_redirect_by'], 'Unexpected X-Redirect-By value.' );

		$this->assertSame( 301, $redirect['status'], 'Both matches should redirect with a 301.' );

		if ( $exact_url === $redirect['location'] ) {
			$this->assert_redirect_headers( array(), $redirect );
		} else {
			$this->assert_redirect_headers( self::SPECULATIVE_REDIRECT_HEADERS, $redirect );
		}
	}

	/**
	 * Test guesses including an out of range page redirect twice.
	 *
	 * Core includes the requested page number in the guessed URL without
	 * checking the guessed post's number of pages. The guessed URL is then
	 * redirected as an out of range page.
	 *
	 * @dataProvider data_guess_redirect_out_of_range_page
	 *
	 * @param string $path                   Path to request.
	 * @param string $expected_guess         Expected location path of the guess.
	 * @param int    $expected_guess_status  Expected HTTP status code of the guess.
	 * @param array  $expected_guess_headers Expected additional headers of the guess.
	 * @param string $expected_location      Expected location path of the out of range redirect.
	 */
	public function test_guess_redirect_out_of_range_page( $path, $expected_guess, $expected_guess_status, $expected_guess_headers, $expected_location ) {
		$guess = $this->get_template_redirect( $path );

		$this->assert_redirect( $expected_guess, $expected_guess_status, 'WordPress', $guess );
		$this->assert_redirect_headers( $expected_guess_headers, $guess );

		// Follow the guess.
		$redirect = $this->get_template_redirect( str_replace( home_url(), '', $guess['location'] ) );

		$this->assert_redirect( $expected_location, self::SPECULATIVE_REDIRECT_STATUS, 'WordPress', $redirect );
		$this->assert_redirect_headers( self::SPECULATIVE_REDIRECT_HEADERS, $redirect );
	}

	/**
	 * Data provider for test_guess_redirect_out_of_range_page.
	 *
	 * @return array[] Test data.
	 */
	public function data_guess_redirect_out_of_range_page() {
		$speculative = self::SPECULATIVE_REDIRECT_HEADERS;

		return array(
			'prefix match, page 4' => array( '/2025/06/15/guess-prefix/4/', '/2025/06/15/guess-prefix-only-match/4/', self::SPECULATIVE_REDIRECT_STATUS, $speculative, '/2025/06/15/guess-prefix-only-match/' ),
			'exact match, page 4'  => array( '/2025/06/15/guess-exact-page/4/', '/guess-exact-page/4/', 301, array(), '/guess-exact-page/' ),
		);
	}

	/**
	 * Test requests without a guess do not redirect.
	 *
	 * @dataProvider data_no_guess_redirect
	 *
	 * @param string $path Path to request.
	 */
	public function test_no_guess_redirect( $path ) {
		$this->assertFalse( $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_no_guess_redirect.
	 *
	 * @return array[] Test data.
	 */
	public function data_no_guess_redirect() {
		return array(
			'no match'                  => array( '/2025/06/15/guess-nothing-matches/' ),
			'match on a different date' => array( '/2025/06/16/guess-prefix-only-match/' ),
			'existing post'             => array( '/2025/06/15/guess-prefix-only-match/' ),
			'existing page'             => array( '/guess-exact-page/' ),
		);
	}

	/**
	 * Test old slug redirects retain their 301 status without additional headers.
	 *
	 * Redirects by `wp_old_slug_redirect()` are not guesses.
	 */
	public function test_old_slug_redirect_unchanged() {
		$redirect = $this->get_template_redirect( '/2025/06/15/guess-original-name/' );

		$this->assert_redirect( '/2025/06/15/guess-renamed/', 301, 'WordPress', $redirect );
		$this->assert_redirect_headers( array(), $redirect );
	}
}
