<?php
/**
 * Very Basic SEO: Robots meta tag.
 *
 * Adds `noindex` directives to WordPress Core's robots meta tag via the
 * `wp_robots` API:
 *
 * - Posts: the directives of POST_SETTINGS, each set, overridden or followed,
 *   stored one directive to a post meta key and read and written through the
 *   plugin's REST API field, see `inc/rest.php`. A directive the post follows
 *   is not stored, and falls back to its post type's setting.
 * - Terms: the same directives for a term's archive, stored in its term meta
 *   and read and written through the plugin's REST API field as a post's are,
 *   see `inc/terms.php`. A directive the term follows falls back to its
 *   taxonomy's setting.
 * - Post types: site-wide settings of whether posts are indexed by default,
 *   indexed unless set otherwise.
 * - Date, author and post format archives: site-wide settings, off by default.
 * - Paged archives: a site-wide setting hiding every page of an archive after
 *   the first, off by default. It applies to every archive, the posts page
 *   included, and an archive has no setting of its own to override it with.
 *
 * Directives are only added, never removed, so Core's directives take
 * priority. The site-wide "Discourage search engines" setting of Settings >
 * Reading overrides the settings here outright: while it is on, every page is
 * reported and rendered as noindex, whatever the settings say. The settings
 * stay editable, and are given back as they were when it is turned off. See
 * does_site_discourage_search_indexing().
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Robots;

use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Terms;
use WP_Post;
use WP_Post_Type;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * The robots directives a post can set, and how each is stored.
 *
 * A post sets a directive, overrides one it would otherwise be given, or
 * follows what it is given: true, false or null as the REST API sends them,
 * see `inc/rest.php`. The directives a post can set are a subset of those the
 * robots meta tag renders: the rest are Core's and other plugins' to add.
 *
 * Each directive is stored in a post meta key of its own, holding its `set`
 * value, its `unset` value, or nothing at all for a post following the
 * directive it is given. The default is not stored: see
 * prevent_storing_default().
 *
 * The stored values are the names of what they come to rather than a flag, so
 * the meta reads as the directive it renders: a row holding `noindex` is a
 * noindexed post. Adding a directive here is all that storing it takes;
 * rendering it is not, see filter_wp_robots().
 *
 * @var array<string, array<string, string>>
 */
const POST_SETTINGS = array(
	'noindex' => array(
		'meta_key_name' => '_very_basic_seo_robots_noindex',
		'set'           => 'noindex',
		'unset'         => 'index',
	),
);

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
 * Get how one of the directives a post can set is stored.
 *
 * @param string $directive The directive, eg noindex.
 * @return array The directive's entry of POST_SETTINGS, an empty array if a
 *               post can not set the directive.
 */
function get_directive_storage( $directive ) {
	if ( ! is_string( $directive ) || ! isset( POST_SETTINGS[ $directive ] ) ) {
		return array();
	}

	return POST_SETTINGS[ $directive ];
}

/**
 * Get the meta key storing one of the directives a post can set.
 *
 * @param string $directive The directive, eg noindex.
 * @return string The meta key, an empty string if a post can not set the directive.
 */
function get_directive_meta_key( $directive ) {
	$storage = get_directive_storage( $directive );

	return isset( $storage['meta_key_name'] ) ? $storage['meta_key_name'] : '';
}

/**
 * Get the directive a meta key stores.
 *
 * @param string $meta_key The meta key.
 * @return string The directive, an empty string if the key stores none.
 */
function get_meta_key_directive( $meta_key ) {
	foreach ( POST_SETTINGS as $directive => $storage ) {
		if ( $storage['meta_key_name'] === $meta_key ) {
			return $directive;
		}
	}

	return '';
}

/**
 * Get the values one of the directives a post can set is stored as.
 *
 * The default is not among them: it is not stored.
 *
 * @param string $directive The directive, eg noindex.
 * @return string[] The value stored for the directive set then for the
 *                  directive overridden, empty if a post can not set it.
 */
function get_directive_values( $directive ) {
	$storage = get_directive_storage( $directive );

	if ( ! $storage ) {
		return array();
	}

	return array( $storage['set'], $storage['unset'] );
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
 * Get a taxonomy's default robots setting.
 *
 * Applies to the archive of a term using the default setting.
 *
 * @param string $taxonomy Taxonomy name.
 * @return string index or noindex.
 */
function get_taxonomy_robots( $taxonomy ) {
	$noindexed = Settings\get_setting( 'noindex_taxonomies' );

	if ( is_array( $noindexed ) && in_array( $taxonomy, $noindexed, true ) ) {
		return 'noindex';
	}

	return 'index';
}

/**
 * Whether a term's archive is hidden from search engines.
 *
 * The term's own setting, falling back to its taxonomy's.
 *
 * @param WP_Term $term The term.
 * @return bool Whether the term's archive is noindexed.
 */
function is_term_noindexed( $term ) {
	if ( does_site_discourage_search_indexing() ) {
		return true;
	}

	$stored = Terms\get_term_setting( $term, 'noindex' );

	if ( '' === $stored ) {
		return 'noindex' === get_taxonomy_robots( $term->taxonomy );
	}

	return 'noindex' === $stored;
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
 * The site-wide "Discourage search engines from indexing this site" setting
 * takes priority over everything, see
 * does_site_discourage_search_indexing(). Otherwise the post's own setting
 * takes priority, posts using the default follow their post type's setting.
 *
 * @param WP_Post|int $post The post.
 * @return bool Whether the post should not be indexed.
 */
function is_post_noindexed( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return false;
	}

	if ( does_site_discourage_search_indexing() ) {
		return true;
	}

	$noindex = get_post_robots_setting( $post, 'noindex' );

	if ( null === $noindex ) {
		return 'noindex' === get_post_type_robots( $post->post_type );
	}

	return $noindex;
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
		foreach ( POST_SETTINGS as $storage ) {
			register_post_meta(
				$post_type,
				$storage['meta_key_name'],
				array(
					'type'              => 'string',
					'description'       => sprintf(
						/* translators: 1: Value stored for a directive the post sets, eg noindex. 2: Value stored for a directive the post overrides, eg index. */
						__( 'Whether the post sets a robots directive: %1$s, %2$s, or an empty string for the default.', 'very-basic-seo' ),
						$storage['set'],
						$storage['unset']
					),
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => __NAMESPACE__ . '\\sanitize_robots_meta',
					'auth_callback'     => __NAMESPACE__ . '\\can_edit_robots_meta',
					'show_in_rest'      => false,
				)
			);
		}
	}
}

/**
 * Sanitize a robots directive's post meta.
 *
 * The meta key says which directive is being stored, so one callback serves
 * every directive: Core passes it to the sanitization filter it registers for
 * each meta key.
 *
 * @param mixed  $value    Meta value.
 * @param string $meta_key The meta key.
 * @return string The value if valid, an empty string for the default.
 */
function sanitize_robots_meta( $value, $meta_key = '' ) {
	$values = get_directive_values( get_meta_key_directive( $meta_key ) );

	return in_array( $value, $values, true ) ? $value : '';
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
 * Prevent a default robots directive being stored.
 *
 * A directive is stored as the value it is set or overridden with; any other
 * value is the default, so the meta is deleted instead of being stored.
 *
 * The filter is given every post meta, so the key is checked against the
 * directives a post can set before anything else.
 *
 * @param null|bool $check      Whether to short-circuit storing the meta.
 * @param int       $post_id    The post ID.
 * @param string    $meta_key   The meta key.
 * @param mixed     $meta_value The meta value.
 * @return null|bool Null to store the meta, true if the meta was deleted instead.
 */
function prevent_storing_default( $check, $post_id, $meta_key, $meta_value ) {
	if ( null !== $check ) {
		return $check;
	}

	$directive = get_meta_key_directive( $meta_key );

	if ( '' === $directive ) {
		return $check;
	}

	if ( in_array( $meta_value, get_directive_values( $directive ), true ) ) {
		return $check;
	}

	delete_post_meta( $post_id, $meta_key );
	return true;
}

/**
 * Get one of a post's robots directives as it is stored.
 *
 * @param WP_Post|int $post      The post.
 * @param string      $directive The directive, eg noindex.
 * @return string The value the directive is set or overridden with, an empty
 *                string for the default.
 */
function get_stored_directive( $post, $directive ) {
	$post     = get_post( $post );
	$meta_key = get_directive_meta_key( $directive );

	if ( ! $post instanceof WP_Post || '' === $meta_key ) {
		return '';
	}

	return sanitize_robots_meta( get_post_meta( $post->ID, $meta_key, true ), $meta_key );
}

/**
 * Get one of the robots directives a post sets itself.
 *
 * The post's own setting, not the directive it renders: see
 * get_post_robots_directives() for those.
 *
 * @param WP_Post|int $post      The post.
 * @param string      $directive The directive, eg noindex.
 * @return bool|null True if the post sets the directive, false if it overrides
 *                   it, null if it follows the directive it is given.
 */
function get_post_robots_setting( $post, $directive ) {
	$stored = get_stored_directive( $post, $directive );

	if ( '' === $stored ) {
		return null;
	}

	$storage = get_directive_storage( $directive );

	return $storage['set'] === $stored;
}

/**
 * Get the robots directives a post sets itself.
 *
 * Every directive of POST_SETTINGS, each true, false or null.
 *
 * @param WP_Post|int $post The post.
 * @return array<string, bool|null> The directives the post sets, keyed by directive.
 */
function get_post_robots_settings( $post ) {
	$settings = array();

	foreach ( array_keys( POST_SETTINGS ) as $directive ) {
		$settings[ $directive ] = get_post_robots_setting( $post, $directive );
	}

	return $settings;
}

/**
 * Get the robots directives a term can set.
 *
 * The directives of POST_SETTINGS a term stores a setting for, see
 * `Terms\get_term_settings()`: a term's setting is named after the directive
 * it holds.
 *
 * @return string[] The directives.
 */
function get_term_directives() {
	return array_values(
		array_filter(
			array_keys( POST_SETTINGS ),
			static function ( $directive ) {
				return '' !== Terms\get_setting_meta_key( $directive );
			}
		)
	);
}

/**
 * Get one of the robots directives a term sets itself.
 *
 * The term's own setting, not the directive its archive renders.
 *
 * @param WP_Term|int $term      The term.
 * @param string      $directive The directive, eg noindex.
 * @return bool|null True if the term sets the directive, false if it overrides
 *                   it, null if it follows the directive it is given.
 */
function get_term_robots_setting( $term, $directive ) {
	$stored = Terms\get_term_setting( $term, $directive );

	if ( '' === $stored ) {
		return null;
	}

	$storage = get_directive_storage( $directive );

	return $storage['set'] === $stored;
}

/**
 * Get the robots directives a term sets itself.
 *
 * Every directive a term can set, each true, false or null.
 *
 * @param WP_Term|int $term The term.
 * @return array<string, bool|null> The directives the term sets, keyed by directive.
 */
function get_term_robots_settings( $term ) {
	$settings = array();

	foreach ( get_term_directives() as $directive ) {
		$settings[ $directive ] = get_term_robots_setting( $term, $directive );
	}

	return $settings;
}

/**
 * Set a robots directive of a term.
 *
 * A directive the term follows is deleted rather than stored, as the settings
 * storing a default are: see `Terms\prevent_storing_default()`.
 *
 * @param int       $term_id   The term ID.
 * @param string    $directive The directive, one a term can set.
 * @param bool|null $set       True to add the directive, false to override an
 *                             inherited one, null to follow it.
 * @return bool Whether the directive is one a term can set.
 */
function set_term_robots_setting( $term_id, $directive, $set ) {
	$meta_key = Terms\get_setting_meta_key( $directive );
	$storage  = get_directive_storage( $directive );

	if ( '' === $meta_key || ! $storage ) {
		return false;
	}

	if ( null === $set ) {
		$value = '';
	} else {
		$value = $set ? $storage['set'] : $storage['unset'];
	}

	update_term_meta( $term_id, $meta_key, $value );

	return true;
}

/**
 * Set a robots directive of a post.
 *
 * A directive the post follows is deleted rather than stored, as the settings
 * storing a default are: see prevent_storing_default().
 *
 * @param int       $post_id   The post ID.
 * @param string    $directive The directive, one of POST_SETTINGS.
 * @param bool|null $set       True to add the directive, false to override an
 *                             inherited one, null to follow it.
 * @return bool Whether the directive is one a post can set.
 */
function set_post_robots_setting( $post_id, $directive, $set ) {
	$storage = get_directive_storage( $directive );

	if ( ! $storage ) {
		return false;
	}

	if ( null === $set ) {
		$value = '';
	} else {
		$value = $set ? $storage['set'] : $storage['unset'];
	}

	update_post_meta( $post_id, $storage['meta_key_name'], $value );

	return true;
}

/**
 * Whether the site is discouraging search engines.
 *
 * The site-wide "Discourage search engines from indexing this site" setting
 * of Settings > Reading. It overrides the plugin's settings wherever they are
 * reported or rendered: a site asking not to be indexed is not indexed,
 * whatever a post type's default or a post's own setting says.
 *
 * The settings stay editable, so a site taken off the discouraged setting
 * keeps the indexing it was given.
 *
 * @return bool Whether the site is discouraging search engines.
 */
function does_site_discourage_search_indexing() {
	return ! get_option( 'blog_public' );
}

/**
 * Whether a post type's archive is hidden from search engines.
 *
 * The archive of a post type registered with `has_archive`, which is a page
 * of its own and so has a setting of its own: a post type can be indexed
 * while its archive is not, and the other way round.
 *
 * @param string $post_type Post type name.
 * @return bool Whether the archive is hidden.
 */
function is_post_type_archive_noindexed( $post_type ) {
	$noindexed = Settings\get_setting( 'noindex_post_type_archives' );

	return is_array( $noindexed ) && in_array( $post_type, $noindexed, true );
}

/**
 * Whether the current request should not be indexed by search engines.
 *
 * Only considers the plugin's settings and the site-wide "Discourage search
 * engines" setting, not Core's other directives.
 *
 * @return bool Whether the request should not be indexed.
 */
function is_noindexed() {
	if ( does_site_discourage_search_indexing() ) {
		return true;
	}

	if ( is_paged_archive_noindexed() ) {
		return true;
	}

	$object = get_queried_object();

	// Posts, pages and the posts page.
	if ( ( is_singular() || is_home() ) && $object instanceof WP_Post ) {
		return is_post_noindexed( $object );
	}

	if ( is_post_type_archive() && $object instanceof WP_Post_Type ) {
		return is_post_type_archive_noindexed( $object->name );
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

	if ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
		return is_term_noindexed( $object );
	}

	return false;
}

/**
 * Whether the current request is an archive hidden for being past its first page.
 *
 * The `noindex_paged_archives` setting hides every page of an archive bar the
 * first: the pages after it list posts the first page has already offered,
 * under a title and a description of the same archive.
 *
 * It is one setting for every archive - date, author, term, post type and the
 * posts page - and an archive has no setting of its own to override it with.
 * Singular requests are left alone: a post split with `<!--nextpage-->` and
 * the comment pages of a post are pages of that post, not of an archive.
 *
 * @return bool Whether the request is a paged archive that is hidden.
 */
function is_paged_archive_noindexed() {
	if ( ! Settings\get_setting( 'noindex_paged_archives' ) ) {
		return false;
	}

	if ( is_singular() || ( ! is_archive() && ! is_home() ) ) {
		return false;
	}

	return get_query_var( 'paged' ) > 1;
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

	return get_object_robots_directives( is_post_noindexed( $post ) );
}

/**
 * Get the robots directives rendered for a term's archive.
 *
 * As `get_post_robots_directives()` does for a post: the directives the
 * archive is given when it is viewed, with this plugin answering for the term
 * rather than for the request being made.
 *
 * @param WP_Term $term The term.
 * @return array The robots directives, keyed by directive.
 */
function get_term_robots_directives( $term ) {
	if ( ! $term instanceof WP_Term ) {
		return array();
	}

	return get_object_robots_directives( is_term_noindexed( $term ) );
}

/**
 * Get the robots directives rendered for an object that is or is not noindexed.
 *
 * The `wp_robots` filter builds the directives of the request being rendered.
 * It is applied here for the object instead, with this plugin's own callback
 * replaced by one answering for that object.
 *
 * @param bool $noindexed Whether the object is hidden from search engines.
 * @return array The robots directives, keyed by directive.
 */
function get_object_robots_directives( $noindexed ) {
	$callback = static function ( $robots ) use ( $noindexed ) {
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
	return format_robots_directives( get_post_robots_directives( $post ) );
}

/**
 * Get the robots directives rendered for a term, as the meta tag holds them.
 *
 * @param WP_Term $term The term.
 * @return string The directives, an empty string if there are none.
 */
function get_rendered_term_robots( $term ) {
	return format_robots_directives( get_term_robots_directives( $term ) );
}

/**
 * Format robots directives as the robots meta tag holds them.
 *
 * As `wp_robots()` formats them, eg `max-image-preview:large, noindex,
 * follow`.
 *
 * @param array $directives The directives, keyed by directive.
 * @return string The directives, an empty string if there are none.
 */
function format_robots_directives( $directives ) {
	$rendered = array();

	foreach ( $directives as $directive => $value ) {
		if ( is_string( $value ) ) {
			$rendered[] = "{$directive}:{$value}";
		} elseif ( $value ) {
			$rendered[] = $directive;
		}
	}

	return implode( ', ', $rendered );
}
