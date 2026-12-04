/**
 * The post's meta description.
 *
 * Stored in the `_very_basic_seo_search_description` post meta, saved with
 * the post via the REST API. The description is a template: the
 * `%%placeholder%%` tokens in it are replaced when the post is rendered.
 *
 * A description matching the post type's is not stored. The post type's own
 * template is passed from PHP in the `veryBasicSeoEditor` global, so it can
 * be shown as the field's placeholder: an empty field and a field holding the
 * post type's template describe the post the same way.
 */

/**
 * WordPress dependencies
 */
import { TextareaControl } from '@wordpress/components';

/**
 * Post meta key storing the description.
 *
 * @type {string}
 */
export const META_KEY = '_very_basic_seo_search_description';

/**
 * REST API field holding the description generated from the post's content.
 *
 * Read only, and only as fresh as the last REST request: it is generated from
 * the saved content, not the content being edited.
 *
 * @type {string}
 */
export const GENERATED_EXCERPT_FIELD = 'very_basic_seo_generated_excerpt';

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
 * @param {Object}                  props          Component props.
 * @param {Object}                  props.field    The setting, as returned by getTabs().
 * @param {string}                  props.postType Post type name.
 * @param {string}                  props.value    The post's description.
 * @param {(value: string) => void} props.onChange Called with the description written.
 * @return {Element} The control.
 */
export default function DescriptionControl( {
	field,
	postType,
	value,
	onChange,
} ) {
	return (
		<TextareaControl
			label={ field.label }
			help={ field.help }
			placeholder={ getPostTypeDescription( postType ) }
			rows={ 3 }
			value={ value }
			onChange={ onChange }
			__nextHasNoMarginBottom
		/>
	);
}
