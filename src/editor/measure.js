/**
 * Measuring a result's text the way Google cuts it.
 *
 * Google cuts a title and a description by how wide the text is, not by how
 * many characters it has, so the text is measured here with a canvas in the
 * font the result is drawn in. This is the approach the SERP preview tools
 * that call themselves pixel accurate take.
 *
 * The budgets below are a total width, which a description spends over more
 * than one line. They come from the tools, narrowed by two screenshots of
 * real results:
 *
 * - A desktop description of about 980px was shown in full, so the 920px
 *   that two of the tools give is too low: 990px is used, from a third.
 * - A mobile description was cut partway through its third line, so mobile
 *   spends a budget rather than filling a fixed number of lines.
 * - A title is cut on one line on desktop and over two on mobile, so its
 *   budget is the width of the column, times the lines it is given.
 */

/**
 * The width, in pixels, of the text each part of a result is given.
 *
 * @type {Object<string, Object<string, number>>}
 */
const BUDGETS = {
	desktop: {
		title: 580,
		description: 990,
	},
	mobile: {
		title: 720,
		description: 780,
	},
};

/**
 * The font each part of a result is drawn in, as the canvas takes it.
 *
 * @type {Object<string, string>}
 */
const FONTS = {
	title: '20px arial, sans-serif',
	description: '14px arial, sans-serif',
};

/**
 * The character Google ends a cut string with.
 *
 * @type {string}
 */
const ELLIPSIS = '…';

/**
 * The canvas context used to measure text, created once.
 *
 * @type {CanvasRenderingContext2D|null|undefined}
 */
let context;

/**
 * Get the canvas context used to measure text.
 *
 * @return {CanvasRenderingContext2D|null} The context, or null without one.
 */
function getContext() {
	if ( context === undefined ) {
		context = document.createElement( 'canvas' ).getContext( '2d' ) || null;
	}

	return context;
}

/**
 * Measure how wide a string is in a font.
 *
 * @param {string} text The string to measure.
 * @param {string} font The font, as the canvas takes it.
 * @return {number} The width of the string in pixels, or 0 without a canvas.
 */
export function measureText( text, font ) {
	const canvasContext = getContext();

	if ( ! canvasContext ) {
		return 0;
	}

	canvasContext.font = font;

	return canvasContext.measureText( text ).width;
}

/**
 * Cut a string to the width Google gives it.
 *
 * The string is cut on a word where it can be, as Google's results are, and
 * ends with an ellipsis. It is returned whole when it fits, and when it can
 * not be measured.
 *
 * @param {string} text   The string to cut.
 * @param {string} part   The part of the result: title or description.
 * @param {string} device The device the result is shown on: desktop or mobile.
 * @return {{text: string, width: number, budget: number, isCut: boolean}} The
 *         string as it is shown, and how it was measured.
 */
export function cutToWidth( text, part, device ) {
	const budget = BUDGETS[ device ]?.[ part ] || 0;
	const font = FONTS[ part ];
	const width = measureText( text, font );

	if ( ! budget || ! width || width <= budget ) {
		return { text, width, budget, isCut: false };
	}

	// The widest prefix of the string that fits, with room for the ellipsis.
	const room = budget - measureText( ELLIPSIS, font );
	let fits = 0;
	let low = 0;
	let high = text.length;

	while ( low <= high ) {
		const middle = Math.floor( ( low + high ) / 2 );

		if ( measureText( text.slice( 0, middle ), font ) <= room ) {
			fits = middle;
			low = middle + 1;
		} else {
			high = middle - 1;
		}
	}

	// Prefer to cut on a word, unless that loses most of the string.
	const space = text.lastIndexOf( ' ', fits );
	const cut = space > fits / 2 ? space : fits;

	// Trailing punctuation before an ellipsis reads as a typo, eg `theme.…`.
	const shown = text.slice( 0, cut ).replace( /[\s.,;:!?]+$/, '' );

	return {
		text: shown + ELLIPSIS,
		width,
		budget,
		isCut: true,
	};
}

/**
 * How much of its room a measured string uses.
 *
 * @param {{width: number, budget: number, isCut: boolean}} measured The string
 *                                                                   as it was measured, from `cutToWidth()`.
 * @return {{used: number, isCut: boolean, isMeasured: boolean}} The share of
 *         the room used, as a percentage capped at 100, whether the string is
 *         cut, and whether it could be measured at all.
 */
export function getLength( measured ) {
	const { width = 0, budget = 0, isCut = false } = measured || {};

	if ( ! budget || width < 0 ) {
		return { used: 0, isCut: false, isMeasured: false };
	}

	return {
		used: Math.min( Math.round( ( width / budget ) * 100 ), 100 ),
		isCut,
		isMeasured: true,
	};
}
