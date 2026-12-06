<?php
/**
 * Test a term's own settings.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Terms;

/**
 * Test a term's own settings.
 *
 * A term stores an SEO title, a meta description and a search engine
 * visibility of its own, each overriding the setting of its taxonomy. A term
 * left on its taxonomy's setting stores nothing: the default is deleted rather
 * than written.
 *
 * The settings are stored in term meta, under the keys the equivalent post
 * settings use, and are kept out of the REST API: they are templates, which
 * are the plugin's working rather than the term's values.
 */
class Test_Terms extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Meta key storing a term's title template.
	 *
	 * Written out rather than read from `Titles\META_KEY`: the tests store the
	 * meta the plugin reads, so the key is part of what they check.
	 *
	 * @var string
	 */
	const TITLE_META_KEY = '_very_basic_seo_title';

	/**
	 * Meta key storing a term's meta description.
	 *
	 * @var string
	 */
	const DESCRIPTION_META_KEY = '_very_basic_seo_search_description';

	/**
	 * Create shared fixtures.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$ids['category'] = $factory->category->create(
			array(
				'name'        => 'A Category',
				'slug'        => 'vbs-term-category',
				'description' => 'The category description.',
			)
		);

		// The tag has no description of its own, so the settings are reached.
		self::$ids['tag'] = $factory->tag->create(
			array(
				'name'        => 'A Tag',
				'slug'        => 'vbs-term-tag',
				'description' => '',
			)
		);

		self::$ids['post'] = $factory->post->create(
			array(
				'post_name'     => 'vbs-term-post',
				'post_category' => array( self::$ids['category'] ),
			)
		);

		wp_set_post_terms( self::$ids['post'], array( self::$ids['tag'] ), 'post_tag' );
	}

	/**
	 * Register the plugin's term meta for the test.
	 *
	 * The meta is registered on init, which has run before the test suite
	 * unregisters every meta key between tests.
	 */
	public function register_post_types() {
		Terms\register_term_meta();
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
	 * Get the category fixture.
	 *
	 * @return \WP_Term The term.
	 */
	public function get_category() {
		return get_term( self::$ids['category'] );
	}

	/**
	 * Go to the category fixture's archive.
	 */
	public function go_to_category() {
		$this->go_to( get_term_link( self::$ids['category'] ) );
		$this->assertTrue( is_category(), 'The request should be the category archive.' );
	}

	/**
	 * Get the robots directives rendered in the head of the current request.
	 *
	 * @return string[] The directives, eg noindex or follow.
	 */
	public function get_rendered_robots_directives() {
		$meta = $this->get_rendered_meta_tags();
		$this->assertArrayHasKey( 'robots', $meta, 'The robots meta tag should be rendered.' );

		return array_map( 'trim', explode( ',', $meta['robots'][0] ) );
	}

	/**
	 * Test the plugin's meta is registered for the public taxonomies.
	 *
	 * @dataProvider data_term_meta_registered
	 *
	 * @param string $taxonomy Taxonomy name.
	 */
	public function test_term_meta_registered( $taxonomy ) {
		$registered = get_registered_meta_keys( 'term', $taxonomy );

		foreach ( Terms\get_term_settings() as $storage ) {
			$this->assertArrayHasKey( $storage['meta'], $registered, 'The meta should be registered.' );
			$this->assertFalse( $registered[ $storage['meta'] ]['show_in_rest'], 'The meta should be kept out of the REST API.' );
		}
	}

	/**
	 * Data provider for test_term_meta_registered.
	 *
	 * @return array[] Test data.
	 */
	public function data_term_meta_registered() {
		return array(
			'category' => array( 'category' ),
			'tag'      => array( 'post_tag' ),
		);
	}

	/**
	 * Test the plugin's meta is not registered for post formats.
	 *
	 * Post formats have their own settings, with the archives, and no screen
	 * of their own to set them on.
	 */
	public function test_term_meta_not_registered_for_post_formats() {
		$registered = get_registered_meta_keys( 'term', 'post_format' );

		foreach ( Terms\get_term_settings() as $storage ) {
			$this->assertArrayNotHasKey( $storage['meta'], $registered, 'The meta should not be registered.' );
		}
	}

	/**
	 * Test a term's settings are stored.
	 *
	 * @dataProvider data_term_settings_stored
	 *
	 * @param string $setting  Setting name.
	 * @param string $value    Value to store.
	 * @param string $expected Expected stored value.
	 */
	public function test_term_settings_stored( $setting, $value, $expected ) {
		$term     = $this->get_category();
		$meta_key = Terms\get_setting_meta_key( $setting );

		update_term_meta( $term->term_id, $meta_key, $value );

		$this->assertSame( $expected, get_term_meta( $term->term_id, $meta_key, true ), 'The value should be stored.' );
		$this->assertSame( $expected, Terms\get_term_setting( $term, $setting ), 'The setting should be read back.' );
	}

	/**
	 * Data provider for test_term_settings_stored.
	 *
	 * @return array[] Test data.
	 */
	public function data_term_settings_stored() {
		return array(
			'title'             => array( 'title', '%%term_title%% %%sep%% %%sitename%%', '%%term_title%% %%sep%% %%sitename%%' ),
			'description'       => array( 'description', 'A term description.', 'A term description.' ),
			'noindex, index'    => array( 'noindex', 'index', 'index' ),
			'noindex, noindex'  => array( 'noindex', 'noindex', 'noindex' ),
			'noindex, rejected' => array( 'noindex', 'nonsense', '' ),
		);
	}

	/**
	 * Test a term's default settings are not stored.
	 *
	 * @dataProvider data_term_default_not_stored
	 *
	 * @param string $setting Setting name.
	 */
	public function test_term_default_not_stored( $setting ) {
		$term     = $this->get_category();
		$meta_key = Terms\get_setting_meta_key( $setting );

		update_term_meta( $term->term_id, $meta_key, '' );
		add_term_meta( $term->term_id, $meta_key, '' );

		$this->assertFalse( metadata_exists( 'term', $term->term_id, $meta_key ), 'The default should not be stored.' );
	}

	/**
	 * Test a term's default setting deletes a stored value.
	 *
	 * @dataProvider data_term_default_not_stored
	 *
	 * @param string $setting Setting name.
	 */
	public function test_term_default_deletes_stored_setting( $setting ) {
		$term     = $this->get_category();
		$meta_key = Terms\get_setting_meta_key( $setting );
		$stored   = 'noindex' === $setting ? 'noindex' : 'Something of the term\'s own.';

		update_term_meta( $term->term_id, $meta_key, $stored );
		update_term_meta( $term->term_id, $meta_key, '' );

		$this->assertFalse( metadata_exists( 'term', $term->term_id, $meta_key ), 'The stored setting should be deleted.' );
		$this->assertSame( '', Terms\get_term_setting( $term, $setting ), 'The setting should be read as the default.' );
	}

	/**
	 * Data provider for:
	 * - test_term_default_not_stored
	 * - test_term_default_deletes_stored_setting
	 *
	 * @return array[] Test data.
	 */
	public function data_term_default_not_stored() {
		return array(
			'title'       => array( 'title' ),
			'description' => array( 'description' ),
			'noindex'     => array( 'noindex' ),
		);
	}

	/**
	 * Test a term given its taxonomy's template is left on the default.
	 *
	 * The template is the field's placeholder, so a term typed into agreement
	 * with its taxonomy stores nothing, as a post given its post type's title
	 * or description does.
	 *
	 * @dataProvider data_taxonomy_template_not_stored
	 *
	 * @param string $setting  Setting name.
	 * @param string $option   Setting of the taxonomy's templates.
	 * @param string $template The taxonomy's template.
	 */
	public function test_taxonomy_template_not_stored( $setting, $option, $template ) {
		$term     = $this->get_category();
		$meta_key = Terms\get_setting_meta_key( $setting );

		$this->set_settings( array( $option => array( 'category' => $template ) ) );

		update_term_meta( $term->term_id, $meta_key, $template );

		$this->assertFalse( metadata_exists( 'term', $term->term_id, $meta_key ), 'The taxonomy\'s template should not be stored.' );
		$this->assertSame( '', Terms\get_term_setting( $term, $setting ), 'The setting should be read as the default.' );
	}

	/**
	 * Test a term given its taxonomy's template deletes a stored value.
	 *
	 * @dataProvider data_taxonomy_template_not_stored
	 *
	 * @param string $setting  Setting name.
	 * @param string $option   Setting of the taxonomy's templates.
	 * @param string $template The taxonomy's template.
	 */
	public function test_taxonomy_template_deletes_stored_setting( $setting, $option, $template ) {
		$term     = $this->get_category();
		$meta_key = Terms\get_setting_meta_key( $setting );

		$this->set_settings( array( $option => array( 'category' => $template ) ) );

		update_term_meta( $term->term_id, $meta_key, 'Something of the term\'s own.' );
		update_term_meta( $term->term_id, $meta_key, $template );

		$this->assertFalse( metadata_exists( 'term', $term->term_id, $meta_key ), 'The stored setting should be deleted.' );
	}

	/**
	 * Test a term's own template is stored beside its taxonomy's.
	 *
	 * @dataProvider data_taxonomy_template_not_stored
	 *
	 * @param string $setting  Setting name.
	 * @param string $option   Setting of the taxonomy's templates.
	 * @param string $template The taxonomy's template.
	 */
	public function test_setting_unlike_the_taxonomy_template_stored( $setting, $option, $template ) {
		$term     = $this->get_category();
		$meta_key = Terms\get_setting_meta_key( $setting );
		$own      = $template . ' and the term\'s own.';

		$this->set_settings( array( $option => array( 'category' => $template ) ) );

		update_term_meta( $term->term_id, $meta_key, $own );

		$this->assertSame( $own, Terms\get_term_setting( $term, $setting ), 'The term\'s own template should be stored.' );
	}

	/**
	 * Test a template of another taxonomy is stored.
	 *
	 * Only the term's own taxonomy says what the term is given.
	 *
	 * @dataProvider data_taxonomy_template_not_stored
	 *
	 * @param string $setting  Setting name.
	 * @param string $option   Setting of the taxonomy's templates.
	 * @param string $template The taxonomy's template.
	 */
	public function test_another_taxonomys_template_stored( $setting, $option, $template ) {
		$term     = $this->get_category();
		$meta_key = Terms\get_setting_meta_key( $setting );

		$this->set_settings( array( $option => array( 'post_tag' => $template ) ) );

		update_term_meta( $term->term_id, $meta_key, $template );

		$this->assertSame( $template, Terms\get_term_setting( $term, $setting ), 'The template should be stored.' );
	}

	/**
	 * Data provider for:
	 * - test_taxonomy_template_not_stored
	 * - test_taxonomy_template_deletes_stored_setting
	 * - test_setting_unlike_the_taxonomy_template_stored
	 * - test_another_taxonomys_template_stored
	 *
	 * @return array[] Test data.
	 */
	public function data_taxonomy_template_not_stored() {
		return array(
			'title'       => array( 'title', 'taxonomy_titles', '%%term_title%% %%sep%% %%sitename%%' ),
			'description' => array( 'description', 'taxonomy_descriptions', 'Everything filed under %%term_title%%.' ),
		);
	}

	/**
	 * Test a post format term keeps a template of the taxonomy settings.
	 *
	 * Post formats are not covered by the taxonomy settings: their archives
	 * are titled and described by the archive settings, so the template of a
	 * taxonomy they are not says nothing about them.
	 */
	public function test_post_format_term_keeps_a_taxonomy_template() {
		$template = '%%term_title%% %%sep%% %%sitename%%';

		set_post_format( self::$ids['post'], 'aside' );
		$term = get_term_by( 'slug', 'post-format-aside', 'post_format' );

		$this->set_settings( array( 'taxonomy_titles' => array( 'post_format' => $template ) ) );

		update_term_meta( $term->term_id, self::TITLE_META_KEY, $template );

		$this->assertTrue( metadata_exists( 'term', $term->term_id, self::TITLE_META_KEY ), 'The meta should be stored.' );
	}

	/**
	 * Test the term fields show the taxonomy's templates as their placeholders.
	 *
	 * A term on its taxonomy's setting shows what its archive is given rather
	 * than an empty field.
	 *
	 * @dataProvider data_fields_show_the_taxonomy_templates
	 *
	 * @param string $screen The screen to render: add or edit.
	 */
	public function test_fields_show_the_taxonomy_templates( $screen ) {
		$title       = '%%term_title%% %%sep%% %%sitename%%';
		$description = 'Everything filed under %%term_title%%.';

		$this->set_settings(
			array(
				'taxonomy_titles'       => array( 'category' => $title ),
				'taxonomy_descriptions' => array( 'category' => $description ),
			)
		);

		$rendered = $this->get_rendered_term_fields( $screen );

		$this->assertStringContainsString( 'placeholder="' . esc_attr( $title ) . '"', $rendered, 'The title field should show the taxonomy\'s template.' );
		$this->assertStringContainsString( 'placeholder="' . esc_attr( $description ) . '"', $rendered, 'The description field should show the taxonomy\'s template.' );
	}

	/**
	 * Test the fields fall back to the plugin's own templates.
	 *
	 * A taxonomy without a template of its own titles and describes its terms
	 * with the plugin's defaults, so those are what the placeholders show.
	 *
	 * @dataProvider data_fields_show_the_taxonomy_templates
	 *
	 * @param string $screen The screen to render: add or edit.
	 */
	public function test_fields_without_a_taxonomy_template( $screen ) {
		$this->set_settings( array() );

		$rendered = $this->get_rendered_term_fields( $screen );

		$this->assertStringContainsString(
			'placeholder="' . esc_attr( Settings\get_taxonomy_title( 'category' ) ) . '"',
			$rendered,
			'The title field should show the default title template.'
		);
		$this->assertStringContainsString(
			'placeholder="' . esc_attr( Settings\get_taxonomy_description( 'category' ) ) . '"',
			$rendered,
			'The description field should show the default description template.'
		);
	}

	/**
	 * Data provider for:
	 * - test_fields_show_the_taxonomy_templates
	 * - test_fields_without_a_taxonomy_template
	 *
	 * @return array[] Test data.
	 */
	public function data_fields_show_the_taxonomy_templates() {
		return array(
			'the screen adding a term'  => array( 'add' ),
			'the screen editing a term' => array( 'edit' ),
		);
	}

	/**
	 * Test a term's own settings are the values of its fields.
	 */
	public function test_fields_hold_the_terms_own_settings() {
		$term = $this->get_category();

		$this->set_settings( array( 'taxonomy_titles' => array( 'category' => '%%term_title%%' ) ) );
		update_term_meta( $term->term_id, self::TITLE_META_KEY, 'The term\'s own title.' );
		update_term_meta( $term->term_id, self::DESCRIPTION_META_KEY, 'The term\'s own description.' );

		$rendered = $this->get_rendered_term_fields( 'edit' );

		$this->assertStringContainsString( 'value="The term&#039;s own title."', $rendered, 'The title field should hold the term\'s title.' );
		$this->assertStringContainsString( '>The term&#039;s own description.</textarea>', $rendered, 'The description field should hold the term\'s description.' );
		$this->assertStringContainsString( 'placeholder="%%term_title%%"', $rendered, 'The placeholder should still name the taxonomy\'s template.' );
	}

	/**
	 * Render the plugin's fields of a term screen.
	 *
	 * @param string $screen The screen to render: add or edit.
	 * @return string The rendered fields.
	 */
	public function get_rendered_term_fields( $screen ) {
		ob_start();

		if ( 'add' === $screen ) {
			Terms\render_add_fields( 'category' );
		} else {
			Terms\render_edit_fields( $this->get_category() );
		}

		return (string) ob_get_clean();
	}

	/**
	 * Test other term meta is stored as it is.
	 *
	 * The filter deleting the plugin's defaults is given every term meta.
	 */
	public function test_other_term_meta_stored() {
		$term = $this->get_category();

		update_term_meta( $term->term_id, 'vbs_other_meta', '' );

		$this->assertTrue( metadata_exists( 'term', $term->term_id, 'vbs_other_meta' ), 'The meta should be stored.' );
		$this->assertSame( '', get_term_meta( $term->term_id, 'vbs_other_meta', true ), 'The meta should be stored as it was given.' );
	}

	/**
	 * Test a term's title is used before its taxonomy's.
	 */
	public function test_term_title_before_taxonomy_title() {
		$this->set_settings( array( 'taxonomy_titles' => array( 'category' => 'The taxonomy title' ) ) );
		update_term_meta( self::$ids['category'], self::TITLE_META_KEY, 'The term title' );

		$this->go_to_category();

		$this->assertSame( 'The term title', wp_get_document_title() );
	}

	/**
	 * Test a term's title replaces its placeholders.
	 */
	public function test_term_title_placeholders() {
		update_term_meta( self::$ids['category'], self::TITLE_META_KEY, '%%term_title%% %%sep%% %%sitename%%' );

		$this->go_to_category();

		$this->assertSame( 'A Category - ' . get_bloginfo( 'name' ), wp_get_document_title() );
	}

	/**
	 * Test a taxonomy's title is used by a term with none of its own.
	 */
	public function test_taxonomy_title_without_a_term_title() {
		$this->set_settings( array( 'taxonomy_titles' => array( 'category' => 'The taxonomy title' ) ) );

		$this->go_to_category();

		$this->assertSame( 'The taxonomy title', wp_get_document_title() );
	}

	/**
	 * Test a term's description is used before its taxonomy's.
	 */
	public function test_term_description_before_taxonomy_description() {
		$this->set_settings( array( 'taxonomy_descriptions' => array( 'category' => 'The taxonomy description' ) ) );
		update_term_meta( self::$ids['category'], self::DESCRIPTION_META_KEY, 'The term description' );

		$this->go_to_category();

		$this->assertSame( array( 'The term description' ), $this->get_rendered_meta_descriptions() );
	}

	/**
	 * Test a term's description replaces its placeholders.
	 */
	public function test_term_description_placeholders() {
		update_term_meta( self::$ids['category'], self::DESCRIPTION_META_KEY, '%%term_title%%: %%term_description%%' );

		$this->go_to_category();

		$this->assertSame( array( 'A Category: The category description.' ), $this->get_rendered_meta_descriptions() );
	}

	/**
	 * Test the term's own WordPress description is used before the taxonomy's.
	 *
	 * The meta description the term was given on its screen outranks it, and
	 * it outranks the taxonomy's setting.
	 */
	public function test_term_description_before_taxonomy_setting() {
		$this->set_settings( array( 'taxonomy_descriptions' => array( 'category' => 'The taxonomy description' ) ) );

		$this->go_to_category();

		$this->assertSame( array( 'The category description.' ), $this->get_rendered_meta_descriptions() );
	}

	/**
	 * Test a taxonomy's description is used by a term with none of its own.
	 */
	public function test_taxonomy_description_without_a_term_description() {
		$this->set_settings( array( 'taxonomy_descriptions' => array( 'post_tag' => 'The taxonomy description' ) ) );

		$this->go_to( get_term_link( self::$ids['tag'] ) );
		$this->assertTrue( is_tag(), 'The request should be the tag archive.' );

		$this->assertSame( array( 'The taxonomy description' ), $this->get_rendered_meta_descriptions() );
	}

	/**
	 * Test a term's search engine visibility.
	 *
	 * @dataProvider data_term_robots
	 *
	 * @param array  $settings         The plugin's settings.
	 * @param string $stored           The term's stored setting, empty for none.
	 * @param bool   $expected_noindex Whether the archive should be noindexed.
	 */
	public function test_term_robots( $settings, $stored, $expected_noindex ) {
		$this->set_settings( $settings );

		if ( '' !== $stored ) {
			update_term_meta( self::$ids['category'], self::NOINDEX_META_KEY, $stored );
		}

		$this->go_to_category();

		$directives = $this->get_rendered_robots_directives();

		if ( $expected_noindex ) {
			$this->assertContains( 'noindex', $directives, 'The archive should be noindexed.' );
			$this->assertContains( 'follow', $directives, 'Links should be followed.' );
		} else {
			$this->assertNotContains( 'noindex', $directives, 'The archive should be indexed.' );
		}
	}

	/**
	 * Data provider for test_term_robots.
	 *
	 * @return array[] Test data.
	 */
	public function data_term_robots() {
		$noindexed = array( 'noindex_taxonomies' => array( 'category' ) );

		return array(
			'indexed by default'             => array( array(), '', false ),
			'taxonomy noindexed'             => array( $noindexed, '', true ),
			'taxonomy noindexed, term index' => array( $noindexed, 'index', false ),
			'term noindex'                   => array( array(), 'noindex', true ),
			'term index'                     => array( array(), 'index', false ),
			'another taxonomy noindexed'     => array( array( 'noindex_taxonomies' => array( 'post_tag' ) ), '', false ),
		);
	}

	/**
	 * Test the taxonomy setting does not noindex posts in the archive.
	 */
	public function test_taxonomy_noindex_does_not_apply_to_posts() {
		$this->set_settings( array( 'noindex_taxonomies' => array( 'category' ) ) );

		$this->go_to( get_permalink( self::$ids['post'] ) );

		$this->assertTrue( is_singular(), 'The request should be the post.' );
		$this->assertNotContains( 'noindex', $this->get_rendered_robots_directives(), 'The post should be indexed.' );
	}

	/**
	 * Test the site-wide "Discourage search engines" setting takes priority.
	 */
	public function test_discouraged_site_noindexes_an_indexed_term() {
		$this->set_option( 'blog_public', '0' );
		update_term_meta( self::$ids['category'], self::NOINDEX_META_KEY, 'index' );

		$this->go_to_category();

		$this->assertContains( 'noindex', $this->get_rendered_robots_directives(), 'The archive should be noindexed.' );
	}
}
