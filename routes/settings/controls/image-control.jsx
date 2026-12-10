/**
 * A field storing an image from the media library.
 */

/**
 * WordPress dependencies
 */
import { BaseControl } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { MediaUpload } from '@wordpress/media-utils';
import { Button } from '@wordpress/ui';

/**
 * An image field.
 *
 * @param {Object}               props          Component props.
 * @param {string}               props.label    Label of the field.
 * @param {string}               props.help     Text shown under the field.
 * @param {number}               props.value    Attachment ID of the image, 0 for none.
 * @param {(id: number) => void} props.onChange Called with the attachment ID chosen, 0 for none.
 * @param {string}               props.shape    Shape the image is previewed in: `share` or `square`.
 * @return {Element} The field.
 */
function ImageField( { label, help, value, onChange, shape } ) {
	const image = useSelect(
		( select ) =>
			value
				? select( coreStore ).getEntityRecord(
						'postType',
						'attachment',
						value
					)
				: undefined,
		[ value ]
	);

	const source =
		image?.media_details?.sizes?.medium?.source_url ?? image?.source_url;

	return (
		<BaseControl
			className="very-basic-seo-image"
			help={ help }
			__nextHasNoMarginBottom
		>
			<BaseControl.VisualLabel>{ label }</BaseControl.VisualLabel>
			<MediaUpload
				allowedTypes={ [ 'image' ] }
				value={ value || undefined }
				onSelect={ ( media ) => onChange( media.id ) }
				render={ ( { open } ) => (
					<div className="very-basic-seo-image__row">
						{ !! value && (
							<div
								className={ `very-basic-seo-image__preview is-${ shape }` }
							>
								{ source && <img src={ source } alt="" /> }
							</div>
						) }
						<div className="very-basic-seo-image__actions">
							<Button
								variant="outline"
								tone="neutral"
								size="compact"
								onClick={ open }
							>
								{ value
									? __( 'Replace image', 'very-basic-seo' )
									: __( 'Choose image', 'very-basic-seo' ) }
							</Button>
							{ !! value && (
								<Button
									variant="minimal"
									tone="neutral"
									size="compact"
									onClick={ () => onChange( 0 ) }
								>
									{ __( 'Remove image', 'very-basic-seo' ) }
								</Button>
							) }
						</div>
					</div>
				) }
			/>
		</BaseControl>
	);
}

/**
 * The controls made so far, keyed by shape.
 *
 * A form reads a control as a component, so each is made once.
 *
 * @type {Map<string, (props: Object) => Element>}
 */
const controls = new Map();

/**
 * Get the control of a form's image field.
 *
 * @param {string} shape Shape the image is previewed in: `share`, the shape a
 *                       page is shared in, or `square`.
 * @return {(props: Object) => Element} The control.
 */
export function getImageControl( shape ) {
	if ( ! controls.has( shape ) ) {
		controls.set(
			shape,
			function ImageControl( { data, field, onChange } ) {
				return (
					<ImageField
						label={ field.label }
						help={ field.description }
						value={
							Number( field.getValue( { item: data } ) ) || 0
						}
						onChange={ ( value ) =>
							onChange( field.setValue( { item: data, value } ) )
						}
						shape={ shape }
					/>
				);
			}
		);
	}

	return controls.get( shape );
}
