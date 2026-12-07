/**
 * The post's meta description.
 *
 * Read and written through the post's `very_basic_seo` REST API field, which
 * holds the description as `{ raw, rendered }`: the raw template is what the
 * field edits, and is only sent to users who can edit the post. The template
 * is stored in post meta, which the REST API does not expose.
 *
 * The post type's own template is passed from PHP in the `veryBasicSeoEditor`
 * global, so it can be shown as the field's placeholder: an empty field
 * describes the post the way the post type says. It is a placeholder and
 * nothing more. A description written in the field is stored whatever it
 * says, the post type's own words included. Only an empty field stores
 * nothing.
 *
 * The tokens are shown as pills, as they are on the settings page, and are
 * added from a menu of the placeholders a post can use. See token-field.js.
 */

/**
 * Internal dependencies
 */
import TokenField from './token-field';

/**
 * Get a post type's description template.
 *
 * @param {string} postType Post type name.
 * @return {string} The template, an empty string if the post type has none.
 */
export function getPostTypeDescription( postType ) {
	const descriptions = window.veryBasicSeoEditor?.postTypeDescriptions || {};

	return descriptions[ postType ] || '';
}

/**
 * The post's meta description.
 *
 * @param {Object}                  props           Component props.
 * @param {Object}                  props.field     The setting, as returned by getTabs().
 * @param {string}                  props.postType  Post type name.
 * @param {string}                  props.value     The post's description.
 * @param {(value: string) => void} props.onChange  Called with the description written.
 * @param {Element}                 props.indicator How much of the room Google
 *                                                  gives the description it uses, shown under the field.
 * @return {Element} The control.
 */
export default function DescriptionControl( {
	field,
	postType,
	value,
	onChange,
	indicator,
} ) {
	return (
		<TokenField
			label={ field.label }
			help={ field.help }
			placeholder={ getPostTypeDescription( postType ) }
			value={ value }
			onChange={ onChange }
			indicator={ indicator }
		/>
	);
}
