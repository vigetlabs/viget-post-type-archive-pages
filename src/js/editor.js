/**
 * Accurate Query Loop previews in an archive page's editor.
 *
 * On the site, a Query Loop that inherits its query lists the archive's posts.
 * In the editor, core previews the post type stored on the block, which
 * defaults to Posts and is hidden while inherit is on. This sets it to the
 * archive's post type, for any inherited Query Loop however it was added. The
 * front end ignores the stored post type when inheriting.
 *
 * The change doesn't mark the page as edited, the way core sets the preview's
 * posts per page. Query Loops inside synced patterns and template parts are
 * left alone, since changing them would change them everywhere they're used.
 *
 * It runs after the Query Loop's own edit component, and reads the block's
 * current attributes from the store: core's Query Loop updates its query on
 * mount from the attributes it rendered with, which would undo an earlier change.
 */

/**
 * WordPress dependencies
 */
import { store as blockEditorStore } from '@wordpress/block-editor';
import { createHigherOrderComponent } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect } from '@wordpress/element';
import { addAction, addFilter } from '@wordpress/hooks';

let postType = '';

const SHARED_PARENTS = [ 'core/block', 'core/template-part' ];

function QueryPostType( { clientId, attributes } ) {
	const query = attributes.query || {};
	const isShared = useSelect(
		( select ) =>
			select( blockEditorStore ).getBlockParentsByBlockName(
				clientId,
				SHARED_PARENTS
			).length > 0,
		[ clientId ]
	);
	const { getBlockAttributes } = useSelect( blockEditorStore );
	const {
		__unstableMarkNextChangeAsNotPersistent: markNotPersistent,
		updateBlockAttributes,
	} = useDispatch( blockEditorStore );
	const needsUpdate =
		! isShared && !! query.inherit && query.postType !== postType;

	useEffect( () => {
		if ( ! needsUpdate ) {
			return;
		}

		const current = getBlockAttributes( clientId )?.query || {};

		markNotPersistent();
		updateBlockAttributes( clientId, {
			query: { ...current, postType },
		} );
	}, [
		needsUpdate,
		clientId,
		getBlockAttributes,
		markNotPersistent,
		updateBlockAttributes,
	] );

	return null;
}

const withArchivePostType = createHigherOrderComponent(
	( BlockEdit ) => ( props ) => {
		if ( 'core/query' !== props.name ) {
			return <BlockEdit { ...props } />;
		}

		return (
			<>
				<BlockEdit { ...props } />
				<QueryPostType { ...props } />
			</>
		);
	},
	'withArchivePostType'
);

/**
 * Starts previewing a post type in the page's inherited Query Loops.
 *
 * @param {string} archivePostType Post type slug, or empty when the page isn't an archive page.
 */
function previewPostType( archivePostType ) {
	if ( ! archivePostType ) {
		return;
	}

	postType = archivePostType;

	addFilter(
		'editor.BlockEdit',
		'vgptap/query-post-type',
		withArchivePostType
	);
}

previewPostType( window.vgptapArchivePages?.postType );

// Publishing the page made it an archive page. See notice.js.
addAction( 'vgptap.assigned', 'vgptap/query-post-type', previewPostType );
