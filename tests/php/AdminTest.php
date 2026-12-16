<?php
/**
 * Tests for the Admin and Editor classes.
 *
 * @package Viget\PostTypeArchivePages
 */

/**
 * Tests for the Admin and Editor classes.
 */
class AdminTest extends VGPTAP_TestCase {

	/**
	 * add_post_state() labels an archive page with its post type.
	 */
	public function test_add_post_state() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$states = vgptap()->admin->add_post_state( [], get_post( $page_id ) );

		$this->assertSame( [ 'vgptap_archive_page' => 'Posts Archive Page' ], $states );
		$this->assertSame( [], vgptap()->admin->add_post_state( [], get_post( $this->page() ) ) );
	}

	/**
	 * get_archive_post_type() returns the assigned type, `post` for the Posts page, and nothing otherwise.
	 */
	public function test_get_archive_post_type() {
		$page_id  = $this->page();
		$posts_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );
		$this->set_static_front( $this->page(), $posts_id );

		$this->assertSame( self::POST_TYPE, vgptap()->editor->get_archive_post_type( get_post( $page_id ) ) );
		$this->assertSame( 'post', vgptap()->editor->get_archive_post_type( get_post( $posts_id ) ) );
		$this->assertSame( '', vgptap()->editor->get_archive_post_type( get_post( $this->page() ) ) );
		$this->assertSame( '', vgptap()->editor->get_archive_post_type( null ) );
	}
}
