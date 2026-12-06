<?php
/**
 * Very Basic SEO: a post's own structured data settings.
 *
 * A post is described as whatever its post type's setting says, see
 * `Settings\get_post_type_schema_type()`, unless the post itself overrides it
 * in the editor: a page of questions is an `FAQPage` on a site whose pages
 * are web pages, and an announcement is a `NewsArticle` among blog entries.
 *
 * The override is stored in post meta, which the REST API is not given: the
 * block editor reads and writes it through the plugin's own field, see
 * `inc/rest.php`. A post described as its post type would describe it is not
 * stored at all, so a post type whose setting changes carries its posts with
 * it.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Schema;

use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Meta key a post's type is stored under.
 *
 * @var string
 */
// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The name of a meta key, not a query.
const POST_META_KEY = '_very_basic_seo_schema_type';

/**
 * Bootstrap the post settings.
 */
function bootstrap_post_settings() {
	// Run late so post types registered on init are included.
	add_action( 'init', __NAMESPACE__ . '\\register_schema_meta', 100 );

	add_filter( 'add_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
	add_filter( 'update_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
}

/**
 * Register the structured data post meta for the supported post types.
 */
function register_schema_meta() {
	foreach ( Robots\get_supported_post_types() as $post_type ) {
		register_post_meta(
			$post_type,
			POST_META_KEY,
			array(
				'type'              => 'string',
				'description'       => __( 'The Schema.org type the post is described as. An empty string for the setting of its post type.', 'very-basic-seo' ),
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => __NAMESPACE__ . '\\sanitize_schema_meta',
				'auth_callback'     => __NAMESPACE__ . '\\can_edit_schema_meta',
				'show_in_rest'      => false,
			)
		);
	}
}

/**
 * Sanitize a post's type.
 *
 * @param mixed $value Meta value.
 * @return string The type, an empty string for anything that is not one.
 */
function sanitize_schema_meta( $value ) {
	return is_string( $value ) && isset( Settings\get_schema_types()[ $value ] ) ? $value : '';
}

/**
 * Whether the user can edit a post's structured data meta.
 *
 * @param bool   $allowed  Whether the user can edit the meta.
 * @param string $meta_key The meta key.
 * @param int    $post_id  The post ID.
 * @param int    $user_id  The user ID.
 * @return bool Whether the user can edit the meta.
 */
function can_edit_schema_meta( $allowed, $meta_key, $post_id, $user_id ) {
	return user_can( $user_id, 'edit_post', $post_id );
}

/**
 * Prevent a post's type being stored when it is not an override.
 *
 * The filter is given every post meta, so the key is checked first.
 *
 * @param null|bool $check      Whether to short-circuit storing the meta.
 * @param int       $post_id    The post ID.
 * @param string    $meta_key   The meta key.
 * @param mixed     $meta_value The meta value.
 * @return null|bool Null to store the meta, true if the meta was deleted instead.
 */
function prevent_storing_default( $check, $post_id, $meta_key, $meta_value ) {
	if ( null !== $check || POST_META_KEY !== $meta_key ) {
		return $check;
	}

	if ( '' !== sanitize_schema_meta( $meta_value ) ) {
		return $check;
	}

	delete_post_meta( $post_id, $meta_key );
	return true;
}

/**
 * Get the type a post overrides its post type's setting with.
 *
 * @param WP_Post|int $post The post.
 * @return string The type, an empty string when the post overrides nothing.
 */
function get_post_setting( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return '';
	}

	return sanitize_schema_meta( get_post_meta( $post->ID, POST_META_KEY, true ) );
}

/**
 * Get the type a post is described as.
 *
 * @param WP_Post|int $post The post.
 * @return string The type.
 */
function get_post_schema_type( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return 'WebPage';
	}

	$override = get_post_setting( $post );

	return '' === $override ? Settings\get_post_type_schema_type( $post->post_type ) : $override;
}
