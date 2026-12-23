<?php
/**
 * Shared base test case.
 *
 * @package Viget\PostTypeArchivePages
 */

use Viget\PostTypeArchivePages\Core;
use Viget\PostTypeArchivePages\Display;
use Viget\PostTypeArchivePages\Routing;

/**
 * Shared base test case with a post type, pages, and state resets.
 */
abstract class VGPTAP_TestCase extends WP_UnitTestCase {

	/**
	 * Post type with an archive, registered for each test.
	 */
	const POST_TYPE = 'vgptap_resource';

	/**
	 * Registers the post type and resets the plugin's per-request state.
	 */
	public function set_up() {
		parent::set_up();

		register_post_type(
			self::POST_TYPE,
			[
				'public'      => true,
				'has_archive' => true,
			]
		);

		$this->reset_state();
	}

	/**
	 * Unregisters the post type.
	 */
	public function tear_down() {
		unregister_post_type( self::POST_TYPE );
		$this->reset_state();

		parent::tear_down();
	}

	/**
	 * Resets the cached paths, the page shown and settings errors, which last for a request.
	 *
	 * @return void
	 */
	protected function reset_state(): void {
		$GLOBALS['wp_settings_errors'] = []; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->set_private( Routing::get_instance(), 'paths', null );
		$this->set_private( Routing::get_instance(), 'paths_rebuilt', false );
		$this->set_private( Display::get_instance(), 'page', null );
		$this->set_private( Display::get_instance(), 'post_template_depth', 0 );
	}

	/**
	 * Registers the post type again, as the next request would, so it picks up its page's path.
	 *
	 * @return void
	 */
	protected function register_again(): void {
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
	 * Sets a private property.
	 *
	 * @param object $instance Object.
	 * @param string $property Property name.
	 * @param mixed  $value    Value.
	 *
	 * @return void
	 */
	protected function set_private( object $instance, string $property, $value ): void {
		$reflection = new ReflectionProperty( $instance, $property );
		$reflection->setAccessible( true );
		$reflection->setValue( $instance, $value );
	}

	/**
	 * Creates a page.
	 *
	 * @param array $args Post arguments.
	 *
	 * @return int
	 */
	protected function page( array $args = [] ): int {
		return self::factory()->post->create(
			array_merge(
				[
					'post_type'   => 'page',
					'post_status' => 'publish',
				],
				$args
			)
		);
	}

	/**
	 * Saves page assignments as if from Settings → Reading.
	 *
	 * @param array<string, int> $assignments Post type => page ID.
	 *
	 * @return void
	 */
	protected function assign( array $assignments ): void {
		update_option( Core::OPTION_NAME, $assignments );
	}

	/**
	 * Sets a static homepage and Posts page.
	 *
	 * @param int $front_id Front page ID.
	 * @param int $posts_id Posts page ID.
	 *
	 * @return void
	 */
	protected function set_static_front( int $front_id, int $posts_id ): void {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front_id );
		update_option( 'page_for_posts', $posts_id );
	}
}
