/**
 * The post's SEO title.
 *
 * Read and written through the post's `very_basic_seo` REST API field, which
 * holds the title as `{ raw, rendered }`: the raw template is what the field
 * edits, and is only sent to users who can edit the post. The template is
 * stored in post meta, which the REST API does not expose.
 *
 * The post type's own template is passed from PHP in the `veryBasicSeoEditor`
 * global, so it can be shown as the field's placeholder: an empty field
 * titles the post the way the post type says. It is a placeholder and nothing
 * more. A title written in the field is stored whatever it says, the post
 * type's own words included, and the post keeps it when the post type's
 * setting is changed later. Only an empty field stores nothing.
 *
 * The tokens are shown as pills, as they are on the settings page, and are
 * added from a menu of the placeholders a post can use. A title is a single
 * line, so the field takes one. See token-field.js.
 */

/**
 * Internal dependencies
 */
import { getPostTypeTitle } from './result-title';
import TokenField from './token-field';

/**
 * The post's SEO title.
 *
 * @param {Object}                  props           Component props.
 * @param {Object}                  props.field     The setting, as returned by getTabs().
 * @param {string}                  props.postType  Post type name.
 * @param {string}                  props.value     The post's title template.
 * @param {(value: string) => void} props.onChange  Called with the title written.
 * @param {Element}                 props.indicator How much of the room Google
 *                                                  gives the title it uses, shown under the field.
 * @return {Element} The control.
 */
export default function TitleControl( {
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
			placeholder={ getPostTypeTitle( postType ) }
			value={ value }
			onChange={ onChange }
			indicator={ indicator }
			multiline={ false }
		/>
	);
}
