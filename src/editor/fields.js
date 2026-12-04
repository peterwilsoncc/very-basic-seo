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
					key: 'page_type',
					type: 'select',
					label: __( 'Page type', 'very-basic-seo' ),
					help: __(
						'How this page is described to search engines.',
						'very-basic-seo'
					),
					options: [
						{
							label: __( 'Default', 'very-basic-seo' ),
							value: '',
						},
						{
							label: __( 'Web page', 'very-basic-seo' ),
							value: 'WebPage',
						},
						{
							label: __( 'About page', 'very-basic-seo' ),
							value: 'AboutPage',
						},
						{
							label: __( 'Contact page', 'very-basic-seo' ),
							value: 'ContactPage',
						},
						{
							label: __( 'FAQ page', 'very-basic-seo' ),
							value: 'FAQPage',
						},
						{
							label: __( 'Collection page', 'very-basic-seo' ),
							value: 'CollectionPage',
						},
						{
							label: __( 'Profile page', 'very-basic-seo' ),
							value: 'ProfilePage',
						},
						{
							label: __(
								'Search results page',
								'very-basic-seo'
							),
							value: 'SearchResultsPage',
						},
					],
				},
				{
					key: 'article_type',
					type: 'select',
					label: __( 'Article type', 'very-basic-seo' ),
					help: __(
						'The kind of article this post is, if it is one.',
						'very-basic-seo'
					),
					options: [
						{
							label: __( 'Default', 'very-basic-seo' ),
							value: '',
						},
						{
							label: __( 'Article', 'very-basic-seo' ),
							value: 'Article',
						},
						{
							label: __( 'Blog post', 'very-basic-seo' ),
							value: 'BlogPosting',
						},
						{
							label: __( 'News article', 'very-basic-seo' ),
							value: 'NewsArticle',
						},
						{
							label: __( 'Report', 'very-basic-seo' ),
							value: 'Report',
						},
						{
							label: __( 'None', 'very-basic-seo' ),
							value: 'none',
						},
					],
				},
			],
		},
	];
}
