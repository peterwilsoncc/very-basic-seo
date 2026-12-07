<?php
/**
 * Test rel="prev" and rel="next" navigation links.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

/**
 * Test rel="prev" and rel="next" navigation links.
 */
class Test_Rel_Navigation extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Create shared fixtures.
	 *
	 * With two posts per page, the fixtures paginate as follows:
	 *
	 * - Home, posts page, year, month and day archives: 7 posts, 4 pages.
	 * - Category, tag, post format and author archives: 5 posts, 3 pages.
	 * - Post type archive: 3 posts, 2 pages.
	 * - Paged post, paged page and static front page: 3 pages each.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		$date = '2025-06-15 12:00:00';

		self::$ids['author'] = $factory->user->create(
			array(
				'role'          => 'author',
				'user_login'    => 'rel-author',
				'user_nicename' => 'rel-author',
			)
		);

		self::$ids['category'] = $factory->category->create( array( 'slug' => 'rel-cat' ) );

		// Five archive posts: categorized, tagged, by the same author, aside format.
		for ( $i = 1; $i <= 5; $i++ ) {
			$post_id = $factory->post->create(
				array(
					'post_title'    => "Archive post {$i}",
					'post_date'     => $date,
					'post_author'   => self::$ids['author'],
					'post_category' => array( self::$ids['category'] ),
					'tags_input'    => array( 'rel-tag' ),
				)
			);
			set_post_format( $post_id, 'aside' );
		}

		// Three posts of a custom post type with an archive.
		$factory->post->create_many( 3, array( 'post_type' => 'vbs_rel_archive' ) );

		$three_pages = "Page one.\n<!--nextpage-->\nPage two.\n<!--nextpage-->\nPage three.";

		self::$ids['paged_post'] = $factory->post->create(
			array(
				'post_name'    => 'rel-paged-post',
				'post_date'    => $date,
				'post_content' => $three_pages,
			)
		);

		self::$ids['paged_page'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'rel-paged-page',
				'post_content' => $three_pages,
			)
		);

		self::$ids['static_front'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'rel-static-front',
				'post_content' => $three_pages,
			)
		);

		self::$ids['blog'] = $factory->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'rel-blog',
			)
		);

		self::$ids['single_post'] = $factory->post->create(
			array(
				'post_name' => 'rel-single-post',
				'post_date' => $date,
			)
		);
		$factory->comment->create_post_comments( self::$ids['single_post'], 10 );
	}

	/**
	 * Register post types used by the test class.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_rel_archive',
			array(
				'public'      => true,
				'has_archive' => 'vbs-rel-archives',
			)
		);
	}

	/**
	 * Get the rel="prev" and rel="next" links rendered in the head of the current request.
	 *
	 * Fires the `wp_head` action and parses the output.
	 *
	 * @return array {
	 *     The rendered links, decoded.
	 *
	 *     @type string[] $prev The rel="prev" URLs.
	 *     @type string[] $next The rel="next" URLs.
	 * }
	 */
	public function get_rendered_rel_navigation() {
		$links = $this->get_rendered_links();

		return array(
			'prev' => isset( $links['prev'] ) ? $links['prev'] : array(),
			'next' => isset( $links['next'] ) ? $links['next'] : array(),
		);
	}

	/**
	 * Assert the rel="prev" and rel="next" links of the current request.
	 *
	 * @param string|false $expected_prev Expected prev path, false for no link. May contain fixture ID placeholders.
	 * @param string|false $expected_next Expected next path, false for no link. May contain fixture ID placeholders.
	 */
	public function assert_rel_navigation( $expected_prev, $expected_next ) {
		$links = $this->get_rendered_rel_navigation();

		foreach ( array(
			'prev' => $expected_prev,
			'next' => $expected_next,
		) as $type => $expected ) {
			$this->assertLessThanOrEqual( 1, count( $links[ $type ] ), "There should be no more than one rel=\"{$type}\" link." );

			$expected = false === $expected ? false : home_url( $this->replace_id_placeholders( $expected ) );
			$actual   = $links[ $type ] ? $links[ $type ][0] : false;
			$this->assertSame( $expected, $actual, "Unexpected rel=\"{$type}\" link." );
		}
	}

	/**
	 * Test rel navigation while paged archives are hidden from search engines.
	 *
	 * A link is only rendered when it points at the first page, which is the
	 * only page of an archive offered to search engines.
	 *
	 * @dataProvider data_rel_navigation_noindexed_paged_archives
	 *
	 * @param string       $path          Path to request.
	 * @param string|false $expected_prev Expected prev path, false for no link.
	 * @param string|false $expected_next Expected next path, false for no link.
	 */
	public function test_rel_navigation_noindexed_paged_archives( $path, $expected_prev, $expected_next ) {
		$this->set_option( 'very_basic_seo', array( 'noindex_paged_archives' => true ) );
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$this->assert_rel_navigation( $expected_prev, $expected_next );
	}

	/**
	 * Data provider for test_rel_navigation_noindexed_paged_archives.
	 *
	 * @return array[] Test data.
	 */
	public function data_rel_navigation_noindexed_paged_archives() {
		return array(
			// The first page does not point at the pages that are hidden.
			'home'                      => array( '/', false, false ),
			'category'                  => array( '/category/rel-cat/', false, false ),
			'author'                    => array( '/author/rel-author/', false, false ),
			'post type archive'         => array( '/vbs-rel-archives/', false, false ),
			'month'                     => array( '/2025/06/', false, false ),

			// The second page keeps the link back to the first.
			'home, page 2'              => array( '/page/2/', '/', false ),
			'category, page 2'          => array( '/category/rel-cat/page/2/', '/category/rel-cat/', false ),
			'tag, page 2'               => array( '/tag/rel-tag/page/2/', '/tag/rel-tag/', false ),
			'post format, page 2'       => array( '/type/aside/page/2/', '/type/aside/', false ),
			'author, page 2'            => array( '/author/rel-author/page/2/', '/author/rel-author/', false ),
			'post type archive, page 2' => array( '/vbs-rel-archives/page/2/', '/vbs-rel-archives/', false ),
			'month, page 2'             => array( '/2025/06/page/2/', '/2025/06/', false ),

			// The pages after it point nowhere: both of their links are hidden.
			'home, page 3'              => array( '/page/3/', false, false ),
			'home, last page'           => array( '/page/4/', false, false ),
			'category, last page'       => array( '/category/rel-cat/page/3/', false, false ),
			'author, last page'         => array( '/author/rel-author/page/3/', false, false ),
			'month, page 3'             => array( '/2025/06/page/3/', false, false ),

			// The pages of a post are not an archive, and are left as they are.
			'paged post'                => array( '/2025/06/15/rel-paged-post/', false, '/2025/06/15/rel-paged-post/2/' ),
			'paged post, page 2'        => array( '/2025/06/15/rel-paged-post/2/', '/2025/06/15/rel-paged-post/', '/2025/06/15/rel-paged-post/3/' ),
			'paged post, last page'     => array( '/2025/06/15/rel-paged-post/3/', '/2025/06/15/rel-paged-post/2/', false ),
			'paged page, page 2'        => array( '/rel-paged-page/2/', '/rel-paged-page/', '/rel-paged-page/3/' ),
		);
	}

	/**
	 * Test the links removed for a hidden archive can be filtered back.
	 */
	public function test_noindexed_paged_archive_links_can_be_filtered_back() {
		$this->set_option( 'very_basic_seo', array( 'noindex_paged_archives' => true ) );

		add_filter(
			'very_basic_seo_rel_navigation_links',
			static function () {
				return array(
					'prev' => home_url( '/page/2/' ),
					'next' => home_url( '/page/4/' ),
				);
			}
		);

		$this->go_to( home_url( '/page/3/' ) );

		$this->assert_rel_navigation( '/page/2/', '/page/4/' );
	}

	/**
	 * Test rel navigation with the latest posts shown on the front page.
	 *
	 * @dataProvider data_rel_navigation
	 *
	 * @param string       $path          Path to request.
	 * @param string|false $expected_prev Expected prev path, false for no link.
	 * @param string|false $expected_next Expected next path, false for no link.
	 */
	public function test_rel_navigation( $path, $expected_prev, $expected_next ) {
		$this->go_to( home_url( $path ) );

		$this->assert_rel_navigation( $expected_prev, $expected_next );
	}

	/**
	 * Data provider for test_rel_navigation.
	 *
	 * @return array[] Test data.
	 */
	public function data_rel_navigation() {
		return array(
			// Home: 4 pages.
			'home'                     => array( '/', false, '/page/2/' ),
			'home, page 2'             => array( '/page/2/', '/', '/page/3/' ),
			'home, page 3'             => array( '/page/3/', '/page/2/', '/page/4/' ),
			'home, last page'          => array( '/page/4/', '/page/3/', false ),
			'home, query string'       => array( '/page/2/?utm_source=test', '/', '/page/3/' ),

			// Terms: 3 pages.
			'category'                 => array( '/category/rel-cat/', false, '/category/rel-cat/page/2/' ),
			'category, page 2'         => array( '/category/rel-cat/page/2/', '/category/rel-cat/', '/category/rel-cat/page/3/' ),
			'category, last page'      => array( '/category/rel-cat/page/3/', '/category/rel-cat/page/2/', false ),
			'tag'                      => array( '/tag/rel-tag/', false, '/tag/rel-tag/page/2/' ),
			'tag, page 2'              => array( '/tag/rel-tag/page/2/', '/tag/rel-tag/', '/tag/rel-tag/page/3/' ),
			'tag, last page'           => array( '/tag/rel-tag/page/3/', '/tag/rel-tag/page/2/', false ),
			'post format'              => array( '/type/aside/', false, '/type/aside/page/2/' ),
			'post format, page 2'      => array( '/type/aside/page/2/', '/type/aside/', '/type/aside/page/3/' ),
			'post format, last page'   => array( '/type/aside/page/3/', '/type/aside/page/2/', false ),

			// Author: 3 pages.
			'author'                   => array( '/author/rel-author/', false, '/author/rel-author/page/2/' ),
			'author, page 2'           => array( '/author/rel-author/page/2/', '/author/rel-author/', '/author/rel-author/page/3/' ),
			'author, last page'        => array( '/author/rel-author/page/3/', '/author/rel-author/page/2/', false ),

			// Post type archive: 2 pages.
			'post type archive'        => array( '/vbs-rel-archives/', false, '/vbs-rel-archives/page/2/' ),
			'post type archive, last'  => array( '/vbs-rel-archives/page/2/', '/vbs-rel-archives/', false ),

			// Dates: 4 pages.
			'year'                     => array( '/2025/', false, '/2025/page/2/' ),
			'year, page 2'             => array( '/2025/page/2/', '/2025/', '/2025/page/3/' ),
			'year, last page'          => array( '/2025/page/4/', '/2025/page/3/', false ),
			'month'                    => array( '/2025/06/', false, '/2025/06/page/2/' ),
			'month, page 2'            => array( '/2025/06/page/2/', '/2025/06/', '/2025/06/page/3/' ),
			'month, last page'         => array( '/2025/06/page/4/', '/2025/06/page/3/', false ),
			'day'                      => array( '/2025/06/15/', false, '/2025/06/15/page/2/' ),
			'day, page 2'              => array( '/2025/06/15/page/2/', '/2025/06/15/', '/2025/06/15/page/3/' ),
			'day, last page'           => array( '/2025/06/15/page/4/', '/2025/06/15/page/3/', false ),

			// No navigation.
			'search'                   => array( '/?s=archive', false, false ),
			'search, page 2'           => array( '/page/2/?s=archive', false, false ),
			'not found'                => array( '/does-not-exist/', false, false ),
			'single post'              => array( '/2025/06/15/rel-single-post/', false, false ),
			'comments, comment page 1' => array( '/2025/06/15/rel-single-post/comment-page-1/', false, false ),
			'comments, comment page 2' => array( '/2025/06/15/rel-single-post/comment-page-2/', false, false ),

			// Paged post and page: 3 pages.
			'paged post'               => array( '/2025/06/15/rel-paged-post/', false, '/2025/06/15/rel-paged-post/2/' ),
			'paged post, page 2'       => array( '/2025/06/15/rel-paged-post/2/', '/2025/06/15/rel-paged-post/', '/2025/06/15/rel-paged-post/3/' ),
			'paged post, last page'    => array( '/2025/06/15/rel-paged-post/3/', '/2025/06/15/rel-paged-post/2/', false ),
			'paged page'               => array( '/rel-paged-page/', false, '/rel-paged-page/2/' ),
			'paged page, page 2'       => array( '/rel-paged-page/2/', '/rel-paged-page/', '/rel-paged-page/3/' ),
			'paged page, last page'    => array( '/rel-paged-page/3/', '/rel-paged-page/2/', false ),
		);
	}

	/**
	 * Test rel navigation with a static front page and a posts page.
	 *
	 * @dataProvider data_rel_navigation_static_front_page
	 *
	 * @param string       $path          Path to request.
	 * @param string|false $expected_prev Expected prev path, false for no link.
	 * @param string|false $expected_next Expected next path, false for no link.
	 */
	public function test_rel_navigation_static_front_page( $path, $expected_prev, $expected_next ) {
		$this->set_static_front_page();
		$this->go_to( home_url( $path ) );

		$this->assert_rel_navigation( $expected_prev, $expected_next );
	}

	/**
	 * Data provider for test_rel_navigation_static_front_page.
	 *
	 * @return array[] Test data.
	 */
	public function data_rel_navigation_static_front_page() {
		return array(
			// Static front page: 3 pages.
			'front page'               => array( '/', false, '/page/2/' ),
			'front page, page 2'       => array( '/page/2/', '/', '/page/3/' ),
			'front page, last page'    => array( '/page/3/', '/page/2/', false ),

			// Posts page: 4 pages.
			'posts page'               => array( '/rel-blog/', false, '/rel-blog/page/2/' ),
			'posts page, page 2'       => array( '/rel-blog/page/2/', '/rel-blog/', '/rel-blog/page/3/' ),
			'posts page, last page'    => array( '/rel-blog/page/4/', '/rel-blog/page/3/', false ),
			'posts page, query string' => array( '/rel-blog/page/2/?utm_source=test', '/rel-blog/', '/rel-blog/page/3/' ),
		);
	}

	/**
	 * Test rel navigation with plain permalinks.
	 *
	 * @dataProvider data_rel_navigation_plain_permalinks
	 *
	 * @param string       $path          Path to request, may contain fixture ID placeholders.
	 * @param string|false $expected_prev Expected prev path, false for no link.
	 * @param string|false $expected_next Expected next path, false for no link.
	 */
	public function test_rel_navigation_plain_permalinks( $path, $expected_prev, $expected_next ) {
		$this->set_permalink_structure( '' );
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$this->assert_rel_navigation( $expected_prev, $expected_next );
	}

	/**
	 * Data provider for test_rel_navigation_plain_permalinks.
	 *
	 * @return array[] Test data.
	 */
	public function data_rel_navigation_plain_permalinks() {
		return array(
			'home'               => array( '/', false, '/?paged=2' ),
			'home, page 2'       => array( '/?paged=2', '/', '/?paged=3' ),
			'category, page 2'   => array( '/?cat={category}&paged=2', '/?cat={category}', '/?cat={category}&paged=3' ),
			'author, page 2'     => array( '/?author={author}&paged=2', '/?author={author}', '/?author={author}&paged=3' ),
			'month, page 2'      => array( '/?m=202506&paged=2', '/?m=202506', '/?m=202506&paged=3' ),
			'paged post'         => array( '/?p={paged_post}', false, '/?p={paged_post}&page=2' ),
			'paged post, page 2' => array( '/?p={paged_post}&page=2', '/?p={paged_post}', '/?p={paged_post}&page=3' ),
		);
	}

	/**
	 * Test rel navigation with a static front page, a posts page and plain permalinks.
	 *
	 * @dataProvider data_rel_navigation_static_front_page_plain_permalinks
	 *
	 * @param string       $path          Path to request, may contain fixture ID placeholders.
	 * @param string|false $expected_prev Expected prev path, false for no link.
	 * @param string|false $expected_next Expected next path, false for no link.
	 */
	public function test_rel_navigation_static_front_page_plain_permalinks( $path, $expected_prev, $expected_next ) {
		$this->set_permalink_structure( '' );
		$this->set_static_front_page();
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$this->assert_rel_navigation( $expected_prev, $expected_next );
	}

	/**
	 * Data provider for test_rel_navigation_static_front_page_plain_permalinks.
	 *
	 * @return array[] Test data.
	 */
	public function data_rel_navigation_static_front_page_plain_permalinks() {
		return array(
			'front page'         => array( '/', false, '/?page=2' ),
			'front page, page 2' => array( '/?page=2', '/', '/?page=3' ),
			'posts page'         => array( '/?page_id={blog}', false, '/?page_id={blog}&paged=2' ),
			'posts page, page 2' => array( '/?page_id={blog}&paged=2', '/?page_id={blog}', '/?page_id={blog}&paged=3' ),
		);
	}

	/**
	 * Test the rel navigation links filter is applied with the expected arguments.
	 *
	 * @dataProvider data_rel_navigation_links_filter
	 *
	 * @param string       $path          Path to request.
	 * @param string|false $expected_type Expected request type passed to the filter.
	 * @param string|false $expected_prev Expected prev path passed to the filter, false for no link.
	 * @param string|false $expected_next Expected next path passed to the filter, false for no link.
	 */
	public function test_rel_navigation_links_filter( $path, $expected_type, $expected_prev, $expected_next ) {
		$filter = new \MockAction();
		add_filter( 'very_basic_seo_rel_navigation_links', array( $filter, 'filter' ), 10, 3 );

		$this->go_to( home_url( $path ) );
		get_echo( 'wp_head' );

		$this->assertSame( 1, $filter->get_call_count(), 'The filter should be called once.' );

		$args     = $filter->get_args()[0];
		$expected = array(
			'prev' => false === $expected_prev ? false : home_url( $expected_prev ),
			'next' => false === $expected_next ? false : home_url( $expected_next ),
		);
		$this->assertSame( $expected, $args[0], 'The links should be passed to the filter.' );
		$this->assertSame( $expected_type, $args[1], 'The request type should be passed to the filter.' );
		$this->assertSame( get_queried_object(), $args[2], 'The queried object should be passed to the filter.' );
	}

	/**
	 * Data provider for test_rel_navigation_links_filter.
	 *
	 * @return array[] Test data.
	 */
	public function data_rel_navigation_links_filter() {
		return array(
			'home'              => array( '/page/2/', 'home', '/', '/page/3/' ),
			'category'          => array( '/category/rel-cat/page/2/', 'term', '/category/rel-cat/', '/category/rel-cat/page/3/' ),
			'author'            => array( '/author/rel-author/page/2/', 'author', '/author/rel-author/', '/author/rel-author/page/3/' ),
			'post type archive' => array( '/vbs-rel-archives/page/2/', 'post-type', '/vbs-rel-archives/', false ),
			'date'              => array( '/2025/06/page/2/', 'date', '/2025/06/', '/2025/06/page/3/' ),
			'paged post'        => array( '/2025/06/15/rel-paged-post/2/', 'singular', '/2025/06/15/rel-paged-post/', '/2025/06/15/rel-paged-post/3/' ),
			'single post'       => array( '/2025/06/15/rel-single-post/', 'singular', false, false ),
			'search'            => array( '/?s=archive', false, false, false ),
			'not found'         => array( '/does-not-exist/', false, false, false ),
		);
	}

	/**
	 * Test the rel navigation links filter can modify, remove and add links.
	 *
	 * @dataProvider data_rel_navigation_links_filter_modifies_links
	 *
	 * @param string       $path          Path to request.
	 * @param array        $filtered      Links returned by the filter.
	 * @param string|false $expected_prev Expected prev URL, false for no link.
	 * @param string|false $expected_next Expected next URL, false for no link.
	 */
	public function test_rel_navigation_links_filter_modifies_links( $path, $filtered, $expected_prev, $expected_next ) {
		add_filter(
			'very_basic_seo_rel_navigation_links',
			static function () use ( $filtered ) {
				return $filtered;
			}
		);

		$this->go_to( home_url( $path ) );
		$links = $this->get_rendered_rel_navigation();

		$this->assertSame( false === $expected_prev ? array() : array( $expected_prev ), $links['prev'], 'Unexpected rel="prev" link.' );
		$this->assertSame( false === $expected_next ? array() : array( $expected_next ), $links['next'], 'Unexpected rel="next" link.' );
	}

	/**
	 * Data provider for test_rel_navigation_links_filter_modifies_links.
	 *
	 * @return array[] Test data.
	 */
	public function data_rel_navigation_links_filter_modifies_links() {
		return array(
			'modify links'            => array(
				'/page/2/',
				array(
					'prev' => 'https://example.com/prev/',
					'next' => 'https://example.com/next/',
				),
				'https://example.com/prev/',
				'https://example.com/next/',
			),
			'add links'               => array(
				'/?s=archive',
				array(
					'prev' => 'https://example.com/prev/',
					'next' => 'https://example.com/next/',
				),
				'https://example.com/prev/',
				'https://example.com/next/',
			),
			'whitespace around links' => array(
				'/page/2/',
				array(
					'prev' => ' https://example.com/prev/ ',
					'next' => "\thttps://example.com/next/\n",
				),
				'https://example.com/prev/',
				'https://example.com/next/',
			),
			'missing keys'            => array(
				'/page/2/',
				array(),
				false,
				false,
			),
		);
	}

	/**
	 * Test a rel navigation link filtered to an empty value is not rendered.
	 *
	 * The other link is filtered to its original value and should be rendered.
	 *
	 * @dataProvider data_rel_navigation_link_filtered_to_empty_value
	 *
	 * @param string $empty_rel The link to filter to an empty value, prev or next.
	 * @param mixed  $value     The empty value.
	 */
	public function test_rel_navigation_link_filtered_to_empty_value( $empty_rel, $value ) {
		add_filter(
			'very_basic_seo_rel_navigation_links',
			static function ( $links ) use ( $empty_rel, $value ) {
				$links[ $empty_rel ] = $value;
				return $links;
			}
		);

		$this->go_to( home_url( '/page/2/' ) );
		$links = $this->get_rendered_rel_navigation();

		$other_rel = 'prev' === $empty_rel ? 'next' : 'prev';
		$expected  = array(
			'prev' => array( home_url( '/' ) ),
			'next' => array( home_url( '/page/3/' ) ),
		);

		$this->assertSame( array(), $links[ $empty_rel ], "The rel=\"{$empty_rel}\" link should not be rendered." );
		$this->assertSame( $expected[ $other_rel ], $links[ $other_rel ], "The rel=\"{$other_rel}\" link should be rendered." );
	}

	/**
	 * Data provider for test_rel_navigation_link_filtered_to_empty_value.
	 *
	 * @return array[] Test data.
	 */
	public function data_rel_navigation_link_filtered_to_empty_value() {
		$empty_values = array(
			'null'                => null,
			'false'               => false,
			'empty string'        => '',
			'space'               => ' ',
			'whitespace'          => " \t\n",
			'string zero'         => '0',
			'integer zero'        => 0,
			'empty array'         => array(),
			'true'                => true,
			'array of URLs'       => array( 'https://example.com/' ),
			'disallowed protocol' => 'javascript:alert(1)',
		);

		$data = array();
		foreach ( array( 'prev', 'next' ) as $rel ) {
			foreach ( $empty_values as $name => $value ) {
				$data[ "{$rel}, {$name}" ] = array( $rel, $value );
			}
		}

		return $data;
	}
}
