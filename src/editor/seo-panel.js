/**
 * Very Basic SEO's section of the block editor's post settings sidebar.
 *
 * The section looks like any other sidebar panel, but its title opens the
 * plugin's settings for the post in a modal rather than expanding a panel.
 *
 * `PluginDocumentSettingPanel` can not be used for this: it wires its title
 * to the editor store's panel state, with no way to intercept the click. The
 * panel is instead rendered as a fill of the same slot, so it sits with the
 * other document settings panels and behaves as the editor's own panels do.
 */

/**
 * WordPress dependencies
 */
import { createSlotFill, PanelBody } from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { META_KEY } from './robots';
import SeoModal from './seo-modal';

/**
 * The slot the editor renders document settings panels into.
 *
 * Named for `PluginDocumentSettingPanel`, which fills the same slot.
 */
const { Fill } = createSlotFill( 'PluginDocumentSettingPanel' );

/**
 * Very Basic SEO's section of the post settings sidebar.
 *
 * Not rendered for post types without the robots setting registered.
 *
 * @return {Element|null} The section.
 */
export default function SeoPanel() {
	const [ isOpen, setOpen ] = useState( false );
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);
	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );

	if ( ! meta || ! Object.prototype.hasOwnProperty.call( meta, META_KEY ) ) {
		return null;
	}

	const value = meta[ META_KEY ] || '';

	return (
		<Fill>
			<PanelBody
				className="very-basic-seo-panel"
				title={ __( 'Very Basic SEO', 'very-basic-seo' ) }
				opened={ false }
				onToggle={ () => setOpen( true ) }
				buttonProps={ {
					'aria-haspopup': 'dialog',
					'aria-expanded': undefined,
				} }
			/>
			{ isOpen && (
				<SeoModal
					postType={ postType }
					value={ value }
					onChange={ ( robots ) =>
						setMeta( { ...meta, [ META_KEY ]: robots } )
					}
					onClose={ () => setOpen( false ) }
				/>
			) }
		</Fill>
	);
}
