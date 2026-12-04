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
 *
 * Only the separators a template writes are removed. A separator that is part
 * of a value, eg a post titled "For the love of -", is the value's own and is
 * kept.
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
 * The separator's token, which divides a template into its parts.
 *
 * @type {string}
 */
const SEP_TOKEN = '%%sep%%';

/**
 * Tidy a template with its placeholders replaced.
 *
 * Collapses whitespace and trims the text. The separators of a template are
 * removed by `replaceValues()`, which knows which of them the template wrote.
 *
 * @param {string} text The text.
 * @return {string} The tidied text.
 */
export function tidy( text ) {
	return trim( text.replace( WHITESPACE, ' ' ) );
}

/**
 * Replace the tokens of a part of a template.
 *
 * A part is what lies between two of the template's separators, so it has no
 * separator of its own to replace.
 *
 * @param {string} part   The part of the template.
 * @param {Object} values The values of the placeholders, keyed by token.
 * @return {string} The part with its placeholders replaced.
 */
function replacePart( part, values ) {
	// Replaced one after another, as PHP's str_replace() does.
	const replaced = Object.keys( values ).reduce(
		( text, token ) => text.split( token ).join( values[ token ] ),
		part
	);

	return tidy( replaced.replace( TOKEN, '' ) );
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

	const sep = SEP_TOKEN in values ? String( values[ SEP_TOKEN ] ) : separator;

	/*
	 * The template is divided at its separators before its values are
	 * replaced, so a separator the template writes is told apart from one
	 * that is part of a value. The parts that are left empty are dropped,
	 * with the separators that would have been beside them.
	 */
	const parts = template
		.split( SEP_TOKEN )
		.map( ( part ) => replacePart( part, values ) )
		.filter( ( part ) => part !== '' );

	return trim( parts.join( sep === '' ? ' ' : ` ${ sep } ` ) );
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
