<?php
/**
 * Test HTML titles.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Titles;

/**
 * Test HTML titles.
 *
 * The plugin renders the document title from the title templates of its
 * settings, by short circuiting Core's `wp_get_document_title()` on the
 * `pre_get_document_title` filter:
 *
 * - Posts and pages: the post's own title template, falling back to the post
 *   type's title setting.
 * - Terms: the taxonomy's title setting.
 * - Authors, dates and post formats: the archive's title setting.
 * - The front page: the home page title setting, whether the front page
 *   displays the latest posts or a static page.
 * - The posts page: the page's template, as any other post of its type.
 *
 * Search results and 404s have no template: Core builds their title as it does
 * without the plugin.
 *
 * The templates' placeholders are replaced with the data of the request being
 * rendered. A separator the `%%sep%%` placeholder leaves beside an empty
 * placeholder is removed, whether it is at an end of the title or between two
 * others. A separator that is part of a value, eg a post titled "For the love
 * of -", is the value's own and is kept. HTML is removed last, after the
 * placeholders are replaced, so a value carrying markup can not put tags in
 * the title.
 */
class Test_Titles extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Meta key storing a post's title template.
	 *
	 * Written out rather than read from `Titles\META_KEY`: the tests store the
	 * meta the plugin reads, so the key is part of what they check.
	 *
	 * @var string
	 */
	const TITLE_META_KEY = '_very_basic_seo_title';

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
				'user_login'    => 'tt-author',
				'user_nicename' => 'tt-author',
				'display_name'  => 'A T Author',
			)
		);

		self::$ids['category'] = $factory->category->create(
			array(
				'name' => 'A Category',
				'slug' => 'tt-category',
			)
		);

		self::$ids['post'] = $factory->post->create(
			array(
				'post_title'    => 'A post title',
				'post_name'     => 'tt-post',
				'post_date'     => $date,
				'post_author'   => self::$ids['author'],
				'post_category' => array( self::$ids['category'] ),
			)
		);

		self::$ids['paged_post'] = $factory->post->create(
			array(
				'post_title'   => 'A paged post',
				'post_name'    => 'tt-paged-post',
				'post_date'    => $date,
				'post_content' => "First page.\n<!--nextpage-->\nSecond page.",
			)
		);

		self::$ids['html_post'] = $factory->post->create(
			array(
				'post_title' => 'A <em>bold</em> &amp; brash title',
				'post_name'  => 'tt-html-post',
				'post_date'  => $date,
			)
		);

		self::$ids['own_title_post'] = $factory->post->create(
			array(
				'post_title' => 'A post with its own title',
				'post_name'  => 'tt-own-title-post',
				'post_date'  => $date,
			)
		);

		/*
		 * Enough posts for the category and author archives to have a second
		 * page, as the test case sets two posts per page.
		 */
		$factory->post->create_many(
			3,
			array(
				'post_date'     => $date,
				'post_author'   => self::$ids['author'],
				'post_category' => array( self::$ids['category'] ),
			)
		);

		self::$ids['separator_post'] = $factory->post->create(
			array(
				'post_title' => 'For the love of |',
				'post_name'  => 'tt-separator-post',
				'post_date'  => $date,
			)
		);

		self::$ids['aside_post'] = $factory->post->create(
			array(
				'post_title' => 'An aside',
				'post_name'  => 'tt-aside-post',
				'post_date'  => $date,
			)
		);
		set_post_format( self::$ids['aside_post'], 'aside' );

		self::$ids['page'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'A page',
				'post_name'  => 'tt-page',
			)
		);

		self::$ids['static_front'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'A front page',
				'post_name'  => 'tt-static-front',
			)
		);

		self::$ids['blog'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'A posts page',
				'post_name'  => 'tt-blog',
			)
		);
	}

	/**
	 * Register post types used by the test class.
	 *
	 * The title meta is registered on init, and the test suite unregisters
	 * every meta key as each test sets up.
	 */
	public function register_post_types() {
		Titles\register_title_meta();
	}

	/**
	 * Set up each test.
	 *
	 * The date format is set so the dates of a date archive's title do not
	 * depend on the test suite's option.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_option( 'date_format', 'F j, Y' );
		$this->set_option( 'blogdescription', 'The site tagline.' );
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
	 * Replace the `{sitename}` token of an expected title.
	 *
	 * The site's title is the test suite's, rather than a fixture of the
	 * tests, so it is written as a token in the expected values.
	 *
	 * @param string $title The expected title.
	 * @return string The expected title, with the site's title in place.
	 */
	public function replace_sitename( $title ) {
		return str_replace( '{sitename}', (string) get_bloginfo( 'name' ), $title );
	}

	/**
	 * Get an expected title, with the tokens of the test suite replaced.
	 *
	 * `{sitename}` is the site's title. `{core}` is the title Core gives the
	 * request, which is what a request the plugin has no title for is left
	 * with.
	 *
	 * @param string $expected The expected title.
	 * @return string The expected title, with its tokens in place.
	 */
	public function expected_title( $expected ) {
		if ( '{core}' === $expected ) {
			return $this->get_core_document_title();
		}

		return $this->replace_sitename( $expected );
	}

	/**
	 * Get the document title of the current request.
	 *
	 * @return string The document title.
	 */
	public function get_current_document_title() {
		return wp_get_document_title();
	}

	/**
	 * Get the document title Core renders for the current request.
	 *
	 * The plugin's filter is removed for the call, so the title is the one the
	 * request has without the plugin.
	 *
	 * @return string The document title.
	 */
	public function get_core_document_title() {
		$callback = 'PWCC\VeryBasicSEO\Titles\filter_document_title';

		remove_filter( 'pre_get_document_title', $callback );
		$title = wp_get_document_title();
		add_filter( 'pre_get_document_title', $callback );

		return $title;
	}

	/**
	 * Test the document title of a request using the default templates.
	 *
	 * @dataProvider data_document_title
	 *
	 * @param string $path     Path to request, may contain fixture ID placeholders.
	 * @param string $expected Expected document title, `{sitename}` for the site's title.
	 * @param array  $context  Request context, see set_context().
	 */
	public function test_document_title( $path, $expected, $context ) {
		$this->set_context( $context );
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$this->assertSame( $this->replace_sitename( $expected ), $this->get_current_document_title() );
	}

	/**
	 * Data provider for test_document_title.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title() {
		$plain = array( 'permalinks' => 'plain' );

		return array(
			// Posts and pages: the post type's template.
			'post'                 => array( '/2025/06/15/tt-post/', 'A post title - {sitename}', array() ),
			'post, plain'          => array( '/?p={post}', 'A post title - {sitename}', $plain ),
			'page'                 => array( '/tt-page/', 'A page - {sitename}', array() ),

			/*
			 * The post's page is in the title of a post split over several
			 * pages, and the separator it would leave behind is not.
			 */
			'paged post, page 1'   => array( '/2025/06/15/tt-paged-post/', 'A paged post - {sitename}', array() ),
			'paged post, page 2'   => array( '/2025/06/15/tt-paged-post/2/', 'A paged post - Page 2 - {sitename}', array() ),

			// Terms: the taxonomy's template, which includes the page.
			'category'             => array( '/category/tt-category/', 'A Category - {sitename}', array() ),
			'category, page 2'     => array( '/category/tt-category/page/2/', 'A Category - Page 2 - {sitename}', array() ),
			'category, plain'      => array( '/?cat={category}', 'A Category - {sitename}', $plain ),

			// Authors: the archive's template, which includes the page.
			'author'               => array( '/author/tt-author/', 'A T Author Archives - {sitename}', array() ),
			'author, page 2'       => array( '/author/tt-author/page/2/', 'A T Author Archives - Page 2 - {sitename}', array() ),

			/*
			 * Dates: the archive's template, with the date at the granularity
			 * of the archive.
			 */
			'day archive'          => array( '/2025/06/15/', 'June 15, 2025 Archives - {sitename}', array() ),
			'month archive'        => array( '/2025/06/', 'June 2025 Archives - {sitename}', array() ),
			'year archive'         => array( '/2025/', '2025 Archives - {sitename}', array() ),
			'month archive, plain' => array( '/?year=2025&monthnum=6', 'June 2025 Archives - {sitename}', $plain ),
			'day archive, page 2'  => array( '/2025/06/15/page/2/', 'June 15, 2025 Archives - Page 2 - {sitename}', array() ),

			/*
			 * The front page displaying the latest posts: the home page
			 * setting, which is the site's title, the page and the tagline.
			 */
			'home'                 => array( '/', '{sitename} - The site tagline.', array() ),
			'home, page 2'         => array( '/page/2/', '{sitename} - Page 2 - The site tagline.', array() ),
		);
	}

	/**
	 * Test the document title of a request using the templates of the settings.
	 *
	 * @dataProvider data_document_title_from_templates
	 *
	 * @param string $path     Path to request, may contain fixture ID placeholders.
	 * @param array  $settings The plugin's settings.
	 * @param string $expected Expected document title, `{sitename}` for the site's title.
	 */
	public function test_document_title_from_templates( $path, $settings, $expected ) {
		$this->set_settings( $settings );
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$this->assertSame( $this->replace_sitename( $expected ), $this->get_current_document_title() );
	}

	/**
	 * Data provider for test_document_title_from_templates.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title_from_templates() {
		return array(
			'post type template'      => array(
				'/2025/06/15/tt-post/',
				array( 'post_type_titles' => array( 'post' => 'Read %%title%% on %%sitename%%' ) ),
				'Read A post title on {sitename}',
			),
			'post type placeholders'  => array(
				'/2025/06/15/tt-post/',
				array( 'post_type_titles' => array( 'post' => '%%title%% %%sep%% %%primary_category%% %%sep%% %%pt_single%%' ) ),
				'A post title - A Category - Post',
			),
			'page template'           => array(
				'/tt-page/',
				array( 'post_type_titles' => array( 'page' => '%%title%% on %%sitename%%' ) ),
				'A page on {sitename}',
			),
			'taxonomy template'       => array(
				'/category/tt-category/',
				array( 'taxonomy_titles' => array( 'category' => 'Posts about %%term_title%%' ) ),
				'Posts about A Category',
			),
			'taxonomy page number'    => array(
				'/category/tt-category/page/2/',
				array( 'taxonomy_titles' => array( 'category' => '%%term_title%% %%sep%% %%page%% %%sep%% %%sitename%%' ) ),
				'A Category - Page 2 - {sitename}',
			),
			'author template'         => array(
				'/author/tt-author/',
				array( 'archive_titles' => array( 'author' => 'Posts by %%author%%' ) ),
				'Posts by A T Author',
			),
			'date template'           => array(
				'/2025/06/',
				array( 'archive_titles' => array( 'date' => 'Posts from %%date%%' ) ),
				'Posts from June 2025',
			),
			'separator setting'       => array(
				'/2025/06/15/tt-post/',
				array( 'title_separator' => '|' ),
				'A post title | {sitename}',
			),
			'empty template defaults' => array(
				'/2025/06/15/tt-post/',
				array( 'post_type_titles' => array( 'post' => '' ) ),
				'A post title - {sitename}',
			),
		);
	}

	/**
	 * Test the requests Core builds the title of are left to Core.
	 *
	 * The plugin has no title setting for search results or 404s, so their
	 * title is the one the request has without the plugin.
	 *
	 * @dataProvider data_document_title_left_to_core
	 *
	 * @param string $path    Path to request, may contain fixture ID placeholders.
	 * @param array  $context Request context, see set_context().
	 */
	public function test_document_title_left_to_core( $path, $context ) {
		$this->set_context( $context );
		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );

		$this->assertSame( $this->get_core_document_title(), $this->get_current_document_title() );
	}

	/**
	 * Data provider for test_document_title_left_to_core.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title_left_to_core() {
		return array(
			'search'        => array( '/?s=post', array() ),
			'search, empty' => array( '/?s=', array() ),
			'not found'     => array( '/tt-does-not-exist/', array() ),
		);
	}

	/**
	 * Test the document title with a static front page and a posts page.
	 *
	 * The front page is the front page, whichever page displays it: it is
	 * given the home page setting rather than the page's template. The posts
	 * page is a page like any other, and is given its template.
	 *
	 * @dataProvider data_document_title_static_front_page
	 *
	 * @param string $path     Path to request.
	 * @param string $expected Expected document title, `{sitename}` for the site's title.
	 */
	public function test_document_title_static_front_page( $path, $expected ) {
		$this->set_static_front_page();
		$this->go_to( home_url( $path ) );

		$this->assertSame( $this->replace_sitename( $expected ), $this->get_current_document_title() );
	}

	/**
	 * Data provider for test_document_title_static_front_page.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title_static_front_page() {
		return array(
			'front page'         => array( '/', '{sitename} - The site tagline.' ),
			'front page, page 2' => array( '/page/2/', '{sitename} - Page 2 - The site tagline.' ),
			'posts page'         => array( '/tt-blog/', 'A posts page - {sitename}' ),
			'posts page, page 2' => array( '/tt-blog/page/2/', 'A posts page - Page 2 - {sitename}' ),
		);
	}

	/**
	 * Test the front page is given the home page title setting.
	 *
	 * @dataProvider data_document_title_home
	 *
	 * @param string $template     The home page title template.
	 * @param string $expected     Expected document title, `{sitename}` for the site's title.
	 * @param bool   $static_front Whether the front page displays a static page.
	 */
	public function test_document_title_home( $template, $expected, $static_front ) {
		$this->set_settings( array( 'home_title' => $template ) );

		if ( $static_front ) {
			$this->set_static_front_page();
		}

		$this->go_to( home_url( '/' ) );

		$this->assertSame( $this->expected_title( $expected ), $this->get_current_document_title() );
	}

	/**
	 * Data provider for test_document_title_home.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title_home() {
		return array(
			'the setting'                   => array( 'The home page', 'The home page', false ),
			'the setting, static front'     => array( 'The home page', 'The home page', true ),
			'placeholders'                  => array( '%%sitename%% %%sep%% %%sitedesc%%', '{sitename} - The site tagline.', false ),
			'the default template'          => array( '%%sitename%% %%sep%% %%page%% %%sep%% %%sitedesc%%', '{sitename} - The site tagline.', false ),
			'an empty setting defaults'     => array( '', '{sitename} - The site tagline.', false ),
			'a setting with the page'       => array( '%%sitename%% %%sep%% %%page%%', '{sitename}', false ),
			'a setting replaced by nothing' => array( '%%page%%', '{core}', false ),
		);
	}

	/**
	 * Test the front page's title when the site has no tagline.
	 *
	 * The default template is the site's title and its tagline, so a site
	 * without a tagline is left with its title alone.
	 */
	public function test_document_title_home_without_a_tagline() {
		$this->set_option( 'blogdescription', '' );
		$this->go_to( home_url( '/' ) );

		$this->assertSame( (string) get_bloginfo( 'name' ), $this->get_current_document_title() );
	}

	/**
	 * Test the title of a post format archive.
	 *
	 * The archive is of every post of the format, so its default template is
	 * the format's name in the plural. The name of a post format term is its
	 * slug, eg `post-format-aside`, so the format's own placeholders are used
	 * rather than `%%term_title%%`.
	 *
	 * @dataProvider data_document_title_post_format_archive
	 *
	 * @param array  $settings The plugin's settings.
	 * @param string $expected Expected document title, `{sitename}` for the site's title.
	 */
	public function test_document_title_post_format_archive( $settings, $expected ) {
		$term = get_term_by( 'slug', 'post-format-aside', 'post_format' );

		$this->set_settings( $settings );
		$this->go_to( get_term_link( $term ) );

		$this->assertTrue( is_tax( 'post_format' ), 'The request should be a post format archive.' );
		$this->assertSame( $this->replace_sitename( $expected ), $this->get_current_document_title() );
	}

	/**
	 * Data provider for test_document_title_post_format_archive.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title_post_format_archive() {
		return array(
			'the default template' => array( array(), 'Asides Archives - {sitename}' ),
			'the plural name'      => array(
				array( 'archive_titles' => array( 'post_format' => '%%pf_plural%%' ) ),
				'Asides',
			),
			'the singular name'    => array(
				array( 'archive_titles' => array( 'post_format' => 'Every %%pf_single%% post' ) ),
				'Every Aside post',
			),
			'the page'             => array(
				array( 'archive_titles' => array( 'post_format' => '%%pf_plural%% %%sep%% %%page%% %%sep%% %%sitename%%' ) ),
				'Asides - {sitename}',
			),
		);
	}

	/**
	 * Test a separator that is part of a value is kept.
	 *
	 * A post titled "For the love of |" ends with the separator. The separator
	 * is the title's, not one the template left behind, so it stays whether it
	 * is at the end of the document title or not.
	 *
	 * The separator is a pipe rather than the default hyphen: WordPress
	 * texturizes a post's title, and a hyphen at the end of one becomes an en
	 * dash before the plugin sees it.
	 *
	 * @dataProvider data_document_title_separator_in_a_value
	 *
	 * @param string $template The post type's title template.
	 * @param string $expected Expected document title, `{sitename}` for the site's title.
	 */
	public function test_document_title_separator_in_a_value( $template, $expected ) {
		$this->set_settings(
			array(
				'title_separator'  => '|',
				'post_type_titles' => array( 'post' => $template ),
			)
		);
		$this->go_to( get_permalink( self::$ids['separator_post'] ) );

		$this->assertSame( $this->replace_sitename( $expected ), $this->get_current_document_title() );
	}

	/**
	 * Data provider for test_document_title_separator_in_a_value.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title_separator_in_a_value() {
		return array(
			'the default template'        => array(
				'%%title%% %%sep%% %%page%% %%sep%% %%sitename%%',
				'For the love of | | {sitename}',
			),
			'a separator after the value' => array(
				'%%title%% %%sep%% %%sitename%%',
				'For the love of | | {sitename}',
			),
			'the value at the end'        => array(
				'%%sitename%% %%sep%% %%title%%',
				'{sitename} | For the love of |',
			),
			'the value on its own'        => array(
				'%%title%%',
				'For the love of |',
			),
			'the value and an empty page' => array(
				'%%title%% %%sep%% %%page%%',
				'For the love of |',
			),
		);
	}

	/**
	 * Test a post's own title template is used before its post type's.
	 */
	public function test_document_title_post_own_template() {
		update_post_meta( self::$ids['own_title_post'], self::TITLE_META_KEY, 'The SEO title %%sep%% %%sitename%%' );

		$this->go_to( get_permalink( self::$ids['own_title_post'] ) );

		$this->assertSame(
			'The SEO title - ' . get_bloginfo( 'name' ),
			$this->get_current_document_title()
		);
	}

	/**
	 * Test a post's own title template is used before the post type's setting.
	 */
	public function test_document_title_post_own_template_before_setting() {
		$this->set_settings( array( 'post_type_titles' => array( 'post' => 'The post type title' ) ) );
		update_post_meta( self::$ids['own_title_post'], self::TITLE_META_KEY, 'The post title' );

		$this->go_to( get_permalink( self::$ids['own_title_post'] ) );

		$this->assertSame( 'The post title', $this->get_current_document_title() );
	}

	/**
	 * Test a post whose own template is replaced by nothing uses its post type's.
	 */
	public function test_document_title_post_empty_own_template() {
		update_post_meta( self::$ids['own_title_post'], self::TITLE_META_KEY, '%%page%%' );

		$this->go_to( get_permalink( self::$ids['own_title_post'] ) );

		$this->assertSame(
			'A post with its own title - ' . get_bloginfo( 'name' ),
			$this->get_current_document_title()
		);
	}

	/**
	 * Test the separators left by empty placeholders are removed.
	 *
	 * The cases the two implementations of the replacement share are in
	 * `Test_Placeholders::test_shared_replacements()`. These are the titles
	 * the settings' templates give a request, which is where a reader sees
	 * them.
	 *
	 * @dataProvider data_document_title_separators
	 *
	 * @param string $template The post type's title template.
	 * @param string $expected Expected document title, `{sitename}` for the site's title.
	 */
	public function test_document_title_separators( $template, $expected ) {
		$this->set_settings( array( 'post_type_titles' => array( 'post' => $template ) ) );
		$this->go_to( get_permalink( self::$ids['post'] ) );

		$this->assertSame( $this->expected_title( $expected ), $this->get_current_document_title() );
	}

	/**
	 * Data provider for test_document_title_separators.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title_separators() {
		return array(
			'the default template'       => array(
				'%%title%% %%sep%% %%page%% %%sep%% %%sitename%%',
				'A post title - {sitename}',
			),
			'a separator at the start'   => array(
				'%%page%% %%sep%% %%title%% %%sep%% %%sitename%%',
				'A post title - {sitename}',
			),
			'a separator at the end'     => array(
				'%%title%% %%sep%% %%sitename%% %%sep%% %%page%%',
				'A post title - {sitename}',
			),
			'separators in the middle'   => array(
				'%%title%% %%sep%% %%page%% %%sep%% %%page_x_of_y%% %%sep%% %%sitename%%',
				'A post title - {sitename}',
			),
			'a separator between values' => array(
				'%%title%% %%sep%% %%primary_category%% %%sep%% %%sitename%%',
				'A post title - A Category - {sitename}',
			),
			'a separator in a value'     => array(
				'%%title%% %%sep%% %%sitename%%',
				'A post title - {sitename}',
			),
			'a template of a separator'  => array(
				'%%sep%% %%page%% %%sep%%',
				'{core}',
			),
			'a template without a value' => array(
				'%%page%%',
				'{core}',
			),
		);
	}

	/**
	 * Test HTML is removed from the title.
	 *
	 * HTML is removed last, after the placeholders are replaced: markup in the
	 * value of a placeholder is removed as markup in a template is.
	 *
	 * The title is returned escaped, as Core escapes a title it builds: an
	 * entity decoded with the markup is encoded again.
	 *
	 * @dataProvider data_document_title_html_removed
	 *
	 * @param int    $post_id  ID of the post to request, a key of the fixtures.
	 * @param string $template The post type's title template.
	 * @param string $expected Expected document title.
	 */
	public function test_document_title_html_removed( $post_id, $template, $expected ) {
		$this->set_settings( array( 'post_type_titles' => array( 'post' => $template ) ) );
		$this->go_to( get_permalink( self::$ids[ $post_id ] ) );

		$this->assertSame( $expected, $this->get_current_document_title() );
	}

	/**
	 * Data provider for test_document_title_html_removed.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title_html_removed() {
		return array(
			'markup in the post title'    => array( 'html_post', '%%title%%', 'A bold &amp; brash title' ),
			'markup in the template'      => array( 'post', '<em>%%title%%</em>', 'A post title' ),
			'a script in the template'    => array( 'post', '%%title%% <script>alert(1)</script>', 'A post title' ),
			'an entity in the template'   => array( 'post', '%%title%% &amp; more', 'A post title &amp; more' ),
			'a comment in the template'   => array( 'post', '%%title%% <!-- a comment -->', 'A post title' ),
			'whitespace left by the tags' => array( 'post', "<p>%%title%%</p>\n<p>more</p>", 'A post title more' ),
		);
	}

	/**
	 * Test the title rendered in the head of the request.
	 *
	 * The title is rendered by Core's `wp_head` callback, which escapes it.
	 */
	public function test_document_title_rendered_in_head() {
		/*
		 * Set rather than added: `add_theme_support()` is for a theme loading,
		 * and notices that it is called after `wp_loaded`.
		 */
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating a theme that supports the title tag.
		$GLOBALS['_wp_theme_features']['title-tag'] = true;

		$this->set_settings( array( 'post_type_titles' => array( 'post' => '%%title%% %%sep%% %%sitename%%' ) ) );
		$this->go_to( get_permalink( self::$ids['post'] ) );

		$head = get_echo( 'wp_head' );

		$this->assertStringContainsString(
			'<title>' . esc_html( 'A post title - ' . get_bloginfo( 'name' ) ) . '</title>',
			$head,
			'The title should be rendered in the head.'
		);
	}

	/**
	 * Test the document title filter is applied.
	 */
	public function test_document_title_filter() {
		add_filter(
			'very_basic_seo_document_title',
			static function ( $title ) {
				return "Filtered: {$title}";
			}
		);

		$this->go_to( get_permalink( self::$ids['post'] ) );

		$this->assertSame(
			'Filtered: A post title - ' . get_bloginfo( 'name' ),
			$this->get_current_document_title()
		);
	}

	/**
	 * Test the document title filter is given the request being rendered.
	 *
	 * @dataProvider data_document_title_filter_arguments
	 *
	 * @param string       $path          Path to request, may contain fixture ID placeholders.
	 * @param string|false $expected_type Expected request type.
	 * @param string       $expected_id   Expected queried object property to check, eg post_name.
	 * @param string|null  $expected_name Expected value of the property, null for no queried object.
	 */
	public function test_document_title_filter_arguments( $path, $expected_type, $expected_id, $expected_name ) {
		$arguments = array();

		add_filter(
			'very_basic_seo_document_title',
			static function ( $title, $type, $queried_object ) use ( &$arguments ) {
				$arguments = array(
					'type'           => $type,
					'queried_object' => $queried_object,
				);

				return $title;
			},
			10,
			3
		);

		$this->go_to( home_url( $this->replace_id_placeholders( $path ) ) );
		$this->get_current_document_title();

		$this->assertSame( $expected_type, $arguments['type'], 'Unexpected request type.' );

		if ( null === $expected_name ) {
			$this->assertNull( $arguments['queried_object'], 'There should be no queried object.' );
			return;
		}

		$this->assertSame(
			$expected_name,
			$arguments['queried_object']->{$expected_id},
			'Unexpected queried object.'
		);
	}

	/**
	 * Data provider for test_document_title_filter_arguments.
	 *
	 * @return array[] Test data.
	 */
	public function data_document_title_filter_arguments() {
		return array(
			'post'         => array( '/2025/06/15/tt-post/', 'singular', 'post_name', 'tt-post' ),
			'page'         => array( '/tt-page/', 'singular', 'post_name', 'tt-page' ),
			'category'     => array( '/category/tt-category/', 'term', 'slug', 'tt-category' ),
			'author'       => array( '/author/tt-author/', 'author', 'user_nicename', 'tt-author' ),
			'date archive' => array( '/2025/06/', 'date', '', null ),
			'home'         => array( '/', 'home', '', null ),
			'search'       => array( '/?s=post', false, '', null ),
			'not found'    => array( '/tt-does-not-exist/', false, '', null ),
		);
	}

	/**
	 * Test a title emptied by the filter is left to Core.
	 *
	 * A request the plugin has no title for is one Core titles, so a filter
	 * that empties the title gives the request back to Core rather than
	 * rendering an empty title.
	 */
	public function test_document_title_filter_empty_left_to_core() {
		$this->go_to( get_permalink( self::$ids['post'] ) );

		$core = $this->get_core_document_title();

		add_filter( 'very_basic_seo_document_title', '__return_empty_string' );

		$this->assertSame( $core, $this->get_current_document_title() );
	}

	/**
	 * Test the title rendered for a post, outside the request that renders it.
	 *
	 * The REST API and the block editor need the title a post is given when it
	 * is viewed on its own, with its placeholders replaced.
	 */
	public function test_rendered_title() {
		$this->go_to( home_url( '/' ) );

		$this->assertSame(
			'A post title - ' . get_bloginfo( 'name' ),
			Titles\get_rendered_title( self::$ids['post'] ),
			'The post should be given the title it has when it is viewed.'
		);
	}

	/**
	 * Test the title rendered for a post uses the post's own template.
	 */
	public function test_rendered_title_own_template() {
		update_post_meta( self::$ids['own_title_post'], self::TITLE_META_KEY, 'The SEO title' );

		$this->assertSame( 'The SEO title', Titles\get_rendered_title( self::$ids['own_title_post'] ) );
	}

	/**
	 * Test the title rendered for something that is not a post.
	 */
	public function test_rendered_title_without_a_post() {
		$this->assertSame( '', Titles\get_rendered_title( 0 ), 'A post that does not exist should have no title.' );
	}

	/**
	 * Test a post's own title template is read from its meta.
	 */
	public function test_post_title_template() {
		update_post_meta( self::$ids['own_title_post'], self::TITLE_META_KEY, '  The SEO title  ' );

		$this->assertSame(
			'The SEO title',
			Titles\get_post_title_template( self::$ids['own_title_post'] ),
			'The template should be trimmed.'
		);
	}

	/**
	 * Test a post without a title template of its own has none.
	 */
	public function test_post_title_template_without_one() {
		$this->assertSame( '', Titles\get_post_title_template( self::$ids['post'] ) );
	}

	/**
	 * Test an empty title template is not stored.
	 *
	 * A post with nothing written in its title has no title of its own, so
	 * there is nothing to store: it follows its post type.
	 *
	 * @dataProvider data_empty_title_template_not_stored
	 *
	 * @param string $template The template written to the post.
	 */
	public function test_empty_title_template_not_stored( $template ) {
		$post_id = self::$ids['own_title_post'];
		$this->set_settings( array( 'post_type_titles' => array( 'post' => 'The post type title' ) ) );

		update_post_meta( $post_id, self::TITLE_META_KEY, $this->replace_sitename( $template ) );

		$this->assertSame( '', get_post_meta( $post_id, self::TITLE_META_KEY, true ), 'Nothing should be stored.' );
		$this->assertSame( '', Titles\get_post_title_template( $post_id ), 'The post should have no template of its own.' );
	}

	/**
	 * Data provider for test_empty_title_template_not_stored.
	 *
	 * @return array[] Test data.
	 */
	public function data_empty_title_template_not_stored() {
		return array(
			'an empty template'        => array( '' ),
			'a template of whitespace' => array( "  \n " ),
		);
	}

	/**
	 * Test a title template that is the post type's is stored.
	 *
	 * The post type's template is the field's placeholder, but a title the
	 * writer typed is the post's own, whatever it says: the post keeps it
	 * when the post type's setting is changed later.
	 */
	public function test_title_template_matching_the_post_type_stored() {
		$post_id = self::$ids['own_title_post'];
		$this->set_settings( array( 'post_type_titles' => array( 'post' => 'The post type title' ) ) );

		update_post_meta( $post_id, self::TITLE_META_KEY, 'The post type title' );

		$this->assertSame( 'The post type title', Titles\get_post_title_template( $post_id ), 'The title should be stored.' );

		$this->set_settings( array( 'post_type_titles' => array( 'post' => 'A title the post type was given later' ) ) );

		$this->assertSame( 'The post type title', Titles\get_post_title_template( $post_id ), 'The post should keep the title it was given.' );
	}

	/**
	 * Test a title template a post is given is stored.
	 */
	public function test_title_template_stored() {
		$post_id = self::$ids['own_title_post'];

		update_post_meta( $post_id, self::TITLE_META_KEY, 'The SEO title %%sep%% %%sitename%%' );

		$this->assertSame(
			'The SEO title %%sep%% %%sitename%%',
			get_post_meta( $post_id, self::TITLE_META_KEY, true ),
			'The template should be stored with its placeholders intact.'
		);
	}

	/**
	 * Test a title template's percent encoded characters survive sanitization.
	 *
	 * `sanitize_text_field()` strips percent encoded octets, which would take
	 * the placeholders with them.
	 */
	public function test_title_template_sanitized_as_a_template() {
		$post_id = self::$ids['own_title_post'];

		update_post_meta( $post_id, self::TITLE_META_KEY, "%%date%%\nand %%title%%" );

		$this->assertSame(
			'%%date%% and %%title%%',
			get_post_meta( $post_id, self::TITLE_META_KEY, true ),
			'A title template should keep its placeholders and be a single line.'
		);
	}

	/**
	 * Test the title meta is not available to the REST API.
	 *
	 * The meta holds a template, which is the plugin's working rather than the
	 * post's title. It is read and written through the plugin's own REST API
	 * field, see `inc/rest.php`.
	 */
	public function test_title_meta_not_in_rest() {
		$registered = get_registered_meta_keys( 'post', 'post' );

		$this->assertArrayHasKey( self::TITLE_META_KEY, $registered, 'The title meta should be registered.' );
		$this->assertFalse( $registered[ self::TITLE_META_KEY ]['show_in_rest'], 'The title meta should not be in the REST API.' );
	}

	/**
	 * Test other post meta is stored while the title meta is filtered.
	 *
	 * The filter preventing the post type's template being stored runs on
	 * every post meta write on the site.
	 *
	 * @dataProvider data_other_post_meta_stored
	 *
	 * @param string $meta_key The meta key.
	 */
	public function test_other_post_meta_stored( $meta_key ) {
		$post_id = self::$ids['post'];

		update_post_meta( $post_id, $meta_key, 'A value' );

		$this->assertSame( 'A value', get_post_meta( $post_id, $meta_key, true ) );
	}

	/**
	 * Data provider for test_other_post_meta_stored.
	 *
	 * @return array[] Test data.
	 */
	public function data_other_post_meta_stored() {
		return array(
			'an unrelated key'             => array( 'tt_unrelated_meta' ),
			'a key the title key prefixes' => array( self::TITLE_META_KEY . '_other' ),
			'the description key'          => array( '_very_basic_seo_search_description' ),
		);
	}

	/**
	 * Test the title settings are no longer marked as not implemented.
	 *
	 * @dataProvider data_title_settings_implemented
	 *
	 * @param string $tab      Tab slug of the field.
	 * @param string $field_id ID of the field.
	 */
	public function test_title_settings_implemented( $tab, $field_id ) {
		global $wp_settings_fields;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Settings\register_settings_fields();

		$fields = array();
		foreach ( $wp_settings_fields[ Settings\get_tab_page_slug( $tab ) ] ?? array() as $section ) {
			$fields += $section;
		}

		$this->assertArrayHasKey( $field_id, $fields, 'The field should be registered.' );
		$this->assertArrayNotHasKey( 'unimplemented', $fields[ $field_id ]['args'], 'The field should not be marked as not implemented.' );
	}

	/**
	 * Data provider for test_title_settings_implemented.
	 *
	 * @return array[] Test data.
	 */
	public function data_title_settings_implemented() {
		return array(
			'the title separator' => array( 'general', 'very_basic_seo_title_separator' ),
			'the home page title' => array( 'general', 'very_basic_seo_home_title' ),
			'a post type title'   => array( 'content-type', 'very_basic_seo_post_type_titles_post' ),
			'a taxonomy title'    => array( 'taxonomies', 'very_basic_seo_taxonomy_titles_category' ),
			'an archive title'    => array( 'archives', 'very_basic_seo_archive_titles_author' ),
		);
	}
}
