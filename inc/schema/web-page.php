<?php
/**
 * Very Basic SEO: the page being read.
 *
 * `WebPage` describes the page itself, `CollectionPage` where the page lists
 * the site's posts - an archive of a term, a date or a post format, and the
 * page the site shows its posts on - and `ProfilePage` where it is an
 * author's archive, which is `mainEntity` the person it belongs to. The title and the description are the
 * ones the plugin renders in the head of the page, so the graph and the tags
 * beside it can never disagree.
 *
 * The front page is `about` whoever the site represents: it is the page a
 * consumer looking for the site reads. Another page is about its own subject,
 * so it says nothing of the sort.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Schema\WebPage;

use PWCC\VeryBasicSEO\Canonical;
use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Schema;
use PWCC\VeryBasicSEO\Schema\ImageObject;
use PWCC\VeryBasicSEO\Schema\Person;
use PWCC\VeryBasicSEO\Schema\WebSite;
use PWCC\VeryBasicSEO\Titles;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the `@id` of the node describing the page being read.
 *
 * A page is identified by its own URL, with no fragment: that is the
 * convention a consumer joining a graph to a URL expects, and it is the
 * canonical URL rather than the requested one, so one page has one ID.
 *
 * @return string The ID.
 */
function get_id() {
	$url = is_singular() ? wp_get_canonical_url() : Canonical\get_archive_canonical_url();

	return is_string( $url ) && '' !== $url ? $url : Schema\get_id_base();
}

/**
 * Get the type of the node describing the page being read.
 *
 * An author's archive is their profile on the site: it is read to learn about
 * the person rather than for the posts it happens to list. Any other page
 * listing the site's posts is a collection of them, whether it is an archive
 * or the page the site shows its posts on. Anything else is read for itself,
 * so it is a page and nothing more.
 *
 * @return string The type.
 */
function get_type() {
	if ( is_author() ) {
		return 'ProfilePage';
	}

	return is_singular() ? 'WebPage' : 'CollectionPage';
}

/**
 * Get the node describing the page being read.
 *
 * @return array The node.
 */
function get_node() {
	$node = array(
		'@type'       => get_type(),
		'@id'         => get_id(),
		'url'         => get_id(),
		'name'        => Titles\clean_title( wp_get_document_title() ),
		'description' => MetaDescription\get_meta_description(),
		'isPartOf'    => array( '@id' => WebSite\get_id() ),
		'inLanguage'  => get_bloginfo( 'language' ),
	);

	if ( is_front_page() ) {
		$node['about'] = array( '@id' => Schema\get_publisher_id() );
	}

	$user = Schema\get_queried_user();

	if ( $user ) {
		// The person the profile is of, which is what the page is read for.
		$node['mainEntity'] = array( '@id' => Person\get_id( $user ) );
	}

	$post = Schema\get_queried_post();

	if ( $post ) {
		$node = array_merge( $node, get_post_properties( $post ) );
	}

	return Schema\remove_empty_values( $node );
}

/**
 * Get the properties of a page describing a post.
 *
 * When the post was published, when it was last changed, who wrote it and the
 * picture it leads with.
 *
 * @param \WP_Post $post The post.
 * @return array The properties.
 */
function get_post_properties( $post ) {
	$properties = array(
		'datePublished' => Schema\get_published_time( $post ),
		'dateModified'  => Schema\get_modified_time( $post ),
	);

	$author = Person\get_post_author( $post );

	if ( $author ) {
		$properties['author'] = array( '@id' => Person\get_id( $author ) );
	}

	$image = ImageObject\get_primary_node( $post );

	if ( $image ) {
		$properties['primaryImageOfPage'] = array( '@id' => $image['@id'] );
		$properties['image']              = array( '@id' => $image['@id'] );
		$properties['thumbnailUrl']       = $image['url'];
	}

	return $properties;
}
