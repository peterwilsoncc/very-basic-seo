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
 * The title follows PHP: the post's own title, then the post type's title.
 * A post with neither is left to WordPress, which builds a title of its own,
 * and the preview shows what that comes to: the post's title, a separator and
 * the site's name.
 *
 * The description follows PHP: the post's own description, then its excerpt,
 * then the post type's description, then the description generated from its
 * content. The descriptions are templates, so their placeholders are replaced
 * here as PHP replaces them. See placeholders.js.
 *
 * The generated description is made by PHP and read from the post's REST
 * response, so it is as fresh as the last request the editor made: it catches
 * up on a save or an autosave, and is stale in between.
 */

/**
 * WordPress dependencies
 */
import { RadioControl } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { getPostTypeDescription } from './description';
import { cutToWidth } from './measure';
import { replace } from './placeholders';
import { getTemplateTitle } from './result-title';
import { getPostTypeRobots, doesSiteDiscourageSearchIndexing } from './robots';
import { REST_FIELD } from './rest';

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
 * The values of the post being edited, keyed by placeholder token.
 *
 * The rest of the values are PHP's, as they were when the editor was loaded.
 * The title and the excerpt are the post's own, so they are read from the
 * editor as they are written. The generated excerpt is made by PHP and read
 * from the post's REST response, so it is as fresh as the last request the
 * editor made.
 *
 * @return {Object} The values, keyed by token.
 */
export function useEditedValues() {
	const { postTitle, excerpt, generatedExcerpt } = useSelect( ( select ) => {
		const editor = select( editorStore );

		return {
			postTitle: editor.getEditedPostAttribute( 'title' ),
			excerpt: editor.getEditedPostAttribute( 'excerpt' ),
			generatedExcerpt:
				editor.getCurrentPost()?.[ REST_FIELD ]?.generated_excerpt,
		};
	}, [] );

	return useMemo(
		() => ( {
			'%%title%%': postTitle || '',
			'%%excerpt%%': excerpt?.trim() || generatedExcerpt || '',
		} ),
		[ postTitle, excerpt, generatedExcerpt ]
	);
}

/**
 * The text a result shows, before it is cut to the room it is given.
 *
 * The description follows PHP's order: the post's own description, then its
 * excerpt, then the post type's description, then the description generated
 * from its content. The preview and the length indicator under the field both
 * read it from here, so the two always describe the same result.
 *
 * @param {string} postType    Post type name.
 * @param {string} title       The post's title template.
 * @param {string} description The post's description template.
 * @return {{title: string, description: string}} The result's text.
 */
export function useResultText( postType, title, description ) {
	const { postTitle, excerpt, generatedExcerpt, site } = useSelect(
		( select ) => {
			const editor = select( editorStore );

			return {
				postTitle: editor.getEditedPostAttribute( 'title' ),
				excerpt: editor.getEditedPostAttribute( 'excerpt' ),
				generatedExcerpt:
					editor.getCurrentPost()?.[ REST_FIELD ]?.generated_excerpt,
				site: select( coreStore ).getEntityRecord( 'root', 'site' ),
			};
		},
		[]
	);

	const siteName = site?.title || '';
	const edited = useEditedValues();

	return useMemo( () => {
		/*
		 * The title WordPress builds for a post the plugin has no template
		 * for, which is the title such a post is rendered with.
		 */
		const wordPressTitle = [
			postTitle || __( '(no title)', 'very-basic-seo' ),
		]
			.concat( siteName ? [ siteName ] : [] )
			.join( ' - ' );

		return {
			title:
				getTemplateTitle( title, postType, edited ) || wordPressTitle,
			description:
				replace( description, edited ) ||
				excerpt?.trim() ||
				replace( getPostTypeDescription( postType ), edited ) ||
				generatedExcerpt?.trim() ||
				__(
					'A description is generated from the content of this post.',
					'very-basic-seo'
				),
		};
	}, [
		postType,
		title,
		description,
		postTitle,
		excerpt,
		generatedExcerpt,
		siteName,
		edited,
	] );
}

/**
 * The post as a Google search result.
 *
 * @param {Object}                  props                Component props.
 * @param {string}                  props.postType       Post type name.
 * @param {string}                  props.robots         The post's robots setting.
 * @param {Object}                  props.result         The result's text, from useResultText().
 * @param {string}                  props.device         The device the result is shown on.
 * @param {(value: string) => void} props.onChangeDevice Called with the device chosen.
 * @return {Element} The preview.
 */
export default function GooglePreview( {
	postType,
	robots,
	result,
	device,
	onChangeDevice,
} ) {
	const { permalink, site } = useSelect( ( select ) => {
		return {
			permalink: select( editorStore ).getPermalink(),
			site: select( coreStore ).getEntityRecord( 'root', 'site' ),
		};
	}, [] );

	const siteName = site?.title || '';
	const url = permalink || site?.url || '';
	const isPostNoindex =
		robots === 'noindex' ||
		( ! robots && getPostTypeRobots( postType ) === 'noindex' );
	const isDiscouraged = doesSiteDiscourageSearchIndexing();
	const isNoindex = isDiscouraged || isPostNoindex;

	/*
	 * A page set to be indexed on a site discouraging search engines is only
	 * hidden while the site is: say so, rather than name a setting the post
	 * does not have.
	 */
	const noindexNotice =
		isDiscouraged && ! isPostNoindex
			? __(
					'This site is discouraging search engines: this is how the result will look once they are permitted to index the site.',
					'very-basic-seo'
				)
			: __(
					'Hidden from search results: this is how the result would look if it were shown.',
					'very-basic-seo'
				);

	// Cut as Google does, by the width of the text rather than its length.
	const shownTitle = useMemo(
		() => cutToWidth( result.title, 'title', device ),
		[ result.title, device ]
	);
	const shownDescription = useMemo(
		() => cutToWidth( result.description, 'description', device ),
		[ result.description, device ]
	);

	return (
		<div className="very-basic-seo-preview">
			<RadioControl
				className="very-basic-seo-preview__device"
				label={ __( 'Google preview', 'very-basic-seo' ) }
				selected={ device }
				options={ getDevices() }
				onChange={ onChangeDevice }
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
				{ noindexNotice }
			</p>
		</div>
	);
}
