/**
 * The button saving the settings.
 */

/**
 * WordPress dependencies
 */
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { Button } from '@wordpress/ui';

/**
 * The save button.
 *
 * Every tab edits the one setting, so the button saves them all. It has
 * nothing to do until a setting is changed.
 *
 * @return {Element} The button.
 */
export default function SaveButton() {
	const { isDirty, isSaving } = useSelect( ( select ) => {
		const { hasEditsForEntityRecord, isSavingEntityRecord } =
			select( coreStore );

		return {
			isDirty: hasEditsForEntityRecord( 'root', 'site' ),
			isSaving: isSavingEntityRecord( 'root', 'site' ),
		};
	}, [] );

	const { saveEditedEntityRecord } = useDispatch( coreStore );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );

	// Leaving the page would lose the changes that are not saved.
	useEffect( () => {
		if ( ! isDirty ) {
			return;
		}

		const warn = ( event ) => event.preventDefault();

		window.addEventListener( 'beforeunload', warn );

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ isDirty ] );

	/**
	 * Save the settings, and say how it went.
	 */
	async function save() {
		try {
			await saveEditedEntityRecord( 'root', 'site', undefined, {
				throwOnError: true,
			} );

			createSuccessNotice( __( 'Settings saved.', 'very-basic-seo' ), {
				type: 'snackbar',
			} );
		} catch ( error ) {
			createErrorNotice(
				error?.message ||
					__( 'The settings could not be saved.', 'very-basic-seo' ),
				{ type: 'snackbar' }
			);
		}
	}

	return (
		<Button
			variant="solid"
			disabled={ ! isDirty || isSaving }
			loading={ isSaving }
			onClick={ save }
		>
			{ __( 'Save', 'very-basic-seo' ) }
		</Button>
	);
}
