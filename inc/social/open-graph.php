<?php
/**
 * Very Basic SEO: Open Graph tags.
 *
 * The `og:` tags of a request, built from the values the plugin already
 * renders the page with, see `inc/social/namespace.php`. A post's own Open
 * Graph title and description are templates stored in post meta; everything
 * else falls back to the document title, the meta description, the canonical
 * URL and the share image of the request.
 *
 * The `get_rendered_*()` functions answer the plugin's REST API field rather
 * than `wp_head`, see `inc/rest.php`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Social\OpenGraph;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\Social\Images;
use PWCC\VeryBasicSEO\Social\Accounts;
use PWCC\VeryBasicSEO\Titles;
use WP_Post;

/**
 * Get the Open Graph tags of the current request.
 *
 * @return array The tags, keyed by property. Empty when the tags are turned
 *               off, or the request is not one the plugin shares.
 */
function get_open_graph_tags() {
	$tags = array();

	if ( Settings\get_setting( 'opengraph' ) && Social\is_shared_request() ) {
		$post = Social\get_queried_post();
		$url  = Social\get_shared_url();

		$tags = array(
			'og:locale'      => Social\get_shared_locale(),
			'og:type'        => $post instanceof WP_Post && ! is_front_page() ? 'article' : 'website',
			'og:title'       => Social\get_shared_title(),
			'og:description' => Social\get_shared_description(),
			'og:url'         => $url ? $url : '',
			'og:site_name'   => Social\clean_value( get_bloginfo( 'name' ) ),
		);

		$tags = array_merge( $tags, Images\get_image_tags( Images\get_shared_image_id(), 'og:image' ) );

		if ( 'article' === $tags['og:type'] && $post instanceof WP_Post ) {
			$profiles = Accounts\get_profile_urls();

			$tags['article:published_time'] = get_post_time( DATE_W3C, true, $post );
			$tags['article:modified_time']  = get_post_modified_time( DATE_W3C, true, $post );
			$tags['article:publisher']      = isset( $profiles['facebook'] ) ? $profiles['facebook'] : '';
		}
	}

	/**
	 * Filters the Open Graph tags of the current request.
	 *
	 * Runs on every front end request, including those the plugin renders no
	 * tags for, so tags can be added as well as modified or removed. The
	 * array is keyed by the property of each tag, eg `og:title`, and a tag
	 * whose content is empty is not rendered.
	 *
	 * @param array $tags The tags, keyed by property.
	 */
	$tags = apply_filters( 'very_basic_seo_open_graph_tags', $tags );

	return is_array( $tags ) ? $tags : array();
}

/**
 * Get the title a post is shared with, as the REST API sends it.
 *
 * The post's own template, then the document title it is rendered with. The
 * request being rendered is not this post, so the filters of the tags are not
 * applied.
 *
 * @param WP_Post|int $post The post.
 * @return string The title, an empty string if there is none.
 */
function get_rendered_og_title( $post ) {
	$title = Social\get_post_template_value( $post, 'og_title' );

	return '' !== $title ? $title : Titles\get_rendered_title( $post );
}

/**
 * Get the description a post is shared with, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string The description, an empty string if there is none.
 */
function get_rendered_og_description( $post ) {
	$description = Social\get_post_template_value( $post, 'og_description' );

	return '' !== $description ? $description : MetaDescription\get_rendered_description( $post );
}

/**
 * Get the image a post is shared with, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string URL of the image, an empty string if there is none.
 */
function get_rendered_og_image( $post ) {
	return Images\get_image_url( Images\get_post_image_id( $post ) );
}
