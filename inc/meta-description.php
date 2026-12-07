<?php
/**
 * Very Basic SEO: Meta descriptions.
 *
 * Renders a `<meta name="description">` tag based on data WordPress already
 * stores:
 *
 * - Posts and pages: the post's own description, falling back to the excerpt,
 *   then to the post type's description setting, then to an excerpt generated
 *   from the content. Password protected posts have no description. Pages are
 *   given excerpt support, as WordPress does not support them by default.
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
 * A post's own description is stored in post meta, written in the block
 * editor and saved with the post through the plugin's REST API field, see
 * `inc/rest.php`. Only an empty description is not stored: a post left
 * without one of its own follows its post type. A description the writer
 * typed is kept, whatever it says, including one that reads the same as the
 * post type's.
 *
 * The settings and the post's own description are templates: their
 * placeholders are replaced with the data of the request being rendered.
 *
 * Descriptions have HTML removed and whitespace collapsed. No tag is rendered
 * if the description is empty.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\MetaDescription;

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
 * Meta key storing a post's description.
 *
 * @var string
 */
const META_KEY = '_very_basic_seo_search_description';

/**
 * Bootstrap the meta description functionality.
 */
function bootstrap() {
	// Render alongside the title tag, which Core renders at priority 1.
	add_action( 'wp_head', __NAMESPACE__ . '\\render_meta_description', 1 );
	add_action( 'init', __NAMESPACE__ . '\\add_page_excerpt_support' );

	// Run late so post types registered on init are included.
	add_action( 'init', __NAMESPACE__ . '\\register_description_meta', 100 );

	add_filter( 'add_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
	add_filter( 'update_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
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
 * Register the description post meta for the supported post types.
 *
 * The meta is not available to the REST API: it holds a template, which is
 * the plugin's working rather than the post's description, and is only sent
 * to users who can edit the post. The block editor reads and writes it
 * through the plugin's own REST API field instead, see `inc/rest.php`.
 */
function register_description_meta() {
	foreach ( Robots\get_supported_post_types() as $post_type ) {
		register_post_meta(
			$post_type,
			META_KEY,
			array(
				'type'              => 'string',
				'description'       => __( 'The post\'s meta description, which may contain placeholders. An empty string for the post type\'s description.', 'very-basic-seo' ),
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => __NAMESPACE__ . '\\sanitize_description_meta',
				'auth_callback'     => __NAMESPACE__ . '\\can_edit_description_meta',
				'show_in_rest'      => false,
			)
		);
	}
}

/**
 * Sanitize the description post meta.
 *
 * The description is a template: it is sanitized as the settings holding
 * templates are, so its placeholders survive.
 *
 * @param mixed $value Meta value.
 * @return string The sanitized description.
 */
function sanitize_description_meta( $value ) {
	return Settings\sanitize_description_template( $value );
}

/**
 * Whether the user can edit a post's description meta.
 *
 * @param bool   $allowed  Whether the user can edit the meta.
 * @param string $meta_key The meta key.
 * @param int    $post_id  The post ID.
 * @param int    $user_id  The user ID.
 * @return bool Whether the user can edit the meta.
 */
function can_edit_description_meta( $allowed, $meta_key, $post_id, $user_id ) {
	return user_can( $user_id, 'edit_post', $post_id );
}

/**
 * Prevent an empty description being stored.
 *
 * A post with nothing written in its description has none of its own, so the
 * meta is deleted instead of an empty value being stored: an empty row and a
 * missing one would mean the same thing, and the post follows its post type
 * either way.
 *
 * Nothing else is turned away, as the title does the same: see
 * `Titles\prevent_storing_default()`.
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
 * Get a post's own description template.
 *
 * @param WP_Post|int $post The post.
 * @return string The description template, an empty string if the post has none.
 */
function get_post_description_template( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return '';
	}

	$template = get_post_meta( $post->ID, META_KEY, true );

	return is_string( $template ) ? trim( $template ) : '';
}

/**
 * Get the meta description rendered for a post.
 *
 * The description the post is given when it is viewed on its own, with its
 * placeholders replaced. The `very_basic_seo_meta_description` filter is not
 * applied: it is given the request being rendered, which this is not.
 *
 * @param WP_Post|int $post The post.
 * @return string The meta description, an empty string if there is none.
 */
function get_rendered_description( $post ) {
	return get_singular_description( get_post( $post ) );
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
		$description = get_term_description_text( $object );
	} elseif ( is_post_type_archive() && $object instanceof WP_Post_Type ) {
		$type        = 'post_type_archive';
		$description = get_post_type_archive_description( $object );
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
	 *                                     the latest posts or the posts page), term,
	 *                                     post_type_archive, author or date. False for other
	 *                                     requests, eg search results and 404s.
	 * @param mixed        $queried_object The queried object.
	 */
	$description = apply_filters( 'very_basic_seo_meta_description', $description, $type, $object );

	return clean_description( $description );
}

/**
 * Get the meta description of a singular request.
 *
 * The post's own description is used first, then its excerpt, then the post
 * type's description setting, then an excerpt generated from the post's
 * content.
 *
 * @param WP_Post|mixed $post The post.
 * @return string The meta description, an empty string if there is none.
 */
function get_singular_description( $post ) {
	if ( ! $post instanceof WP_Post || '' !== $post->post_password ) {
		return '';
	}

	$template = get_post_description_template( $post );

	if ( '' !== $template ) {
		$description = clean_description( Placeholders\replace( $template, 'post', $post ) );

		if ( '' !== $description ) {
			return $description;
		}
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
 * Get the meta description of a term.
 *
 * The term's own meta description is used first, then the description the
 * term was given in WordPress, then the taxonomy's setting.
 *
 * @param WP_Term $term The term.
 * @return string The meta description, an empty string if there is none.
 */
function get_term_description_text( $term ) {
	$template = Terms\get_term_setting( $term, 'description' );

	if ( '' !== $template ) {
		$description = clean_description( Placeholders\replace( $template, 'taxonomy', $term ) );

		if ( '' !== $description ) {
			return $description;
		}
	}

	$description = clean_description( $term->description );

	if ( '' !== $description ) {
		return $description;
	}

	return get_term_template_description( $term );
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
 * Get the meta description of a post type archive.
 *
 * The post type's template, falling back to the default, which is the
 * description the post type was registered with: the only description
 * WordPress holds for an archive of them.
 *
 * The template is read with `Settings\get_post_type_archive_description()`
 * rather than `get_template_description()`, so the default applies to the
 * archive as it does to its title. The other archives only have a
 * description once their template is set, see `get_template_description()`.
 *
 * @param WP_Post_Type $post_type The post type.
 * @return string The meta description, an empty string if there is none.
 */
function get_post_type_archive_description( $post_type ) {
	if ( ! $post_type instanceof WP_Post_Type ) {
		return '';
	}

	return clean_description(
		Placeholders\replace(
			Settings\get_post_type_archive_description( $post_type->name ),
			'post_type_archive',
			$post_type
		)
	);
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
 * content.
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

	return get_generated_excerpt( $post );
}

/**
 * Get the description generated from a post's content.
 *
 * The post's own excerpt is not considered: this is the description a post
 * falls back to when it has none. The excerpt is limited to the excerpt
 * length used by Core, without Core's "more" text.
 *
 * The content's filters are not applied to avoid other plugins' output, eg
 * sharing links, being included in the description.
 *
 * @param WP_Post|int $post The post.
 * @return string The generated excerpt, an empty string if there is none.
 */
function get_generated_excerpt( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post || '' !== $post->post_password ) {
		return '';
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
