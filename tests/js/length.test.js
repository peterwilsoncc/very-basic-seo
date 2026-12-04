/**
 * Test how much of the room Google gives a description it uses.
 *
 * The measuring itself is a canvas's, which is not available here: these are
 * the sums done on what it measured, which is where the bar could mislead.
 */

/**
 * External dependencies
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import { getLength } from '../../src/editor/measure';

describe( 'getLength', () => {
	it.each( [
		[ 'empty', { width: 0, budget: 990, isCut: false }, 0, false ],
		[
			'half of the room',
			{ width: 495, budget: 990, isCut: false },
			50,
			false,
		],
		[
			'all of the room',
			{ width: 990, budget: 990, isCut: false },
			100,
			false,
		],
		[
			'over the room',
			{ width: 1200, budget: 990, isCut: true },
			100,
			true,
		],
		[ 'rounded', { width: 331, budget: 990, isCut: false }, 33, false ],
	] )( '%s', ( name, measured, used, isCut ) => {
		expect( getLength( measured ) ).toEqual( {
			used,
			isCut,
			isMeasured: true,
		} );
	} );

	it( 'caps the bar at full rather than overflowing it', () => {
		expect(
			getLength( { width: 99999, budget: 780, isCut: true } ).used
		).toBe( 100 );
	} );

	it.each( [
		[ 'no budget', { width: 400, budget: 0, isCut: false } ],
		[ 'nothing measured', undefined ],
		[ 'an empty measurement', {} ],
	] )( 'reports %s as unmeasured', ( name, measured ) => {
		expect( getLength( measured ) ).toEqual( {
			used: 0,
			isCut: false,
			isMeasured: false,
		} );
	} );
} );
