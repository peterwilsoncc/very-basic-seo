<?php
/**
 * Very Basic SEO: the pictures of the graph.
 *
 * `ImageObject` describes a picture one of the other nodes is shown with: the
 * organisation's logo, a person's picture, and the image a post leads with.
 *
 * An image of the media library is described at the size it was uploaded: it
 * is read for what it is rather than rendered on the page, so it is not
 * cropped to a size of the plugin's own.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Schema\ImageObject;

use PWCC\VeryBasicSEO\Schema\WebPage;
use PWCC\VeryBasicSEO\Titles;
use WP_Post;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the node describing an image of the media library.
 *
 * @param int    $image_id Attachment ID. Zero for no image.
 * @param string $id       The `@id` the node is identified by.
 * @param string $caption  Optional. Caption to fall back on where the image
 *                         has no alternative text. Default empty.
 * @return array|false The node, false when there is no such image.
 */
function get_node( $image_id, $id, $caption = '' ) {
	if ( ! $image_id ) {
		return false;
	}

	$source = wp_get_attachment_image_src( $image_id, 'full' );

	if ( ! $source ) {
		return false;
	}

	$node = array(
		'@type'      => 'ImageObject',
		'@id'        => $id,
		'url'        => $source[0],
		'contentUrl' => $source[0],
		'width'      => $source[1],
		'height'     => $source[2],
	);

	$alt = get_post_meta( $image_id, '_wp_attachment_image_alt', true );

	if ( is_string( $alt ) && '' !== $alt ) {
		$caption = $alt;
	}

	if ( '' !== $caption ) {
		$node['caption'] = $caption;
	}

	return $node;
}

/**
 * Get the node describing a user's avatar.
 *
 * @param WP_User $user The user.
 * @param string  $id   The `@id` the node is identified by.
 * @param int     $size Size to ask for the avatar at, in pixels.
 * @return array|false The node, false when the user has no avatar.
 */
function get_avatar_node( $user, $id, $size ) {
	$url = get_avatar_url( $user->ID, array( 'size' => $size ) );

	if ( ! $url ) {
		return false;
	}

	return array(
		'@type'      => 'ImageObject',
		'@id'        => $id,
		'url'        => $url,
		'contentUrl' => $url,
		'caption'    => Titles\clean_title( $user->display_name ),
	);
}

/**
 * Get the image a post leads with.
 *
 * The featured image, which is the one image of a post that WordPress knows
 * is about the post as a whole. An image of the content is not read for one:
 * a plugin or a theme can say otherwise through the graph filter.
 *
 * A post can be left pointing at a file that is no longer in the media
 * library, so the image is described from the node it builds rather than from
 * the ID: a reference to a node the graph does not carry says less than no
 * reference at all.
 *
 * @param WP_Post $post The post.
 * @return int Attachment ID of the image, zero when the post has none.
 */
function get_primary_id( $post ) {
	return (int) get_post_thumbnail_id( $post );
}

/**
 * Get the `@id` of the node describing the image a post leads with.
 *
 * The image is identified by the page it leads: the same file on two posts is
 * the primary image of each of them.
 *
 * @return string The ID.
 */
function get_primary_node_id() {
	return WebPage\get_id() . '#primaryimage';
}

/**
 * Get the node describing the image a post leads with.
 *
 * @param WP_Post $post The post.
 * @return array|false The node, false when the post has no image.
 */
function get_primary_node( $post ) {
	return get_node( get_primary_id( $post ), get_primary_node_id() );
}
