<?php
/**
 * Routing class
 *
 * @package Viget\PostTypeArchivePages
 */

namespace Viget\PostTypeArchivePages;

/**
 * Serves each archive at its page's path, and points the page's own URL there.
 *
 * @package Viget\PostTypeArchivePages
 */
class Routing {

	/**
	 * Option holding [ post_type => archive path ], built from the assigned pages.
	 *
	 * Deleted when a path may have changed, and rebuilt on the next request.
	 */
	const PATHS_OPTION = 'vgptap_paths';

	/**
	 * Options whose changes can move an archive: the assignments, and the front page and Posts page, which can't be archive pages.
	 */
	const WATCHED_OPTIONS = [ Core::OPTION_NAME, 'show_on_front', 'page_on_front', 'page_for_posts' ];

	/**
	 * Instance of this class.
	 *
	 * @var Routing|null
	 */
	private static ?Routing $instance = null;

	/**
	 * Archive paths, once read or built on this request.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $paths = null;

	/**
	 * Whether this request rebuilt the paths, so rewrite rules need flushing.
	 *
	 * @var bool
	 */
	private bool $paths_rebuilt = false;

	/**
	 * Get the singleton instance.
	 *
	 * @return Routing
	 */
	public static function get_instance(): Routing {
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
		// Serve each archive at its page's path.
		add_filter( 'register_post_type_args', [ $this, 'set_archive_path' ], 10, 2 );
		add_action( 'wp_loaded', [ $this, 'flush_rewrite_rules' ] );

		// Rebuild the paths when one may have changed.
		foreach ( self::WATCHED_OPTIONS as $option ) {
			add_action( 'add_option_' . $option, [ $this, 'clear_paths' ] );
			add_action( 'update_option_' . $option, [ $this, 'clear_paths' ] );
			add_action( 'delete_option_' . $option, [ $this, 'clear_paths' ] );
		}

		add_action( 'post_updated', [ $this, 'clear_paths_on_page_move' ], 10, 3 );
		add_action( 'transition_post_status', [ $this, 'clear_paths_on_status_change' ], 10, 3 );
		add_action( 'before_delete_post', [ $this, 'clear_paths_on_delete' ], 10, 2 );

		// Link archive pages to their archives.
		add_filter( 'page_link', [ $this, 'filter_page_link' ], 10, 3 );
		add_action( 'template_redirect', [ $this, 'redirect_page_to_archive' ] );

		// Put archives back at their own paths.
		register_deactivation_hook( VGPTAP_PLUGIN_FILE, [ $this, 'deactivate' ] );
	}

	/**
	 * Sets a post type's archive path to its page's path.
	 *
	 * @param array  $args      Post type arguments.
	 * @param string $post_type Post type slug.
	 *
	 * @return array
	 */
	public function set_archive_path( array $args, string $post_type ): array {
		if ( empty( $args['has_archive'] ) ) {
			return $args;
		}

		$path = $this->get_paths()[ $post_type ] ?? '';

		if ( $path ) {
			$args['has_archive'] = $path;
		}

		return $args;
	}

	/**
	 * Flushes rewrite rules after a rebuild, once post types have registered with the new paths.
	 *
	 * @return void
	 */
	public function flush_rewrite_rules(): void {
		if ( $this->paths_rebuilt ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Gets the archive paths by post type.
	 *
	 * Read from a stored option, so requests don't look up pages. When the
	 * option is missing, the paths are built from the assigned pages and stored.
	 *
	 * @return array<string, string>
	 */
	public function get_paths(): array {
		if ( null !== $this->paths ) {
			return $this->paths;
		}

		$stored = get_option( self::PATHS_OPTION );

		if ( \is_array( $stored ) ) {
			$this->paths = $stored;
			return $this->paths;
		}

		$this->paths = [];

		foreach ( vgptap()->get_assignments() as $post_type => $page_id ) {
			$page = get_post( $page_id );

			// Unpublished pages don't move the archive; visitors couldn't see them there anyway.
			if ( $page && 'page' === $page->post_type && $page->post_name && is_post_publicly_viewable( $page ) ) {
				$this->paths[ $post_type ] = get_page_uri( $page );
			}
		}

		update_option( self::PATHS_OPTION, $this->paths, true );
		$this->paths_rebuilt = true;

		return $this->paths;
	}

	/**
	 * Clears the stored paths, so the next request rebuilds them.
	 *
	 * The rebuild waits for the next request because post types have already
	 * registered on this one.
	 *
	 * @return void
	 */
	public function clear_paths(): void {
		delete_option( self::PATHS_OPTION );
	}

	/**
	 * Clears the stored paths when an archive page, or a page above one, changes slug or parent.
	 *
	 * @param int      $post_id     Post ID.
	 * @param \WP_Post $post_after  Post after the update.
	 * @param \WP_Post $post_before Post before the update.
	 *
	 * @return void
	 */
	public function clear_paths_on_page_move( int $post_id, \WP_Post $post_after, \WP_Post $post_before ): void {
		if ( 'page' !== $post_after->post_type ) {
			return;
		}

		$moved = $post_after->post_name !== $post_before->post_name
			|| $post_after->post_parent !== $post_before->post_parent;

		if ( $moved && $this->is_in_archive_path( $post_id ) ) {
			$this->clear_paths();
		}
	}

	/**
	 * Clears the stored paths when an archive page, or a page above one, changes status.
	 *
	 * Covers scheduled pages that publish on cron, which doesn't fire post_updated.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 *
	 * @return void
	 */
	public function clear_paths_on_status_change( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( $new_status !== $old_status && 'page' === $post->post_type && $this->is_in_archive_path( $post->ID ) ) {
			$this->clear_paths();
		}
	}

	/**
	 * Clears the stored paths when an archive page, or a page above one, is deleted without the trash.
	 *
	 * Runs before deletion, while child pages still list it as their parent.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 *
	 * @return void
	 */
	public function clear_paths_on_delete( int $post_id, \WP_Post $post ): void {
		if ( 'page' === $post->post_type && $this->is_in_archive_path( $post_id ) ) {
			$this->clear_paths();
		}
	}

	/**
	 * Whether a page is an archive page or above one, so its path is part of an archive's.
	 *
	 * @param int $post_id Page ID.
	 *
	 * @return bool
	 */
	public function is_in_archive_path( int $post_id ): bool {
		foreach ( vgptap()->get_assignments() as $page_id ) {
			if ( $page_id === $post_id || \in_array( $post_id, get_post_ancestors( $page_id ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Links an archive page to its archive.
	 *
	 * Sample links stay as they are. They hold a placeholder for the slug, and
	 * the editor only lets the slug be edited when it finds one.
	 *
	 * @param string $link    Page URL.
	 * @param int    $page_id Page ID.
	 * @param bool   $sample  Whether it's a sample permalink.
	 *
	 * @return string
	 */
	public function filter_page_link( string $link, int $page_id, bool $sample = false ): string {
		if ( $sample ) {
			return $link;
		}

		$archive = $this->get_archive_link( $page_id );

		return $archive ? $archive : $link;
	}

	/**
	 * Redirects an archive page's own URL to its archive. Previews stay put.
	 *
	 * When the archive's rewrite rule is missing, the archive's URL loads the
	 * page. Redirecting would loop, so the page shows instead, and clearing the
	 * paths has the next request flush the rules. The rule goes missing when
	 * they're flushed while the plugin registering the post type is off.
	 *
	 * @return void
	 */
	public function redirect_page_to_archive(): void {
		if ( ! is_page() || is_preview() ) {
			return;
		}

		$archive = $this->get_archive_link( get_queried_object_id() );

		if ( ! $archive ) {
			return;
		}

		if ( $this->is_requested_url( $archive ) ) {
			$rule = 'index.php?post_type=' . vgptap()->get_post_type_for_page( get_queried_object_id() );

			// Only when it's missing, so a URL that loads the page for another reason doesn't flush on every visit.
			if ( ! \in_array( $rule, (array) get_option( 'rewrite_rules' ), true ) ) {
				$this->clear_paths();
			}

			return;
		}

		wp_safe_redirect( $archive, 301 );
		exit;
	}

	/**
	 * Whether a URL is the one being requested, ignoring the request's query string and trailing slash.
	 *
	 * @param string $url URL.
	 *
	 * @return bool
	 */
	private function is_requested_url( string $url ): bool {
		// With plain permalinks, every URL has the same path.
		if ( wp_parse_url( $url, PHP_URL_QUERY ) ) {
			return false;
		}

		$request = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$paths   = array_map(
			fn( $value ) => untrailingslashit( rawurldecode( (string) wp_parse_url( $value, PHP_URL_PATH ) ) ),
			[ $url, $request ]
		);

		return $paths[0] === $paths[1];
	}

	/**
	 * Gets the archive link for an archive page.
	 *
	 * @param int $page_id Page ID.
	 *
	 * @return string Archive URL, or empty when the page isn't an archive page.
	 */
	public function get_archive_link( int $page_id ): string {
		$post_type = vgptap()->get_post_type_for_page( $page_id );
		$archive   = $post_type ? get_post_type_archive_link( $post_type ) : false;

		return $archive ? $archive : '';
	}

	/**
	 * On deactivation, clears the stored paths and the rewrite rules built from them.
	 *
	 * WordPress rebuilds the rules on the next request, with each archive at its own path.
	 *
	 * @return void
	 */
	public function deactivate(): void {
		$this->clear_paths();
		delete_option( 'rewrite_rules' );
	}
}
