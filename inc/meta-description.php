<?php
/**
 * Very Basic SEO: Meta descriptions.
 *
 * Renders a `<meta name="description">` tag based on data WordPress already
 * stores:
 *
 * - Posts and pages: the excerpt, falling back to an excerpt generated from
 *   the content. Password protected posts have no description.
 * - Posts page: the page's excerpt.
 * - Terms: the term description.
 * - Authors: the author's biographical info.
 * - Front page displaying the latest posts: the site tagline.
 *
 * The home page description setting takes priority on the front page,
 * whether it displays the latest posts or a static page.
 *
 * Descriptions have HTML removed and whitespace collapsed. No tag is rendered
 * if the description is empty.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\MetaDescription;

use PWCC\VeryBasicSEO\Settings;
use WP_Post;
use WP_Term;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the meta description functionality.
 */
function bootstrap() {
	// Render alongside the title tag, which Core renders at priority 1.
	add_action( 'wp_head', __NAMESPACE__ . '\\render_meta_description', 1 );
}

/**
 * Render the meta description of the current request.
 */
function render_meta_description() {
	$description = get_meta_description();

	if ( '' === $description ) {
		return;
	}

	echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
}

/**
 * Get the meta description of the current request.
 *
 * @return string The meta description, an empty string if there is none.
 */
function get_meta_description() {
	if ( is_feed() || is_embed() ) {
		return '';
	}

	$object      = get_queried_object();
	$type        = false;
	$description = '';

	if ( is_search() || is_404() ) {
		// No description by default, the filter may add one.
		$type = false;
	} elseif ( is_singular() ) {
		$type        = 'singular';
		$description = get_post_description( $object );
	} elseif ( is_home() ) {
		$type = 'home';

		$description = $object instanceof WP_Post
			// The posts page, when the front page displays a static page.
			? get_post_description( $object )
			// The front page displaying the latest posts.
			: clean_description( get_option( 'blogdescription' ) );
	} elseif ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
		$type        = 'term';
		$description = clean_description( $object->description );
	} elseif ( is_author() && $object instanceof WP_User ) {
		$type        = 'author';
		$description = clean_description( get_the_author_meta( 'description', $object->ID ) );
	}

	// The home page description setting takes priority on the front page.
	if ( is_front_page() ) {
		$home_description = clean_description( Settings\get_setting( 'home_description' ) );

		if ( '' !== $home_description ) {
			$description = $home_description;
		}
	}

	/**
	 * Filters the meta description of the current request.
	 *
	 * Runs on every front end request, including those without a description,
	 * so descriptions can be added as well as modified or removed. Return an
	 * empty value, eg false, null or an empty string, to prevent the meta
	 * description from being output.
	 *
	 * The filtered description has HTML removed and whitespace collapsed.
	 *
	 * @param string       $description    The meta description, an empty string if there is none.
	 * @param string|false $type           The request type: singular, home (the front page displaying
	 *                                     the latest posts or the posts page), term or author. False
	 *                                     for other requests, eg search results and 404s.
	 * @param mixed        $queried_object The queried object.
	 */
	$description = apply_filters( 'very_basic_seo_meta_description', $description, $type, $object );

	return clean_description( $description );
}

/**
 * Get the meta description of a post.
 *
 * Uses the post's excerpt, falling back to an excerpt generated from the
 * content. The generated excerpt is limited to the excerpt length used by
 * Core, without Core's "more" text.
 *
 * The content's filters are not applied to avoid other plugins' output, eg
 * sharing links, being included in the description.
 *
 * @param WP_Post|mixed $post The post.
 * @return string The meta description, an empty string if there is none.
 */
function get_post_description( $post ) {
	if ( ! $post instanceof WP_Post || '' !== $post->post_password ) {
		return '';
	}

	$excerpt = clean_description( $post->post_excerpt );
	if ( '' !== $excerpt ) {
		return $excerpt;
	}

	$content = strip_shortcodes( $post->post_content );
	$content = excerpt_remove_blocks( $content );
	$content = clean_description( $content );

	if ( '' === $content ) {
		return '';
	}

	/** This filter is documented in wp-includes/formatting.php */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
	$excerpt_length = (int) apply_filters( 'excerpt_length', 55 );

	return wp_trim_words( $content, $excerpt_length, '' );
}

/**
 * Convert a description to plain text.
 *
 * Removes HTML, decodes HTML entities and collapses whitespace. The
 * description is escaped when it is output.
 *
 * @param mixed $description The description.
 * @return string The cleaned description.
 */
function clean_description( $description ) {
	if ( ! is_string( $description ) ) {
		return '';
	}

	$description = wp_strip_all_tags( $description );
	$description = html_entity_decode( $description, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$description = preg_replace( '/\s+/u', ' ', $description );

	return trim( (string) $description );
}
