<?php
/**
 * Very Basic SEO: WP-CLI commands.
 *
 * The plugin's commands live under the `very-basic-seo` namespace, with a
 * sub-namespace of their own for each plugin a site is moved away from, eg
 * `wp very-basic-seo yoast migrate`. The sub-namespace is what keeps one
 * plugin's knowledge of another in one place: All in One SEO gets its own.
 *
 * Nothing here is loaded outside WP-CLI, see `bootstrap()`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\WPCLI;

use WP_CLI;
use WP_CLI\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the plugin's WP-CLI commands.
 *
 * Called whether or not WP-CLI is running, so the check belongs here rather
 * than at each caller.
 */
function bootstrap() {
	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		return;
	}

	require_once __DIR__ . '/robots.php';
	require_once __DIR__ . '/yoast/namespace.php';
	require_once __DIR__ . '/yoast/templates.php';
	require_once __DIR__ . '/yoast/settings.php';
	require_once __DIR__ . '/yoast/meta.php';

	Robots\register_commands();
	Yoast\register_commands();
}

/**
 * Whether a run only reports what it would do.
 *
 * @param array $assoc_args The command's associative arguments.
 * @return bool Whether the run is a dry run.
 */
function is_dry_run( $assoc_args ) {
	return (bool) Utils\get_flag_value( $assoc_args, 'dry-run', false );
}

/**
 * Get the hooks that bump a cache group's `last_changed` time.
 *
 * WordPress bumps the time on every meta write, see `default-filters.php`.
 * The time is the salt on every cached `WP_Query`, `WP_Term_Query` and
 * `WP_User_Query` result, so one write invalidates every cached query of that
 * kind for the whole site.
 *
 * @return array[] {
 *     Each group, keyed by cache group name.
 *
 *     @type string   $callback The function that bumps the group's time.
 *     @type string[] $actions  The actions it is hooked to.
 * }
 */
function get_last_changed_hooks() {
	return array(
		'posts' => array(
			'callback' => 'wp_cache_set_posts_last_changed',
			'actions'  => array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ),
		),
		'terms' => array(
			'callback' => 'wp_cache_set_terms_last_changed',
			'actions'  => array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ),
		),
		'users' => array(
			'callback' => 'wp_cache_set_users_last_changed',
			'actions'  => array( 'added_user_meta', 'updated_user_meta', 'deleted_user_meta' ),
		),
	);
}

/**
 * Stop a bulk command bumping a cache group's `last_changed` time per write.
 *
 * A migration writes one meta row at a time because the filters that keep a
 * default out of the database are applied as it is written. Left alone, each
 * of those writes invalidates every cached query on the site, which on a site
 * with a persistent object cache is thousands of invalidations and a cold
 * cache throughout the run.
 *
 * The time is bumped once at the end instead, see `resume_last_changed()`.
 * Until then a cached query may not reflect what the run has written, which is
 * the trade: the rows a migration writes are this plugin's own settings, which
 * nothing was querying before the migration ran.
 *
 * Always paired with `resume_last_changed()`, in a `finally` block so a command
 * that stops early leaves the hooks as it found them.
 */
function suspend_last_changed() {
	foreach ( get_last_changed_hooks() as $hooks ) {
		foreach ( $hooks['actions'] as $action ) {
			remove_action( $action, $hooks['callback'] );
		}
	}
}

/**
 * Put the `last_changed` hooks back, and bump the groups a command wrote to.
 *
 * @param string[] $bump Cache groups to bump the time of, eg `posts`. Empty to
 *                       bump none, for a run that wrote nothing.
 */
function resume_last_changed( $bump = array() ) {
	foreach ( get_last_changed_hooks() as $hooks ) {
		foreach ( $hooks['actions'] as $action ) {
			add_action( $action, $hooks['callback'] );
		}
	}

	bump_last_changed( $bump );
}

/**
 * Bump the `last_changed` time of the cache groups a command wrote to.
 *
 * One bump per group, whatever the command wrote, so the cached queries of the
 * site are invalidated once rather than once per row.
 *
 * @param string[] $groups Cache groups to bump the time of, eg `posts`.
 */
function bump_last_changed( $groups ) {
	foreach ( get_last_changed_hooks() as $group => $hooks ) {
		if ( in_array( $group, $groups, true ) ) {
			call_user_func( $hooks['callback'] );
		}
	}
}

/**
 * Clear the meta cache of the objects a bulk `DELETE` took rows from.
 *
 * A bulk `DELETE` leaves the object cache holding every row it removed, and
 * the object cache is the only place a reader would look. The objects are
 * named rather than the group flushed: a flush would throw away the meta of
 * every post on the site to invalidate the few the command touched, and an
 * object cache that can not flush one group would be flushed whole.
 *
 * `clean_post_cache()` and its siblings are deliberately not used. Deleting a
 * meta row does not change the object itself, and each of them bumps the
 * group's `last_changed` time, which is the per-object invalidation this is
 * written to avoid, see `suspend_last_changed()`.
 *
 * @param int[]  $ids   IDs of the objects rows were deleted from.
 * @param string $group Cache group the rows belong to, eg `post_meta`.
 */
function clear_meta_caches( $ids, $group ) {
	if ( ! $ids ) {
		return;
	}

	wp_cache_delete_multiple( $ids, $group );
}

/**
 * Report what a step did, or would do.
 *
 * @param bool   $dry_run Whether the run is a dry run.
 * @param string $done    Message for a run that made the change, eg `Migrated 3 posts.`.
 * @param string $would   Message for a dry run, eg `3 posts to migrate.`.
 */
function report( $dry_run, $done, $would ) {
	WP_CLI::log( $dry_run ? $would : $done );
}
