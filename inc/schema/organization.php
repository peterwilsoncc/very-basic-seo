<?php
/**
 * Very Basic SEO: the organisation the site represents.
 *
 * `Organization` describes the organisation a site set to represent one
 * belongs to: the name and the logo of the settings, and the social profiles
 * as `sameAs`, which is the property saying an entity is the same one as the
 * accounts listed.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Schema\Organization;

use PWCC\VeryBasicSEO\Schema;
use PWCC\VeryBasicSEO\Schema\ImageObject;
use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\Titles;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the `@id` of the node describing the organisation.
 *
 * @return string The ID.
 */
function get_id() {
	return Schema\get_id_base() . '#organization';
}

/**
 * Get the name of the organisation the site represents.
 *
 * @return string The name, the site's title when the setting is empty.
 */
function get_name() {
	$name = Settings\get_setting( 'organization_name' );

	return is_string( $name ) && '' !== trim( $name ) ? $name : Titles\clean_title( get_bloginfo( 'name' ) );
}

/**
 * Get the node describing the organisation's logo.
 *
 * @return array|false The node, false when the settings have no logo.
 */
function get_logo() {
	return ImageObject\get_node( (int) Settings\get_setting( 'organization_logo' ), Schema\get_id_base() . '#logo' );
}

/**
 * Get the node describing the organisation.
 *
 * @return array The node.
 */
function get_node() {
	$node = array(
		'@type' => 'Organization',
		'@id'   => get_id(),
		'name'  => get_name(),
		'url'   => Schema\get_id_base(),
	);

	$logo = get_logo();

	if ( $logo ) {
		// A logo is the property Google reads for an organisation's mark.
		$node['logo'] = $logo;
	}

	$node['sameAs'] = array_values( Social\Accounts\get_profile_urls() );

	return Schema\remove_empty_values( $node );
}
