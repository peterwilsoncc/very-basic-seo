<?php
/**
 * Very Basic SEO: Robots meta tag.
 *
 * Adds `noindex` directives to WordPress Core's robots meta tag via the
 * `wp_robots` API:
 *
 * - Posts: a per-post setting of default, index or noindex, stored in post
 *   meta. The default is not stored, posts using it follow their post type's
 *   setting.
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
 * The meta is available to the REST API, used by the block editor to update
 * it. Post meta is only included in the REST API for post types supporting
 * custom fields, so support is added.
 */
function register_robots_meta() {
	foreach ( get_supported_post_types() as $post_type ) {
		if ( ! post_type_supports( $post_type, 'custom-fields' ) ) {
			add_post_type_support( $post_type, 'custom-fields' );
		}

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
				'show_in_rest'      => array(
					'schema' => array(
						'type' => 'string',
						'enum' => array_merge( array( '' ), META_VALUES ),
					),
				),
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

	$robots['noindex'] = true;

	if ( empty( $robots['nofollow'] ) ) {
		$robots['follow'] = true;
	}

	return $robots;
}
