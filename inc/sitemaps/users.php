<?php
/**
 * Very Basic SEO: the users sitemap.
 *
 * The users sitemap lists the authors of the site and nothing else, so where
 * the settings hide it there is nothing left to filter. It goes two ways:
 *
 * - Hidden author archives take the provider away as it is registered, see
 *   `remove_users_provider()`. The setting answers on its own, so the site
 *   itself is never looked at.
 * - A site written by a single author is told it has no pages of users, see
 *   `remove_single_author_sitemap()`. Counting the pages means counting the
 *   authors, which is a query, so it is left to the one moment a sitemap is
 *   being rendered rather than asked of every request of the site.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Sitemaps\Users;

use PWCC\VeryBasicSEO\Settings;
use WP_User_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the users sitemap.
 */
function bootstrap() {
	add_filter( 'wp_sitemaps_add_provider', __NAMESPACE__ . '\\remove_users_provider', 10, 2 );
	add_filter( 'wp_sitemaps_users_pre_max_num_pages', __NAMESPACE__ . '\\remove_single_author_sitemap' );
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

/**
 * Give a site written by a single author no pages of users.
 *
 * The one author's archive repeats the home page of a site that has nobody
 * else to tell apart, so the sitemap is not worth offering.
 *
 * Answered as a count of pages rather than by taking the provider away: a
 * provider is registered on `init`, where every request of the site would pay
 * for a question only a sitemap asks, while the pages are counted when a
 * sitemap is being rendered and at no other time. Core asks for no pages the
 * same way, so the answer is the one it gives a provider with nothing to
 * list: the users sitemap is left out of the sitemap index, and its own URL
 * is a 404, as the page asked for is past the last one.
 *
 * @param int|null $max_num_pages Number of pages, null to let Core count them.
 * @return int|null Zero on a site with a single author, otherwise unchanged.
 */
function remove_single_author_sitemap( $max_num_pages ) {
	if ( null !== $max_num_pages ) {
		return $max_num_pages;
	}

	if ( ! Settings\get_setting( 'remove_single_author_users_sitemap' ) ) {
		return $max_num_pages;
	}

	return is_single_author_site() ? 0 : $max_num_pages;
}

/**
 * Determine whether the site's published posts were written by one author.
 *
 * A site with nothing published at all counts as a single author site: the
 * sitemap would be empty, and an empty sitemap is worth even less than one
 * repeating the home page.
 *
 * @return bool Whether the site has fewer than two authors.
 */
function is_single_author_site() {
	return count( get_authors() ) < 2;
}

/**
 * Get the users the sitemap lists.
 *
 * Asked of the users table exactly as Core's users sitemap asks it, with the
 * same arguments passed to the same class, so that:
 *
 * - The answer is about the users the sitemap would list rather than about
 *   the authors recorded against posts, which are not the same thing: a post
 *   whose author has since been deleted leaves an ID in the posts table with
 *   no user to go with it. `has_published_posts` is the argument Core's
 *   sitemap uses, and the one the REST API's users endpoint uses to decide
 *   who to show an unauthenticated reader.
 * - A site that has filtered its users sitemap has filtered this too, as the
 *   arguments are read through Core's own filter.
 * - The query is the query Core runs to list the same users, down to the
 *   limit, so the two share a `user-queries` cache entry: whichever runs
 *   first pays for it, and a sitemap request makes one trip to the database
 *   rather than two.
 *
 * @return \WP_User[] The users with something published, up to the number a
 *                    sitemap page holds.
 */
function get_authors() {
	$public_post_types = get_post_types( array( 'public' => true ) );

	// Core's users sitemap has no author pages for attachments or pages.
	unset( $public_post_types['attachment'], $public_post_types['page'] );

	/** This filter is documented in wp-includes/sitemaps/providers/class-wp-sitemaps-users.php */
	$args = apply_filters(
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's own filter, read so the count follows the sitemap.
		'wp_sitemaps_users_query_args',
		array(
			'has_published_posts' => array_keys( $public_post_types ),
			'number'              => wp_sitemaps_get_max_urls( 'user' ),
		)
	);

	$authors = new WP_User_Query( $args );

	return $authors->get_results();
}
