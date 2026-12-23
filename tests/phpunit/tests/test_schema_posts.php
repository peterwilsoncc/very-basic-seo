<?php
/**
 * Test the structured data of a post.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Schema;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\Titles;
use PWCC\VeryBasicSEO\Settings;

/**
 * Test the structured data of a post.
 *
 * A singular request is described by a `WebPage` node, an `Article` where the
 * post is one, an `ImageObject` where it leads with a picture, and a `Person`
 * for its author beside the nodes describing the site.
 */
class Test_Schema_Posts extends Test_Case {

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
				'user_login'   => 'tsp-author',
				'display_name' => 'An Author',
				'description'  => 'The author biography.',
			)
		);

		self::$ids['owner'] = $factory->user->create(
			array(
				'role'         => 'administrator',
				'user_login'   => 'tsp-owner',
				'display_name' => 'The Owner',
			)
		);

		self::$ids['image'] = $factory->attachment->create_object(
			'featured.png',
			0,
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => 'featured.png',
			)
		);

		wp_update_attachment_metadata(
			self::$ids['image'],
			array(
				'file'   => 'featured.png',
				'width'  => 1200,
				'height' => 630,
			)
		);

		update_post_meta( self::$ids['image'], '_wp_attachment_image_alt', 'The featured image.' );

		self::$ids['category'] = $factory->category->create( array( 'name' => 'Code' ) );
		self::$ids['tag']      = $factory->tag->create( array( 'name' => 'Plugins' ) );

		self::$ids['post'] = $factory->post->create(
			array(
				'post_title'    => 'A post & its title',
				'post_name'     => 'tsp-post',
				'post_author'   => self::$ids['author'],
				'post_date'     => '2025-06-15 10:00:00',
				'post_date_gmt' => '2025-06-15 00:00:00',
				'post_category' => array( self::$ids['category'] ),
				'tags_input'    => array( 'Plugins' ),
			)
		);

		self::$ids['split'] = $factory->post->create(
			array(
				'post_title'   => 'A post in two parts',
				'post_name'    => 'tsp-split',
				'post_author'  => self::$ids['author'],
				'post_content' => "The first page.\n<!--nextpage-->\nThe second page.",
			)
		);

		self::$ids['page'] = $factory->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'A page',
				'post_name'   => 'tsp-page',
				'post_author' => self::$ids['author'],
			)
		);
	}

	/**
	 * Register the user meta the tests read.
	 */
	public function register_post_types() {
		Social\UserAccounts\register_user_meta();
		Schema\register_schema_meta();
	}

	/**
	 * Set up each test.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_option( 'blogname', 'A Site' );
		$this->set_option( 'blogdescription', 'The site tagline.' );
	}

	/**
	 * Request a post and return the graph rendered in its head.
	 *
	 * @param string $fixture Optional. Name of the fixture to request. Default post.
	 * @return array|null The decoded graph, null when none is rendered.
	 */
	public function get_post_graph( $fixture = 'post' ) {
		return $this->get_graph( wp_make_link_relative( get_permalink( self::$ids[ $fixture ] ) ) );
	}

	/**
	 * Test a post is described as an article.
	 */
	public function test_article_node() {
		$article = $this->get_node( $this->get_post_graph(), 'BlogPosting' );
		$url     = get_permalink( self::$ids['post'] );

		$this->assertSame( $url . '#article', $article['@id'], 'The article is identified by the page it is read on.' );
		$this->assertSame( 'A post & its title', $article['headline'], 'The headline is the title of the post.' );
		$this->assertSame( '2025-06-15T00:00:00+00:00', $article['datePublished'] );
		$this->assertSame( get_bloginfo( 'language' ), $article['inLanguage'] );
	}

	/**
	 * Test an article refers to the page, the author and the publisher.
	 */
	public function test_article_references() {
		$graph   = $this->get_post_graph();
		$article = $this->get_node( $graph, 'BlogPosting' );
		$url     = get_permalink( self::$ids['post'] );

		$this->assertSame( $url, $article['isPartOf']['@id'], 'The article is part of the page it is read on.' );
		$this->assertSame( $url, $article['mainEntityOfPage']['@id'] );
		$this->assertSame( $this->get_node( $graph, 'Person' )['@id'], $article['author']['@id'] );
		$this->assertSame( $this->get_node( $graph, 'Organization' )['@id'], $article['publisher']['@id'] );
	}

	/**
	 * Test an article is filed under its terms.
	 */
	public function test_article_terms() {
		$article = $this->get_node( $this->get_post_graph(), 'BlogPosting' );

		$this->assertSameSets( array( 'Plugins' ), $article['keywords'], 'The tags are the keywords.' );
		$this->assertSameSets( array( 'Code' ), $article['articleSection'], 'The categories are the sections.' );
	}

	/**
	 * Test a post that has not been changed is not described as changed.
	 */
	public function test_article_is_not_modified() {
		$article = $this->get_node( $this->get_post_graph(), 'BlogPosting' );

		$this->assertArrayNotHasKey( 'dateModified', $article );
	}

	/**
	 * Test a post that has been changed says when.
	 */
	public function test_article_modified() {
		global $wpdb;

		/*
		 * Set directly: `wp_update_post()` records the moment of the edit,
		 * which is now, whatever the post is given.
		 */
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => '2026-01-20 10:00:00',
				'post_modified_gmt' => '2026-01-20 00:00:00',
			),
			array( 'ID' => self::$ids['post'] )
		);
		clean_post_cache( self::$ids['post'] );

		$graph   = $this->get_post_graph();
		$article = $this->get_node( $graph, 'BlogPosting' );

		$this->assertSame( '2026-01-20T00:00:00+00:00', $article['dateModified'] );
		$this->assertSame( '2026-01-20T00:00:00+00:00', $this->get_node( $graph, 'WebPage' )['dateModified'] );
	}

	/**
	 * Test a page is not described as an article.
	 */
	public function test_page_is_not_an_article() {
		$graph = $this->get_post_graph( 'page' );

		$this->assertNull( $this->get_node( $graph, 'BlogPosting' ), 'A page is not something written on a date.' );
		$this->assertNotNull( $this->get_node( $graph, 'WebPage' ), 'A page is still described as a page.' );
	}

	/**
	 * Test the type a post is described as can be filtered.
	 */
	public function test_article_type_filter() {
		add_filter(
			'very_basic_seo_schema_article_type',
			static function () {
				return 'NewsArticle';
			}
		);

		$this->assertNotNull( $this->get_node( $this->get_post_graph(), 'NewsArticle' ) );
	}

	/**
	 * Test a post can be described as no article at all.
	 */
	public function test_article_type_filtered_away() {
		add_filter( 'very_basic_seo_schema_article_type', '__return_false' );

		$this->assertNull( $this->get_node( $this->get_post_graph(), 'BlogPosting' ) );
	}

	/**
	 * Test the type a post type is described as can be set.
	 *
	 * @dataProvider data_post_type_schema_types
	 *
	 * @param string      $setting  Type the post type is set to.
	 * @param string|null $expected Type of the node describing the post, null for none.
	 */
	public function test_post_type_schema_types( $setting, $expected ) {
		$this->set_settings( array( 'post_type_schema_types' => array( 'post' => $setting ) ) );

		$graph = $this->get_post_graph();
		$types = array_column( $graph['@graph'], '@type' );

		if ( null === $expected ) {
			$this->assertSameSets( array( 'WebPage', 'WebSite', 'Organization', 'Person' ), $types, 'A post described as a web page is described by the page alone.' );
			return;
		}

		$this->assertContains( $expected, $types );
	}

	/**
	 * Data provider for test_post_type_schema_types.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_type_schema_types() {
		return array(
			'a blog entry' => array( 'BlogPosting', 'BlogPosting' ),
			'an article'   => array( 'Article', 'Article' ),
			'a web page'   => array( 'WebPage', null ),
		);
	}

	/**
	 * Test a post overrides the setting of its post type.
	 *
	 * @dataProvider data_post_overrides
	 *
	 * @param string      $fixture  Name of the fixture to request.
	 * @param string      $override Type the post is set to.
	 * @param string|null $expected Type of the node describing the post, null for none.
	 */
	public function test_post_overrides( $fixture, $override, $expected ) {
		update_post_meta( self::$ids[ $fixture ], Schema\POST_META_KEY, $override );

		$graph = $this->get_post_graph( $fixture );
		$types = array_column( $graph['@graph'], '@type' );

		if ( null === $expected ) {
			$this->assertNotContains( 'BlogPosting', $types );
			$this->assertNotContains( 'Article', $types );
			return;
		}

		$this->assertContains( $expected, $types );
	}

	/**
	 * Data provider for test_post_overrides.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_overrides() {
		return array(
			'a post that is news'        => array( 'post', 'NewsArticle', 'NewsArticle' ),
			'a post that is a page'      => array( 'post', 'WebPage', null ),
			'a page that is a blog post' => array( 'page', 'BlogPosting', 'BlogPosting' ),
		);
	}

	/**
	 * Test a post overriding nothing follows its post type.
	 */
	public function test_post_without_an_override() {
		$this->assertSame( '', Schema\get_post_setting( self::$ids['post'] ) );
		$this->assertSame( 'BlogPosting', Schema\get_post_schema_type( self::$ids['post'] ) );
	}

	/**
	 * Test a post is not stored as a type it can not be described as.
	 */
	public function test_post_override_that_is_not_a_type() {
		update_post_meta( self::$ids['post'], Schema\POST_META_KEY, 'Recipe' );

		$this->assertSame( '', Schema\get_post_setting( self::$ids['post'] ) );
		$this->assertSame( 'BlogPosting', Schema\get_post_schema_type( self::$ids['post'] ) );
	}

	/**
	 * Test a post overriding nothing stores nothing.
	 */
	public function test_post_override_is_not_stored_when_empty() {
		update_post_meta( self::$ids['post'], Schema\POST_META_KEY, 'Article' );
		update_post_meta( self::$ids['post'], Schema\POST_META_KEY, '' );

		$this->assertFalse( metadata_exists( 'post', self::$ids['post'], Schema\POST_META_KEY ) );
	}

	/**
	 * Test a hierarchical post type is a web page by default.
	 */
	public function test_hierarchical_post_type_default() {
		$this->assertSame( 'WebPage', Settings\get_post_type_schema_type( 'page' ) );
	}

	/**
	 * Test a post type that is not hierarchical is a blog entry by default.
	 */
	public function test_non_hierarchical_post_type_default() {
		$this->assertSame( 'BlogPosting', Settings\get_post_type_schema_type( 'post' ) );
	}

	/**
	 * Test a post type the plugin does not manage is a web page by default.
	 */
	public function test_unsupported_post_type_default() {
		$this->assertSame( 'WebPage', Settings\get_post_type_schema_type( 'attachment' ) );
	}

	/**
	 * Test the page a post is read on.
	 */
	public function test_page_node() {
		$page = $this->get_node( $this->get_post_graph(), 'WebPage' );
		$url  = get_permalink( self::$ids['post'] );

		$this->assertSame( $url, $page['@id'], 'A page is identified by its own URL.' );
		$this->assertSame( $url, $page['url'] );
		$this->assertSame( 'A post & its title - ' . get_bloginfo( 'name' ), $page['name'], 'The page should be named by its title as plain text.' );
		$this->assertSame( '2025-06-15T00:00:00+00:00', $page['datePublished'] );
		$this->assertArrayNotHasKey( 'about', $page, 'A post is about its own subject, not the site owner.' );
	}

	/**
	 * Test the page a post is read on refers to its author.
	 */
	public function test_page_author() {
		$graph = $this->get_post_graph();

		$this->assertSame(
			$this->get_node( $graph, 'Person' )['@id'],
			$this->get_node( $graph, 'WebPage' )['author']['@id']
		);
	}

	/**
	 * Test the author of a post is described by their profile.
	 */
	public function test_author_node() {
		update_user_meta( self::$ids['author'], 'very_basic_seo_mastodon', 'https://mastodon.example/@author' );

		$person = $this->get_node( $this->get_post_graph(), 'Person' );

		$this->assertSame( get_author_posts_url( self::$ids['author'] ) . '#person', $person['@id'], 'An author is identified by their archive.' );
		$this->assertSame( get_author_posts_url( self::$ids['author'] ), $person['url'] );
		$this->assertSame( 'An Author', $person['name'] );
		$this->assertSame( 'The author biography.', $person['description'] );
		$this->assertSameSets( array( 'https://mastodon.example/@author' ), $person['sameAs'] );
	}

	/**
	 * Test an author is not described by the site's own social profiles.
	 */
	public function test_author_without_profiles() {
		$this->set_settings(
			array(
				'social_profiles' => array( 'mastodon' => 'https://mastodon.example/@site' ),
			)
		);

		$person = $this->get_node( $this->get_post_graph(), 'Person' );

		$this->assertArrayNotHasKey( 'sameAs', $person, 'The site accounts are not the author\'s.' );
	}

	/**
	 * Test an author who represents the site is described once.
	 */
	public function test_author_representing_the_site() {
		wp_update_post(
			array(
				'ID'          => self::$ids['post'],
				'post_author' => self::$ids['owner'],
			)
		);

		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['owner'],
			)
		);

		$graph   = $this->get_post_graph();
		$people  = $this->get_nodes( $graph, 'Person' );
		$article = $this->get_node( $graph, 'BlogPosting' );

		$this->assertCount( 1, $people, 'The author and the site owner are one person.' );
		$this->assertSame( home_url( '/' ) . '#person', $people[0]['@id'], 'They are identified by the site they own.' );
		$this->assertSame( $people[0]['@id'], $article['author']['@id'] );
		$this->assertSame( $people[0]['@id'], $article['publisher']['@id'] );
	}

	/**
	 * Test a post with no author is described without one.
	 */
	public function test_post_type_without_an_author() {
		remove_post_type_support( 'post', 'author' );

		$graph = $this->get_post_graph();

		$this->assertNull( $this->get_node( $graph, 'Person' ) );
		$this->assertArrayNotHasKey( 'author', $this->get_node( $graph, 'BlogPosting' ) );
		$this->assertArrayNotHasKey( 'author', $this->get_node( $graph, 'WebPage' ) );
	}

	/**
	 * Test the picture a post leads with.
	 */
	public function test_primary_image() {
		set_post_thumbnail( self::$ids['post'], self::$ids['image'] );

		$graph = $this->get_post_graph();
		$image = $this->get_node( $graph, 'ImageObject' );
		$url   = wp_get_attachment_image_url( self::$ids['image'], 'full' );

		$this->assertSame( get_permalink( self::$ids['post'] ) . '#primaryimage', $image['@id'] );
		$this->assertSame( $url, $image['url'] );
		$this->assertSame( 1200, $image['width'] );
		$this->assertSame( 'The featured image.', $image['caption'] );

		$page    = $this->get_node( $graph, 'WebPage' );
		$article = $this->get_node( $graph, 'BlogPosting' );

		$this->assertSame( $image['@id'], $page['primaryImageOfPage']['@id'] );
		$this->assertSame( $image['@id'], $page['image']['@id'] );
		$this->assertSame( $url, $page['thumbnailUrl'] );
		$this->assertSame( $image['@id'], $article['image']['@id'] );
		$this->assertSame( $url, $article['thumbnailUrl'] );
	}

	/**
	 * Test a post without a featured image is described without one.
	 */
	public function test_without_a_primary_image() {
		$graph = $this->get_post_graph();

		$this->assertNull( $this->get_node( $graph, 'ImageObject' ) );
		$this->assertArrayNotHasKey( 'primaryImageOfPage', $this->get_node( $graph, 'WebPage' ) );
		$this->assertArrayNotHasKey( 'image', $this->get_node( $graph, 'BlogPosting' ) );
	}

	/**
	 * Test a post whose featured image is gone is described without one.
	 *
	 * A post keeps its featured image ID when the file leaves the media
	 * library, and a reference to a node the graph does not carry says less
	 * than no reference at all.
	 */
	public function test_primary_image_that_is_gone() {
		set_post_thumbnail( self::$ids['post'], self::$ids['image'] );
		wp_delete_attachment( self::$ids['image'], true );

		$graph = $this->get_post_graph();

		$this->assertNull( $this->get_node( $graph, 'ImageObject' ) );
		$this->assertArrayNotHasKey( 'primaryImageOfPage', $this->get_node( $graph, 'WebPage' ) );
		$this->assertArrayNotHasKey( 'image', $this->get_node( $graph, 'WebPage' ) );
		$this->assertArrayNotHasKey( 'thumbnailUrl', $this->get_node( $graph, 'WebPage' ) );
		$this->assertArrayNotHasKey( 'image', $this->get_node( $graph, 'BlogPosting' ) );
		$this->assertArrayNotHasKey( 'thumbnailUrl', $this->get_node( $graph, 'BlogPosting' ) );
	}

	/**
	 * Test the first page of a post split by page breaks describes it.
	 */
	public function test_first_page_of_a_split_post() {
		$graph = $this->get_post_graph( 'split' );

		$this->assertNotNull( $this->get_node( $graph, 'BlogPosting' ) );
		$this->assertSame( get_permalink( self::$ids['split'] ), $this->get_node( $graph, 'WebPage' )['@id'] );
	}

	/**
	 * Test a later page of a split post is described as a page alone.
	 *
	 * The post is one article, so describing it again under the second
	 * page's ID would have two nodes claim to be the same writing.
	 */
	public function test_later_page_of_a_split_post() {
		$path  = add_query_arg( 'page', 2, wp_make_link_relative( get_permalink( self::$ids['split'] ) ) );
		$graph = $this->get_graph( $path );

		$this->assertNull( $this->get_node( $graph, 'BlogPosting' ), 'The article is described on its first page alone.' );

		$page = $this->get_node( $graph, 'WebPage' );

		$this->assertNotNull( $page, 'The page is still a page of the site.' );
		$this->assertSame( wp_get_canonical_url(), $page['@id'], 'The page is identified by its own canonical URL.' );
		$this->assertSame( Titles\clean_title( wp_get_document_title() ), $page['name'] );
		$this->assertNotNull( $this->get_node( $graph, 'WebSite' ), 'The site is described beside it.' );
	}

	/**
	 * Test a post whose content needs a password is not described.
	 *
	 * The graph describes a page to a consumer that cannot read it.
	 */
	public function test_password_protected_post() {
		wp_update_post(
			array(
				'ID'            => self::$ids['post'],
				'post_password' => 'enter',
			)
		);

		$this->assertNull( $this->get_post_graph() );
	}

	/**
	 * Test a post search engines are asked to ignore is not described.
	 */
	public function test_noindexed_post() {
		$this->set_settings( array( 'noindex_post_types' => array( 'post' ) ) );

		$this->assertNull( $this->get_post_graph() );
	}

	/**
	 * Test the site is described beside the post.
	 */
	public function test_site_nodes() {
		$graph = $this->get_post_graph();

		$this->assertSame( home_url( '/' ) . '#website', $this->get_node( $graph, 'WebSite' )['@id'] );
		$this->assertSame( home_url( '/' ) . '#organization', $this->get_node( $graph, 'Organization' )['@id'] );
	}
}
