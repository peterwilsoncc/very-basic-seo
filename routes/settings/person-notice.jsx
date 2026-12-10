/**
 * The note about the user a site represents.
 *
 * The profiles of the Social tab always name the site on a shared page. They
 * describe who the site is as well, until the site is set to represent one of
 * its users: that user's own profiles describe them instead.
 *
 * The note reads the settings as they are edited, so it describes what is on
 * the General tab before the settings are saved.
 */

/**
 * WordPress dependencies
 */
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
import { addQueryArgs } from '@wordpress/url';

/**
 * Internal dependencies
 */
import { config } from './config';

/**
 * The note, as a field of the social tab's form.
 *
 * @param {Object} props      Component props.
 * @param {Object} props.data The settings.
 * @return {Element} The note.
 */
export default function PersonNotice( { data } ) {
	const userId = Number( data.person_user_id ) || 0;
	const user = config.users.find( ( { value } ) => value === userId );

	if ( ! user ) {
		return (
			<Notice.Root intent="warning">
				<Notice.Description>
					{ __(
						'This site represents a person, but no user is chosen for it. Choose one under Knowledge Graph and Schema.org, on the General tab.',
						'very-basic-seo'
					) }
				</Notice.Description>
			</Notice.Root>
		);
	}

	return (
		<Notice.Root intent="info">
			<Notice.Description>
				{ createInterpolateElement(
					__(
						'This site represents <user />, so their own social profiles are used wherever the site names an account. The profiles here answer for each one they have left empty.',
						'very-basic-seo'
					),
					{
						user: (
							<a
								href={ addQueryArgs( config.userEditUrl, {
									user_id: userId,
								} ) }
							>
								{ user.label }
							</a>
						),
					}
				) }
			</Notice.Description>
		</Notice.Root>
	);
}
