/**
 * The tabs of the settings page, and the fields of each.
 *
 * A tab is a form: its fields say how each setting is read, written and
 * edited, and its layout groups them into cards. The item every field reads
 * from is the setting as the REST API sends it, so a field of a setting that
 * is a single value needs no more than the setting's name as its id.
 */

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { asMap, config, setMapValue } from './config';
import { getImageControl } from './controls/image-control';
import { getPreviewControl } from './controls/preview-control';
import { getTemplateControl } from './controls/template-control';
import PersonNotice from './person-notice';

/**
 * Get a card of a form.
 *
 * @param {string}   id          Id of the card.
 * @param {string}   label       Title of the card.
 * @param {string[]} children    Ids of the fields in the card.
 * @param {unknown}  description Optional. Text shown above the fields.
 * @return {Object} The card.
 */
function card( id, label, children, description ) {
	return {
		id,
		label,
		description,
		children,
		layout: { type: 'card', isCollapsible: false, headingLevel: 2 },
	};
}

/**
 * Get a switch for a setting that is on or off.
 *
 * @param {string} id          Name of the setting.
 * @param {string} label       Label of the switch.
 * @param {string} description Optional. Text shown under the switch.
 * @return {Object} The field.
 */
function toggle( id, label, description ) {
	return { id, label, description, type: 'boolean', Edit: 'toggle' };
}

/**
 * Get a switch for one name of a setting that is a list of names.
 *
 * @param {string} setting Name of the setting.
 * @param {string} name    The name the switch adds to the list.
 * @param {string} label   Label of the switch.
 * @return {Object} The field.
 */
function listToggle( setting, name, label ) {
	const getList = ( item ) =>
		Array.isArray( item[ setting ] ) ? item[ setting ] : [];

	return {
		id: `${ setting }--${ name }`,
		label,
		type: 'boolean',
		Edit: 'toggle',
		getValue: ( { item } ) => getList( item ).includes( name ),
		setValue: ( { item, value } ) => ( {
			[ setting ]: value
				? [ ...getList( item ), name ]
				: getList( item ).filter( ( listed ) => listed !== name ),
		} ),
	};
}

/**
 * Get the parts of a field that read and write its setting.
 *
 * @param {string}  setting Name of the setting.
 * @param {string}  key     Optional. Key of the setting the field stores.
 * @param {unknown} empty   Optional. The value the key has when it is not set.
 * @return {Object} The id, `getValue` and `setValue` of the field.
 */
function stored( setting, key, empty = '' ) {
	if ( key === undefined ) {
		return { id: setting };
	}

	return {
		id: `${ setting }--${ key }`,
		getValue: ( { item } ) => asMap( item[ setting ] )[ key ] ?? empty,
		setValue: ( { item, value } ) => ( {
			[ setting ]: setMapValue( item[ setting ], key, value, empty ),
		} ),
	};
}

/**
 * Get a field holding a template.
 *
 * @param {Object}  args             Field arguments.
 * @param {string}  args.setting     Name of the setting.
 * @param {string}  args.key         Optional. Key of the setting the field stores.
 * @param {string}  args.label       Label of the field.
 * @param {string}  args.description Optional. Text shown under the field.
 * @param {string}  args.context     Placeholder context of the field.
 * @param {string}  args.fallback    Optional. Template the field falls back to.
 * @param {boolean} args.multiline   Optional. Whether the template can hold more than one line.
 * @param {Object}  args.sample      Optional. The page the field's card is previewed with.
 * @return {Object} The field.
 */
function template( {
	setting,
	key,
	label,
	description,
	context,
	fallback = '',
	multiline = false,
	sample,
} ) {
	return {
		...stored( setting, key ),
		label,
		description,
		type: 'text',
		placeholder: fallback,
		Edit: getTemplateControl( context, multiline, sample ),
	};
}

/**
 * Get the preview of a card, as a field of it.
 *
 * The preview is of the two templates of the card: each is what is written
 * in its field, or what the field falls back to while it is empty.
 *
 * @param {Object}                    args                  Preview arguments.
 * @param {string}                    args.id               Id of the card.
 * @param {Object}                    args.sample           The page previewed, null when the site has none.
 * @param {Object}                    args.title            The field of the title template.
 * @param {Object}                    args.description      The field of the description template.
 * @param {(item: Object) => boolean} args.isHidden         Optional. Whether the settings hide the page from search engines.
 * @param {string}                    args.emptyDescription Optional. The description the page has when its template comes to nothing.
 * @return {Object[]} The field, in a list that is empty when there is no page to preview.
 */
function preview( {
	id,
	sample,
	title,
	description,
	isHidden,
	emptyDescription,
} ) {
	if ( ! sample ) {
		return [];
	}

	const read = ( item, field ) => {
		const written = field.getValue
			? field.getValue( { item } )
			: item[ field.id ];

		return typeof written === 'string' && written.trim() !== ''
			? written
			: field.placeholder;
	};

	return [
		{
			id: `preview--${ id }`,
			type: 'text',
			Edit: getPreviewControl( {
				sample,
				getTemplates: ( item ) => ( {
					title: read( item, title ),
					description: read( item, description ),
				} ),
				isHidden,
				emptyDescription,
			} ),
		},
	];
}

/**
 * Get a field holding an image.
 *
 * @param {Object} args             Field arguments.
 * @param {string} args.setting     Name of the setting.
 * @param {string} args.key         Optional. Key of the setting the field stores.
 * @param {string} args.label       Label of the field.
 * @param {string} args.description Optional. Text shown under the field.
 * @param {string} args.shape       Optional. Shape the image is previewed in. Default `share`.
 * @return {Object} The field.
 */
function image( { setting, key, label, description, shape = 'share' } ) {
	return {
		...stored( setting, key, 0 ),
		label,
		description,
		type: 'media',
		Edit: getImageControl( shape ),
	};
}

/**
 * Get the general tab.
 *
 * @return {Object} The tab.
 */
function getGeneralTab() {
	const isPerson = ( item ) => item.site_represents === 'person';
	const isOrganization = ( item ) => ! isPerson( item );

	const homeTitle = template( {
		setting: 'home_title',
		label: __( 'SEO title', 'very-basic-seo' ),
		description: __(
			'The title of the front page, whether it displays the latest posts or a static page.',
			'very-basic-seo'
		),
		context: 'home',
		fallback: config.homeTitleDefault,
		sample: config.homePreview,
	} );

	const homeDescription = template( {
		setting: 'home_description',
		label: __( 'Meta description', 'very-basic-seo' ),
		description: __(
			'When empty, the site tagline is used if the front page displays the latest posts, or the page excerpt if it displays a static page.',
			'very-basic-seo'
		),
		context: 'home',
		multiline: true,
		sample: config.homePreview,
	} );

	const homeShareTitle = template( {
		setting: 'home_og_title',
		label: __( 'Share title', 'very-basic-seo' ),
		description: __(
			'The title the front page is shared with. When empty, its SEO title is used.',
			'very-basic-seo'
		),
		context: 'home',
		sample: config.homePreview,
	} );

	const homeShareDescription = template( {
		setting: 'home_og_description',
		label: __( 'Share description', 'very-basic-seo' ),
		description: __(
			'The description the front page is shared with. When empty, its meta description is used.',
			'very-basic-seo'
		),
		context: 'home',
		multiline: true,
		sample: config.homePreview,
	} );

	const homeShareImage = image( {
		setting: 'home_share_image',
		label: __( 'Share image', 'very-basic-seo' ),
		description: __(
			'The image the front page is shared with. When empty, the default image of the social settings is used.',
			'very-basic-seo'
		),
	} );

	const homePreview = preview( {
		id: 'home',
		sample: config.homePreview,
		title: homeTitle,
		description: homeDescription,
		emptyDescription: config.homePreview.description,
	} );

	return {
		slug: 'general',
		label: __( 'General', 'very-basic-seo' ),
		notes: config.notes,
		fields: [
			{
				id: 'title_separator',
				label: __( 'Title separator', 'very-basic-seo' ),
				description: __(
					'The symbol the Separator variable is replaced with.',
					'very-basic-seo'
				),
				type: 'text',
				Edit: 'toggleGroup',
				elements: config.separators.map( ( separator ) => ( {
					value: separator,
					label: separator,
				} ) ),
			},
			...homePreview,
			homeTitle,
			homeDescription,
			homeShareTitle,
			homeShareDescription,
			homeShareImage,
			{
				id: 'site_represents',
				label: __( 'This site represents', 'very-basic-seo' ),
				description: __(
					'Whether the structured data describes an organisation or a person. A person is a user of this site, so their name, their biography and their social profiles are the ones on their user profile screen.',
					'very-basic-seo'
				),
				type: 'text',
				Edit: 'toggleGroup',
				elements: config.representations,
			},
			{
				id: 'person_user_id',
				label: __( 'The person', 'very-basic-seo' ),
				description: __(
					'The user the site represents. Should the user be deleted, whoever takes their posts represents the site instead.',
					'very-basic-seo'
				),
				type: 'integer',
				elements: [
					{
						value: 0,
						label: __( 'No user chosen', 'very-basic-seo' ),
					},
					...config.users,
				],
				// A select names its options as text.
				setValue: ( { value } ) => ( {
					person_user_id: Number( value ) || 0,
				} ),
				isVisible: isPerson,
			},
			{
				...image( {
					setting: 'person_image',
					label: __( 'The person’s picture', 'very-basic-seo' ),
					description: __(
						'A picture of the person the site represents. When empty, their avatar is used.',
						'very-basic-seo'
					),
					shape: 'square',
				} ),
				isVisible: isPerson,
			},
			{
				id: 'organization_name',
				label: __( 'Organisation name', 'very-basic-seo' ),
				description: __(
					'The name of the organisation the site represents. When empty, the site title is used.',
					'very-basic-seo'
				),
				type: 'text',
				isVisible: isOrganization,
			},
			{
				...image( {
					setting: 'organization_logo',
					label: __( 'Organisation logo', 'very-basic-seo' ),
					shape: 'square',
				} ),
				isVisible: isOrganization,
			},
		],
		form: {
			fields: [
				card( 'titles', __( 'Titles', 'very-basic-seo' ), [
					'title_separator',
				] ),
				card( 'home', __( 'Home page', 'very-basic-seo' ), [
					...homePreview.map( ( field ) => field.id ),
					'home_title',
					'home_description',
					homeShareTitle.id,
					homeShareDescription.id,
					homeShareImage.id,
				] ),
				card(
					'knowledge-graph',
					__( 'Knowledge Graph and Schema.org', 'very-basic-seo' ),
					[
						'site_represents',
						'person_user_id',
						'person_image',
						'organization_name',
						'organization_logo',
					]
				),
			],
		},
	};
}

/**
 * Get the content type tab.
 *
 * Each supported post type has a card of its own.
 *
 * @return {Object} The tab.
 */
function getContentTypeTab() {
	const fields = [];
	const cards = [];

	config.postTypes.forEach(
		( { name, label, defaults, preview: sample } ) => {
			const hide = listToggle(
				'noindex_post_types',
				name,
				sprintf(
					/* translators: %s: Post type name, plural. */
					__( 'Hide %s from search engines', 'very-basic-seo' ),
					label
				)
			);

			const title = template( {
				setting: 'post_type_titles',
				key: name,
				label: __( 'SEO title', 'very-basic-seo' ),
				context: 'post',
				fallback: defaults.title,
				sample,
			} );

			const description = template( {
				setting: 'post_type_descriptions',
				key: name,
				label: __( 'Meta description', 'very-basic-seo' ),
				description: __(
					'The excerpt is the post’s own, or a description made from its content.',
					'very-basic-seo'
				),
				context: 'post',
				fallback: defaults.description,
				multiline: true,
				sample,
			} );

			const postTypeFields = [
				hide,
				...preview( {
					id: `post-type-${ name }`,
					sample,
					title,
					description,
					isHidden: ( item ) => hide.getValue( { item } ),
				} ),
				title,
				description,
				{
					...stored(
						'post_type_schema_types',
						name,
						defaults.schemaType
					),
					label: __( 'Structured data', 'very-basic-seo' ),
					description: sprintf(
						/* translators: %s: Post type name, plural. */
						__(
							'How %s are described in the structured data of the pages they are read on.',
							'very-basic-seo'
						),
						label
					),
					type: 'text',
					Edit: 'select',
					elements: config.schemaTypes,
				},
				image( {
					setting: 'post_type_share_images',
					key: name,
					label: __( 'Share image', 'very-basic-seo' ),
					description: sprintf(
						/* translators: %s: Post type name, plural. */
						__(
							'The image %s are shared with when they have no image or featured image of their own. When empty, the default image of the social settings is used.',
							'very-basic-seo'
						),
						label
					),
				} ),
			];

			fields.push( ...postTypeFields );
			cards.push(
				card(
					`post-type-${ name }`,
					label,
					postTypeFields.map( ( field ) => field.id )
				)
			);
		}
	);

	return {
		slug: 'content-type',
		label: __( 'Content type', 'very-basic-seo' ),
		intro: __(
			'Posts of hidden post types are output with a noindex robots meta tag and left out of the sitemaps. Individual posts can override their post type’s setting in the block editor.',
			'very-basic-seo'
		),
		fields,
		form: { fields: cards },
	};
}

/**
 * Get the taxonomies tab.
 *
 * Each supported taxonomy has a card of its own.
 *
 * @return {Object} The tab.
 */
function getTaxonomiesTab() {
	const fields = [];
	const cards = [];

	config.taxonomies.forEach(
		( { name, label, defaults, preview: sample } ) => {
			const hide = listToggle(
				'noindex_taxonomies',
				name,
				sprintf(
					/* translators: %s: Taxonomy name, plural. */
					__(
						'Hide %s archives from search engines',
						'very-basic-seo'
					),
					label
				)
			);

			const title = template( {
				setting: 'taxonomy_titles',
				key: name,
				label: __( 'SEO title', 'very-basic-seo' ),
				context: 'taxonomy',
				fallback: defaults.title,
				sample,
			} );

			const description = template( {
				setting: 'taxonomy_descriptions',
				key: name,
				label: __( 'Meta description', 'very-basic-seo' ),
				description: __(
					'The term description is the term’s own.',
					'very-basic-seo'
				),
				context: 'taxonomy',
				fallback: defaults.description,
				multiline: true,
				sample,
			} );

			const taxonomyFields = [
				hide,
				...preview( {
					id: `taxonomy-${ name }`,
					sample,
					title,
					description,
					isHidden: ( item ) => hide.getValue( { item } ),
				} ),
				title,
				description,
			];

			fields.push( ...taxonomyFields );
			cards.push(
				card(
					`taxonomy-${ name }`,
					label,
					taxonomyFields.map( ( field ) => field.id )
				)
			);
		}
	);

	return {
		slug: 'taxonomies',
		label: __( 'Taxonomies', 'very-basic-seo' ),
		intro: __( 'Post formats are on the archives tab.', 'very-basic-seo' ),
		fields,
		form: { fields: cards },
	};
}

/**
 * Get the archives tab.
 *
 * @return {Object} The tab.
 */
function getArchivesTab() {
	const fields = [
		toggle(
			'noindex_paged_archives',
			__(
				'Hide every page after the first from search engines',
				'very-basic-seo'
			),
			__(
				'Applies to every archive, including the posts page: only the first page of an archive is offered to search engines. Individual archives have no setting of their own.',
				'very-basic-seo'
			)
		),
		toggle(
			'remove_single_author_users_sitemap',
			__(
				'Leave the users sitemap out on sites with one author',
				'very-basic-seo'
			),
			__(
				'The users sitemap repeats the home page on a site with a single author. It is already left out when author archives are hidden from search engines.',
				'very-basic-seo'
			)
		),
	];

	const cards = [
		card( 'paged', __( 'Paged archives', 'very-basic-seo' ), [
			'noindex_paged_archives',
		] ),
	];

	config.archives.forEach(
		( {
			setting,
			key,
			context,
			title: heading,
			label,
			defaults,
			preview: sample,
		} ) => {
			const title = template( {
				setting: 'archive_titles',
				key,
				label: __( 'SEO title', 'very-basic-seo' ),
				context,
				fallback: defaults.title,
				sample,
			} );

			const description = template( {
				setting: 'archive_descriptions',
				key,
				label: __( 'Meta description', 'very-basic-seo' ),
				context,
				fallback: defaults.description,
				multiline: true,
				sample,
			} );

			const archiveFields = [
				toggle( setting, label ),
				...preview( {
					id: `archive-${ key }`,
					sample,
					title,
					description,
					isHidden: ( item ) => Boolean( item[ setting ] ),
				} ),
				title,
				description,
			];

			fields.push( ...archiveFields );
			cards.push(
				card(
					`archive-${ key }`,
					heading,
					archiveFields.map( ( field ) => field.id )
				)
			);
		}
	);

	config.postTypeArchives.forEach(
		( { name, label, defaults, preview: sample } ) => {
			const hide = listToggle(
				'noindex_post_type_archives',
				name,
				sprintf(
					/* translators: %s: Post type name, plural. */
					__(
						'Hide the %s archive from search engines',
						'very-basic-seo'
					),
					label
				)
			);

			const title = template( {
				setting: 'post_type_archive_titles',
				key: name,
				label: __( 'SEO title', 'very-basic-seo' ),
				context: 'post_type_archive',
				fallback: defaults.title,
				sample,
			} );

			const description = template( {
				setting: 'post_type_archive_descriptions',
				key: name,
				label: __( 'Meta description', 'very-basic-seo' ),
				context: 'post_type_archive',
				fallback: defaults.description,
				multiline: true,
				sample,
			} );

			const archiveFields = [
				hide,
				...preview( {
					id: `post-type-archive-${ name }`,
					sample,
					title,
					description,
					isHidden: ( item ) => hide.getValue( { item } ),
				} ),
				title,
				description,
				image( {
					setting: 'post_type_archive_share_images',
					key: name,
					label: __( 'Share image', 'very-basic-seo' ),
					description: sprintf(
						/* translators: %s: Post type name, plural. */
						__(
							'The image the %s archive is shared with. When empty, the share image of the post type is used, then the default image of the social settings.',
							'very-basic-seo'
						),
						label
					),
				} ),
			];

			fields.push( ...archiveFields );
			cards.push(
				card(
					`post-type-archive-${ name }`,
					sprintf(
						/* translators: %s: Post type name, plural. */
						__( '%s archive', 'very-basic-seo' ),
						label
					),
					archiveFields.map( ( field ) => field.id )
				)
			);
		}
	);

	cards.push(
		card( 'users-sitemap', __( 'Users sitemap', 'very-basic-seo' ), [
			'remove_single_author_users_sitemap',
		] )
	);

	return {
		slug: 'archives',
		label: __( 'Archives', 'very-basic-seo' ),
		intro: __(
			'Hidden archives are output with a noindex robots meta tag. Individual posts can be hidden from search engines in the block editor.',
			'very-basic-seo'
		),
		fields,
		form: { fields: cards },
	};
}

/**
 * Get the social tab.
 *
 * @return {Object} The tab.
 */
function getSocialTab() {
	const profileFields = config.profiles.map( ( { name, label } ) => ( {
		...stored( 'social_profiles', name ),
		label,
		type: 'url',
	} ) );

	return {
		slug: 'social',
		label: __( 'Social', 'very-basic-seo' ),
		fields: [
			toggle(
				'opengraph',
				__( 'Output Open Graph tags', 'very-basic-seo' ),
				__(
					'The title, description, URL, type and site name of the page being viewed.',
					'very-basic-seo'
				)
			),
			image( {
				setting: 'default_share_image',
				label: __( 'Default image', 'very-basic-seo' ),
				description: sprintf(
					/* translators: 1: Width of the share image size in pixels, eg 1200. 2: Height of the share image size in pixels, eg 630. */
					__(
						'The image shared for pages without a featured image. When empty, the site icon is used. Share images are cropped to %1$d by %2$d pixels.',
						'very-basic-seo'
					),
					config.imageSize.width,
					config.imageSize.height
				),
			} ),
			toggle(
				'twitter_cards',
				__( 'Output card tags', 'very-basic-seo' )
			),
			{
				id: 'twitter_card_type',
				label: __( 'Card type', 'very-basic-seo' ),
				type: 'text',
				Edit: 'select',
				elements: config.cardTypes,
			},
			{
				id: 'represented-person',
				type: 'text',
				Edit: PersonNotice,
				isVisible: ( item ) => item.site_represents === 'person',
			},
			...profileFields,
		],
		form: {
			fields: [
				card( 'open-graph', __( 'Open Graph', 'very-basic-seo' ), [
					'opengraph',
					'default_share_image',
				] ),
				card( 'cards', __( 'Cards', 'very-basic-seo' ), [
					'twitter_cards',
					'twitter_card_type',
				] ),
				card(
					'social-profiles',
					__( 'Social profiles', 'very-basic-seo' ),
					[
						'represented-person',
						...profileFields.map( ( field ) => field.id ),
					],
					<>
						<p>
							{ __(
								'The profiles of the organisation or person the site represents. They are linked from the front page, the Facebook page is named as the publisher of a post, the X account is named on a card, and the Mastodon account is credited as the author of a post.',
								'very-basic-seo'
							) }
						</p>
						<p>
							{ __(
								'The X and Mastodon accounts credit the author of a post, so a user with profiles of their own is credited on theirs instead. Those are on the user’s profile screen.',
								'very-basic-seo'
							) }
						</p>
						<p>
							{ __(
								'Mastodon only shows the credit once the account has allowed this site’s domain, under Profile, then Verification, then Author attribution.',
								'very-basic-seo'
							) }
						</p>
					</>
				),
			],
		},
	};
}

/**
 * The tabs of the settings page, in the order they are shown.
 *
 * The first is the one shown when the page is opened without a tab in its
 * address.
 *
 * @type {Object[]}
 */
export const TABS = [
	getGeneralTab(),
	getContentTypeTab(),
	getTaxonomiesTab(),
	getArchivesTab(),
	getSocialTab(),
];
