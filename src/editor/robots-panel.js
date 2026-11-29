/**
 * Search engines panel in the block editor's document settings.
 *
 * Edits the post's robots setting, stored in the `_very_basic_seo_robots`
 * post meta. The meta is saved with the post via the REST API. The default is
 * an empty string, which is not stored. Posts using the default follow their
 * post type's setting, passed from PHP in the `veryBasicSeoEditor` global.
 */

/**
 * WordPress dependencies
 */
import { RadioControl } from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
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
 * Search engines panel.
 *
 * Not rendered for post types without the robots setting registered.
 *
 * @return {Element|null} The panel.
 */
export default function RobotsPanel() {
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);
	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );

	if ( ! meta || ! Object.prototype.hasOwnProperty.call( meta, META_KEY ) ) {
		return null;
	}

	return (
		<PluginDocumentSettingPanel
			name="very-basic-seo-robots"
			title={ __( 'Search engines', 'very-basic-seo' ) }
		>
			<RadioControl
				label={ __( 'Search engine visibility', 'very-basic-seo' ) }
				selected={ meta[ META_KEY ] || '' }
				options={ [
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
						label: __(
							'Hide from search results',
							'very-basic-seo'
						),
						value: 'noindex',
					},
				] }
				onChange={ ( value ) =>
					setMeta( { ...meta, [ META_KEY ]: value } )
				}
			/>
		</PluginDocumentSettingPanel>
	);
}
