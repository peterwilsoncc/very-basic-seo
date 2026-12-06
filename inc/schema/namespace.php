<?php
/**
 * Very Basic SEO: structured data.
 *
 * Renders a JSON-LD graph in the head of the page, describing the page, the
 * site, whoever the site represents and, on a post, the post and its author.
 * Each type of node is built by its own file of this namespace:
 *
 * - `WebPage`, or `CollectionPage` where the front page lists the site's
 *   posts, is the page being read. See `inc/schema/web-page.php`.
 * - `Article` is a post worth describing as one, which the page it is read on
 *   is part of. See `inc/schema/article.php`.
 * - `WebSite` is the site itself. See `inc/schema/web-site.php`.
 * - `Organization` or `Person`, depending on the site representation setting,
 *   is who the site belongs to. See `inc/schema/organization.php` and
 *   `inc/schema/person.php`.
 * - `Person` again, where a post is written by somebody other than whoever
 *   the site represents, is its author.
 * - `ImageObject` describes the pictures the nodes above are shown with. See
 *   `inc/schema/image-object.php`.
 *
 * Every node carries an `@id`, and the nodes refer to each other by it rather
 * than describing the same thing twice: the website's `publisher`, the
 * article's `author`, the page's `primaryImageOfPage`. A consumer reading the
 * graph joins them up.
 *
 * The graph is rendered on the front page, which is where a consumer looking
 * for the site itself reads, and on a singular post. It is not rendered for a
 * page the plugin asks search engines to ignore, nor for one whose content is
 * behind a password: a graph describes a page to a consumer that cannot read
 * it, so describing a page that is not to be read says what was meant to be
 * kept back.
 *
 * It is pretty printed, which a compressed response costs almost nothing for
 * and a person reading the source is helped by.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Schema;

use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;
use WP_Post;
use WP_User;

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

	bootstrap_post_settings();
}

/**
 * Get the base of every `@id` describing the site.
 *
 * The front page of the site: the nodes describing the site and whoever it
 * represents are the same ones whichever page they are read on, so they are
 * identified by the site rather than by the page.
 *
 * @return string The URL, with a trailing slash.
 */
function get_id_base() {
	return user_trailingslashit( home_url( '/' ) );
}

/**
 * Get the post the current request describes.
 *
 * @return WP_Post|null The post, null on a request describing none.
 */
function get_queried_post() {
	$post = get_queried_object();

	return is_singular() && $post instanceof WP_Post ? $post : null;
}

/**
 * Get the user the current request describes.
 *
 * @return WP_User|null The user, null on a request describing none.
 */
function get_queried_user() {
	$user = get_queried_object();

	return is_author() && $user instanceof WP_User ? $user : null;
}

/**
 * Whether the request is a later page of a post split by page breaks.
 *
 * @return bool Whether the request is past the first page of the post.
 */
function is_paged_post() {
	return (int) get_query_var( 'page', 0 ) > 1;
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
	$user = Settings\get_represented_user();

	return $user ? Person\get_id( $user ) : Organization\get_id();
}

/**
 * Get the node describing whoever the site represents.
 *
 * @return array The node.
 */
function get_publisher_node() {
	$user = Settings\get_represented_user();

	return $user ? Person\get_node( $user ) : Organization\get_node();
}

/**
 * Whether the current request renders the graph.
 *
 * The front page, a singular post, the archives listing posts and an
 * author's archive, none of which is described where the plugin asks search
 * engines to ignore it or its content needs a password.
 *
 * An archive is described on its first page alone: the pages of one archive
 * are one collection, and describing the second page as the collection says
 * the collection is the handful of posts it happens to hold.
 *
 * A search has no graph: the page is built from what was typed rather than
 * being a collection of the site's own.
 *
 * @return bool Whether to render the graph.
 */
function is_graph_request() {
	if ( is_feed() || is_embed() || is_404() || is_paged() ) {
		return false;
	}

	if ( is_search() ) {
		return false;
	}

	if ( ! is_front_page() && ! is_singular() && ! is_home() && ! is_archive() ) {
		return false;
	}

	$post = get_queried_post();

	/*
	 * Checked for the queried post alone: `post_password_required()` falls
	 * back to the global post, which on an archive is whichever post the
	 * loop last reached.
	 */
	if ( $post && post_password_required( $post ) ) {
		return false;
	}

	return ! Robots\is_noindexed();
}

/**
 * Get the graph of the current request.
 *
 * @return array The nodes of the graph. Empty when the request renders none.
 */
function get_graph() {
	$graph = is_graph_request() ? get_request_nodes() : array();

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
 * Get the nodes describing the current request.
 *
 * The page comes first, which is what a person reading the source of the page
 * is looking for, and the nodes it refers to follow it.
 *
 * @return array The nodes.
 */
function get_request_nodes() {
	$post = get_queried_post();

	/*
	 * The person the page describes: the author of the post being read, or
	 * whoever an author archive belongs to.
	 */
	$author = $post ? Person\get_post_author( $post ) : get_queried_user();

	/*
	 * The article is described on the first page of a post split by page
	 * breaks alone. Each page is a page of its own, and says so, but the post
	 * is one article: describing it again under the second page's ID would
	 * have two nodes claim to be the same writing.
	 */
	$nodes = array(
		WebPage\get_node(),
		$post && ! is_paged_post() ? Article\get_node( $post ) : false,
		$post ? ImageObject\get_primary_node( $post ) : false,
		WebSite\get_node(),
		get_publisher_node(),
		$author && ! Person\is_represented( $author ) ? Person\get_node( $author ) : false,
	);

	return array_values( array_filter( $nodes ) );
}

/**
 * Get the time a post was published, in the format the graph uses.
 *
 * @param WP_Post $post The post.
 * @return string The time, an empty string when the post has none.
 */
function get_published_time( $post ) {
	$published = get_post_time( DATE_W3C, true, $post );

	return is_string( $published ) ? $published : '';
}

/**
 * Get the time a post was last changed, in the format the graph uses.
 *
 * A post that has not been changed since it was published is described as
 * published alone: saying it was changed at the moment it was written tells a
 * consumer nothing, and reads as though it had been revised.
 *
 * @param WP_Post $post The post.
 * @return string The time, an empty string when the post has not been changed.
 */
function get_modified_time( $post ) {
	$modified  = get_post_modified_time( DATE_W3C, true, $post );
	$published = get_published_time( $post );

	if ( ! is_string( $modified ) || $published === $modified ) {
		return '';
	}

	return $modified;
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
