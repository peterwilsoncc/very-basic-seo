/**
 * Test the title a post is given in the editor.
 *
 * The editor resolves the title templates PHP resolves, so the preview and
 * the length indicator show the title the post will be rendered with. PHP's
 * chain is in `Titles\get_singular_title()`, and its tests are in
 * `Test_Titles`.
 */

/**
 * External dependencies
 */
import { afterEach, beforeAll, describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import {
	getPostTypeTitle,
	getTemplateTitle,
} from '../../src/editor/result-title';

describe( 'the title of a result', () => {
	/*
	 * The module reads the browser's window. Standing one up here keeps the
	 * tests to Node, with no need for a DOM.
	 */
	beforeAll( () => {
		globalThis.window = globalThis.window ?? {};
	} );

	afterEach( () => {
		delete window.veryBasicSeoEditor;
	} );

	/**
	 * Stand up the globals PHP passes the editor.
	 *
	 * @param {Object} titles The title template of each post type, keyed by post type.
	 */
	function setGlobals( titles ) {
		window.veryBasicSeoEditor = {
			separator: '-',
			postTypeTitles: titles,
			placeholders: {
				'%%title%%': 'A saved post',
				'%%sep%%': '-',
				'%%sitename%%': 'A site',
				'%%page%%': '',
			},
		};
	}

	it( 'has no post type title without the globals', () => {
		expect( getPostTypeTitle( 'post' ) ).toBe( '' );
	} );

	it( 'reads the post type title PHP passes', () => {
		setGlobals( { post: '%%title%% %%sep%% %%sitename%%' } );

		expect( getPostTypeTitle( 'post' ) ).toBe(
			'%%title%% %%sep%% %%sitename%%'
		);
	} );

	it( 'has no title for a post type PHP did not pass', () => {
		setGlobals( { post: '%%title%%' } );

		expect( getPostTypeTitle( 'vbs_unknown' ) ).toBe( '' );
	} );

	it( 'uses the post type template when the post has none', () => {
		setGlobals( { post: '%%title%% %%sep%% %%sitename%%' } );

		expect( getTemplateTitle( '', 'post' ) ).toBe(
			'A saved post - A site'
		);
	} );

	it( 'uses the post template before the post type template', () => {
		setGlobals( { post: '%%title%% %%sep%% %%sitename%%' } );

		expect( getTemplateTitle( 'The SEO title', 'post' ) ).toBe(
			'The SEO title'
		);
	} );

	it( 'replaces the title being edited', () => {
		setGlobals( { post: '%%title%% %%sep%% %%sitename%%' } );

		expect(
			getTemplateTitle( '', 'post', {
				'%%title%%': 'A post being written',
			} )
		).toBe( 'A post being written - A site' );
	} );

	it( 'drops the separator of a placeholder with no value', () => {
		setGlobals( {
			post: '%%title%% %%sep%% %%page%% %%sep%% %%sitename%%',
		} );

		expect( getTemplateTitle( '', 'post' ) ).toBe(
			'A saved post - A site'
		);
	} );

	it( 'falls back to the post type title when the post template is empty', () => {
		setGlobals( { post: '%%title%%' } );

		expect( getTemplateTitle( '%%page%%', 'post' ) ).toBe( 'A saved post' );
	} );

	it( 'has no title when neither template has one', () => {
		setGlobals( { post: '%%page%%' } );

		expect( getTemplateTitle( '', 'post' ) ).toBe( '' );
	} );

	it( 'has no title without a template of either kind', () => {
		setGlobals( {} );

		expect( getTemplateTitle( '', 'post' ) ).toBe( '' );
	} );
} );
