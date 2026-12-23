<?php
/**
 * Display class
 *
 * @package Viget\PostTypeArchivePages
 */

namespace Viget\PostTypeArchivePages;

/**
 * Shows the assigned page on its archive: as the global post, in the Archive Page template.
 *
 * @package Viget\PostTypeArchivePages
 */
class Display {

	/**
	 * Instance of this class.
	 *
	 * @var Display|null
	 */
	private static ?Display $instance = null;

	/**
	 * The page shown on this request.
	 *
	 * @var \WP_Post|null
	 */
	private ?\WP_Post $page = null;

	/**
	 * How many Post Template blocks are rendering, so the page is restored only after the outermost.
	 *
	 * @var int
	 */
	private int $post_template_depth = 0;

	/**
	 * Get the singleton instance.
	 *
	 * @return Display
	 */
	public static function get_instance(): Display {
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
		// Make the archive's page the global post.
		add_action( 'template_redirect', [ $this, 'set_up_page' ], 1 );

		// Use the Archive Page template.
		add_action( 'init', [ $this, 'register_template' ] );
		add_filter( 'archive_template_hierarchy', [ $this, 'add_template' ] );
		add_filter( 'home_template_hierarchy', [ $this, 'add_template' ] );

		// Blocks after a Query Loop read the page, not the loop's first post.
		// Latest priority, so no later filter short-circuits a counted block.
		add_filter( 'pre_render_block', [ $this, 'count_post_template' ], PHP_INT_MAX, 2 );
		add_filter( 'render_block_core/post-template', [ $this, 'restore_page' ] );

		// Archive page size.
		add_action( 'pre_get_posts', [ $this, 'set_posts_per_page' ] );
	}

	/**
	 * Gets the page shown on this request.
	 *
	 * @return \WP_Post|null
	 */
	public function get_page(): ?\WP_Post {
		return $this->page;
	}

	/**
	 * Points the global post at the archive's page.
	 *
	 * Drafts show only in a preview, to people who can edit them. Previews of a
	 * published page show its autosave, as they would for a page.
	 *
	 * @return void
	 */
	public function set_up_page(): void {
		global $wp_query;

		$page = get_post( $this->get_page_id_for_request() );

		if ( ! $page || 'page' !== $page->post_type ) {
			return;
		}

		$can_preview = is_preview() && current_user_can( 'edit_post', $page->ID );

		if ( ! $can_preview && ! is_post_publicly_viewable( $page ) ) {
			return;
		}

		if ( $can_preview ) {
			$page = apply_filters( 'the_preview', $page, $wp_query ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's preview filter.
		}

		// The blog opts in by listing its posts on the Posts page. Otherwise it keeps the theme's template.
		if ( is_home() && ! $this->has_inherited_query( parse_blocks( $page->post_content ) ) ) {
			return;
		}

		$this->page = $page;
		$this->make_global( $page );
	}

	/**
	 * Gets the page assigned to the archive being viewed.
	 *
	 * @return int Page ID, or 0.
	 */
	public function get_page_id_for_request(): int {
		if ( is_home() ) {
			return vgptap()->get_page_id( 'post' );
		}

		if ( ! is_post_type_archive() ) {
			return 0;
		}

		$post_type = get_query_var( 'post_type' );
		$post_type = \is_array( $post_type ) ? reset( $post_type ) : $post_type;

		return \is_string( $post_type ) ? vgptap()->get_page_id( $post_type ) : 0;
	}

	/**
	 * Whether blocks include a Query Loop that inherits the main query, at any depth.
	 *
	 * A Query Loop inside a synced pattern isn't found.
	 *
	 * @param array[] $blocks Parsed blocks.
	 *
	 * @return bool
	 */
	public function has_inherited_query( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			// Query Loops inherit by default, so a missing setting counts.
			if ( 'core/query' === $block['blockName'] && ( $block['attrs']['query']['inherit'] ?? true ) ) {
				return true;
			}

			if ( ! empty( $block['innerBlocks'] ) && $this->has_inherited_query( $block['innerBlocks'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Registers the Archive Page template.
	 *
	 * A theme overrides it with templates/archive-page.html.
	 *
	 * @return void
	 */
	public function register_template(): void {
		register_block_template(
			'viget-post-type-archive-pages//' . Core::TEMPLATE,
			[
				'title'       => __( 'Archive Page', 'viget-post-type-archive-pages' ),
				'description' => __( 'Shows a post type archive with the content of the page assigned to it in Settings → Reading.', 'viget-post-type-archive-pages' ),
				'content'     => implode(
					"\n",
					[
						'<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /-->',
						'<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"}}}} -->',
						'<main class="wp-block-group" style="margin-top:0"><!-- wp:post-content {"lock":{"move":false,"remove":true},"layout":{"type":"constrained"}} /--></main>',
						'<!-- /wp:group -->',
						'<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->',
					]
				),
			]
		);
	}

	/**
	 * Puts the Archive Page template first in the hierarchy when a page is shown.
	 *
	 * @param string[] $templates Template slugs.
	 *
	 * @return string[]
	 */
	public function add_template( array $templates ): array {
		return $this->page ? array_merge( [ Core::TEMPLATE ], $templates ) : $templates;
	}

	/**
	 * Counts a Post Template block as it starts rendering.
	 *
	 * @param string|null $pre          Short-circuited block HTML, or null.
	 * @param array       $parsed_block Parsed block.
	 *
	 * @return string|null
	 */
	public function count_post_template( ?string $pre, array $parsed_block ): ?string {
		if ( null === $pre && 'core/post-template' === $parsed_block['blockName'] ) {
			++$this->post_template_depth;
		}

		return $pre;
	}

	/**
	 * Makes the page the global post again after the outermost Query Loop.
	 *
	 * A Query Loop runs its query to the end, and WP_Query rewinds to its first
	 * post, which wp_reset_postdata() then makes the main query's post. Core
	 * restores the global $post after each block, but not that, so a later
	 * block that resets its own query would land on the first listed post.
	 *
	 * Only the outermost Post Template restores, so a Query Loop nested in
	 * another's items doesn't put the page back in the middle of the outer loop.
	 *
	 * @param string $html Block HTML.
	 *
	 * @return string
	 */
	public function restore_page( string $html ): string {
		$this->post_template_depth = max( 0, $this->post_template_depth - 1 );

		if ( $this->page && 0 === $this->post_template_depth ) {
			$this->make_global( $this->page );
		}

		return $html;
	}

	/**
	 * Makes a page the global post, and the main query's post so wp_reset_postdata() returns to it.
	 *
	 * @param \WP_Post $page The page.
	 *
	 * @return void
	 */
	private function make_global( \WP_Post $page ): void {
		global $wp_query, $post, $more;

		$wp_query->post = $page;
		$post           = $page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $page );

		// Show content after a More block. Core does this for the queried page, but here the query is the post type's.
		$more = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Sets the page size of an archive with an archive page, through the vgptap_posts_per_page filter.
	 *
	 * @param \WP_Query $query The query.
	 *
	 * @return void
	 */
	public function set_posts_per_page( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_post_type_archive() ) {
			return;
		}

		$post_type = $query->get( 'post_type' );
		$post_type = \is_array( $post_type ) ? reset( $post_type ) : $post_type;

		if ( ! \is_string( $post_type ) || ! vgptap()->get_page_id( $post_type ) ) {
			return;
		}

		/**
		 * Filters how many posts an archive with an archive page lists.
		 *
		 * @param int|null $per_page  Posts per page, or null for the Reading setting.
		 * @param string   $post_type Post type slug.
		 */
		$per_page = apply_filters( 'vgptap_posts_per_page', null, $post_type );

		if ( null !== $per_page ) {
			$query->set( 'posts_per_page', (int) $per_page );
		}
	}
}
