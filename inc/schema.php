<?php
/**
 * Very Basic SEO: structured data.
 *
 * Renders a JSON-LD graph in the head of the front page, describing the page,
 * the site and whoever it represents:
 *
 * - `WebPage`, or `CollectionPage` where the front page lists the site's
 *   posts, is the page being read: its URL, the title and meta description
 *   the plugin renders for it, the site it is part of, and the organization
 *   or person it is about.
 * - `WebSite` is the site itself: its URL, its title, its tagline and its
 *   language, published by the node below.
 * - `Organization` or `Person`, depending on the site representation setting,
 *   is who the site belongs to. An organisation is named and pictured by the
 *   settings; a person is a user of the site, so they are named and described
 *   by their profile, and pictured by the settings or by their avatar.
 *
 * Both nodes carry an `@id`, and the website's `publisher` is a reference to
 * the publisher's, so a consumer reading the graph joins them up. The same
 * `@id`s are what the posts and pages of a later feature would refer to.
 *
 * The social profiles become the publisher's `sameAs`, which is the property
 * saying an entity is the same one as the accounts listed. They are the
 * profiles of whoever the site represents, see `Social\get_profile_urls()`.
 *
 * The graph is rendered on the front page alone: it describes the site, and a
 * consumer looking for that reads the front page. It is pretty printed, which
 * a compressed response costs almost nothing for and a person reading the
 * source is helped by.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Schema;

use PWCC\VeryBasicSEO\Canonical;
use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Flags the graph is encoded with.
 *
 * Pretty printed, and with slashes and non-ASCII characters left as they are,
 * so the graph can be read in the source of the page. `JSON_HEX_TAG` escapes
 * `<` and `>`, so no value can close the script element early, which is what
 * escaping the slashes would otherwise be relied on for.
 *
 * @var int
 */
const ENCODING_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;

/**
 * Bootstrap the structured data.
 */
function bootstrap() {
	add_action( 'wp_head', __NAMESPACE__ . '\\render_graph', 10 );
}

/**
 * Get the base of every `@id` in the graph.
 *
 * The front page of the site, which is the page the graph is rendered on.
 *
 * @return string The URL, with a trailing slash.
 */
function get_id_base() {
	return user_trailingslashit( home_url( '/' ) );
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
function get_page_id() {
	$url = Canonical\get_archive_canonical_url();

	return is_string( $url ) && '' !== $url ? $url : get_id_base();
}

/**
 * Get the `@id` of the node describing the site.
 *
 * @return string The ID.
 */
function get_website_id() {
	return get_id_base() . '#website';
}

/**
 * Get the `@id` of the node describing whoever the site represents.
 *
 * An organisation and a person are told apart by their IDs, so a consumer
 * holding an old copy of the graph does not read one as the other.
 *
 * @return string The ID.
 */
function get_publisher_id() {
	return get_id_base() . ( Settings\get_represented_user() ? '#person' : '#organization' );
}

/**
 * Whether the current request renders the graph.
 *
 * The front page alone, and its first page: `is_front_page()` is true of
 * every page of a site showing its posts there.
 *
 * @return bool Whether to render the graph.
 */
function is_graph_request() {
	return is_front_page() && ! is_paged() && ! is_feed() && ! is_embed() && ! is_404();
}

/**
 * Get the node describing the page being read.
 *
 * The title and the description are the ones the plugin renders in the head
 * of the page, so the graph and the tags beside it can never disagree.
 *
 * @return array The node.
 */
function get_page_node() {
	$node = array(
		'@type'       => is_home() ? 'CollectionPage' : 'WebPage',
		'@id'         => get_page_id(),
		'url'         => get_page_id(),
		'name'        => wp_get_document_title(),
		'description' => MetaDescription\get_meta_description(),
		'isPartOf'    => array( '@id' => get_website_id() ),
		'about'       => array( '@id' => get_publisher_id() ),
		'inLanguage'  => get_bloginfo( 'language' ),
	);

	return remove_empty_values( $node );
}

/**
 * Get the node describing the site.
 *
 * @return array The node.
 */
function get_website_node() {
	$node = array(
		'@type'       => 'WebSite',
		'@id'         => get_website_id(),
		'url'         => get_id_base(),
		'name'        => get_bloginfo( 'name' ),
		'description' => get_bloginfo( 'description' ),
		'publisher'   => array( '@id' => get_publisher_id() ),
		'inLanguage'  => get_bloginfo( 'language' ),
	);

	return remove_empty_values( $node );
}

/**
 * Get the node describing whoever the site represents.
 *
 * @return array The node.
 */
function get_publisher_node() {
	$user = Settings\get_represented_user();

	$node = array(
		'@type' => $user ? 'Person' : 'Organization',
		'@id'   => get_publisher_id(),
		'name'  => $user ? $user->display_name : get_organization_name(),
		'url'   => get_id_base(),
	);

	$image = $user ? get_person_image( $user ) : get_organization_logo();

	if ( $image ) {
		// A logo is the property Google reads for an organisation's mark.
		$node[ $user ? 'image' : 'logo' ] = $image;
	}

	if ( $user ) {
		// The user's biographical info, which is what an author archive shows.
		$node['description'] = MetaDescription\clean_description( get_the_author_meta( 'description', $user->ID ) );
	}

	$profiles = array_values( Social\get_profile_urls() );

	if ( $profiles ) {
		$node['sameAs'] = $profiles;
	}

	return remove_empty_values( $node );
}

/**
 * Remove the values a node has nothing to say for.
 *
 * A property is left out rather than rendered empty: a consumer reading an
 * empty name learns less than one reading no name at all.
 *
 * @param array $node The node.
 * @return array The node, without its empty values.
 */
function remove_empty_values( $node ) {
	return array_filter(
		$node,
		static function ( $value ) {
			return '' !== $value && array() !== $value;
		}
	);
}

/**
 * Get the name of the organisation the site represents.
 *
 * @return string The name, the site's title when the setting is empty.
 */
function get_organization_name() {
	$name = Settings\get_setting( 'organization_name' );

	return is_string( $name ) && '' !== trim( $name ) ? $name : get_bloginfo( 'name' );
}

/**
 * Get the node describing the organisation's logo.
 *
 * @return array|false The node, false when the settings have no logo.
 */
function get_organization_logo() {
	return get_attachment_node( (int) Settings\get_setting( 'organization_logo' ), '#logo' );
}

/**
 * Get the node describing an image of the media library.
 *
 * The image is described at the size it was uploaded: it is read for what it
 * is rather than rendered on the page, so it is not cropped to a size of the
 * plugin's own.
 *
 * @param int    $image_id Attachment ID. Zero for no image.
 * @param string $fragment Fragment the node is identified by.
 * @param string $caption  Optional. Caption to fall back on where the image
 *                         has no alternative text. Default empty.
 * @return array|false The node, false when there is no such image.
 */
function get_attachment_node( $image_id, $fragment, $caption = '' ) {
	if ( ! $image_id ) {
		return false;
	}

	$source = wp_get_attachment_image_src( $image_id, 'full' );

	if ( ! $source ) {
		return false;
	}

	$node = array(
		'@type'      => 'ImageObject',
		'@id'        => get_id_base() . $fragment,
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
 * Size of a represented person's picture, in pixels.
 *
 * Avatars are 96 pixels square by default, which is too small to describe a
 * person with. Gravatar renders any size asked for, and a plugin serving
 * avatars from the media library is given the size to pick a file for.
 *
 * @var int
 */
const PERSON_IMAGE_SIZE = 512;

/**
 * Get the node describing a represented person's picture.
 *
 * The picture the settings name, which is an image of the site's own media
 * library. Where the settings name none it is the avatar WordPress shows for
 * the user, which is nothing when the site has turned avatars off.
 *
 * @param \WP_User $user The user the site represents.
 * @return array|false The node, false when the user has no picture.
 */
function get_person_image( $user ) {
	$image = get_attachment_node( (int) Settings\get_setting( 'person_image' ), '#personimage', $user->display_name );

	if ( $image ) {
		return $image;
	}

	/**
	 * Filters the size a represented person's picture is asked for, in pixels.
	 *
	 * @param int      $size The size.
	 * @param \WP_User $user The user the site represents.
	 */
	$size = (int) apply_filters( 'very_basic_seo_schema_person_image_size', PERSON_IMAGE_SIZE, $user );

	$url = get_avatar_url( $user->ID, array( 'size' => $size ) );

	if ( ! $url ) {
		return false;
	}

	return array(
		'@type'      => 'ImageObject',
		'@id'        => get_id_base() . '#personimage',
		'url'        => $url,
		'contentUrl' => $url,
		'caption'    => $user->display_name,
	);
}

/**
 * Get the graph of the current request.
 *
 * @return array The nodes of the graph. Empty when the request renders none.
 */
function get_graph() {
	$graph = is_graph_request() ? array( get_page_node(), get_website_node(), get_publisher_node() ) : array();

	/**
	 * Filters the nodes of the structured data graph.
	 *
	 * Runs on every front end request, including those the plugin renders no
	 * graph for, so a theme or plugin can describe a page the plugin does
	 * not. Returning an empty array renders nothing, which is how the
	 * structured data is turned off.
	 *
	 * @param array $graph The nodes of the graph.
	 */
	$graph = apply_filters( 'very_basic_seo_schema_graph', $graph );

	return is_array( $graph ) ? array_values( array_filter( $graph ) ) : array();
}

/**
 * Render the graph of the current request.
 */
function render_graph() {
	$graph = get_graph();

	if ( ! $graph ) {
		return;
	}

	$encoded = wp_json_encode(
		array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		),
		ENCODING_FLAGS
	);

	if ( ! $encoded ) {
		return;
	}

	/*
	 * The graph is encoded with `JSON_HEX_TAG`, so no value it carries can
	 * close the element early. Escaping it is not an option: a script element
	 * does not decode entities, so an escaped quotation mark would be read as
	 * the characters of the entity and the graph would no longer parse.
	 */
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '<script type="application/ld+json">' . "\n" . $encoded . "\n" . '</script>' . "\n";
}
