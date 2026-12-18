<?php
/**
 * Test the structured data.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

use PWCC\VeryBasicSEO\Schema\Person;
use PWCC\VeryBasicSEO\Social;

/**
 * Test the structured data.
 *
 * The plugin renders a JSON-LD graph in the head of the front page: a
 * `WebSite` node describing the site, and an `Organization` or a `Person`
 * describing whoever it represents, joined by the website's `publisher`.
 */
class Test_Schema extends Test_Case {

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
		self::$ids['user'] = $factory->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'A Person',
			)
		);

		self::$ids['post'] = $factory->post->create(
			array(
				'post_title' => 'A post',
				'post_name'  => 'tsch-post',
			)
		);

		self::$ids['static_front'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'A front page',
				'post_name'  => 'tsch-front',
			)
		);

		self::$ids['blog'] = $factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'The blog',
				'post_name'  => 'tsch-blog',
			)
		);

		self::$ids['logo'] = $factory->attachment->create_object(
			'logo.png',
			0,
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => 'logo.png',
			)
		);

		wp_update_attachment_metadata(
			self::$ids['logo'],
			array(
				'file'   => 'logo.png',
				'width'  => 512,
				'height' => 512,
			)
		);

		update_post_meta( self::$ids['logo'], '_wp_attachment_image_alt', 'The logo.' );
	}

	/**
	 * Register the user meta the tests read.
	 */
	public function register_post_types() {
		Social\UserAccounts\register_user_meta();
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
	 * Test the graph describes the site.
	 */
	public function test_website_node() {
		$graph = $this->get_graph();

		$this->assertSame( 'https://schema.org', $graph['@context'] );

		$website = $this->get_node( $graph, 'WebSite' );

		$this->assertSame( home_url( '/' ) . '#website', $website['@id'], 'The website is identified by the front page.' );
		$this->assertSame( home_url( '/' ), $website['url'] );
		$this->assertSame( 'A Site', $website['name'] );
		$this->assertSame( 'The site tagline.', $website['description'] );
		$this->assertSame( get_bloginfo( 'language' ), $website['inLanguage'] );
	}

	/**
	 * Test the site's title and tagline are plain text.
	 *
	 * WordPress stores both with their HTML entities encoded, which a consumer
	 * of the graph does not decode.
	 */
	public function test_website_node_is_plain_text() {
		$this->set_option( 'blogname', 'Tom &amp; Jerry&#039;s &quot;Site&quot;' );
		$this->set_option( 'blogdescription', 'I&#039;m a &quot;tagline&quot; &amp; nothing more.' );

		$website = $this->get_node( $this->get_graph(), 'WebSite' );

		$this->assertSame( 'Tom & Jerry\'s "Site"', $website['name'] );
		$this->assertSame( 'I\'m a "tagline" & nothing more.', $website['description'] );
	}

	/**
	 * Test the website is published by the node describing who the site is.
	 */
	public function test_website_publisher() {
		$graph = $this->get_graph();

		$website   = $this->get_node( $graph, 'WebSite' );
		$publisher = $this->get_node( $graph, 'Organization' );

		$this->assertSame( $publisher['@id'], $website['publisher']['@id'], 'The publisher should be the node describing the organisation.' );
	}

	/**
	 * Test a site with no tagline leaves the description out.
	 */
	public function test_website_without_a_description() {
		$this->set_option( 'blogdescription', '' );

		$website = $this->get_node( $this->get_graph(), 'WebSite' );

		$this->assertArrayNotHasKey( 'description', $website );
	}

	/**
	 * Test the organisation the site represents.
	 */
	public function test_organization_node() {
		$this->set_settings( array( 'organization_name' => 'An Organisation' ) );

		$organization = $this->get_node( $this->get_graph(), 'Organization' );

		$this->assertSame( home_url( '/' ) . '#organization', $organization['@id'] );
		$this->assertSame( 'An Organisation', $organization['name'] );
		$this->assertSame( home_url( '/' ), $organization['url'] );
		$this->assertArrayNotHasKey( 'logo', $organization, 'A site with no logo should carry none.' );
	}

	/**
	 * Test an organisation with no name of its own is the site's title.
	 */
	public function test_organization_name_falls_back_to_the_site() {
		$organization = $this->get_node( $this->get_graph(), 'Organization' );

		$this->assertSame( 'A Site', $organization['name'] );
	}

	/**
	 * Test an organisation named by the site's title is plain text.
	 */
	public function test_organization_name_from_the_site_is_plain_text() {
		$this->set_option( 'blogname', 'Tom &amp; Jerry&#039;s &quot;Site&quot;' );

		$organization = $this->get_node( $this->get_graph(), 'Organization' );

		$this->assertSame( 'Tom & Jerry\'s "Site"', $organization['name'] );
	}

	/**
	 * Test the organisation's logo.
	 */
	public function test_organization_logo() {
		$this->set_settings( array( 'organization_logo' => self::$ids['logo'] ) );

		$organization = $this->get_node( $this->get_graph(), 'Organization' );

		$this->assertSame( 'ImageObject', $organization['logo']['@type'] );
		$this->assertSame( 512, $organization['logo']['width'] );
		$this->assertSame( 512, $organization['logo']['height'] );
		$this->assertSame( 'The logo.', $organization['logo']['caption'] );
		$this->assertStringContainsString( 'logo.png', $organization['logo']['url'] );
	}

	/**
	 * Test the person the site represents.
	 */
	public function test_person_node() {
		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['user'],
			)
		);

		$graph = $this->get_graph();

		$person = $this->get_node( $graph, 'Person' );

		$this->assertNotNull( $person, 'The graph should describe a person.' );
		$this->assertNull( $this->get_node( $graph, 'Organization' ), 'The graph should describe no organisation.' );
		$this->assertSame( home_url( '/' ) . '#person', $person['@id'] );
		$this->assertSame( 'A Person', $person['name'] );
		$this->assertSame( $person['@id'], $this->get_node( $graph, 'WebSite' )['publisher']['@id'] );
	}

	/**
	 * Test a person is pictured by their avatar.
	 */
	public function test_person_image() {
		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['user'],
			)
		);

		$person = $this->get_node( $this->get_graph(), 'Person' );

		$this->assertSame( 'ImageObject', $person['image']['@type'] );
		$this->assertSame( get_avatar_url( self::$ids['user'], array( 'size' => Person\IMAGE_SIZE ) ), $person['image']['url'] );
		$this->assertSame( 'A Person', $person['image']['caption'] );
	}

	/**
	 * Test a person's name is plain text.
	 *
	 * WordPress stores a display name with its ampersands and angle brackets
	 * encoded.
	 */
	public function test_person_name_is_plain_text() {
		$user_id = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Tom & Jerry',
			)
		);

		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => $user_id,
			)
		);

		$person = $this->get_node( $this->get_graph(), 'Person' );

		$this->assertSame( 'Tom &amp; Jerry', get_userdata( $user_id )->display_name, 'The display name should be stored encoded.' );
		$this->assertSame( 'Tom & Jerry', $person['name'] );
		$this->assertSame( 'Tom & Jerry', $person['image']['caption'] );
	}

	/**
	 * Test a site representing a person with no user chosen is an organisation.
	 */
	public function test_person_without_a_user() {
		$this->set_settings( array( 'site_represents' => 'person' ) );

		$this->assertNotNull( $this->get_node( $this->get_graph(), 'Organization' ) );
	}

	/**
	 * Test the social profiles are the publisher's `sameAs`.
	 */
	public function test_same_as() {
		$this->set_settings(
			array(
				'social_profiles' => array(
					'facebook' => 'https://www.facebook.com/example',
					'x'        => 'https://x.com/example',

					// A profile with no URL is not one the publisher is.
					'mastodon' => '',
				),
			)
		);

		$organization = $this->get_node( $this->get_graph(), 'Organization' );

		$this->assertSame(
			array( 'https://www.facebook.com/example', 'https://x.com/example' ),
			$organization['sameAs']
		);
	}

	/**
	 * Test a publisher with no profiles carries no `sameAs`.
	 */
	public function test_same_as_without_profiles() {
		$organization = $this->get_node( $this->get_graph(), 'Organization' );

		$this->assertArrayNotHasKey( 'sameAs', $organization );
	}

	/**
	 * Test a represented person's own profiles are the publisher's `sameAs`.
	 */
	public function test_same_as_of_a_represented_person() {
		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['user'],
				'social_profiles' => array( 'x' => 'https://x.com/sitewide' ),
			)
		);

		update_user_meta( self::$ids['user'], Social\UserAccounts\get_user_meta_key( 'x' ), 'https://x.com/theperson' );

		$person = $this->get_node( $this->get_graph(), 'Person' );

		$this->assertSame( array( 'https://x.com/theperson' ), $person['sameAs'] );
	}


	/**
	 * Test the node describing the page being read.
	 */
	public function test_page_node() {
		$graph = $this->get_graph();

		$page = $this->get_node( $graph, 'CollectionPage' );

		$this->assertNotNull( $page, 'A front page listing posts is a collection.' );
		$this->assertSame( home_url( '/' ), $page['@id'], 'A page is identified by its own URL.' );
		$this->assertSame( home_url( '/' ), $page['url'] );
		$this->assertSame( wp_get_document_title(), $page['name'], 'The page is named by the title the plugin renders.' );
		$this->assertSame( get_bloginfo( 'language' ), $page['inLanguage'] );
	}

	/**
	 * Test the page is part of the site and about whoever the site represents.
	 */
	public function test_page_references() {
		$graph = $this->get_graph();

		$page = $this->get_node( $graph, 'CollectionPage' );

		$this->assertSame( $this->get_node( $graph, 'WebSite' )['@id'], $page['isPartOf']['@id'] );
		$this->assertSame( $this->get_node( $graph, 'Organization' )['@id'], $page['about']['@id'] );
	}

	/**
	 * Test the page carries the meta description the plugin renders.
	 */
	public function test_page_description() {
		$page = $this->get_node( $this->get_graph(), 'CollectionPage' );

		$this->assertSame( 'The site tagline.', $page['description'], 'The home page falls back to the tagline.' );
	}

	/**
	 * Test a front page that is a static page is a web page.
	 */
	public function test_page_node_of_a_static_front_page() {
		$this->set_static_front_page();

		$graph = $this->get_graph();

		$this->assertNotNull( $this->get_node( $graph, 'WebPage' ), 'A static front page is a web page.' );
		$this->assertNull( $this->get_node( $graph, 'CollectionPage' ), 'A static front page is not a collection.' );
	}

	/**
	 * Test a represented person is described by their biographical info.
	 */
	public function test_person_description() {
		wp_update_user(
			array(
				'ID'          => self::$ids['user'],
				'description' => "  A person who writes.\n\nAbout things.  ",
			)
		);

		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['user'],
			)
		);

		$person = $this->get_node( $this->get_graph(), 'Person' );

		$this->assertSame( 'A person who writes. About things.', $person['description'] );
	}

	/**
	 * Test a person with no biographical info carries no description.
	 */
	public function test_person_without_a_description() {
		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['user'],
			)
		);

		$person = $this->get_node( $this->get_graph(), 'Person' );

		$this->assertArrayNotHasKey( 'description', $person );
	}

	/**
	 * Test an organisation carries no description.
	 *
	 * There is no setting for one, and the tagline already describes the site.
	 */
	public function test_organization_without_a_description() {
		$this->assertArrayNotHasKey( 'description', $this->get_node( $this->get_graph(), 'Organization' ) );
	}

	/**
	 * Test a person is pictured by the image the settings name.
	 */
	public function test_person_image_from_the_settings() {
		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['user'],
				'person_image'    => self::$ids['logo'],
			)
		);

		$person = $this->get_node( $this->get_graph(), 'Person' );

		$this->assertSame( wp_get_attachment_image_url( self::$ids['logo'], 'full' ), $person['image']['url'] );
		$this->assertSame( 512, $person['image']['width'] );
		$this->assertSame( 'The logo.', $person['image']['caption'], 'The alternative text describes the image.' );
	}

	/**
	 * Test a person's picture falls back to their display name.
	 */
	public function test_person_image_without_alternative_text() {
		$image = self::factory()->attachment->create_object(
			'portrait.png',
			0,
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => 'portrait.png',
			)
		);

		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['user'],
				'person_image'    => $image,
			)
		);

		$person = $this->get_node( $this->get_graph(), 'Person' );

		$this->assertSame( 'A Person', $person['image']['caption'] );
	}

	/**
	 * Test an organisation is not pictured by the person's picture.
	 */
	public function test_person_image_is_not_an_organization_logo() {
		$this->set_settings( array( 'person_image' => self::$ids['logo'] ) );

		$this->assertArrayNotHasKey( 'logo', $this->get_node( $this->get_graph(), 'Organization' ) );
	}

	/**
	 * Test the size a person's picture is asked for can be filtered.
	 */
	public function test_person_image_size_filter() {
		$this->set_settings(
			array(
				'site_represents' => 'person',
				'person_user_id'  => self::$ids['user'],
			)
		);

		add_filter(
			'very_basic_seo_schema_person_image_size',
			static function () {
				return 128;
			}
		);

		$person = $this->get_node( $this->get_graph(), 'Person' );

		$this->assertSame( get_avatar_url( self::$ids['user'], array( 'size' => 128 ) ), $person['image']['url'] );
	}

	/**
	 * Test the requests the graph is rendered on.
	 *
	 * @dataProvider data_graph_requests
	 *
	 * @param string $path     Path to request.
	 * @param bool   $expected Whether the graph is rendered.
	 */
	public function test_graph_requests( $path, $expected ) {
		$this->assertSame( $expected, null !== $this->get_graph( $path ) );
	}

	/**
	 * Data provider for test_graph_requests.
	 *
	 * @return array[] Test data.
	 */
	public function data_graph_requests() {
		return array(
			'the front page'     => array( '/', true ),
			'its second page'    => array( '/page/2/', false ),
			'a post'             => array( '/?p={post}', true ),
			'an empty date'      => array( '/2025/06/', false ),
			'an author archive'  => array( '/?author={user}', true ),
			'a search'           => array( '/?s=post', false ),
			'a page that is not' => array( '/no-such-page/', false ),
		);
	}

	/**
	 * Test the graph can be filtered.
	 */
	public function test_graph_filter() {
		add_filter(
			'very_basic_seo_schema_graph',
			static function ( $graph ) {
				$graph[] = array(
					'@type' => 'Thing',
					'name'  => 'A thing',
				);

				return $graph;
			}
		);

		$this->assertSame( 'A thing', $this->get_node( $this->get_graph(), 'Thing' )['name'] );
	}

	/**
	 * Test an empty graph renders nothing, which turns the feature off.
	 */
	public function test_graph_filtered_away() {
		add_filter( 'very_basic_seo_schema_graph', '__return_empty_array' );

		$this->assertNull( $this->get_graph() );
	}

	/**
	 * Test the graph is pretty printed and cannot close its own element.
	 */
	public function test_graph_is_readable() {
		// The title as WordPress stores it, with its HTML entities encoded.
		$this->set_option( 'blogname', 'A &lt;script&gt;&lt;/script&gt; &amp; Site' );

		$encoded = $this->get_encoded_graph();

		$this->assertStringContainsString( "\n    ", $encoded, 'The graph should be pretty printed.' );
		$this->assertStringContainsString( 'https://schema.org', $encoded, 'Slashes should be left as they are.' );
		$this->assertStringNotContainsString( '</script>', $encoded, 'No value should close the element.' );
		$this->assertSame( 'A <script></script> & Site', $this->get_node( json_decode( $encoded, true ), 'WebSite' )['name'], 'The value should survive the encoding.' );
	}
}
