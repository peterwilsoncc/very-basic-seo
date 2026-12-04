/**
 * How much of the room Google gives a result's text it uses.
 *
 * Google cuts a description by how wide it is rather than how many characters
 * it has, and the preview above the field already cuts it the same way: see
 * measure.js. The indicator says how close the text is to being cut before it
 * is, and says so plainly once it is.
 *
 * The room is a width in pixels, so it differs between a mobile result and a
 * desktop one. The indicator follows the device the preview is set to, so the
 * two always describe the same result.
 *
 * There is no "too short" state. A description under the budget is shown in
 * full whatever its length, so a shorter one is not worse in any way the
 * width can measure, and a plugin this basic has no business guessing at the
 * rest.
 */

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { getLength } from './measure';

/**
 * The indicator under a field, as a bar of the room its text uses.
 *
 * Not rendered when the text can not be measured, eg without a canvas: an
 * empty bar would read as a description with nothing in it.
 *
 * @param {Object} props          Component props.
 * @param {Object} props.measured The text as it was measured, from `cutToWidth()`.
 * @param {string} props.label    Accessible name of the bar, eg `Meta description length`.
 * @return {Element|null} The indicator.
 */
export default function LengthIndicator( { measured, label } ) {
	const { used, isCut, isMeasured } = getLength( measured );

	if ( ! isMeasured ) {
		return null;
	}

	return (
		<div className={ `very-basic-seo-length${ isCut ? ' is-cut' : '' }` }>
			<div
				className="very-basic-seo-length__track"
				role="progressbar"
				aria-label={ label }
				aria-valuemin={ 0 }
				aria-valuemax={ 100 }
				aria-valuenow={ used }
				aria-valuetext={ sprintf(
					/* translators: %d: Percentage of the room Google gives the text. */
					__( '%d%% of the room Google gives it', 'very-basic-seo' ),
					used
				) }
			>
				<div
					className="very-basic-seo-length__fill"
					style={ { width: `${ used }%` } }
				/>
			</div>
			{ /*
			 * The bar is a colour and a width, so what it means is written
			 * out as well. Only the two states are announced: the share of
			 * the room is on the bar itself, where it does not interrupt
			 * every keystroke.
			 */ }
			<p className="very-basic-seo-length__status" aria-live="polite">
				{ isCut
					? __(
							'Too long: Google will cut the end of this.',
							'very-basic-seo'
						)
					: __( 'Fits the room Google gives it.', 'very-basic-seo' ) }
			</p>
		</div>
	);
}
