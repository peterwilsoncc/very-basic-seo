/**
 * The settings page.
 *
 * The settings are one option, read and saved through the REST API as part
 * of the site's settings. A change is held by the data store until it is
 * saved, so it survives a move from one tab to another.
 */

/**
 * WordPress dependencies
 */
import { Page } from '@wordpress/admin-ui';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { DataForm } from '@wordpress/dataviews';
import { useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, useSearch } from '@wordpress/route';
import { Card, Spinner, Text } from '@wordpress/ui';

/**
 * Internal dependencies
 */
import { OPTION } from './config';
import SaveButton from './save-button';
import { TABS } from './tabs';

import '@wordpress/dataviews/build-style/style.css';
import './style.css';

/**
 * A link to a tab.
 *
 * The page lists its tabs by slug, and the tab shown is kept in the address
 * so it can be linked to and survives a reload. The first tab is the page
 * itself, so its link is only the current one when the address names no tab.
 *
 * @param {Object} props      Component props.
 * @param {string} props.href Slug of the tab.
 * @return {Element} The link.
 */
function TabLink( { href, ...props } ) {
	return (
		<Link
			to="/"
			search={ href === TABS[ 0 ].slug ? {} : { tab: href } }
			activeOptions={ { exact: true } }
			{ ...props }
		/>
	);
}

/**
 * The settings page.
 *
 * @return {Element} The page.
 */
function Settings() {
	const { settings, hasResolved } = useSelect( ( select ) => {
		const { getEditedEntityRecord, hasFinishedResolution } =
			select( coreStore );

		return {
			settings: getEditedEntityRecord( 'root', 'site' )?.[ OPTION ],
			hasResolved: hasFinishedResolution( 'getEntityRecord', [
				'root',
				'site',
			] ),
		};
	}, [] );

	const { editEntityRecord } = useDispatch( coreStore );

	/*
	 * The option is saved whole: a setting missing from it is read as one
	 * that was turned off.
	 */
	const onChange = useCallback(
		( edits ) =>
			editEntityRecord( 'root', 'site', undefined, {
				[ OPTION ]: { ...settings, ...edits },
			} ),
		[ editEntityRecord, settings ]
	);

	const search = useSearch( { strict: false } );
	const tab = TABS.find( ( { slug } ) => slug === search.tab ) ?? TABS[ 0 ];

	return (
		<Page
			title={ __( 'Very Basic SEO', 'very-basic-seo' ) }
			actions={ <SaveButton /> }
			navigation={ {
				items: TABS.map( ( { slug, label } ) => ( {
					href: slug,
					label,
				} ) ),
				currentHref: tab.slug,
			} }
			components={ { link: TabLink } }
		>
			<div className="very-basic-seo-settings">
				{ ! hasResolved && (
					<div className="very-basic-seo-settings__loading">
						<Spinner />
					</div>
				) }
				{ hasResolved && (
					<>
						{ tab.intro && (
							<Text
								variant="body-md"
								className="very-basic-seo-settings__intro"
								render={ <p /> }
							>
								{ tab.intro }
							</Text>
						) }
						<DataForm
							key={ tab.slug }
							data={ settings ?? {} }
							fields={ tab.fields }
							form={ tab.form }
							onChange={ onChange }
						/>
						{ tab.notes?.map( ( { title, note } ) => (
							<Card.Root key={ title }>
								<Card.Header>
									<Card.Title render={ <h2 /> }>
										{ title }
									</Card.Title>
								</Card.Header>
								<Card.Content>
									<Text
										variant="body-md"
										className="very-basic-seo-settings__note"
										render={ <p /> }
									>
										{ note }
									</Text>
								</Card.Content>
							</Card.Root>
						) ) }
					</>
				) }
			</div>
		</Page>
	);
}

export const stage = Settings;
