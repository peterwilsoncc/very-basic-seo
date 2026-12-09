/**
 * The title a post is given, as PHP gives it.
 *
 * PHP renders the document title from a template: the post's own title, then
 * the post type's title setting. See `Titles\get_singular_title()`. The
 * editor resolves the same templates, so the preview and the length
 * indicator show the title the post will be rendered with.
 *
 * A post with neither template is left to WordPress, which builds a title of
 * its own. That title is not a template, so it is not built here: the caller
 * says what the post falls back to.
 *
 * The values are PHP's, with the title of the post being edited replaced by
 * what is in the editor. See placeholders.js.
 */

/**
 * Internal dependencies
 */
import { replace } from './placeholders';

/**
 * Get a post type's title template.
 *
 * @param {string} postType Post type name.
 * @return {string} The template, an empty string if the post type has none.
 */
export function getPostTypeTitle( postType ) {
	const titles = window.veryBasicSeoEditor?.postTypeTitles || {};

	return titles[ postType ] || '';
}

/**
 * Get the title a post's templates give it.
 *
 * @param {string} template The post's own title template.
 * @param {string} postType Post type name.
 * @param {Object} edited   The values of the post being edited, keyed by token.
 * @return {string} The title, an empty string if the templates give none.
 */
export function getTemplateTitle( template, postType, edited = {} ) {
	return (
		replace( template, edited ) ||
		replace( getPostTypeTitle( postType ), edited )
	);
}
