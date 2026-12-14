<?php
/**
 * Very Basic SEO: Yoast SEO settings migration.
 *
 * Yoast SEO keeps its site-wide settings in three options: `wpseo` holds the
 * general ones, `wpseo_titles` the titles, descriptions and indexing, and
 * `wpseo_social` the sharing. All of this plugin's settings are one option,
 * so the migration is a map from the keys of those three to the keys of it.
 *
 * The settings of a feature this plugin does not have are left behind, and the
 * settings of a feature Yoast SEO does not have are left as they are. Both are
 * reported rather than guessed at.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\WPCLI\Yoast\Settings;

use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings as PluginSettings;
use PWCC\VeryBasicSEO\Social\Networks;
use PWCC\VeryBasicSEO\WPCLI;
use PWCC\VeryBasicSEO\WPCLI\Yoast;
use PWCC\VeryBasicSEO\WPCLI\Yoast\Templates;
use WP_CLI;
use WP_CLI\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Settings holding a list of names rather than a value per name.
 *
 * A list is migrated whole: a site that has chosen which post types to hide
 * has chosen the ones it did not name as much as the ones it did, so the
 * entries can not be merged one at a time.
 *
 * @var string[]
 */
const LIST_SETTINGS = array( 'noindex_post_types', 'noindex_taxonomies' );

/**
 * Migrate the site-wide settings.
 *
 * @param bool $dry_run   Whether to report the settings rather than store them.
 * @param bool $overwrite Whether to replace the settings this plugin already holds.
 * @return string[] Notices gathered during the migration.
 */
function migrate( $dry_run, $overwrite ) {
	$notices = array();
	$titles  = Yoast\get_yoast_option( Yoast\OPTION_TITLES );
	$social  = Yoast\get_yoast_option( Yoast\OPTION_SOCIAL );

	if ( ! $titles && ! $social ) {
		WP_CLI::log( 'No Yoast SEO settings are stored.' );
		return $notices;
	}

	$migrated = build( $titles, $social, $notices );
	$stored   = get_option( PluginSettings\OPTION_NAME, array() );
	$stored   = is_array( $stored ) ? $stored : array();
	$merged   = merge( $stored, $migrated, $overwrite );
	$changed  = count_changes( $stored, $merged );

	// What overwriting would change on top of this run is what this run kept.
	$kept = $overwrite ? 0 : count_changes( $merged, merge( $stored, $migrated, true ) );

	if ( ! $dry_run && $changed ) {
		update_option( PluginSettings\OPTION_NAME, PluginSettings\sanitize_settings( $merged ) );
	}

	$noun = Utils\pluralize( 'setting', $changed );

	WPCLI\report(
		$dry_run,
		sprintf( 'Migrated %d %s.', $changed, $noun ),
		sprintf( '%d %s to migrate.', $changed, $noun )
	);

	if ( $kept ) {
		WP_CLI::log( sprintf( 'Kept %d %s Very Basic SEO already holds. Pass --overwrite to replace them.', $kept, Utils\pluralize( 'setting', $kept ) ) );
	}

	return $notices;
}

/**
 * Build this plugin's settings from Yoast SEO's.
 *
 * Only the settings Yoast SEO has an equivalent for are returned: anything
 * left out keeps whatever this plugin has.
 *
 * @param array    $titles  The `wpseo_titles` option.
 * @param array    $social  The `wpseo_social` option.
 * @param string[] $notices Notices gathered so far. Passed by reference.
 * @return array The settings, keyed by setting name.
 */
function build( $titles, $social, &$notices ) {
	$settings = array();

	$separator = get_separator( $titles['separator'] ?? '' );

	if ( '' !== $separator ) {
		$settings['title_separator'] = $separator;
	}

	$settings['home_title']       = Templates\convert_and_report( $titles['title-home-wpseo'] ?? '', 'home', $notices );
	$settings['home_description'] = Templates\convert_and_report( $titles['metadesc-home-wpseo'] ?? '', 'home', $notices );

	$settings = array_merge( $settings, build_representation( $titles, $notices ) );
	$settings = array_merge( $settings, build_post_types( $titles, $notices ) );
	$settings = array_merge( $settings, build_taxonomies( $titles, $notices ) );
	$settings = array_merge( $settings, build_archives( $titles, $notices ) );
	$settings = array_merge( $settings, build_social( $titles, $social, $notices ) );

	return $settings;
}

/**
 * Get the separator a Yoast SEO separator option stands for.
 *
 * Yoast SEO stores the name of a separator, eg `sc-ndash`, and this plugin
 * stores the character itself. The two offer the same fourteen characters.
 *
 * @param mixed $name The stored separator name.
 * @return string The separator, an empty string if the name is not one of them.
 */
function get_separator( $name ) {
	/*
	 * The characters Yoast SEO's own names give, rather than what the names
	 * say: it stores `>` under `sc-lt` and `<` under `sc-gt`, and the
	 * character is what a site chose from the list it was shown.
	 */
	$separators = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '>',
		'sc-gt'     => '<',
	);

	if ( ! is_string( $name ) || ! isset( $separators[ $name ] ) ) {
		return '';
	}

	$separator = $separators[ $name ];

	return in_array( $separator, PluginSettings\get_title_separators(), true ) ? $separator : '';
}

/**
 * Build the settings describing what the site represents.
 *
 * @param array    $titles  The `wpseo_titles` option.
 * @param string[] $notices Notices gathered so far. Passed by reference.
 * @return array The settings, keyed by setting name.
 */
function build_representation( $titles, &$notices ) {
	$settings = array();

	if ( isset( $titles['company_or_person'] ) ) {
		$settings['site_represents'] = 'person' === $titles['company_or_person'] ? 'person' : 'organization';
	}

	$settings['person_user_id']    = absint( $titles['company_or_person_user_id'] ?? 0 );
	$settings['person_image']      = absint( $titles['person_logo_id'] ?? 0 );
	$settings['organization_name'] = is_string( $titles['company_name'] ?? null ) ? $titles['company_name'] : '';
	$settings['organization_logo'] = absint( $titles['company_logo_id'] ?? 0 );

	if ( ! empty( $titles['company_alternate_name'] ) || ! empty( $titles['alternate_website_name'] ) ) {
		$notices[] = 'Yoast SEO holds an alternate name, which Very Basic SEO has no setting for.';
	}

	return $settings;
}

/**
 * Build the per post type settings.
 *
 * @param array    $titles  The `wpseo_titles` option.
 * @param string[] $notices Notices gathered so far. Passed by reference.
 * @return array The settings, keyed by setting name.
 */
function build_post_types( $titles, &$notices ) {
	$settings = array(
		'noindex_post_types'             => array(),
		'post_type_titles'               => array(),
		'post_type_descriptions'         => array(),
		'post_type_schema_types'         => array(),
		'post_type_share_images'         => array(),
		'noindex_post_type_archives'     => array(),
		'post_type_archive_titles'       => array(),
		'post_type_archive_descriptions' => array(),
		'post_type_archive_share_images' => array(),
	);

	foreach ( Robots\get_supported_post_types() as $post_type ) {
		if ( ! empty( $titles[ "noindex-{$post_type}" ] ) ) {
			$settings['noindex_post_types'][] = $post_type;
		}

		$settings['post_type_titles'][ $post_type ]       = Templates\convert_and_report( $titles[ "title-{$post_type}" ] ?? '', 'post', $notices );
		$settings['post_type_descriptions'][ $post_type ] = Templates\convert_and_report( $titles[ "metadesc-{$post_type}" ] ?? '', 'post', $notices );
		$settings['post_type_share_images'][ $post_type ] = absint( $titles[ "social-image-id-{$post_type}" ] ?? 0 );

		$schema_type = get_schema_type( $titles[ "schema-article-type-{$post_type}" ] ?? '', $notices );

		if ( '' !== $schema_type ) {
			$settings['post_type_schema_types'][ $post_type ] = $schema_type;
		}
	}

	foreach ( PluginSettings\get_archive_post_types() as $post_type ) {
		$settings['post_type_archive_titles'][ $post_type ]       = Templates\convert_and_report( $titles[ "title-ptarchive-{$post_type}" ] ?? '', 'post_type_archive', $notices );
		$settings['post_type_archive_descriptions'][ $post_type ] = Templates\convert_and_report( $titles[ "metadesc-ptarchive-{$post_type}" ] ?? '', 'post_type_archive', $notices );
		$settings['post_type_archive_share_images'][ $post_type ] = absint( $titles[ "social-image-id-ptarchive-{$post_type}" ] ?? 0 );

		if ( ! empty( $titles[ "noindex-ptarchive-{$post_type}" ] ) ) {
			$settings['noindex_post_type_archives'][] = $post_type;
		}
	}

	return $settings;
}

/**
 * Get the Schema.org type a Yoast SEO article type stands for.
 *
 * Yoast SEO offers every article type Schema.org describes; this plugin
 * offers the three a search engine reads, plus the type that is no article at
 * all. A type outside those is reported rather than approximated.
 *
 * @param mixed    $type    The stored article type.
 * @param string[] $notices Notices gathered so far. Passed by reference.
 * @return string The type, an empty string to leave the setting alone.
 */
function get_schema_type( $type, &$notices ) {
	if ( ! is_string( $type ) || '' === $type ) {
		return '';
	}

	// Yoast SEO's `None` is a post type that is not an article, which this plugin calls a web page.
	if ( 'None' === $type ) {
		return 'WebPage';
	}

	if ( isset( PluginSettings\get_schema_types()[ $type ] ) ) {
		return $type;
	}

	$notices[] = sprintf( 'Dropped the Schema.org type %s, which Very Basic SEO does not offer.', $type );

	return '';
}

/**
 * Build the per taxonomy settings.
 *
 * @param array    $titles  The `wpseo_titles` option.
 * @param string[] $notices Notices gathered so far. Passed by reference.
 * @return array The settings, keyed by setting name.
 */
function build_taxonomies( $titles, &$notices ) {
	$settings = array(
		'noindex_taxonomies'    => array(),
		'taxonomy_titles'       => array(),
		'taxonomy_descriptions' => array(),
	);

	foreach ( PluginSettings\get_supported_taxonomies() as $taxonomy ) {
		if ( ! empty( $titles[ "noindex-tax-{$taxonomy}" ] ) ) {
			$settings['noindex_taxonomies'][] = $taxonomy;
		}

		$settings['taxonomy_titles'][ $taxonomy ]       = Templates\convert_and_report( $titles[ "title-tax-{$taxonomy}" ] ?? '', 'taxonomy', $notices );
		$settings['taxonomy_descriptions'][ $taxonomy ] = Templates\convert_and_report( $titles[ "metadesc-tax-{$taxonomy}" ] ?? '', 'taxonomy', $notices );
	}

	return $settings;
}

/**
 * Build the archive settings.
 *
 * Yoast SEO can disable an archive outright as well as hide it from search
 * engines. This plugin only hides one, so a disabled archive is migrated as
 * hidden and the difference is reported.
 *
 * @param array    $titles  The `wpseo_titles` option.
 * @param string[] $notices Notices gathered so far. Passed by reference.
 * @return array The settings, keyed by setting name.
 */
function build_archives( $titles, &$notices ) {
	$archives = array(
		'date'        => array(
			'setting' => 'noindex_date_archives',
			'noindex' => 'noindex-archive-wpseo',
			'disable' => 'disable-date',
			'title'   => 'title-archive-wpseo',
			'desc'    => 'metadesc-archive-wpseo',
			'context' => 'date',
		),
		'author'      => array(
			'setting' => 'noindex_author_archives',
			'noindex' => 'noindex-author-wpseo',
			'disable' => 'disable-author',
			'title'   => 'title-author-wpseo',
			'desc'    => 'metadesc-author-wpseo',
			'context' => 'author',
		),
		'post_format' => array(
			'setting' => 'noindex_post_format_archives',
			'noindex' => 'noindex-tax-post_format',
			'disable' => 'disable-post_format',
			'title'   => 'title-tax-post_format',
			'desc'    => 'metadesc-tax-post_format',
			'context' => 'post_format',
		),
	);

	$settings = array(
		'archive_titles'       => array(),
		'archive_descriptions' => array(),
	);

	foreach ( $archives as $key => $archive ) {
		$disabled = ! empty( $titles[ $archive['disable'] ] );

		$settings[ $archive['setting'] ]          = $disabled || ! empty( $titles[ $archive['noindex'] ] );
		$settings['archive_titles'][ $key ]       = Templates\convert_and_report( $titles[ $archive['title'] ] ?? '', $archive['context'], $notices );
		$settings['archive_descriptions'][ $key ] = Templates\convert_and_report( $titles[ $archive['desc'] ] ?? '', $archive['context'], $notices );

		if ( $disabled ) {
			$notices[] = sprintf( 'Yoast SEO disables the %s archives. Very Basic SEO can only hide them from search engines, which is what was migrated.', $key );
		}
	}

	return $settings;
}

/**
 * Build the sharing settings.
 *
 * @param array    $titles  The `wpseo_titles` option, which holds the front
 *                          page sharing values.
 * @param array    $social  The `wpseo_social` option.
 * @param string[] $notices Notices gathered so far. Passed by reference.
 * @return array The settings, keyed by setting name.
 */
function build_social( $titles, $social, &$notices ) {
	$settings = array(
		'opengraph'           => ! empty( $social['opengraph'] ),
		'twitter_cards'       => ! empty( $social['twitter'] ),
		'default_share_image' => absint( $social['og_default_image_id'] ?? 0 ),
		'social_profiles'     => build_profiles( $social, $notices ),
	);

	$card_type = $social['twitter_card_type'] ?? '';

	if ( is_string( $card_type ) && isset( PluginSettings\get_twitter_card_types()[ $card_type ] ) ) {
		$settings['twitter_card_type'] = $card_type;
	} elseif ( '' !== $card_type ) {
		$notices[] = sprintf( 'Dropped the card type %s, which Very Basic SEO does not offer.', $card_type );
	}

	/*
	 * The front page's sharing values. Yoast SEO 20 and later holds them in
	 * `wpseo_titles`, earlier versions in `wpseo_social`, so both are read
	 * and the newer location wins.
	 */
	$settings['home_og_title']       = Templates\convert_and_report(
		first_value( $titles, 'open_graph_frontpage_title', $social, 'og_frontpage_title' ),
		'home',
		$notices
	);
	$settings['home_og_description'] = Templates\convert_and_report(
		first_value( $titles, 'open_graph_frontpage_desc', $social, 'og_frontpage_desc' ),
		'home',
		$notices
	);
	$settings['home_share_image']    = absint(
		first_value( $titles, 'open_graph_frontpage_image_id', $social, 'og_frontpage_image_id' )
	);

	return $settings;
}

/**
 * Get the first of two of Yoast SEO's options that holds a value.
 *
 * A setting Yoast SEO moved between options is read from both, newer first.
 *
 * @param array  $first       The option checked first.
 * @param string $first_key   Key of the setting in that option.
 * @param array  $second      The option checked second.
 * @param string $second_key  Key of the setting in that option.
 * @return mixed The value, an empty string when neither option holds one.
 */
function first_value( $first, $first_key, $second, $second_key ) {
	if ( ! empty( $first[ $first_key ] ) ) {
		return $first[ $first_key ];
	}

	if ( ! empty( $second[ $second_key ] ) ) {
		return $second[ $second_key ];
	}

	return '';
}

/**
 * Build the site's social profiles.
 *
 * This plugin holds the URL of each profile. Yoast SEO holds a URL for most
 * of them, a handle for X, and a list of URLs it does not name a network for,
 * which is where a Bluesky or GitHub profile is found.
 *
 * @param array    $social  The `wpseo_social` option.
 * @param string[] $notices Notices gathered so far. Passed by reference.
 * @return string[] URL of each profile, keyed by profile name.
 */
function build_profiles( $social, &$notices ) {
	$keys = array(
		'facebook'  => 'facebook_site',
		'instagram' => 'instagram_url',
		'linkedin'  => 'linkedin_url',
		'youtube'   => 'youtube_url',
		'wikipedia' => 'wikipedia_url',
		'mastodon'  => 'mastodon_url',
	);

	$profiles = array();

	foreach ( $keys as $profile => $key ) {
		$profiles[ $profile ] = is_string( $social[ $key ] ?? null ) ? trim( $social[ $key ] ) : '';
	}

	$profiles['x'] = get_x_url( $social['twitter_site'] ?? '' );

	$other = array_filter( (array) ( $social['other_social_urls'] ?? array() ), 'is_string' );

	foreach ( $other as $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		if ( '' === ( $profiles['bluesky'] ?? '' ) && preg_match( '/(^|\.)(bsky\.app|bsky\.social)$/i', $host ) ) {
			$profiles['bluesky'] = trim( $url );
			continue;
		}

		if ( '' === ( $profiles['github'] ?? '' ) && preg_match( '/(^|\.)github\.com$/i', $host ) ) {
			$profiles['github'] = trim( $url );
			continue;
		}

		$notices[] = sprintf( 'Yoast SEO holds the profile %s, which is not one of Very Basic SEO\'s networks.', $url );
	}

	// The networks are filterable, so only the ones this site offers are kept.
	return array_filter( array_intersect_key( $profiles, array_flip( Networks\get_profile_names() ) ) );
}

/**
 * Get the URL of an X profile Yoast SEO holds.
 *
 * Yoast SEO stores a handle, with or without its `@`, and this plugin stores
 * the URL of the account. A value that is already a URL is kept as it is.
 *
 * @param mixed $handle The stored handle.
 * @return string The profile URL, an empty string if there is no handle.
 */
function get_x_url( $handle ) {
	if ( ! is_string( $handle ) ) {
		return '';
	}

	$handle = trim( $handle );

	if ( '' === $handle ) {
		return '';
	}

	if ( preg_match( '#^https?://#i', $handle ) ) {
		return $handle;
	}

	return 'https://x.com/' . ltrim( $handle, '@' );
}

/**
 * Merge the migrated settings into the ones this plugin holds.
 *
 * A setting this plugin has already been given is kept unless the migration
 * was asked to overwrite, so a second run adds what a first one could not.
 * The settings holding a value per post type or taxonomy are merged one entry
 * at a time; see LIST_SETTINGS for the ones that are not.
 *
 * @param array $stored    The settings as they are stored.
 * @param array $migrated  The settings built from Yoast SEO's.
 * @param bool  $overwrite Whether to replace the settings this plugin holds.
 * @return array The merged settings.
 */
function merge( $stored, $migrated, $overwrite ) {
	$defaults = PluginSettings\get_default_settings();
	$merged   = $stored;

	foreach ( $migrated as $name => $value ) {
		$default = $defaults[ $name ] ?? '';
		$current = $stored[ $name ] ?? $default;

		if ( is_array( $value ) && ! in_array( $name, LIST_SETTINGS, true ) ) {
			$merged[ $name ] = merge_map( is_array( $current ) ? $current : array(), $value, $overwrite );
			continue;
		}

		if ( $overwrite || $current === $default || ( is_array( $default ) && ! $current ) ) {
			$merged[ $name ] = $value;
		}
	}

	return $merged;
}

/**
 * Merge a setting holding a value per post type or taxonomy.
 *
 * @param array $current   The entries this plugin holds.
 * @param array $migrated  The entries built from Yoast SEO's settings.
 * @param bool  $overwrite Whether to replace the entries this plugin holds.
 * @return array The merged entries.
 */
function merge_map( $current, $migrated, $overwrite ) {
	foreach ( $migrated as $key => $value ) {
		if ( $overwrite || ! isset( $current[ $key ] ) || '' === $current[ $key ] || 0 === $current[ $key ] ) {
			$current[ $key ] = $value;
		}
	}

	return $current;
}

/**
 * Count the settings a migration changes.
 *
 * Counted after sanitizing, so a template that is the plugin's own default,
 * and an entry of a setting that is not stored, are not reported as changes.
 *
 * @param array $stored The settings as they are stored.
 * @param array $merged The settings as they would be stored.
 * @return int The number of settings whose value changes.
 */
function count_changes( $stored, $merged ) {
	$before = PluginSettings\sanitize_settings( $stored );
	$after  = PluginSettings\sanitize_settings( $merged );
	$count  = 0;

	foreach ( $after as $name => $value ) {
		if ( ( $before[ $name ] ?? null ) !== $value ) {
			++$count;
		}
	}

	return $count;
}
