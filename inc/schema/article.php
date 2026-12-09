<?php
/**
 * Very Basic SEO: a post.
 *
 * `Article` describes a post worth reading as one: what it is called, when it
 * was published and last changed, who wrote it, who published it, the picture
 * it leads with, and the terms it is filed under. The page it is read on is
 * described beside it, see `inc/schema/web-page.php`, and the article is part
 * of that page.
 *
 * A post split by page breaks is described once, on its first page: see
 * `Schema\get_request_nodes()`.
 *
 * What a post is described as is its own setting, falling back to the one of
 * its post type, see `Schema\get_post_schema_type()`. A post type whose posts sit in a
 * structure rather than being published on a date, a page for one, is a web
 * page and nothing more: describing it as an article says of it what is not
 * true, so no article node is built for it at all.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Schema\Article;

use PWCC\VeryBasicSEO\Schema;
use PWCC\VeryBasicSEO\Schema\ImageObject;
use PWCC\VeryBasicSEO\Schema\Person;
use PWCC\VeryBasicSEO\Schema\WebPage;
use PWCC\VeryBasicSEO\Titles;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the type of the node describing a post.
 *
 * @param WP_Post $post The post.
 * @return string|false The type, false where the post is not an article.
 */
function get_type( $post ) {
	$type = Schema\get_post_schema_type( $post );
	$type = 'WebPage' === $type ? false : $type;

	/**
	 * Filters the Schema.org type a post is described as.
	 *
	 * The type is the post's own, falling back to the setting of its post
	 * type, and false where that describes the post as a web page and nothing
	 * more. Return
	 * a type, eg `NewsArticle`, to describe a post as one, or false to
	 * describe it as none.
	 *
	 * @param string|false $type The type, false for a post that is not an article.
	 * @param WP_Post      $post The post.
	 */
	$type = apply_filters( 'very_basic_seo_schema_article_type', $type, $post );

	return is_string( $type ) && '' !== $type ? $type : false;
}

/**
 * Get the `@id` of the node describing a post.
 *
 * @return string The ID.
 */
function get_id() {
	return WebPage\get_id() . '#article';
}

/**
 * Get the node describing a post.
 *
 * @param WP_Post $post The post.
 * @return array|false The node, false where the post is not an article.
 */
function get_node( $post ) {
	$type = get_type( $post );

	if ( ! $type ) {
		return false;
	}

	$node = array(
		'@type'            => $type,
		'@id'              => get_id(),
		'isPartOf'         => array( '@id' => WebPage\get_id() ),
		'mainEntityOfPage' => array( '@id' => WebPage\get_id() ),
		'headline'         => Titles\clean_title( get_the_title( $post ) ),
		'datePublished'    => Schema\get_published_time( $post ),
		'dateModified'     => Schema\get_modified_time( $post ),
		'publisher'        => array( '@id' => Schema\get_publisher_id() ),
		'inLanguage'       => get_bloginfo( 'language' ),
	);

	$author = Person\get_post_author( $post );

	if ( $author ) {
		$node['author'] = array( '@id' => Person\get_id( $author ) );
	}

	$image = ImageObject\get_primary_node( $post );

	if ( $image ) {
		$node['image']        = array( '@id' => $image['@id'] );
		$node['thumbnailUrl'] = $image['url'];
	}

	$node['keywords']       = get_term_names( $post, 'post_tag' );
	$node['articleSection'] = get_term_names( $post, 'category' );

	return Schema\remove_empty_values( $node );
}

/**
 * Get the names of the terms a post is filed under.
 *
 * @param WP_Post $post     The post.
 * @param string  $taxonomy The taxonomy.
 * @return string[] The names.
 */
function get_term_names( $post, $taxonomy ) {
	if ( ! is_object_in_taxonomy( $post->post_type, $taxonomy ) ) {
		return array();
	}

	$terms = get_the_terms( $post, $taxonomy );

	if ( ! is_array( $terms ) ) {
		return array();
	}

	return array_values(
		array_map(
			static function ( $term ) {
				return Titles\clean_title( $term->name );
			},
			$terms
		)
	);
}
