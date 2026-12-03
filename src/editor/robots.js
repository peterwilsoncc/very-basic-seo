/**
 * The post's robots setting.
 *
 * Stored in the `_very_basic_seo_robots` post meta, saved with the post via
 * the REST API. The default is an empty string, which is not stored. Posts
 * using the default follow their post type's setting, passed from PHP in the
 * `veryBasicSeoEditor` global.
 */

/**
 * WordPress dependencies
 */
import { RadioControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Post meta key storing the robots setting.
 *
 * @type {string}
 */
export const META_KEY = '_very_basic_seo_robots';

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
