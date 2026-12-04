/**
 * The post's Very Basic SEO settings, in a modal.
 *
 * The tabs cover the plugin's planned per post settings as well as the one it
 * implements. Settings that are not implemented are shown disabled and
 * flagged in red, so the modal reads as a checklist of what is to come.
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
import GooglePreview, { useResultText } from './preview';
import RobotsControl from './robots';
import TitleControl from './title';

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
 * @param {Object}                  props                     Component props.
 * @param {string}                  props.postType            Post type name.
 * @param {string}                  props.robots              The post's robots setting.
 * @param {string}                  props.title               The post's title template.
 * @param {string}                  props.description         The post's description template.
 * @param {(value: string) => void} props.onChangeRobots      Called with the robots setting written.
 * @param {(value: string) => void} props.onChangeTitle       Called with the title written.
 * @param {(value: string) => void} props.onChangeDescription Called with the description written.
 * @param {() => void}              props.onClose             Called when the modal is closed.
 * @return {Element} The modal.
 */
export default function SeoModal( {
	postType,
	robots,
	title,
	description,
	onChangeRobots,
	onChangeTitle,
	onChangeDescription,
	onClose,
} ) {
	/*
	 * The device the result is shown on, chosen in the preview. The room
	 * Google gives a title or a description is a width, so it is the device
	 * that says how much room there is: the indicators under the fields
	 * follow the preview rather than measuring against a device of their own.
	 */
	const [ device, setDevice ] = useState( 'mobile' );
	const result = useResultText( postType, title, description );
	const measuredTitle = cutToWidth( result.title, 'title', device );
	const measuredDescription = cutToWidth(
		result.description,
		'description',
		device
	);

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
								robots={ robots }
								result={ result }
								device={ device }
								onChangeDevice={ setDevice }
							/>
						) }
						{ tab.fields.map( ( field ) => {
							if ( field.type === 'robots' ) {
								return (
									<RobotsControl
										key={ field.key }
										postType={ postType }
										value={ robots }
										onChange={ onChangeRobots }
									/>
								);
							}

							if ( field.type === 'title' ) {
								return (
									<TitleControl
										key={ field.key }
										field={ field }
										postType={ postType }
										value={ title }
										onChange={ onChangeTitle }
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
							}

							if ( field.type === 'description' ) {
								return (
									<DescriptionControl
										key={ field.key }
										field={ field }
										postType={ postType }
										value={ description }
										onChange={ onChangeDescription }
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
							}

							return (
								<NotImplementedField
									key={ field.key }
									field={ field }
								/>
							);
						} ) }
						<p className="very-basic-seo-modal__not-implemented">
							{ __(
								'Settings shown in red are not implemented yet.',
								'very-basic-seo'
							) }
						</p>
					</div>
				) }
			</TabPanel>
		</Modal>
	);
}
