<?php
/**
 * Test out of range page requests redirect to page 1.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

/**
 * Test out of range page requests redirect to page 1.
 *
 * Posts split by page breaks redirect to page 1 with a 301 status when a page
 * beyond the last page is requested:
 *
 * - WordPress Core's `redirect_canonical()` performs most of these redirects
 *   with a 301 status, the plugin adds the speculative redirect headers.
 * - Core does not redirect out of range pages of a static front page, eg
 *   /page/4/, the plugin performs these redirects.
 *
 * Redirects are intercepted via the `x_redirect_by` filter, which throws an
 * exception to prevent `wp_redirect()` sending headers and the caller exiting.
 */
class Test_Out_Of_Range_Redirects extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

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
	 * Test out of range pages redirect to page 1 with a 301 status.
	 *
	 * @dataProvider data_out_of_range_redirect
	 *
	 * @param string $path              Path to request.
	 * @param string $expected_location Expected location path.
	 */
	public function test_out_of_range_redirect( $path, $expected_location ) {
		$this->assert_redirect( $expected_location, self::SPECULATIVE_REDIRECT_STATUS, 'WordPress', $this->get_template_redirect( $path ) );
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
	 * Test out of range pages redirect to page 1 with a 301 status with a static front page.
	 *
	 * @dataProvider data_out_of_range_redirect_static_front_page
	 *
	 * @param string $path              Path to request.
	 * @param string $expected_location Expected location path.
	 * @param string $expected_by       Expected X-Redirect-By value.
	 */
	public function test_out_of_range_redirect_static_front_page( $path, $expected_location, $expected_by ) {
		$this->set_static_front_page();

		$this->assert_redirect( $expected_location, self::SPECULATIVE_REDIRECT_STATUS, $expected_by, $this->get_template_redirect( $path ) );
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
	 * Test out of range pages redirect to page 1 with a 301 status with plain permalinks.
	 *
	 * @dataProvider data_out_of_range_redirect_plain_permalinks
	 *
	 * @param string $path              Path to request, may contain fixture ID placeholders.
	 * @param string $expected_location Expected location path, may contain fixture ID placeholders.
	 */
	public function test_out_of_range_redirect_plain_permalinks( $path, $expected_location ) {
		$this->set_permalink_structure( '' );

		$this->assert_redirect( $expected_location, self::SPECULATIVE_REDIRECT_STATUS, 'WordPress', $this->get_template_redirect( $path ) );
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

		$this->assert_redirect( $expected_location, self::SPECULATIVE_REDIRECT_STATUS, 'WordPress', $this->get_template_redirect( $path ) );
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
			'home, page 2'                     => array( '/page/2/' ),
			'home, past last page (404)'       => array( '/page/999/' ),
			'paged post, page 2, query string' => array( '/2025/06/15/rp-paged-post/2/?param=value' ),
			'single post, query string'        => array( '/2025/06/15/rp-single-post/?param=value' ),
		);
	}

	/**
	 * Test out of range comment pages redirect to the post with a 301 status.
	 *
	 * The single post fixture has 10 comments, 5 per page: 2 comment pages.
	 * The paged post fixture has no comments: 1 comment page.
	 *
	 * @dataProvider data_out_of_range_comment_page_redirect
	 *
	 * @param string $path              Path to request.
	 * @param string $expected_location Expected location path.
	 */
	public function test_out_of_range_comment_page_redirect( $path, $expected_location ) {
		$this->assert_redirect( $expected_location, self::SPECULATIVE_REDIRECT_STATUS, 'Very Basic SEO', $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_out_of_range_comment_page_redirect.
	 *
	 * @return array[] Test data.
	 */
	public function data_out_of_range_comment_page_redirect() {
		return array(
			'comment page 3'                 => array( '/2025/06/15/rp-single-post/comment-page-3/', '/2025/06/15/rp-single-post/' ),
			'comment page 99'                => array( '/2025/06/15/rp-single-post/comment-page-99/', '/2025/06/15/rp-single-post/' ),
			'comment page 3, query string'   => array( '/2025/06/15/rp-single-post/comment-page-3/?param=value', '/2025/06/15/rp-single-post/?param=value' ),
			'comment page 3, query strings'  => array( '/2025/06/15/rp-single-post/comment-page-3/?param=value&other=value2', '/2025/06/15/rp-single-post/?param=value&other=value2' ),
			'post without comments, page 2'  => array( '/2025/06/15/rp-paged-post/comment-page-2/', '/2025/06/15/rp-paged-post/' ),
			'paged page without comments, 2' => array( '/rp-paged-page/comment-page-2/', '/rp-paged-page/' ),
		);
	}

	/**
	 * Test out of range comment pages redirect to the post with plain permalinks.
	 *
	 * @dataProvider data_out_of_range_comment_page_redirect_plain_permalinks
	 *
	 * @param string $path              Path to request, may contain fixture ID placeholders.
	 * @param string $expected_location Expected location path, may contain fixture ID placeholders.
	 */
	public function test_out_of_range_comment_page_redirect_plain_permalinks( $path, $expected_location ) {
		$this->set_permalink_structure( '' );

		$this->assert_redirect( $expected_location, self::SPECULATIVE_REDIRECT_STATUS, 'Very Basic SEO', $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_out_of_range_comment_page_redirect_plain_permalinks.
	 *
	 * @return array[] Test data.
	 */
	public function data_out_of_range_comment_page_redirect_plain_permalinks() {
		return array(
			'comment page 3'               => array( '/?p={single_post}&cpage=3', '/?p={single_post}' ),
			'comment page 3, query string' => array( '/?p={single_post}&cpage=3&param=value', '/?p={single_post}&param=value' ),
		);
	}

	/**
	 * Test comment pages redirect to the post with a 301 when comment pagination is disabled.
	 *
	 * With comment pagination disabled, all comments are displayed on the post
	 * so comment pages are permanently redirected to the post by WordPress
	 * Core's `redirect_canonical()`. The status is not modified, including for
	 * pages beyond the number of comment pages had pagination been enabled.
	 *
	 * @dataProvider data_comment_page_redirect_comment_pagination_disabled
	 *
	 * @param string $path              Path to request.
	 * @param string $expected_location Expected location path.
	 */
	public function test_comment_page_redirect_comment_pagination_disabled( $path, $expected_location ) {
		$this->set_option( 'page_comments', 0 );

		$this->assert_redirect( $expected_location, 301, 'WordPress', $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_comment_page_redirect_comment_pagination_disabled.
	 *
	 * @return array[] Test data.
	 */
	public function data_comment_page_redirect_comment_pagination_disabled() {
		return array(
			'comment page 1'               => array( '/2025/06/15/rp-single-post/comment-page-1/', '/2025/06/15/rp-single-post/' ),
			'comment page 2'               => array( '/2025/06/15/rp-single-post/comment-page-2/', '/2025/06/15/rp-single-post/' ),
			'comment page 3'               => array( '/2025/06/15/rp-single-post/comment-page-3/', '/2025/06/15/rp-single-post/' ),
			'comment page 99'              => array( '/2025/06/15/rp-single-post/comment-page-99/', '/2025/06/15/rp-single-post/' ),
			'comment page 2, query string' => array( '/2025/06/15/rp-single-post/comment-page-2/?param=value', '/2025/06/15/rp-single-post/?param=value' ),
		);
	}

	/**
	 * Test comment pages redirect to the post with a 301 when comment pagination is disabled with plain permalinks.
	 *
	 * WordPress Core only redirects comment pages with pretty permalinks, so the
	 * plugin performs these redirects, matching Core's 301 status.
	 *
	 * @dataProvider data_comment_page_redirect_comment_pagination_disabled_plain_permalinks
	 *
	 * @param string $path              Path to request, may contain fixture ID placeholders.
	 * @param string $expected_location Expected location path, may contain fixture ID placeholders.
	 */
	public function test_comment_page_redirect_comment_pagination_disabled_plain_permalinks( $path, $expected_location ) {
		$this->set_permalink_structure( '' );
		$this->set_option( 'page_comments', 0 );

		$this->assert_redirect( $expected_location, 301, 'Very Basic SEO', $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_comment_page_redirect_comment_pagination_disabled_plain_permalinks.
	 *
	 * @return array[] Test data.
	 */
	public function data_comment_page_redirect_comment_pagination_disabled_plain_permalinks() {
		return array(
			'comment page 1'               => array( '/?p={single_post}&cpage=1', '/?p={single_post}' ),
			'comment page 2'               => array( '/?p={single_post}&cpage=2', '/?p={single_post}' ),
			'comment page 3'               => array( '/?p={single_post}&cpage=3', '/?p={single_post}' ),
			'comment page 2, query string' => array( '/?p={single_post}&cpage=2&param=value', '/?p={single_post}&param=value' ),
		);
	}

	/**
	 * Test comment page redirects when the oldest comments are displayed first.
	 *
	 * With `default_comments_page` set to `oldest`, the post displays the first
	 * comment page so WordPress Core permanently redirects comment page 1 to the
	 * post. Core only does so with pretty permalinks. Out of range comment pages
	 * redirect to the post speculatively.
	 *
	 * @dataProvider data_comment_page_redirect_oldest_first
	 *
	 * @param string $path              Path to request, may contain fixture ID placeholders.
	 * @param string $expected_location Expected location path, may contain fixture ID placeholders.
	 * @param int    $expected_status   Expected HTTP status code.
	 * @param string $expected_by       Expected X-Redirect-By value.
	 * @param string $permalinks        Permalink structure, pretty or plain.
	 */
	public function test_comment_page_redirect_oldest_first( $path, $expected_location, $expected_status, $expected_by, $permalinks ) {
		if ( 'plain' === $permalinks ) {
			$this->set_permalink_structure( '' );
		}
		$this->set_option( 'default_comments_page', 'oldest' );

		$this->assert_redirect( $expected_location, $expected_status, $expected_by, $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_comment_page_redirect_oldest_first.
	 *
	 * @return array[] Test data.
	 */
	public function data_comment_page_redirect_oldest_first() {
		return array(
			// Redirected by WordPress Core, not a speculative redirect.
			'comment page 1'                   => array( '/2025/06/15/rp-single-post/comment-page-1/', '/2025/06/15/rp-single-post/', 301, 'WordPress', 'pretty' ),
			'comment page 1, query string'     => array( '/2025/06/15/rp-single-post/comment-page-1/?param=value', '/2025/06/15/rp-single-post/?param=value', 301, 'WordPress', 'pretty' ),

			// Out of range, redirected by the plugin.
			'comment page 3'                   => array( '/2025/06/15/rp-single-post/comment-page-3/', '/2025/06/15/rp-single-post/', self::SPECULATIVE_REDIRECT_STATUS, 'Very Basic SEO', 'pretty' ),
			'comment page 3, query string'     => array( '/2025/06/15/rp-single-post/comment-page-3/?param=value', '/2025/06/15/rp-single-post/?param=value', self::SPECULATIVE_REDIRECT_STATUS, 'Very Basic SEO', 'pretty' ),
			'comment page 3, plain permalinks' => array( '/?p={single_post}&cpage=3', '/?p={single_post}', self::SPECULATIVE_REDIRECT_STATUS, 'Very Basic SEO', 'plain' ),
		);
	}

	/**
	 * Test in range comment pages do not redirect when the oldest comments are displayed first.
	 *
	 * With plain permalinks WordPress Core does not redirect comment page 1 to
	 * the post and as the page is in range, nor does the plugin.
	 *
	 * @dataProvider data_no_redirect_comment_page_oldest_first
	 *
	 * @param string $path       Path to request, may contain fixture ID placeholders.
	 * @param string $permalinks Permalink structure, pretty or plain.
	 */
	public function test_no_redirect_comment_page_oldest_first( $path, $permalinks ) {
		if ( 'plain' === $permalinks ) {
			$this->set_permalink_structure( '' );
		}
		$this->set_option( 'default_comments_page', 'oldest' );

		$this->assertFalse( $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_no_redirect_comment_page_oldest_first.
	 *
	 * @return array[] Test data.
	 */
	public function data_no_redirect_comment_page_oldest_first() {
		return array(
			'post'                             => array( '/2025/06/15/rp-single-post/', 'pretty' ),
			'comment page 2, last page'        => array( '/2025/06/15/rp-single-post/comment-page-2/', 'pretty' ),
			'comment page 2, plain permalinks' => array( '/?p={single_post}&cpage=2', 'plain' ),
			'comment page 1, plain permalinks' => array( '/?p={single_post}&cpage=1', 'plain' ),
		);
	}

	/**
	 * Test in range comment pages do not redirect.
	 *
	 * @dataProvider data_no_redirect_comment_page
	 *
	 * @param string $path Path to request, may contain fixture ID placeholders.
	 */
	public function test_no_redirect_comment_page( $path ) {
		$this->assertFalse( $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_no_redirect_comment_page.
	 *
	 * @return array[] Test data.
	 */
	public function data_no_redirect_comment_page() {
		return array(
			'comment page 1'                => array( '/2025/06/15/rp-single-post/comment-page-1/' ),
			'comment page 2, last page'     => array( '/2025/06/15/rp-single-post/comment-page-2/' ),
			'comment page 2, query string'  => array( '/2025/06/15/rp-single-post/comment-page-2/?param=value' ),
			'post without comments, page 1' => array( '/2025/06/15/rp-paged-post/comment-page-1/' ),
		);
	}

	/**
	 * Test in range comment pages do not redirect with plain permalinks.
	 *
	 * @dataProvider data_no_redirect_comment_page_plain_permalinks
	 *
	 * @param string $path Path to request, may contain fixture ID placeholders.
	 */
	public function test_no_redirect_comment_page_plain_permalinks( $path ) {
		$this->set_permalink_structure( '' );

		$this->assertFalse( $this->get_template_redirect( $path ) );
	}

	/**
	 * Data provider for test_no_redirect_comment_page_plain_permalinks.
	 *
	 * @return array[] Test data.
	 */
	public function data_no_redirect_comment_page_plain_permalinks() {
		return array(
			'comment page 1' => array( '/?p={single_post}&cpage=1' ),
			'comment page 2' => array( '/?p={single_post}&cpage=2' ),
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
				// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Testing the redirect.
				wp_redirect( home_url( '/elsewhere/' ), $status );
			}
		);

		$this->assert_redirect( '/elsewhere/', $status, 'WordPress', $redirect );
		$this->assertSame( array(), $redirect['headers'], 'No additional headers should be sent.' );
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

	/**
	 * Test out of range redirects send the speculative redirect headers.
	 *
	 * Applies to redirects performed by WordPress Core and those performed by the
	 * plugin: the `X-Robots-Tag: noindex, follow` header and a `Cache-Control`
	 * header capping the cache at a day. No other headers are sent by the plugin.
	 *
	 * @dataProvider data_out_of_range_redirect_headers
	 *
	 * @param string $path    Path to request, may contain fixture ID placeholders.
	 * @param array  $context Request context, see set_context().
	 */
	public function test_out_of_range_redirect_headers( $path, $context ) {
		$this->set_context( $context );

		$redirect = $this->get_template_redirect( $path );

		$this->assertIsArray( $redirect, 'The request should redirect.' );
		$this->assertSame( self::SPECULATIVE_REDIRECT_STATUS, $redirect['status'], 'The redirect should use a 301 status.' );
		$this->assertSameSetsWithIndex( self::SPECULATIVE_REDIRECT_HEADERS, $redirect['headers'], 'Unexpected additional headers.' );
	}

	/**
	 * Data provider for test_out_of_range_redirect_headers.
	 *
	 * @return array[] Test data.
	 */
	public function data_out_of_range_redirect_headers() {
		return array(
			// Redirected by WordPress Core, status modified.
			'paged post, page 4'               => array( '/2025/06/15/rp-paged-post/4/', array() ),
			'paged post, page 4, query string' => array( '/2025/06/15/rp-paged-post/4/?param=value', array() ),
			'paged page, page 4'               => array( '/rp-paged-page/4/', array() ),
			'single post, page 2'              => array( '/2025/06/15/rp-single-post/2/', array() ),
			'paged post, page 4, plain'        => array( '/?p={paged_post}&page=4', array( 'permalinks' => 'plain' ) ),
			'static front via slug, page 4'    => array( '/rp-static-front/4/', array( 'static' => true ) ),
			'static front, page 4, plain'      => array(
				'/?page=4',
				array(
					'permalinks' => 'plain',
					'static'     => true,
				),
			),

			// Redirected by the plugin.
			'static front, page 4'             => array( '/page/4/', array( 'static' => true ) ),
			'static front, page 4, query'      => array( '/page/4/?param=value', array( 'static' => true ) ),
			'comment page 3'                   => array( '/2025/06/15/rp-single-post/comment-page-3/', array() ),
			'comment page 3, query string'     => array( '/2025/06/15/rp-single-post/comment-page-3/?param=value', array() ),
			'comment page 3, plain'            => array( '/?p={single_post}&cpage=3', array( 'permalinks' => 'plain' ) ),
			'comment page 3, oldest first'     => array( '/2025/06/15/rp-single-post/comment-page-3/', array( 'options' => array( 'default_comments_page' => 'oldest' ) ) ),
			'post without comments, page 2'    => array( '/2025/06/15/rp-paged-post/comment-page-2/', array() ),
		);
	}

	/**
	 * Test redirects that are not out of range do not send additional headers.
	 *
	 * @dataProvider data_redirect_headers_not_out_of_range
	 *
	 * @param string $path            Path to request, may contain fixture ID placeholders.
	 * @param array  $context         Request context, see set_context().
	 * @param int    $expected_status Expected HTTP status code.
	 */
	public function test_redirect_headers_not_out_of_range( $path, $context, $expected_status ) {
		$this->set_context( $context );

		$redirect = $this->get_template_redirect( $path );

		$this->assertIsArray( $redirect, 'The request should redirect.' );
		$this->assertSame( $expected_status, $redirect['status'], 'Unexpected redirect status.' );
		$this->assertSame( array(), $redirect['headers'], 'No additional headers should be sent.' );
	}

	/**
	 * Data provider for test_redirect_headers_not_out_of_range.
	 *
	 * @return array[] Test data.
	 */
	public function data_redirect_headers_not_out_of_range() {
		return array(
			// Canonical redirects by WordPress Core.
			'missing trailing slash'                => array( '/2025/06/15/rp-single-post', array(), 301 ),
			'in range page, no trailing slash'      => array( '/2025/06/15/rp-paged-post/2', array(), 301 ),
			'post ID query string'                  => array( '/?p={single_post}', array(), 301 ),
			'static front via slug, page 2'         => array( '/rp-static-front/2/', array( 'static' => true ), 301 ),
			'comment page 1, oldest first'          => array( '/2025/06/15/rp-single-post/comment-page-1/', array( 'options' => array( 'default_comments_page' => 'oldest' ) ), 301 ),

			// Comment pagination disabled.
			'comments not paginated, page 2'        => array( '/2025/06/15/rp-single-post/comment-page-2/', array( 'options' => array( 'page_comments' => 0 ) ), 301 ),
			'comments not paginated, page 3'        => array( '/2025/06/15/rp-single-post/comment-page-3/', array( 'options' => array( 'page_comments' => 0 ) ), 301 ),
			'comments not paginated, page 2, plain' => array(
				'/?p={single_post}&cpage=2',
				array(
					'permalinks' => 'plain',
					'options'    => array( 'page_comments' => 0 ),
				),
				301,
			),
		);
	}
}
