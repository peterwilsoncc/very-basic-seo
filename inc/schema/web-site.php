<?php
/**
 * Very Basic SEO: the site.
 *
 * `WebSite` describes the site itself: its URL, its title, its tagline and
 * its language, published by whoever the site represents.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Schema\WebSite;

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Schema;
use PWCC\VeryBasicSEO\Titles;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the `@id` of the node describing the site.
 *
 * @return string The ID.
 */
function get_id() {
	return Schema\get_id_base() . '#website';
}

/**
 * Get the node describing the site.
 *
 * WordPress stores the title and the tagline with their HTML entities encoded,
 * which a consumer of the graph does not decode, so both are converted to
 * plain text.
 *
 * @return array The node.
 */
function get_node() {
	$node = array(
		'@type'       => 'WebSite',
		'@id'         => get_id(),
		'url'         => Schema\get_id_base(),
		'name'        => Titles\clean_title( get_bloginfo( 'name' ) ),
		'description' => MetaDescription\clean_description( get_bloginfo( 'description' ) ),
		'publisher'   => array( '@id' => Schema\get_publisher_id() ),
		'inLanguage'  => get_bloginfo( 'language' ),
	);

	return Schema\remove_empty_values( $node );
}
