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
	SOURCE,
	TARGET,
	getPlaceholders,
	getTokenLabels,
	joinParts,
	moveToken,
	removeToken,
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

describe( 'moveToken', () => {
	it( 'moves a token to the start of a template', () => {
		expect(
			moveToken(
				`${ TARGET }%%title%% %%sep%% ${ SOURCE }`,
				'%%sitename%%'
			)
		).toEqual( {
			template: '%%sitename%% %%title%% %%sep%%',
			end: 12,
		} );
	} );

	it( 'moves a token to the end of a template', () => {
		expect(
			moveToken(
				`${ SOURCE } %%sep%% %%sitename%%${ TARGET }`,
				'%%title%%'
			)
		).toEqual( {
			template: '%%sep%% %%sitename%% %%title%%',
			end: 30,
		} );
	} );

	it( 'leaves one space where the token was', () => {
		expect(
			moveToken(
				`%%title%% ${ SOURCE } %%sitename%%${ TARGET }`,
				'%%sep%%'
			).template
		).toBe( '%%title%% %%sitename%% %%sep%%' );
	} );

	it( 'keeps the token a word of its own where it lands', () => {
		expect(
			moveToken( `Read${ TARGET }more ${ SOURCE }`, '%%title%%' ).template
		).toBe( 'Read %%title%% more' );
	} );

	it( 'keeps the line a token is moved from', () => {
		expect(
			moveToken( `${ TARGET }One\n${ SOURCE }\nThree`, '%%title%%' )
				.template
		).toBe( '%%title%% One\n\nThree' );
	} );

	it( 'moves nothing when the token is put down beside itself', () => {
		expect(
			moveToken( `%%title%% ${ SOURCE } ${ TARGET }%%sep%%`, '%%x%%' )
		).toBeNull();
		expect(
			moveToken( `%%title%%${ TARGET } ${ SOURCE } %%sep%%`, '%%x%%' )
		).toBeNull();
	} );

	it( 'moves nothing without both places', () => {
		expect( moveToken( `%%title%% ${ SOURCE }`, '%%x%%' ) ).toBeNull();
	} );
} );

describe( 'removeToken', () => {
	it( 'removes a token with the space after it', () => {
		expect( removeToken( `%%title%% ${ SOURCE } %%sitename%%` ) ).toEqual( {
			template: '%%title%% %%sitename%%',
			offset: 10,
		} );
	} );

	it( 'removes the last token with the space before it', () => {
		expect( removeToken( `%%title%% %%sep%% ${ SOURCE }` ) ).toEqual( {
			template: '%%title%% %%sep%%',
			offset: 17,
		} );
	} );

	it( 'removes the first token with the space after it', () => {
		expect( removeToken( `${ SOURCE } %%sep%%` ) ).toEqual( {
			template: '%%sep%%',
			offset: 0,
		} );
	} );

	it( 'leaves the text a token stood against as it is', () => {
		expect( removeToken( `Read${ SOURCE }, then go` ) ).toEqual( {
			template: 'Read, then go',
			offset: 4,
		} );
	} );

	it( 'removes nothing when no place is marked', () => {
		expect( removeToken( '%%title%%' ) ).toBeNull();
	} );
} );
