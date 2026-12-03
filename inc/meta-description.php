<?php
/**
 * Very Basic SEO: Meta descriptions.
 *
 * Renders a `<meta name="description">` tag based on data WordPress already
 * stores:
 *
 * - Posts and pages: the excerpt, falling back to the post type's description
 *   setting, then to an excerpt generated from the content. Password
 *   protected posts have no description. Pages are given excerpt support, as
 *   WordPress does not support them by default.
 * - Posts page: the page's excerpt.
 * - Terms: the term description, falling back to the taxonomy's setting.
 * - Authors: the author's biographical info, falling back to the author
 *   archives setting.
 * - Date archives: the date archives setting.
 * - Front page displaying the latest posts: the site tagline.
 *
 * The home page description setting takes priority on the front page,
 * whether it displays the latest posts or a static page.
 *
 * The settings are templates: their placeholders are replaced with the data
 * of the request being rendered.
 *
 * Descriptions have HTML removed and whitespace collapsed. No tag is rendered
 * if the description is empty.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\MetaDescription;

use PWCC\VeryBasicSEO\Placeholders;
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
	add_action( 'init', __NAMESPACE__ . '\\add_page_excerpt_support' );
}

/**
 * Add excerpt support to pages.
 *
 * Pages do not support excerpts in WordPress, so a page's description is
 * generated from its content with no way to write one. The excerpt is the
 * description the plugin uses, so pages are given the support the other post
 * types have.
 */
function add_page_excerpt_support() {
	add_post_type_support( 'page', 'excerpt' );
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
		$description = get_singular_description( $object );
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

		if ( '' === $description ) {
			$description = get_term_template_description( $object );
		}
	} elseif ( is_author() && $object instanceof WP_User ) {
		$type        = 'author';
		$description = clean_description( get_the_author_meta( 'description', $object->ID ) );

		if ( '' === $description ) {
			$description = get_template_description( 'archive_descriptions', 'author', 'author', $object );
		}
	} elseif ( is_date() ) {
		$type        = 'date';
		$description = get_template_description( 'archive_descriptions', 'date', 'date' );
	}

	// The home page description setting takes priority on the front page.
	if ( is_front_page() ) {
		$home_description = clean_description( Placeholders\replace( Settings\get_setting( 'home_description' ), 'home' ) );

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
	 *                                     the latest posts or the posts page), term, author or date.
	 *                                     False for other requests, eg search results and 404s.
	 * @param mixed        $queried_object The queried object.
	 */
	$description = apply_filters( 'very_basic_seo_meta_description', $description, $type, $object );

	return clean_description( $description );
}

/**
 * Get the meta description of a singular request.
 *
 * The post's own excerpt is used first, then the post type's description
 * setting, then an excerpt generated from the post's content.
 *
 * @param WP_Post|mixed $post The post.
 * @return string The meta description, an empty string if there is none.
 */
function get_singular_description( $post ) {
	if ( ! $post instanceof WP_Post || '' !== $post->post_password ) {
		return '';
	}

	$excerpt = clean_description( $post->post_excerpt );

	if ( '' !== $excerpt ) {
		return $excerpt;
	}

	$description = get_template_description( 'post_type_descriptions', $post->post_type, 'post', $post );

	if ( '' !== $description ) {
		return $description;
	}

	return get_post_description( $post );
}

/**
 * Get the meta description of a term from its taxonomy's setting.
 *
 * Post formats have their own setting, with the archives.
 *
 * @param WP_Term $term The term.
 * @return string The meta description, an empty string if there is none.
 */
function get_term_template_description( $term ) {
	if ( 'post_format' === $term->taxonomy ) {
		return get_template_description( 'archive_descriptions', 'post_format', 'taxonomy', $term );
	}

	return get_template_description( 'taxonomy_descriptions', $term->taxonomy, 'taxonomy', $term );
}

/**
 * Get a meta description from a setting storing templates.
 *
 * @param string $setting        Name of the setting storing the templates.
 * @param string $key            Key of the template, eg a post type or taxonomy name.
 * @param string $context        Placeholder context of the template.
 * @param mixed  $queried_object Optional. The queried object.
 * @return string The meta description, an empty string if there is none.
 */
function get_template_description( $setting, $key, $context, $queried_object = null ) {
	$templates = Settings\get_setting( $setting );

	if ( ! is_array( $templates ) || ! isset( $templates[ $key ] ) ) {
		return '';
	}

	return clean_description( Placeholders\replace( $templates[ $key ], $context, $queried_object ) );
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
