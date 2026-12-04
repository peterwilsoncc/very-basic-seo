/**
 * Test replacing the `%%placeholder%%` tokens of a template.
 *
 * The cases are the ones PHP is tested against, so the two implementations
 * can not drift apart. PHP's test is
 * `Test_Placeholders::test_shared_replacements()`.
 */

/**
 * External dependencies
 */
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import cases from '../fixtures/placeholder-replacements.json';

/**
 * Internal dependencies
 */
import {
	getSeparator,
	getValues,
	replace,
	replaceValues,
	tidy,
} from '../../src/editor/placeholders';

describe( 'replaceValues', () => {
	it.each( cases.map( ( testCase ) => [ testCase.name, testCase ] ) )(
		'%s',
		( name, { template, values, separator, expected } ) => {
			expect( replaceValues( template, values, separator ) ).toBe(
				expected
			);
		}
	);

	it( 'runs the cases PHP is tested against', () => {
		expect( cases.length ).toBeGreaterThan( 0 );
	} );

	it.each( [
		[ 'null', null ],
		[ 'undefined', undefined ],
		[ 'a number', 42 ],
		[ 'an array', [ '%%title%%' ] ],
	] )( 'has no description for %s', ( name, template ) => {
		expect( replaceValues( template, {}, '-' ) ).toBe( '' );
	} );
} );

describe( 'tidy', () => {
	it( 'collapses whitespace', () => {
		expect( tidy( ' A \t post \n\n here ', '-' ) ).toBe( 'A post here' );
	} );

	it( 'leaves a separator in the middle alone', () => {
		expect( tidy( 'A post - A site', '-' ) ).toBe( 'A post - A site' );
	} );
} );

describe( 'the editor globals', () => {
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

	it( 'has no separator and no values without them', () => {
		expect( getSeparator() ).toBe( '' );
		expect( getValues() ).toEqual( {} );
	} );

	it( 'reads the separator and the values PHP passes', () => {
		window.veryBasicSeoEditor = {
			separator: '|',
			placeholders: { '%%title%%': 'A saved post' },
		};

		expect( getSeparator() ).toBe( '|' );
		expect( getValues() ).toEqual( { '%%title%%': 'A saved post' } );
	} );

	it( 'replaces a value with the one being edited', () => {
		window.veryBasicSeoEditor = {
			separator: '-',
			placeholders: {
				'%%title%%': 'A saved post',
				'%%sep%%': '-',
				'%%sitename%%': 'A site',
			},
		};

		expect(
			replace( '%%title%% %%sep%% %%sitename%%', {
				'%%title%%': 'A post being written',
			} )
		).toBe( 'A post being written - A site' );
	} );
} );
