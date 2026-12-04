/**
 * The post's robots setting.
 *
 * Read and written through the post's `very_basic_seo` REST API field, which
 * holds the setting as `{ raw, rendered }`: the raw setting is index, noindex
 * or an empty string for the post type's default, and the rendered value is
 * the directives the robots meta tag would hold. The setting is stored in
 * post meta, which the REST API does not expose, and the default is not
 * stored.
 *
 * The post type's setting is passed from PHP in the `veryBasicSeoEditor`
 * global, so the default's label can name what it comes to.
 */

/**
 * WordPress dependencies
 */
import { RadioControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Get a post type's default robots setting.
 *
 * @param {string} postType Post type name.
 * @return {string} index or noindex.
 */
export function getPostTypeRobots( postType ) {
	const postTypeRobots = window.veryBasicSeoEditor?.postTypeRobots || {};

	return postTypeRobots[ postType ] === 'noindex' ? 'noindex' : 'index';
}

/**
 * Get the robots settings a post can use.
 *
 * The default's label names the post type's setting, so the result of leaving
 * the post on its default is clear.
 *
 * @param {string} postType Post type name.
 * @return {Array<{label: string, value: string}>} The settings.
 */
export function getRobotsOptions( postType ) {
	return [
		{
			label:
				getPostTypeRobots( postType ) === 'noindex'
					? __(
							'Default (hidden from search results)',
							'very-basic-seo'
						)
					: __(
							'Default (shown in search results)',
							'very-basic-seo'
						),
			value: '',
		},
		{
			label: __( 'Show in search results', 'very-basic-seo' ),
			value: 'index',
		},
		{
			label: __( 'Hide from search results', 'very-basic-seo' ),
			value: 'noindex',
		},
	];
}

/**
 * The post's robots setting.
 *
 * @param {Object}                  props          Component props.
 * @param {string}                  props.postType Post type name.
 * @param {string}                  props.value    The post's robots setting.
 * @param {(value: string) => void} props.onChange Called with the chosen setting.
 * @return {Element} The control.
 */
export default function RobotsControl( { postType, value, onChange } ) {
	return (
		<RadioControl
			label={ __( 'Search engine visibility', 'very-basic-seo' ) }
			selected={ value || '' }
			options={ getRobotsOptions( postType ) }
			onChange={ onChange }
		/>
	);
}
