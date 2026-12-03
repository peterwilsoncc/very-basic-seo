/**
 * A preview of the post as a Google search result.
 *
 * The preview is an approximation. Google publishes no specification for the
 * layout of a result, and serves its bot interstitial to an automated
 * browser, so the sizes in editor.css were read instead from the rendered
 * output of four SERP preview tools on 2026-12-03. The structure follows
 * screenshots of real results supplied by the plugin's author, which the
 * tools get wrong: the URL line keeps its scheme, and a mobile description
 * runs to three lines.
 *
 * The title and the description are cut to the width Google gives them,
 * measured with a canvas. See measure.js.
 *
 * Titles are not implemented, so the preview shows what WordPress outputs
 * today: the post title, the core title separator and the site name.
 */

/**
 * WordPress dependencies
 */
import { RadioControl } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { cutToWidth } from './measure';
import { getPostTypeRobots } from './robots';

/**
 * Get the devices the preview can be shown for.
 *
 * @return {Array<{label: string, value: string}>} The devices.
 */
function getDevices() {
	return [
		{ label: __( 'Mobile result', 'very-basic-seo' ), value: 'mobile' },
		{ label: __( 'Desktop result', 'very-basic-seo' ), value: 'desktop' },
	];
}

/**
 * Get a URL as Google displays it.
 *
 * Google keeps the scheme and the host, then shows the path as a breadcrumb.
 *
 * @param {string} url The URL.
 * @return {string} The URL as Google shows it, eg `https://example.com › blog`.
 */
export function getBreadcrumb( url ) {
	let parsed;

	try {
		parsed = new URL( url );
	} catch {
		return url;
	}

	const segments = parsed.pathname
		.split( '/' )
		.filter( ( segment ) => segment.length > 0 )
		.map( ( segment ) => decodeURIComponent( segment ) );

	return [ parsed.origin, ...segments ].join( ' › ' );
}

/**
 * The post as a Google search result.
 *
 * @param {Object} props          Component props.
 * @param {string} props.postType Post type name.
 * @param {string} props.robots   The post's robots setting.
 * @return {Element} The preview.
 */
export default function GooglePreview( { postType, robots } ) {
	const [ device, setDevice ] = useState( 'mobile' );
	const { title, excerpt, permalink, site } = useSelect( ( select ) => {
		const editor = select( editorStore );

		return {
			title: editor.getEditedPostAttribute( 'title' ),
			excerpt: editor.getEditedPostAttribute( 'excerpt' ),
			permalink: editor.getPermalink(),
			site: select( coreStore ).getEntityRecord( 'root', 'site' ),
		};
	}, [] );

	const siteName = site?.title || '';
	const url = permalink || site?.url || '';
	const isNoindex =
		robots === 'noindex' ||
		( ! robots && getPostTypeRobots( postType ) === 'noindex' );

	const fullTitle = [ title || __( '(no title)', 'very-basic-seo' ) ]
		.concat( siteName ? [ siteName ] : [] )
		.join( ' - ' );
	const description =
		excerpt ||
		__(
			'A description is generated from the content of this post.',
			'very-basic-seo'
		);

	// Cut as Google does, by the width of the text rather than its length.
	const shownTitle = useMemo(
		() => cutToWidth( fullTitle, 'title', device ),
		[ fullTitle, device ]
	);
	const shownDescription = useMemo(
		() => cutToWidth( description, 'description', device ),
		[ description, device ]
	);

	return (
		<div className="very-basic-seo-preview">
			<RadioControl
				className="very-basic-seo-preview__device"
				label={ __( 'Google preview', 'very-basic-seo' ) }
				selected={ device }
				options={ getDevices() }
				onChange={ setDevice }
			/>
			<div className={ `very-basic-seo-preview__result is-${ device }` }>
				<div className="very-basic-seo-preview__site">
					{ site?.site_icon_url ? (
						<img
							className="very-basic-seo-preview__favicon"
							src={ site.site_icon_url }
							alt=""
						/>
					) : (
						<span
							className="very-basic-seo-preview__favicon is-placeholder"
							aria-hidden="true"
						/>
					) }
					<span className="very-basic-seo-preview__names">
						<span className="very-basic-seo-preview__name">
							{ siteName }
						</span>
						<span className="very-basic-seo-preview__url">
							{ getBreadcrumb( url ) }
						</span>
					</span>
					<span
						className="very-basic-seo-preview__about"
						aria-hidden="true"
					>
						⋮
					</span>
				</div>
				<div
					className={ `very-basic-seo-preview__title${
						shownTitle.isCut ? ' is-cut' : ''
					}` }
				>
					{ shownTitle.text }
				</div>
				<div className="very-basic-seo-preview__description">
					{ shownDescription.text }
				</div>
			</div>
			{ /* Always rendered, so the fields below it do not move. */ }
			<p
				className={ `very-basic-seo-preview__noindex${
					isNoindex ? '' : ' is-hidden'
				}` }
			>
				{ __(
					'Hidden from search results: this is how the result would look if it were shown.',
					'very-basic-seo'
				) }
			</p>
		</div>
	);
}
