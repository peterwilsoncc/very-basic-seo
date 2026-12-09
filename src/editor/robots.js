/**
 * The post's robots setting.
 *
 * Read and written through the post's `very_basic_seo` REST API field, which
 * holds the setting as `{ raw, rendered }`: the raw value is an object of the
 * directives the post sets itself, each true, false or null, and the rendered
 * value is the directives the robots meta tag would hold. The settings are
 * stored in post meta, which the REST API does not expose, and a directive
 * the post does not set is not stored.
 *
 * The control offers the three states of the `noindex` directive. Other
 * directives are properties of the same object, so adding one is a control
 * rather than a change of shape.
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
 * Get the state of a post's `noindex` directive, as the control shows it.
 *
 * @param {Object} raw The directives the post sets, as the REST API sends them.
 * @return {string} noindex, index, or an empty string for the post type's setting.
 */
export function getPostRobots( raw ) {
	if ( raw?.noindex === true ) {
		return 'noindex';
	}

	if ( raw?.noindex === false ) {
		return 'index';
	}

	return '';
}

/**
 * Set a post's `noindex` directive from the state the control shows.
 *
 * The other directives are left as they are: each is the post's to set on its
 * own.
 *
 * @param {Object} raw   The directives the post sets, as the REST API sends them.
 * @param {string} value noindex, index, or an empty string for the post type's setting.
 * @return {Object} The directives to write.
 */
export function setPostRobots( raw, value ) {
	let noindex = null;

	if ( value === 'noindex' ) {
		noindex = true;
	} else if ( value === 'index' ) {
		noindex = false;
	}

	return { ...raw, noindex };
}

/**
 * Whether the site is discouraging search engines.
 *
 * The site-wide "Discourage search engines from indexing this site" setting
 * of Settings > Reading. It overrides the settings below: while it is on,
 * every page is hidden from search results, whatever a post type's default or
 * a post's own setting says. PHP's is in `Robots\does_site_discourage_search_indexing()`.
 *
 * @return {boolean} Whether the site is discouraging search engines.
 */
export function doesSiteDiscourageSearchIndexing() {
	return !! window.veryBasicSeoEditor?.siteDiscouraged;
}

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
			help={
				doesSiteDiscourageSearchIndexing()
					? __(
							'This site is discouraging search engines, so every page is hidden from search results whatever this is set to.',
							'very-basic-seo'
						)
					: undefined
			}
		/>
	);
}
