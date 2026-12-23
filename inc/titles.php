<?php
/**
 * Very Basic SEO: HTML titles.
 *
 * Renders the document title from the title templates of the settings, by
 * short circuiting Core's `wp_get_document_title()`:
 *
 * - Posts and pages: the post's own title, falling back to the post type's
 *   title setting.
 * - Terms: the taxonomy's title setting.
 * - Authors, dates and post formats: the archive's title setting.
 * - The front page: the home page title setting, whether the front page
 *   displays the latest posts or a static page.
 * - The posts page: the page's title, as any other post of its type.
 *
 * Search results and 404s have no template of their own: Core builds their
 * title as it does without the plugin. A request the plugin has no title for
 * is left to Core rather than given an empty title.
 *
 * The settings and the post's own title are templates: their placeholders are
 * replaced with the data of the request being rendered. HTML is removed last,
 * after the placeholders are replaced, so a value carrying markup can not put
 * tags in the title.
 *
 * A post's own title is stored in post meta, as its description is. It is
 * written through the plugin's REST API field, see `inc/rest.php`. Only an
 * empty title is not stored: a post left without one of its own follows its
 * post type. A title the writer typed is kept, whatever it says, including
 * one that reads the same as the post type's.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Titles;

use PWCC\VeryBasicSEO\Placeholders;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Terms;
use WP_Post;
use WP_Post_Type;
use WP_Term;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Meta key storing a post's title template.
 *
 * @var string
 */
const META_KEY = '_very_basic_seo_title';

/**
 * Bootstrap the title functionality.
 */
function bootstrap() {
	add_filter( 'pre_get_document_title', __NAMESPACE__ . '\\filter_document_title' );

	// Run late so post types registered on init are included.
	add_action( 'init', __NAMESPACE__ . '\\register_title_meta', 100 );

	add_filter( 'add_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
	add_filter( 'update_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
}

/**
 * Register the title post meta for the supported post types.
 *
 * The meta is not available to the REST API: it holds a template, which is
 * the plugin's working rather than the post's title, and is only sent to
 * users who can edit the post. The block editor reads and writes it through
 * the plugin's own REST API field instead, see `inc/rest.php`.
 */
function register_title_meta() {
	foreach ( Robots\get_supported_post_types() as $post_type ) {
		register_post_meta(
			$post_type,
			META_KEY,
			array(
				'type'              => 'string',
				'description'       => __( 'The post\'s SEO title, which may contain placeholders. An empty string for the post type\'s title.', 'very-basic-seo' ),
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => __NAMESPACE__ . '\\sanitize_title_meta',
				'auth_callback'     => __NAMESPACE__ . '\\can_edit_title_meta',
				'show_in_rest'      => false,
			)
		);
	}
}

/**
 * Sanitize the title post meta.
 *
 * The title is a template: it is sanitized as the settings holding templates
 * are, so its placeholders survive.
 *
 * @param mixed $value Meta value.
 * @return string The sanitized title.
 */
function sanitize_title_meta( $value ) {
	return Settings\sanitize_title_template( $value );
}

/**
 * Whether the user can edit a post's title meta.
 *
 * @param bool   $allowed  Whether the user can edit the meta.
 * @param string $meta_key The meta key.
 * @param int    $post_id  The post ID.
 * @param int    $user_id  The user ID.
 * @return bool Whether the user can edit the meta.
 */
function can_edit_title_meta( $allowed, $meta_key, $post_id, $user_id ) {
	return user_can( $user_id, 'edit_post', $post_id );
}

/**
 * Prevent an empty title being stored.
 *
 * A post with nothing written in its title has no title of its own, so the
 * meta is deleted instead of an empty value being stored: an empty row and a
 * missing one would mean the same thing, and the post follows its post type
 * either way.
 *
 * Nothing else is turned away. A title that reads the same as the post type's
 * is the writer's, and is kept as it was typed: the post holds the title it
 * was given rather than quietly following a setting that may be changed later.
 *
 * The value arrives sanitized, as Core sanitizes meta before this filter, so
 * a title of nothing but whitespace is already an empty string by now. It is
 * trimmed again for a post type the meta is not registered for.
 *
 * @param null|bool $check      Whether to short-circuit storing the meta.
 * @param int       $post_id    The post ID.
 * @param string    $meta_key   The meta key.
 * @param mixed     $meta_value The meta value.
 * @return null|bool Null to store the meta, true if the meta was deleted instead.
 */
function prevent_storing_default( $check, $post_id, $meta_key, $meta_value ) {
	if ( META_KEY !== $meta_key || null !== $check ) {
		return $check;
	}

	if ( is_string( $meta_value ) && '' !== trim( $meta_value ) ) {
		return $check;
	}

	delete_post_meta( $post_id, META_KEY );
	return true;
}

/**
 * Get a post's own title template.
 *
 * @param WP_Post|int $post The post.
 * @return string The title template, an empty string if the post has none.
 */
function get_post_title_template( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return '';
	}

	$template = get_post_meta( $post->ID, META_KEY, true );

	return is_string( $template ) ? trim( $template ) : '';
}

/**
 * Get the document title rendered for a post.
 *
 * The title the post is given when it is viewed on its own, with its
 * placeholders replaced. The `very_basic_seo_document_title` filter is not
 * applied: it is given the request being rendered, which this is not.
 *
 * @param WP_Post|int $post The post.
 * @return string The document title, an empty string if there is none.
 */
function get_rendered_title( $post ) {
	return clean_title( get_singular_title( get_post( $post ) ) );
}

/**
 * Filter the document title of the current request.
 *
 * Core builds the title of a request this returns nothing for, as it does
 * without the plugin.
 *
 * The title is escaped. Core returns a title from `pre_get_document_title` as
 * it is, without the escaping it gives a title it builds, and prints it in the
 * `<title>` element. The title is plain text, with its HTML entities decoded,
 * so a title holding `&lt;/title&gt;` as text would otherwise close the
 * element. Code reading `wp_get_document_title()` gets escaped HTML, as it does
 * from Core, and converts it back to plain text where it needs text.
 *
 * @param string $title The document title, an empty string by default.
 * @return string The document title, escaped for HTML.
 */
function filter_document_title( $title ) {
	if ( is_string( $title ) && '' !== $title ) {
		// Another plugin has titled the request.
		return $title;
	}

	return esc_html( get_document_title() );
}

/**
 * Get the document title of the current request.
 *
 * @return string The document title, an empty string if there is none.
 */
function get_document_title() {
	if ( is_feed() || is_embed() ) {
		return '';
	}

	$object = get_queried_object();
	$type   = false;
	$title  = '';

	if ( is_search() || is_404() ) {
		// No title by default, the filter may add one.
		$type = false;
	} elseif ( is_front_page() ) {
		/*
		 * The front page is the front page, whichever page displays it: it is
		 * given the home page setting rather than a page's own title.
		 */
		$type  = 'home';
		$title = Placeholders\replace( Settings\get_home_title(), 'home' );
	} elseif ( is_singular() || ( is_home() && $object instanceof WP_Post ) ) {
		// A singular post, or the posts page, which is a page like any other.
		$type  = 'singular';
		$title = get_singular_title( $object );
	} elseif ( is_tax( 'post_format' ) && $object instanceof WP_Term ) {
		$type  = 'term';
		$title = get_template_title( 'archive_titles', 'post_format', 'post_format', $object );
	} elseif ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
		$type  = 'term';
		$title = get_term_title( $object );
	} elseif ( is_post_type_archive() && $object instanceof WP_Post_Type ) {
		$type  = 'post_type_archive';
		$title = get_template_title( 'post_type_archive_titles', $object->name, 'post_type_archive', $object );
	} elseif ( is_author() && $object instanceof WP_User ) {
		$type  = 'author';
		$title = get_template_title( 'archive_titles', 'author', 'author', $object );
	} elseif ( is_date() ) {
		$type  = 'date';
		$title = get_template_title( 'archive_titles', 'date', 'date' );
	}

	/**
	 * Filters the document title of the current request.
	 *
	 * Runs on every front end request, including those the plugin has no
	 * title for, so titles can be added as well as modified or removed.
	 * Return an empty value, eg false, null or an empty string, to leave the
	 * title to WordPress, which builds it as it does without the plugin.
	 *
	 * The filtered title has HTML removed and whitespace collapsed.
	 *
	 * @param string       $title          The document title, an empty string if there is none.
	 * @param string|false $type           The request type: singular (a post, or the posts page),
	 *                                     home (the front page), term, post_type_archive, author
	 *                                     or date. False for other requests, eg search results
	 *                                     and 404s.
	 * @param mixed        $queried_object The queried object.
	 */
	$title = apply_filters( 'very_basic_seo_document_title', $title, $type, $object );

	return clean_title( $title );
}

/**
 * Get the document title of a singular request.
 *
 * The post's own title is used first, then the post type's title setting.
 *
 * @param WP_Post|mixed $post The post.
 * @return string The document title, an empty string if there is none.
 */
function get_singular_title( $post ) {
	if ( ! $post instanceof WP_Post ) {
		return '';
	}

	$template = get_post_title_template( $post );

	if ( '' !== $template ) {
		$title = Placeholders\replace( $template, 'post', $post );

		if ( '' !== $title ) {
			return $title;
		}
	}

	return Placeholders\replace( Settings\get_post_type_title( $post->post_type ), 'post', $post );
}

/**
 * Get the document title of a term archive.
 *
 * The term's own title is used first, then the taxonomy's title setting.
 *
 * @param WP_Term $term The term.
 * @return string The document title, an empty string if there is none.
 */
function get_term_title( $term ) {
	$template = Terms\get_term_setting( $term, 'title' );

	if ( '' !== $template ) {
		$title = Placeholders\replace( $template, 'taxonomy', $term );

		if ( '' !== $title ) {
			return $title;
		}
	}

	return get_template_title( 'taxonomy_titles', $term->taxonomy, 'taxonomy', $term );
}

/**
 * Get a document title from a setting storing templates.
 *
 * @param string $setting        Name of the setting storing the templates.
 * @param string $key            Key of the template, eg a taxonomy or archive name.
 * @param string $context        Placeholder context of the template.
 * @param mixed  $queried_object Optional. The queried object.
 * @return string The document title, an empty string if there is none.
 */
function get_template_title( $setting, $key, $context, $queried_object = null ) {
	return Placeholders\replace( Settings\get_template( $setting, $key ), $context, $queried_object );
}

/**
 * Convert a title to plain text.
 *
 * Removes HTML, decodes HTML entities and collapses whitespace. The title is
 * escaped when it is output.
 *
 * @param mixed $title The title.
 * @return string The cleaned title.
 */
function clean_title( $title ) {
	if ( ! is_string( $title ) ) {
		return '';
	}

	$title = wp_strip_all_tags( $title );
	$title = html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$title = preg_replace( '/[' . Placeholders\WHITESPACE . ']+/u', ' ', $title );

	return trim( (string) $title );
}
