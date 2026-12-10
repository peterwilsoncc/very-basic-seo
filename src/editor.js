/**
 * Very Basic SEO: Block editor integration.
 *
 * Entry point for the plugin's settings in the block editor. Built to
 * build/editor.js by `npm run build`.
 */

/**
 * WordPress dependencies
 */
import { registerPlugin } from '@wordpress/plugins';

/**
 * Internal dependencies
 */
import entityFields from './editor/entity-fields';
import SeoPanel from './editor/seo-panel';
import './editor.css';

/*
 * From WordPress 7.2 the plugin's settings are fields of the post, which the
 * editor shows among the post's own. The script module the editor imports
 * them from reads them here, see src/entity-fields.module.js.
 *
 * Earlier versions have no fields to register, so the settings are in a
 * modal of their own there.
 */
window.veryBasicSeoEntityFields = entityFields;

if ( ! window.veryBasicSeoEditor?.hasEntityFields ) {
	registerPlugin( 'very-basic-seo', {
		render: SeoPanel,
	} );
}
