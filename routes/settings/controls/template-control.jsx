/**
 * A form's field holding a template.
 *
 * The field itself is the block editor's, so a template is written the same
 * way in both: see src/editor/token-field.jsx. This is what a form needs
 * around it.
 */

/**
 * Internal dependencies
 */
import TokenField from '../../../src/editor/token-field.jsx';
import { config } from '../config';

/**
 * The controls made so far, keyed by what they were made for.
 *
 * A form reads a control as a component, and a component made afresh on each
 * render would be mounted afresh too, taking the cursor with it.
 *
 * @type {Map<string, (props: Object) => Element>}
 */
const controls = new Map();

/**
 * Get the control of a form's template field.
 *
 * The field's `placeholder` is the template it falls back to.
 *
 * @param {string}  context   Placeholder context of the field, eg `post`.
 * @param {boolean} multiline Whether the template can hold more than one line.
 * @param {Object}  sample    Optional. The page the field's card is previewed
 *                            with: its `url` and the `values` of its
 *                            placeholders, which the menu of variables shows.
 * @return {(props: Object) => Element} The control.
 */
export function getTemplateControl( context, multiline, sample ) {
	const key = `${ context }:${ multiline }:${ sample?.url ?? '' }`;

	if ( ! controls.has( key ) ) {
		// Read once: the field wants the same list on every render.
		const placeholders = config.placeholders?.[ context ] ?? [];

		controls.set(
			key,
			function TemplateControl( { data, field, onChange } ) {
				return (
					<TokenField
						label={ field.label }
						help={ field.description }
						placeholder={ field.placeholder ?? '' }
						value={ field.getValue( { item: data } ) ?? '' }
						onChange={ ( value ) =>
							onChange( field.setValue( { item: data, value } ) )
						}
						placeholders={ placeholders }
						values={ sample?.values }
						multiline={ multiline }
					/>
				);
			}
		);
	}

	return controls.get( key );
}
