/**
 * A form's preview of a page as a Google search result.
 *
 * A template says little about the title it makes. The preview resolves the
 * title and the description of a card for one page of the site, eg the latest
 * post of a post type, and shows them as the result a search engine would:
 * the block editor's own preview, see src/editor/search-result.jsx.
 *
 * It reads the settings as they are edited, so it follows a template as it
 * is written, and the separator as it is chosen on the General tab.
 */

/**
 * WordPress dependencies
 */
import { BaseControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { replaceValues } from '../../../src/editor/placeholders';
import SearchResult from '../../../src/editor/search-result.jsx';
import { config } from '../config';

/**
 * Token of the separator, whose value is a setting of the page.
 *
 * @type {string}
 */
const SEPARATOR = '%%sep%%';

/**
 * Get the control previewing a card of a form.
 *
 * Made once for each card: a form reads a control as a component.
 *
 * @param {Object}                                                 args                  Preview arguments.
 * @param {Object}                                                 args.sample           The page previewed: its `label`, `url` and the `values` of its placeholders.
 * @param {(item: Object) => {title: string, description: string}} args.getTemplates     Gets the templates of the card from the settings.
 * @param {(item: Object) => boolean}                              args.isHidden         Optional. Whether the settings hide the page from search engines.
 * @param {string}                                                 args.emptyDescription Optional. The description the page has when its template comes to nothing.
 * @return {(props: Object) => Element} The control.
 */
export function getPreviewControl( {
	sample,
	getTemplates,
	isHidden = () => false,
	emptyDescription,
} ) {
	return function PreviewControl( { data } ) {
		const values = {
			...sample.values,
			[ SEPARATOR ]: data.title_separator ?? sample.values[ SEPARATOR ],
		};
		const templates = getTemplates( data );

		let help = sample.label
			? sprintf(
					/* translators: %s: Name of a page of the site, eg the title of a post. */
					__(
						'How “%s” would appear in search results.',
						'very-basic-seo'
					),
					sample.label
				)
			: __(
					'How the front page would appear in search results.',
					'very-basic-seo'
				);

		if ( isHidden( data ) ) {
			help = sample.label
				? sprintf(
						/* translators: %s: Name of a page of the site, eg the title of a post. */
						__(
							'Hidden from search results: this is how “%s” would appear if it were shown.',
							'very-basic-seo'
						),
						sample.label
					)
				: __(
						'Hidden from search results: this is how the page would appear if it were shown.',
						'very-basic-seo'
					);
		}

		return (
			<BaseControl
				className="very-basic-seo-preview"
				help={ help }
				__nextHasNoMarginBottom
			>
				<BaseControl.VisualLabel>
					{ __( 'Google preview', 'very-basic-seo' ) }
				</BaseControl.VisualLabel>
				<SearchResult
					siteName={ config.site.name }
					iconUrl={ config.site.iconUrl }
					url={ sample.url }
					title={
						replaceValues( templates.title, values, '' ) ||
						config.site.name
					}
					description={
						replaceValues( templates.description, values, '' ) ||
						emptyDescription ||
						__(
							'No description: a search engine writes its own from the page.',
							'very-basic-seo'
						)
					}
				/>
			</BaseControl>
		);
	};
}
