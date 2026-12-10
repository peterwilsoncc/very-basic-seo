<?php
/**
 * Very Basic SEO: Share images.
 *
 * The image a page is shared with, and the tags describing it.
 *
 * The chain a post resolves through is its own share image, then its
 * featured image, then the default image of its post type, then the default
 * share image of the settings, then the site icon. A post type archive is a
 * page of its own, so it resolves through the archive's own image, then the
 * post type's, then the same two defaults: the posts it lists are not looked
 * at. The chain is resolved a second time in JavaScript for the editor's
 * share previews, see `src/editor/social.js`.
 *
 * Every image is rendered at the share size the plugin registers rather than
 * at the size it was uploaded, see `register_image_size()`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Social\Images;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;
use WP_Post;
use WP_Post_Type;

/**
 * Bootstrap the share image functionality.
 */
function bootstrap() {
	add_action( 'after_setup_theme', __NAMESPACE__ . '\\register_image_size' );
}

/**
 * Get the image the current request is shared with.
 *
 * @return int Attachment ID of the image, 0 if there is none.
 */
function get_shared_image_id() {
	if ( is_front_page() ) {
		$home_id = (int) Settings\get_setting( 'home_share_image' );

		if ( $home_id ) {
			return $home_id;
		}
	}

	if ( is_post_type_archive() ) {
		$post_type = get_queried_object();

		if ( $post_type instanceof WP_Post_Type ) {
			return get_post_type_archive_image_id( $post_type->name );
		}
	}

	return get_post_image_id( Social\get_queried_post() );
}

/**
 * Get the image a post type's archive is shared with.
 *
 * The archive's own image, then the default image of the post type, then the
 * default share image of the settings, then the site icon. The posts listed
 * on the archive are not looked at: the archive is a page of its own.
 *
 * @param string $post_type Post type name.
 * @return int Attachment ID of the image, 0 if there is none.
 */
function get_post_type_archive_image_id( $post_type ) {
	$archive_id = Settings\get_post_type_archive_share_image( $post_type );

	if ( $archive_id ) {
		return $archive_id;
	}

	$post_type_id = Settings\get_post_type_share_image( $post_type );

	if ( $post_type_id ) {
		return $post_type_id;
	}

	return get_default_image_id();
}

/**
 * Get the image shared when nothing more specific has one.
 *
 * The default share image of the settings, then the site icon.
 *
 * @return int Attachment ID of the image, 0 if there is none.
 */
function get_default_image_id() {
	$default = (int) Settings\get_setting( 'default_share_image' );

	return $default ? $default : (int) get_option( 'site_icon' );
}

/**
 * Get the image a post is shared with.
 *
 * The post's own image, then its featured image, then the default image of
 * its post type, then the default share image of the settings, then the site
 * icon.
 *
 * @param WP_Post|int|null $post The post, null for a request without one.
 * @return int Attachment ID of the image, 0 if there is none.
 */
function get_post_image_id( $post ) {
	$post = $post ? get_post( $post ) : null;

	if ( $post instanceof WP_Post ) {
		$image_id = (int) Social\get_post_setting( $post, 'og_image' );

		if ( $image_id ) {
			return $image_id;
		}

		$thumbnail_id = (int) get_post_thumbnail_id( $post );

		if ( $thumbnail_id ) {
			return $thumbnail_id;
		}

		$post_type_id = Settings\get_post_type_share_image( $post->post_type );

		if ( $post_type_id ) {
			return $post_type_id;
		}
	}

	return get_default_image_id();
}

/**
 * Register the image size a page is shared at.
 *
 * A share image is rendered at its own size rather than at the size it was
 * uploaded: an original is often several thousand pixels wide, which is a
 * slow download for a network that only lays it out at 1200 by 630, and the
 * services cap the file they will fetch.
 *
 * The size is cropped, so every share image has the 1.91:1 shape the
 * networks lay out. WordPress only makes the size for images uploaded after
 * it is registered, and only for images large enough to crop to it: anything
 * without it is shared at the size it was uploaded, as it was before.
 */
function register_image_size() {
	add_image_size( Social\IMAGE_SIZE, Social\IMAGE_WIDTH, Social\IMAGE_HEIGHT, true );
}

/**
 * Get the image size a page is shared at.
 *
 * @return string Name of the image size.
 */
function get_image_size() {
	/**
	 * Filters the image size a page is shared at.
	 *
	 * The size the plugin registers is cropped to the shape the networks lay
	 * a share image out in. An image that has not been made at the size, eg
	 * one uploaded before the plugin was installed, is shared at the size it
	 * was uploaded.
	 *
	 * @param string $size Name of the image size.
	 */
	$size = apply_filters( 'very_basic_seo_share_image_size', Social\IMAGE_SIZE );

	return is_string( $size ) && '' !== $size ? $size : Social\IMAGE_SIZE;
}

/**
 * Get an image as it is shared.
 *
 * The share size when the image has been made at it, and the size the image
 * was uploaded when it has not. The size is checked rather than asked for:
 * `wp_get_attachment_image_src()` answers for a size that was never made with
 * the URL of the original and the dimensions of the size, which would render
 * an `og:image:width` the image does not have.
 *
 * @param int $image_id Attachment ID of the image.
 * @return array|false The URL, width and height of the image, false if there
 *                     is no image.
 */
function get_shared_image_src( $image_id ) {
	$image_id = (int) $image_id;

	if ( ! $image_id ) {
		return false;
	}

	$size = get_image_size();

	if ( ! image_get_intermediate_size( $image_id, $size ) ) {
		$size = 'full';
	}

	return wp_get_attachment_image_src( $image_id, $size );
}

/**
 * Get the tags describing an image.
 *
 * The dimensions and the alternative text are rendered alongside the Open
 * Graph image, so a network can lay the image out before it has loaded it.
 * A card takes the image and its alternative text alone.
 *
 * @param int    $image_id Attachment ID of the image.
 * @param string $name     Name of the image tag: `og:image` or `twitter:image`.
 * @return array The tags, keyed by name, empty if there is no image.
 */
function get_image_tags( $image_id, $name ) {
	$image_id = (int) $image_id;
	$image    = get_shared_image_src( $image_id );

	if ( ! $image ) {
		return array();
	}

	list( $url, $width, $height ) = $image;

	$alt  = Social\clean_value( get_post_meta( $image_id, '_wp_attachment_image_alt', true ) );
	$tags = array( $name => $url );

	if ( 'og:image' === $name ) {
		$mime = get_post_mime_type( $image_id );

		$tags[ $name . ':width' ]  = $width ? (string) $width : '';
		$tags[ $name . ':height' ] = $height ? (string) $height : '';
		$tags[ $name . ':type' ]   = is_string( $mime ) ? $mime : '';
	}

	$tags[ $name . ':alt' ] = $alt;

	return $tags;
}

/**
 * Get the URL of an image.
 *
 * @param int $image_id Attachment ID of the image.
 * @return string The URL, an empty string if there is no image.
 */
function get_image_url( $image_id ) {
	$image = get_shared_image_src( $image_id );

	return $image ? $image[0] : '';
}
