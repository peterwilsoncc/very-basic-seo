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
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import DescriptionControl, {
	META_KEY as DESCRIPTION_META_KEY,
} from './description';
import { getTabs } from './fields';
import GooglePreview from './preview';
import RobotsControl, { META_KEY as ROBOTS_META_KEY } from './robots';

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
 * @param {Object}                               props          Component props.
 * @param {string}                               props.postType Post type name.
 * @param {Object}                               props.meta     The post's meta.
 * @param {(key: string, value: string) => void} props.onChange Called with the meta key and the value written.
 * @param {() => void}                           props.onClose  Called when the modal is closed.
 * @return {Element} The modal.
 */
export default function SeoModal( { postType, meta, onChange, onClose } ) {
	const robots = meta[ ROBOTS_META_KEY ] || '';
	const description = meta[ DESCRIPTION_META_KEY ] || '';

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
								description={ description }
							/>
						) }
						{ tab.fields.map( ( field ) => {
							if ( field.type === 'robots' ) {
								return (
									<RobotsControl
										key={ field.key }
										postType={ postType }
										value={ robots }
										onChange={ ( next ) =>
											onChange( ROBOTS_META_KEY, next )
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
										onChange={ ( next ) =>
											onChange(
												DESCRIPTION_META_KEY,
												next
											)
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
