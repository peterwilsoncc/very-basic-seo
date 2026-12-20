<?php
/**
 * Very Basic SEO: the plugin's own data store.
 *
 * A table of the objects overriding their post type's or taxonomy's robots
 * default, so a sitemap query can build the set of hidden objects from a
 * covering index instead of from post or term meta.
 *
 * The meta is still where a setting is stored and read from: everything here
 * is derived from it. The meta hooks of `bootstrap()` keep the two in step on
 * every write, whatever makes it — the plugin's own setters, a migration, an
 * import, or a bare `update_post_meta()` — and `reindex()` rebuilds the lot
 * from the meta if they ever part company. Nothing reads the table but the
 * sitemap queries.
 *
 * Why it exists, measured on 100,000 posts and 100,000 terms: building the
 * set of noindexed objects out of `wp_postmeta` takes 10-17ms, because the
 * `meta_key` index carries `meta_id` rather than `post_id`, so every match
 * needs a lookup into the table to reach `meta_value`, which is a LONGTEXT
 * and cannot be indexed into the key anyway. The same set comes out of this
 * table's `(object_type, directive)` index in about 1.5ms without reading a
 * row, because InnoDB carries the primary key in a secondary index and the
 * object ids are already there. Over a sitemap's page count query that is
 * 37ms against 47ms on the posts, and 69ms against 76ms on the terms.
 *
 * Only the objects overriding their default are held. Storing a row for the
 * rest, so the query could ask positively for the objects to include, was
 * measured at twice the cost on the page count and twenty-six times on the
 * URL list: the question a sitemap asks is which objects to leave out.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\DataStore;

use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Terms;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * The schema's version, bumped whenever the table below changes.
 *
 * @var int
 */
const DB_VERSION = 1;

/**
 * The option holding the installed schema's version.
 *
 * @var string
 */
const DB_VERSION_OPTION = 'very_basic_seo_robots_index_version';

/**
 * The directive the index holds a value of.
 *
 * One directive is indexed, the one deciding whether an object belongs in a
 * sitemap. The others a post can set, if any are added to
 * `Robots\POST_SETTINGS`, do not change what a sitemap holds and so are left
 * in the meta alone.
 *
 * @var string
 */
const INDEXED_DIRECTIVE = 'noindex';

/**
 * The cache group the store's own answers are kept in.
 *
 * @var string
 */
const CACHE_GROUP = 'very-basic-seo';

/**
 * The cache key holding whether the store's table has been created.
 *
 * @var string
 */
const INSTALLED_CACHE_KEY = 'robots_table_installed';

/**
 * Bootstrap the data store.
 */
function bootstrap() {
	add_action( 'init', __NAMESPACE__ . '\\maybe_install' );

	/*
	 * Every write to the meta, by whatever route, rather than the plugin's
	 * own setters: an index maintained at one caller is an index that drifts
	 * the first time another caller is added.
	 */
	add_action( 'added_post_meta', __NAMESPACE__ . '\\sync_post', 10, 3 );
	add_action( 'updated_post_meta', __NAMESPACE__ . '\\sync_post', 10, 3 );
	add_action( 'deleted_post_meta', __NAMESPACE__ . '\\sync_post', 10, 3 );

	add_action( 'added_term_meta', __NAMESPACE__ . '\\sync_term', 10, 3 );
	add_action( 'updated_term_meta', __NAMESPACE__ . '\\sync_term', 10, 3 );
	add_action( 'deleted_term_meta', __NAMESPACE__ . '\\sync_term', 10, 3 );

	/*
	 * Core deletes an object's meta when the object goes, which the hooks
	 * above would see, but only for the routes that go through the meta API.
	 * These make the row's removal the plugin's own guarantee.
	 */
	add_action( 'deleted_post', __NAMESPACE__ . '\\delete_post_row' );
	add_action( 'delete_term', __NAMESPACE__ . '\\delete_term_row' );
	add_action( 'deleted_user', __NAMESPACE__ . '\\delete_user_row' );
}

/**
 * Get the name of the store's table.
 *
 * For `$wpdb`'s insert, replace and delete helpers, which take a table name
 * rather than SQL. The queries written out below name the table inline
 * instead: `$wpdb->prefix` is a property of `$wpdb`, so interpolating it
 * needs no placeholder.
 *
 * @return string The table name, prefixed for the current site.
 */
function get_table_name() {
	global $wpdb;

	return $wpdb->prefix . 'very_basic_seo_robots';
}

/**
 * Get the object types the index can hold.
 *
 * `user` is in the schema for an author archive to use later. Nothing writes
 * one yet: a user has no robots setting of their own, see
 * `inc/sitemaps/users.php`.
 *
 * @return string[] The object types.
 */
function get_object_types() {
	return array( 'user', 'post', 'term' );
}

/**
 * Get the values the indexed directive is stored as.
 *
 * The same values the meta holds, so the index reads as the directive it
 * stands for: a row holding `noindex` is a hidden object. They are named in
 * the table's `directive` column, so changing them means a new DB_VERSION.
 *
 * @return string[] The value for the directive set, then for it overridden.
 */
function get_directives() {
	return Robots\get_directive_values( INDEXED_DIRECTIVE );
}

/**
 * Install the store's table if the installed schema is out of date.
 */
function maybe_install() {
	if ( (int) get_option( DB_VERSION_OPTION ) === DB_VERSION ) {
		return;
	}

	install();
}

/**
 * Create or update the store's table.
 *
 * The table is sparse, holding a row only for an object overriding its
 * default, and one row to an object: the primary key says so, which is what
 * lets a query read it without deduplicating afterwards.
 *
 * `KEY directive` is the index the sitemap queries use. InnoDB appends the
 * primary key to a secondary index, so it is really
 * `(object_type, directive, object_id)` and covers the whole question.
 */
function install() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = get_table_name();
	$charset = $wpdb->get_charset_collate();

	$schema = "CREATE TABLE {$table} (
		object_type enum('user','post','term') NOT NULL,
		object_id bigint(20) unsigned NOT NULL,
		directive enum('index','noindex') NOT NULL,
		PRIMARY KEY  (object_type,object_id),
		KEY directive (object_type,directive)
	) {$charset};";

	dbDelta( $schema );

	update_option( DB_VERSION_OPTION, DB_VERSION, true );

	// The table has just changed, so anything that asked earlier was told wrong.
	wp_cache_delete( INSTALLED_CACHE_KEY, CACHE_GROUP );
	is_installed( true );
}

/**
 * Whether the store's table is there to be read.
 *
 * A query reading a table that is not there is a fatal error, so the sitemap
 * clauses ask first: the table is created on `init`, and a site can be part
 * way through an upgrade. The answer is kept in the object cache, so the
 * question costs a query once rather than once a sitemap page.
 *
 * @param bool $refresh Whether to ask the database again rather than reuse
 *                      the answer from earlier in the request.
 * @return bool Whether the table exists.
 */
function is_installed( $refresh = false ) {
	global $wpdb;

	static $installed = null;

	if ( null !== $installed && ! $refresh ) {
		return $installed;
	}

	if ( ! $refresh && true === wp_cache_get( INSTALLED_CACHE_KEY, CACHE_GROUP ) ) {
		$installed = true;

		return $installed;
	}

	$table = get_table_name();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The table's own existence, which no API reports. The answer is cached above, further off than the sniff looks.
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

	$installed = ( $found === $table );

	/*
	 * Only the yes is cached. A table that is there stays there, so the
	 * answer is good until something drops it, and `install()` refreshes it
	 * when it makes one. A no is the answer during the moment between a
	 * plugin being activated and `init` creating the table, and caching that
	 * would leave the sitemaps unfiltered for as long as the cache held it.
	 */
	if ( $installed ) {
		wp_cache_set( INSTALLED_CACHE_KEY, true, CACHE_GROUP );
	} else {
		wp_cache_delete( INSTALLED_CACHE_KEY, CACHE_GROUP );
	}

	return $installed;
}

/**
 * Set the directive the index holds for an object.
 *
 * @param string $object_type One of get_object_types().
 * @param int    $object_id   The object's ID.
 * @param string $directive   The directive, or an empty string to hold none.
 * @return bool Whether the index now says what it was asked to.
 */
function set_object_directive( $object_type, $object_id, $directive ) {
	global $wpdb;

	$object_id = (int) $object_id;

	if ( ! in_array( $object_type, get_object_types(), true ) || $object_id <= 0 ) {
		return false;
	}

	if ( ! is_installed() ) {
		return false;
	}

	if ( '' === $directive ) {
		return delete_object_row( $object_type, $object_id );
	}

	if ( ! in_array( $directive, get_directives(), true ) ) {
		return false;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A write to the plugin's own table, which no API covers. Nothing caches a row; the reads go through the object cache or a larger query.
	$written = $wpdb->replace(
		get_table_name(),
		array(
			'object_type' => $object_type,
			'object_id'   => $object_id,
			'directive'   => $directive,
		),
		array( '%s', '%d', '%s' )
	);

	return false !== $written;
}

/**
 * Get the directive the index holds for an object.
 *
 * The index is not what the plugin reads a setting from: this is here for the
 * reindex command to check its work, and for the tests.
 *
 * @param string $object_type One of get_object_types().
 * @param int    $object_id   The object's ID.
 * @return string The directive, an empty string if the index holds none.
 */
function get_object_directive( $object_type, $object_id ) {
	global $wpdb;

	if ( ! is_installed() ) {
		return '';
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, which no API reads. A single row by its primary key, used by the tests and WP-CLI rather than on the front end, so a cache would cost more than it saves.
	$directive = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT directive FROM {$wpdb->prefix}very_basic_seo_robots WHERE object_type = %s AND object_id = %d",
			$object_type,
			(int) $object_id
		)
	);

	return is_string( $directive ) ? $directive : '';
}

/**
 * Remove an object's row from the index.
 *
 * @param string $object_type One of get_object_types().
 * @param int    $object_id   The object's ID.
 * @return bool Whether the index holds no row for the object.
 */
function delete_object_row( $object_type, $object_id ) {
	global $wpdb;

	if ( ! is_installed() ) {
		return false;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A delete from the plugin's own table, which no API covers. Nothing caches a row.
	$deleted = $wpdb->delete(
		get_table_name(),
		array(
			'object_type' => $object_type,
			'object_id'   => (int) $object_id,
		),
		array( '%s', '%d' )
	);

	return false !== $deleted;
}

/**
 * Bring a post's row in the index into line with its meta.
 *
 * Hooked to every post meta write. The value is read back from the meta
 * rather than taken from the hook: the hook's value is the one that was
 * asked for, and `Robots\prevent_storing_default()` may have stored something
 * else. Core empties the meta cache before firing these, so the read is of
 * what was stored.
 *
 * @param int    $meta_id  The meta row's ID, unused.
 * @param int    $post_id  The post ID.
 * @param string $meta_key The meta key written.
 */
function sync_post( $meta_id, $post_id, $meta_key ) {
	if ( INDEXED_DIRECTIVE !== Robots\get_meta_key_directive( $meta_key ) ) {
		return;
	}

	set_object_directive( 'post', $post_id, Robots\get_stored_directive( $post_id, INDEXED_DIRECTIVE ) );
}

/**
 * Bring a term's row in the index into line with its meta.
 *
 * Hooked to every term meta write, as `sync_post()` is to a post's.
 *
 * @param int    $meta_id  The meta row's ID, unused.
 * @param int    $term_id  The term ID.
 * @param string $meta_key The meta key written.
 */
function sync_term( $meta_id, $term_id, $meta_key ) {
	if ( INDEXED_DIRECTIVE !== Terms\get_meta_key_setting( $meta_key ) ) {
		return;
	}

	set_object_directive( 'term', $term_id, Terms\get_term_setting( $term_id, INDEXED_DIRECTIVE ) );
}

/**
 * Remove a deleted post's row from the index.
 *
 * @param int $post_id The post ID.
 */
function delete_post_row( $post_id ) {
	delete_object_row( 'post', $post_id );
}

/**
 * Remove a deleted term's row from the index.
 *
 * @param int $term_id The term ID.
 */
function delete_term_row( $term_id ) {
	delete_object_row( 'term', $term_id );
}

/**
 * Remove a deleted user's row from the index.
 *
 * @param int $user_id The user ID.
 */
function delete_user_row( $user_id ) {
	delete_object_row( 'user', $user_id );
}

/**
 * Get a clause asking the index whether an object holds a directive.
 *
 * A correlated subquery rather than a join: a join reads the index once per
 * row of the table being filtered, 100,000 lookups on a sitemap of 100,000
 * posts, where the subquery builds the set once and tests against it. The
 * exclusion was measured at twice the cost as a join.
 *
 * The outer query's ID is named as a table and a column rather than as one
 * string, so each is quoted on its own: the identifier placeholder would
 * otherwise read `wp_posts.ID` as a single name with a dot in it.
 *
 * @param string $object_type One of get_object_types().
 * @param string $directive   The directive to look for.
 * @param string $id_table    The table or alias of the outer query.
 * @param string $id_column   The column of that table holding the object's ID.
 * @param bool   $exists      True for the objects holding the directive, false
 *                            for those that do not.
 * @return string The clause, an empty string if the store can not be read.
 */
function get_exists_clause( $object_type, $directive, $id_table, $id_column, $exists = true ) {
	global $wpdb;

	if ( ! is_installed() ) {
		return '';
	}

	if ( $exists ) {
		return $wpdb->prepare(
			" AND EXISTS ( SELECT 1 FROM {$wpdb->prefix}very_basic_seo_robots AS very_basic_seo_robots WHERE very_basic_seo_robots.object_type = %s AND very_basic_seo_robots.directive = %s AND very_basic_seo_robots.object_id = %i.%i )",
			$object_type,
			$directive,
			$id_table,
			$id_column
		);
	}

	return $wpdb->prepare(
		" AND NOT EXISTS ( SELECT 1 FROM {$wpdb->prefix}very_basic_seo_robots AS very_basic_seo_robots WHERE very_basic_seo_robots.object_type = %s AND very_basic_seo_robots.directive = %s AND very_basic_seo_robots.object_id = %i.%i )",
		$object_type,
		$directive,
		$id_table,
		$id_column
	);
}

/**
 * Count the rows the store holds.
 *
 * @return int The number of rows.
 */
function count_rows() {
	global $wpdb;

	if ( ! is_installed() ) {
		return 0;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A count of the plugin's own table, which no API reads. Reported by WP-CLI and asserted by the tests, both of which want the live number, so caching it would defeat the purpose.
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}very_basic_seo_robots" );
}

/**
 * Count the objects whose meta asks for a row in the index.
 *
 * What `reindex()` would write, so the two together say whether the index has
 * drifted from the meta it is derived from.
 *
 * @return int The number of objects holding the indexed directive.
 */
function count_stored_settings() {
	global $wpdb;

	list( $set, $unset ) = get_directives();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A count across every post's meta, which the meta API cannot answer without loading each row. Compared against the live table above, so caching it would defeat the purpose.
	$posts = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value IN (%s, %s)",
			Robots\get_directive_meta_key( INDEXED_DIRECTIVE ),
			$set,
			$unset
		)
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A count across every term's meta, which the meta API cannot answer without loading each row. Compared against the live table above, so caching it would defeat the purpose.
	$terms = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT term_id) FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value IN (%s, %s)",
			Terms\get_setting_meta_key( INDEXED_DIRECTIVE ),
			$set,
			$unset
		)
	);

	return $posts + $terms;
}

/**
 * Rebuild the whole index from the post and term meta.
 *
 * The meta is the source of truth, so this is always safe to run: it empties
 * the table and fills it again from what the meta holds.
 *
 * @return array<string, int> How many rows were written, keyed by object type.
 */
function reindex() {
	global $wpdb;

	if ( ! is_installed( true ) ) {
		install();
	}

	/*
	 * The two values the directive is stored as, named one placeholder
	 * apiece: the table's own column names the same two, so a third would be
	 * a schema change rather than a longer list here.
	 */
	list( $set, $unset ) = get_directives();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Emptying the plugin's own table, which no API covers. Nothing caches a row.
	$wpdb->query( "DELETE FROM {$wpdb->prefix}very_basic_seo_robots" );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rebuilds the table from the post meta in one statement. Doing it through the meta API would mean a query per post, and nothing caches a row.
	$wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->prefix}very_basic_seo_robots (object_type, object_id, directive)
			 SELECT 'post', post_id, meta_value FROM {$wpdb->postmeta}
			 WHERE meta_key = %s AND meta_value IN (%s, %s)",
			Robots\get_directive_meta_key( INDEXED_DIRECTIVE ),
			$set,
			$unset
		)
	);

	$posts = (int) $wpdb->rows_affected;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rebuilds the table from the term meta in one statement. Doing it through the meta API would mean a query per term, and nothing caches a row.
	$wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->prefix}very_basic_seo_robots (object_type, object_id, directive)
			 SELECT 'term', term_id, meta_value FROM {$wpdb->termmeta}
			 WHERE meta_key = %s AND meta_value IN (%s, %s)",
			Terms\get_setting_meta_key( INDEXED_DIRECTIVE ),
			$set,
			$unset
		)
	);

	$terms = (int) $wpdb->rows_affected;

	return array(
		'post' => $posts,
		'term' => $terms,
	);
}
