<?php
/**
 * Very Basic SEO: Yoast SEO object settings migration.
 *
 * The settings a site gives one post, term or user, rather than the site as a
 * whole. Yoast SEO stores a post's as post meta, a term's in an option of its
 * own keyed by taxonomy and term ID, and a user's as the contact methods it
 * adds to the user profile screen.
 *
 * Writes go through `update_post_meta()` and `update_term_meta()`, so the
 * filters that keep this plugin from storing a value it would have anyway
 * still apply: a migrated setting that is the default is not stored. That is
 * why the rows are written one at a time rather than in bulk.
 *
 * The cost of writing one row at a time is the object cache: each write
 * invalidates the object's meta cache and bumps the `last_changed` time of its
 * cache group, which is the salt on every cached query of that kind. The time
 * is bumped once for the whole run instead, see `WPCLI\suspend_last_changed()`.
 * Nothing else here works around the cache: a value that is already what the
 * migration would write is not written at all, as `update_metadata()` returns
 * early when the stored value is identical, so a second run is cheap.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\WPCLI\Yoast\Meta;

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings as PluginSettings;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\Social\Networks;
use PWCC\VeryBasicSEO\Social\UserAccounts;
use PWCC\VeryBasicSEO\Terms;
use PWCC\VeryBasicSEO\Titles;
use PWCC\VeryBasicSEO\WPCLI;
use PWCC\VeryBasicSEO\WPCLI\Yoast;
use PWCC\VeryBasicSEO\WPCLI\Yoast\Settings as YoastSettings;
use PWCC\VeryBasicSEO\WPCLI\Yoast\Templates;
use WP_CLI;
use WP_CLI\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the post meta a migration reads and where each value is written.
 *
 * The `type` says how a value is converted: a `template` is rewritten into
 * this plugin's placeholders, an `image` is an attachment ID, and `noindex`
 * is Yoast SEO's three-state indexing setting.
 *
 * Yoast SEO's `_yoast_wpseo_opengraph-image` and `_yoast_wpseo_twitter-image`
 * hold the URL of the image its ID is stored beside, which is what this
 * plugin stores, so the ID is what is read.
 *
 * @return array[] {
 *     Each setting, keyed by Yoast SEO's meta key.
 *
 *     @type string $key  The meta key this plugin stores the value under.
 *     @type string $type How the value is converted.
 * }
 */
function get_post_map() {
	return array(
		Yoast\META_PREFIX . 'title'                 => array(
			'key'  => Titles\META_KEY,
			'type' => 'template',
		),
		Yoast\META_PREFIX . 'metadesc'              => array(
			'key'  => MetaDescription\META_KEY,
			'type' => 'template',
		),
		Yoast\META_PREFIX . 'meta-robots-noindex'   => array(
			'key'  => Robots\get_directive_meta_key( 'noindex' ),
			'type' => 'noindex',
		),
		Yoast\META_PREFIX . 'opengraph-title'       => array(
			'key'  => Social\get_setting_meta_key( 'og_title' ),
			'type' => 'template',
		),
		Yoast\META_PREFIX . 'opengraph-description' => array(
			'key'  => Social\get_setting_meta_key( 'og_description' ),
			'type' => 'template',
		),
		Yoast\META_PREFIX . 'opengraph-image-id'    => array(
			'key'  => Social\get_setting_meta_key( 'og_image' ),
			'type' => 'image',
		),
		Yoast\META_PREFIX . 'twitter-title'         => array(
			'key'  => Social\get_setting_meta_key( 'twitter_title' ),
			'type' => 'template',
		),
		Yoast\META_PREFIX . 'twitter-description'   => array(
			'key'  => Social\get_setting_meta_key( 'twitter_description' ),
			'type' => 'template',
		),
		Yoast\META_PREFIX . 'twitter-image-id'      => array(
			'key'  => Social\get_setting_meta_key( 'twitter_image' ),
			'type' => 'image',
		),
	);
}

/**
 * Get the term settings a migration reads and where each value is written.
 *
 * Keyed by the key Yoast SEO uses inside an entry of its `wpseo_taxonomy_meta`
 * option. See `get_post_map()` for the types.
 *
 * @return array[] Each setting, keyed by Yoast SEO's key.
 */
function get_term_map() {
	$settings = Terms\get_term_settings();

	return array(
		'wpseo_title'   => array(
			'key'  => $settings['title']['meta'],
			'type' => 'template',
		),
		'wpseo_desc'    => array(
			'key'  => $settings['description']['meta'],
			'type' => 'template',
		),
		'wpseo_noindex' => array(
			'key'  => $settings['noindex']['meta'],
			'type' => 'term_noindex',
		),
	);
}

/**
 * Get the social profile each of Yoast SEO's user fields belongs to.
 *
 * Yoast SEO adds its profiles to WordPress's contact methods, so the meta keys
 * are the network names on their own.
 *
 * @return string[] This plugin's profile name, keyed by Yoast SEO's user meta key.
 */
function get_user_map() {
	return array(
		'facebook'  => 'facebook',
		'instagram' => 'instagram',
		'linkedin'  => 'linkedin',
		'youtube'   => 'youtube',
		'wikipedia' => 'wikipedia',
		'twitter'   => 'x',
	);
}

/**
 * Migrate each post's own settings.
 *
 * @param bool $dry_run    Whether to report the posts rather than write to them.
 * @param bool $overwrite  Whether to replace the settings this plugin already holds.
 * @param int  $batch_size Number of posts to read at a time.
 * @return string[] Notices gathered during the migration.
 */
function migrate_posts( $dry_run, $overwrite, $batch_size ) {
	$notices = array();
	$map     = get_post_map();
	$ids     = get_post_ids();

	if ( ! $ids ) {
		WP_CLI::log( 'No posts hold Yoast SEO settings.' );
		return $notices;
	}

	$progress  = Utils\make_progress_bar( 'Migrating posts', count( $ids ) );
	$migrated  = 0;
	$kept      = 0;
	$canonical = 0;
	$by_type   = array();

	foreach ( array_chunk( $ids, $batch_size ) as $batch ) {
		_prime_post_caches( $batch, false, true );

		foreach ( $batch as $post_id ) {
			$result = migrate_post( $post_id, $map, $dry_run, $overwrite, $notices );

			$migrated += $result['migrated'] ? 1 : 0;
			$kept     += $result['kept'] ? 1 : 0;

			if ( $result['migrated'] ) {
				$post_type             = get_post_type_name( $post_id );
				$by_type[ $post_type ] = ( $by_type[ $post_type ] ?? 0 ) + 1;
			}

			if ( '' !== (string) get_post_meta( $post_id, Yoast\META_PREFIX . 'canonical', true ) ) {
				++$canonical;
			}

			$progress->tick();
		}

		if ( ! $dry_run ) {
			Utils\wp_clear_object_cache();
		}
	}

	$progress->finish();

	if ( $canonical ) {
		$notices[] = sprintf( 'Yoast SEO holds a canonical URL for %d %s, which Very Basic SEO has no setting for.', $canonical, Utils\pluralize( 'post', $canonical ) );
	}

	report_objects( $dry_run, $migrated, $kept, 'post', $by_type );

	return $notices;
}

/**
 * Get the name of a post's type, for the breakdown a migration reports.
 *
 * The migration reads the meta table directly, so it reaches a post whose
 * type is no longer registered and a meta row whose post has been deleted.
 * Neither has a post type to name, so both are counted as unknown.
 *
 * @param int $post_id The post ID.
 * @return string The post type, or `unknown`.
 */
function get_post_type_name( $post_id ) {
	$post_type = get_post_type( $post_id );

	return is_string( $post_type ) && '' !== $post_type ? $post_type : 'unknown';
}

/**
 * Migrate one post's settings.
 *
 * @param int      $post_id   The post ID.
 * @param array[]  $map       The post settings map, see `get_post_map()`.
 * @param bool     $dry_run   Whether to report the settings rather than store them.
 * @param bool     $overwrite Whether to replace the settings this plugin already holds.
 * @param string[] $notices   Notices gathered so far. Passed by reference.
 * @return array {
 *     What the post had to migrate.
 *
 *     @type bool $migrated Whether a setting was migrated.
 *     @type bool $kept     Whether a setting this plugin already held was kept.
 * }
 */
function migrate_post( $post_id, $map, $dry_run, $overwrite, &$notices ) {
	$migrated = false;
	$kept     = false;

	foreach ( $map as $yoast_key => $setting ) {
		$value = get_post_meta( $post_id, $yoast_key, true );
		$value = convert( $value, $setting['type'], 'post', $notices );

		if ( null === $value ) {
			continue;
		}

		/*
		 * Whether this plugin holds the setting is whether it has a row: a
		 * setting given its default is deleted rather than stored, see each
		 * `prevent_storing_default()`. Reading the value instead would find
		 * the default registered for the meta key, which for an image is `0`
		 * rather than an empty string.
		 */
		if ( ! $overwrite && metadata_exists( 'post', $post_id, $setting['key'] ) ) {
			$kept = true;
			continue;
		}

		$migrated = true;

		if ( $dry_run ) {
			continue;
		}

		if ( 'noindex' === $setting['type'] ) {
			Robots\set_post_robots_setting( $post_id, 'noindex', $value );
			continue;
		}

		update_post_meta( $post_id, $setting['key'], $value );
	}

	return array(
		'migrated' => $migrated,
		'kept'     => $kept,
	);
}

/**
 * Migrate each term's own settings.
 *
 * @param bool $dry_run   Whether to report the terms rather than write to them.
 * @param bool $overwrite Whether to replace the settings this plugin already holds.
 * @return string[] Notices gathered during the migration.
 */
function migrate_terms( $dry_run, $overwrite ) {
	$notices    = array();
	$map        = get_term_map();
	$taxonomies = PluginSettings\get_supported_taxonomies();
	$stored     = Yoast\get_yoast_option( Yoast\OPTION_TAXONOMY_META );
	$migrated   = 0;
	$kept       = 0;
	$found      = 0;

	foreach ( $stored as $taxonomy => $terms ) {
		if ( ! is_array( $terms ) ) {
			continue;
		}

		if ( ! in_array( $taxonomy, $taxonomies, true ) ) {
			$notices[] = sprintf( 'Skipped the taxonomy %s, which Very Basic SEO does not cover.', $taxonomy );
			continue;
		}

		foreach ( $terms as $term_id => $settings ) {
			if ( ! is_array( $settings ) || ! term_exists( (int) $term_id, $taxonomy ) ) {
				continue;
			}

			++$found;

			$result = migrate_term( (int) $term_id, $settings, $map, $dry_run, $overwrite, $notices );

			$migrated += $result['migrated'] ? 1 : 0;
			$kept     += $result['kept'] ? 1 : 0;
		}
	}

	if ( ! $found ) {
		WP_CLI::log( 'No terms hold Yoast SEO settings.' );
		return $notices;
	}

	report_objects( $dry_run, $migrated, $kept, 'term' );

	return $notices;
}

/**
 * Migrate one term's settings.
 *
 * @param int      $term_id   The term ID.
 * @param array    $settings  The term's entry of Yoast SEO's taxonomy meta option.
 * @param array[]  $map       The term settings map, see `get_term_map()`.
 * @param bool     $dry_run   Whether to report the settings rather than store them.
 * @param bool     $overwrite Whether to replace the settings this plugin already holds.
 * @param string[] $notices   Notices gathered so far. Passed by reference.
 * @return array What the term had to migrate, see `migrate_post()`.
 */
function migrate_term( $term_id, $settings, $map, $dry_run, $overwrite, &$notices ) {
	$migrated = false;
	$kept     = false;

	foreach ( $map as $yoast_key => $setting ) {
		$value = convert( $settings[ $yoast_key ] ?? '', $setting['type'], 'taxonomy', $notices );

		if ( null === $value ) {
			continue;
		}

		if ( ! $overwrite && metadata_exists( 'term', $term_id, $setting['key'] ) ) {
			$kept = true;
			continue;
		}

		$migrated = true;

		if ( $dry_run ) {
			continue;
		}

		if ( 'term_noindex' === $setting['type'] ) {
			Robots\set_term_robots_setting( $term_id, 'noindex', $value );
			continue;
		}

		update_term_meta( $term_id, $setting['key'], $value );
	}

	return array(
		'migrated' => $migrated,
		'kept'     => $kept,
	);
}

/**
 * Migrate each user's social profiles.
 *
 * @param bool $dry_run   Whether to report the users rather than write to them.
 * @param bool $overwrite Whether to replace the profiles this plugin already holds.
 * @return string[] Notices gathered during the migration.
 */
function migrate_users( $dry_run, $overwrite ) {
	$notices  = array();
	$map      = array_intersect( get_user_map(), Networks\get_profile_names() );
	$user_ids = get_user_ids( array_keys( $map ) );

	if ( ! $user_ids ) {
		WP_CLI::log( 'No users hold Yoast SEO social profiles.' );
		return $notices;
	}

	$migrated = 0;
	$kept     = 0;

	foreach ( $user_ids as $user_id ) {
		$result = migrate_user( $user_id, $map, $dry_run, $overwrite );

		$migrated += $result['migrated'] ? 1 : 0;
		$kept     += $result['kept'] ? 1 : 0;
	}

	report_objects( $dry_run, $migrated, $kept, 'user' );

	return $notices;
}

/**
 * Migrate one user's social profiles.
 *
 * @param int      $user_id   The user ID.
 * @param string[] $map       This plugin's profile name, keyed by Yoast SEO's user meta key.
 * @param bool     $dry_run   Whether to report the profiles rather than store them.
 * @param bool     $overwrite Whether to replace the profiles this plugin already holds.
 * @return array What the user had to migrate, see `migrate_post()`.
 */
function migrate_user( $user_id, $map, $dry_run, $overwrite ) {
	$migrated = false;
	$kept     = false;

	foreach ( $map as $yoast_key => $profile ) {
		$value = get_user_meta( $user_id, $yoast_key, true );

		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			continue;
		}

		// Yoast SEO stores an X account as a handle, the rest as URLs.
		$value = 'x' === $profile ? YoastSettings\get_x_url( $value ) : trim( $value );

		$meta_key = UserAccounts\get_user_meta_key( $profile );

		if ( ! $overwrite && metadata_exists( 'user', $user_id, $meta_key ) ) {
			$kept = true;
			continue;
		}

		$migrated = true;

		if ( ! $dry_run ) {
			update_user_meta( $user_id, $meta_key, sanitize_url( $value ) );
		}
	}

	return array(
		'migrated' => $migrated,
		'kept'     => $kept,
	);
}

/**
 * Convert one of Yoast SEO's stored values.
 *
 * @param mixed    $value   The stored value.
 * @param string   $type    How the value is converted, see `get_post_map()`.
 * @param string   $context Placeholder context of a template.
 * @param string[] $notices Notices gathered so far. Passed by reference.
 * @return string|int|bool|null The value to store, null to leave the setting alone.
 */
function convert( $value, $type, $context, &$notices ) {
	switch ( $type ) {
		case 'template':
			$template = Templates\convert_and_report( $value, $context, $notices );

			return '' === $template ? null : $template;

		case 'image':
			$id = absint( $value );

			return $id ? $id : null;

		case 'noindex':
			/*
			 * Yoast SEO stores `1` for noindex and `2` for index. `0`, and no
			 * value at all, are the post type's own setting, which this plugin
			 * stores by storing nothing.
			 */
			if ( '1' === (string) $value ) {
				return true;
			}

			return '2' === (string) $value ? false : null;

		case 'term_noindex':
			if ( 'noindex' === $value ) {
				return true;
			}

			return 'index' === $value ? false : null;
	}

	return null;
}

/**
 * Get the IDs of the posts holding Yoast SEO settings.
 *
 * Read in one query rather than through `WP_Query` so a post of any status,
 * and of a post type that is no longer registered, is found.
 *
 * @return int[] The post IDs, in ascending order.
 */
function get_post_ids() {
	global $wpdb;

	$keys         = array_keys( get_post_map() );
	$keys[]       = Yoast\META_PREFIX . 'canonical';
	$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );

	$sql = "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ({$placeholders}) AND meta_value != '' ORDER BY post_id ASC";

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One-off command, the placeholders are built above and each key is passed as a value.
	$ids = $wpdb->get_col( $wpdb->prepare( $sql, $keys ) );

	return array_map( 'intval', (array) $ids );
}

/**
 * Get the IDs of the users holding Yoast SEO social profiles.
 *
 * @param string[] $keys The user meta keys to look for.
 * @return int[] The user IDs, in ascending order.
 */
function get_user_ids( $keys ) {
	global $wpdb;

	if ( ! $keys ) {
		return array();
	}

	$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );

	$sql = "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ({$placeholders}) AND meta_value != '' ORDER BY user_id ASC";

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One-off command, the placeholders are built above and each key is passed as a value.
	$ids = $wpdb->get_col( $wpdb->prepare( $sql, $keys ) );

	return array_map( 'intval', (array) $ids );
}

/**
 * Report what a step of the migration did to a kind of object.
 *
 * @param bool   $dry_run  Whether the run is a dry run.
 * @param int    $migrated Number of objects with a setting to migrate.
 * @param int    $kept     Number of objects whose settings this plugin already held.
 * @param string $noun     Name of the object, singular, eg `post`.
 * @param int[]  $by_type  Optional. Number of objects of each type, keyed by type name.
 */
function report_objects( $dry_run, $migrated, $kept, $noun, $by_type = array() ) {
	$plural    = Utils\pluralize( $noun, $migrated );
	$breakdown = format_breakdown( $by_type );

	WPCLI\report(
		$dry_run,
		sprintf( 'Migrated %d %s%s.', $migrated, $plural, $breakdown ),
		sprintf( '%d %s%s to migrate.', $migrated, $plural, $breakdown )
	);

	if ( $kept ) {
		WP_CLI::log( sprintf( 'Kept the settings Very Basic SEO already holds on %d %s. Pass --overwrite to replace them.', $kept, Utils\pluralize( $noun, $kept ) ) );
	}
}

/**
 * Format the per-type breakdown of what a step of the migration did.
 *
 * A site whose objects are all of one type learns nothing from a breakdown
 * repeating the total, so one is written only where there are several types.
 * The largest type is named first, and two of a size are named in alphabetical
 * order: PHP 7.4 does not sort equal values in a stable order.
 *
 * @param int[] $by_type Number of objects of each type, keyed by type name.
 * @return string The breakdown, eg ` (104 post, 14 page)`, or an empty string.
 */
function format_breakdown( $by_type ) {
	if ( count( $by_type ) < 2 ) {
		return '';
	}

	uksort(
		$by_type,
		static function ( $a, $b ) use ( $by_type ) {
			return array( $by_type[ $b ], $a ) <=> array( $by_type[ $a ], $b );
		}
	);

	$parts = array();

	foreach ( $by_type as $type => $count ) {
		$parts[] = sprintf( '%d %s', $count, $type );
	}

	return sprintf( ' (%s)', implode( ', ', $parts ) );
}
