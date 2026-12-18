<?php
/**
 * Very Basic SEO: a person.
 *
 * `Person` describes a user of the site: whoever the site represents, where
 * it represents a person rather than an organisation, and the author of the
 * post being read.
 *
 * A person is described by their user profile: their display name, their
 * biographical info, their avatar and their social profiles. Whoever the site
 * represents is described a little further, by the picture and the social
 * profiles of the settings where their own profile leaves them empty.
 *
 * Where the author of a post is the person the site represents they are one
 * node rather than two: both are identified by the front page, so a consumer
 * reads the author of the post and the owner of the site as the same person.
 * Any other author is identified by their author archive.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Schema\Person;

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Schema;
use PWCC\VeryBasicSEO\Schema\ImageObject;
use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\Titles;
use WP_Post;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the author of a post.
 *
 * @param WP_Post $post The post.
 * @return WP_User|null The author, null when the post has none.
 */
function get_post_author( $post ) {
	if ( ! post_type_supports( $post->post_type, 'author' ) ) {
		return null;
	}

	$author = get_user_by( 'id', (int) $post->post_author );

	return $author instanceof WP_User ? $author : null;
}

/**
 * Whether a user is the person the site represents.
 *
 * @param WP_User $user The user.
 * @return bool Whether the site represents the user.
 */
function is_represented( $user ) {
	$represented = Settings\get_represented_user();

	return $represented && $represented->ID === $user->ID;
}

/**
 * Get the base of a person's `@id`.
 *
 * The front page for whoever the site represents, and the author archive for
 * anybody else: the archive is the page of the site that is about them, so it
 * identifies them whether or not it is indexed.
 *
 * @param WP_User $user The user.
 * @return string The URL.
 */
function get_id_base( $user ) {
	return is_represented( $user ) ? Schema\get_id_base() : get_author_posts_url( $user->ID );
}

/**
 * Get the `@id` of the node describing a person.
 *
 * @param WP_User $user The user.
 * @return string The ID.
 */
function get_id( $user ) {
	return get_id_base( $user ) . '#person';
}

/**
 * Get the node describing a person.
 *
 * @param WP_User $user The user.
 * @return array The node.
 */
function get_node( $user ) {
	$node = array(
		'@type' => 'Person',
		'@id'   => get_id( $user ),
		'name'  => Titles\clean_title( $user->display_name ),
		'url'   => get_id_base( $user ),
	);

	$image = get_image( $user );

	if ( $image ) {
		$node['image'] = $image;
	}

	// The user's biographical info, which is what an author archive shows.
	$node['description'] = MetaDescription\clean_description( get_the_author_meta( 'description', $user->ID ) );
	$node['sameAs']      = get_profile_urls( $user );

	return Schema\remove_empty_values( $node );
}

/**
 * Get the social profiles of a person.
 *
 * The profiles of whoever the site represents fall back to the settings one
 * profile at a time, see `Social\Accounts\get_profile_urls()`. Anybody else is
 * described by their own profiles alone: the site's accounts are not theirs.
 *
 * @param WP_User $user The user.
 * @return string[] The URLs.
 */
function get_profile_urls( $user ) {
	$urls = is_represented( $user ) ? Social\Accounts\get_profile_urls() : Social\UserAccounts\get_user_urls( $user->ID );

	return array_values( $urls );
}

/**
 * Size of a person's picture, in pixels.
 *
 * Avatars are 96 pixels square by default, which is too small to describe a
 * person with. Gravatar renders any size asked for, and a plugin serving
 * avatars from the media library is given the size to pick a file for.
 *
 * @var int
 */
const IMAGE_SIZE = 512;

/**
 * Get the node describing a person's picture.
 *
 * The picture the settings name, which is an image of the site's own media
 * library, describes whoever the site represents. Anybody else, and anybody
 * the settings name no picture for, is pictured by the avatar WordPress shows
 * for them, which is nothing when the site has turned avatars off.
 *
 * @param WP_User $user The user.
 * @return array|false The node, false when the person has no picture.
 */
function get_image( $user ) {
	$image_id = is_represented( $user ) ? (int) Settings\get_setting( 'person_image' ) : 0;
	$image    = ImageObject\get_node( $image_id, get_image_id( $user ), Titles\clean_title( $user->display_name ) );

	if ( $image ) {
		return $image;
	}

	/**
	 * Filters the size a person's picture is asked for, in pixels.
	 *
	 * @param int     $size The size.
	 * @param WP_User $user The person.
	 */
	$size = (int) apply_filters( 'very_basic_seo_schema_person_image_size', IMAGE_SIZE, $user );

	return ImageObject\get_avatar_node( $user, get_image_id( $user ), $size );
}

/**
 * Get the `@id` of the node describing a person's picture.
 *
 * @param WP_User $user The user.
 * @return string The ID.
 */
function get_image_id( $user ) {
	return get_id_base( $user ) . '#personimage';
}
