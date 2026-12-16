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
}
