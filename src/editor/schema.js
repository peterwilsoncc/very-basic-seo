/**
 * The post's structured data type.
 *
 * Read and written through the post's `very_basic_seo` REST API field, which
 * holds the setting as `{ raw, rendered }`: the raw value is the type the
 * post overrides its post type's setting with, an empty string where it
 * overrides nothing, and the rendered value is the type it comes to.
 *
 * The types a post can be described as are filterable in PHP, so they are
 * passed to the editor in the `veryBasicSeoEditor` global rather than listed
 * here. So is the setting of each post type, so the default's label can name
 * what leaving the post alone comes to.
 */

/**
 * WordPress dependencies
 */
import { SelectControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Get the types a post can be described as.
 *
 * @return {Object} Labels, keyed by type.
 */
export function getSchemaTypes() {
	return window.veryBasicSeoEditor?.schemaTypes || {};
}

/**
 * Get the type a post type's posts are described as.
 *
 * @param {string} postType Post type name.
 * @return {string} The type.
 */
export function getPostTypeSchemaType( postType ) {
	const types = window.veryBasicSeoEditor?.postTypeSchemaTypes || {};

	return types[ postType ] || 'WebPage';
}

/**
 * Get the types a post can be described as, as the control offers them.
 *
 * @param {string} postType Post type name.
 * @return {Array<{label: string, value: string}>} The types.
 */
export function getSchemaOptions( postType ) {
	const types = getSchemaTypes();
	const fallback = types[ getPostTypeSchemaType( postType ) ] || '';

	return [
		{
			label: sprintf(
				/* translators: %s: Label of the type the post type is described as, eg Blog entry. */
				__( 'Default (%s)', 'very-basic-seo' ),
				fallback
			),
			value: '',
		},
		...Object.keys( types ).map( ( value ) => ( {
			label: types[ value ],
			value,
		} ) ),
	];
}

/**
 * The post's structured data type.
 *
 * @param {Object}                  props          Component props.
 * @param {Object}                  props.field    The setting, as returned by getTabs().
 * @param {string}                  props.postType Post type name.
 * @param {string}                  props.value    The type the post overrides its post type with.
 * @param {(value: string) => void} props.onChange Called with the chosen type.
 * @return {Element} The control.
 */
export default function SchemaTypeControl( {
	field,
	postType,
	value,
	onChange,
} ) {
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ field.label }
			help={ field.help }
			value={ value || '' }
			options={ getSchemaOptions( postType ) }
			onChange={ onChange }
		/>
	);
}
