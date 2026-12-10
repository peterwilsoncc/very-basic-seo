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
 * Marks where a token being moved was taken from.
 *
 * A character of the private use area, which a template never holds.
 *
 * @type {string}
 */
export const SOURCE = '\uE000';

/**
 * Marks where a token being moved is put down.
 *
 * @type {string}
 */
export const TARGET = '\uE001';

/**
 * Close the gap a token leaves where it is taken out of a template.
 *
 * A token is a word of its own, so it leaves with one of the spaces it stood
 * between: the one after it, or the one before it when it ended the template.
 *
 * @param {string} before The template before the token.
 * @param {string} after  The template after the token.
 * @return {string[]} The two, with the gap between them closed.
 */
function closeGap( before, after ) {
	if ( after.replace( TARGET, '' ) === '' ) {
		return [ before.replace( /[^\S\n]$/, '' ), after ];
	}

	if ( before.replace( TARGET, '' ) === '' || /[^\S\n]$/.test( before ) ) {
		return [ before, after.replace( /^[^\S\n]/, '' ) ];
	}

	return [ before, after ];
}

/**
 * Remove a token from a template.
 *
 * The template is given with the token taken out of it, and the place it
 * was marked.
 *
 * @param {string} marked The template, with SOURCE where the token was.
 * @return {{template: string, offset: number}|null} The template without the
 *                                                   token, and where in it
 *                                                   the token was. Null when
 *                                                   no place is marked.
 */
export function removeToken( marked ) {
	const from = marked.indexOf( SOURCE );

	if ( from < 0 ) {
		return null;
	}

	const [ before, after ] = closeGap(
		marked.slice( 0, from ),
		marked.slice( from + 1 )
	);

	return { template: before + after, offset: before.length };
}

/**
 * Move a token from one place in a template to another.
 *
 * The template is given with the token taken out of it, and with the two
 * places marked: where it was, and where it goes.
 *
 * The token leaves no gap where it was, see `closeGap()`, and is given a
 * space on each side that has none where it lands.
 *
 * @param {string} marked The template, with SOURCE where the token was and
 *                        TARGET where it goes.
 * @param {string} token  The token, eg `%%title%%`.
 * @return {{template: string, end: number}|null} The template with the token
 *                                                moved, and where in it the
 *                                                token ends. Null when the
 *                                                token is put down where it
 *                                                already was.
 */
export function moveToken( marked, token ) {
	const from = marked.indexOf( SOURCE );
	const to = marked.indexOf( TARGET );

	if ( from < 0 || to < 0 ) {
		return null;
	}

	// Put down beside itself: the token is where it was.
	if (
		marked
			.slice( Math.min( from, to ) + 1, Math.max( from, to ) )
			.trim() === ''
	) {
		return null;
	}

	const [ left, right ] = closeGap(
		marked.slice( 0, from ),
		marked.slice( from + 1 )
	)
		.join( '' )
		.split( TARGET );
	const start = left + ( left !== '' && ! /\s$/.test( left ) ? ' ' : '' );
	const rest = ( right !== '' && ! /^\s/.test( right ) ? ' ' : '' ) + right;

	return {
		template: start + token + rest,
		end: start.length + token.length,
	};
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
