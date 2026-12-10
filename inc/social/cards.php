<?php
/**
 * Very Basic SEO: Card tags.
 *
 * The `twitter:` tags of a request. A network reading a card falls back to
 * the Open Graph tags for anything the card leaves out, so only
 * `twitter:card` is always rendered: the title, description and image are
 * rendered when the post overrides them for a card, and when the Open Graph
 * tags are turned off, which leaves nothing for a card to fall back to.
 *
 * The `get_rendered_*()` functions answer the plugin's REST API field rather
 * than `wp_head`, see `inc/rest.php`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Social\Cards;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\Social\Images;
use PWCC\VeryBasicSEO\Social\OpenGraph;
use PWCC\VeryBasicSEO\Social\Accounts;
use WP_Post;

/**
 * Get the site's X account, as a card names it.
 *
 * @return string The handle, eg `@example`, an empty string if the settings
 *                have no X profile or its URL holds no handle.
 */
function get_card_site() {
	return Accounts\get_site_handle( 'x' );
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

	if ( Settings\get_setting( 'twitter_cards' ) && Social\is_shared_request() ) {
		$post = Social\get_queried_post();

		$tags = array(
			'twitter:card'    => get_card_type(),
			'twitter:site'    => get_card_site(),
			'twitter:creator' => Accounts\get_author_handle( $post, 'x' ),
		);

		$title       = $post instanceof WP_Post ? Social\get_post_template_value( $post, 'twitter_title' ) : '';
		$description = $post instanceof WP_Post ? Social\get_post_template_value( $post, 'twitter_description' ) : '';
		$image_id    = $post instanceof WP_Post ? (int) Social\get_post_setting( $post, 'twitter_image' ) : 0;

		if ( ! Settings\get_setting( 'opengraph' ) ) {
			// Nothing to fall back to: the card carries the page itself.
			$title       = '' !== $title ? $title : Social\get_shared_title();
			$description = '' !== $description ? $description : Social\get_shared_description();
			$image_id    = $image_id ? $image_id : Images\get_shared_image_id();
		}

		$tags['twitter:title']       = $title;
		$tags['twitter:description'] = $description;

		$tags = array_merge( $tags, Images\get_image_tags( $image_id, 'twitter:image' ) );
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
 * Get the card the current request is shared as.
 *
 * @return string The card type, eg summary.
 */
function get_card_type() {
	$post = Social\get_queried_post();
	$card = $post instanceof WP_Post ? (string) Social\get_post_setting( $post, 'twitter_card' ) : '';

	return '' !== $card ? $card : (string) Settings\get_setting( 'twitter_card_type' );
}

/**
 * Get the title a post's card is given, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string The title, an empty string if there is none.
 */
function get_rendered_card_title( $post ) {
	$title = Social\get_post_template_value( $post, 'twitter_title' );

	return '' !== $title ? $title : OpenGraph\get_rendered_og_title( $post );
}

/**
 * Get the description a post's card is given, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string The description, an empty string if there is none.
 */
function get_rendered_card_description( $post ) {
	$description = Social\get_post_template_value( $post, 'twitter_description' );

	return '' !== $description ? $description : OpenGraph\get_rendered_og_description( $post );
}

/**
 * Get the image a post's card is given, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string URL of the image, an empty string if there is none.
 */
function get_rendered_card_image( $post ) {
	$image_id = (int) Social\get_post_setting( $post, 'twitter_image' );

	return $image_id ? Images\get_image_url( $image_id ) : OpenGraph\get_rendered_og_image( $post );
}

/**
 * Get the card a post is shared as, as the REST API sends it.
 *
 * @param WP_Post|int $post The post.
 * @return string The card type, eg summary.
 */
function get_rendered_card_type( $post ) {
	$card = (string) Social\get_post_setting( $post, 'twitter_card' );

	return '' !== $card ? $card : (string) Settings\get_setting( 'twitter_card_type' );
}
