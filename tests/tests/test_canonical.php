<?php
/**
 * Test Canonical URLs.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Canonical;

/**
 * Test Canonical URLs.
 */
class Test_Canonical extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Create shared fixtures.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		$date = '2025-06-15 12:00:00';

		self::$ids['author'] = $factory->user->create(
			array(
				'role'          => 'author',
				'user_login'    => 'canonical-author',
				'user_nicename' => 'canonical-author',
			)
		);

		self::$ids['category'] = $factory->category->create( array( 'slug' => 'canonical-cat' ) );

		// Five archive posts: categorized, tagged, by the same author, aside format.
		for ( $i = 1; $i <= 5; $i++ ) {
			$post_id = $factory->post->create(
				array(
					'post_title'    => "Archive post {$i}",
					'post_date'     => $date,
					'post_author'   => self::$ids['author'],
					'post_category' => array( self::$ids['category'] ),
					'tags_input'    => array( 'canonical-tag' ),
				)
			);
			set_post_format( $post_id, 'aside' );
		}

		// Three posts of a custom post type with an archive.
		$factory->post->create_many( 3, array( 'post_type' => 'vbs_archive' ) );

		$three_pages = "Page one.\n<!--nextpage-->\nPage two.\n<!--nextpage-->\nPage three.";

		self::$ids['paged_post'] = $factory->post->create(
			array(
				'post_name'    => 'paged-post',
				'post_date'    => $date,
				'post_content' => $three_pages,
			)
		);

		self::$ids['paged_page'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'paged-page',
				'post_content' => $three_pages,
			)
		);

		self::$ids['static_front'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'static-front',
				'post_content' => $three_pages,
			)
		);

		self::$ids['blog'] = $factory->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'blog',
			)
		);

		self::$ids['comment_post'] = $factory->post->create(
			array(
				'post_name' => 'comment-post',
				'post_date' => $date,
			)
		);
		$factory->comment->create_post_comments( self::$ids['comment_post'], 10 );
	}

	/**
	 * Register post types used by the test class.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_archive',
			array(
				'public'      => true,
				'has_archive' => 'vbs-archives',
			)
		);
	}

	/**
	 * Get the canonical URLs rendered in the head of the current request.
	 *
	 * Fires the `wp_head` action and parses the output, so the tests cover
	 * both the singular canonical URLs rendered by WordPress Core and the
	 * archive canonical URLs rendered by the plugin.
	 *
	 * @return string[] The canonical URLs, decoded.
	 */
	public function get_rendered_canonical_urls() {
		$links = $this->get_rendered_links();

		return isset( $links['canonical'] ) ? $links['canonical'] : array();
	}

	/**
	 * Get the canonical URL rendered in the head of the current request.
	 *
	 * @return string|false The canonical URL, false if there is none.
	 */
	public function get_current_canonical_url() {
		$canonicals = $this->get_rendered_canonical_urls();
		$this->assertLessThanOrEqual( 1, count( $canonicals ), 'There should be no more than one canonical URL.' );

		return $canonicals ? $canonicals[0] : false;
	}

	/**
	 * Test the canonical URL with the latest posts shown on the front page.
	 *
	 * @dataProvider data_canonical_url
	 *
	 * @param string       $path     Path to request.
	 * @param string|false $expected Expected canonical path, false for no canonical URL.
	 */
	public function test_canonical_url( $path, $expected ) {
		$this->go_to( home_url( $path ) );

		$expected = false === $expected ? false : home_url( $expected );
		$this->assertSame( $expected, $this->get_current_canonical_url() );
	}

	/**
	 * Data provider for test_canonical_url.
	 *
	 * @return array[] Test data.
	 */
	public function data_canonical_url() {
		return array(
			'home'                     => array( '/', '/' ),
			'home, page 2'             => array( '/page/2/', '/page/2/' ),
			'home, page 3'             => array( '/page/3/', '/page/3/' ),
			'home, query string'       => array( '/page/2/?utm_source=test', '/page/2/' ),
			'category'                 => array( '/category/canonical-cat/', '/category/canonical-cat/' ),
			'category, page 2'         => array( '/category/canonical-cat/page/2/', '/category/canonical-cat/page/2/' ),
			'category, query string'   => array( '/category/canonical-cat/page/2/?utm_source=test', '/category/canonical-cat/page/2/' ),
			'tag'                      => array( '/tag/canonical-tag/', '/tag/canonical-tag/' ),
			'tag, page 2'              => array( '/tag/canonical-tag/page/2/', '/tag/canonical-tag/page/2/' ),
			'post format'              => array( '/type/aside/', '/type/aside/' ),
			'post format, page 2'      => array( '/type/aside/page/2/', '/type/aside/page/2/' ),
			'author'                   => array( '/author/canonical-author/', '/author/canonical-author/' ),
			'author, page 2'           => array( '/author/canonical-author/page/2/', '/author/canonical-author/page/2/' ),
			'post type archive'        => array( '/vbs-archives/', '/vbs-archives/' ),
			'post type archive, p2'    => array( '/vbs-archives/page/2/', '/vbs-archives/page/2/' ),
			'year'                     => array( '/2025/', '/2025/' ),
			'year, page 2'             => array( '/2025/page/2/', '/2025/page/2/' ),
			'month'                    => array( '/2025/06/', '/2025/06/' ),
			'month, page 2'            => array( '/2025/06/page/2/', '/2025/06/page/2/' ),
			'day'                      => array( '/2025/06/15/', '/2025/06/15/' ),
			'day, page 2'              => array( '/2025/06/15/page/2/', '/2025/06/15/page/2/' ),
			'search'                   => array( '/?s=archive', false ),
			'search, page 2'           => array( '/page/2/?s=archive', false ),
			'not found'                => array( '/does-not-exist/', false ),
			'paged post'               => array( '/2025/06/15/paged-post/', '/2025/06/15/paged-post/' ),
			'paged post, page 2'       => array( '/2025/06/15/paged-post/2/', '/2025/06/15/paged-post/2/' ),
			'paged page'               => array( '/paged-page/', '/paged-page/' ),
			'paged page, page 2'       => array( '/paged-page/2/', '/paged-page/2/' ),
			'comments'                 => array( '/2025/06/15/comment-post/', '/2025/06/15/comment-post/' ),
			'comments, comment page 1' => array( '/2025/06/15/comment-post/comment-page-1/', '/2025/06/15/comment-post/' ),
			'comments, comment page 2' => array( '/2025/06/15/comment-post/comment-page-2/', '/2025/06/15/comment-post/' ),
		);
	}

	/**
	 * Test the canonical URL with a static front page and a posts page.
	 *
	 * @dataProvider data_canonical_url_static_front_page
	 *
	 * @param string $path     Path to request.
	 * @param string $expected Expected canonical path.
	 */
	public function test_canonical_url_static_front_page( $path, $expected ) {
		$this->set_static_front_page();
		$this->go_to( home_url( $path ) );

		$this->assertSame( home_url( $expected ), $this->get_current_canonical_url() );
	}

	/**
	 * Data provider for test_canonical_url_static_front_page.
	 *
	 * @return array[] Test data.
	 */
	public function data_canonical_url_static_front_page() {
		return array(
			'front page'               => array( '/', '/' ),
			'front page, page 2'       => array( '/page/2/', '/page/2/' ),
			'front page, page 3'       => array( '/page/3/', '/page/3/' ),
			'front page via slug'      => array( '/static-front/', '/' ),
			'front page via slug, p2'  => array( '/static-front/2/', '/page/2/' ),
			'posts page'               => array( '/blog/', '/blog/' ),
			'posts page, page 2'       => array( '/blog/page/2/', '/blog/page/2/' ),
			'posts page, page 3'       => array( '/blog/page/3/', '/blog/page/3/' ),
			'posts page, query string' => array( '/blog/page/2/?utm_source=test', '/blog/page/2/' ),
			'paged page, page 2'       => array( '/paged-page/2/', '/paged-page/2/' ),
			'category, page 2'         => array( '/category/canonical-cat/page/2/', '/category/canonical-cat/page/2/' ),
		);
	}

	/**
	 * Test the canonical URL with plain permalinks.
	 *
	 * @dataProvider data_canonical_url_plain_permalinks
	 *
	 * @param string $path     Path to request, may contain fixture ID placeholders.
	 * @param string $expected Expected canonical path, may contain fixture ID placeholders.
	 */
	public function test_canonical_url_plain_permalinks( $path, $expected ) {
		$this->set_permalink_structure( '' );
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$this->assertSame( home_url( $this->replace_id_placeholders( $expected ) ), $this->get_current_canonical_url() );
	}

	/**
	 * Data provider for test_canonical_url_plain_permalinks.
	 *
	 * @return array[] Test data.
	 */
	public function data_canonical_url_plain_permalinks() {
		return array(
			'home, page 2'         => array( '/?paged=2', '/?paged=2' ),
			'category, page 2'     => array( '/?cat={category}&paged=2', '/?cat={category}&paged=2' ),
			'author, page 2'       => array( '/?author={author}&paged=2', '/?author={author}&paged=2' ),
			'year, page 2'         => array( '/?m=2025&paged=2', '/?m=2025&paged=2' ),
			'month, page 2'        => array( '/?m=202506&paged=2', '/?m=202506&paged=2' ),
			'day, page 2'          => array( '/?m=20250615&paged=2', '/?m=20250615&paged=2' ),
			'day via query vars'   => array( '/?year=2025&monthnum=6&day=15&paged=2', '/?m=20250615&paged=2' ),
			'paged post, page 2'   => array( '/?p={paged_post}&page=2', '/?p={paged_post}&page=2' ),
			'comments, comment p2' => array( '/?p={comment_post}&cpage=2', '/?p={comment_post}' ),
		);
	}

	/**
	 * Test the canonical URL with a static front page, a posts page and plain permalinks.
	 *
	 * @dataProvider data_canonical_url_static_front_page_plain_permalinks
	 *
	 * @param string $path     Path to request, may contain fixture ID placeholders.
	 * @param string $expected Expected canonical path, may contain fixture ID placeholders.
	 */
	public function test_canonical_url_static_front_page_plain_permalinks( $path, $expected ) {
		$this->set_permalink_structure( '' );
		$this->set_static_front_page();
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$this->assertSame( home_url( $this->replace_id_placeholders( $expected ) ), $this->get_current_canonical_url() );
	}

	/**
	 * Data provider for test_canonical_url_static_front_page_plain_permalinks.
	 *
	 * @return array[] Test data.
	 */
	public function data_canonical_url_static_front_page_plain_permalinks() {
		return array(
			'front page'               => array( '/', '/' ),
			'front page, page 2'       => array( '/?page=2', '/?page=2' ),
			'front page via ID, p2'    => array( '/?page_id={static_front}&page=2', '/?page=2' ),
			'posts page'               => array( '/?page_id={blog}', '/?page_id={blog}' ),
			'posts page, page 2'       => array( '/?page_id={blog}&paged=2', '/?page_id={blog}&paged=2' ),
			'posts page, page 3'       => array( '/?page_id={blog}&paged=3', '/?page_id={blog}&paged=3' ),
			'posts page, query string' => array( '/?page_id={blog}&paged=2&utm_source=test', '/?page_id={blog}&paged=2' ),
		);
	}

	/**
	 * Test the archive canonical URL filters are applied.
	 *
	 * @dataProvider data_archive_canonical_url_filter
	 *
	 * @param string $path          Path to request.
	 * @param string $type          Archive type in the hook name.
	 * @param string $expected_base Expected base URL path passed to the filter.
	 */
	public function test_archive_canonical_url_filter( $path, $type, $expected_base ) {
		$filter = new \MockAction();
		add_filter( "very_basic_seo_{$type}-archive_canonical_url", array( $filter, 'filter' ), 10, 4 );

		$this->go_to( home_url( $path ) );
		Canonical\get_archive_canonical_url();

		$this->assertSame( 1, $filter->get_call_count(), 'The filter should be called once.' );

		$args = $filter->get_args()[0];
		$this->assertSame( home_url( $path ), $args[0], 'The canonical URL should be passed to the filter.' );
		$this->assertSame( 2, $args[1], 'The page number should be passed to the filter.' );
		$this->assertSame( home_url( $expected_base ), $args[2], 'The base URL should be passed to the filter.' );
		$this->assertSame( get_queried_object(), $args[3], 'The queried object should be passed to the filter.' );
	}

	/**
	 * Data provider for test_archive_canonical_url_filter.
	 *
	 * @return array[] Test data.
	 */
	public function data_archive_canonical_url_filter() {
		return array(
			'home'              => array( '/page/2/', 'home', '/' ),
			'category'          => array( '/category/canonical-cat/page/2/', 'term', '/category/canonical-cat/' ),
			'tag'               => array( '/tag/canonical-tag/page/2/', 'term', '/tag/canonical-tag/' ),
			'post format'       => array( '/type/aside/page/2/', 'term', '/type/aside/' ),
			'author'            => array( '/author/canonical-author/page/2/', 'author', '/author/canonical-author/' ),
			'post type archive' => array( '/vbs-archives/page/2/', 'post-type', '/vbs-archives/' ),
			'date'              => array( '/2025/06/page/2/', 'date', '/2025/06/' ),
		);
	}

	/**
	 * Test the archive canonical URL filter can modify the URL.
	 */
	public function test_archive_canonical_url_filter_modifies_url() {
		add_filter(
			'very_basic_seo_term-archive_canonical_url',
			function () {
				return 'https://example.com/custom/';
			}
		);

		$this->go_to( home_url( '/category/canonical-cat/page/2/' ) );

		$this->assertSame( 'https://example.com/custom/', Canonical\get_archive_canonical_url() );
	}

	/**
	 * Test the archive canonical URL is rendered.
	 */
	public function test_render_archive_canonical_url() {
		$this->go_to( home_url( '/category/canonical-cat/page/2/' ) );

		$expected = '<link rel="canonical" href="' . esc_url( home_url( '/category/canonical-cat/page/2/' ) ) . '" />' . "\n";
		$this->assertSame( $expected, get_echo( 'PWCC\VeryBasicSEO\Canonical\render_archive_canonical_url' ) );
	}

	/**
	 * Test the archive canonical URL is escaped when rendered.
	 */
	public function test_render_archive_canonical_url_escapes_url() {
		$this->set_permalink_structure( '' );
		$this->go_to( home_url( '/?m=202506&paged=2' ) );

		$expected = '<link rel="canonical" href="' . home_url( '/?m=202506&#038;paged=2' ) . '" />' . "\n";
		$this->assertSame( $expected, get_echo( 'PWCC\VeryBasicSEO\Canonical\render_archive_canonical_url' ) );
	}

	/**
	 * Test the archive canonical URL is not rendered when filtered to an empty value.
	 *
	 * @dataProvider data_canonical_url_filtered_to_empty_value
	 *
	 * @param mixed $value The empty value.
	 */
	public function test_archive_canonical_url_filtered_to_empty_value( $value ) {
		add_filter(
			'very_basic_seo_term-archive_canonical_url',
			static function () use ( $value ) {
				return $value;
			}
		);
		$this->go_to( home_url( '/category/canonical-cat/page/2/' ) );

		$this->assertSame( array(), $this->get_rendered_canonical_urls() );
	}

	/**
	 * Test the singular canonical URL is not rendered when filtered to an empty value.
	 *
	 * @dataProvider data_canonical_url_filtered_to_empty_value
	 *
	 * @param mixed $value The empty value.
	 */
	public function test_singular_canonical_url_filtered_to_empty_value( $value ) {
		add_filter(
			'get_canonical_url',
			static function () use ( $value ) {
				return $value;
			}
		);
		$this->go_to( home_url( '/2025/06/15/paged-post/2/' ) );

		$this->assertSame( array(), $this->get_rendered_canonical_urls() );
	}

	/**
	 * Data provider for:
	 * - test_archive_canonical_url_filtered_to_empty_value
	 * - test_singular_canonical_url_filtered_to_empty_value
	 *
	 * @return array[] Test data.
	 */
	public function data_canonical_url_filtered_to_empty_value() {
		return array(
			'null'                => array( null ),
			'false'               => array( false ),
			'empty string'        => array( '' ),
			'space'               => array( ' ' ),
			'whitespace'          => array( " \t\n" ),
			'string zero'         => array( '0' ),
			'integer zero'        => array( 0 ),
			'empty array'         => array( array() ),
			'true'                => array( true ),
			'array of URLs'       => array( array( 'https://example.com/' ) ),
			'disallowed protocol' => array( 'javascript:alert(1)' ),
		);
	}

	/**
	 * Test whitespace is trimmed from filtered canonical URLs.
	 *
	 * @dataProvider data_canonical_url_filtered_with_whitespace
	 *
	 * @param string $path Path to request.
	 * @param string $hook Filter hook.
	 */
	public function test_canonical_url_filtered_with_whitespace( $path, $hook ) {
		add_filter(
			$hook,
			static function () {
				return " https://example.com/canonical/\n";
			}
		);
		$this->go_to( home_url( $path ) );

		$this->assertSame( array( 'https://example.com/canonical/' ), $this->get_rendered_canonical_urls() );
	}

	/**
	 * Data provider for test_canonical_url_filtered_with_whitespace.
	 *
	 * @return array[] Test data.
	 */
	public function data_canonical_url_filtered_with_whitespace() {
		return array(
			'archive'  => array( '/category/canonical-cat/page/2/', 'very_basic_seo_term-archive_canonical_url' ),
			'singular' => array( '/2025/06/15/paged-post/2/', 'get_canonical_url' ),
		);
	}

	/**
	 * Test the archive canonical URL is not rendered on singular pages.
	 *
	 * WordPress Core renders the canonical URL for singular pages.
	 */
	public function test_render_archive_canonical_url_not_rendered_on_singular() {
		$this->go_to( get_permalink( self::$ids['paged_post'] ) );

		$this->assertSame( '', get_echo( 'PWCC\VeryBasicSEO\Canonical\render_archive_canonical_url' ) );
	}

	/**
	 * Test only one canonical URL is rendered in the page head.
	 *
	 * @dataProvider data_single_canonical_url_rendered_in_head
	 *
	 * @param string $path Path to request.
	 */
	public function test_single_canonical_url_rendered_in_head( $path ) {
		$this->go_to( home_url( $path ) );

		$this->assertCount( 1, $this->get_rendered_canonical_urls() );
	}

	/**
	 * Data provider for test_single_canonical_url_rendered_in_head.
	 *
	 * @return array[] Test data.
	 */
	public function data_single_canonical_url_rendered_in_head() {
		return array(
			'archive'  => array( '/category/canonical-cat/page/2/' ),
			'singular' => array( '/2025/06/15/paged-post/2/' ),
		);
	}

	/**
	 * Test the canonical URL of a post other than the queried object is not modified.
	 */
	public function test_canonical_url_of_other_post_not_modified() {
		$this->go_to( home_url( '/2025/06/15/comment-post/comment-page-2/' ) );

		$this->assertSame( get_permalink( self::$ids['paged_post'] ), wp_get_canonical_url( self::$ids['paged_post'] ) );
	}

	/**
	 * Test in range requests do not redirect or send the X-Robots-Tag header.
	 *
	 * The X-Robots-Tag header is only sent with out of range redirects.
	 *
	 * @dataProvider data_in_range_request_not_noindexed
	 *
	 * @param string $path    Path to request, may contain fixture ID placeholders.
	 * @param array  $context Request context, see set_context().
	 */
	public function test_in_range_request_not_noindexed( $path, $context ) {
		$this->set_context( $context );

		$this->assertFalse( $this->get_template_redirect( $path ), 'The request should not redirect.' );
		$this->assertNull( $this->get_response_header( 'X-Robots-Tag' ), 'The X-Robots-Tag header should not be sent.' );
	}

	/**
	 * Data provider for test_in_range_request_not_noindexed.
	 *
	 * @return array[] Test data.
	 */
	public function data_in_range_request_not_noindexed() {
		$static = array( 'static' => true );
		$plain  = array( 'permalinks' => 'plain' );

		return array(
			// Posts and pages split by page breaks.
			'paged post'                                => array( '/2025/06/15/paged-post/', array() ),
			'paged post, page 2'                        => array( '/2025/06/15/paged-post/2/', array() ),
			'paged post, last page'                     => array( '/2025/06/15/paged-post/3/', array() ),
			'paged post, last page, query string'       => array( '/2025/06/15/paged-post/3/?param=value', array() ),
			'paged page, last page'                     => array( '/paged-page/3/', array() ),
			'paged post, last page, plain permalinks'   => array( '/?p={paged_post}&page=3', $plain ),

			// Static front page.
			'front page'                                => array( '/', $static ),
			'front page, page 2'                        => array( '/page/2/', $static ),
			'front page, last page'                     => array( '/page/3/', $static ),
			'front page, last page, plain permalinks'   => array( '/?page=3', $plain + $static ),

			// Comment pages: 10 comments, 5 per page.
			'comments'                                  => array( '/2025/06/15/comment-post/', array() ),
			'comments, comment page 1'                  => array( '/2025/06/15/comment-post/comment-page-1/', array() ),
			'comments, last comment page'               => array( '/2025/06/15/comment-post/comment-page-2/', array() ),
			'comments, last comment page, plain'        => array( '/?p={comment_post}&cpage=2', $plain ),
			'comments, last comment page, oldest first' => array( '/2025/06/15/comment-post/comment-page-2/', array( 'options' => array( 'default_comments_page' => 'oldest' ) ) ),

			// Archives.
			'home, page 2'                              => array( '/page/2/', array() ),
			'posts page, page 2'                        => array( '/blog/page/2/', $static ),
			'category, page 2'                          => array( '/category/canonical-cat/page/2/', array() ),
			'category, last page'                       => array( '/category/canonical-cat/page/3/', array() ),
			'post type archive, page 2'                 => array( '/vbs-archives/page/2/', array() ),
			'date archive, page 2'                      => array( '/2025/06/page/2/', array() ),
		);
	}
}
