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
 * `inc/social/user-accounts.php`, and fall back to the site's where the author has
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
 *
 * This file holds what the sharing tags are built from: the settings a post
 * stores and how they are stored, and the values of the request itself - its
 * locale, URL, title and description - which both sets of tags draw on. The
 * tags themselves are split by what they describe:
 *
 * - `inc/social/open-graph.php` builds the `og:` tags.
 * - `inc/social/cards.php` builds the `twitter:` tags.
 * - `inc/social/images.php` resolves the share image and describes it.
 * - `inc/social/accounts.php` chooses the account a tag names.
 * - `inc/social/networks.php` describes the networks an account is held on.
 * - `inc/social/user-accounts.php` stores each user's own accounts.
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
use PWCC\VeryBasicSEO\Social\Accounts;
use PWCC\VeryBasicSEO\Social\Cards;
use PWCC\VeryBasicSEO\Social\Images;
use PWCC\VeryBasicSEO\Social\OpenGraph;
use PWCC\VeryBasicSEO\Social\UserAccounts;
use PWCC\VeryBasicSEO\Titles;
use WP_Post;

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

	// Run late so post types registered on init are included.
	add_action( 'init', __NAMESPACE__ . '\\register_social_meta', 100 );

	add_filter( 'add_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
	add_filter( 'update_post_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );

	UserAccounts\bootstrap();
	Images\bootstrap();
	Accounts\bootstrap();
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
 * Get one of the front page's own sharing values.
 *
 * The front page is given its own title and description for sharing, as it
 * is given its own SEO title and meta description: it is the front page
 * whichever page displays it, so a static page's own values are not what is
 * shared. Every page of it is the front page, the second and later pages
 * included.
 *
 * @param string $setting Name of the setting, eg `home_og_title`.
 * @return string The value, an empty string when the front page is not being
 *                rendered or the setting is not set.
 */
function get_front_page_template_value( $setting ) {
	if ( ! is_front_page() ) {
		return '';
	}

	$template = Settings\get_setting( $setting );

	if ( ! is_string( $template ) || '' === trim( $template ) ) {
		return '';
	}

	return clean_value( Placeholders\replace( $template, 'home' ) );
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
	render_tags( OpenGraph\get_open_graph_tags(), 'property' );
	render_tags( Cards\get_card_tags(), 'name' );
	render_tags( Accounts\get_author_tags(), 'name' );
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
	$front_page = get_front_page_template_value( 'home_og_title' );

	if ( '' !== $front_page ) {
		return $front_page;
	}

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
	$front_page = get_front_page_template_value( 'home_og_description' );

	if ( '' !== $front_page ) {
		return $front_page;
	}

	$post = get_queried_post();

	if ( $post instanceof WP_Post ) {
		$description = get_post_template_value( $post, 'og_description' );

		if ( '' !== $description ) {
			return $description;
		}
	}

	return MetaDescription\get_meta_description();
}
