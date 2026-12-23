<?php
/**
 * Core class
 *
 * @package Viget\PostTypeArchivePages
 */

namespace Viget\PostTypeArchivePages;

/**
 * Core class
 *
 * Settings → Reading assigns a page to each post type with an archive. The
 * archive then shows at the page's path, with the page's blocks.
 *
 * The request stays the post type's archive: the main query, pagination,
 * is_post_type_archive(), body classes and SEO are the archive's. Only the
 * global post is the page, so Post Content, get_field() and other post blocks
 * read it. A Query Loop set to inherit its query lists the archive's posts.
 *
 * The blog works the same way with core's Posts page, minus the URL handling
 * core already does. It opts in when the Posts page contains an inherited
 * Query Loop.
 *
 * @package Viget\PostTypeArchivePages
 */
class Core {

	/**
	 * Option holding the page assignments: [ post_type => page_id ].
	 */
	const OPTION_NAME = 'vgptap_pages';

	/**
	 * Slug of the block template archive pages use.
	 */
	const TEMPLATE = 'archive-page';

	/**
	 * Instance of this class.
	 *
	 * @var Core|null
	 */
	private static ?Core $instance = null;

	/**
	 * Routing instance: archive paths, links and redirects.
	 *
	 * @var Routing|null
	 */
	public ?Routing $routing = null;

	/**
	 * Display instance: the page on the archive, its template and page size.
	 *
	 * @var Display|null
	 */
	public ?Display $display = null;

	/**
	 * Settings instance: the page dropdowns in Settings → Reading.
	 *
	 * @var Settings|null
	 */
	public ?Settings $settings = null;

	/**
	 * Admin instance: page labels and the admin bar link.
	 *
	 * @var Admin|null
	 */
	public ?Admin $admin = null;

	/**
	 * Editor instance: Query Loop previews in the page editor.
	 *
	 * @var Editor|null
	 */
	public ?Editor $editor = null;

	/**
	 * Auto_Assign instance: assigns pages published at an archive's address.
	 *
	 * @var Auto_Assign|null
	 */
	public ?Auto_Assign $auto_assign = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Core
	 */
	public static function get_instance(): Core {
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
	 * Initialize the plugin.
	 *
	 * @return void
	 */
	private function init(): void {
		// Load dependencies.
		require_once VGPTAP_PLUGIN_PATH . 'includes/class-routing.php';
		require_once VGPTAP_PLUGIN_PATH . 'includes/class-display.php';
		require_once VGPTAP_PLUGIN_PATH . 'includes/class-settings.php';
		require_once VGPTAP_PLUGIN_PATH . 'includes/class-admin.php';
		require_once VGPTAP_PLUGIN_PATH . 'includes/class-editor.php';
		require_once VGPTAP_PLUGIN_PATH . 'includes/class-auto-assign.php';
		require_once VGPTAP_PLUGIN_PATH . 'includes/class-github-plugin-updater.php';

		// Initialize dependencies.
		$this->routing     = Routing::get_instance();
		$this->display     = Display::get_instance();
		$this->settings    = Settings::get_instance();
		$this->admin       = Admin::get_instance();
		$this->editor      = Editor::get_instance();
		$this->auto_assign = Auto_Assign::get_instance();

		// Check for plugin updates from GitHub releases.
		new GitHub_Plugin_Updater( VGPTAP_PLUGIN_FILE, 'vigetlabs', 'viget-post-type-archive-pages' );
	}

	/**
	 * Gets the post types that can have an archive page: public, not built in, with an archive.
	 *
	 * @return string[]
	 */
	public function get_post_types(): array {
		$post_types = get_post_types(
			[
				'public'   => true,
				'_builtin' => false,
			],
			'objects'
		);

		// Viget Parts Kit's archive is its explorer, not a listing. A page there would move it.
		unset( $post_types['vgtpk_part'] );

		$names = array_keys( array_filter( $post_types, fn( $type ) => ! empty( $type->has_archive ) ) );

		/**
		 * Filters the post types that can have an archive page.
		 *
		 * @param string[] $names Post type slugs.
		 */
		return apply_filters( 'vgptap_post_types', $names );
	}

	/**
	 * Gets the page assignments, as saved, minus the front page and Posts page.
	 *
	 * @return array<string, int>
	 */
	public function get_assignments(): array {
		$reserved = $this->get_reserved_page_ids();

		return array_filter(
			$this->get_saved_assignments(),
			fn( $page_id ) => $page_id && ! \in_array( $page_id, $reserved, true )
		);
	}

	/**
	 * Gets the page assignments exactly as saved, including ones that aren't in effect.
	 *
	 * A 0 means someone removed the page, so none is assigned automatically.
	 *
	 * @return array<string, int>
	 */
	public function get_saved_assignments(): array {
		$value = get_option( self::OPTION_NAME, [] );

		return \is_array( $value ) ? array_map( 'intval', $value ) : [];
	}

	/**
	 * Gets the front page and Posts page, which can't be archive pages.
	 *
	 * An assignment saved before one of these was set is ignored rather than deleted,
	 * so it comes back if the front page or Posts page changes again.
	 *
	 * @return int[]
	 */
	public function get_reserved_page_ids(): array {
		// WordPress keeps page_on_front after switching back to "Your latest posts".
		$front_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;

		return array_values( array_filter( [ $front_id, $this->get_page_id( 'post' ) ] ) );
	}

	/**
	 * Gets the page assigned to a post type. The blog's is core's Posts page.
	 *
	 * @param string $post_type Post type slug.
	 *
	 * @return int Page ID, or 0.
	 */
	public function get_page_id( string $post_type ): int {
		if ( 'post' === $post_type ) {
			// WordPress keeps page_for_posts after switching back to "Your latest posts".
			return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
		}

		return $this->get_assignments()[ $post_type ] ?? 0;
	}

	/**
	 * Gets the post type a page is the archive page for.
	 *
	 * @param int $page_id Page ID.
	 *
	 * @return string Post type slug, or empty when it's none's.
	 */
	public function get_post_type_for_page( int $page_id ): string {
		$post_type = array_search( $page_id, $this->get_assignments(), true );

		return \is_string( $post_type ) ? $post_type : '';
	}

	/**
	 * Gets the page shown on the current request.
	 *
	 * @return \WP_Post|null
	 */
	public function get_current_page(): ?\WP_Post {
		return $this->display->get_page();
	}
}
