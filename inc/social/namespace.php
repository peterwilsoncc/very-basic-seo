<?php
/**
 * Very Basic SEO: Open Graph and card tags.
 *
 * @package VeryBasicSEO
 *
 * Renders the tags the social networks read when a page is shared, from the
 * data the plugin already renders the page with:
 *
 * - `og:title` is the post's Open Graph title, falling back to the document
 *   title of the request, see `inc/titles.php`.
 * - `og:description` is the post's Open Graph description, falling back to
 *   the meta description of the request, see `inc/meta-description.php`.
 * - `og:image` is the post's share image, falling back to its featured image,
 *   then to the default share image setting, then to the site icon. It is
 *   rendered at the share size the plugin registers rather than at the size
 *   it was uploaded, see `register_image_size()`.
 * - `og:url` is the canonical URL of the request, `og:site_name` the site's
 *   name, `og:locale` the site's locale, and `og:type` is `article` for a
 *   post and `website` for everything else.
 *
 * The card tags are the same values under their own names. A network reading
 * them falls back to the Open Graph tags for anything they leave out, so only
 * `twitter:card` is always rendered: the title, description and image are
 * rendered when the post overrides them for a card, and when the Open Graph
 * tags are turned off, which leaves nothing for a card to fall back to.
 *
 * The social profiles are rendered too: the Facebook page as
 * `article:publisher`, the X account as `twitter:site` and, on a post, as
 * `twitter:creator`, the Mastodon account as `fediverse:creator`, and every
 * profile as a `rel="me"` link on the front page, which is where a service
 * checking a site owns an account looks for one. The rest of the profiles reach a page through those links alone until
 * there is structured data to carry them.
 *
 * `fediverse:creator` and `twitter:creator` name the author of a page rather
 * than the site, so they are read from the post author's own profiles, see
 * `inc/social-profiles.php`, and fall back to the site's where the author has
 * none: a single author site credits itself without every user filling their
 * profile in. Mastodon only shows the credit for the domains the account has
 * allowed, so a wrong account is not shown rather than shown wrongly.
 *
 * The site's own profiles are whoever it represents: the settings for a site
 * representing an organization, and the user's own profiles, falling back to
 * the settings one profile at a time, for a site representing a person. A
 * site that is a person says so with the person's accounts.
 *
 * The X tags follow the card tags, which are the tags X reads them beside.
 * The fediverse tag does not: Mastodon builds its card from the Open Graph
 * tags, which a site may render itself.
 *
 * Both sets of tags are off by default: a site already rendering them from
 * its theme or another plugin is left as it is. The profile links follow the
 * profiles themselves: a site that has filled none renders none.
 *
 * A post's own values are stored in post meta, written through the plugin's
 * REST API field, see `inc/rest.php`. The titles and descriptions are
 * templates, as the post's SEO title is: their placeholders are replaced with
 * the data of the request being rendered, and HTML is removed last.
 */

namespace PWCC\VeryBasicSEO\Social;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use PWCC\VeryBasicSEO\Canonical;
use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Placeholders;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\SocialProfiles;
use PWCC\VeryBasicSEO\Titles;
use WP_Post;
use WP_Post_Type;

use function PWCC\VeryBasicSEO\prepare_output_url;

/**
 * Name of the image size a page is shared at.
 *
 * @var string
 */
const IMAGE_SIZE = 'very_basic_seo_share';

/**
 * Width of the image size a page is shared at, in pixels.
 *
 * @var int
 */
const IMAGE_WIDTH = 1200;

/**
 * Height of the image size a page is shared at, in pixels.
 *
 * @var int
 */
const IMAGE_HEIGHT = 630;

/**
 * The settings a post stores for sharing, and how each is stored.
 *
 * The type says what the value is: a `template` holds placeholders and is
 * stored as a string, an `image` is an attachment ID, and the `card` is one
 * of the card types of the settings. Each default is the value a post that
 * has not been given one has, and is not stored: see
 * `prevent_storing_default()`.
 *
 * @var array<string, array<string, string>>
 */
const POST_SETTINGS = array(
	'og_title'            => array(
		'meta_key_name' => '_very_basic_seo_og_title',
		'type'          => 'template',
	),
	'og_description'      => array(
		'meta_key_name' => '_very_basic_seo_og_description',
		'type'          => 'template',
	),
	'og_image'            => array(
		'meta_key_name' => '_very_basic_seo_og_image',
		'type'          => 'image',
	),
	'twitter_card'        => array(
		'meta_key_name' => '_very_basic_seo_twitter_card',
		'type'          => 'card',
	),
	'twitter_title'       => array(
		'meta_key_name' => '_very_basic_seo_twitter_title',
		'type'          => 'template',
	),
	'twitter_description' => array(
		'meta_key_name' => '_very_basic_seo_twitter_description',
		'type'          => 'template',
	),
	'twitter_image'       => array(
		'meta_key_name' => '_very_basic_seo_twitter_image',
		'type'          => 'image',
	),
);

/**
 * Bootstrap the sharing functionality.
 */
function bootstrap() {
	// Render after the meta description, which Core renders the title before.
	add_action( 'wp_head', __NAMESPACE__ . '\\render_social_tags', 2 );

	add_action( 'wp_head', __NAMESPACE__ . '\\render_profile_links', 2 );

	add_action( 'after_setup_theme', __NAMESPACE__ . '\\register_image_size' );

	// Run late so post types registered on init are included.
	add_action( 'init', __NAMESPACE__ . '\\register_social_meta', 100 );

	add_filter( 'add_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
	add_filter( 'update_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
}

/**
 * Get how one of a post's sharing settings is stored.
 *
 * @param string $setting Setting name, a key of POST_SETTINGS.
 * @return array The setting's entry of POST_SETTINGS, an empty array if a
 *               post does not store the setting.
 */
function get_setting_storage( $setting ) {
	if ( ! is_string( $setting ) || ! isset( POST_SETTINGS[ $setting ] ) ) {
		return array();
	}

	return POST_SETTINGS[ $setting ];
}

/**
 * Get the meta key one of a post's sharing settings is stored under.
 *
 * @param string $setting Setting name, a key of POST_SETTINGS.
 * @return string The meta key, an empty string if a post does not store the setting.
 */
function get_setting_meta_key( $setting ) {
	$storage = get_setting_storage( $setting );

	return isset( $storage['meta_key_name'] ) ? $storage['meta_key_name'] : '';
}

/**
 * Get the sharing setting stored under a meta key.
 *
 * @param string $meta_key The meta key.
 * @return string The setting's name, an empty string if the key is not one of the settings.
 */
function get_meta_key_setting( $meta_key ) {
	foreach ( POST_SETTINGS as $setting => $storage ) {
		if ( $storage['meta_key_name'] === $meta_key ) {
			return $setting;
		}
	}

	return '';
}

/**
 * Get the value a post has for a sharing setting it has not been given.
 *
 * @param string $setting Setting name, a key of POST_SETTINGS.
 * @return string|int An empty string, or 0 for an image.
 */
function get_setting_default( $setting ) {
	$storage = get_setting_storage( $setting );

	return isset( $storage['type'] ) && 'image' === $storage['type'] ? 0 : '';
}

/**
 * Register the sharing post meta for the supported post types.
 *
 * The meta is not available to the REST API: the titles and descriptions are
 * templates, which are the plugin's working rather than the post's values,
 * and are only sent to users who can edit the post. The block editor reads
 * and writes them through the plugin's own field instead, see `inc/rest.php`.
 */
function register_social_meta() {
	foreach ( Robots\get_supported_post_types() as $post_type ) {
		foreach ( POST_SETTINGS as $setting => $storage ) {
			register_post_meta(
				$post_type,
				$storage['meta_key_name'],
				array(
					'type'              => 'image' === $storage['type'] ? 'integer' : 'string',
					'description'       => get_setting_description( $setting ),
					'single'            => true,
					'default'           => get_setting_default( $setting ),
					'sanitize_callback' => __NAMESPACE__ . '\\sanitize_social_meta',
					'auth_callback'     => __NAMESPACE__ . '\\can_edit_social_meta',
					'show_in_rest'      => false,
				)
			);
		}
	}
}

/**
 * Get the description of one of a post's sharing settings.
 *
 * @param string $setting Setting name, a key of POST_SETTINGS.
 * @return string The description.
 */
function get_setting_description( $setting ) {
	$descriptions = array(
		'og_title'            => __( 'The post\'s title when it is shared, which may contain placeholders. An empty string for its SEO title.', 'very-basic-seo' ),
		'og_description'      => __( 'The post\'s description when it is shared, which may contain placeholders. An empty string for its meta description.', 'very-basic-seo' ),
		'og_image'            => __( 'Attachment ID of the post\'s image when it is shared. 0 for its featured image.', 'very-basic-seo' ),
		'twitter_card'        => __( 'The card the post is shared as. An empty string for the card type of the settings.', 'very-basic-seo' ),
		'twitter_title'       => __( 'The post\'s title on a card, which may contain placeholders. An empty string for its shared title.', 'very-basic-seo' ),
		'twitter_description' => __( 'The post\'s description on a card, which may contain placeholders. An empty string for its shared description.', 'very-basic-seo' ),
		'twitter_image'       => __( 'Attachment ID of the post\'s image on a card. 0 for its shared image.', 'very-basic-seo' ),
	);

	return isset( $descriptions[ $setting ] ) ? $descriptions[ $setting ] : '';
}

/**
 * Sanitize one of a post's sharing settings.
 *
 * The meta key says which setting is being stored, so one callback serves
 * them all: Core passes it to the sanitization filter it registers for each
 * meta key.
 *
 * @param mixed  $value    Meta value.
 * @param string $meta_key The meta key.
 * @return string|int The sanitized value.
 */
function sanitize_social_meta( $value, $meta_key = '' ) {
	$storage = get_setting_storage( get_meta_key_setting( $meta_key ) );
	$type    = isset( $storage['type'] ) ? $storage['type'] : '';

	if ( 'image' === $type ) {
		return max( 0, (int) $value );
	}

	if ( 'card' === $type ) {
		return isset( Settings\get_twitter_card_types()[ $value ] ) ? (string) $value : '';
	}

	return Settings\sanitize_description_template( $value );
}

/**
 * Whether the user can edit a post's sharing meta.
 *
 * @param bool   $allowed  Whether the user can edit the meta.
 * @param string $meta_key The meta key.
 * @param int    $post_id  The post ID.
 * @param int    $user_id  The user ID.
 * @return bool Whether the user can edit the meta.
 */
function can_edit_social_meta( $allowed, $meta_key, $post_id, $user_id ) {
	return user_can( $user_id, 'edit_post', $post_id );
}

/**
 * Prevent a post's sharing setting being stored when it is the default.
 *
 * A setting the post has not been given is what it has without one, so the
 * meta is deleted instead of being stored.
 *
 * The filter is given every post meta, so the key is checked against the
 * sharing settings before anything else.
 *
 * @param null|bool $check      Whether to short-circuit storing the meta.
 * @param int       $post_id    The post ID.
 * @param string    $meta_key   The meta key.
 * @param mixed     $meta_value The meta value.
 * @return null|bool Null to store the meta, true if the meta was deleted instead.
 */
function prevent_storing_default( $check, $post_id, $meta_key, $meta_value ) {
	if ( null !== $check ) {
		return $check;
	}

	$setting = get_meta_key_setting( $meta_key );

	if ( '' === $setting ) {
		return $check;
	}

	if ( sanitize_social_meta( $meta_value, $meta_key ) !== get_setting_default( $setting ) ) {
		return $check;
	}

	delete_post_meta( $post_id, $meta_key );
	return true;
}

/**
 * Get one of a post's sharing settings as it is stored.
 *
 * @param WP_Post|int $post    The post.
 * @param string      $setting Setting name, a key of POST_SETTINGS.
 * @return string|int The stored value, the setting's default if the post has none.
 */
function get_post_setting( $post, $setting ) {
	$post     = get_post( $post );
	$meta_key = get_setting_meta_key( $setting );
	$default  = get_setting_default( $setting );

	if ( ! $post instanceof WP_Post || '' === $meta_key ) {
		return $default;
	}

	$value = get_post_meta( $post->ID, $meta_key, true );

	if ( '' === $value || null === $value || false === $value ) {
		return $default;
	}

	return sanitize_social_meta( $value, $meta_key );
}

/**
 * Get every sharing setting of a post as it is stored.
 *
 * @param WP_Post|int $post The post.
 * @return array The settings, keyed by setting name.
 */
function get_post_settings( $post ) {
	$settings = array();

	foreach ( array_keys( POST_SETTINGS ) as $setting ) {
		$settings[ $setting ] = get_post_setting( $post, $setting );
	}

	return $settings;
}

/**
 * Get a post's title or description for sharing, with its placeholders replaced.
 *
 * @param WP_Post|int $post    The post.
 * @param string      $setting Setting name of a template, eg og_title.
 * @return string The value, an empty string if the post has no template or
 *                the template is replaced by nothing.
 */
function get_post_template_value( $post, $setting ) {
	$post     = get_post( $post );
	$template = get_post_setting( $post, $setting );

	if ( ! $post instanceof WP_Post || ! is_string( $template ) || '' === $template ) {
		return '';
	}

	return clean_value( Placeholders\replace( $template, 'post', $post ) );
}

/**
 * Get the post the current request is rendering, if it is rendering one.
 *
 * The posts page is a post like any other, as it is for the document title.
 *
 * @return WP_Post|null The post, null if the request does not render one.
 */
function get_queried_post() {
	$object = get_queried_object();

	if ( ! $object instanceof WP_Post ) {
		return null;
	}

	return is_singular() || is_home() ? $object : null;
}

/**
 * Convert a title or description to plain text.
 *
 * @param mixed $value The value.
 * @return string The cleaned value.
 */
function clean_value( $value ) {
	return Titles\clean_title( $value );
}

/**
 * Render the sharing tags of the current request.
 */
function render_social_tags() {
	render_tags( get_open_graph_tags(), 'property' );
	render_tags( get_card_tags(), 'name' );
	render_tags( get_author_tags(), 'name' );
}

/**
 * Render a set of meta tags.
 *
 * @param array  $tags      The tags, keyed by the name of each.
 * @param string $attribute The attribute the name is rendered in: property or name.
 */
function render_tags( $tags, $attribute ) {
	foreach ( $tags as $name => $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			continue;
		}

		printf(
			'<meta %1$s="%2$s" content="%3$s" />' . "\n",
			'property' === $attribute ? 'property' : 'name',
			esc_attr( $name ),
			esc_attr( $content )
		);
	}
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
 * Get the site's X account, as a card names it.
 *
 * @return string The handle, eg `@example`, an empty string if the settings
 *                have no X profile or its URL holds no handle.
 */
function get_card_site() {
	return get_site_handle( 'x' );
}

/**
 * Get the Mastodon account crediting the author of the current request.
 *
 * @return string The handle, eg `@example@mastodon.example`, an empty string
 *                if neither the author nor the settings name an account.
 */
function get_fediverse_creator() {
	return get_author_handle( get_queried_post(), 'mastodon' );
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

	if ( is_shared_request() && get_queried_post() instanceof WP_Post ) {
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

/**
 * Get the Open Graph tags of the current request.
 *
 * @return array The tags, keyed by property. Empty when the tags are turned
 *               off, or the request is not one the plugin shares.
 */
function get_open_graph_tags() {
	$tags = array();

	if ( Settings\get_setting( 'opengraph' ) && is_shared_request() ) {
		$post = get_queried_post();
		$url  = get_shared_url();

		$tags = array(
			'og:locale'      => get_shared_locale(),
			'og:type'        => $post instanceof WP_Post && ! is_front_page() ? 'article' : 'website',
			'og:title'       => get_shared_title(),
			'og:description' => get_shared_description(),
			'og:url'         => $url ? $url : '',
			'og:site_name'   => clean_value( get_bloginfo( 'name' ) ),
		);

		$tags = array_merge( $tags, get_image_tags( get_shared_image_id(), 'og:image' ) );

		if ( 'article' === $tags['og:type'] && $post instanceof WP_Post ) {
			$profiles = get_profile_urls();

			$tags['article:published_time'] = get_post_time( DATE_W3C, true, $post );
			$tags['article:modified_time']  = get_post_modified_time( DATE_W3C, true, $post );
			$tags['article:publisher']      = isset( $profiles['facebook'] ) ? $profiles['facebook'] : '';
		}
	}

	/**
	 * Filters the Open Graph tags of the current request.
	 *
	 * Runs on every front end request, including those the plugin renders no
	 * tags for, so tags can be added as well as modified or removed. The
	 * array is keyed by the property of each tag, eg `og:title`, and a tag
	 * whose content is empty is not rendered.
	 *
	 * @param array $tags The tags, keyed by property.
	 */
	$tags = apply_filters( 'very_basic_seo_open_graph_tags', $tags );

	return is_array( $tags ) ? $tags : array();
}

/**
 * Get the card tags of the current request.
 *
 * A network reading a card falls back to the Open Graph tags for anything the
 * card leaves out, so the title, description and image are only rendered when
 * the post overrides them, or when there are no Open Graph tags to fall back
 * to.
 *
 * @return array The tags, keyed by name. Empty when the tags are turned off,
 *               or the request is not one the plugin shares.
 */
function get_card_tags() {
	$tags = array();

	if ( Settings\get_setting( 'twitter_cards' ) && is_shared_request() ) {
		$post = get_queried_post();

		$tags = array(
			'twitter:card'    => get_card_type(),
			'twitter:site'    => get_card_site(),
			'twitter:creator' => get_author_handle( $post, 'x' ),
		);

		$title       = $post instanceof WP_Post ? get_post_template_value( $post, 'twitter_title' ) : '';
		$description = $post instanceof WP_Post ? get_post_template_value( $post, 'twitter_description' ) : '';
		$image_id    = $post instanceof WP_Post ? (int) get_post_setting( $post, 'twitter_image' ) : 0;

		if ( ! Settings\get_setting( 'opengraph' ) ) {
			// Nothing to fall back to: the card carries the page itself.
			$title       = '' !== $title ? $title : get_shared_title();
			$description = '' !== $description ? $description : get_shared_description();
			$image_id    = $image_id ? $image_id : get_shared_image_id();
		}

		$tags['twitter:title']       = $title;
		$tags['twitter:description'] = $description;

		$tags = array_merge( $tags, get_image_tags( $image_id, 'twitter:image' ) );
	}

	/**
	 * Filters the card tags of the current request.
	 *
	 * Runs on every front end request, including those the plugin renders no
	 * tags for, so tags can be added as well as modified or removed. The
	 * array is keyed by the name of each tag, eg `twitter:title`, and a tag
	 * whose content is empty is not rendered.
	 *
	 * @param array $tags The tags, keyed by name.
	 */
	$tags = apply_filters( 'very_basic_seo_card_tags', $tags );

	return is_array( $tags ) ? $tags : array();
}

/**
 * Whether the current request is one the plugin renders sharing tags for.
 *
 * Feeds and embeds render their own markup, and a page that is not indexed is
 * not one to share.
 *
 * @return bool Whether the request is shared.
 */
function is_shared_request() {
	if ( is_feed() || is_embed() || is_404() || is_search() ) {
		return false;
	}

	$post = get_queried_post();

	return ! ( $post instanceof WP_Post && '' !== $post->post_password );
}

/**
 * Get the locale of the current request, as Open Graph writes it.
 *
 * @return string The locale, eg `en_US`.
 */
function get_shared_locale() {
	return str_replace( '-', '_', get_locale() );
}

/**
 * Get the canonical URL of the current request.
 *
 * @return string The URL, an empty string if the request has none.
 */
function get_shared_url() {
	$url = is_singular() ? wp_get_canonical_url() : Canonical\get_archive_canonical_url();

	return is_string( $url ) ? $url : '';
}

/**
 * Get the title the current request is shared with.
 *
 * @return string The title, an empty string if there is none.
 */
function get_shared_title() {
	$post = get_queried_post();

	if ( $post instanceof WP_Post ) {
		$title = get_post_template_value( $post, 'og_title' );

		if ( '' !== $title ) {
			return $title;
		}
	}

	return clean_value( wp_get_document_title() );
}

/**
 * Get the description the current request is shared with.
 *
 * @return string The description, an empty string if there is none.
 */
function get_shared_description() {
	$post = get_queried_post();

	if ( $post instanceof WP_Post ) {
		$description = get_post_template_value( $post, 'og_description' );

		if ( '' !== $description ) {
			return $description;
		}
	}

	return MetaDescription\get_meta_description();
}

/**
 * Get the image the current request is shared with.
 *
 * @return int Attachment ID of the image, 0 if there is none.
 */
function get_shared_image_id() {
	if ( is_post_type_archive() ) {
		$post_type = get_queried_object();

		if ( $post_type instanceof WP_Post_Type ) {
			return get_post_type_archive_image_id( $post_type->name );
		}
	}

	return get_post_image_id( get_queried_post() );
}

/**
 * Get the image a post type's archive is shared with.
 *
 * The archive's own image, then the default image of the post type, then the
 * default share image of the settings, then the site icon. The posts listed
 * on the archive are not looked at: the archive is a page of its own.
 *
 * @param string $post_type Post type name.
 * @return int Attachment ID of the image, 0 if there is none.
 */
function get_post_type_archive_image_id( $post_type ) {
	$archive_id = Settings\get_post_type_archive_share_image( $post_type );

	if ( $archive_id ) {
		return $archive_id;
	}

	$post_type_id = Settings\get_post_type_share_image( $post_type );

	if ( $post_type_id ) {
		return $post_type_id;
	}

	return get_default_image_id();
}

/**
 * Get the image shared when nothing more specific has one.
 *
 * The default share image of the settings, then the site icon.
 *
 * @return int Attachment ID of the image, 0 if there is none.
 */
function get_default_image_id() {
	$default = (int) Settings\get_setting( 'default_share_image' );

	return $default ? $default : (int) get_option( 'site_icon' );
}

/**
 * Get the image a post is shared with.
 *
 * The post's own image, then its featured image, then the default image of
 * its post type, then the default share image of the settings, then the site
 * icon.
 *
 * @param WP_Post|int|null $post The post, null for a request without one.
 * @return int Attachment ID of the image, 0 if there is none.
 */
function get_post_image_id( $post ) {
	$post = $post ? get_post( $post ) : null;

	if ( $post instanceof WP_Post ) {
		$image_id = (int) get_post_setting( $post, 'og_image' );

		if ( $image_id ) {
			return $image_id;
		}

		$thumbnail_id = (int) get_post_thumbnail_id( $post );

		if ( $thumbnail_id ) {
			return $thumbnail_id;
		}

		$post_type_id = Settings\get_post_type_share_image( $post->post_type );

		if ( $post_type_id ) {
			return $post_type_id;
		}
	}

	return get_default_image_id();
}

/**
 * Get the card the current request is shared as.
 *
 * @return string The card type, eg summary.
 */
function get_card_type() {
	$post = get_queried_post();
	$card = $post instanceof WP_Post ? (string) get_post_setting( $post, 'twitter_card' ) : '';

	return '' !== $card ? $card : (string) Settings\get_setting( 'twitter_card_type' );
}

/**
 * Register the image size a page is shared at.
 *
 * A share image is rendered at its own size rather than at the size it was
 * uploaded: an original is often several thousand pixels wide, which is a
 * slow download for a network that only lays it out at 1200 by 630, and the
 * services cap the file they will fetch.
 *
 * The size is cropped, so every share image has the 1.91:1 shape the
 * networks lay out. WordPress only makes the size for images uploaded after
 * it is registered, and only for images large enough to crop to it: anything
 * without it is shared at the size it was uploaded, as it was before.
 */
function register_image_size() {
	add_image_size( IMAGE_SIZE, IMAGE_WIDTH, IMAGE_HEIGHT, true );
}

/**
 * Get the image size a page is shared at.
 *
 * @return string Name of the image size.
 */
function get_image_size() {
	/**
	 * Filters the image size a page is shared at.
	 *
	 * The size the plugin registers is cropped to the shape the networks lay
	 * a share image out in. An image that has not been made at the size, eg
	 * one uploaded before the plugin was installed, is shared at the size it
	 * was uploaded.
	 *
	 * @param string $size Name of the image size.
	 */
	$size = apply_filters( 'very_basic_seo_share_image_size', IMAGE_SIZE );

	return is_string( $size ) && '' !== $size ? $size : IMAGE_SIZE;
}

/**
 * Get an image as it is shared.
 *
 * The share size when the image has been made at it, and the size the image
 * was uploaded when it has not. The size is checked rather than asked for:
 * `wp_get_attachment_image_src()` answers for a size that was never made with
 * the URL of the original and the dimensions of the size, which would render
 * an `og:image:width` the image does not have.
 *
 * @param int $image_id Attachment ID of the image.
 * @return array|false The URL, width and height of the image, false if there
 *                     is no image.
 */
function get_shared_image_src( $image_id ) {
	$image_id = (int) $image_id;

	if ( ! $image_id ) {
		return false;
	}

	$size = get_image_size();

	if ( ! image_get_intermediate_size( $image_id, $size ) ) {
		$size = 'full';
	}

	return wp_get_attachment_image_src( $image_id, $size );
}

/**
 * Get the tags describing an image.
 *
 * The dimensions and the alternative text are rendered alongside the Open
 * Graph image, so a network can lay the image out before it has loaded it.
 * A card takes the image and its alternative text alone.
 *
 * @param int    $image_id Attachment ID of the image.
 * @param string $name     Name of the image tag: `og:image` or `twitter:image`.
 * @return array The tags, keyed by name, empty if there is no image.
 */
function get_image_tags( $image_id, $name ) {
	$image_id = (int) $image_id;
	$image    = get_shared_image_src( $image_id );

	if ( ! $image ) {
		return array();
	}

	list( $url, $width, $height ) = $image;

	$alt  = clean_value( get_post_meta( $image_id, '_wp_attachment_image_alt', true ) );
	$tags = array( $name => $url );

	if ( 'og:image' === $name ) {
		$mime = get_post_mime_type( $image_id );

		$tags[ $name . ':width' ]  = $width ? (string) $width : '';
		$tags[ $name . ':height' ] = $height ? (string) $height : '';
		$tags[ $name . ':type' ]   = is_string( $mime ) ? $mime : '';
	}

	$tags[ $name . ':alt' ] = $alt;

	return $tags;
}

/**
 * Get the title a post is shared with, as the REST API sends it.
 *
 * The post's own template, then the document title it is rendered with. The
 * request being rendered is not this post, so the filters of the tags are not
 * applied.
 *
 * @param WP_Post|int $post The post.
 * @return string The title, an empty string if there is none.
 */
function get_rendered_og_title( $post ) {
	$title = get_post_template_value( $post, 'og_title' );

	return '' !== $title ? $title : Titles\get_rendered_title( $post );
}

/**
 * Get the description a post is shared with, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string The description, an empty string if there is none.
 */
function get_rendered_og_description( $post ) {
	$description = get_post_template_value( $post, 'og_description' );

	return '' !== $description ? $description : MetaDescription\get_rendered_description( $post );
}

/**
 * Get the title a post's card is given, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string The title, an empty string if there is none.
 */
function get_rendered_card_title( $post ) {
	$title = get_post_template_value( $post, 'twitter_title' );

	return '' !== $title ? $title : get_rendered_og_title( $post );
}

/**
 * Get the description a post's card is given, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string The description, an empty string if there is none.
 */
function get_rendered_card_description( $post ) {
	$description = get_post_template_value( $post, 'twitter_description' );

	return '' !== $description ? $description : get_rendered_og_description( $post );
}

/**
 * Get the image a post is shared with, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string URL of the image, an empty string if there is none.
 */
function get_rendered_og_image( $post ) {
	return get_image_url( get_post_image_id( $post ) );
}

/**
 * Get the image a post's card is given, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string URL of the image, an empty string if there is none.
 */
function get_rendered_card_image( $post ) {
	$image_id = (int) get_post_setting( $post, 'twitter_image' );

	return $image_id ? get_image_url( $image_id ) : get_rendered_og_image( $post );
}

/**
 * Get the card a post is shared as, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string The card type, eg summary.
 */
function get_rendered_card_type( $post ) {
	$card = (string) get_post_setting( $post, 'twitter_card' );

	return '' !== $card ? $card : (string) Settings\get_setting( 'twitter_card_type' );
}

/**
 * Get the URL of an image.
 *
 * @param int $image_id Attachment ID of the image.
 * @return string The URL, an empty string if there is no image.
 */
function get_image_url( $image_id ) {
	$image = get_shared_image_src( $image_id );

	return $image ? $image[0] : '';
}
