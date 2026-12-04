<?php
/**
 * Very Basic SEO: Robots meta tag.
 *
 * Adds `noindex` directives to WordPress Core's robots meta tag via the
 * `wp_robots` API:
 *
 * - Posts: a per-post setting of default, index or noindex, stored in post
 *   meta and read and written through the plugin's REST API field, see
 *   `inc/rest.php`. The default is not stored, posts using it follow their
 *   post type's setting.
 * - Post types: site-wide settings of whether posts are indexed by default,
 *   indexed unless set otherwise.
 * - Date, author and post format archives: site-wide settings, off by default.
 *
 * Directives are only added, never removed, so Core's directives such as the
 * site-wide "Discourage search engines" setting take priority.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Robots;

use PWCC\VeryBasicSEO\Settings;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Meta key storing a post's robots setting.
 *
 * @var string
 */
const META_KEY = '_very_basic_seo_robots';

/**
 * Valid stored values of the robots setting. The default is not stored.
 *
 * @var string[]
 */
const META_VALUES = array( 'index', 'noindex' );

/**
 * The robots directives a post can set.
 *
 * Each is set to true to add the directive, to false to override a directive
 * the post type or the site would add, or to null to follow them. The
 * directives a post sets are a subset of those the robots meta tag renders:
 * the rest are Core's and other plugins' to add.
 *
 * Adding a directive here means storing it as well: see
 * get_post_robots_settings() and set_post_robots_setting().
 *
 * @var string[]
 */
const POST_SETTINGS = array( 'noindex' );

/**
 * Bootstrap the robots functionality.
 */
function bootstrap() {
	// Run late so post types registered on init are included.
	add_action( 'init', __NAMESPACE__ . '\\register_robots_meta', 100 );

	add_filter( 'add_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
	add_filter( 'update_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );

	add_filter( 'wp_robots', __NAMESPACE__ . '\\filter_wp_robots' );
}

/**
 * Get the post types supporting the robots setting.
 *
 * Public, viewable post types, excluding attachments.
 *
 * @return string[] Post type names.
 */
function get_supported_post_types() {
	$post_types = array_filter(
		get_post_types( array( 'public' => true ) ),
		'is_post_type_viewable'
	);

	return array_values( array_diff( $post_types, array( 'attachment' ) ) );
}

/**
 * Get a post type's default robots setting.
 *
 * Applies to posts using the default setting.
 *
 * @param string $post_type Post type name.
 * @return string index or noindex.
 */
function get_post_type_robots( $post_type ) {
	$noindexed = Settings\get_setting( 'noindex_post_types' );

	if ( is_array( $noindexed ) && in_array( $post_type, $noindexed, true ) ) {
		return 'noindex';
	}

	return 'index';
}

/**
 * Whether a post should not be indexed by search engines.
 *
 * The post's own setting takes priority, posts using the default follow
 * their post type's setting.
 *
 * @param WP_Post|int $post The post.
 * @return bool Whether the post should not be indexed.
 */
function is_post_noindexed( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return false;
	}

	$robots = get_post_robots( $post );

	if ( '' === $robots ) {
		$robots = get_post_type_robots( $post->post_type );
	}

	return 'noindex' === $robots;
}

/**
 * Register the robots post meta for the supported post types.
 *
 * The meta is not available to the REST API: the block editor reads and
 * writes it through the plugin's own field, which sends the setting
 * alongside the directives it renders. See `inc/rest.php`.
 */
function register_robots_meta() {
	foreach ( get_supported_post_types() as $post_type ) {
		register_post_meta(
			$post_type,
			META_KEY,
			array(
				'type'              => 'string',
				'description'       => __( 'Whether search engines should index the post: an empty string for the default, index or noindex.', 'very-basic-seo' ),
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => __NAMESPACE__ . '\\sanitize_robots_meta',
				'auth_callback'     => __NAMESPACE__ . '\\can_edit_robots_meta',
				'show_in_rest'      => false,
			)
		);
	}
}

/**
 * Sanitize the robots post meta.
 *
 * @param mixed $value Meta value.
 * @return string The value if valid, an empty string for the default.
 */
function sanitize_robots_meta( $value ) {
	return in_array( $value, META_VALUES, true ) ? $value : '';
}

/**
 * Whether the user can edit a post's robots meta.
 *
 * @param bool   $allowed  Whether the user can edit the meta.
 * @param string $meta_key The meta key.
 * @param int    $post_id  The post ID.
 * @param int    $user_id  The user ID.
 * @return bool Whether the user can edit the meta.
 */
function can_edit_robots_meta( $allowed, $meta_key, $post_id, $user_id ) {
	return user_can( $user_id, 'edit_post', $post_id );
}

/**
 * Prevent the default robots setting being stored.
 *
 * Any value other than index or noindex is the default, so the meta is
 * deleted instead of being stored.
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

	if ( in_array( $meta_value, META_VALUES, true ) ) {
		return $check;
	}

	delete_post_meta( $post_id, META_KEY );
	return true;
}

/**
 * Get a post's robots setting.
 *
 * @param WP_Post|int $post The post.
 * @return string index or noindex, an empty string for the default.
 */
function get_post_robots( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return '';
	}

	return sanitize_robots_meta( get_post_meta( $post->ID, META_KEY, true ) );
}

/**
 * Get the robots directives a post sets itself.
 *
 * The directives of POST_SETTINGS, each true, false or null. They are the
 * post's own settings, not the directives it renders: see
 * get_post_robots_directives() for those.
 *
 * @param WP_Post|int $post The post.
 * @return array<string, bool|null> The directives the post sets, keyed by directive.
 */
function get_post_robots_settings( $post ) {
	$robots = get_post_robots( $post );

	return array(
		'noindex' => '' === $robots ? null : 'noindex' === $robots,
	);
}

/**
 * Set a robots directive of a post.
 *
 * A directive the post does not set is deleted rather than stored, as the
 * settings storing a default are: see prevent_storing_default().
 *
 * @param int       $post_id   The post ID.
 * @param string    $directive The directive, one of POST_SETTINGS.
 * @param bool|null $set       True to add the directive, false to override an
 *                             inherited one, null to follow it.
 * @return bool Whether the directive is one a post can set.
 */
function set_post_robots_setting( $post_id, $directive, $set ) {
	if ( 'noindex' !== $directive ) {
		return false;
	}

	if ( null === $set ) {
		$value = '';
	} else {
		$value = $set ? 'noindex' : 'index';
	}

	update_post_meta( $post_id, META_KEY, $value );

	return true;
}

/**
 * Whether the current request should not be indexed by search engines.
 *
 * Only considers the plugin's settings, not Core's directives.
 *
 * @return bool Whether the request should not be indexed.
 */
function is_noindexed() {
	$object = get_queried_object();

	// Posts, pages and the posts page.
	if ( ( is_singular() || is_home() ) && $object instanceof WP_Post ) {
		return is_post_noindexed( $object );
	}

	if ( is_date() ) {
		return (bool) Settings\get_setting( 'noindex_date_archives' );
	}

	if ( is_author() ) {
		return (bool) Settings\get_setting( 'noindex_author_archives' );
	}

	if ( is_tax( 'post_format' ) ) {
		return (bool) Settings\get_setting( 'noindex_post_format_archives' );
	}

	return false;
}

/**
 * Add the noindex directive to the robots meta tag.
 *
 * Adds `follow` too, unless another directive has added `nofollow`.
 *
 * @param array $robots Robots directives.
 * @return array Modified robots directives.
 */
function filter_wp_robots( $robots ) {
	if ( ! is_noindexed() ) {
		return $robots;
	}

	return add_noindex( $robots );
}

/**
 * Add the noindex directive to a set of robots directives.
 *
 * @param array $robots Robots directives.
 * @return array Modified robots directives.
 */
function add_noindex( $robots ) {
	$robots['noindex'] = true;

	if ( empty( $robots['nofollow'] ) ) {
		$robots['follow'] = true;
	}

	return $robots;
}

/**
 * Get the robots directives rendered for a post.
 *
 * The directives a post is given when it is viewed on its own, which is what
 * the `wp_robots` filter builds for the request being rendered. The filter is
 * applied here for the post instead, with this plugin's own callback replaced
 * by one answering for that post rather than for the current request.
 *
 * Core's callbacks answer for the site, eg its "Discourage search engines"
 * setting, so they need no such treatment. A callback of another plugin that
 * reads the current request sees the request being made, which outside the
 * front end is not the post.
 *
 * @param WP_Post|int $post The post.
 * @return array The robots directives, keyed by directive.
 */
function get_post_robots_directives( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return array();
	}

	$noindexed = is_post_noindexed( $post );
	$callback  = static function ( $robots ) use ( $noindexed ) {
		return $noindexed ? add_noindex( $robots ) : $robots;
	};

	remove_filter( 'wp_robots', __NAMESPACE__ . '\\filter_wp_robots' );
	add_filter( 'wp_robots', $callback );

	/** This filter is documented in wp-includes/robots-template.php */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
	$robots = apply_filters( 'wp_robots', array() );

	remove_filter( 'wp_robots', $callback );
	add_filter( 'wp_robots', __NAMESPACE__ . '\\filter_wp_robots' );

	return $robots;
}

/**
 * Get the robots directives rendered for a post, as the meta tag holds them.
 *
 * Formatted as `wp_robots()` formats them, eg `max-image-preview:large,
 * noindex, follow`.
 *
 * @param WP_Post|int $post The post.
 * @return string The directives, an empty string if there are none.
 */
function get_rendered_robots( $post ) {
	$directives = array();

	foreach ( get_post_robots_directives( $post ) as $directive => $value ) {
		if ( is_string( $value ) ) {
			$directives[] = "{$directive}:{$value}";
		} elseif ( $value ) {
			$directives[] = $directive;
		}
	}

	return implode( ', ', $directives );
}
