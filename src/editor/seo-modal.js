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
import { getTabs } from './fields';
import GooglePreview from './preview';
import RobotsControl from './robots';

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
		className: 'very-basic-seo-modal__field',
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
				className="very-basic-seo-modal__field"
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
 * @param {Object}                  props          Component props.
 * @param {string}                  props.postType Post type name.
 * @param {string}                  props.value    The post's robots setting.
 * @param {(value: string) => void} props.onChange Called with the chosen robots setting.
 * @param {() => void}              props.onClose  Called when the modal is closed.
 * @return {Element} The modal.
 */
export default function SeoModal( { postType, value, onChange, onClose } ) {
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
								robots={ value }
							/>
						) }
						{ tab.fields.map( ( field ) =>
							field.type === 'robots' ? (
								<RobotsControl
									key={ field.key }
									postType={ postType }
									value={ value }
									onChange={ onChange }
								/>
							) : (
								<NotImplementedField
									key={ field.key }
									field={ field }
								/>
							)
						) }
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
