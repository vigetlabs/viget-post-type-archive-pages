<?php
/**
 * Tests for the Auto_Assign class.
 *
 * @package Viget\PostTypeArchivePages
 */

use Viget\PostTypeArchivePages\Auto_Assign;

/**
 * Tests for the Auto_Assign class.
 */
class AutoAssignTest extends VGPTAP_TestCase {

	/**
	 * Registers the post type with pretty permalinks, so its archive has an address.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_permalink_structure( '/%postname%/' );
		$this->register_again();
	}

	/**
	 * Creates a page at the archive's address.
	 *
	 * @param array $args Post arguments.
	 *
	 * @return int
	 */
	private function matching_page( array $args = [] ): int {
		return $this->page( array_merge( [ 'post_name' => self::POST_TYPE ], $args ) );
	}

	/**
	 * Publishing a page at the archive's address assigns it, whether it's new, a draft or scheduled.
	 */
	public function test_assigns_on_publish() {
		$page_id = $this->matching_page();
		$this->assertSame( $page_id, vgptap()->get_page_id( self::POST_TYPE ) );

		delete_option( 'vgptap_pages' );
		wp_delete_post( $page_id, true );

		$draft_id = $this->matching_page( [ 'post_status' => 'draft' ] );
		$this->assertSame( 0, vgptap()->get_page_id( self::POST_TYPE ) );
		wp_publish_post( $draft_id );
		$this->assertSame( $draft_id, vgptap()->get_page_id( self::POST_TYPE ) );
	}

	/**
	 * Changing a published page's slug to the archive's assigns it.
	 */
	public function test_assigns_on_slug_change() {
		$page_id = $this->page( [ 'post_name' => 'other' ] );
		$this->assertSame( 0, vgptap()->get_page_id( self::POST_TYPE ) );

		wp_update_post(
			[
				'ID'        => $page_id,
				'post_name' => self::POST_TYPE,
			]
		);
		$this->assertSame( $page_id, vgptap()->get_page_id( self::POST_TYPE ) );
	}

	/**
	 * A custom has_archive slug is matched, parents included. The slug alone under another parent isn't.
	 */
	public function test_matches_full_path() {
		get_post_type_object( self::POST_TYPE )->has_archive = 'about/library';

		$this->page( [ 'post_name' => 'library' ] );
		$this->assertSame( 0, vgptap()->get_page_id( self::POST_TYPE ) );

		$page_id = $this->page(
			[
				'post_name'   => 'library',
				'post_parent' => $this->page( [ 'post_name' => 'about' ] ),
			]
		);
		$this->assertSame( $page_id, vgptap()->get_page_id( self::POST_TYPE ) );
	}

	/**
	 * Saving a page that was already published at the address, such as before activation, leaves it alone.
	 */
	public function test_existing_page_is_left_alone() {
		update_option( Auto_Assign::OPTION_NAME, 0 );
		$page_id = $this->matching_page();
		$this->assertSame( 0, vgptap()->get_page_id( self::POST_TYPE ) );
		update_option( Auto_Assign::OPTION_NAME, 1 );

		wp_update_post(
			[
				'ID'           => $page_id,
				'post_content' => 'Edited',
			]
		);
		$this->assertSame( 0, vgptap()->get_page_id( self::POST_TYPE ) );
	}

	/**
	 * An assigned page isn't replaced.
	 */
	public function test_does_not_replace_assigned_page() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$this->matching_page();

		$this->assertSame( $page_id, vgptap()->get_page_id( self::POST_TYPE ) );
	}

	/**
	 * The homepage isn't assigned.
	 */
	public function test_skips_homepage() {
		$page_id = $this->page( [ 'post_name' => 'home' ] );
		$this->set_static_front( $page_id, $this->page() );

		wp_update_post(
			[
				'ID'        => $page_id,
				'post_name' => self::POST_TYPE,
			]
		);

		$this->assertSame( [], vgptap()->get_saved_assignments() );
	}

	/**
	 * Removing a page in the settings is saved as 0, and nothing is assigned after that.
	 */
	public function test_removed_page_stays_removed() {
		$page_id = $this->matching_page();
		$removed = vgptap()->settings->sanitize_settings( [ self::POST_TYPE => '0' ] );
		$this->assertSame( [ self::POST_TYPE => 0 ], $removed );
		$this->assign( $removed );

		// Saving the screen again keeps it.
		$this->assertSame( $removed, vgptap()->settings->sanitize_settings( [ self::POST_TYPE => '0' ] ) );

		wp_update_post(
			[
				'ID'          => $page_id,
				'post_status' => 'draft',
			]
		);
		wp_publish_post( $page_id );

		$this->assertSame( 0, vgptap()->get_page_id( self::POST_TYPE ) );
		$this->assertSame( [], vgptap()->get_assignments() );
	}

	/**
	 * Saving the settings doesn't count as removing a page for a post type that never had one, or whose page was deleted.
	 */
	public function test_saving_settings_does_not_opt_out() {
		$this->assertSame( [], vgptap()->settings->sanitize_settings( [ self::POST_TYPE => '0' ] ) );

		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );
		wp_delete_post( $page_id, true );
		$this->assertSame( [], vgptap()->settings->sanitize_settings( [ self::POST_TYPE => '0' ] ) );

		$this->assertSame( $this->matching_page(), vgptap()->get_page_id( self::POST_TYPE ) );
	}

	/**
	 * The admin notice shows once, with the settings link only for users who can change them.
	 */
	public function test_admin_notice_shows_once() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		set_current_screen( 'edit-page' );
		$this->matching_page( [ 'post_title' => 'Library & More' ] );

		$notice = get_echo( [ vgptap()->auto_assign, 'render_notices' ] );
		$this->assertStringContainsString( 'notice-info', $notice );
		$this->assertStringContainsString( '“Library &amp; More” is now the archive page for Posts', $notice );
		$this->assertStringNotContainsString( 'options-reading.php', $notice );
		$this->assertSame( '', get_echo( [ vgptap()->auto_assign, 'render_notices' ] ) );
	}

	/**
	 * With no user, such as a scheduled page, the page's author is told.
	 */
	public function test_scheduled_page_tells_author() {
		$author_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$this->matching_page( [ 'post_author' => $author_id ] );

		wp_set_current_user( $author_id );
		set_current_screen( 'dashboard' );
		$this->assertStringContainsString( 'options-reading.php', get_echo( [ vgptap()->auto_assign, 'render_notices' ] ) );
	}

	/**
	 * Publishing over REST, as the editor does, returns the notice in the response once, and not again in the admin.
	 */
	public function test_rest_response_has_notice() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$page_id = $this->matching_page( [ 'post_status' => 'draft' ] );
		$request = new WP_REST_Request( 'POST', '/wp/v2/pages/' . $page_id );
		$request->set_param( 'status', 'publish' );

		$notice = rest_do_request( $request )->get_data()['vgptap_notice'];
		$this->assertStringContainsString( 'is now the archive page', $notice['message'] );
		$this->assertSame( self::POST_TYPE, $notice['post_type'] );
		$this->assertNull( rest_do_request( $request )->get_data()['vgptap_notice'] );

		set_current_screen( 'edit-page' );
		$this->assertSame( '', get_echo( [ vgptap()->auto_assign, 'render_notices' ] ) );
	}

	/**
	 * When permalinks start with /blog/, the archive isn't at the page's address, so the page is left alone.
	 */
	public function test_skips_page_when_archive_is_elsewhere() {
		$this->set_permalink_structure( '/blog/%postname%/' );
		$this->register_again();

		$this->matching_page();

		$this->assertSame( [], vgptap()->get_saved_assignments() );
	}

	/**
	 * With plain permalinks, archives have no address to match, in the admin or out of it.
	 */
	public function test_skips_plain_permalinks() {
		set_current_screen( 'edit-page' );
		$this->set_permalink_structure( '' );
		$this->register_again();

		$this->matching_page();

		$this->assertSame( [], vgptap()->get_saved_assignments() );
	}

	/**
	 * A new page at the address replaces one in the trash.
	 */
	public function test_replaces_trashed_page() {
		wp_trash_post( $this->matching_page() );
		$this->register_again();

		$page_id = $this->matching_page();

		$this->assertSame( $page_id, vgptap()->get_page_id( self::POST_TYPE ) );
	}

	/**
	 * Showing the only notice in the editor leaves nothing stored.
	 */
	public function test_seen_notice_is_deleted() {
		$user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $user_id );
		$page_id = $this->matching_page();
		vgptap()->auto_assign->get_rest_notice( [ 'id' => $page_id ], 'vgptap_notice', new WP_REST_Request( 'POST' ) );

		$this->assertFalse( get_transient( Auto_Assign::PENDING . $user_id ) );
	}
}
