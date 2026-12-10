/**
 * The values a post is shared with, as PHP renders them.
 *
 * PHP builds the sharing tags from the title and the description the page is
 * rendered with, which a post can override with templates of its own, and
 * from the first image of its own, its featured image, the default share
 * image and the site icon. See `inc/social/namespace.php`.
 *
 * The editor resolves the same chains, so the previews show what a network
 * would show. The templates are replaced as PHP replaces them, with the
 * values of the post being edited in place of PHP's. See placeholders.js.
 */

/**
 * Internal dependencies
 */
import { replace } from './placeholders';

/**
 * Get the card a post is shared as when it does not choose one.
 *
 * @return {string} The card type of the settings.
 */
export function getDefaultCardType() {
	return window.veryBasicSeoEditor?.cardType || 'summary';
}

/**
 * Get the cards a post can be shared as.
 *
 * @return {Object} The label of each card, keyed by card type.
 */
export function getCardTypes() {
	return window.veryBasicSeoEditor?.cardTypes || {};
}

/**
 * Get the image a post is shared with when it has no image of its own.
 *
 * @return {string} URL of the default share image, an empty string if the
 *                  settings have none.
 */
export function getDefaultImage() {
	return window.veryBasicSeoEditor?.defaultImage || '';
}

/**
 * Get the image a post type's posts are shared with by default.
 *
 * Used when the post has neither an image of its own nor a featured image,
 * and before the default image of the settings.
 *
 * @param {string} postType Post type name.
 * @return {string} URL of the post type's share image, an empty string if it
 *                  has none.
 */
export function getPostTypeImage( postType ) {
	const images = window.veryBasicSeoEditor?.postTypeShareImages || {};

	return images[ postType ] || '';
}

/**
 * Get the name of the image size a page is shared at.
 *
 * @return {string} The size, an empty string if PHP has not named one.
 */
export function getImageSize() {
	return window.veryBasicSeoEditor?.imageSize || '';
}

/**
 * Get the URL an attachment is shared at.
 *
 * PHP renders a share image at the size it registers, falling back to the
 * size the image was uploaded when it has not been made at that size. See
 * `Social\get_shared_image_src()`.
 *
 * @param {Object} media The attachment, as the REST API sends it.
 * @return {string} The URL, an empty string if there is no image.
 */
export function getImageUrl( media ) {
	const size = media?.media_details?.sizes?.[ getImageSize() ];

	return size?.source_url || media?.source_url || '';
}

/**
 * Get the card a post is shared as.
 *
 * @param {string} card The card the post chooses, an empty string for the settings.
 * @return {string} The card type.
 */
export function getCardType( card ) {
	return card || getDefaultCardType();
}

/**
 * Get what a sharing template comes to.
 *
 * A template replaced by nothing is a post without one, so the value it falls
 * back to is used instead, as PHP does.
 *
 * @param {string} template The template.
 * @param {Object} edited   The values of the post being edited, keyed by token.
 * @param {string} fallback The value the post is shared with without a template.
 * @return {string} The value, an empty string if there is none.
 */
export function getSharedValue( template, edited, fallback ) {
	return replace( template, edited ) || fallback;
}

/**
 * Get the first image of a chain.
 *
 * @param {Array<string>} urls The URLs of the chain, in the order they are used.
 * @return {string} The first URL there is, an empty string if there is none.
 */
export function getSharedImage( urls ) {
	return urls.find( ( url ) => !! url ) || '';
}

/**
 * Get a URL's host, as a network shows it beside a card.
 *
 * @param {string} url The URL.
 * @return {string} The host, without its leading `www.`, in upper case.
 */
export function getCardHost( url ) {
	let parsed;

	try {
		parsed = new URL( url );
	} catch {
		return '';
	}

	return parsed.host.replace( /^www\./, '' ).toUpperCase();
}
