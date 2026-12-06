/**
 * The post's Very Basic SEO settings, in a modal.
 *
 * The tabs cover the plugin's planned per post settings as well as the ones
 * it implements. Settings that are not implemented are shown disabled and
 * flagged in red, so the modal reads as a checklist of what is to come.
 *
 * Each tab opens with a preview of the post as the service shows it: a Google
 * result on the SEO tab, and the card each network builds on the Facebook and
 * Twitter tabs. The previews read the same values as the fields under them,
 * so what a field falls back to is what the preview shows.
 */

/**
 * WordPress dependencies
 */
import {
	BaseControl,
	Button,
	Modal,
	SelectControl,
	TabPanel,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import DescriptionControl from './description';
import { getTabs } from './fields';
import LengthIndicator from './length';
import { cutToWidth } from './measure';
import GooglePreview, { useEditedValues, useResultText } from './preview';
import RobotsControl from './robots';
import SchemaTypeControl from './schema';
import {
	CardTypeControl,
	FacebookPreview,
	SocialImageControl,
	SocialTextControl,
	TwitterPreview,
	useSocialResult,
} from './social';
import TitleControl from './title';

/**
 * The settings the modal saves, by the type of each.
 *
 * A setting of any other type is yet to be implemented: it is shown as a
 * disabled control, and its tab carries the note saying so.
 *
 * @type {string[]}
 */
const IMPLEMENTED = [
	'title',
	'description',
	'robots',
	'schema-type',
	'social-title',
	'social-description',
	'image',
	'card',
];

/**
 * A setting that is yet to be implemented.
 *
 * The control is disabled and empty: it is here to show the setting is
 * planned, not to collect a value.
 *
 * @param {Object} props       Component props.
 * @param {Object} props.field The setting, as returned by getTabs().
 * @return {Element} The control.
 */
function NotImplementedField( { field } ) {
	const shared = {
		className: 'very-basic-seo-modal__unimplemented',
		label: field.label,
		help: field.help,
		disabled: true,
		value: '',
		onChange: () => {},
		__nextHasNoMarginBottom: true,
	};

	if ( field.type === 'textarea' ) {
		return <TextareaControl { ...shared } rows={ 3 } />;
	}

	if ( field.type === 'select' ) {
		return (
			<SelectControl
				{ ...shared }
				__next40pxDefaultSize
				options={ field.options }
			/>
		);
	}

	if ( field.type === 'image' ) {
		return (
			<BaseControl
				id={ `very-basic-seo-${ field.key }` }
				className="very-basic-seo-modal__unimplemented"
				label={ field.label }
				help={ field.help }
				__nextHasNoMarginBottom
			>
				<div>
					<Button
						__next40pxDefaultSize
						id={ `very-basic-seo-${ field.key }` }
						variant="secondary"
						disabled
					>
						{ __( 'Choose image', 'very-basic-seo' ) }
					</Button>
				</div>
			</BaseControl>
		);
	}

	return <TextControl { ...shared } __next40pxDefaultSize />;
}

/**
 * The post's Very Basic SEO settings.
 *
 * @param {Object}                                      props          Component props.
 * @param {string}                                      props.postType Post type name.
 * @param {Object}                                      props.values   The post's settings, keyed by setting name.
 * @param {(key: string, value: string|number) => void} props.onChange Called with a setting and the value written.
 * @param {() => void}                                  props.onClose  Called when the modal is closed.
 * @return {Element} The modal.
 */
export default function SeoModal( { postType, values, onChange, onClose } ) {
	/*
	 * The device the result is shown on, chosen in the preview. The room
	 * Google gives a title or a description is a width, so it is the device
	 * that says how much room there is: the indicators under the fields
	 * follow the preview rather than measuring against a device of their own.
	 */
	const [ device, setDevice ] = useState( 'mobile' );
	const result = useResultText( postType, values.title, values.description );
	const edited = useEditedValues();
	const social = useSocialResult( values, result, edited );
	const measuredTitle = cutToWidth( result.title, 'title', device );
	const measuredDescription = cutToWidth(
		result.description,
		'description',
		device
	);

	/**
	 * Get what a sharing field falls back to when it is left empty.
	 *
	 * @param {string} key Name of the setting.
	 * @return {string} The value the post is shared with without the setting.
	 */
	const getFallback = ( key ) =>
		( {
			og_title: result.title,
			og_description: result.description,
			twitter_title: social.og.title,
			twitter_description: social.og.description,
		} )[ key ] || '';

	/**
	 * Render one of the settings.
	 *
	 * @param {Object} field The setting, as returned by getTabs().
	 * @return {Element} The control.
	 */
	const renderField = ( field ) => {
		const write = ( value ) => onChange( field.key, value );

		switch ( field.type ) {
			case 'schema-type':
				return (
					<SchemaTypeControl
						field={ field }
						postType={ postType }
						value={ values.schema_type }
						onChange={ write }
					/>
				);

			case 'robots':
				return (
					<RobotsControl
						postType={ postType }
						value={ values.robots }
						onChange={ write }
					/>
				);

			case 'title':
				return (
					<TitleControl
						field={ field }
						postType={ postType }
						value={ values.title }
						onChange={ write }
						indicator={
							<LengthIndicator
								measured={ measuredTitle }
								label={ __(
									'SEO title length',
									'very-basic-seo'
								) }
							/>
						}
					/>
				);

			case 'description':
				return (
					<DescriptionControl
						field={ field }
						postType={ postType }
						value={ values.description }
						onChange={ write }
						indicator={
							<LengthIndicator
								measured={ measuredDescription }
								label={ __(
									'Meta description length',
									'very-basic-seo'
								) }
							/>
						}
					/>
				);

			case 'social-title':
			case 'social-description':
				return (
					<SocialTextControl
						field={ field }
						value={ values[ field.key ] }
						fallback={ getFallback( field.key ) }
						onChange={ write }
					/>
				);

			case 'image':
				return (
					<SocialImageControl
						field={ field }
						value={ values[ field.key ] }
						onChange={ write }
					/>
				);

			case 'card':
				return (
					<CardTypeControl
						field={ field }
						value={ values[ field.key ] }
						onChange={ write }
					/>
				);

			default:
				return <NotImplementedField field={ field } />;
		}
	};

	return (
		<Modal
			title={ __( 'Very Basic SEO', 'very-basic-seo' ) }
			onRequestClose={ onClose }
			className="very-basic-seo-modal"
			size="large"
		>
			<TabPanel className="very-basic-seo-modal__tabs" tabs={ getTabs() }>
				{ ( tab ) => (
					<div className="very-basic-seo-modal__panel">
						{ tab.name === 'seo' && (
							<GooglePreview
								postType={ postType }
								robots={ values.robots }
								result={ result }
								device={ device }
								onChangeDevice={ setDevice }
							/>
						) }
						{ tab.name === 'facebook' && (
							<FacebookPreview result={ social } />
						) }
						{ tab.name === 'twitter' && (
							<TwitterPreview result={ social } />
						) }
						{ tab.fields.map( ( field ) => (
							<div key={ field.key }>
								{ renderField( field ) }
							</div>
						) ) }
						{ tab.fields.some(
							( field ) => ! IMPLEMENTED.includes( field.type )
						) && (
							<p className="very-basic-seo-modal__not-implemented">
								{ __(
									'Settings shown in red are not implemented yet.',
									'very-basic-seo'
								) }
							</p>
						) }
					</div>
				) }
			</TabPanel>
		</Modal>
	);
}
