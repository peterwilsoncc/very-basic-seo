<?php
/**
 * Very Basic SEO: Social profiles, as the sharing tags name them.
 *
 * The site's own profiles are whoever it represents: the settings for a site
 * representing an organization, and the user's own profiles, falling back to
 * the settings one profile at a time, for a site representing a person.
 *
 * `fediverse:creator` and `twitter:creator` name the author of a page rather
 * than the site, so they are read from the post author's own profiles and
 * fall back to the site's where the author has none: a single author site
 * credits itself without every user filling their profile in. Mastodon only
 * shows the credit for the domains the account has allowed, so a wrong
 * account is not shown rather than shown wrongly.
 *
 * Every profile is also rendered as a `rel="me"` link on the front page,
 * which is where a service checking a site owns an account looks for one.
 *
 * The profiles themselves - their names, patterns and user meta - are not
 * here: they are the `SocialProfiles` namespace, `inc/social-profiles.php`.
 * This file is how the sharing tags name them.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Social\Profiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\SocialProfiles;
use WP_Post;

use function PWCC\VeryBasicSEO\prepare_output_url;

/**
 * Bootstrap the social profile functionality.
 */
function bootstrap() {
	add_action( 'wp_head', __NAMESPACE__ . '\\render_profile_links', 2 );
}

/**
 * Get the social profiles of whoever the site represents.
 *
 * A site representing an organization is its settings. A site representing
 * one of its users is that user: their own profiles are preferred, one by
 * one, and the settings answer for any they have not filled in. So a person
 * who fills in nothing is described by the settings alone, exactly as before
 * the site was set to represent them.
 *
 * A profile neither has a URL for, or whose URL is emptied by escaping, is
 * left out: the profiles are rendered as links and tags, and there is nothing
 * to render without a URL.
 *
 * @return string[] URL of each profile, keyed by profile name, in the order
 *                  the profiles are offered.
 */
function get_profile_urls() {
	$profiles = Settings\get_setting( 'social_profiles' );
	$urls     = array();

	if ( ! is_array( $profiles ) ) {
		$profiles = array();
	}

	$represented = Settings\get_represented_user();
	$preferred   = $represented ? SocialProfiles\get_user_urls( $represented->ID ) : array();

	foreach ( SocialProfiles\get_profile_names() as $profile ) {
		// The represented user's own URL is ready to render; the setting is not.
		$url = $preferred[ $profile ] ?? false;

		if ( ! $url && isset( $profiles[ $profile ] ) ) {
			$url = prepare_output_url( $profiles[ $profile ] );
		}

		if ( $url ) {
			$urls[ $profile ] = $url;
		}
	}

	return $urls;
}

/**
 * Get the site's account on a network, as a tag names it.
 *
 * A profile is held as the URL of the account, which is what the other
 * profiles are; some tags name it as a handle instead. The profile's own
 * pattern reads the handle, see `SocialProfiles\get_handle()`.
 *
 * The account is the one of whoever the site represents, see
 * `get_profile_urls()`.
 *
 * @param string $profile Name of the profile.
 * @return string The handle, eg `@example`, an empty string if the site has
 *                no profile of that name or its URL holds no handle.
 */
function get_site_handle( $profile ) {
	return SocialProfiles\get_handle( $profile, get_profile_urls()[ $profile ] ?? '' );
}

/**
 * Get the account crediting the author of a post, as a tag names it.
 *
 * The author's own profile is named where they have one, and the site's
 * stands in where they do not: a single author site credits itself without
 * every user filling their profile in, and a site of many authors credits
 * each of them.
 *
 * @param WP_Post|null $post    The post, null for a request that renders none.
 * @param string       $profile Name of the profile.
 * @return string The handle, eg `@example`, an empty string if neither the
 *                author nor the settings name an account.
 */
function get_author_handle( $post, $profile ) {
	if ( ! $post instanceof WP_Post ) {
		return '';
	}

	$handle = SocialProfiles\get_handle( $profile, SocialProfiles\get_user_url( (int) $post->post_author, $profile ) );

	return '' !== $handle ? $handle : get_site_handle( $profile );
}

/**
 * Get the Mastodon account crediting the author of the current request.
 *
 * @return string The handle, eg `@example@mastodon.example`, an empty string
 *                if neither the author nor the settings name an account.
 */
function get_fediverse_creator() {
	return get_author_handle( Social\get_queried_post(), 'mastodon' );
}

/**
 * Get the tags naming the author of the current request.
 *
 * The tags say who wrote a page rather than how it is shared, so they follow
 * the social profiles rather than the switches of the sharing tags: a site
 * rendering the Open Graph tags from its theme is credited all the same.
 *
 * The author's own profiles are named where they have them, and the site's
 * where they do not, which on a site representing a person is that person's.
 *
 * @return array The tags, keyed by name. Empty when the request is not one
 *               the plugin shares, or does not render a post.
 */
function get_author_tags() {
	$tags = array();

	if ( Social\is_shared_request() && Social\get_queried_post() instanceof WP_Post ) {
		$tags['fediverse:creator'] = get_fediverse_creator();
	}

	/**
	 * Filters the tags naming the author of the current request.
	 *
	 * Runs on every front end request, including those the plugin names no
	 * author for. The array is keyed by the name of each tag, eg
	 * `fediverse:creator`, and a tag whose content is empty is not rendered.
	 *
	 * @param array $tags The tags, keyed by name.
	 */
	$tags = apply_filters( 'very_basic_seo_author_tags', $tags );

	return is_array( $tags ) ? $tags : array();
}

/**
 * Render the site's social profiles as `rel="me"` links.
 *
 * The links say the site and the profiles are the same person or
 * organization. A service checking that looks at the site's front page, so
 * they are rendered there alone rather than on every page of the site. The
 * second page of the front page is not it: `is_front_page()` is true of every
 * page of a site showing its posts there.
 */
function render_profile_links() {
	if ( ! is_front_page() || is_paged() || is_feed() || is_embed() ) {
		return;
	}

	foreach ( get_profile_urls() as $url ) {
		echo '<link rel="me" href="' . esc_url( $url ) . '" />' . "\n";
	}
}
