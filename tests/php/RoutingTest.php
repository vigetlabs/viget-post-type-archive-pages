<?php
/**
 * Tests for the Routing class.
 *
 * @package Viget\PostTypeArchivePages
 */

use Viget\PostTypeArchivePages\Core;
use Viget\PostTypeArchivePages\Routing;

/**
 * Tests for the Routing class.
 */
class RoutingTest extends VGPTAP_TestCase {

	/**
	 * get_paths() builds each archive's path from its page, nested parents included.
	 */
	public function test_get_paths_uses_page_path() {
		$parent_id = $this->page( [ 'post_name' => 'about' ] );
		$page_id   = $this->page(
			[
				'post_name'   => 'resources',
				'post_parent' => $parent_id,
			]
		);
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$this->assertSame( [ self::POST_TYPE => 'about/resources' ], vgptap()->routing->get_paths() );
		$this->assertSame( [ self::POST_TYPE => 'about/resources' ], get_option( Routing::PATHS_OPTION ) );
	}

	/**
	 * get_paths() leaves out pages visitors can't see.
	 */
	public function test_get_paths_skips_unpublished_pages() {
		$page_id = $this->page(
			[
				'post_name'   => 'resources',
				'post_status' => 'draft',
			]
		);
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$this->assertSame( [], vgptap()->routing->get_paths() );
	}

	/**
	 * set_archive_path() sets has_archive to the page's path, only for post types with an archive.
	 */
	public function test_set_archive_path() {
		update_option( Routing::PATHS_OPTION, [ self::POST_TYPE => 'resources' ] );

		$this->assertSame( [ 'has_archive' => 'resources' ], vgptap()->routing->set_archive_path( [ 'has_archive' => true ], self::POST_TYPE ) );
		$this->assertSame( [ 'has_archive' => false ], vgptap()->routing->set_archive_path( [ 'has_archive' => false ], self::POST_TYPE ) );
	}

	/**
	 * Saving assignments clears the stored paths.
	 */
	public function test_saving_assignments_clears_paths() {
		update_option( Routing::PATHS_OPTION, [ self::POST_TYPE => 'old' ] );

		$this->assign( [ self::POST_TYPE => $this->page() ] );

		$this->assertFalse( get_option( Routing::PATHS_OPTION ) );
	}

	/**
	 * Changing the slug of a page above an archive page clears the stored paths.
	 */
	public function test_moving_a_parent_clears_paths() {
		$parent_id = $this->page( [ 'post_name' => 'about' ] );
		$page_id   = $this->page( [ 'post_parent' => $parent_id ] );
		$this->assign( [ self::POST_TYPE => $page_id ] );
		update_option( Routing::PATHS_OPTION, [ self::POST_TYPE => 'old' ] );

		wp_update_post(
			[
				'ID'        => $parent_id,
				'post_name' => 'company',
			]
		);

		$this->assertFalse( get_option( Routing::PATHS_OPTION ) );
	}

	/**
	 * Editing an unrelated page leaves the stored paths alone.
	 */
	public function test_unrelated_page_keeps_paths() {
		$this->assign( [ self::POST_TYPE => $this->page() ] );
		update_option( Routing::PATHS_OPTION, [ self::POST_TYPE => 'kept' ] );

		wp_update_post(
			[
				'ID'        => $this->page(),
				'post_name' => 'renamed',
			]
		);

		$this->assertSame( [ self::POST_TYPE => 'kept' ], get_option( Routing::PATHS_OPTION ) );
	}

	/**
	 * Unpublishing an archive page clears the stored paths.
	 */
	public function test_status_change_clears_paths() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );
		update_option( Routing::PATHS_OPTION, [ self::POST_TYPE => 'old' ] );

		wp_update_post(
			[
				'ID'          => $page_id,
				'post_status' => 'draft',
			]
		);

		$this->assertFalse( get_option( Routing::PATHS_OPTION ) );
	}

	/**
	 * Permanently deleting an archive page clears the stored paths.
	 */
	public function test_delete_clears_paths() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );
		update_option( Routing::PATHS_OPTION, [ self::POST_TYPE => 'old' ] );

		wp_delete_post( $page_id, true );

		$this->assertFalse( get_option( Routing::PATHS_OPTION ) );
	}

	/**
	 * filter_page_link() points an archive page at its archive and leaves other pages alone.
	 */
	public function test_filter_page_link() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$this->assertSame( get_post_type_archive_link( self::POST_TYPE ), vgptap()->routing->filter_page_link( 'https://example.org/page/', $page_id ) );
		$this->assertSame( 'https://example.org/other/', vgptap()->routing->filter_page_link( 'https://example.org/other/', $this->page() ) );
	}

	/**
	 * deactivate() clears the stored paths and rewrite rules.
	 */
	public function test_deactivate() {
		update_option( Routing::PATHS_OPTION, [ self::POST_TYPE => 'resources' ] );
		update_option( 'rewrite_rules', [ 'x' => 'y' ] );

		vgptap()->routing->deactivate();

		$this->assertFalse( get_option( Routing::PATHS_OPTION ) );
		$this->assertEmpty( get_option( 'rewrite_rules' ) );
	}

	/**
	 * With pretty permalinks, the page's path resolves to the archive, page 2 included.
	 */
	public function test_page_path_serves_archive() {
		$this->set_permalink_structure( '/%postname%/' );
		$page_id = $this->page( [ 'post_name' => 'resources' ] );
		$this->assign( [ self::POST_TYPE => $page_id ] );
		self::factory()->post->create_many( 2, [ 'post_type' => self::POST_TYPE ] );
		update_option( 'posts_per_page', 1 );
		$this->register_again();

		$this->assertSame( home_url( '/resources/' ), get_post_type_archive_link( self::POST_TYPE ) );
		$this->assertSame( home_url( '/resources/' ), get_permalink( $page_id ) );

		$this->go_to( home_url( '/resources/' ) );
		$this->assertTrue( is_post_type_archive( self::POST_TYPE ) );
		$this->assertFalse( is_page() );

		$this->go_to( home_url( '/resources/page/2/' ) );
		$this->assertTrue( is_post_type_archive( self::POST_TYPE ) );
		$this->assertSame( 2, get_query_var( 'paged' ) );
		$this->assertTrue( have_posts() );
	}

	/**
	 * An archive page's own URL redirects permanently to the archive.
	 */
	public function test_page_redirects_to_archive() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$this->go_to( add_query_arg( 'page_id', $page_id, home_url( '/' ) ) );

		$this->assertSame( [ get_post_type_archive_link( self::POST_TYPE ), 301 ], $this->catch_redirect() );
	}

	/**
	 * Other pages, and previews of an archive page, don't redirect.
	 */
	public function test_other_pages_and_previews_do_not_redirect() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$this->go_to( add_query_arg( 'page_id', $this->page(), home_url( '/' ) ) );
		$this->assertTrue( is_page() );
		$this->assertNull( $this->catch_redirect() );

		$this->go_to(
			add_query_arg(
				[
					'page_id' => $page_id,
					'preview' => 'true',
				],
				home_url( '/' )
			)
		);
		$this->assertTrue( is_preview() );
		$this->assertNull( $this->catch_redirect() );
	}

	/**
	 * Uninstalling deletes the plugin's options and keeps the pages.
	 */
	public function test_uninstall() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );
		update_option( Routing::PATHS_OPTION, [ self::POST_TYPE => 'resources' ] );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', plugin_basename( VGPTAP_PLUGIN_FILE ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core's constant.
		}
		require VGPTAP_PLUGIN_PATH . 'uninstall.php';

		$this->assertFalse( get_option( Core::OPTION_NAME ) );
		$this->assertFalse( get_option( Routing::PATHS_OPTION ) );
		$this->assertSame( 'publish', get_post_status( $page_id ) );
	}

	/**
	 * Registers the post type again, as the next request would, so it picks up its page's path.
	 *
	 * @return void
	 */
	private function register_again(): void {
		$this->reset_state();
		unregister_post_type( self::POST_TYPE );
		register_post_type(
			self::POST_TYPE,
			[
				'public'      => true,
				'has_archive' => true,
			]
		);
		vgptap()->routing->flush_rewrite_rules();
	}

	/**
	 * Runs the redirect, stopping before it exits.
	 *
	 * @return array|null Location and status, or null when nothing redirects.
	 */
	private function catch_redirect(): ?array {
		$redirect = null;
		$callback = function ( $location, $status ) use ( &$redirect ) {
			$redirect = [ $location, $status ];
			throw new RuntimeException( 'Redirected' );
		};
		add_filter( 'wp_redirect', $callback, 10, 2 );

		try {
			vgptap()->routing->redirect_page_to_archive();
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'Redirected', $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $callback );
		}

		return $redirect;
	}

	/**
	 * An archive page's sample permalink keeps the slug placeholder the editor needs.
	 */
	public function test_sample_permalink_keeps_placeholder() {
		$this->set_permalink_structure( '/%postname%/' );
		$page_id = $this->page( [ 'post_name' => 'resources' ] );
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$this->assertSame( [ home_url( '/%pagename%/' ), 'resources' ], get_sample_permalink( $page_id ) );
	}

	/**
	 * With the archive's rewrite rule missing, its URL shows the page instead of redirecting to itself, and the next request restores the rule.
	 */
	public function test_missing_rewrite_rule_does_not_loop() {
		$this->set_permalink_structure( '/%postname%/' );
		$page_id = $this->page( [ 'post_name' => 'library' ] );
		$this->assign( [ self::POST_TYPE => $page_id ] );
		$this->register_again();

		$rules = array_filter( get_option( 'rewrite_rules' ), fn( $rule ) => ! str_contains( $rule, 'post_type=' . self::POST_TYPE ) );
		update_option( 'rewrite_rules', $rules );
		$GLOBALS['wp_rewrite']->rules = null;

		$this->go_to( home_url( '/library/' ) );
		$this->assertTrue( is_page( $page_id ) );
		$this->assertNull( $this->catch_redirect() );
		$this->assertFalse( get_option( Routing::PATHS_OPTION ) );

		$this->register_again();
		$this->go_to( home_url( '/library/' ) );
		$this->assertTrue( is_post_type_archive( self::POST_TYPE ) );
	}
}
