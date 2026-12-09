/**
 * Showing the `%%placeholder%%` tokens of a template as pills.
 *
 * A template reads as the parts it is built from rather than as
 * `%%title%% %%sep%% %%sitename%%`. The value saved is the template: the
 * pills are only how it is shown while it is written.
 *
 * This is the behaviour of the settings page, in assets/settings.js, which is
 * loaded directly rather than built and so can not import this. The pure
 * parts are here and tested; the two are kept in step by hand.
 */

/**
 * A zero width space, put either side of a pill so the cursor can be placed
 * next to it.
 *
 * @type {string}
 */
export const BOUNDARY = '​';

/**
 * Matches a token, and keeps it when a template is split on it.
 *
 * @type {RegExp}
 */
const TOKEN = /(%%[a-z0-9_]+%%)/i;

/**
 * Split a template into its text and its tokens.
 *
 * A token the field does not offer is left as text, so it reads as what it
 * is: something that will be removed when the template is rendered.
 *
 * @param {string} template The template.
 * @param {Object} labels   The label of each token the field offers, keyed by token.
 * @return {Array<{isToken: boolean, value: string, label: string}>} The parts.
 */
export function splitTemplate( template, labels ) {
	return String( template )
		.split( TOKEN )
		.filter( ( part ) => part !== '' )
		.map( ( part ) => {
			const label = labels[ part.toLowerCase() ];

			return {
				isToken: Boolean( label ),
				value: part,
				label: label || part,
			};
		} );
}

/**
 * Join the parts of a template back into one.
 *
 * Nothing is added: a template read back out of the field is the one that was
 * shown in it. The boundaries either side of a pill are not part of the
 * template. Keeping a token apart from the text beside it is the job of
 * whatever puts it there, as only that knows a token was added rather than
 * written.
 *
 * @param {Array<{isToken: boolean, value: string}>} parts The parts.
 * @return {string} The template.
 */
export function joinParts( parts ) {
	return parts
		.map( ( part ) => part.value.split( BOUNDARY ).join( '' ) )
		.join( '' );
}

/**
 * Get the label of each token a field offers, keyed by token.
 *
 * @return {Object} The labels.
 */
export function getTokenLabels() {
	const placeholders = window.veryBasicSeoEditor?.placeholderLabels || [];

	return placeholders.reduce(
		( labels, { token, label } ) => ( {
			...labels,
			[ token.toLowerCase() ]: label,
		} ),
		{}
	);
}

/**
 * Get the placeholders a field offers, in the order they are offered.
 *
 * @return {Array<{token: string, label: string}>} The placeholders.
 */
export function getPlaceholders() {
	return window.veryBasicSeoEditor?.placeholderLabels || [];
}
