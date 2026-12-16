<?php
/**
 * Admin class
 *
 * @package Viget\PostTypeArchivePages
 */

namespace Viget\PostTypeArchivePages;

/**
 * Labels archive pages in the Pages list, and links the archive to its page in the admin bar.
 *
 * @package Viget\PostTypeArchivePages
 */
class Admin {

	/**
	 * Instance of this class.
	 *
	 * @var Admin|null
	 */
	private static ?Admin $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Admin
	 */
	public static function get_instance(): Admin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->init();
	}

	/**
	 * Initialize the hooks.
	 *
	 * @return void
	 */
	private function init(): void {
		add_filter( 'display_post_states', [ $this, 'add_post_state' ], 10, 2 );
		add_action( 'admin_bar_menu', [ $this, 'add_edit_node' ], 80 );
	}

	/**
	 * Labels an archive page in the Pages list, like core's "Posts Page".
	 *
	 * @param string[] $states Post states.
	 * @param \WP_Post $post   Post.
	 *
	 * @return string[]
	 */
	public function add_post_state( array $states, \WP_Post $post ): array {
		$post_type = vgptap()->get_post_type_for_page( $post->ID );
		$object    = $post_type ? get_post_type_object( $post_type ) : null;

		if ( $object ) {
			/* translators: %s: Post type plural name. */
			$states['vgptap_archive_page'] = sprintf( __( '%s Archive Page', 'viget-post-type-archive-pages' ), $object->labels->name );
		}

		return $states;
	}

	/**
	 * Adds Edit Page to the admin bar when an archive page is shown.
	 *
	 * @param \WP_Admin_Bar $admin_bar Admin bar.
	 *
	 * @return void
	 */
	public function add_edit_node( \WP_Admin_Bar $admin_bar ): void {
		$page = vgptap()->get_current_page();

		// On the blog, core already adds Edit Page for the Posts page.
		$url = $page && ! is_admin() && ! is_home() ? get_edit_post_link( $page->ID, 'url' ) : '';

		if ( ! $url ) {
			return;
		}

		$admin_bar->add_node(
			[
				'id'    => 'vgptap-edit-archive-page',
				'title' => __( 'Edit Page', 'viget-post-type-archive-pages' ),
				'href'  => $url,
			]
		);
	}
}
