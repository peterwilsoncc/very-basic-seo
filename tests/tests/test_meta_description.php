<?php
/**
 * Test meta descriptions.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\MetaDescription;

/**
 * Test meta descriptions.
 *
 * The plugin renders a `<meta name="description">` tag in `wp_head` based on
 * data WordPress already stores:
 *
 * - Posts and pages: the excerpt, falling back to an excerpt generated from
 *   the content.
 * - Terms: the term description.
 * - Authors: the author's biographical info.
 * - Front page displaying the latest posts: the site tagline.
 *
 * Descriptions have HTML removed and whitespace collapsed. No tag is rendered
 * if the description is empty.
 */
class Test_Meta_Description extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Words in the content of the post without an excerpt.
	 *
	 * @var int
	 */
	const LONG_CONTENT_WORDS = 70;

	/**
	 * Words in the manual excerpt of the post with a long excerpt.
	 *
	 * Exceeds Core's default excerpt length of 55 words.
	 *
	 * @var int
	 */
	const LONG_EXCERPT_WORDS = 80;

	/**
	 * Get the manual excerpt of the post with a long excerpt.
	 *
	 * @return string The excerpt.
	 */
	public static function get_long_excerpt() {
		$words = array();
		for ( $i = 1; $i <= self::LONG_EXCERPT_WORDS; $i++ ) {
			$words[] = "excerpt{$i}";
		}

		return implode( ' ', $words ) . '.';
	}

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
				'user_login'    => 'md-author',
				'user_nicename' => 'md-author',
				'description'   => 'The <em>author</em> biography.',
			)
		);

		self::$ids['author_no_bio'] = $factory->user->create(
			array(
				'role'          => 'author',
				'user_login'    => 'md-author-no-bio',
				'user_nicename' => 'md-author-no-bio',
			)
		);

		self::$ids['category'] = $factory->category->create(
			array(
				'slug'        => 'md-category',
				'description' => 'The category description.',
			)
		);

		// The factory generates a description by default.
		self::$ids['category_no_description'] = $factory->category->create(
			array(
				'slug'        => 'md-category-no-description',
				'description' => '',
			)
		);

		self::$ids['tag'] = $factory->tag->create(
			array(
				'slug'        => 'md-tag',
				'description' => "<p>The <strong>tag</strong> description.</p>\n\n<p>Second   paragraph.</p>",
			)
		);

		self::$ids['excerpt_post'] = $factory->post->create(
			array(
				'post_name'     => 'md-excerpt-post',
				'post_date'     => $date,
				'post_author'   => self::$ids['author'],
				'post_category' => array( self::$ids['category'] ),
				'tags_input'    => array( 'md-tag' ),
				'post_excerpt'  => 'The manual excerpt.',
				'post_content'  => 'The post content, not used for the description.',
			)
		);

		self::$ids['html_excerpt_post'] = $factory->post->create(
			array(
				'post_name'     => 'md-html-excerpt-post',
				'post_date'     => $date,
				'post_author'   => self::$ids['author'],
				'post_category' => array( self::$ids['category'] ),
				'post_excerpt'  => "<strong>Bold</strong> excerpt with \"quotes\" &amp; <a href=\"https://example.com/\">a link</a>.\n\n  Second   line.",
			)
		);

		$words = array();
		for ( $i = 1; $i <= self::LONG_CONTENT_WORDS; $i++ ) {
			$words[] = "word{$i}";
		}

		self::$ids['content_post'] = $factory->post->create(
			array(
				'post_name'     => 'md-content-post',
				'post_date'     => $date,
				'post_author'   => self::$ids['author'],
				'post_category' => array( self::$ids['category'] ),
				'post_excerpt'  => '',
				'post_content'  => '<!-- wp:paragraph --><p><strong>' . implode( ' ', $words ) . '</strong></p><!-- /wp:paragraph -->',
			)
		);

		self::$ids['long_excerpt_post'] = $factory->post->create(
			array(
				'post_name'    => 'md-long-excerpt-post',
				'post_date'    => $date,
				'post_excerpt' => self::get_long_excerpt(),
				'post_content' => 'The post content, not used for the description.',
			)
		);

		self::$ids['short_content_post'] = $factory->post->create(
			array(
				'post_name'    => 'md-short-content-post',
				'post_date'    => $date,
				'post_excerpt' => '',
				'post_content' => '<p>Short   content &amp; more.</p>',
			)
		);

		self::$ids['empty_post'] = $factory->post->create(
			array(
				'post_name'    => 'md-empty-post',
				'post_date'    => $date,
				'post_excerpt' => '',
				'post_content' => '',
			)
		);

		self::$ids['protected_post'] = $factory->post->create(
			array(
				'post_name'     => 'md-protected-post',
				'post_date'     => $date,
				'post_password' => 'secret',
				'post_excerpt'  => 'The protected excerpt.',
				'post_content'  => 'The protected content.',
			)
		);

		self::$ids['page'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'md-page',
				'post_excerpt' => 'The page excerpt.',
				'post_content' => 'The page content.',
			)
		);

		self::$ids['static_front'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'md-static-front',
				'post_excerpt' => 'The front page excerpt.',
				'post_content' => 'The front page content.',
			)
		);

		self::$ids['blog'] = $factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'md-blog',
				'post_excerpt' => 'The posts page excerpt.',
			)
		);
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
	 * Test the meta description with the latest posts shown on the front page.
	 *
	 * @dataProvider data_meta_description
	 *
	 * @param string       $path     Path to request, may contain fixture ID placeholders.
	 * @param string|false $expected Expected meta description, false for none.
	 * @param array        $context  Request context, see set_context().
	 */
	public function test_meta_description( $path, $expected, $context ) {
		$this->set_option( 'blogdescription', 'The site tagline.' );
		$this->set_context( $context );
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$this->assertSame( $expected, $this->get_current_meta_description() );
	}

	/**
	 * Data provider for test_meta_description.
	 *
	 * @return array[] Test data.
	 */
	public function data_meta_description() {
		$plain = array( 'permalinks' => 'plain' );

		return array(
			// Posts and pages.
			'post with excerpt'               => array( '/2025/06/15/md-excerpt-post/', 'The manual excerpt.', array() ),
			'post with excerpt, plain'        => array( '/?p={excerpt_post}', 'The manual excerpt.', $plain ),
			'post with HTML excerpt'          => array( '/2025/06/15/md-html-excerpt-post/', 'Bold excerpt with "quotes" & a link. Second line.', array() ),
			'post without excerpt, short'     => array( '/2025/06/15/md-short-content-post/', 'Short content & more.', array() ),
			'post without excerpt or content' => array( '/2025/06/15/md-empty-post/', false, array() ),
			'password protected post'         => array( '/2025/06/15/md-protected-post/', false, array() ),
			'page with excerpt'               => array( '/md-page/', 'The page excerpt.', array() ),

			// Terms.
			'category'                        => array( '/category/md-category/', 'The category description.', array() ),
			'category, page 2'                => array( '/category/md-category/page/2/', 'The category description.', array() ),
			'category, plain'                 => array( '/?cat={category}', 'The category description.', $plain ),
			'category without description'    => array( '/category/md-category-no-description/', false, array() ),
			'tag with HTML description'       => array( '/tag/md-tag/', 'The tag description. Second paragraph.', array() ),

			// Authors.
			'author'                          => array( '/author/md-author/', 'The author biography.', array() ),
			'author, page 2'                  => array( '/author/md-author/page/2/', 'The author biography.', array() ),
			'author without biography'        => array( '/author/md-author-no-bio/', false, array() ),

			// Front page displaying the latest posts.
			'home'                            => array( '/', 'The site tagline.', array() ),
			'home, page 2'                    => array( '/page/2/', 'The site tagline.', array() ),

			// Requests without a description.
			'search'                          => array( '/?s=excerpt', false, array() ),
			'not found'                       => array( '/does-not-exist/', false, array() ),
			'date archive'                    => array( '/2025/06/', false, array() ),
		);
	}

	/**
	 * Test the meta description with a static front page and a posts page.
	 *
	 * @dataProvider data_meta_description_static_front_page
	 *
	 * @param string $path     Path to request.
	 * @param string $expected Expected meta description.
	 */
	public function test_meta_description_static_front_page( $path, $expected ) {
		$this->set_option( 'blogdescription', 'The site tagline.' );
		$this->set_static_front_page();
		$this->go_to( home_url( $path ) );

		$this->assertSame( $expected, $this->get_current_meta_description() );
	}

	/**
	 * Data provider for test_meta_description_static_front_page.
	 *
	 * @return array[] Test data.
	 */
	public function data_meta_description_static_front_page() {
		return array(
			'front page'         => array( '/', 'The front page excerpt.' ),
			'posts page'         => array( '/md-blog/', 'The posts page excerpt.' ),
			'posts page, page 2' => array( '/md-blog/page/2/', 'The posts page excerpt.' ),
		);
	}

	/**
	 * Test the meta description is generated from the content when there is no excerpt.
	 *
	 * The generated excerpt has the same number of words as Core's excerpts,
	 * without Core's "more" text.
	 */
	public function test_meta_description_generated_from_content() {
		$this->go_to( get_permalink( self::$ids['content_post'] ) );

		$words = array();
		for ( $i = 1; $i <= 55; $i++ ) {
			$words[] = "word{$i}";
		}

		$description = $this->get_current_meta_description();

		$this->assertSame( implode( ' ', $words ), $description, 'The description should be the first 55 words of the content.' );
		$this->assertStringNotContainsString( '…', $description, 'The description should not include the "more" text.' );
		$this->assertStringNotContainsString( '[', $description, 'The description should not include the "more" text.' );
	}

	/**
	 * Test a long manual excerpt is used in full.
	 *
	 * Manual excerpts are not trimmed to Core's excerpt length of 55 words, nor
	 * to the length search engines display. Search engines truncate long
	 * descriptions themselves.
	 */
	public function test_meta_description_long_manual_excerpt() {
		$this->go_to( get_permalink( self::$ids['long_excerpt_post'] ) );

		$description = $this->get_current_meta_description();

		$this->assertSame( self::get_long_excerpt(), $description, 'The full manual excerpt should be used.' );
		$this->assertCount( self::LONG_EXCERPT_WORDS, explode( ' ', $description ), 'The description should not be trimmed to the excerpt length.' );
	}

	/**
	 * Test the meta description is not rendered when the site tagline is empty.
	 */
	public function test_meta_description_empty_tagline() {
		$this->set_option( 'blogdescription', '' );
		$this->go_to( home_url( '/' ) );

		$this->assertFalse( $this->get_current_meta_description() );
	}

	/**
	 * Test the meta description is escaped.
	 *
	 * The HTML API decodes attribute values, so the raw output is checked to
	 * ensure special characters are encoded.
	 */
	public function test_meta_description_escaped() {
		$this->go_to( get_permalink( self::$ids['html_excerpt_post'] ) );

		$head = get_echo( 'wp_head' );

		$this->assertStringContainsString( '&quot;quotes&quot;', $head, 'Quotes should be encoded.' );
		$this->assertStringNotContainsString( '"quotes"', $head, 'Quotes should not be output unencoded.' );
		$this->assertStringNotContainsString( '<strong>', $head, 'HTML should be removed.' );
	}

	/**
	 * Test only one meta description is rendered in the head.
	 *
	 * @dataProvider data_single_meta_description_rendered_in_head
	 *
	 * @param string $path Path to request.
	 */
	public function test_single_meta_description_rendered_in_head( $path ) {
		$this->set_option( 'blogdescription', 'The site tagline.' );
		$this->go_to( home_url( $path ) );

		$this->assertCount( 1, $this->get_rendered_meta_descriptions() );
	}

	/**
	 * Data provider for test_single_meta_description_rendered_in_head.
	 *
	 * @return array[] Test data.
	 */
	public function data_single_meta_description_rendered_in_head() {
		return array(
			'post'     => array( '/2025/06/15/md-excerpt-post/' ),
			'category' => array( '/category/md-category/' ),
			'home'     => array( '/' ),
		);
	}

	/**
	 * Test the meta description filter is applied with the expected arguments.
	 *
	 * @dataProvider data_meta_description_filter
	 *
	 * @param string       $path                 Path to request.
	 * @param string       $expected_description Expected description passed to the filter.
	 * @param string|false $expected_type        Expected request type passed to the filter.
	 * @param array        $context              Request context, see set_context().
	 */
	public function test_meta_description_filter( $path, $expected_description, $expected_type, $context ) {
		$this->set_option( 'blogdescription', 'The site tagline.' );
		$this->set_context( $context );

		$filter = new \MockAction();
		add_filter( 'very_basic_seo_meta_description', array( $filter, 'filter' ), 10, 3 );

		$this->go_to( home_url( $path ) );
		get_echo( 'wp_head' );

		$this->assertSame( 1, $filter->get_call_count(), 'The filter should be called once.' );

		$args = $filter->get_args()[0];
		$this->assertSame( $expected_description, $args[0], 'The description should be passed to the filter.' );
		$this->assertSame( $expected_type, $args[1], 'The request type should be passed to the filter.' );
		$this->assertSame( get_queried_object(), $args[2], 'The queried object should be passed to the filter.' );
	}

	/**
	 * Data provider for test_meta_description_filter.
	 *
	 * @return array[] Test data.
	 */
	public function data_meta_description_filter() {
		$static = array( 'static' => true );

		return array(
			'post'                     => array( '/2025/06/15/md-excerpt-post/', 'The manual excerpt.', 'singular', array() ),
			'post without excerpt'     => array( '/2025/06/15/md-short-content-post/', 'Short content & more.', 'singular', array() ),
			'protected post'           => array( '/2025/06/15/md-protected-post/', '', 'singular', array() ),
			'page'                     => array( '/md-page/', 'The page excerpt.', 'singular', array() ),
			'static front page'        => array( '/', 'The front page excerpt.', 'singular', $static ),
			'posts page'               => array( '/md-blog/', 'The posts page excerpt.', 'home', $static ),
			'home'                     => array( '/', 'The site tagline.', 'home', array() ),
			'category'                 => array( '/category/md-category/', 'The category description.', 'term', array() ),
			'category, no description' => array( '/category/md-category-no-description/', '', 'term', array() ),
			'tag'                      => array( '/tag/md-tag/', 'The tag description. Second paragraph.', 'term', array() ),
			'author'                   => array( '/author/md-author/', 'The author biography.', 'author', array() ),
			'search'                   => array( '/?s=excerpt', '', false, array() ),
			'not found'                => array( '/does-not-exist/', '', false, array() ),
			'date archive'             => array( '/2025/06/', '', 'date', array() ),
		);
	}

	/**
	 * Test the meta description filter can modify, add and clean descriptions.
	 *
	 * Filtered descriptions have HTML removed and whitespace collapsed.
	 *
	 * @dataProvider data_meta_description_filter_modifies_description
	 *
	 * @param string $path     Path to request.
	 * @param string $filtered Description returned by the filter.
	 * @param string $expected Expected meta description.
	 */
	public function test_meta_description_filter_modifies_description( $path, $filtered, $expected ) {
		add_filter(
			'very_basic_seo_meta_description',
			static function () use ( $filtered ) {
				return $filtered;
			}
		);

		$this->go_to( home_url( $path ) );

		$this->assertSame( $expected, $this->get_current_meta_description() );
	}

	/**
	 * Data provider for test_meta_description_filter_modifies_description.
	 *
	 * @return array[] Test data.
	 */
	public function data_meta_description_filter_modifies_description() {
		return array(
			'modify post description'     => array( '/2025/06/15/md-excerpt-post/', 'A filtered description.', 'A filtered description.' ),
			'add to post without content' => array( '/2025/06/15/md-empty-post/', 'A filtered description.', 'A filtered description.' ),
			'add to search'               => array( '/?s=excerpt', 'A filtered search description.', 'A filtered search description.' ),
			'add to date archive'         => array( '/2025/06/', 'A filtered date description.', 'A filtered date description.' ),
			'HTML and whitespace cleaned' => array( '/category/md-category/', "<p>Filtered  <em>HTML</em>\n description.</p>", 'Filtered HTML description.' ),
			'special characters'          => array( '/category/md-category/', 'Filtered "quotes" & ampersands.', 'Filtered "quotes" & ampersands.' ),
		);
	}

	/**
	 * Test the meta description is not rendered when filtered to an empty value.
	 *
	 * @dataProvider data_meta_description_filtered_to_empty_value
	 *
	 * @param mixed $value The empty value.
	 */
	public function test_meta_description_filtered_to_empty_value( $value ) {
		add_filter(
			'very_basic_seo_meta_description',
			static function () use ( $value ) {
				return $value;
			}
		);

		$this->go_to( home_url( '/2025/06/15/md-excerpt-post/' ) );

		$this->assertSame( array(), $this->get_rendered_meta_descriptions() );
	}

	/**
	 * Data provider for test_meta_description_filtered_to_empty_value.
	 *
	 * @return array[] Test data.
	 */
	public function data_meta_description_filtered_to_empty_value() {
		return array(
			'null'         => array( null ),
			'false'        => array( false ),
			'empty string' => array( '' ),
			'space'        => array( ' ' ),
			'whitespace'   => array( " \t\n" ),
			'HTML only'    => array( '<p></p>' ),
			'true'         => array( true ),
			'empty array'  => array( array() ),
			'array'        => array( array( 'A description.' ) ),
			'integer'      => array( 1 ),
		);
	}
	/**
	 * Test the home page description setting is used on the front page.
	 *
	 * The setting takes priority on the front page, whether it displays the
	 * latest posts or a static page. When empty, the front page falls back to
	 * the site tagline or the static page's excerpt.
	 *
	 * @dataProvider data_home_page_description_setting
	 *
	 * @param string       $path     Path to request.
	 * @param string       $setting  Home page description setting.
	 * @param string|false $expected Expected meta description, false for none.
	 * @param array        $context  Request context, see set_context().
	 */
	public function test_home_page_description_setting( $path, $setting, $expected, $context ) {
		$this->set_option( 'blogdescription', 'The site tagline.' );
		$this->set_option( 'very_basic_seo', array( 'home_description' => $setting ) );
		$this->set_context( $context );
		$this->go_to( home_url( $path ) );

		$this->assertSame( $expected, $this->get_current_meta_description() );
	}

	/**
	 * Data provider for test_home_page_description_setting.
	 *
	 * @return array[] Test data.
	 */
	public function data_home_page_description_setting() {
		$static = array( 'static' => true );

		return array(
			// Front page displaying the latest posts.
			'latest posts'                     => array( '/', 'The home description.', 'The home description.', array() ),
			'latest posts, page 2'             => array( '/page/2/', 'The home description.', 'The home description.', array() ),
			'latest posts, plain permalinks'   => array( '/', 'The home description.', 'The home description.', array( 'permalinks' => 'plain' ) ),
			'latest posts, empty setting'      => array( '/', '', 'The site tagline.', array() ),
			'latest posts, whitespace setting' => array( '/', " \n ", 'The site tagline.', array() ),
			'latest posts, setting cleaned'    => array( '/', "<p>The  home\n description.</p>", 'The home description.', array() ),

			// Front page displaying a static page.
			'static front page'                => array( '/', 'The home description.', 'The home description.', $static ),
			'static front page, page 2'        => array( '/page/2/', 'The home description.', 'The home description.', $static ),
			'static front page, empty setting' => array( '/', '', 'The front page excerpt.', $static ),

			// Not the front page.
			'posts page'                       => array( '/md-blog/', 'The home description.', 'The posts page excerpt.', $static ),
			'post'                             => array( '/2025/06/15/md-excerpt-post/', 'The home description.', 'The manual excerpt.', array() ),
			'category'                         => array( '/category/md-category/', 'The home description.', 'The category description.', array() ),
		);
	}

	/**
	 * Test the meta description filter receives the home page description setting.
	 *
	 * @dataProvider data_home_page_description_setting_filtered
	 *
	 * @param array  $context       Request context, see set_context().
	 * @param string $expected_type Expected request type passed to the filter.
	 */
	public function test_home_page_description_setting_filtered( $context, $expected_type ) {
		$this->set_option( 'very_basic_seo', array( 'home_description' => 'The home description.' ) );
		$this->set_context( $context );

		$filter = new \MockAction();
		add_filter( 'very_basic_seo_meta_description', array( $filter, 'filter' ), 10, 3 );

		$this->go_to( home_url( '/' ) );
		get_echo( 'wp_head' );

		$args = $filter->get_args()[0];
		$this->assertSame( 'The home description.', $args[0], 'The setting should be passed to the filter.' );
		$this->assertSame( $expected_type, $args[1], 'The request type should be passed to the filter.' );
	}

	/**
	 * Data provider for test_home_page_description_setting_filtered.
	 *
	 * @return array[] Test data.
	 */
	public function data_home_page_description_setting_filtered() {
		return array(
			'latest posts'      => array( array(), 'home' ),
			'static front page' => array( array( 'static' => true ), 'singular' ),
		);
	}

	/**
	 * Test a post type's description setting is used when a post has no excerpt.
	 */
	public function test_post_type_description_template() {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'A templated post',
				'post_excerpt' => '',
				'post_content' => 'Content that would otherwise be the description.',
			)
		);
		update_option(
			'very_basic_seo',
			array( 'post_type_descriptions' => array( 'post' => 'Read %%title%% on %%sitename%%.' ) )
		);

		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame(
			'Read A templated post on ' . get_option( 'blogname' ) . '.',
			$this->get_current_meta_description()
		);
	}

	/**
	 * Test a post's own excerpt wins over its post type's description setting.
	 */
	public function test_post_excerpt_wins_over_template() {
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => 'The post\'s own excerpt.',
			)
		);
		update_option(
			'very_basic_seo',
			array( 'post_type_descriptions' => array( 'post' => 'A templated description.' ) )
		);

		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( 'The post\'s own excerpt.', $this->get_current_meta_description() );
	}

	/**
	 * Test the generated excerpt is used when a post type has no template.
	 */
	public function test_generated_excerpt_without_template() {
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => '',
				'post_content' => 'Content that becomes the description.',
			)
		);

		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( 'Content that becomes the description.', $this->get_current_meta_description() );
	}

	/**
	 * Test a taxonomy's description setting is used when a term has none.
	 */
	public function test_taxonomy_description_template() {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy'    => 'category',
				'name'        => 'A category',
				'description' => '',
			)
		);
		update_option(
			'very_basic_seo',
			array( 'taxonomy_descriptions' => array( 'category' => 'Posts in %%term_title%%.' ) )
		);

		$this->go_to( get_term_link( $term_id, 'category' ) );

		$this->assertSame( 'Posts in A category.', $this->get_current_meta_description() );
	}

	/**
	 * Test a term's own description wins over its taxonomy's setting.
	 */
	public function test_term_description_wins_over_template() {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy'    => 'category',
				'description' => 'The term\'s own description.',
			)
		);
		update_option(
			'very_basic_seo',
			array( 'taxonomy_descriptions' => array( 'category' => 'A templated description.' ) )
		);

		$this->go_to( get_term_link( $term_id, 'category' ) );

		$this->assertSame( 'The term\'s own description.', $this->get_current_meta_description() );
	}

	/**
	 * Test the author archives setting is used when an author has no biography.
	 */
	public function test_author_description_template() {
		$user_id = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Ada Lovelace',
				'description'  => '',
			)
		);
		self::factory()->post->create( array( 'post_author' => $user_id ) );
		update_option(
			'very_basic_seo',
			array( 'archive_descriptions' => array( 'author' => 'Posts by %%author%%.' ) )
		);

		$this->go_to( get_author_posts_url( $user_id ) );

		$this->assertSame( 'Posts by Ada Lovelace.', $this->get_current_meta_description() );
	}

	/**
	 * Test the date archives setting is used on a date archive.
	 */
	public function test_date_archive_description_template() {
		self::factory()->post->create( array( 'post_date' => '2026-03-04 10:00:00' ) );
		update_option(
			'very_basic_seo',
			array( 'archive_descriptions' => array( 'date' => 'Posts from %%date%%.' ) )
		);
		$this->set_option( 'date_format', 'j F Y' );

		$this->go_to( '/2026/03/04/' );

		$this->assertSame( 'Posts from 4 March 2026.', $this->get_current_meta_description() );
	}

	/**
	 * Test a date archive has no description without the setting.
	 */
	public function test_date_archive_without_template() {
		self::factory()->post->create( array( 'post_date' => '2026-03-04 10:00:00' ) );

		$this->go_to( '/2026/03/04/' );

		$this->assertFalse( $this->get_current_meta_description(), 'There should be no description.' );
	}

	/**
	 * Test the post format archives setting is used on a post format archive.
	 */
	public function test_post_format_archive_description_template() {
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'aside' );
		update_option(
			'very_basic_seo',
			array( 'archive_descriptions' => array( 'post_format' => 'Asides on %%sitename%%.' ) )
		);

		$this->go_to( get_post_format_link( 'aside' ) );

		$this->assertSame(
			'Asides on ' . get_option( 'blogname' ) . '.',
			$this->get_current_meta_description()
		);
	}

	/**
	 * Test the home page description setting replaces its placeholders.
	 */
	public function test_home_description_placeholders() {
		update_option(
			'very_basic_seo',
			array( 'home_description' => 'Welcome to %%sitename%%.' )
		);

		$this->go_to( '/' );

		$this->assertSame(
			'Welcome to ' . get_option( 'blogname' ) . '.',
			$this->get_current_meta_description()
		);
	}

	/**
	 * Test the date request type is passed to the filter.
	 */
	public function test_date_request_type_filtered() {
		self::factory()->post->create( array( 'post_date' => '2026-03-04 10:00:00' ) );
		$types = array();

		add_filter(
			'very_basic_seo_meta_description',
			function ( $description, $type ) use ( &$types ) {
				$types[] = $type;

				return $description;
			},
			10,
			2
		);

		$this->go_to( '/2026/03/04/' );
		get_echo( 'wp_head' );

		$this->assertSame( array( 'date' ), $types );
	}

	/**
	 * Test excerpt support is added to pages on init.
	 */
	public function test_page_excerpt_support_added_on_init() {
		$this->assertSame( 10, has_action( 'init', 'PWCC\VeryBasicSEO\MetaDescription\add_page_excerpt_support' ) );
	}

	/**
	 * Test pages support excerpts.
	 */
	public function test_pages_support_excerpts() {
		$this->assertTrue( post_type_supports( 'page', 'excerpt' ), 'Pages should support excerpts.' );
	}

	/**
	 * Test the support is added to pages alone.
	 */
	public function test_page_excerpt_support_added_to_pages_alone() {
		register_post_type( 'vbs_no_excerpt', array( 'public' => true ) );

		MetaDescription\add_page_excerpt_support();

		$this->assertFalse( post_type_supports( 'vbs_no_excerpt', 'excerpt' ), 'Other post types should be left alone.' );
	}

	/**
	 * Test a page's excerpt is its description.
	 */
	public function test_page_excerpt_is_the_description() {
		$post_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_excerpt' => 'The page\'s own excerpt.',
				'post_content' => 'Content that would otherwise be the description.',
			)
		);

		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( 'The page\'s own excerpt.', $this->get_current_meta_description() );
	}
}
