<?php
/**
 * Tests for the Settings class.
 *
 * @package Viget\PostTypeArchivePages
 */

/**
 * Tests for the Settings class.
 */
class SettingsTest extends VGPTAP_TestCase {

	/**
	 * sanitize_settings() keeps a page per known post type.
	 */
	public function test_sanitize_keeps_valid_assignments() {
		$page_id = $this->page();

		$this->assertSame(
			[ self::POST_TYPE => $page_id ],
			vgptap()->settings->sanitize_settings(
				[
					self::POST_TYPE    => (string) $page_id,
					'vgptap_not_typed' => $page_id,
				]
			)
		);
	}

	/**
	 * sanitize_settings() rejects non-pages, the front page and the Posts page.
	 */
	public function test_sanitize_rejects_invalid_pages() {
		$post_id  = self::factory()->post->create();
		$front_id = $this->page();
		$posts_id = $this->page();
		$this->set_static_front( $front_id, $posts_id );

		foreach ( [ $post_id, $front_id, $posts_id, 0 ] as $page_id ) {
			$this->assertSame( [], vgptap()->settings->sanitize_settings( [ self::POST_TYPE => $page_id ] ) );
		}
	}

	/**
	 * sanitize_settings() rejects a page already assigned to another post type.
	 */
	public function test_sanitize_rejects_duplicates() {
		register_post_type(
			'vgptap_event',
			[
				'public'      => true,
				'has_archive' => true,
			]
		);
		$page_id = $this->page();

		$this->assertCount(
			1,
			vgptap()->settings->sanitize_settings(
				[
					self::POST_TYPE => $page_id,
					'vgptap_event'  => $page_id,
				]
			)
		);

		unregister_post_type( 'vgptap_event' );
	}

	/**
	 * sanitize_settings() returns an empty array for anything but an array.
	 */
	public function test_sanitize_non_array() {
		$this->assertSame( [], vgptap()->settings->sanitize_settings( 'nope' ) );
	}

	/**
	 * Saving keeps an assignment whose page became the homepage, so it comes back later.
	 */
	public function test_sanitize_keeps_saved_page_that_became_reserved() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );
		$this->set_static_front( $page_id, $this->page() );

		$this->assertStringContainsString( 'value="' . $page_id . '" selected', $this->render_field() );
		$this->assertSame( [ self::POST_TYPE => $page_id ], vgptap()->settings->sanitize_settings( [ self::POST_TYPE => $page_id ] ) );
		$this->assertSame( [], get_settings_errors( 'vgptap_pages' ) );
	}

	/**
	 * The dropdown lists unpublished pages with their status, so saving doesn't drop one.
	 */
	public function test_dropdown_lists_unpublished_pages() {
		$draft_id = $this->page(
			[
				'post_title'  => 'Library',
				'post_status' => 'draft',
			]
		);
		$child_id = $this->page( [ 'post_parent' => $draft_id ] );
		$this->assign( [ self::POST_TYPE => $draft_id ] );

		$html = $this->render_field();

		$this->assertMatchesRegularExpression( '/value="' . $draft_id . '" selected=[^>]*>Library \(Draft\)</', $html );
		$this->assertStringContainsString( 'value="' . $child_id . '"', $html );
		$this->assertStringContainsString( 'until this page is published', $html );
	}

	/**
	 * The saved page stays in the dropdown while it's in the trash. Other trashed pages aren't listed.
	 */
	public function test_dropdown_lists_saved_page_in_trash() {
		$page_id  = $this->page();
		$other_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );
		wp_trash_post( $page_id );
		wp_trash_post( $other_id );

		$html = $this->render_field();

		$this->assertStringContainsString( 'value="' . $page_id . '" selected', $html );
		$this->assertStringNotContainsString( 'value="' . $other_id . '"', $html );
	}

	/**
	 * A rejected choice leaves the saved page in place and says why.
	 */
	public function test_rejected_choice_keeps_saved_page_and_adds_error() {
		$page_id  = $this->page();
		$front_id = $this->page( [ 'post_title' => 'Home' ] );
		$this->assign( [ self::POST_TYPE => $page_id ] );
		$this->set_static_front( $front_id, $this->page() );

		$this->assertSame( [ self::POST_TYPE => $page_id ], vgptap()->settings->sanitize_settings( [ self::POST_TYPE => $front_id ] ) );

		$errors = get_settings_errors( 'vgptap_pages' );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( '“Home” is the homepage or Posts page', $errors[0]['message'] );
	}

	/**
	 * Two post types can swap pages in one save.
	 */
	public function test_sanitize_allows_swap() {
		register_post_type(
			'vgptap_event',
			[
				'public'      => true,
				'has_archive' => true,
			]
		);
		$first  = $this->page();
		$second = $this->page();
		$this->assign(
			[
				self::POST_TYPE => $first,
				'vgptap_event'  => $second,
			]
		);
		$swapped = [
			self::POST_TYPE => $second,
			'vgptap_event'  => $first,
		];

		$this->assertSame( $swapped, vgptap()->settings->sanitize_settings( $swapped ) );

		unregister_post_type( 'vgptap_event' );
	}

	/**
	 * Saving keeps the assignment of a post type that isn't registered right now.
	 */
	public function test_sanitize_keeps_unregistered_post_type() {
		$page_id = $this->page();
		$this->assign( [ 'vgptap_inactive' => $page_id ] );

		$this->assertSame( [ 'vgptap_inactive' => $page_id ], vgptap()->settings->sanitize_settings( [ self::POST_TYPE => '0' ] ) );
	}

	/**
	 * Renders the post type's field.
	 *
	 * @return string
	 */
	private function render_field(): string {
		set_current_screen( 'options-reading' );

		ob_start();
		vgptap()->settings->render_page_field(
			[
				'post_type' => self::POST_TYPE,
				'label_for' => 'vgptap_page_' . self::POST_TYPE,
			]
		);

		return ob_get_clean();
	}

	/**
	 * The field says so when the permalink structure puts the archive somewhere other than the page's address.
	 */
	public function test_field_note_for_permalink_front() {
		$page_id = $this->page( [ 'post_name' => 'library' ] );
		$this->assign( [ self::POST_TYPE => $page_id ] );

		$this->set_permalink_structure( '/%postname%/' );
		$this->register_again();
		$this->assertSame( '', vgptap()->settings->get_field_note( self::POST_TYPE, $page_id ) );

		$this->set_permalink_structure( '/blog/%postname%/' );
		$this->register_again();
		$note = vgptap()->settings->get_field_note( self::POST_TYPE, $page_id );
		$this->assertStringContainsString( home_url( '/blog/library/' ) . ', not /library/', $note );
		$this->assertStringContainsString( 'start with /blog/', $note );

		get_post_type_object( self::POST_TYPE )->rewrite['with_front'] = false;
		$this->assertSame( '', vgptap()->settings->get_field_note( self::POST_TYPE, $page_id ) );
	}

	/**
	 * Saving keeps the assignment of a post type that vgptap_post_types leaves out, since it has no field.
	 */
	public function test_sanitize_keeps_filtered_post_type() {
		$page_id = $this->page();
		$this->assign( [ self::POST_TYPE => $page_id ] );
		add_filter( 'vgptap_post_types', '__return_empty_array' );

		$this->assertSame( [ self::POST_TYPE => $page_id ], vgptap()->settings->sanitize_settings( [] ) );

		remove_filter( 'vgptap_post_types', '__return_empty_array' );
	}
}
