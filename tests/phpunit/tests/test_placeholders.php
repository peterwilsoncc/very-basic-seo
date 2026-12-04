<?php
/**
 * Test the placeholders.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Placeholders;

/**
 * Test the placeholders.
 */
class Test_Placeholders extends Test_Case {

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
		self::$ids['author'] = $factory->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Ada Lovelace',
				'description'  => 'Writes about <strong>engines</strong>.',
			)
		);

		self::$ids['parent_category'] = $factory->term->create(
			array(
				'taxonomy' => 'category',
				'name'     => 'Parent category',
			)
		);

		self::$ids['child_category'] = $factory->term->create(
			array(
				'taxonomy' => 'category',
				'name'     => 'Child category',
				'parent'   => self::$ids['parent_category'],
			)
		);

		self::$ids['post'] = $factory->post->create(
			array(
				'post_title'   => 'A post title',
				'post_excerpt' => 'A post excerpt.',
				'post_author'  => self::$ids['author'],
				'post_date'    => '2026-03-04 10:00:00',
			)
		);

		wp_set_post_terms( self::$ids['post'], array( self::$ids['child_category'] ), 'category' );
	}

	/**
	 * Test the placeholders of each context.
	 *
	 * @dataProvider data_context_placeholders
	 *
	 * @param string   $context  Context name.
	 * @param string[] $expected Expected placeholder names.
	 */
	public function test_context_placeholders( $context, $expected ) {
		$this->assertSameSets( $expected, array_keys( Placeholders\get_context_placeholders( $context ) ) );
	}

	/**
	 * Data provider for test_context_placeholders.
	 *
	 * @return array[] Test data.
	 */
	public function data_context_placeholders() {
		$every_context = array( 'sitename', 'sitedesc', 'sep', 'page', 'page_x_of_y' );

		return array(
			'home'        => array( 'home', $every_context ),
			'post'        => array(
				'post',
				array_merge( $every_context, array( 'title', 'excerpt', 'primary_category', 'pt_single', 'pt_plural' ) ),
			),
			'taxonomy'    => array(
				'taxonomy',
				array_merge( $every_context, array( 'term_title', 'term_hierarchy', 'term_description' ) ),
			),
			'author'      => array( 'author', array_merge( $every_context, array( 'author', 'author_bio' ) ) ),
			'date'        => array( 'date', array_merge( $every_context, array( 'date' ) ) ),
			'post format' => array(
				'post_format',
				array_merge( $every_context, array( 'term_title', 'term_description', 'pf_single', 'pf_plural' ) ),
			),
		);
	}

	/**
	 * Test every placeholder belongs to a context that exists.
	 */
	public function test_placeholder_contexts_exist() {
		foreach ( Placeholders\get_placeholders() as $name => $placeholder ) {
			$this->assertNotEmpty( $placeholder['label'], "The {$name} placeholder should have a label." );
			$this->assertNotEmpty( $placeholder['contexts'], "The {$name} placeholder should have a context." );

			foreach ( $placeholder['contexts'] as $context ) {
				$this->assertContains( $context, Placeholders\get_contexts(), "The {$name} placeholder's context should exist." );
			}
		}
	}

	/**
	 * Test a placeholder's token.
	 */
	public function test_get_token() {
		$this->assertSame( '%%title%%', Placeholders\get_token( 'title' ) );
	}

	/**
	 * Test the post placeholders are replaced.
	 */
	public function test_replace_post_placeholders() {
		$post = get_post( self::$ids['post'] );
		$this->go_to( get_permalink( $post ) );

		$this->assertSame( 'A post title', Placeholders\replace( '%%title%%', 'post', $post ), 'The title should be replaced.' );
		$this->assertSame( 'A post excerpt.', Placeholders\replace( '%%excerpt%%', 'post', $post ), 'The excerpt should be replaced.' );
		$this->assertSame( 'Child category', Placeholders\replace( '%%primary_category%%', 'post', $post ), 'The category should be replaced.' );
		$this->assertSame( 'Post', Placeholders\replace( '%%pt_single%%', 'post', $post ), 'The singular post type label should be replaced.' );
		$this->assertSame( 'Posts', Placeholders\replace( '%%pt_plural%%', 'post', $post ), 'The plural post type label should be replaced.' );
	}

	/**
	 * Test the term placeholders are replaced.
	 */
	public function test_replace_term_placeholders() {
		$term = get_term( self::$ids['child_category'] );
		wp_update_term( $term->term_id, 'category', array( 'description' => 'A <em>term</em> description.' ) );
		$term = get_term( self::$ids['child_category'] );

		$this->assertSame( 'Child category', Placeholders\replace( '%%term_title%%', 'taxonomy', $term ), 'The term title should be replaced.' );
		$this->assertSame( 'Parent category - Child category', Placeholders\replace( '%%term_hierarchy%%', 'taxonomy', $term ), 'The hierarchy should be replaced.' );
		$this->assertSame( 'A term description.', Placeholders\replace( '%%term_description%%', 'taxonomy', $term ), 'The term description should be replaced.' );
	}

	/**
	 * Test the author placeholders are replaced.
	 */
	public function test_replace_author_placeholders() {
		$user = get_userdata( self::$ids['author'] );

		$this->assertSame( 'Ada Lovelace', Placeholders\replace( '%%author%%', 'author', $user ), 'The author name should be replaced.' );
		$this->assertSame( 'Writes about engines.', Placeholders\replace( '%%author_bio%%', 'author', $user ), 'The biography should be replaced.' );
	}

	/**
	 * Test the post format placeholders are replaced.
	 *
	 * The format's name is the one WordPress gives it, rather than the name of
	 * the term it is stored as, which is the format's slug.
	 *
	 * @dataProvider data_replace_post_format_placeholders
	 *
	 * @param string $template The template.
	 * @param string $expected Expected result.
	 */
	public function test_replace_post_format_placeholders( $template, $expected ) {
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'gallery' );

		$term = get_term_by( 'slug', 'post-format-gallery', 'post_format' );

		$this->assertSame( $expected, Placeholders\replace( $template, 'post_format', $term ) );
	}

	/**
	 * Data provider for test_replace_post_format_placeholders.
	 *
	 * @return array[] Test data.
	 */
	public function data_replace_post_format_placeholders() {
		return array(
			'singular' => array( '%%pf_single%%', 'Gallery' ),
			'plural'   => array( '%%pf_plural%%', 'Galleries' ),
		);
	}

	/**
	 * Test the post format placeholders are empty without a post format term.
	 *
	 * @dataProvider data_post_format_placeholders_without_a_format
	 *
	 * @param string $template The template.
	 */
	public function test_post_format_placeholders_without_a_format( $template ) {
		$term = get_term( self::$ids['child_category'] );

		$this->assertSame( '', Placeholders\replace( $template, 'post_format', $term ) );
	}

	/**
	 * Data provider for test_post_format_placeholders_without_a_format.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_format_placeholders_without_a_format() {
		return array(
			'singular' => array( '%%pf_single%%' ),
			'plural'   => array( '%%pf_plural%%' ),
		);
	}

	/**
	 * Test the site placeholders are replaced.
	 */
	public function test_replace_site_placeholders() {
		update_option( 'blogname', 'A test site' );
		update_option( 'blogdescription', 'A test tagline' );
		update_option( 'very_basic_seo', array( 'title_separator' => '|' ) );

		$this->assertSame( 'A test site', Placeholders\replace( '%%sitename%%', 'home' ), 'The site title should be replaced.' );
		$this->assertSame( 'A test tagline', Placeholders\replace( '%%sitedesc%%', 'home' ), 'The site tagline should be replaced.' );
		$this->assertSame( 'A test site | A test site', Placeholders\replace( '%%sitename%% %%sep%% %%sitename%%', 'home' ), 'The separator should be replaced.' );
	}

	/**
	 * Test the site tagline placeholder is empty when the site has no tagline.
	 */
	public function test_replace_empty_site_description() {
		update_option( 'blogdescription', '' );

		$this->assertSame( '', Placeholders\replace( '%%sitedesc%%', 'home' ) );
	}

	/**
	 * Test the date placeholder is replaced on a date archive.
	 *
	 * @dataProvider data_replace_date_placeholder
	 *
	 * @param string $url      URL of the archive.
	 * @param string $expected Expected date.
	 */
	public function test_replace_date_placeholder( $url, $expected ) {
		update_option( 'date_format', 'j F Y' );
		$this->go_to( $url );

		$this->assertSame( $expected, Placeholders\replace( '%%date%%', 'date' ) );
	}

	/**
	 * Data provider for test_replace_date_placeholder.
	 *
	 * @return array[] Test data.
	 */
	public function data_replace_date_placeholder() {
		return array(
			'year'  => array( '/?year=2026', '2026' ),
			'month' => array( '/?year=2026&monthnum=03', 'March 2026' ),
			'day'   => array( '/?year=2026&monthnum=03&day=04', '4 March 2026' ),
		);
	}

	/**
	 * Test the date placeholder is empty outside a date archive.
	 */
	public function test_date_placeholder_outside_date_archive() {
		$this->go_to( '/' );

		$this->assertSame( '', Placeholders\replace( '%%date%%', 'date' ) );
	}

	/**
	 * Set up a request with three pages of posts.
	 *
	 * @param string $url URL to go to.
	 */
	protected function go_to_paginated( $url ) {
		// Start from a known number of posts.
		foreach ( get_posts(
			array(
				'numberposts' => -1,
				'post_status' => 'any',
			)
		) as $existing ) {
			wp_delete_post( $existing->ID, true );
		}

		self::factory()->post->create_many( 7 );
		// The test case pins the option with a filter, so set it the same way.
		$this->set_option( 'posts_per_page', 3 );

		$this->go_to( $url );
	}

	/**
	 * Test the pagination placeholders are replaced after the first page.
	 */
	public function test_replace_pagination_placeholders() {
		$this->go_to_paginated( '/?paged=2' );

		$this->assertSame( 'Page 2', Placeholders\replace( '%%page%%', 'home' ), 'The page number should be replaced.' );
		$this->assertSame( 'Page 2 of 3', Placeholders\replace( '%%page_x_of_y%%', 'home' ), 'The page number and total should be replaced.' );
	}

	/**
	 * Test the page number is empty on the first of several pages.
	 *
	 * The page number and total is not: a reader is told which of the pages
	 * they are on, the first included.
	 */
	public function test_pagination_placeholders_on_first_page() {
		$this->go_to_paginated( '/' );

		$this->assertSame( '', Placeholders\replace( '%%page%%', 'home' ), 'The page number should be empty on the first page.' );
		$this->assertSame( 'Page 1 of 3', Placeholders\replace( '%%page_x_of_y%%', 'home' ), 'The page number and total should be replaced on the first page.' );
	}

	/**
	 * Test both pagination placeholders are empty when there is one page.
	 */
	public function test_page_placeholder_without_pagination() {
		$this->go_to( '/' );

		$this->assertSame( '', Placeholders\replace( '%%page%%', 'home' ), 'The page number should be empty.' );
		$this->assertSame( '', Placeholders\replace( '%%page_x_of_y%%', 'home' ), 'The page number and total should be empty.' );
	}

	/**
	 * Test placeholders of other contexts are removed.
	 */
	public function test_placeholders_of_other_contexts_removed() {
		$post = get_post( self::$ids['post'] );

		$this->assertSame( 'A post title', Placeholders\replace( '%%title%% %%term_title%%', 'post', $post ) );
	}

	/**
	 * Test tokens that are not placeholders are removed.
	 */
	public function test_unknown_tokens_removed() {
		$post = get_post( self::$ids['post'] );

		$this->assertSame( 'A post title', Placeholders\replace( '%%title%% %%not_a_placeholder%%', 'post', $post ) );
	}

	/**
	 * Test a template without placeholders is unchanged.
	 */
	public function test_template_without_placeholders() {
		$this->assertSame( 'Just some text', Placeholders\replace( 'Just some text', 'home' ) );
	}

	/**
	 * Test an empty template is replaced by an empty string.
	 *
	 * @dataProvider data_empty_templates
	 *
	 * @param mixed $template The template.
	 */
	public function test_empty_templates( $template ) {
		$this->assertSame( '', Placeholders\replace( $template, 'home' ) );
	}

	/**
	 * Data provider for test_empty_templates.
	 *
	 * @return array[] Test data.
	 */
	public function data_empty_templates() {
		return array(
			'empty string' => array( '' ),
			'whitespace'   => array( "  \n " ),
			'null'         => array( null ),
			'an array'     => array( array( '%%title%%' ) ),
			'a number'     => array( 42 ),
		);
	}

	/**
	 * Test a separator left by an empty placeholder is removed.
	 *
	 * @dataProvider data_tidied_templates
	 *
	 * @param string $template The template.
	 * @param string $expected Expected result.
	 */
	public function test_tidied_templates( $template, $expected ) {
		update_option( 'blogname', 'A test site' );
		update_option( 'very_basic_seo', array( 'title_separator' => '-' ) );
		$this->go_to( '/' );

		$this->assertSame( $expected, Placeholders\replace( $template, 'home' ) );
	}

	/**
	 * Data provider for test_tidied_templates.
	 *
	 * @return array[] Test data.
	 */
	public function data_tidied_templates() {
		return array(
			'trailing separator' => array( '%%sitename%% %%sep%% %%page%%', 'A test site' ),
			'leading separator'  => array( '%%page%% %%sep%% %%sitename%%', 'A test site' ),
			'whitespace'         => array( '  %%sitename%%   %%sitename%%  ', 'A test site A test site' ),
			'separator only'     => array( '%%sep%%', '' ),
		);
	}

	/**
	 * Test the replacements the block editor's implementation is tested against.
	 *
	 * The block editor replaces placeholders of its own, so a description can
	 * be previewed as it will be rendered. The two implementations are tested
	 * against the same cases, in tests/fixtures/placeholder-replacements.json.
	 * The editor's test is tests/js/placeholders.test.js.
	 *
	 * @dataProvider data_shared_replacements
	 *
	 * @param string   $template  The template.
	 * @param string[] $values    The values of the placeholders, keyed by token.
	 * @param string   $separator The title separator.
	 * @param string   $expected  Expected result.
	 */
	public function test_shared_replacements( $template, $values, $separator, $expected ) {
		$this->set_option( 'very_basic_seo', array( 'title_separator' => $separator ) );

		$this->assertSame( $expected, Placeholders\replace_values( $template, $values ) );
	}

	/**
	 * Data provider for test_shared_replacements.
	 *
	 * @return array[] Test data.
	 */
	public function data_shared_replacements() {
		$cases = array();

		foreach ( self::get_shared_replacement_cases() as $case ) {
			$cases[ $case['name'] ] = array(
				$case['template'],
				$case['values'],
				$case['separator'],
				$case['expected'],
			);
		}

		return $cases;
	}

	/**
	 * Get the cases both implementations are tested against.
	 *
	 * @throws \RuntimeException If the cases can not be read.
	 *
	 * @return array[] The cases.
	 */
	public static function get_shared_replacement_cases() {
		$path = dirname( __DIR__, 2 ) . '/fixtures/placeholder-replacements.json';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a test fixture.
		$cases = json_decode( (string) file_get_contents( $path ), true );

		if ( ! is_array( $cases ) ) {
			throw new \RuntimeException( 'The shared replacement cases could not be read.' );
		}

		return $cases;
	}
}
