<?php
/**
 * Tests for the Display class.
 *
 * @package Viget\PostTypeArchivePages
 */

use Viget\PostTypeArchivePages\Core;

/**
 * Tests for the Display class.
 */
class DisplayTest extends VGPTAP_TestCase {

	/**
	 * An inherited Query Loop.
	 */
	const QUERY_LOOP = '<!-- wp:query {"query":{"inherit":true}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->';

	/**
	 * Visits the post type archive with an assigned page.
	 *
	 * @param array $page_args Page arguments.
	 *
	 * @return int Page ID.
	 */
	protected function visit_archive( array $page_args = [] ): int {
		$page_id = $this->page( $page_args );
		$this->assign( [ self::POST_TYPE => $page_id ] );
		self::factory()->post->create_many( 2, [ 'post_type' => self::POST_TYPE ] );

		$this->go_to( add_query_arg( 'post_type', self::POST_TYPE, home_url( '/' ) ) );
		vgptap()->display->set_up_page();

		return $page_id;
	}

	/**
	 * On an archive with a page, the page becomes the global post and the main query's post.
	 */
	public function test_set_up_page_makes_page_global() {
		$page_id = $this->visit_archive();

		$this->assertTrue( is_post_type_archive( self::POST_TYPE ) );
		$this->assertSame( $page_id, vgptap()->get_current_page()->ID );
		$this->assertSame( $page_id, get_the_ID() );
		$this->assertSame( $page_id, $GLOBALS['wp_query']->post->ID );
	}

	/**
	 * A draft page isn't shown to visitors.
	 */
	public function test_set_up_page_skips_drafts() {
		$this->visit_archive( [ 'post_status' => 'draft' ] );

		$this->assertNull( vgptap()->get_current_page() );
	}

	/**
	 * The blog uses the Posts page only when it contains an inherited Query Loop.
	 */
	public function test_blog_opts_in_with_a_query_loop() {
		$posts_id = $this->page();
		$this->set_static_front( $this->page(), $posts_id );

		$this->go_to( get_permalink( $posts_id ) );
		vgptap()->display->set_up_page();

		$this->assertTrue( is_home() );
		$this->assertNull( vgptap()->get_current_page() );

		wp_update_post(
			[
				'ID'           => $posts_id,
				'post_content' => self::QUERY_LOOP,
			]
		);
		$this->go_to( get_permalink( $posts_id ) );
		vgptap()->display->set_up_page();

		$this->assertSame( $posts_id, vgptap()->get_current_page()->ID );
	}

	/**
	 * has_inherited_query() finds nested Query Loops, and counts a missing inherit as on.
	 */
	public function test_has_inherited_query() {
		$display = vgptap()->display;

		$this->assertTrue( $display->has_inherited_query( parse_blocks( '<!-- wp:group --><div class="wp-block-group">' . self::QUERY_LOOP . '</div><!-- /wp:group -->' ) ) );
		$this->assertTrue( $display->has_inherited_query( parse_blocks( '<!-- wp:query --><div class="wp-block-query"></div><!-- /wp:query -->' ) ) );
		$this->assertFalse( $display->has_inherited_query( parse_blocks( '<!-- wp:query {"query":{"inherit":false}} --><div class="wp-block-query"></div><!-- /wp:query -->' ) ) );
		$this->assertFalse( $display->has_inherited_query( parse_blocks( '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->' ) ) );
	}

	/**
	 * add_template() puts the Archive Page template first only when a page is shown.
	 */
	public function test_add_template() {
		$this->assertSame( [ 'archive' ], vgptap()->display->add_template( [ 'archive' ] ) );

		$this->visit_archive();

		$this->assertSame( [ Core::TEMPLATE, 'archive' ], vgptap()->display->add_template( [ 'archive' ] ) );
	}

	/**
	 * After a Query Loop renders, the page is the main query's post again.
	 */
	public function test_page_restored_after_query_loop() {
		$page_id = $this->visit_archive();

		do_blocks( self::QUERY_LOOP );
		wp_reset_postdata();

		$this->assertSame( $page_id, $GLOBALS['wp_query']->post->ID );
		$this->assertSame( $page_id, get_the_ID() );
	}

	/**
	 * A nested Post Template doesn't restore the page; only the outermost does.
	 */
	public function test_nested_post_template_waits_for_outermost() {
		$page_id = $this->visit_archive();
		$display = vgptap()->display;
		$block   = [ 'blockName' => 'core/post-template' ];
		$post_id = self::factory()->post->create();

		$display->count_post_template( null, $block );
		$display->count_post_template( null, $block );
		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$display->restore_page( '' );
		$this->assertSame( $post_id, $GLOBALS['post']->ID );

		$display->restore_page( '' );
		$this->assertSame( $page_id, $GLOBALS['post']->ID );
	}

	/**
	 * set_posts_per_page() applies vgptap_posts_per_page on archives with a page.
	 */
	public function test_posts_per_page_filter() {
		$callback = fn() => 1;
		add_filter( 'vgptap_posts_per_page', $callback );

		$this->visit_archive();

		$this->assertSame( 1, (int) get_query_var( 'posts_per_page' ) );

		remove_filter( 'vgptap_posts_per_page', $callback );
	}

	/**
	 * A draft page shows in a preview to someone who can edit it, and to no one else.
	 */
	public function test_draft_preview_needs_permission() {
		$page_id = $this->page( [ 'post_status' => 'draft' ] );
		$this->assign( [ self::POST_TYPE => $page_id ] );
		$url = add_query_arg(
			[
				'post_type' => self::POST_TYPE,
				'preview'   => 'true',
			],
			home_url( '/' )
		);

		$this->go_to( $url );
		vgptap()->display->set_up_page();
		$this->assertNull( vgptap()->get_current_page() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->go_to( $url );
		vgptap()->display->set_up_page();
		$this->assertSame( $page_id, vgptap()->get_current_page()->ID );
	}

	/**
	 * An archive with no page assigned is left alone.
	 */
	public function test_archive_without_page_is_unchanged() {
		$post_id = self::factory()->post->create( [ 'post_type' => self::POST_TYPE ] );

		$this->go_to( add_query_arg( 'post_type', self::POST_TYPE, home_url( '/' ) ) );
		vgptap()->display->set_up_page();

		$this->assertNull( vgptap()->get_current_page() );
		$this->assertSame( $post_id, $GLOBALS['wp_query']->post->ID );
	}

	/**
	 * The Archive Page template is registered.
	 */
	public function test_template_is_registered() {
		$this->assertTrue( WP_Block_Templates_Registry::get_instance()->is_registered( 'viget-post-type-archive-pages//' . Core::TEMPLATE ) );
	}

	/**
	 * Content after a More block shows, before and after a Query Loop.
	 */
	public function test_content_after_more_shows() {
		$this->visit_archive( [ 'post_content' => "Before\n<!--more-->\nAfter" ] );

		$this->assertStringContainsString( 'After', get_the_content() );

		do_blocks( self::QUERY_LOOP );

		$this->assertStringContainsString( 'After', get_the_content() );
	}
}
