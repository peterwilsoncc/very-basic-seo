<?php
/**
 * Test the structured data of an archive.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Titles;

/**
 * Test the structured data of an archive.
 *
 * An archive listing the site's posts is a `CollectionPage`, described beside
 * the nodes describing the site. An author's archive is a `ProfilePage`,
 * which is `mainEntity` the person whose archive it is.
 */
class Test_Schema_Archives extends Test_Case {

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
				'user_login'   => 'tsa-author',
				'display_name' => 'An Author',
				'description'  => 'The author biography.',
			)
		);

		self::$ids['category'] = $factory->category->create(
			array(
				'name'        => 'A category',
				'slug'        => 'tsa-category',
				'description' => 'The category description.',
			)
		);

		self::$ids['tag'] = $factory->tag->create(
			array(
				'name' => 'A tag',
				'slug' => 'tsa-tag',
			)
		);

		self::$ids['post'] = $factory->post->create(
			array(
				'post_title'    => 'A post',
				'post_name'     => 'tsa-post',
				'post_date'     => '2025-06-15 10:00:00',
				'post_date_gmt' => '2025-06-15 00:00:00',
				'post_author'   => self::$ids['author'],
				'post_category' => array( self::$ids['category'] ),
				'tags_input'    => array( 'A tag' ),
			)
		);

		self::$ids['static_front'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'A front page',
				'post_name'  => 'tsa-front',
			)
		);

		self::$ids['blog'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'The blog',
				'post_name'  => 'tsa-blog',
			)
		);
	}

	/**
	 * Set up each test.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_option( 'blogname', 'A Site' );
		$this->set_option( 'blogdescription', 'The site tagline.' );
		$this->set_context( array( 'permalinks' => 'pretty' ) );
	}

	/**
	 * Test an archive is described as a collection of the site's posts.
	 *
	 * @dataProvider data_archive_is_a_collection
	 *
	 * @param string $path Path to request.
	 */
	public function test_archive_is_a_collection( $path ) {
		$graph = $this->get_graph( $path );

		$this->assertNotNull( $graph, 'The archive should be described.' );

		$page = $this->get_node( $graph, 'CollectionPage' );

		$this->assertNotNull( $page, 'An archive lists the site\'s posts.' );
		$this->assertSame( home_url( $path ), $page['@id'], 'The archive is identified by its own URL.' );
		$this->assertSame( home_url( $path ), $page['url'] );
		$this->assertSame( Titles\clean_title( wp_get_document_title() ), $page['name'] );
		$this->assertSame( get_bloginfo( 'language' ), $page['inLanguage'] );
	}

	/**
	 * Data provider for test_archive_is_a_collection.
	 *
	 * @return array[] Test data.
	 */
	public function data_archive_is_a_collection() {
		return array(
			'a category' => array( '/category/tsa-category/' ),
			'a tag'      => array( '/tag/tsa-tag/' ),
			'a month'    => array( '/2025/06/' ),
			'a year'     => array( '/2025/' ),
		);
	}

	/**
	 * Test an archive is part of the site and is not about its owner.
	 */
	public function test_archive_references() {
		$graph = $this->get_graph( '/category/tsa-category/' );
		$page  = $this->get_node( $graph, 'CollectionPage' );

		$this->assertSame( $this->get_node( $graph, 'WebSite' )['@id'], $page['isPartOf']['@id'] );
		$this->assertArrayNotHasKey( 'about', $page, 'An archive is about its own posts, not the site owner.' );
		$this->assertNotNull( $this->get_node( $graph, 'Organization' ), 'The site is described beside the archive.' );
	}

	/**
	 * Test an archive carries the description the plugin renders for it.
	 */
	public function test_archive_description() {
		$page = $this->get_node( $this->get_graph( '/category/tsa-category/' ), 'CollectionPage' );

		$this->assertSame( 'The category description.', $page['description'] );
	}

	/**
	 * Test an archive carries no post of its own.
	 */
	public function test_archive_has_no_post_properties() {
		$page = $this->get_node( $this->get_graph( '/category/tsa-category/' ), 'CollectionPage' );

		$this->assertArrayNotHasKey( 'datePublished', $page );
		$this->assertArrayNotHasKey( 'author', $page );
		$this->assertNull( $this->get_node( $this->get_graph( '/category/tsa-category/' ), 'BlogPosting' ) );
	}

	/**
	 * Test the posts page of a site with a static front page is a collection.
	 */
	public function test_posts_page() {
		$this->set_static_front_page();

		$graph = $this->get_graph( '/tsa-blog/' );
		$page  = $this->get_node( $graph, 'CollectionPage' );

		$this->assertNotNull( $page, 'The page the site shows its posts on lists them.' );
		$this->assertSame( home_url( '/tsa-blog/' ), $page['@id'] );
	}

	/**
	 * Test a static front page is a page rather than a collection.
	 */
	public function test_static_front_page() {
		$this->set_static_front_page();

		$graph = $this->get_graph( '/' );

		$this->assertNotNull( $this->get_node( $graph, 'WebPage' ) );
		$this->assertNull( $this->get_node( $graph, 'CollectionPage' ) );
	}

	/**
	 * Test the requests an archive's graph is and is not rendered on.
	 *
	 * @dataProvider data_archive_graph_requests
	 *
	 * @param string $path     Path to request.
	 * @param bool   $expected Whether the graph is rendered.
	 */
	public function test_archive_graph_requests( $path, $expected ) {
		$this->assertSame( $expected, null !== $this->get_graph( $path ) );
	}

	/**
	 * Data provider for test_archive_graph_requests.
	 *
	 * @return array[] Test data.
	 */
	public function data_archive_graph_requests() {
		return array(
			'a category'                 => array( '/category/tsa-category/', true ),
			"the category's second page" => array( '/category/tsa-category/page/2/', false ),
			'an author archive'          => array( '/author/tsa-author/', true ),
			"the author's second page"   => array( '/author/tsa-author/page/2/', false ),
			'a search'                   => array( '/?s=post', false ),
			'a category feed'            => array( '/category/tsa-category/feed/', false ),
			'an empty date'              => array( '/2001/01/', false ),
		);
	}

	/**
	 * Test an author's archive is their profile on the site.
	 */
	public function test_author_archive_is_a_profile() {
		$url   = get_author_posts_url( self::$ids['author'] );
		$graph = $this->get_graph( wp_make_link_relative( $url ) );
		$page  = $this->get_node( $graph, 'ProfilePage' );

		$this->assertNotNull( $page, 'An author archive is read for the person.' );
		$this->assertSame( $url, $page['@id'] );
		$this->assertSame( $url, $page['url'] );
		$this->assertSame( Titles\clean_title( wp_get_document_title() ), $page['name'] );
		$this->assertNull( $this->get_node( $graph, 'CollectionPage' ), 'A profile is not a collection.' );
	}

	/**
	 * Test an author's archive is about them.
	 */
	public function test_author_archive_main_entity() {
		$graph = $this->get_graph( wp_make_link_relative( get_author_posts_url( self::$ids['author'] ) ) );

		$page   = $this->get_node( $graph, 'ProfilePage' );
		$person = $this->get_node( $graph, 'Person' );

		$this->assertNotNull( $person, 'The person is described beside the page.' );
		$this->assertSame( $person['@id'], $page['mainEntity']['@id'] );
		$this->assertSame( 'An Author', $person['name'] );
		$this->assertSame( 'The author biography.', $person['description'] );
	}

	/**
	 * Test the author the site represents is described once.
	 */
	public function test_archive_of_the_represented_author() {
		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['author'],
			)
		);

		$graph  = $this->get_graph( wp_make_link_relative( get_author_posts_url( self::$ids['author'] ) ) );
		$people = $this->get_nodes( $graph, 'Person' );
		$page   = $this->get_node( $graph, 'ProfilePage' );

		$this->assertCount( 1, $people, 'The author and the site owner are one person.' );
		$this->assertSame( home_url( '/' ) . '#person', $people[0]['@id'] );
		$this->assertSame( $people[0]['@id'], $page['mainEntity']['@id'] );
		$this->assertSame( $people[0]['@id'], $this->get_node( $graph, 'WebSite' )['publisher']['@id'] );
	}

	/**
	 * Test an author archive search engines are asked to ignore is not described.
	 */
	public function test_noindexed_author_archive() {
		$this->set_settings( array( 'noindex_author_archives' => true ) );

		$this->assertNull( $this->get_graph( wp_make_link_relative( get_author_posts_url( self::$ids['author'] ) ) ) );
	}

	/**
	 * Test an archive search engines are asked to ignore is not described.
	 */
	public function test_noindexed_archive() {
		$this->assertNotNull( $this->get_graph( '/2025/06/' ), 'The archive is described while it is indexed.' );

		$this->set_settings( array( 'noindex_date_archives' => true ) );

		$this->assertNull( $this->get_graph( '/2025/06/' ) );
	}

	/**
	 * Test no archive is described while the site discourages search engines.
	 */
	public function test_archive_of_a_discouraged_site() {
		$this->set_option( 'blog_public', '0' );

		$this->assertNull( $this->get_graph( '/category/tsa-category/' ) );
	}
}
