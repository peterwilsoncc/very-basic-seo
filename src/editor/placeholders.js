/**
 * Replacing the `%%placeholder%%` tokens of a template.
 *
 * The editor previews a post as a search result, so it has to resolve the
 * tokens of a description rather than show them. This is a copy of PHP's
 * `Placeholders\replace_values()` and `Placeholders\tidy()`: the two are
 * checked against the same cases, in
 * `tests/fixtures/placeholder-replacements.json`.
 *
 * The values are PHP's. They are passed to the editor in the
 * `veryBasicSeoEditor` global, so the editor has no list of placeholders of
 * its own to fall out of step with PHP's. The values of the post being
 * edited, its title and its excerpt, are replaced with what is in the editor,
 * as they change as the post is written. The rest are as they were when the
 * editor was loaded.
 *
 * The expressions below match the characters PHP matches rather than using
 * JavaScript's own classes, which are not the same: `\s` matches a no-break
 * space in JavaScript and not in PHP, and `String.trim()` removes one where
 * PHP's `trim()` does not.
 */

/**
 * Whitespace, as PHP's `\s` matches it.
 *
 * @type {RegExp}
 */
const WHITESPACE = /[ \t\n\r\f\v]+/gu;

/**
 * Whitespace at the start of a string, as PHP's `trim()` removes it.
 *
 * @type {RegExp}
 */
const LEADING_WHITESPACE = /^[ \t\n\r\0\v]+/u;

/**
 * Whitespace at the end of a string, as PHP's `trim()` removes it.
 *
 * @type {RegExp}
 */
const TRAILING_WHITESPACE = /[ \t\n\r\0\v]+$/u;

/**
 * A token, whether it is a placeholder or not.
 *
 * @type {RegExp}
 */
const TOKEN = /%%[a-z0-9_]+%%/giu;

/**
 * Trim a string as PHP's `trim()` does.
 *
 * @param {string} text The text.
 * @return {string} The trimmed text.
 */
function trim( text ) {
	return text
		.replace( LEADING_WHITESPACE, '' )
		.replace( TRAILING_WHITESPACE, '' );
}

/**
 * Escape a string for use in a regular expression.
 *
 * PHP's `preg_quote()` escapes more than this, a hyphen among them, but a
 * JavaScript expression in unicode mode only allows an escape of a character
 * that needs one. The characters escaped here are the ones that mean
 * something outside a character class, which is where the separator is used.
 *
 * @param {string} text The text.
 * @return {string} The escaped text.
 */
function escapeRegExp( text ) {
	return text.replace( /[.*+?^${}()|[\]\\/]/gu, '\\$&' );
}

/**
 * Tidy a template with its placeholders replaced.
 *
 * Collapses whitespace and removes a separator left at either end by an empty
 * placeholder.
 *
 * @param {string} text      The text.
 * @param {string} separator The title separator.
 * @return {string} The tidied text.
 */
export function tidy( text, separator ) {
	let tidied = trim( text.replace( WHITESPACE, ' ' ) );

	if ( separator !== '' ) {
		const quoted = escapeRegExp( separator );

		tidied = tidied.replace(
			new RegExp(
				`^(?:${ quoted }[ \t\n\r\f\v]*)+|(?:[ \t\n\r\f\v]*${ quoted })+$`,
				'gu'
			),
			''
		);
	}

	return trim( tidied );
}

/**
 * Replace the tokens of a template with the values given.
 *
 * Tokens without a value, whether they are a placeholder of another context
 * or not a placeholder at all, are removed.
 *
 * @param {string} template  The template.
 * @param {Object} values    The values of the placeholders, keyed by token.
 * @param {string} separator The title separator.
 * @return {string} The template with its placeholders replaced, an empty
 *                  string if the template is empty or replaced by nothing.
 */
export function replaceValues( template, values, separator ) {
	if ( typeof template !== 'string' || trim( template ) === '' ) {
		return '';
	}

	// Replaced one after another, as PHP's str_replace() does.
	const replaced = Object.keys( values ).reduce(
		( text, token ) => text.split( token ).join( values[ token ] ),
		template
	);

	return tidy( replaced.replace( TOKEN, '' ), separator );
}

/**
 * Get the title separator.
 *
 * @return {string} The separator, an empty string if there is none.
 */
export function getSeparator() {
	return window.veryBasicSeoEditor?.separator || '';
}

/**
 * Get the value of every placeholder of the post context.
 *
 * @param {Object} edited The values of the post being edited, keyed by token.
 * @return {Object} The values, keyed by token.
 */
export function getValues( edited = {} ) {
	return { ...( window.veryBasicSeoEditor?.placeholders || {} ), ...edited };
}

/**
 * Replace the placeholders of a post's template.
 *
 * @param {string} template The template.
 * @param {Object} edited   The values of the post being edited, keyed by token.
 * @return {string} The template with its placeholders replaced.
 */
export function replace( template, edited = {} ) {
	return replaceValues( template, getValues( edited ), getSeparator() );
}
