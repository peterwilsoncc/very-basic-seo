/**
 * The JavaScript half of the plugin's entity fields.
 *
 * From WordPress 7.2 the post settings sidebar is a form built from the
 * fields of the post type. The plugin registers each of its settings as a
 * field in PHP, see inc/fields.php, where the half of a field that is plain
 * data is declared: its label, its description and the options it offers.
 * The half that is JavaScript is here, keyed by the id of the field:
 *
 * - `getValue` and `setValue` read and write the setting in the post's
 *   `very_basic_seo` REST API field, which holds each as `{ raw, rendered }`.
 * - `Edit` is the control of a setting that needs one of its own: the
 *   templates, which show their placeholders as pills, and the images. The
 *   settings that are a choice use the form's own controls.
 * - `render` is the setting as the sidebar summarises it.
 *
 * A template is empty until the writer gives the post one of its own: the
 * field then shows what the post falls back to, in words, and how much of the
 * room Google gives it is only measured once there is something of the
 * writer's to measure.
 *
 * The first field of each group opens with the preview of what the group
 * comes to: the Google result above the search title, and the card a post
 * is shared as in place of its image.
 */

/**
 * WordPress dependencies
 */
import { MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import LengthIndicator from './length';
import { cutToWidth } from './measure';
import GooglePreview, { useEditedValues, useResultText } from './preview';
import { REST_FIELD } from './rest';
import {
	doesSiteDiscourageSearchIndexing,
	getPostRobots,
	getPostTypeRobots,
	setPostRobots,
} from './robots';
import {
	FacebookPreview,
	SocialTextControl,
	TwitterPreview,
	useSocialResult,
} from './social';
import TokenField from './token-field';

/**
 * Value of the option that leaves a setting on its default.
 *
 * A post stores nothing for a setting it leaves alone, which the form's own
 * controls would read as no choice at all. PHP's is `Fields\DEFAULT_VALUE`.
 *
 * @type {string}
 */
const DEFAULT_VALUE = 'default';

/**
 * The device the Google result is previewed on, and measured against.
 *
 * The sidebar has the room of a phone, so the result is shown as a phone
 * shows it.
 *
 * @type {string}
 */
const DEVICE = 'mobile';

/**
 * Get the raw value of one of a post's settings.
 *
 * @param {Object} item The post.
 * @param {string} key  Name of the setting.
 * @return {*} The raw value, undefined if the post has none.
 */
function getRaw( item, key ) {
	return item?.[ REST_FIELD ]?.[ key ]?.raw;
}

/**
 * Get the edit that writes one of a post's settings.
 *
 * The plugin's REST API field is written whole, so the other settings are
 * carried along as they are.
 *
 * @param {Object} item  The post.
 * @param {string} key   Name of the setting.
 * @param {*}      value The raw value written.
 * @return {Object} The edit.
 */
function setRaw( item, key, value ) {
	const seo = item?.[ REST_FIELD ] || {};

	return {
		[ REST_FIELD ]: { ...seo, [ key ]: { ...seo[ key ], raw: value } },
	};
}

/**
 * Get a post's settings as the previews read them.
 *
 * @param {Object} item The post.
 * @return {Object} The settings, keyed by setting name.
 */
function getValues( item ) {
	return {
		title: getRaw( item, 'title' ) || '',
		description: getRaw( item, 'description' ) || '',
		robots: getPostRobots( getRaw( item, 'robots' ) ),
		og_title: getRaw( item, 'og_title' ) || '',
		og_description: getRaw( item, 'og_description' ) || '',
		og_image: getRaw( item, 'og_image' ) || 0,
		twitter_card: getRaw( item, 'twitter_card' ) || '',
		twitter_title: getRaw( item, 'twitter_title' ) || '',
		twitter_description: getRaw( item, 'twitter_description' ) || '',
		twitter_image: getRaw( item, 'twitter_image' ) || 0,
	};
}

/**
 * What a post's settings come to: the search result and the shared cards.
 *
 * @param {Object} item The post.
 * @return {{values: Object, result: Object, social: Object, edited: Object}} The settings, their results, and the
 *                                                                          values of the post being edited.
 */
function useResults( item ) {
	const values = getValues( item );
	const result = useResultText(
		item?.type,
		values.title,
		values.description
	);
	const edited = useEditedValues();
	const social = useSocialResult( values, result, edited );

	return { values, result, social, edited };
}

/**
 * The parts of a field that holds a template or an image.
 *
 * @param {string} key   Name of the setting.
 * @param {*}      empty Value of a post without the setting.
 * @return {Object} The parts.
 */
function getValueParts( key, empty ) {
	return {
		getValue: ( { item } ) => getRaw( item, key ) || empty,
		setValue: ( { item, value } ) => setRaw( item, key, value ),
	};
}

/**
 * The parts of a field that is a choice with a default.
 *
 * @param {string} key Name of the setting.
 * @return {Object} The parts.
 */
function getChoiceParts( key ) {
	return {
		getValue: ( { item } ) => getRaw( item, key ) || DEFAULT_VALUE,
		setValue: ( { item, value } ) =>
			setRaw( item, key, DEFAULT_VALUE === value ? '' : value ),
	};
}

/**
 * Get the props the plugin's controls describe a setting with.
 *
 * @param {Object} field The field, as the form passes it.
 * @param {string} type  Type of the setting, for the controls that read it.
 * @return {Object} The setting.
 */
function getSetting( field, type ) {
	return { label: field.label, help: field.description, type };
}

/**
 * The search title, under the Google result it is part of.
 *
 * @param {Object}   props          Component props.
 * @param {Object}   props.data     The post.
 * @param {Object}   props.field    The field.
 * @param {Function} props.onChange Called with the edit to make.
 * @return {Element} The control.
 */
function TitleEdit( { data, field, onChange } ) {
	const { values, result, edited } = useResults( data );

	return (
		<div className="very-basic-seo-field">
			<GooglePreview
				postType={ data?.type }
				robots={ values.robots }
				result={ result }
				device={ DEVICE }
			/>
			<TokenField
				label={ field.label }
				placeholder={ result.title }
				value={ values.title }
				values={ edited }
				multiline={ false }
				focusOnOpen
				onChange={ ( value ) =>
					onChange( field.setValue( { item: data, value } ) )
				}
				indicator={
					<div className="very-basic-seo-field__length">
						{ !! values.title && (
							<LengthIndicator
								measured={ cutToWidth(
									result.title,
									'title',
									DEVICE
								) }
								label={ __(
									'Search title length',
									'very-basic-seo'
								) }
							/>
						) }
					</div>
				}
			/>
		</div>
	);
}

/**
 * The search description.
 *
 * @param {Object}   props          Component props.
 * @param {Object}   props.data     The post.
 * @param {Object}   props.field    The field.
 * @param {Function} props.onChange Called with the edit to make.
 * @return {Element} The control.
 */
function DescriptionEdit( { data, field, onChange } ) {
	const { values, result, edited } = useResults( data );

	return (
		<div className="very-basic-seo-field">
			<TokenField
				label={ field.label }
				placeholder={ result.description }
				value={ values.description }
				values={ edited }
				onChange={ ( value ) =>
					onChange( field.setValue( { item: data, value } ) )
				}
				indicator={
					<div className="very-basic-seo-field__length">
						{ !! values.description && (
							<LengthIndicator
								measured={ cutToWidth(
									result.description,
									'description',
									DEVICE
								) }
								label={ __(
									'Search description length',
									'very-basic-seo'
								) }
							/>
						) }
					</div>
				}
			/>
		</div>
	);
}

/**
 * Get the control of one of the sharing titles or descriptions.
 *
 * @param {string}                      type        Type of the setting: social-title or social-description.
 * @param {(results: Object) => string} getFallback Gets what the post is shared with without the setting.
 * @param {boolean}                     focusOnOpen Whether the field is the first of its row, which takes the
 *                                                  focus as the row opens.
 * @return {Function} The control.
 */
function getSocialTextEdit( type, getFallback, focusOnOpen = false ) {
	return function SocialTextEdit( { data, field, onChange } ) {
		const results = useResults( data );

		return (
			<div className="very-basic-seo-field">
				<SocialTextControl
					field={ getSetting( field, type ) }
					value={ field.getValue( { item: data } ) }
					fallback={ getFallback( results ) }
					values={ results.edited }
					focusOnOpen={ focusOnOpen }
					onChange={ ( value ) =>
						onChange( field.setValue( { item: data, value } ) )
					}
				/>
			</div>
		);
	};
}

/**
 * Get the control of one of the sharing images.
 *
 * The image is shown in the card it is shared in, so the card is the
 * field and the buttons that choose the image sit under it.
 *
 * @param {Function} Preview The preview of the card.
 * @return {Function} The control.
 */
function getSocialImageEdit( Preview ) {
	return function SocialImageEdit( { data, field, onChange } ) {
		const { social } = useResults( data );
		const value = field.getValue( { item: data } );
		const write = ( id ) =>
			onChange( field.setValue( { item: data, value: id } ) );

		return (
			<div className="very-basic-seo-field">
				<Preview
					result={ social }
					label={ __( 'Preview', 'very-basic-seo' ) }
				/>
				<MediaUploadCheck>
					<MediaUpload
						allowedTypes={ [ 'image' ] }
						value={ value || undefined }
						onSelect={ ( media ) => write( media?.id || 0 ) }
						render={ ( { open } ) => (
							<div className="very-basic-seo-field__actions">
								<Button
									variant="secondary"
									size="compact"
									onClick={ open }
								>
									{ value
										? __(
												'Replace image',
												'very-basic-seo'
											)
										: __(
												'Choose image',
												'very-basic-seo'
											) }
								</Button>
								{ !! value && (
									<Button
										variant="tertiary"
										size="compact"
										onClick={ () => write( 0 ) }
									>
										{ __( 'Remove', 'very-basic-seo' ) }
									</Button>
								) }
							</div>
						) }
					/>
				</MediaUploadCheck>
			</div>
		);
	};
}

/**
 * Whether a post is hidden from search results, in a word.
 *
 * The summary of the Search row, where the label of the option the post has
 * chosen would run to three lines.
 *
 * @param {Object} props      Component props.
 * @param {Object} props.item The post.
 * @return {string} The summary.
 */
function RobotsSummary( { item } ) {
	const robots = getPostRobots( getRaw( item, 'robots' ) );
	const isHidden =
		doesSiteDiscourageSearchIndexing() ||
		'noindex' === ( robots || getPostTypeRobots( item?.type ) );

	return isHidden
		? __( 'Hidden', 'very-basic-seo' )
		: __( 'Visible', 'very-basic-seo' );
}

/**
 * Whether a post is shared with settings of its own, in a word.
 *
 * The summary of the Social row.
 *
 * @param {Object} props      Component props.
 * @param {Object} props.item The post.
 * @return {string} The summary.
 */
function SocialSummary( { item } ) {
	const values = getValues( item );
	const isCustom = [
		'og_image',
		'og_title',
		'og_description',
		'twitter_card',
		'twitter_image',
		'twitter_title',
		'twitter_description',
	].some( ( key ) => !! values[ key ] );

	return isCustom
		? __( 'Custom', 'very-basic-seo' )
		: __( 'Default', 'very-basic-seo' );
}

/**
 * Get the summary of a setting: a line of what the post comes to.
 *
 * @param {(results: Object) => string} getText Gets the line.
 * @return {Function} The summary.
 */
function getSummary( getText ) {
	return function Summary( { item } ) {
		return getText( useResults( item ) );
	};
}

export default {
	very_basic_seo_title: {
		...getValueParts( 'title', '' ),
		Edit: TitleEdit,
		render: getSummary( ( { result } ) => result.title ),
	},
	very_basic_seo_description: {
		...getValueParts( 'description', '' ),
		Edit: DescriptionEdit,
		render: getSummary( ( { result } ) => result.description ),
	},
	very_basic_seo_robots: {
		getValue: ( { item } ) =>
			getPostRobots( getRaw( item, 'robots' ) ) || DEFAULT_VALUE,
		setValue: ( { item, value } ) =>
			setRaw(
				item,
				'robots',
				setPostRobots(
					getRaw( item, 'robots' ),
					DEFAULT_VALUE === value ? '' : value
				)
			),
		render: RobotsSummary,
	},
	very_basic_seo_og_image: {
		...getValueParts( 'og_image', 0 ),
		Edit: getSocialImageEdit( FacebookPreview ),
		render: SocialSummary,
	},
	very_basic_seo_og_title: {
		...getValueParts( 'og_title', '' ),
		Edit: getSocialTextEdit(
			'social-title',
			( { result } ) => result.title,
			true
		),
		render: getSummary( ( { social } ) => social.og.title ),
	},
	very_basic_seo_og_description: {
		...getValueParts( 'og_description', '' ),
		Edit: getSocialTextEdit(
			'social-description',
			( { result } ) => result.description
		),
		render: getSummary( ( { social } ) => social.og.description ),
	},
	very_basic_seo_twitter_card: getChoiceParts( 'twitter_card' ),
	very_basic_seo_twitter_image: {
		...getValueParts( 'twitter_image', 0 ),
		Edit: getSocialImageEdit( TwitterPreview ),
	},
	very_basic_seo_twitter_title: {
		...getValueParts( 'twitter_title', '' ),
		Edit: getSocialTextEdit(
			'social-title',
			( { social } ) => social.og.title
		),
		render: getSummary( ( { social } ) => social.card.title ),
	},
	very_basic_seo_twitter_description: {
		...getValueParts( 'twitter_description', '' ),
		Edit: getSocialTextEdit(
			'social-description',
			( { social } ) => social.og.description
		),
		render: getSummary( ( { social } ) => social.card.description ),
	},
	very_basic_seo_schema_type: getChoiceParts( 'schema_type' ),
};
