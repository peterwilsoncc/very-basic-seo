<?php
/**
 * Test the Yoast SEO migration commands.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\WPCLI;
use PWCC\VeryBasicSEO\WPCLI\Yoast;
use PWCC\VeryBasicSEO\WPCLI\Yoast\Meta;
use PWCC\VeryBasicSEO\WPCLI\Yoast\Settings as YoastSettings;
use PWCC\VeryBasicSEO\WPCLI\Yoast\Templates;

/**
 * Test the Yoast SEO migration commands.
 *
 * The commands themselves report through WP-CLI, which is not loaded by the
 * test suite, so what is tested here is everything they are made of: the
 * conversion of a template's placeholders, the map from Yoast SEO's options to
 * the plugin's settings, and the migration of one post, term or user.
 *
 * The command files are loaded by the test class rather than the plugin: the
 * plugin only loads them while WP-CLI is running.
 */
class Test_WPCLI_Yoast extends Test_Case {

	/**
	 * Fixture IDs, keyed by name.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Load the command files.
	 *
	 * @beforeClass
	 */
	public static function require_command_files() {
		require_once dirname( __DIR__, 3 ) . '/inc/wpcli/namespace.php';

		$directory = dirname( __DIR__, 3 ) . '/inc/wpcli/yoast';

		require_once $directory . '/namespace.php';
		require_once $directory . '/templates.php';
		require_once $directory . '/settings.php';
		require_once $directory . '/meta.php';
	}

	/**
	 * Register post types used by the test class.
	 *
	 * One post type with an archive of its own and one without, so the
	 * migration of the post type archive settings has both to work with.
	 */
	public function register_post_types() {
		register_post_type(
			'vbs_yoast_arch',
			array(
				'public'      => true,
				'has_archive' => 'vbs-yoast-archives',
			)
		);
		register_post_type(
			'vbs_yoast_other',
			array(
				'public'      => true,
				'has_archive' => 'vbs-yoast-others',
			)
		);
	}

	/**
	 * Create the shared fixtures.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory instance.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$ids['post']     = $factory->post->create( array( 'post_title' => 'A post' ) );
		self::$ids['category'] = $factory->term->create( array( 'taxonomy' => 'category' ) );
		self::$ids['user']     = $factory->user->create( array( 'role' => 'editor' ) );
	}

	/**
	 * Test a template's placeholders are converted.
	 *
	 * @dataProvider data_convert_template
	 *
	 * @param string   $template Yoast SEO's template.
	 * @param string   $context  Placeholder context the template is rendered in.
	 * @param string   $expected The template this plugin should store.
	 * @param string[] $dropped  Yoast SEO placeholders that should be dropped.
	 */
	public function test_convert_template( $template, $context, $expected, $dropped = array() ) {
		$converted = Templates\convert( $template, $context );

		$this->assertSame( $expected, $converted['template'], 'Unexpected converted template.' );
		$this->assertSameSets( $dropped, $converted['dropped'], 'Unexpected dropped placeholders.' );
	}

	/**
	 * Data provider for test_convert_template.
	 *
	 * @return array[] Test data.
	 */
	public function data_convert_template() {
		return array(
			'an empty template'           => array( '', 'post', '' ),
			'a template of plain text'    => array( 'Hello', 'post', 'Hello' ),
			'the placeholders shared'     => array(
				'%%title%% %%sep%% %%sitename%%',
				'post',
				'%%title%% %%sep%% %%sitename%%',
			),

			// Yoast SEO's `%%page%%` is `Page 2 of 5`, which this plugin calls `%%page_x_of_y%%`.
			'the page placeholder'        => array(
				'%%title%% %%page%% %%sep%% %%sitename%%',
				'post',
				'%%title%% %%page_x_of_y%% %%sep%% %%sitename%%',
			),
			'the bare page numbers'       => array(
				'Page %%pagenumber%% of %%pagetotal%%',
				'post',
				'Page of',
				array( 'pagenumber', 'pagetotal' ),
			),

			// Placeholders of another name.
			'an excerpt'                  => array( '%%excerpt_only%%', 'post', '%%excerpt%%' ),
			'a tag'                       => array( '%%tag%%', 'taxonomy', '%%term_title%%' ),
			'a category description'      => array( '%%category_description%%', 'taxonomy', '%%term_description%%' ),
			'an author biography'         => array( '%%user_description%%', 'author', '%%author_bio%%' ),

			// `%%archive_title%%` is whichever archive is being rendered.
			'an archive title, by date'   => array( '%%archive_title%%', 'date', '%%date%%' ),
			'an archive title, by author' => array( '%%archive_title%%', 'author', '%%author%%' ),
			'an archive title, of a type' => array( '%%archive_title%%', 'post_type_archive', '%%pt_plural%%' ),
			'an archive title, of a term' => array( '%%archive_title%%', 'taxonomy', '%%term_title%%' ),

			// `%%name%%` is the author, which this plugin only offers on an author archive.
			'an author name'              => array( '%%name%%', 'author', '%%author%%' ),
			'an author name out of place' => array( 'By %%name%%', 'post', 'By', array( 'name' ) ),

			// A placeholder this plugin has nothing for.
			'a focus keyword'             => array(
				'%%title%% %%focuskw%% %%sep%% %%sitename%%',
				'post',
				'%%title%% %%sep%% %%sitename%%',
				array( 'focuskw' ),
			),
			'an unknown placeholder'      => array( '%%nonsense%%', 'post', '', array( 'nonsense' ) ),
			'a custom field'              => array( '%%cf_colour%%', 'post', '', array( 'cf_colour' ) ),

			// A placeholder outside the template's own context.
			'a term title on a post'      => array( '%%term_title%%', 'post', '', array( 'term_title' ) ),
			'a date on a taxonomy'        => array( '%%date%%', 'taxonomy', '', array( 'date' ) ),

			// Dropping a placeholder should not leave a separator with nothing to separate.
			'a leading separator'         => array( '%%focuskw%% %%sep%% %%title%%', 'post', '%%title%%', array( 'focuskw' ) ),
			'a trailing separator'        => array( '%%title%% %%sep%% %%focuskw%%', 'post', '%%title%%', array( 'focuskw' ) ),
			'a doubled separator'         => array(
				'%%title%% %%sep%% %%focuskw%% %%sep%% %%sitename%%',
				'post',
				'%%title%% %%sep%% %%sitename%%',
				array( 'focuskw' ),
			),
			'nothing but separators'      => array( '%%sep%% %%sep%%', 'post', '' ),

			// A description is more than one line, a title is not.
			'the lines of a description'  => array(
				"%%excerpt%%\n%%focuskw%%\n%%sitename%%",
				'post',
				"%%excerpt%%\n%%sitename%%",
				array( 'focuskw' ),
			),
			'a placeholder in capitals'   => array( '%%TITLE%%', 'post', '%%title%%' ),
			'the home context'            => array(
				'%%sitename%% %%page%% %%sep%% %%sitedesc%%',
				'home',
				'%%sitename%% %%page_x_of_y%% %%sep%% %%sitedesc%%',
			),
			'a title on the home context' => array( '%%title%%', 'home', '', array( 'title' ) ),
			'a placeholder reported once' => array(
				'%%focuskw%% %%focuskw%%',
				'post',
				'',
				array( 'focuskw' ),
			),
		);
	}

	/**
	 * Test the separator a Yoast SEO separator option stands for.
	 *
	 * @dataProvider data_separator
	 *
	 * @param mixed  $name     The stored separator name.
	 * @param string $expected The separator this plugin should store.
	 */
	public function test_separator( $name, $expected ) {
		$this->assertSame( $expected, YoastSettings\get_separator( $name ) );
	}

	/**
	 * Data provider for test_separator.
	 *
	 * @return array[] Test data.
	 */
	public function data_separator() {
		return array(
			'a dash'                  => array( 'sc-dash', '-' ),
			'an en dash'              => array( 'sc-ndash', '–' ),
			'an em dash'              => array( 'sc-mdash', '—' ),
			'a bullet'                => array( 'sc-bull', '•' ),
			'a low asterisk'          => array( 'sc-smstar', '⋆' ),

			// Yoast SEO stores `>` under `sc-lt` and `<` under `sc-gt`.
			'the angle brackets'      => array( 'sc-lt', '>' ),
			'the other angle bracket' => array( 'sc-gt', '<' ),

			'an unknown name'         => array( 'sc-nonsense', '' ),
			'no name'                 => array( '', '' ),
			'a value that is not one' => array( null, '' ),
		);
	}

	/**
	 * Test every separator Yoast SEO offers is one this plugin offers.
	 */
	public function test_every_separator_is_offered() {
		$names = array( 'sc-dash', 'sc-ndash', 'sc-mdash', 'sc-colon', 'sc-middot', 'sc-bull', 'sc-star', 'sc-smstar', 'sc-pipe', 'sc-tilde', 'sc-laquo', 'sc-raquo', 'sc-lt', 'sc-gt' );

		$separators = array_map( 'PWCC\\VeryBasicSEO\\WPCLI\\Yoast\\Settings\\get_separator', $names );

		$this->assertSameSets( Settings\get_title_separators(), $separators );
	}

	/**
	 * Test the URL of an X profile Yoast SEO holds.
	 *
	 * @dataProvider data_x_url
	 *
	 * @param mixed  $handle   The stored handle.
	 * @param string $expected The URL this plugin should store.
	 */
	public function test_x_url( $handle, $expected ) {
		$this->assertSame( $expected, YoastSettings\get_x_url( $handle ) );
	}

	/**
	 * Data provider for test_x_url.
	 *
	 * @return array[] Test data.
	 */
	public function data_x_url() {
		return array(
			'a bare handle'       => array( 'example', 'https://x.com/example' ),
			'a handle with an at' => array( '@example', 'https://x.com/example' ),
			'a padded handle'     => array( '  @example  ', 'https://x.com/example' ),
			'a URL'               => array( 'https://x.com/example', 'https://x.com/example' ),
			'no handle'           => array( '', '' ),
			'a value that is not' => array( false, '' ),
		);
	}

	/**
	 * Test the site-wide settings built from Yoast SEO's options.
	 */
	public function test_build_settings() {
		$notices = array();

		$settings = YoastSettings\build(
			array(
				'separator'                 => 'sc-mdash',
				'title-home-wpseo'          => '%%sitename%% %%sep%% %%sitedesc%%',
				'metadesc-home-wpseo'       => 'About %%sitename%%',
				'company_or_person'         => 'person',
				'company_or_person_user_id' => self::$ids['user'],
				'person_logo_id'            => 7,
				'company_name'              => 'Example Co',
				'company_logo_id'           => 9,
				'title-post'                => '%%title%% %%sep%% %%sitename%%',
				'noindex-post'              => true,
				'schema-article-type-post'  => 'NewsArticle',
				'social-image-id-post'      => 11,
				'title-tax-category'        => '%%term_title%%',
				'noindex-tax-post_tag'      => true,
				'title-author-wpseo'        => 'By %%name%%',
				'noindex-archive-wpseo'     => true,
				'disable-post_format'       => true,
			),
			array(),
			$notices
		);

		$this->assertSame( '—', $settings['title_separator'], 'Unexpected separator.' );
		$this->assertSame( '%%sitename%% %%sep%% %%sitedesc%%', $settings['home_title'], 'Unexpected home title.' );
		$this->assertSame( 'About %%sitename%%', $settings['home_description'], 'Unexpected home description.' );
		$this->assertSame( 'person', $settings['site_represents'], 'Unexpected site representation.' );
		$this->assertSame( self::$ids['user'], $settings['person_user_id'], 'Unexpected represented user.' );
		$this->assertSame( 7, $settings['person_image'], 'Unexpected person image.' );
		$this->assertSame( 'Example Co', $settings['organization_name'], 'Unexpected organisation name.' );
		$this->assertSame( 9, $settings['organization_logo'], 'Unexpected organisation logo.' );

		$this->assertContains( 'post', $settings['noindex_post_types'], 'Posts should be hidden from search engines.' );
		$this->assertSame( '%%title%% %%sep%% %%sitename%%', $settings['post_type_titles']['post'], 'Unexpected post title template.' );
		$this->assertSame( 'NewsArticle', $settings['post_type_schema_types']['post'], 'Unexpected Schema.org type.' );
		$this->assertSame( 11, $settings['post_type_share_images']['post'], 'Unexpected share image.' );

		$this->assertSame( '%%term_title%%', $settings['taxonomy_titles']['category'], 'Unexpected category title template.' );
		$this->assertContains( 'post_tag', $settings['noindex_taxonomies'], 'Tags should be hidden from search engines.' );

		$this->assertSame( 'By %%author%%', $settings['archive_titles']['author'], 'Unexpected author archive title template.' );
		$this->assertTrue( $settings['noindex_date_archives'], 'Date archives should be hidden from search engines.' );
		$this->assertTrue( $settings['noindex_post_format_archives'], 'A disabled archive should be hidden from search engines.' );
	}

	/**
	 * Test a post type archive Yoast SEO hides is migrated.
	 *
	 * Yoast SEO hides a post type's archive apart from the post type itself,
	 * and so does this plugin, under `noindex_post_type_archives`.
	 */
	public function test_build_settings_hides_a_post_type_archive() {
		$notices = array();

		$settings = YoastSettings\build(
			array(
				'noindex-ptarchive-vbs_yoast_arch' => true,
				'title-ptarchive-vbs_yoast_arch'   => '%%pt_plural%% %%sep%% %%sitename%%',
			),
			array(),
			$notices
		);

		$this->assertContains( 'vbs_yoast_arch', $settings['noindex_post_type_archives'], 'The archive should be hidden from search engines.' );
		$this->assertNotContains( 'vbs_yoast_other', $settings['noindex_post_type_archives'], 'An archive Yoast SEO does not hide should be left alone.' );
		$this->assertNotContains( 'vbs_yoast_arch', $settings['noindex_post_types'], 'Hiding the archive should not hide the post type.' );
	}

	/**
	 * Test the sharing settings built from Yoast SEO's options.
	 */
	public function test_build_social_settings() {
		$notices = array();

		$settings = YoastSettings\build(
			array(),
			array(
				'opengraph'           => true,
				'twitter'             => false,
				'twitter_card_type'   => 'summary',
				'og_default_image_id' => 13,
				'facebook_site'       => 'https://facebook.com/example',
				'twitter_site'        => '@example',
				'mastodon_url'        => 'https://mastodon.social/@example',
				'other_social_urls'   => array( 'https://bsky.app/profile/example.com', 'https://example.net/elsewhere' ),
			),
			$notices
		);

		$this->assertTrue( $settings['opengraph'], 'Open Graph should be on.' );
		$this->assertFalse( $settings['twitter_cards'], 'Cards should be off.' );
		$this->assertSame( 'summary', $settings['twitter_card_type'], 'Unexpected card type.' );
		$this->assertSame( 13, $settings['default_share_image'], 'Unexpected default share image.' );

		$this->assertSameSetsWithIndex(
			array(
				'facebook' => 'https://facebook.com/example',
				'x'        => 'https://x.com/example',
				'mastodon' => 'https://mastodon.social/@example',
				'bluesky'  => 'https://bsky.app/profile/example.com',
			),
			$settings['social_profiles'],
			'Unexpected social profiles.'
		);

		$this->assertNotEmpty( $notices, 'The profile of no network should be reported.' );
	}

	/**
	 * Test the front page sharing values Yoast SEO holds are migrated.
	 *
	 * Yoast SEO writes them to `wpseo_titles`, and older versions wrote them
	 * to `wpseo_social`, so both are read and the newer location wins.
	 *
	 * @dataProvider data_build_social_migrates_front_page_sharing
	 *
	 * @param array  $titles   The `wpseo_titles` option.
	 * @param array  $social   The `wpseo_social` option.
	 * @param string $setting  Name of the setting the value should reach.
	 * @param mixed  $expected The value the setting should hold.
	 */
	public function test_build_social_migrates_front_page_sharing( $titles, $social, $setting, $expected ) {
		$notices = array();

		$settings = YoastSettings\build( $titles, $social, $notices );

		$this->assertSame( $expected, $settings[ $setting ], "Unexpected value for {$setting}." );
	}

	/**
	 * Data provider for test_build_social_migrates_front_page_sharing.
	 *
	 * @return array[] Test data.
	 */
	public function data_build_social_migrates_front_page_sharing() {
		return array(
			'title in wpseo_titles'        => array( array( 'open_graph_frontpage_title' => 'Shared %%sitename%%' ), array(), 'home_og_title', 'Shared %%sitename%%' ),
			'description in wpseo_titles'  => array( array( 'open_graph_frontpage_desc' => 'A description.' ), array(), 'home_og_description', 'A description.' ),
			'image in wpseo_titles'        => array( array( 'open_graph_frontpage_image_id' => 13 ), array(), 'home_share_image', 13 ),
			'legacy title in wpseo_social' => array( array(), array( 'og_frontpage_title' => 'Shared front page' ), 'home_og_title', 'Shared front page' ),
			'legacy image in wpseo_social' => array( array(), array( 'og_frontpage_image_id' => 13 ), 'home_share_image', 13 ),

			// The newer location wins where both hold a value.
			'both, the newer wins'         => array(
				array( 'open_graph_frontpage_title' => 'The newer one' ),
				array( 'og_frontpage_title' => 'The older one' ),
				'home_og_title',
				'The newer one',
			),

			// Nothing held is nothing migrated.
			'neither'                      => array( array(), array(), 'home_og_title', '' ),
			'neither, image'               => array( array(), array(), 'home_share_image', 0 ),
		);
	}

	/**
	 * Test the settings this plugin holds are kept unless the migration overwrites.
	 *
	 * @dataProvider data_merge_settings
	 *
	 * @param array $stored    The settings as they are stored.
	 * @param array $migrated  The settings built from Yoast SEO's.
	 * @param bool  $overwrite Whether to replace the settings this plugin holds.
	 * @param array $expected  The settings that should be stored.
	 */
	public function test_merge_settings( $stored, $migrated, $overwrite, $expected ) {
		$merged = YoastSettings\merge( $stored, $migrated, $overwrite );

		foreach ( $expected as $name => $value ) {
			$this->assertSame( $value, $merged[ $name ], "Unexpected value for {$name}." );
		}
	}

	/**
	 * Data provider for test_merge_settings.
	 *
	 * @return array[] Test data.
	 */
	public function data_merge_settings() {
		return array(
			'a setting this plugin has not been given' => array(
				array(),
				array( 'organization_name' => 'Example Co' ),
				false,
				array( 'organization_name' => 'Example Co' ),
			),
			'a setting this plugin holds'              => array(
				array( 'organization_name' => 'Mine' ),
				array( 'organization_name' => 'Example Co' ),
				false,
				array( 'organization_name' => 'Mine' ),
			),
			'a setting this plugin holds, overwritten' => array(
				array( 'organization_name' => 'Mine' ),
				array( 'organization_name' => 'Example Co' ),
				true,
				array( 'organization_name' => 'Example Co' ),
			),
			'one entry of a map'                       => array(
				array( 'post_type_titles' => array( 'post' => 'Mine' ) ),
				array(
					'post_type_titles' => array(
						'post' => 'Theirs',
						'page' => 'Theirs',
					),
				),
				false,
				array(
					'post_type_titles' => array(
						'post' => 'Mine',
						'page' => 'Theirs',
					),
				),
			),
			'a list this plugin holds'                 => array(
				array( 'noindex_post_types' => array( 'page' ) ),
				array( 'noindex_post_types' => array( 'post' ) ),
				false,
				array( 'noindex_post_types' => array( 'page' ) ),
			),
			'a list this plugin has not been given'    => array(
				array(),
				array( 'noindex_post_types' => array( 'post' ) ),
				false,
				array( 'noindex_post_types' => array( 'post' ) ),
			),
		);
	}

	/**
	 * Test one of Yoast SEO's stored values is converted.
	 *
	 * @dataProvider data_convert_value
	 *
	 * @param mixed  $value    The stored value.
	 * @param string $type     How the value is converted.
	 * @param mixed  $expected The value this plugin should store, null to store nothing.
	 */
	public function test_convert_value( $value, $type, $expected ) {
		$notices = array();

		$this->assertSame( $expected, Meta\convert( $value, $type, 'post', $notices ) );
	}

	/**
	 * Data provider for test_convert_value.
	 *
	 * @return array[] Test data.
	 */
	public function data_convert_value() {
		return array(
			'a template'                 => array( '%%title%%', 'template', '%%title%%' ),
			'an empty template'          => array( '', 'template', null ),
			'a template of nothing left' => array( '%%focuskw%%', 'template', null ),
			'an image'                   => array( '17', 'image', 17 ),
			'no image'                   => array( '0', 'image', null ),

			// Yoast SEO stores `1` for noindex, `2` for index and `0` for the post type's own setting.
			'a noindexed post'           => array( '1', 'noindex', true ),
			'an indexed post'            => array( '2', 'noindex', false ),
			'a post on its own default'  => array( '0', 'noindex', null ),
			'a post with no setting'     => array( '', 'noindex', null ),

			'a noindexed term'           => array( 'noindex', 'term_noindex', true ),
			'an indexed term'            => array( 'index', 'term_noindex', false ),
			'a term on its own default'  => array( 'default', 'term_noindex', null ),
		);
	}

	/**
	 * Test a post's own settings are migrated.
	 */
	public function test_migrate_post() {
		$post_id = self::$ids['post'];
		$notices = array();

		update_post_meta( $post_id, '_yoast_wpseo_title', '%%title%% %%focuskw%% %%sep%% %%sitename%%' );
		update_post_meta( $post_id, '_yoast_wpseo_metadesc', 'About %%title%%' );
		update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', '1' );
		update_post_meta( $post_id, '_yoast_wpseo_opengraph-title', 'Shared: %%title%%' );
		update_post_meta( $post_id, '_yoast_wpseo_opengraph-image-id', '17' );

		$result = Meta\migrate_post( $post_id, Meta\get_post_map(), false, false, $notices );

		$this->assertTrue( $result['migrated'], 'The post should have settings to migrate.' );
		$this->assertFalse( $result['kept'], 'The post should have no settings to keep.' );

		$this->assertSame( '%%title%% %%sep%% %%sitename%%', get_post_meta( $post_id, '_very_basic_seo_title', true ), 'Unexpected title template.' );
		$this->assertSame( 'About %%title%%', get_post_meta( $post_id, '_very_basic_seo_search_description', true ), 'Unexpected description template.' );
		$this->assertSame( 'noindex', get_post_meta( $post_id, self::NOINDEX_META_KEY, true ), 'The post should be noindexed.' );
		$this->assertSame( 'Shared: %%title%%', get_post_meta( $post_id, '_very_basic_seo_og_title', true ), 'Unexpected Open Graph title.' );
		$this->assertSame( '17', get_post_meta( $post_id, '_very_basic_seo_og_image', true ), 'Unexpected Open Graph image.' );
		$this->assertNotEmpty( $notices, 'The dropped placeholder should be reported.' );
	}

	/**
	 * Test a sharing image is migrated to a post that has none of its own.
	 *
	 * The sharing images are registered with a default of `0` rather than an
	 * empty string, so a post without one has a value to read even though it
	 * has no row of its own. The migration asks whether the row exists for
	 * that reason.
	 *
	 * The meta is registered again here: the test suite unregisters the
	 * plugin's meta keys between tests, which leaves nothing to return the
	 * default the test is about.
	 */
	public function test_migrate_post_migrates_an_unset_image() {
		Social\register_social_meta();

		$post_id  = self::$ids['post'];
		$meta_key = Social\get_setting_meta_key( 'og_image' );
		$notices  = array();

		$this->assertSame( 0, get_post_meta( $post_id, $meta_key, true ), 'A post without an image should read as the registered default.' );

		update_post_meta( $post_id, '_yoast_wpseo_opengraph-image-id', '17' );

		$result = Meta\migrate_post( $post_id, Meta\get_post_map(), false, false, $notices );

		$this->assertTrue( $result['migrated'], 'The image should be migrated.' );
		$this->assertFalse( $result['kept'], 'The post should have no settings to keep.' );
		$this->assertSame( '17', get_post_meta( $post_id, $meta_key, true ), 'Unexpected Open Graph image.' );
	}

	/**
	 * Test a dry run writes nothing to a post.
	 */
	public function test_migrate_post_dry_run() {
		$post_id = self::$ids['post'];
		$notices = array();

		update_post_meta( $post_id, '_yoast_wpseo_title', '%%title%%' );

		$result = Meta\migrate_post( $post_id, Meta\get_post_map(), true, false, $notices );

		$this->assertTrue( $result['migrated'], 'The post should have a setting to migrate.' );
		$this->assertSame( '', get_post_meta( $post_id, '_very_basic_seo_title', true ), 'Nothing should be written.' );
	}

	/**
	 * Test a post's own settings are kept unless the migration overwrites.
	 *
	 * @dataProvider data_migrate_post_overwrite
	 *
	 * @param bool   $overwrite Whether to replace the settings this plugin holds.
	 * @param string $expected  The template that should be stored.
	 * @param bool   $kept      Whether the post should report a kept setting.
	 */
	public function test_migrate_post_overwrite( $overwrite, $expected, $kept ) {
		$post_id = self::$ids['post'];
		$notices = array();

		update_post_meta( $post_id, '_yoast_wpseo_title', '%%title%% %%sep%% %%sitename%%' );
		update_post_meta( $post_id, '_very_basic_seo_title', 'Mine' );

		$result = Meta\migrate_post( $post_id, Meta\get_post_map(), false, $overwrite, $notices );

		$this->assertSame( $expected, get_post_meta( $post_id, '_very_basic_seo_title', true ), 'Unexpected title template.' );
		$this->assertSame( $kept, $result['kept'], 'Unexpected report of a kept setting.' );
	}

	/**
	 * Data provider for test_migrate_post_overwrite.
	 *
	 * @return array[] Test data.
	 */
	public function data_migrate_post_overwrite() {
		return array(
			'keeping what this plugin holds'   => array( false, 'Mine', true ),
			'replacing what this plugin holds' => array( true, '%%title%% %%sep%% %%sitename%%', false ),
		);
	}

	/**
	 * Test a term's own settings are migrated.
	 */
	public function test_migrate_term() {
		$term_id = self::$ids['category'];
		$notices = array();

		$result = Meta\migrate_term(
			$term_id,
			array(
				'wpseo_title'   => '%%term_title%% %%sep%% %%sitename%%',
				'wpseo_desc'    => 'All about %%term_title%%',
				'wpseo_noindex' => 'noindex',
			),
			Meta\get_term_map(),
			false,
			false,
			$notices
		);

		$this->assertTrue( $result['migrated'], 'The term should have settings to migrate.' );
		$this->assertSame( '%%term_title%% %%sep%% %%sitename%%', get_term_meta( $term_id, '_very_basic_seo_title', true ), 'Unexpected title template.' );
		$this->assertSame( 'All about %%term_title%%', get_term_meta( $term_id, '_very_basic_seo_search_description', true ), 'Unexpected description template.' );
		$this->assertSame( 'noindex', get_term_meta( $term_id, self::NOINDEX_META_KEY, true ), 'The term should be noindexed.' );
	}

	/**
	 * Test a term left on its taxonomy's settings stores nothing.
	 */
	public function test_migrate_term_on_its_defaults() {
		$term_id = self::$ids['category'];
		$notices = array();

		$result = Meta\migrate_term(
			$term_id,
			array(
				'wpseo_title'   => '',
				'wpseo_desc'    => '',
				'wpseo_noindex' => 'default',
			),
			Meta\get_term_map(),
			false,
			false,
			$notices
		);

		$this->assertFalse( $result['migrated'], 'The term should have nothing to migrate.' );
		$this->assertSame( '', get_term_meta( $term_id, '_very_basic_seo_title', true ), 'Nothing should be written.' );
		$this->assertSame( '', get_term_meta( $term_id, self::NOINDEX_META_KEY, true ), 'Nothing should be written.' );
	}

	/**
	 * Test a user's social profiles are migrated.
	 */
	public function test_migrate_user() {
		$user_id = self::$ids['user'];

		update_user_meta( $user_id, 'twitter', 'example' );
		update_user_meta( $user_id, 'facebook', 'https://facebook.com/example' );
		update_user_meta( $user_id, 'pinterest', 'https://pinterest.com/example' );

		$result = Meta\migrate_user( $user_id, Meta\get_user_map(), false, false );

		$this->assertTrue( $result['migrated'], 'The user should have profiles to migrate.' );
		$this->assertSame( 'https://x.com/example', get_user_meta( $user_id, 'very_basic_seo_x', true ), 'Unexpected X profile.' );
		$this->assertSame( 'https://facebook.com/example', get_user_meta( $user_id, 'very_basic_seo_facebook', true ), 'Unexpected Facebook profile.' );
		$this->assertSame( '', get_user_meta( $user_id, 'very_basic_seo_pinterest', true ), 'Pinterest is not one of the plugin\'s profiles.' );
	}

	/**
	 * Test the posts holding Yoast SEO settings are found.
	 */
	public function test_get_post_ids() {
		$post_id = self::$ids['post'];

		$this->assertSame( array(), Meta\get_post_ids(), 'No post should be found.' );

		update_post_meta( $post_id, '_yoast_wpseo_title', '%%title%%' );

		$this->assertSame( array( $post_id ), Meta\get_post_ids(), 'The post should be found.' );
	}

	/**
	 * Test a post holding only a canonical URL is found.
	 *
	 * The canonical URL is not migrated, as this plugin has no setting for it,
	 * but the post is counted so the migration can report it.
	 */
	public function test_get_post_ids_finds_a_canonical_url() {
		$post_id = self::$ids['post'];

		update_post_meta( $post_id, '_yoast_wpseo_canonical', 'https://example.com/' );

		$this->assertSame( array( $post_id ), Meta\get_post_ids() );
	}

	/**
	 * Test an empty setting does not count as a post to migrate.
	 */
	public function test_get_post_ids_ignores_empty_settings() {
		update_post_meta( self::$ids['post'], '_yoast_wpseo_title', '' );

		$this->assertSame( array(), Meta\get_post_ids() );
	}

	/**
	 * Test `drop` deletes Yoast SEO's meta of every kind of object.
	 *
	 * @dataProvider data_meta_tables
	 *
	 * @param string $type     Meta type, a key of `get_meta_tables()`.
	 * @param string $getter   Function reading the object's meta.
	 * @param string $setter   Function writing the object's meta.
	 * @param string $fixture  Name of the fixture the meta is written to.
	 * @param string $meta_key A Yoast SEO meta key of that kind.
	 */
	public function test_drop_deletes_meta( $type, $getter, $setter, $fixture, $meta_key ) {
		$object_id = self::$ids[ $fixture ];

		call_user_func( $setter, $object_id, $meta_key, 'a value' );
		call_user_func( $setter, $object_id, 'kept_by_another_plugin', 'a value' );

		Yoast\delete_meta_rows( $type, false );

		$this->assertSame( '', call_user_func( $getter, $object_id, $meta_key, true ), 'The Yoast SEO meta should be deleted.' );
		$this->assertSame( 'a value', call_user_func( $getter, $object_id, 'kept_by_another_plugin', true ), 'Other meta should be left alone.' );
	}

	/**
	 * Test a dry run of `drop` deletes no meta.
	 *
	 * @dataProvider data_meta_tables
	 *
	 * @param string $type     Meta type, a key of `get_meta_tables()`.
	 * @param string $getter   Function reading the object's meta.
	 * @param string $setter   Function writing the object's meta.
	 * @param string $fixture  Name of the fixture the meta is written to.
	 * @param string $meta_key A Yoast SEO meta key of that kind.
	 */
	public function test_drop_dry_run_deletes_no_meta( $type, $getter, $setter, $fixture, $meta_key ) {
		$object_id = self::$ids[ $fixture ];

		call_user_func( $setter, $object_id, $meta_key, 'a value' );

		Yoast\delete_meta_rows( $type, true );

		$this->assertSame( 'a value', call_user_func( $getter, $object_id, $meta_key, true ) );
	}

	/**
	 * Test `drop` clears the meta cache of the objects it deleted rows from.
	 *
	 * The rows are deleted with one query, which the object cache knows
	 * nothing about, so a reader would be served the deleted rows from cache.
	 *
	 * @dataProvider data_meta_tables
	 *
	 * @param string $type     Meta type, a key of `get_meta_tables()`.
	 * @param string $getter   Function reading the object's meta.
	 * @param string $setter   Function writing the object's meta.
	 * @param string $fixture  Name of the fixture the meta is written to.
	 * @param string $meta_key A Yoast SEO meta key of that kind.
	 * @param string $group    Cache group the rows are cached in.
	 */
	public function test_drop_clears_the_meta_cache( $type, $getter, $setter, $fixture, $meta_key, $group ) {
		$object_id = self::$ids[ $fixture ];

		call_user_func( $setter, $object_id, $meta_key, 'a value' );

		// Prime the cache, as a request reading the object would.
		call_user_func( $getter, $object_id, $meta_key, true );
		$this->assertNotFalse( wp_cache_get( $object_id, $group ), 'The meta cache should be primed.' );

		Yoast\delete_meta_rows( $type, false );

		$this->assertFalse( wp_cache_get( $object_id, $group ), 'The meta cache should be cleared.' );
	}

	/**
	 * Test `drop` bumps the objects' `last_changed` time once.
	 *
	 * @dataProvider data_meta_tables
	 *
	 * @param string $type     Meta type, a key of `get_meta_tables()`.
	 * @param string $getter   Function reading the object's meta.
	 * @param string $setter   Function writing the object's meta.
	 * @param string $fixture  Name of the fixture the meta is written to.
	 * @param string $meta_key A Yoast SEO meta key of that kind.
	 * @param string $group    Cache group the rows are cached in.
	 * @param string $bump     Cache group whose time the rows salt.
	 */
	public function test_drop_bumps_last_changed_once( $type, $getter, $setter, $fixture, $meta_key, $group, $bump ) {
		call_user_func( $setter, self::$ids[ $fixture ], $meta_key, 'a value' );

		$bumps = 0;

		add_action(
			'wp_cache_set_last_changed',
			static function ( $bumped ) use ( &$bumps, $bump ) {
				if ( $bumped === $bump ) {
					++$bumps;
				}
			}
		);

		Yoast\delete_meta_rows( $type, false );

		$this->assertSame( 1, $bumps, "The {$bump} time should be bumped once." );
	}

	/**
	 * Test a dry run of `drop` bumps no `last_changed` time.
	 *
	 * @dataProvider data_meta_tables
	 *
	 * @param string $type     Meta type, a key of `get_meta_tables()`.
	 * @param string $getter   Function reading the object's meta.
	 * @param string $setter   Function writing the object's meta.
	 * @param string $fixture  Name of the fixture the meta is written to.
	 * @param string $meta_key A Yoast SEO meta key of that kind.
	 * @param string $group    Cache group the rows are cached in.
	 * @param string $bump     Cache group whose time the rows salt.
	 */
	public function test_drop_dry_run_bumps_no_last_changed( $type, $getter, $setter, $fixture, $meta_key, $group, $bump ) {
		call_user_func( $setter, self::$ids[ $fixture ], $meta_key, 'a value' );

		$before = wp_cache_get_last_changed( $bump );

		Yoast\delete_meta_rows( $type, true );

		$this->assertSame( $before, wp_cache_get_last_changed( $bump ) );
	}

	/**
	 * Data provider for:
	 * - test_drop_deletes_meta
	 * - test_drop_dry_run_deletes_no_meta
	 * - test_drop_clears_the_meta_cache
	 * - test_drop_bumps_last_changed_once
	 * - test_drop_dry_run_bumps_no_last_changed
	 *
	 * @return array[] Test data.
	 */
	public function data_meta_tables() {
		return array(
			'post meta' => array( 'post', 'get_post_meta', 'update_post_meta', 'post', '_yoast_wpseo_title', 'post_meta', 'posts' ),
			'term meta' => array( 'term', 'get_term_meta', 'update_term_meta', 'category', '_yoast_wpseo_title', 'term_meta', 'terms' ),
			'user meta' => array( 'user', 'get_user_meta', 'update_user_meta', 'user', 'wpseo_title', 'user_meta', 'users' ),
		);
	}

	/**
	 * Test `drop` deletes the meta of every object, not just the first batch.
	 *
	 * The rows are read and deleted a batch of objects at a time, so that a
	 * site of any size is dropped in the same memory. The batch is walked by
	 * object ID: a cursor that skipped or repeated one would leave rows
	 * behind.
	 */
	public function test_drop_deletes_every_batch() {
		$post_ids = self::factory()->post->create_many( Yoast\BATCH_SIZE + 3 );

		foreach ( $post_ids as $post_id ) {
			update_post_meta( $post_id, '_yoast_wpseo_title', 'A title' );
		}

		Yoast\delete_meta_rows( 'post', false );

		$remaining = array_filter(
			$post_ids,
			static function ( $post_id ) {
				return '' !== get_post_meta( $post_id, '_yoast_wpseo_title', true );
			}
		);

		$this->assertSame( array(), array_values( $remaining ), 'Every post should have its Yoast SEO meta deleted.' );
	}

	/**
	 * Test the contact methods Yoast SEO shares with WordPress are kept.
	 *
	 * The social profile fields it adds to the user profile screen are
	 * ordinary contact methods, which a theme or another plugin may read.
	 */
	public function test_drop_keeps_the_contact_methods() {
		$user_id = self::$ids['user'];

		update_user_meta( $user_id, 'twitter', 'example' );
		update_user_meta( $user_id, 'facebook', 'https://facebook.com/example' );
		update_user_meta( $user_id, 'wpseo_title', 'A title' );

		Yoast\delete_meta_rows( 'user', false );

		$this->assertSame( 'example', get_user_meta( $user_id, 'twitter', true ), 'The X contact method should be kept.' );
		$this->assertSame( 'https://facebook.com/example', get_user_meta( $user_id, 'facebook', true ), 'The Facebook contact method should be kept.' );
		$this->assertSame( '', get_user_meta( $user_id, 'wpseo_title', true ), 'The Yoast SEO meta should be deleted.' );
	}

	/**
	 * Test a name is recognised as Yoast SEO's.
	 *
	 * @dataProvider data_is_yoast_option_name
	 *
	 * @param string $name     The option name.
	 * @param bool   $expected Whether the option is Yoast SEO's.
	 */
	public function test_is_yoast_option_name( $name, $expected ) {
		$this->assertSame( $expected, Yoast\is_yoast_option_name( $name ) );
	}

	/**
	 * Data provider for test_is_yoast_option_name.
	 *
	 * @return array[] Test data.
	 */
	public function data_is_yoast_option_name() {
		return array(
			'the titles option'      => array( 'wpseo_titles', true ),
			'a migration option'     => array( 'yoast_migrations_free', true ),
			'a transient'            => array( '_transient_wpseo_sitemap_cache', true ),
			'a transient timeout'    => array( '_transient_timeout_wpseo_sitemap_cache', true ),
			'a site transient'       => array( '_site_transient_wpseo_license', true ),
			'another plugin'         => array( 'wp_seo_framework', false ),
			'a core option'          => array( 'blogname', false ),
			'a transient of another' => array( '_transient_doing_cron', false ),
			'this plugin'            => array( 'very_basic_seo', false ),
			'a value that is not'    => array( null, false ),
		);
	}

	/**
	 * Test a meta write bumps its cache group's `last_changed` time.
	 *
	 * The behaviour the migration suspends. Asserted here so a change to
	 * WordPress's own hooks is caught: without it the tests below would pass
	 * whether the migration suspended anything or not.
	 *
	 * @dataProvider data_last_changed_groups
	 *
	 * @param string $group    Cache group whose time is bumped.
	 * @param string $callback Function that writes the meta.
	 * @param string $meta_key Meta key to write.
	 */
	public function test_a_meta_write_bumps_last_changed( $group, $callback, $meta_key ) {
		$before = wp_cache_get_last_changed( $group );

		call_user_func( $callback, $this->get_last_changed_object_id( $group ), $meta_key, 'a value' );

		$this->assertNotSame( $before, wp_cache_get_last_changed( $group ), "The {$group} time should be bumped." );
	}

	/**
	 * Test the migration does not bump `last_changed` as it writes.
	 *
	 * @dataProvider data_last_changed_groups
	 *
	 * @param string $group    Cache group whose time should not be bumped.
	 * @param string $callback Function that writes the meta.
	 * @param string $meta_key Meta key to write.
	 */
	public function test_suspend_last_changed( $group, $callback, $meta_key ) {
		WPCLI\suspend_last_changed();

		$before = wp_cache_get_last_changed( $group );

		call_user_func( $callback, $this->get_last_changed_object_id( $group ), $meta_key, 'a value' );

		$this->assertSame( $before, wp_cache_get_last_changed( $group ), "The {$group} time should not be bumped." );

		WPCLI\resume_last_changed();
	}

	/**
	 * Test the hooks are put back, and the group bumped once, when a run ends.
	 *
	 * @dataProvider data_last_changed_groups
	 *
	 * @param string $group    Cache group whose time should be bumped once.
	 * @param string $callback Function that writes the meta.
	 * @param string $meta_key Meta key to write.
	 */
	public function test_resume_last_changed( $group, $callback, $meta_key ) {
		$object_id = $this->get_last_changed_object_id( $group );

		WPCLI\suspend_last_changed();

		$before = wp_cache_get_last_changed( $group );

		call_user_func( $callback, $object_id, $meta_key, 'a value' );

		WPCLI\resume_last_changed( array( $group ) );

		$resumed = wp_cache_get_last_changed( $group );

		$this->assertNotSame( $before, $resumed, 'The time should be bumped when the run ends.' );

		// The hooks are back, so a write after the run bumps the time again.
		call_user_func( $callback, $object_id, $meta_key, 'another value' );

		$this->assertNotSame( $resumed, wp_cache_get_last_changed( $group ), 'The hooks should be put back.' );
	}

	/**
	 * Test a group a run did not write to is left as it was.
	 */
	public function test_resume_last_changed_leaves_other_groups() {
		WPCLI\suspend_last_changed();

		$terms = wp_cache_get_last_changed( 'terms' );
		$users = wp_cache_get_last_changed( 'users' );

		update_post_meta( self::$ids['post'], '_very_basic_seo_title', 'A title' );

		WPCLI\resume_last_changed( array( 'posts' ) );

		$this->assertSame( $terms, wp_cache_get_last_changed( 'terms' ), 'The terms time should be left alone.' );
		$this->assertSame( $users, wp_cache_get_last_changed( 'users' ), 'The users time should be left alone.' );
	}

	/**
	 * Data provider for:
	 * - test_a_meta_write_bumps_last_changed
	 * - test_suspend_last_changed
	 * - test_resume_last_changed
	 *
	 * @return array[] Test data.
	 */
	public function data_last_changed_groups() {
		return array(
			'posts' => array( 'posts', 'update_post_meta', '_very_basic_seo_title' ),
			'terms' => array( 'terms', 'update_term_meta', '_very_basic_seo_title' ),
			'users' => array( 'users', 'update_user_meta', 'very_basic_seo_x' ),
		);
	}

	/**
	 * Get the fixture a cache group's `last_changed` test writes meta to.
	 *
	 * @param string $group Cache group name.
	 * @return int The object ID.
	 */
	public function get_last_changed_object_id( $group ) {
		$ids = array(
			'posts' => 'post',
			'terms' => 'category',
			'users' => 'user',
		);

		return self::$ids[ $ids[ $group ] ];
	}

	/**
	 * Test the cache groups the steps of a run write to.
	 *
	 * @dataProvider data_written_cache_groups
	 *
	 * @param string[] $steps    The steps the run was asked for.
	 * @param string[] $expected The cache groups that should be bumped.
	 */
	public function test_written_cache_groups( $steps, $expected ) {
		$this->assertSameSets( $expected, Yoast\get_written_cache_groups( $steps ) );
	}

	/**
	 * Data provider for test_written_cache_groups.
	 *
	 * @return array[] Test data.
	 */
	public function data_written_cache_groups() {
		return array(
			'every step'           => array(
				array( 'settings', 'posts', 'terms', 'users', 'cron' ),
				array( 'posts', 'terms', 'users' ),
			),
			'the posts alone'      => array( array( 'posts' ), array( 'posts' ) ),
			'the settings alone'   => array( array( 'settings' ), array() ),
			'the cron tasks alone' => array( array( 'cron' ), array() ),
		);
	}

	/**
	 * Test a migration writes one meta row per setting and no more.
	 *
	 * A write is a cache invalidation on a site with a persistent object
	 * cache, so a run that writes what is already stored is a run that empties
	 * the cache for nothing.
	 */
	public function test_a_second_run_writes_nothing() {
		$post_id = self::$ids['post'];
		$notices = array();

		update_post_meta( $post_id, '_yoast_wpseo_title', '%%title%% %%sep%% %%sitename%%' );

		Meta\migrate_post( $post_id, Meta\get_post_map(), false, true, $notices );

		$writes = 0;

		add_action(
			'updated_post_meta',
			static function () use ( &$writes ) {
				++$writes;
			}
		);
		add_action(
			'added_post_meta',
			static function () use ( &$writes ) {
				++$writes;
			}
		);

		Meta\migrate_post( $post_id, Meta\get_post_map(), false, true, $notices );

		$this->assertSame( 0, $writes, 'A second run should write nothing.' );
	}

	/**
	 * Test every post setting is written to a meta key this plugin reads.
	 */
	public function test_post_map_writes_to_the_plugins_keys() {
		$keys = array_column( Meta\get_post_map(), 'key' );

		$expected = array(
			'_very_basic_seo_title',
			'_very_basic_seo_search_description',
			'_very_basic_seo_robots_noindex',
			'_very_basic_seo_og_title',
			'_very_basic_seo_og_description',
			'_very_basic_seo_og_image',
			'_very_basic_seo_twitter_title',
			'_very_basic_seo_twitter_description',
			'_very_basic_seo_twitter_image',
		);

		$this->assertSameSets( $expected, $keys );
	}

	/**
	 * Test every term setting is written to a meta key this plugin reads.
	 */
	public function test_term_map_writes_to_the_plugins_keys() {
		$keys = array_column( Meta\get_term_map(), 'key' );

		$expected = array(
			'_very_basic_seo_title',
			'_very_basic_seo_search_description',
			'_very_basic_seo_robots_noindex',
		);

		$this->assertSameSets( $expected, $keys );
	}

	/**
	 * Test every user profile is one this plugin offers.
	 */
	public function test_user_map_names_the_plugins_profiles() {
		$profiles = array_values( Meta\get_user_map() );

		$this->assertSameSets( array_intersect( $profiles, \PWCC\VeryBasicSEO\Social\Networks\get_profile_names() ), $profiles );
	}

	/**
	 * Test the per type breakdown a migration reports.
	 *
	 * @dataProvider data_format_breakdown
	 *
	 * @param array  $by_type  Number of objects of each type, keyed by type name.
	 * @param string $expected The breakdown.
	 */
	public function test_format_breakdown( $by_type, $expected ) {
		$this->assertSame( $expected, Meta\format_breakdown( $by_type ) );
	}

	/**
	 * Data provider for test_format_breakdown.
	 *
	 * @return array[] Test data.
	 */
	public function data_format_breakdown() {
		return array(
			'nothing migrated'  => array( array(), '' ),
			'one type'          => array( array( 'post' => 123 ), '' ),
			'the largest first' => array(
				array(
					'page'      => 14,
					'post'      => 104,
					'shortnote' => 5,
				),
				' (104 post, 14 page, 5 shortnote)',
			),
			'a size shared'     => array(
				array(
					'post' => 3,
					'page' => 3,
				),
				' (3 page, 3 post)',
			),
			'an unknown type'   => array(
				array(
					'post'    => 2,
					'unknown' => 7,
				),
				' (7 unknown, 2 post)',
			),
		);
	}
}
