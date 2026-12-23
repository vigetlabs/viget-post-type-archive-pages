/**
 * Tells the user when saving a page made it an archive page.
 *
 * The editor hides admin notices, so the saved page's REST response carries the
 * message instead. See Auto_Assign::get_rest_notice().
 */

/**
 * WordPress dependencies
 */
import { dispatch, select, subscribe } from '@wordpress/data';
import { doAction } from '@wordpress/hooks';

const { settingsUrl, settingsLabel } = window.vgptapNotice || {};

let wasSaving = false;

subscribe( () => {
	const editor = select( 'core/editor' );
	const isSaving = editor.isSavingPost() && ! editor.isAutosavingPost();
	const isDone = wasSaving && ! isSaving;

	wasSaving = isSaving;

	const assigned = isDone
		? editor.getCurrentPostAttribute( 'vgptap_notice' )
		: null;

	if ( assigned ) {
		dispatch( 'core/notices' ).createInfoNotice( assigned.message, {
			id: 'vgptap-assigned',
			actions: settingsUrl
				? [ { label: settingsLabel, url: settingsUrl } ]
				: [],
		} );
		doAction( 'vgptap.assigned', assigned.post_type );
	}
}, 'core/editor' );
