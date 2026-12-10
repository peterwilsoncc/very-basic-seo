/**
 * Test the values a post is shared with.
 *
 * The editor resolves the chains PHP resolves, so the previews show what a
 * network would show. PHP's chains are in `inc/social/namespace.php`, and their tests
 * are in `Test_Social`.
 */

/**
 * External dependencies
 */
import { afterEach, beforeAll, describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import {
	getCardHost,
	getCardType,
	getCardTypes,
	getDefaultCardType,
	getDefaultImage,
	getImageSize,
	getImageUrl,
	getPostTypeImage,
	getSharedImage,
	getSharedValue,
} from '../../src/editor/result-social';

describe( 'the values a post is shared with', () => {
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
	 * @param {Object} data The globals, merged over the ones every test has.
	 */
	function setGlobals( data = {} ) {
		window.veryBasicSeoEditor = {
			separator: '-',
			cardType: 'summary',
			cardTypes: {
				summary: 'Summary',
				summary_large_image: 'Summary with large image',
			},
			defaultImage: '',
			postTypeShareImages: {},
			imageSize: 'very_basic_seo_share',
			placeholders: {
				'%%title%%': 'A saved post',
				'%%sep%%': '-',
				'%%sitename%%': 'A site',
				'%%page%%': '',
			},
			...data,
		};
	}

	it( 'shares a post as a summary without the globals', () => {
		expect( getDefaultCardType() ).toBe( 'summary' );
		expect( getCardTypes() ).toEqual( {} );
		expect( getDefaultImage() ).toBe( '' );
		expect( getPostTypeImage( 'post' ) ).toBe( '' );
	} );

	it( 'reads the share image of a post type', () => {
		setGlobals( {
			postTypeShareImages: { post: 'https://example.com/post-type.jpg' },
		} );

		expect( getPostTypeImage( 'post' ) ).toBe(
			'https://example.com/post-type.jpg'
		);
	} );

	it( 'shares no post type image for a post type without one', () => {
		setGlobals( {
			postTypeShareImages: { post: 'https://example.com/post-type.jpg' },
		} );

		expect( getPostTypeImage( 'page' ) ).toBe( '' );
	} );

	it( 'shares the post type image before the default image', () => {
		expect(
			getSharedImage( [
				'',
				'',
				'https://example.com/post-type.jpg',
				'https://example.com/default.jpg',
			] )
		).toBe( 'https://example.com/post-type.jpg' );
	} );

	it( 'reads the card of the settings', () => {
		setGlobals( { cardType: 'summary_large_image' } );

		expect( getDefaultCardType() ).toBe( 'summary_large_image' );
	} );

	it( 'shares a post as the card of the settings when it chooses none', () => {
		setGlobals( { cardType: 'summary_large_image' } );

		expect( getCardType( '' ) ).toBe( 'summary_large_image' );
	} );

	it( 'shares a post as the card it chooses', () => {
		setGlobals( { cardType: 'summary_large_image' } );

		expect( getCardType( 'summary' ) ).toBe( 'summary' );
	} );

	it( 'resolves a template of the post', () => {
		setGlobals();

		expect(
			getSharedValue(
				'Shared: %%title%%',
				{ '%%title%%': 'A post being written' },
				'The title of the page'
			)
		).toBe( 'Shared: A post being written' );
	} );

	it( 'falls back without a template', () => {
		setGlobals();

		expect( getSharedValue( '', {}, 'The title of the page' ) ).toBe(
			'The title of the page'
		);
	} );

	it( 'falls back when a template is replaced by nothing', () => {
		setGlobals();

		expect(
			getSharedValue( '%%page%%', {}, 'The title of the page' )
		).toBe( 'The title of the page' );
	} );

	it( 'shares the first image of the chain', () => {
		expect(
			getSharedImage( [
				'',
				'https://example.com/featured.jpg',
				'https://example.com/default.jpg',
			] )
		).toBe( 'https://example.com/featured.jpg' );
	} );

	it( 'shares no image when the chain has none', () => {
		expect( getSharedImage( [ '', '', undefined ] ) ).toBe( '' );
	} );

	it( 'shares an image at the size PHP renders it at', () => {
		setGlobals();

		expect( getImageSize() ).toBe( 'very_basic_seo_share' );
		expect(
			getImageUrl( {
				source_url: 'https://example.com/image.jpg',
				media_details: {
					sizes: {
						very_basic_seo_share: {
							source_url:
								'https://example.com/image-1200x630.jpg',
						},
					},
				},
			} )
		).toBe( 'https://example.com/image-1200x630.jpg' );
	} );

	it( 'shares an image at the size it was uploaded without the share size', () => {
		setGlobals();

		expect(
			getImageUrl( {
				source_url: 'https://example.com/image.jpg',
				media_details: { sizes: { thumbnail: {} } },
			} )
		).toBe( 'https://example.com/image.jpg' );
	} );

	it( 'has no URL without an image', () => {
		setGlobals();

		expect( getImageUrl( undefined ) ).toBe( '' );
	} );

	it( 'shows the host of a URL beside a card', () => {
		expect( getCardHost( 'https://www.example.com/a-post/' ) ).toBe(
			'EXAMPLE.COM'
		);
	} );

	it( 'shows no host for a URL it can not read', () => {
		expect( getCardHost( 'not a URL' ) ).toBe( '' );
	} );
} );
