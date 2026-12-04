/**
 * Test showing the `%%placeholder%%` tokens of a template as pills.
 *
 * The parts that touch the document are not tested here: this covers
 * splitting a template into its tokens and joining it back together, which is
 * where a template could be changed by being shown.
 */

/**
 * External dependencies
 */
import { afterEach, beforeAll, describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import {
	BOUNDARY,
	getPlaceholders,
	getTokenLabels,
	joinParts,
	splitTemplate,
} from '../../src/editor/tokenizer';

const LABELS = {
	'%%title%%': 'Title',
	'%%sep%%': 'Separator',
	'%%sitename%%': 'Site title',
};

describe( 'splitTemplate', () => {
	it( 'splits a template into its text and its tokens', () => {
		expect( splitTemplate( 'Read %%title%% now', LABELS ) ).toEqual( [
			{ isToken: false, value: 'Read ', label: 'Read ' },
			{ isToken: true, value: '%%title%%', label: 'Title' },
			{ isToken: false, value: ' now', label: ' now' },
		] );
	} );

	it( 'keeps a token the field does not offer as text', () => {
		expect( splitTemplate( '%%term_title%%', LABELS ) ).toEqual( [
			{
				isToken: false,
				value: '%%term_title%%',
				label: '%%term_title%%',
			},
		] );
	} );

	it( 'matches a token whatever its case', () => {
		expect( splitTemplate( '%%TITLE%%', LABELS )[ 0 ] ).toEqual( {
			isToken: true,
			value: '%%TITLE%%',
			label: 'Title',
		} );
	} );

	it( 'has no parts for an empty template', () => {
		expect( splitTemplate( '', LABELS ) ).toEqual( [] );
	} );

	it( 'keeps neighbouring tokens apart', () => {
		expect( splitTemplate( '%%title%%%%sep%%', LABELS ) ).toEqual( [
			{ isToken: true, value: '%%title%%', label: 'Title' },
			{ isToken: true, value: '%%sep%%', label: 'Separator' },
		] );
	} );
} );

describe( 'joinParts', () => {
	it( 'joins text and tokens back into a template', () => {
		expect(
			joinParts( [
				{ isToken: false, value: 'Read ' },
				{ isToken: true, value: '%%title%%' },
				{ isToken: false, value: ' now' },
			] )
		).toBe( 'Read %%title%% now' );
	} );

	it( 'drops the boundaries either side of a pill', () => {
		expect(
			joinParts( [
				{ isToken: false, value: BOUNDARY },
				{ isToken: true, value: '%%title%%' },
				{ isToken: false, value: BOUNDARY },
			] )
		).toBe( '%%title%%' );
	} );

	/*
	 * Nothing is added. Keeping a token apart from the text beside it is the
	 * job of whatever adds it: a template that ends `%%sitename%%.` would
	 * otherwise gain a space before the full stop every time it was edited.
	 */
	it( 'adds no space between a token and the text before it', () => {
		expect(
			joinParts( [
				{ isToken: false, value: 'Read' },
				{ isToken: true, value: '%%title%%' },
			] )
		).toBe( 'Read%%title%%' );
	} );

	it( 'adds no space between a token and the text after it', () => {
		expect(
			joinParts( [
				{ isToken: true, value: '%%sitename%%' },
				{ isToken: false, value: '.' },
			] )
		).toBe( '%%sitename%%.' );
	} );

	it( 'adds no space between neighbouring tokens', () => {
		expect(
			joinParts( [
				{ isToken: true, value: '%%title%%' },
				{ isToken: true, value: '%%sep%%' },
			] )
		).toBe( '%%title%%%%sep%%' );
	} );

	it( 'keeps the spaces that are there', () => {
		expect(
			joinParts( [
				{ isToken: false, value: 'Read ' },
				{ isToken: true, value: '%%title%%' },
				{ isToken: false, value: ' now' },
			] )
		).toBe( 'Read %%title%% now' );
	} );

	it( 'keeps a new line between a token and the text after it', () => {
		expect(
			joinParts( [
				{ isToken: true, value: '%%title%%' },
				{ isToken: false, value: '\nnow' },
			] )
		).toBe( '%%title%%\nnow' );
	} );

	it( 'has no template for no parts', () => {
		expect( joinParts( [] ) ).toBe( '' );
	} );
} );

describe( 'a template shown and read back', () => {
	it.each( [
		'Read %%title%% on %%sitename%%.',
		'%%title%% %%sep%% %%sitename%%',
		'%%title%%',
		'No tokens at all.',
		'Two\nlines of %%title%%.',
		'%%sitename%%.',
		'%%title%%%%sep%%',
	] )( 'is unchanged: %s', ( template ) => {
		const parts = splitTemplate( template, LABELS ).flatMap( ( part ) =>
			part.isToken
				? [
						{ isToken: false, value: BOUNDARY },
						part,
						{ isToken: false, value: BOUNDARY },
					]
				: [ part ]
		);

		expect( joinParts( parts ) ).toBe( template );
	} );
} );

describe( 'the placeholders PHP passes', () => {
	beforeAll( () => {
		globalThis.window = globalThis.window ?? {};
	} );

	afterEach( () => {
		delete window.veryBasicSeoEditor;
	} );

	it( 'has none without them', () => {
		expect( getPlaceholders() ).toEqual( [] );
		expect( getTokenLabels() ).toEqual( {} );
	} );

	it( 'keeps the order PHP offers them in', () => {
		window.veryBasicSeoEditor = {
			placeholderLabels: [
				{ token: '%%sitename%%', label: 'Site title' },
				{ token: '%%title%%', label: 'Title' },
			],
		};

		expect( getPlaceholders().map( ( { token } ) => token ) ).toEqual( [
			'%%sitename%%',
			'%%title%%',
		] );
		expect( getTokenLabels() ).toEqual( {
			'%%sitename%%': 'Site title',
			'%%title%%': 'Title',
		} );
	} );
} );
