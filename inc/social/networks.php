<?php
/**
 * Very Basic SEO: The social networks a profile can be held on.
 *
 * One array describes every network the site and its users can hold an
 * account on, so the settings page and the user profile screen always offer
 * the same list, and the tags naming an account are built from the same
 * regular expressions wherever the URL is stored.
 *
 * A profile is stored as the URL of the account, which is what a reader
 * follows and what `rel="me"` needs. Some tags name an account as a handle
 * instead, eg `twitter:creator`, so each network that has a handle carries
 * the pattern its URL is read with and the format the handle is written in.
 *
 * Where the URLs themselves live: the site's are the `social_profiles`
 * setting, see `inc/settings.php`; a user's are user meta, see
 * `inc/social/user-accounts.php`; and which of the two a tag names is
 * `inc/social/accounts.php`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Social\Networks;

use function PWCC\VeryBasicSEO\prepare_output_url;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the social profiles the site and its users can hold.
 *
 * Each profile is keyed by its name, which is both the key of the
 * `social_profiles` setting and, with `UserAccounts\USER_META_PREFIX`, the user meta key
 * the user's own profile is stored under.
 *
 * `handle_pattern` is matched against the path of the profile URL, so a
 * pattern starts at the leading slash and a host is never part of it. The
 * named groups it captures, and `{host}`, are what `handle_format` writes
 * the handle from. A profile no tag names as a handle leaves both empty.
 *
 * @return array[] {
 *     Each profile, keyed by name, in the order they are offered.
 *
 *     @type array $profile {
 *         @type string $label          Label of the profile's field.
 *         @type string $site_tag       Tag naming the site's account, empty for none.
 *         @type string $author_tag     Tag naming a post author's account, empty for none.
 *         @type string $handle_pattern Pattern the handle is read from the URL path with, empty for none.
 *         @type string $handle_format  Format the handle is written in, empty for none.
 *     }
 * }
 */
function get_profiles() {
	$profiles = array(
		'facebook'  => array(
			'label'          => __( 'Facebook URL', 'very-basic-seo' ),
			'site_tag'       => 'article:publisher',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'x'         => array(
			'label'          => __( 'X URL', 'very-basic-seo' ),
			'site_tag'       => 'twitter:site',
			'author_tag'     => 'twitter:creator',
			'handle_pattern' => '#^/@?(?P<handle>[A-Za-z0-9_]{1,15})/?$#',
			'handle_format'  => '@{handle}',
		),
		'mastodon'  => array(
			'label'          => __( 'Mastodon URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => 'fediverse:creator',
			// `/@username`, as a profile is linked, or `/users/username`, as it is served.
			'handle_pattern' => '#^/(?:@|users/)?(?P<handle>[A-Za-z0-9_]{1,30})/?$#',
			'handle_format'  => '@{handle}@{host}',
		),
		'bluesky'   => array(
			'label'          => __( 'Bluesky URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'instagram' => array(
			'label'          => __( 'Instagram URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'linkedin'  => array(
			'label'          => __( 'LinkedIn URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'youtube'   => array(
			'label'          => __( 'YouTube URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'github'    => array(
			'label'          => __( 'GitHub URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'wikipedia' => array(
			'label'          => __( 'Wikipedia URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
	);

	/**
	 * Filters the social profiles the site and its users can hold.
	 *
	 * The settings page, the user profile screen, the tags naming an account
	 * and the `rel="me"` links all read this array, so a profile added here
	 * is offered and rendered everywhere. Removing one leaves whatever is
	 * already stored under its name in place, unread.
	 *
	 * @param array[] $profiles Each profile, keyed by name. See `get_profiles()`
	 *                          for the members of a profile.
	 */
	$profiles = apply_filters( 'very_basic_seo_social_profiles', $profiles );

	if ( ! is_array( $profiles ) ) {
		return array();
	}

	$defaults = array(
		'label'          => '',
		'site_tag'       => '',
		'author_tag'     => '',
		'handle_pattern' => '',
		'handle_format'  => '',
	);

	$prepared = array();

	foreach ( $profiles as $name => $profile ) {
		if ( ! is_string( $name ) || '' === $name || ! is_array( $profile ) ) {
			continue;
		}

		$prepared[ $name ] = array_map( 'strval', array_merge( $defaults, array_intersect_key( $profile, $defaults ) ) );
	}

	return $prepared;
}

/**
 * Get the name of each social profile.
 *
 * @return string[] Name of each profile, in the order they are offered.
 */
function get_profile_names() {
	return array_keys( get_profiles() );
}

/**
 * Get one social profile's data.
 *
 * @param string $name Name of the profile.
 * @return array|false The profile, false if there is no profile of that name.
 */
function get_profile_data( $name ) {
	$profiles = get_profiles();

	return $profiles[ $name ] ?? false;
}

/**
 * Get the labels of the social profiles.
 *
 * @return string[] Label of each profile, keyed by name.
 */
function get_profile_labels() {
	return wp_list_pluck( get_profiles(), 'label' );
}

/**
 * Get a handle from a profile URL.
 *
 * The URL is read with the profile's own pattern, matched against the path
 * alone, and written with its format: `{host}` is the host of the URL and
 * every other `{name}` a named group the pattern captured.
 *
 * A profile is the account and nothing else, so a URL of several parts, eg
 * one of a network's own pages, holds no handle.
 *
 * @param string $name Name of the profile.
 * @param string $url  URL of the account.
 * @return string The handle, eg `@example`, an empty string when the profile
 *                is not named as a handle or the URL holds no account.
 */
function get_handle( $name, $url ) {
	$profile = get_profile_data( $name );

	if ( ! $profile || '' === $profile['handle_pattern'] || '' === $profile['handle_format'] ) {
		return '';
	}

	$url = prepare_output_url( $url );

	if ( ! $url ) {
		return '';
	}

	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );

	if ( '' === $host || ! preg_match( $profile['handle_pattern'], $path, $matches ) ) {
		return '';
	}

	$replacements = array( '{host}' => $host );

	foreach ( $matches as $key => $value ) {
		if ( is_string( $key ) ) {
			$replacements[ '{' . $key . '}' ] = $value;
		}
	}

	return strtr( $profile['handle_format'], $replacements );
}
