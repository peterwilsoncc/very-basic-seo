<?php
/**
 * Very Basic SEO: Yoast SEO WP-CLI commands.
 *
 * The two commands a site moving off Yoast SEO runs, and the knowledge of
 * where Yoast SEO keeps its data that both of them share.
 *
 * `migrate` copies: nothing Yoast SEO stores is changed, so a site can run it,
 * compare the two plugins' output, and run it again. `drop` is the separate,
 * destructive step that takes Yoast SEO's data out of the database once the
 * site is satisfied with the migration.
 *
 * Yoast SEO does not have to be active, or even installed, for `migrate` to
 * run: the data is read from the database rather than through its API.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\WPCLI\Yoast;

use PWCC\VeryBasicSEO\WPCLI;
use WP_CLI;
use WP_CLI\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Option holding Yoast SEO's general settings.
 *
 * @var string
 */
const OPTION_GENERAL = 'wpseo';

/**
 * Option holding Yoast SEO's title, description and indexing settings.
 *
 * @var string
 */
const OPTION_TITLES = 'wpseo_titles';

/**
 * Option holding Yoast SEO's sharing settings.
 *
 * @var string
 */
const OPTION_SOCIAL = 'wpseo_social';

/**
 * Option holding Yoast SEO's per-term settings.
 *
 * Terms are not stored as term meta: the option is an array keyed by taxonomy
 * and then by term ID.
 *
 * @var string
 */
const OPTION_TAXONOMY_META = 'wpseo_taxonomy_meta';

/**
 * Prefix of Yoast SEO's post meta keys.
 *
 * @var string
 */
const META_PREFIX = '_yoast_wpseo_';

/**
 * Number of objects read, written or deleted per batch.
 *
 * `migrate` takes its batch size from `--batch-size` and falls back to this;
 * `drop` always uses it. It bounds what the command holds at once, so a site
 * of any size is migrated in the same memory.
 *
 * @var int
 */
const BATCH_SIZE = 500;

/**
 * Patterns matching the options Yoast SEO and its add-ons store.
 *
 * Used by `drop` alone. Written as `LIKE` patterns rather than a list of
 * names so an add-on's options, the per-version `yoast_migrations_*` options
 * and the cached transients go with them.
 *
 * @var string[]
 */
const OPTION_PATTERNS = array(
	'wpseo%',
	'yoast%',
	'_yoast%',
	'_transient_wpseo%',
	'_transient_timeout_wpseo%',
	'_transient_yoast%',
	'_transient_timeout_yoast%',
	'_site_transient_wpseo%',
	'_site_transient_timeout_wpseo%',
	'_site_transient_yoast%',
	'_site_transient_timeout_yoast%',
);

/**
 * Register the Yoast SEO commands.
 */
function register_commands() {
	WP_CLI::add_command( 'very-basic-seo yoast migrate', __NAMESPACE__ . '\\migrate' );
	WP_CLI::add_command( 'very-basic-seo yoast drop', __NAMESPACE__ . '\\drop' );
}

/**
 * Copy a site's Yoast SEO data into Very Basic SEO.
 *
 * Nothing Yoast SEO stores is changed. The site's Yoast SEO settings, its
 * posts' and terms' own settings, and its users' social profiles are read and
 * written to the places Very Basic SEO keeps its own, and Yoast SEO's
 * scheduled tasks are cancelled so a deactivated plugin stops working in the
 * background.
 *
 * Yoast SEO's templates are rewritten into the plugin's placeholders. A
 * placeholder the plugin has nothing equivalent to, eg `%%focuskw%%`, is
 * dropped from the template and reported.
 *
 * Settings Very Basic SEO has already been given are kept unless `--overwrite`
 * is passed: a second run adds what a first one could not, without undoing
 * anything done by hand in between.
 *
 * ## OPTIONS
 *
 * [--settings]
 * : Migrate the site-wide settings.
 *
 * [--posts]
 * : Migrate each post's own settings.
 *
 * [--terms]
 * : Migrate each term's own settings.
 *
 * [--users]
 * : Migrate each user's social profiles.
 *
 * [--cron]
 * : Cancel Yoast SEO's scheduled tasks.
 *
 * [--overwrite]
 * : Replace the settings Very Basic SEO already holds. Defaults to keeping them.
 *
 * [--batch-size=<number>]
 * : Number of posts to read at a time.
 * ---
 * default: 500
 * ---
 *
 * [--dry-run]
 * : Report what would be migrated without writing anything.
 *
 * ## EXAMPLES
 *
 *     # Migrate everything, reporting what would change.
 *     $ wp very-basic-seo yoast migrate --dry-run
 *
 *     # Migrate everything.
 *     $ wp very-basic-seo yoast migrate
 *
 *     # Migrate the site-wide settings alone, replacing what is there.
 *     $ wp very-basic-seo yoast migrate --settings --overwrite
 *
 * @when after_wp_load
 *
 * @param array $args       Positional arguments. Unused.
 * @param array $assoc_args Associative arguments.
 */
function migrate( $args, $assoc_args ) {
	$dry_run   = WPCLI\is_dry_run( $assoc_args );
	$overwrite = (bool) Utils\get_flag_value( $assoc_args, 'overwrite', false );
	$steps     = get_requested_steps( $assoc_args );

	if ( $dry_run ) {
		WP_CLI::log( 'Dry run: nothing is written.' );
	}

	if ( ! has_data() ) {
		WP_CLI::warning( 'No Yoast SEO data was found. Is this the right site?' );
	}

	$notices = array();

	/*
	 * The settings are written one meta row at a time, so that the filters
	 * keeping a default out of the database are applied to each. Left alone,
	 * every one of those writes would invalidate the cached queries of the
	 * whole site; the groups this run writes to are bumped once at the end.
	 */
	WPCLI\suspend_last_changed();

	try {
		if ( in_array( 'settings', $steps, true ) ) {
			$notices = array_merge( $notices, Settings\migrate( $dry_run, $overwrite ) );
		}

		if ( in_array( 'posts', $steps, true ) ) {
			$notices = array_merge( $notices, Meta\migrate_posts( $dry_run, $overwrite, get_batch_size( $assoc_args ) ) );
		}

		if ( in_array( 'terms', $steps, true ) ) {
			$notices = array_merge( $notices, Meta\migrate_terms( $dry_run, $overwrite ) );
		}

		if ( in_array( 'users', $steps, true ) ) {
			$notices = array_merge( $notices, Meta\migrate_users( $dry_run, $overwrite ) );
		}

		if ( in_array( 'cron', $steps, true ) ) {
			cancel_scheduled_tasks( $dry_run );
		}
	} finally {
		WPCLI\resume_last_changed( $dry_run ? array() : get_written_cache_groups( $steps ) );
	}

	report_notices( $notices );

	WP_CLI::success( $dry_run ? 'Dry run complete.' : 'Migration complete. Yoast SEO\'s data is untouched; `wp very-basic-seo yoast drop` removes it.' );
}

/**
 * Remove a site's Yoast SEO data.
 *
 * The destructive half of moving off Yoast SEO, to be run once the site is
 * satisfied with what `wp very-basic-seo yoast migrate` produced. Yoast SEO
 * and its add-ons are deactivated, their scheduled tasks are cancelled, their
 * options, post meta and user meta are deleted, and their custom tables are
 * dropped.
 *
 * The user profile fields Yoast SEO adds to WordPress's own contact methods,
 * eg `facebook` and `twitter`, are left alone: they are ordinary contact
 * methods that a theme or another plugin may be reading.
 *
 * There is no undo. Take a database backup first.
 *
 * ## OPTIONS
 *
 * [--yes]
 * : Answer yes to the confirmation prompt.
 *
 * [--dry-run]
 * : Report what would be removed without deleting anything.
 *
 * ## EXAMPLES
 *
 *     # List what would be removed.
 *     $ wp very-basic-seo yoast drop --dry-run
 *
 *     # Remove it.
 *     $ wp very-basic-seo yoast drop
 *
 * @when after_wp_load
 *
 * @param array $args       Positional arguments. Unused.
 * @param array $assoc_args Associative arguments.
 */
function drop( $args, $assoc_args ) {
	$dry_run = WPCLI\is_dry_run( $assoc_args );

	if ( $dry_run ) {
		WP_CLI::log( 'Dry run: nothing is deleted.' );
	} else {
		WP_CLI::confirm( "Permanently delete this site's Yoast SEO settings, meta data and tables?", $assoc_args );
	}

	deactivate( $dry_run );
	cancel_scheduled_tasks( $dry_run );
	delete_options( $dry_run );

	foreach ( array_keys( get_meta_tables() ) as $type ) {
		report_deleted_meta_rows( $type, $dry_run, delete_meta_rows( $type, $dry_run ) );
	}

	drop_tables( $dry_run );

	WP_CLI::success( $dry_run ? 'Dry run complete.' : 'Yoast SEO\'s data has been removed.' );
}

/**
 * Get the steps a run of `migrate` was asked for.
 *
 * A run naming no step runs every step.
 *
 * @param array $assoc_args The command's associative arguments.
 * @return string[] The steps, in the order they run.
 */
function get_requested_steps( $assoc_args ) {
	$steps     = array( 'settings', 'posts', 'terms', 'users', 'cron' );
	$requested = array_values(
		array_filter(
			$steps,
			static function ( $step ) use ( $assoc_args ) {
				return (bool) Utils\get_flag_value( $assoc_args, $step, false );
			}
		)
	);

	return $requested ? $requested : $steps;
}

/**
 * Get the cache groups the steps of a run write to.
 *
 * Only the groups a step wrote to have their `last_changed` time bumped, so a
 * run that migrates posts alone leaves the cached term and user queries of the
 * site as it found them.
 *
 * @param string[] $steps The steps the run was asked for.
 * @return string[] Cache group names, eg `posts`.
 */
function get_written_cache_groups( $steps ) {
	$groups = array(
		'posts' => 'posts',
		'terms' => 'terms',
		'users' => 'users',
	);

	return array_values( array_intersect_key( $groups, array_flip( $steps ) ) );
}

/**
 * Get the number of posts a run of `migrate` reads at a time.
 *
 * @param array $assoc_args The command's associative arguments.
 * @return int The batch size, at least one.
 */
function get_batch_size( $assoc_args ) {
	$size = (int) Utils\get_flag_value( $assoc_args, 'batch-size', BATCH_SIZE );

	return max( 1, $size );
}

/**
 * Get one of Yoast SEO's options.
 *
 * @param string $name The option name, eg OPTION_TITLES.
 * @return array The option's value, an empty array if the site has none.
 */
function get_yoast_option( $name ) {
	$value = get_option( $name, array() );

	return is_array( $value ) ? $value : array();
}

/**
 * Whether the site holds any Yoast SEO data.
 *
 * Checked so a run against the wrong site, or the wrong site of a network,
 * says so rather than reporting that it migrated nothing.
 *
 * @return bool Whether any of Yoast SEO's options are stored.
 */
function has_data() {
	foreach ( array( OPTION_GENERAL, OPTION_TITLES, OPTION_SOCIAL, OPTION_TAXONOMY_META ) as $option ) {
		if ( false !== get_option( $option, false ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Report the notices gathered during a migration.
 *
 * Each notice is reported once, with the number of templates or objects it
 * came from: a placeholder the plugin has nothing equivalent to is usually in
 * every template of a site, and saying so once is the useful report.
 *
 * @param string[] $notices The notices, one per occurrence.
 */
function report_notices( $notices ) {
	if ( ! $notices ) {
		return;
	}

	$counts = array_count_values( $notices );
	ksort( $counts );

	foreach ( $counts as $notice => $count ) {
		WP_CLI::warning( 1 === $count ? $notice : "{$notice} ({$count} times)" );
	}
}

/**
 * Cancel Yoast SEO's scheduled tasks.
 *
 * Found by name rather than from a list, so an add-on's tasks are cancelled
 * too, and so a task renamed by a later version of Yoast SEO is not missed.
 *
 * @param bool $dry_run Whether to report the tasks rather than cancel them.
 */
function cancel_scheduled_tasks( $dry_run ) {
	$hooks = get_scheduled_hooks();

	if ( ! $hooks ) {
		WP_CLI::log( 'No Yoast SEO scheduled tasks are scheduled.' );
		return;
	}

	foreach ( $hooks as $hook ) {
		if ( ! $dry_run ) {
			wp_unschedule_hook( $hook );
		}

		WP_CLI::debug( "Scheduled task: {$hook}", 'very-basic-seo' );
	}

	$count = count( $hooks );
	$noun  = Utils\pluralize( 'scheduled task', $count );

	WPCLI\report(
		$dry_run,
		sprintf( 'Cancelled %d %s: %s.', $count, $noun, implode( ', ', $hooks ) ),
		sprintf( '%d %s to cancel: %s.', $count, $noun, implode( ', ', $hooks ) )
	);
}

/**
 * Get the names of Yoast SEO's scheduled hooks.
 *
 * @return string[] The hook names, sorted.
 */
function get_scheduled_hooks() {
	$cron = _get_cron_array();

	if ( ! is_array( $cron ) ) {
		return array();
	}

	$hooks = array();

	foreach ( $cron as $events ) {
		if ( ! is_array( $events ) ) {
			continue;
		}

		foreach ( array_keys( $events ) as $hook ) {
			if ( is_string( $hook ) && is_yoast_name( $hook ) ) {
				$hooks[ $hook ] = true;
			}
		}
	}

	$hooks = array_keys( $hooks );
	sort( $hooks );

	return $hooks;
}

/**
 * Whether a name belongs to Yoast SEO.
 *
 * Both of its prefixes, and the leading underscore of a private meta key.
 *
 * @param string $name The name, eg of a hook or an option.
 * @return bool Whether the name is one of Yoast SEO's.
 */
function is_yoast_name( $name ) {
	foreach ( array( 'wpseo', 'yoast', '_yoast', '_wpseo' ) as $prefix ) {
		if ( 0 === strpos( $name, $prefix ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Deactivate Yoast SEO and its add-ons.
 *
 * @param bool $dry_run Whether to report the plugins rather than deactivate them.
 */
function deactivate( $dry_run ) {
	$plugins = get_active_plugin_files();

	if ( ! $plugins ) {
		WP_CLI::log( 'Yoast SEO is not active.' );
		return;
	}

	if ( ! $dry_run ) {
		deactivate_plugins( $plugins );
	}

	WPCLI\report(
		$dry_run,
		sprintf( 'Deactivated %s.', implode( ', ', $plugins ) ),
		sprintf( 'Plugins to deactivate: %s.', implode( ', ', $plugins ) )
	);
}

/**
 * Get the active plugin files of Yoast SEO and its add-ons.
 *
 * @return string[] Plugin files, relative to the plugins directory.
 */
function get_active_plugin_files() {
	$active = array_filter(
		(array) get_option( 'active_plugins', array() ),
		static function ( $plugin ) {
			return is_string( $plugin ) && ( 0 === strpos( $plugin, 'wordpress-seo/' ) || 0 === strpos( $plugin, 'wordpress-seo-' ) );
		}
	);

	return array_values( $active );
}

/**
 * Delete Yoast SEO's options.
 *
 * @param bool $dry_run Whether to report the options rather than delete them.
 */
function delete_options( $dry_run ) {
	$names = get_option_names();

	if ( ! $names ) {
		WP_CLI::log( 'No Yoast SEO options are stored.' );
		return;
	}

	if ( ! $dry_run ) {
		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}

	foreach ( $names as $name ) {
		WP_CLI::debug( "Option: {$name}", 'very-basic-seo' );
	}

	$count = count( $names );
	$noun  = Utils\pluralize( 'option', $count );

	WPCLI\report(
		$dry_run,
		sprintf( 'Deleted %d %s.', $count, $noun ),
		sprintf( '%d %s to delete.', $count, $noun )
	);
}

/**
 * Get the names of the options Yoast SEO stores.
 *
 * @return string[] The option names, sorted.
 */
function get_option_names() {
	global $wpdb;

	$conditions = array_fill( 0, count( OPTION_PATTERNS ), 'option_name LIKE %s' );
	$sql        = 'SELECT option_name FROM ' . $wpdb->options . ' WHERE ' . implode( ' OR ', $conditions );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- One-off command, the conditions are built above and each pattern is a placeholder.
	$names = $wpdb->get_col( $wpdb->prepare( $sql, OPTION_PATTERNS ) );

	$names = array_values( array_filter( (array) $names, __NAMESPACE__ . '\\is_yoast_option_name' ) );
	sort( $names );

	return $names;
}

/**
 * Whether an option name is one of Yoast SEO's.
 *
 * The `LIKE` patterns are matched case insensitively and treat `_` as a single
 * character wildcard, so each name the database offers is checked again here.
 *
 * @param mixed $name The option name.
 * @return bool Whether the option is Yoast SEO's.
 */
function is_yoast_option_name( $name ) {
	if ( ! is_string( $name ) ) {
		return false;
	}

	// Longest first, so a timeout is not read as a transient named `timeout_…`.
	foreach ( array( '_site_transient_timeout_', '_site_transient_', '_transient_timeout_', '_transient_' ) as $prefix ) {
		if ( 0 === strpos( $name, $prefix ) ) {
			$name = substr( $name, strlen( $prefix ) );
			break;
		}
	}

	return is_yoast_name( $name );
}

/**
 * Get the meta tables `drop` deletes Yoast SEO's rows from.
 *
 * Yoast SEO itself keeps a term's settings in the `wpseo_taxonomy_meta` option
 * rather than term meta, but its add-ons are free to use term meta, so the
 * table is swept with the rest.
 *
 * @return array[] {
 *     Each table, keyed by meta type.
 *
 *     @type string   $table    The table name.
 *     @type string   $column   The column holding the object ID.
 *     @type string   $group    Cache group the rows are cached in, eg `post_meta`.
 *     @type string   $bump     Cache group whose `last_changed` time the rows salt, eg `posts`.
 *     @type string   $noun     Name of the object the rows belong to, singular.
 *     @type string[] $prefixes Prefixes of the meta keys to delete.
 * }
 */
function get_meta_tables() {
	global $wpdb;

	return array(
		'post' => array(
			'table'    => $wpdb->postmeta,
			'column'   => 'post_id',
			'group'    => 'post_meta',
			'bump'     => 'posts',
			'noun'     => 'post',
			'prefixes' => array( 'wpseo', '_yoast' ),
		),
		'term' => array(
			'table'    => $wpdb->termmeta,
			'column'   => 'term_id',
			'group'    => 'term_meta',
			'bump'     => 'terms',
			'noun'     => 'term',
			'prefixes' => array( 'wpseo', '_yoast' ),
		),
		'user' => array(
			'table'    => $wpdb->usermeta,
			'column'   => 'user_id',
			'group'    => 'user_meta',
			'bump'     => 'users',
			'noun'     => 'user',
			'prefixes' => array( 'wpseo', '_yoast' ),
		),
	);
}

/**
 * Delete Yoast SEO's meta of one kind of object.
 *
 * Read and deleted a batch of objects at a time, keyed on the object ID, so
 * the command holds one batch of IDs rather than every ID of a large site.
 * Each batch is deleted before its cache is cleared, so a request arriving
 * between the two can not read a deleted row back into the cache.
 *
 * The `last_changed` time of the objects' cache group is bumped once, after
 * the last batch, rather than once per object. See
 * `WPCLI\suspend_last_changed()` for why that matters.
 *
 * The user profile fields Yoast SEO adds to WordPress's own contact methods,
 * eg `facebook` and `twitter`, do not carry either prefix, so they are left
 * alone: they are ordinary contact methods the site may still be using.
 *
 * @param string $type    Meta type, a key of `get_meta_tables()`.
 * @param bool   $dry_run Whether to count the rows rather than delete them.
 * @return array {
 *     What was deleted.
 *
 *     @type int $rows    Number of meta rows.
 *     @type int $objects Number of objects they belonged to.
 * }
 */
function delete_meta_rows( $type, $dry_run ) {
	global $wpdb;

	$meta     = get_meta_tables()[ $type ];
	$where    = get_meta_key_conditions( $meta['prefixes'] );
	$patterns = get_meta_key_patterns( $meta['prefixes'] );

	$select = "SELECT {$meta['column']} AS object_id, COUNT(*) AS meta_rows FROM {$meta['table']}"
		. " WHERE ( {$where} ) AND {$meta['column']} > %d"
		. ' GROUP BY object_id ORDER BY object_id ASC LIMIT ' . BATCH_SIZE;

	$after   = 0;
	$objects = 0;
	$rows    = 0;

	while ( true ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- One-off command, the statement is built above and every value is a placeholder.
		$found = $wpdb->get_results( $wpdb->prepare( $select, array_merge( $patterns, array( $after ) ) ) );

		if ( ! $found ) {
			break;
		}

		$ids      = array_map( 'intval', wp_list_pluck( $found, 'object_id' ) );
		$objects += count( $ids );
		$rows    += array_sum( array_map( 'intval', wp_list_pluck( $found, 'meta_rows' ) ) );
		$after    = (int) end( $ids );

		if ( $dry_run ) {
			continue;
		}

		$delete = "DELETE FROM {$meta['table']} WHERE ( {$where} ) AND {$meta['column']} IN ("
			. implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- One-off command, the statement is built above and every value is a placeholder.
		$wpdb->query( $wpdb->prepare( $delete, array_merge( $patterns, $ids ) ) );

		WPCLI\clear_meta_caches( $ids, $meta['group'] );
	}

	if ( $rows && ! $dry_run ) {
		// Once for the run, not once per object.
		WPCLI\bump_last_changed( array( $meta['bump'] ) );
	}

	return array(
		'rows'    => $rows,
		'objects' => $objects,
	);
}

/**
 * Report the meta rows a step of `drop` deleted.
 *
 * @param string $type    Meta type, a key of `get_meta_tables()`.
 * @param bool   $dry_run Whether the run is a dry run.
 * @param array  $deleted What was deleted, see `delete_meta_rows()`.
 */
function report_deleted_meta_rows( $type, $dry_run, $deleted ) {
	$meta = get_meta_tables()[ $type ];

	if ( ! $deleted['rows'] ) {
		WP_CLI::log( sprintf( 'No Yoast SEO %s meta is stored.', $meta['noun'] ) );
		return;
	}

	$rows    = Utils\pluralize( $meta['noun'] . ' meta row', $deleted['rows'] );
	$objects = Utils\pluralize( $meta['noun'], $deleted['objects'] );

	WPCLI\report(
		$dry_run,
		sprintf( 'Deleted %d %s from %d %s.', $deleted['rows'], $rows, $deleted['objects'], $objects ),
		sprintf( '%d %s to delete from %d %s.', $deleted['rows'], $rows, $deleted['objects'], $objects )
	);
}

/**
 * Get the `WHERE` conditions matching a set of meta key prefixes.
 *
 * @param string[] $prefixes The meta key prefixes.
 * @return string The conditions, to be given the patterns as placeholders.
 */
function get_meta_key_conditions( $prefixes ) {
	return implode( ' OR ', array_fill( 0, count( $prefixes ), 'meta_key LIKE %s' ) );
}

/**
 * Get the `LIKE` patterns matching a set of meta key prefixes.
 *
 * The prefixes are escaped: `_` is a single character wildcard to `LIKE`, and
 * one of them starts with it.
 *
 * @param string[] $prefixes The meta key prefixes.
 * @return string[] The patterns.
 */
function get_meta_key_patterns( $prefixes ) {
	global $wpdb;

	return array_map(
		static function ( $prefix ) use ( $wpdb ) {
			return $wpdb->esc_like( $prefix ) . '%';
		},
		$prefixes
	);
}

/**
 * Drop Yoast SEO's custom tables.
 *
 * @param bool $dry_run Whether to report the tables rather than drop them.
 */
function drop_tables( $dry_run ) {
	global $wpdb;

	$tables = get_table_names();

	if ( ! $tables ) {
		WP_CLI::log( 'No Yoast SEO tables are present.' );
		return;
	}

	if ( ! $dry_run ) {
		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- One-off command, the table names come from SHOW TABLES, see get_table_names().
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $table . '`' );
		}
	}

	WPCLI\report(
		$dry_run,
		sprintf( 'Dropped %s.', implode( ', ', $tables ) ),
		sprintf( 'Tables to drop: %s.', implode( ', ', $tables ) )
	);
}

/**
 * Get the names of Yoast SEO's custom tables.
 *
 * Both prefixes are checked: most of the tables are the site's, the expiring
 * store is the network's.
 *
 * @return string[] The table names, sorted.
 */
function get_table_names() {
	global $wpdb;

	$prefixes = array_unique( array( $wpdb->prefix, $wpdb->base_prefix ) );
	$tables   = array();

	foreach ( $prefixes as $prefix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off command, the tables are not cached.
		$found = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix . 'yoast_' ) . '%' ) );

		foreach ( (array) $found as $table ) {
			$tables[ $table ] = true;
		}
	}

	$tables = array_keys( $tables );
	sort( $tables );

	return $tables;
}
