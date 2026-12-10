<?php
/**
 * Test the Open Graph tags.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Tests;

/**
 * Test the Open Graph tags.
 *
 * The plugin renders the `og:` tags from the data it already renders the page
 * with: the document title, the meta description and the canonical URL. A
 * post can override the title and the description with templates of its own.
 * The share image has a test class of its own, see Test_Social_Images.
 */
class Test_Social_Open_Graph extends Social_Test_Case {
	/**
	 * Test the Open Graph tags of a post.
	 */
	public function test_open_graph_tags_of_a_post() {
		$this->set_settings( array( 'opengraph' => true ) );

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertSame(
			array(
				'og:locale'              => 'en_US',
				'og:type'                => 'article',
				'og:title'               => 'A post title - ' . get_bloginfo( 'name' ),
				'og:description'         => 'The excerpt of the post.',
				'og:url'                 => get_permalink( self::$ids['post'] ),
				'og:site_name'           => get_bloginfo( 'name' ),
				'article:published_time' => get_post_time( DATE_W3C, true, self::$ids['post'] ),
				'article:modified_time'  => get_post_modified_time( DATE_W3C, true, self::$ids['post'] ),
			),
			$tags
		);
	}

	/**
	 * Test the type and URL of the requests that are shared.
	 *
	 * @dataProvider data_open_graph_type_and_url
	 *
	 * @param string $path     Path to request, may contain fixture ID placeholders.
	 * @param string $type     Expected `og:type`.
	 * @param string $url      Expected `og:url`, a path of the site.
	 * @param array  $context  Request context, see set_context().
	 */
	public function test_open_graph_type_and_url( $path, $type, $url, $context = array() ) {
		$this->set_settings( array( 'opengraph' => true ) );
		$this->set_context( $context );

		$tags = $this->get_social_tags( $path );

		$this->assertSame( $type, $tags['og:type'], 'The type of the request.' );
		$this->assertSame( home_url( $url ), $tags['og:url'], 'The URL of the request.' );
	}

	/**
	 * Data provider for test_open_graph_type_and_url.
	 *
	 * @return array[] Test data.
	 */
	public function data_open_graph_type_and_url() {
		return array(
			'post'         => array( '/2025/06/15/ts-post/', 'article', '/2025/06/15/ts-post/' ),
			'page'         => array( '/ts-page/', 'article', '/ts-page/' ),
			'category'     => array( '/category/ts-category/', 'website', '/category/ts-category/' ),
			'date archive' => array( '/2025/06/', 'website', '/2025/06/' ),
			'home'         => array( '/', 'website', '/' ),

			// The front page is a website, whichever page displays it.
			'static front' => array( '/ts-static-front/', 'website', '/', array( 'static' => true ) ),
			'posts page'   => array( '/ts-blog/', 'article', '/ts-blog/', array( 'static' => true ) ),
		);
	}

	/**
	 * Test the title and description of an archive.
	 *
	 * The archive's title and description are the ones the plugin renders the
	 * request with, so a template of the settings is shared as it is rendered.
	 */
	public function test_tags_of_an_archive() {
		$this->set_settings(
			array(
				'opengraph'             => true,
				'taxonomy_descriptions' => array( 'category' => 'Posts in %%term_title%%.' ),
			)
		);

		// The term's own description is used before the taxonomy's template.
		wp_update_term( self::$ids['category'], 'category', array( 'description' => '' ) );

		$tags = $this->get_social_tags( '/category/ts-category/' );

		$this->assertSame( 'A Category - ' . get_bloginfo( 'name' ), $tags['og:title'], 'The title of the archive.' );
		$this->assertSame( 'Posts in A Category.', $tags['og:description'], 'The description of the archive.' );
	}

	/**
	 * Test a post's own title and description.
	 *
	 * @dataProvider data_post_title_and_description
	 *
	 * @param array  $meta        The post's sharing meta, keyed by setting.
	 * @param string $title       Expected `og:title`, `{sitename}` for the site's title.
	 * @param string $description Expected `og:description`.
	 */
	public function test_post_title_and_description( $meta, $title, $description ) {
		$this->set_settings( array( 'opengraph' => true ) );

		foreach ( $meta as $setting => $value ) {
			update_post_meta( self::$ids['post'], self::META_KEYS[ $setting ], $value );
		}

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertSame( str_replace( '{sitename}', get_bloginfo( 'name' ), $title ), $tags['og:title'], 'The shared title.' );
		$this->assertSame( $description, $tags['og:description'], 'The shared description.' );
	}

	/**
	 * Data provider for test_post_title_and_description.
	 *
	 * @return array[] Test data.
	 */
	public function data_post_title_and_description() {
		return array(
			'no settings of its own' => array(
				array(),
				'A post title - {sitename}',
				'The excerpt of the post.',
			),
			'a title of its own'     => array(
				array( 'og_title' => 'Shared: %%title%%' ),
				'Shared: A post title',
				'The excerpt of the post.',
			),
			'both of its own'        => array(
				array(
					'og_title'       => '%%title%% %%sep%% %%sitename%%',
					'og_description' => 'Shared: %%excerpt%%',
				),
				'A post title - {sitename}',
				'Shared: The excerpt of the post.',
			),

			// A template replaced by nothing is a post without one.
			'a template left empty'  => array(
				array( 'og_title' => '%%page%%' ),
				'A post title - {sitename}',
				'The excerpt of the post.',
			),

			// HTML is removed after the placeholders are replaced.
			'markup in a template'   => array(
				array( 'og_title' => '<em>%%title%%</em>' ),
				'A post title',
				'The excerpt of the post.',
			),
		);
	}

	/**
	 * Test the filter of the Open Graph tags.
	 */
	public function test_open_graph_tags_filter() {
		$this->set_settings( array( 'opengraph' => true ) );

		add_filter(
			'very_basic_seo_open_graph_tags',
			static function ( $tags ) {
				unset( $tags['og:description'] );
				$tags['og:audio'] = 'https://example.org/audio.mp3';

				return $tags;
			}
		);

		$tags = $this->get_social_tags( '/2025/06/15/ts-post/' );

		$this->assertArrayNotHasKey( 'og:description', $tags, 'A tag the filter removes is not rendered.' );
		$this->assertSame( 'https://example.org/audio.mp3', $tags['og:audio'], 'A tag the filter adds is rendered.' );
	}
}
