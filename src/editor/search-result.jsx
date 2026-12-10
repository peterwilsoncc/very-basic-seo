/**
 * A page as a Google search result.
 *
 * The result alone: whose page it is, and what its title and description
 * come to, is for whatever shows it to say. The block editor shows the post
 * being written, see preview.js, and the settings page shows what its
 * templates come to for a page of the site.
 *
 * The two are built by different tools: the file is a `.jsx` one because
 * `@wordpress/build`, which builds the settings page, only reads JSX from
 * those, and the result imports its own stylesheet so each build carries it.
 *
 * The title and the description are cut to the width Google gives them,
 * measured with a canvas. See measure.js.
 */

/**
 * WordPress dependencies
 */
import { useMemo } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { cutToWidth } from './measure';
import './search-result.css';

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
 * A page as a Google search result.
 *
 * @param {Object} props             Component props.
 * @param {string} props.siteName    Name of the site.
 * @param {string} props.iconUrl     URL of the site's icon, empty if it has none.
 * @param {string} props.url         URL of the page.
 * @param {string} props.title       Title of the page.
 * @param {string} props.description Description of the page.
 * @param {string} props.device      The device the result is shown on: `desktop` or `mobile`.
 * @return {Element} The result.
 */
export default function SearchResult( {
	siteName,
	iconUrl,
	url,
	title,
	description,
	device = 'desktop',
} ) {
	// Cut as Google does, by the width of the text rather than its length.
	const shownTitle = useMemo(
		() => cutToWidth( title, 'title', device ),
		[ title, device ]
	);
	const shownDescription = useMemo(
		() => cutToWidth( description, 'description', device ),
		[ description, device ]
	);

	return (
		<div className={ `very-basic-seo-preview__result is-${ device }` }>
			<div className="very-basic-seo-preview__site">
				{ iconUrl ? (
					<img
						className="very-basic-seo-preview__favicon"
						src={ iconUrl }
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
	);
}
