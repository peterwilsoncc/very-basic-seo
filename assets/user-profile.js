/**
 * Very Basic SEO: social profiles on the user profile screen.
 *
 * Moves the social profile fields to follow the biographical fields, which
 * is where they belong: core offers no action between that section and
 * account management, so they are rendered at the foot of the screen, where
 * `show_user_profile` and `edit_user_profile` run.
 *
 * Without the script the fields are still shown, still saved and still
 * labelled, just at the foot of the screen.
 */
( function () {
	const section = document.getElementById( 'very-basic-seo-profiles' );

	if ( ! section ) {
		return;
	}

	// The biographical fields are the table holding the description row.
	const description = document.querySelector( '.user-description-wrap' );
	const table = description ? description.closest( 'table' ) : null;

	if ( ! table ) {
		return;
	}

	table.after( section );
} )();
