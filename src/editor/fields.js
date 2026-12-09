/**
 * The settings shown in the post's Very Basic SEO modal.
 *
 * Every setting the plugin plans to offer per post is listed, so the modal
 * doubles as a checklist of what is still to come. The settings that are not
 * implemented are shown as disabled controls, flagged in red; the ones that
 * are have a type of their own, which the modal renders with the control that
 * saves them.
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Get the modal's tabs and the settings on each of them.
 *
 * @return {Array<{name: string, title: string, fields: Array<Object>}>} The tabs.
 */
export function getTabs() {
	return [
		{
			name: 'seo',
			title: __( 'SEO', 'very-basic-seo' ),
			fields: [
				{
					key: 'title',
					type: 'title',
					label: __( 'SEO title', 'very-basic-seo' ),
					help: __(
						'The title tag for this post. Placeholder variables can be used.',
						'very-basic-seo'
					),
				},
				{
					key: 'description',
					type: 'description',
					label: __( 'Meta description', 'very-basic-seo' ),
					help: __(
						'Overrides the excerpt. Placeholder variables can be used.',
						'very-basic-seo'
					),
				},
				{
					key: 'robots',
					type: 'robots',
				},
			],
		},
		{
			name: 'facebook',
			title: __( 'Facebook', 'very-basic-seo' ),
			fields: [
				{
					key: 'og_image',
					type: 'image',
					label: __( 'Open Graph image', 'very-basic-seo' ),
					help: __(
						'Used when this post is shared. Falls back to the featured image.',
						'very-basic-seo'
					),
				},
				{
					key: 'og_title',
					type: 'social-title',
					label: __( 'Open Graph title', 'very-basic-seo' ),
					help: __(
						'Falls back to the SEO title. Placeholder variables can be used.',
						'very-basic-seo'
					),
				},
				{
					key: 'og_description',
					type: 'social-description',
					label: __( 'Open Graph description', 'very-basic-seo' ),
					help: __(
						'Falls back to the meta description. Placeholder variables can be used.',
						'very-basic-seo'
					),
				},
			],
		},
		{
			name: 'twitter',
			title: __( 'Twitter', 'very-basic-seo' ),
			fields: [
				{
					key: 'twitter_card',
					type: 'card',
					label: __( 'Card type', 'very-basic-seo' ),
					help: __(
						'How this post is laid out when it is shared as a card.',
						'very-basic-seo'
					),
				},
				{
					key: 'twitter_image',
					type: 'image',
					label: __( 'Card image', 'very-basic-seo' ),
					help: __(
						'Falls back to the Open Graph image.',
						'very-basic-seo'
					),
				},
				{
					key: 'twitter_title',
					type: 'social-title',
					label: __( 'Card title', 'very-basic-seo' ),
					help: __(
						'Falls back to the Open Graph title. Placeholder variables can be used.',
						'very-basic-seo'
					),
				},
				{
					key: 'twitter_description',
					type: 'social-description',
					label: __( 'Card description', 'very-basic-seo' ),
					help: __(
						'Falls back to the Open Graph description. Placeholder variables can be used.',
						'very-basic-seo'
					),
				},
			],
		},
		{
			name: 'schema',
			title: __( 'Schema', 'very-basic-seo' ),
			fields: [
				{
					key: 'schema_type',
					type: 'schema-type',
					label: __( 'Structured data', 'very-basic-seo' ),
					help: __(
						'What this post is described as in the structured data. A web page is described as a page of the site and nothing more.',
						'very-basic-seo'
					),
				},
			],
		},
	];
}
