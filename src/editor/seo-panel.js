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
import { REST_FIELD } from './rest';
import { getPostRobots, setPostRobots } from './robots';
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
 * Not rendered for post types the plugin has no settings for.
 *
 * @return {Element|null} The section.
 */
export default function SeoPanel() {
	const [ isOpen, setOpen ] = useState( false );
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);

	/*
	 * The plugin's own field of the post, which holds its settings. The REST
	 * API only sends the raw values to the users who can write them, and only
	 * registers the field for the post types the plugin supports: a post type
	 * without it is one the plugin has no settings for.
	 */
	const [ seo, setSeo ] = useEntityProp( 'postType', postType, REST_FIELD );

	if ( ! seo ) {
		return null;
	}

	/**
	 * Write one of the post's settings.
	 *
	 * Every setting is stored as the raw value of its own property of the
	 * plugin's field, so one writer serves them all.
	 *
	 * @param {string}        key   Name of the setting.
	 * @param {string|number} value The value written.
	 */
	const write = ( key, value ) =>
		setSeo( { ...seo, [ key ]: { ...seo[ key ], raw: value } } );

	/*
	 * The settings as the modal edits them: the raw value of each, with the
	 * value a post without one has in its place. The robots directives are
	 * the exception, as the modal offers the choice a post makes rather than
	 * the directives it comes to.
	 */
	const values = {
		title: seo.title?.raw || '',
		description: seo.description?.raw || '',
		robots: getPostRobots( seo.robots?.raw ),
		schema_type: seo.schema_type?.raw || '',
		og_title: seo.og_title?.raw || '',
		og_description: seo.og_description?.raw || '',
		og_image: seo.og_image?.raw || 0,
		twitter_card: seo.twitter_card?.raw || '',
		twitter_title: seo.twitter_title?.raw || '',
		twitter_description: seo.twitter_description?.raw || '',
		twitter_image: seo.twitter_image?.raw || 0,
	};

	/**
	 * Write a setting the modal has changed.
	 *
	 * @param {string}        key   Name of the setting.
	 * @param {string|number} value The value written.
	 */
	const change = ( key, value ) => {
		if ( 'robots' === key ) {
			write( 'robots', setPostRobots( seo.robots?.raw, value ) );

			return;
		}

		write( key, value );
	};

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
					values={ values }
					onChange={ change }
					onClose={ () => setOpen( false ) }
				/>
			) }
		</Fill>
	);
}
