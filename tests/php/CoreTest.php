<?php
/**
 * Tests for the Core class.
 *
 * @package Viget\PostTypeArchivePages
 */

/**
 * Tests for the Core class.
 */
class CoreTest extends VGPTAP_TestCase {

	/**
	 * get_post_types() lists public custom post types with an archive.
	 */
	public function test_get_post_types() {
		register_post_type( 'vgptap_no_archive', [ 'public' => true ] );
		register_post_type(
			'vgptap_private',
			[
				'public'      => false,
				'has_archive' => true,
			]
		);

		$post_types = vgptap()->get_post_types();

		$this->assertContains( self::POST_TYPE, $post_types );
		$this->assertNotContains( 'vgptap_no_archive', $post_types );
		$this->assertNotContains( 'vgptap_private', $post_types );
		$this->assertNotContains( 'post', $post_types );

		unregister_post_type( 'vgptap_no_archive' );
		unregister_post_type( 'vgptap_private' );
	}

	/**
	 * get_post_types() leaves out Viget Parts Kit.
	 */
	public function test_get_post_types_excludes_parts_kit() {
		register_post_type(
			'vgtpk_part',
			[
				'public'      => true,
				'has_archive' => true,
			]
		);

		$this->assertNotContains( 'vgtpk_part', vgptap()->get_post_types() );

		unregister_post_type( 'vgtpk_part' );
	}

	/**
	 * get_post_types() passes through vgptap_post_types.
	 */
	public function test_get_post_types_filter() {
		add_filter( 'vgptap_post_types', '__return_empty_array' );

		$this->assertSame( [], vgptap()->get_post_types() );

		remove_filter( 'vgptap_post_types', '__return_empty_array' );
	}

	/**
	 * get_page_id() returns the assigned page, or 0.
	 */
	public function test_get_page_id() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$this->assertSame( $page_id, vgptap()->get_page_id( self::POST_TYPE ) );
		$this->assertSame( 0, vgptap()->get_page_id( 'vgptap_unassigned' ) );
	}

	/**
	 * get_page_id( 'post' ) returns the Posts page only with a static homepage.
	 */
	public function test_get_page_id_for_posts() {
		$front_id = $this->page();
		$posts_id = $this->page();
		$this->set_static_front( $front_id, $posts_id );

		$this->assertSame( $posts_id, vgptap()->get_page_id( 'post' ) );

		update_option( 'show_on_front', 'posts' );

		$this->assertSame( 0, vgptap()->get_page_id( 'post' ) );
	}

	/**
	 * get_assignments() ignores the front page and Posts page without deleting them.
	 */
	public function test_get_assignments_ignores_reserved_pages() {
		$front_id = $this->page();
		$posts_id = $this->page();
		$this->assign( [ self::POST_TYPE => $front_id ] );
		$this->set_static_front( $front_id, $posts_id );

		$this->assertSame( [], vgptap()->get_assignments() );

		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', 0 );

		$this->assertSame( [ self::POST_TYPE => $front_id ], vgptap()->get_assignments() );
	}

	/**
	 * get_post_type_for_page() returns the post type a page is assigned to.
	 */
	public function test_get_post_type_for_page() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$this->assertSame( self::POST_TYPE, vgptap()->get_post_type_for_page( $page_id ) );
		$this->assertSame( '', vgptap()->get_post_type_for_page( $this->page() ) );
	}

	/**
	 * WordPress keeps page_on_front after switching back to latest posts, and the page works as an archive page again.
	 */
	public function test_former_homepage_is_not_reserved() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', $page_id );

		$this->assertSame( $page_id, vgptap()->get_page_id( self::POST_TYPE ) );
	}
}
