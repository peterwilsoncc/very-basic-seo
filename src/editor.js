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
import SeoPanel from './editor/seo-panel';
import './editor.css';

registerPlugin( 'very-basic-seo', {
	render: SeoPanel,
} );
