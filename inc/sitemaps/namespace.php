<?php
/**
 * Very Basic SEO: Sitemaps.
 *
 * Removes content hidden from search engines by the robots settings from
 * WordPress Core's sitemaps. Each provider Core registers is handled by its
 * own file of this namespace:
 *
 * - Posts hidden from search engines are excluded from the post type
 *   sitemaps, either by their own setting or their post type's default. See
 *   `inc/sitemaps/posts.php`.
 * - Terms hidden from search engines are excluded from the taxonomy
 *   sitemaps, either by their own setting or their taxonomy's default, and
 *   the post format sitemap is removed if post format archives are hidden.
 *   See `inc/sitemaps/taxonomies.php`.
 * - The users sitemap is removed if author archives are hidden, see
 *   `remove_users_provider()` below.
 *
 * Core does not include date archives in its sitemaps, so the date archive
 * setting needs no handling.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Sitemaps;

use PWCC\VeryBasicSEO\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the sitemaps functionality.
 */
function bootstrap() {
	add_filter( 'wp_sitemaps_add_provider', __NAMESPACE__ . '\\remove_users_provider', 10, 2 );

	Posts\bootstrap();
	Taxonomies\bootstrap();
}

/**
 * Remove the users sitemap if author archives are hidden from search engines.
 *
 * @param \WP_Sitemaps_Provider|false $provider Sitemap provider, false if already removed.
 * @param string                      $name     Provider name.
 * @return \WP_Sitemaps_Provider|false The provider, false to remove it.
 */
function remove_users_provider( $provider, $name ) {
	if ( 'users' === $name && Settings\get_setting( 'noindex_author_archives' ) ) {
		return false;
	}

	return $provider;
}
