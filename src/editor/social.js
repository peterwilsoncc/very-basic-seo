/**
 * The post's sharing settings, and the cards they are previewed as.
 *
 * The settings follow the chains PHP renders the tags with: the post's own
 * title, description and image, each falling back to what the page is
 * rendered with. A field left as it is shares the post the way it is already
 * shared, so nothing is stored for it. See `inc/social/namespace.php`.
 *
 * The previews are approximations. Neither network publishes a specification
 * for the layout of a card, so the structure follows what each renders today:
 *
 * - Facebook: the image above a grey bar carrying the host, the title and the
 *   description.
 * - A large image card: the image alone, with the title in a black label over
 *   its bottom left corner. X dropped the text beside the image, so the
 *   description is not shown, even though the tag is still rendered: other
 *   services read `twitter:description` too.
 * - A summary card: a square image beside the title, the description and the
 *   host. The text X dropped was dropped from the large image card alone.
 *
 * A network cuts the text it is given rather than wrapping it, so the
 * previews clamp each line in CSS rather than measuring the text as the
 * Google preview does: neither publishes a width to measure against.
 */

/**
 * WordPress dependencies
 */
import { MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import { BaseControl, Button, SelectControl } from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import {
	getCardHost,
	getCardType,
	getCardTypes,
	getDefaultImage,
	getPostTypeImage,
	getImageUrl,
	getSharedImage,
	getSharedValue,
} from './result-social';
import TokenField from './token-field';

/**
 * Get the URL of an image the post is shared with.
 *
 * @param {number} imageId Attachment ID of the image, 0 for none.
 * @return {string} The URL, an empty string while it is unknown.
 */
function useImageUrl( imageId ) {
	return useSelect(
		( select ) => {
			if ( ! imageId ) {
				return '';
			}

			return getImageUrl( select( coreStore ).getMedia( imageId ) );
		},
		[ imageId ]
	);
}

/**
 * The values the post is shared with, as PHP would render them.
 *
 * @param {Object} values The post's settings, keyed by setting name.
 * @param {Object} result The result's text, from useResultText().
 * @param {Object} edited The values of the post being edited, keyed by token.
 * @return {Object} The title, description, image, card and URL of each preview.
 */
export function useSocialResult( values, result, edited ) {
	const { featuredId, permalink, postType, site } = useSelect( ( select ) => {
		const editor = select( editorStore );

		return {
			featuredId: editor.getEditedPostAttribute( 'featured_media' ),
			permalink: editor.getPermalink(),
			postType: editor.getCurrentPostType(),
			site: select( coreStore ).getEntityRecord( 'root', 'site' ),
		};
	}, [] );

	const ownImage = useImageUrl( values.og_image );
	const cardImage = useImageUrl( values.twitter_image );
	const featuredImage = useImageUrl( featuredId );

	const ogTitle = getSharedValue( values.og_title, edited, result.title );
	const ogDescription = getSharedValue(
		values.og_description,
		edited,
		result.description
	);
	const defaultOgImage = getSharedImage( [
		ownImage,
		featuredImage,
		getPostTypeImage( postType ),
		getDefaultImage(),
		site?.site_icon_url,
	] );
	const defaultCardType = getCardType( values.twitter_card );

	const images = useSelect(
		( select ) => {
			const shared = {
				ogImage: defaultOgImage,
				cardType: defaultCardType,
				cardImage: '',
			};

			/**
			 * Filters the image and the card the previews show.
			 *
			 * The JavaScript half of the `very_basic_seo_open_graph_tags` and
			 * `very_basic_seo_card_tags` filters: a site that changes the tags
			 * in PHP, for instance to share a generated image, changes the
			 * previews here so they keep showing what a network would show.
			 *
			 * It runs inside `useSelect()`, so a callback reading a store
			 * with `context.select` updates the previews when that store
			 * changes. Return a new object rather than changing the one given.
			 *
			 * @param {Object}                           shared           What the post is shared with.
			 * @param {string}                           shared.ogImage   URL of the Open Graph image.
			 * @param {string}                           shared.cardType  The card type, eg `summary`.
			 * @param {string}                           shared.cardImage URL of the card's own image, empty to show the Open Graph image.
			 * @param {Object}                           context          The post.
			 * @param {(store: Object|string) => Object} context.select   The registry's `select()`.
			 * @param {Object}                           context.values   The post's settings, keyed by setting name.
			 * @param {string}                           context.postType The post type.
			 */
			return applyFilters( 'veryBasicSeo.socialPreview', shared, {
				select,
				values,
				postType,
			} );
		},
		[ defaultOgImage, defaultCardType, values, postType ]
	);

	return {
		url: permalink || site?.url || '',
		og: {
			title: ogTitle,
			description: ogDescription,
			image: images.ogImage,
		},
		card: {
			type: images.cardType,
			title: getSharedValue( values.twitter_title, edited, ogTitle ),
			description: getSharedValue(
				values.twitter_description,
				edited,
				ogDescription
			),
			image: getSharedImage( [
				cardImage,
				images.cardImage,
				images.ogImage,
			] ),
		},
	};
}

/**
 * One of the post's sharing titles or descriptions.
 *
 * @param {Object}                  props             Component props.
 * @param {Object}                  props.field       The setting, as returned by getTabs().
 * @param {string}                  props.value       The post's template.
 * @param {string}                  props.fallback    What the post is shared with without a template.
 * @param {Object}                  props.values      What each variable comes to for this post, keyed by token.
 * @param {boolean}                 props.focusOnOpen Whether the field takes the focus when its popover opens.
 * @param {(value: string) => void} props.onChange    Called with the template written.
 * @return {Element} The control.
 */
export function SocialTextControl( {
	field,
	value,
	fallback,
	values,
	focusOnOpen,
	onChange,
} ) {
	return (
		<TokenField
			label={ field.label }
			help={ field.help }
			placeholder={ fallback }
			value={ value }
			values={ values }
			focusOnOpen={ focusOnOpen }
			onChange={ onChange }
			multiline={ 'social-description' === field.type }
		/>
	);
}

/**
 * One of the post's sharing images.
 *
 * The image itself is in the preview above the field, so the control is the
 * buttons that choose it.
 *
 * @param {Object}                  props          Component props.
 * @param {Object}                  props.field    The setting, as returned by getTabs().
 * @param {number}                  props.value    Attachment ID of the image, 0 for none.
 * @param {(value: number) => void} props.onChange Called with the image chosen.
 * @return {Element} The control.
 */
export function SocialImageControl( { field, value, onChange } ) {
	const id = useInstanceId( SocialImageControl, 'very-basic-seo-image' );

	return (
		<BaseControl
			id={ id }
			label={ field.label }
			help={ field.help }
			__nextHasNoMarginBottom
		>
			<MediaUploadCheck>
				<MediaUpload
					allowedTypes={ [ 'image' ] }
					value={ value || undefined }
					onSelect={ ( media ) => onChange( media?.id || 0 ) }
					render={ ( { open } ) => (
						<div className="very-basic-seo-modal__image">
							<Button
								__next40pxDefaultSize
								id={ id }
								variant="secondary"
								onClick={ open }
							>
								{ value
									? __( 'Replace image', 'very-basic-seo' )
									: __( 'Choose image', 'very-basic-seo' ) }
							</Button>
							{ !! value && (
								<Button
									__next40pxDefaultSize
									variant="tertiary"
									isDestructive
									onClick={ () => onChange( 0 ) }
								>
									{ __( 'Remove image', 'very-basic-seo' ) }
								</Button>
							) }
						</div>
					) }
				/>
			</MediaUploadCheck>
		</BaseControl>
	);
}

/**
 * The card the post is shared as.
 *
 * @param {Object}                  props          Component props.
 * @param {Object}                  props.field    The setting, as returned by getTabs().
 * @param {string}                  props.value    The card the post chooses, an empty string for the settings.
 * @param {(value: string) => void} props.onChange Called with the card chosen.
 * @return {Element} The control.
 */
export function CardTypeControl( { field, value, onChange } ) {
	const types = getCardTypes();
	const options = [
		{
			label: getDefaultCardLabel( types[ getCardType( '' ) ] ),
			value: '',
		},
	].concat(
		Object.keys( types ).map( ( type ) => ( {
			label: types[ type ],
			value: type,
		} ) )
	);

	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ field.label }
			help={ field.help }
			value={ value }
			options={ options }
			onChange={ onChange }
		/>
	);
}

/**
 * Label the card of the settings is offered under.
 *
 * @param {string} label Label of the card, undefined if the settings have none.
 * @return {string} The label, eg `Default (Summary)`.
 */
function getDefaultCardLabel( label ) {
	if ( ! label ) {
		return __( 'Default', 'very-basic-seo' );
	}

	return sprintf(
		/* translators: %s: Name of a card, eg Summary. */
		__( 'Default (%s)', 'very-basic-seo' ),
		label
	);
}

/**
 * The image of a preview, or the space it would take.
 *
 * @param {Object} props           Component props.
 * @param {string} props.image     URL of the image, an empty string for none.
 * @param {string} props.className Class name of the image.
 * @return {Element} The image.
 */
function PreviewImage( { image, className } ) {
	if ( ! image ) {
		return (
			<div className={ `${ className } is-placeholder` }>
				<span>{ __( 'No image', 'very-basic-seo' ) }</span>
			</div>
		);
	}

	return <img className={ className } src={ image } alt="" />;
}

/**
 * The post as it is shared on Facebook.
 *
 * @param {Object} props        Component props.
 * @param {Object} props.result The values the post is shared with, from useSocialResult().
 * @param {string} props.label  Label of the preview. Default `Facebook preview`.
 * @return {Element} The preview.
 */
export function FacebookPreview( { result, label } ) {
	return (
		<div className="very-basic-seo-social">
			<p className="very-basic-seo-social__label">
				{ label || __( 'Facebook preview', 'very-basic-seo' ) }
			</p>
			<div className="very-basic-seo-social__card is-facebook">
				<PreviewImage
					image={ result.og.image }
					className="very-basic-seo-social__image"
				/>
				<div className="very-basic-seo-social__text">
					<span className="very-basic-seo-social__host">
						{ getCardHost( result.url ) }
					</span>
					<span className="very-basic-seo-social__title">
						{ result.og.title }
					</span>
					<span className="very-basic-seo-social__description">
						{ result.og.description }
					</span>
				</div>
			</div>
		</div>
	);
}

/**
 * The post as it is shared on a card.
 *
 * A summary card puts a square image beside the text, a large image card puts
 * a wide one above it.
 *
 * @param {Object} props        Component props.
 * @param {Object} props.result The values the post is shared with, from useSocialResult().
 * @param {string} props.label  Label of the preview. Default `Card preview`.
 * @return {Element} The preview.
 */
export function TwitterPreview( { result, label } ) {
	const isLarge = 'summary_large_image' === result.card.type;

	return (
		<div className="very-basic-seo-social">
			<p className="very-basic-seo-social__label">
				{ label || __( 'Card preview', 'very-basic-seo' ) }
			</p>
			<div
				className={ `very-basic-seo-social__card is-twitter ${
					isLarge ? 'is-large' : 'is-summary'
				}` }
			>
				<PreviewImage
					image={ result.card.image }
					className="very-basic-seo-social__image"
				/>
				{ isLarge ? (
					<span className="very-basic-seo-social__overlay">
						{ result.card.title }
					</span>
				) : (
					<div className="very-basic-seo-social__text">
						<span className="very-basic-seo-social__title">
							{ result.card.title }
						</span>
						<span className="very-basic-seo-social__description">
							{ result.card.description }
						</span>
						<span className="very-basic-seo-social__host">
							{ getCardHost( result.url ) }
						</span>
					</div>
				) }
			</div>
		</div>
	);
}
