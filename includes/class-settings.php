<?php
/**
 * Settings class for Viget Post Type Archive Pages
 *
 * @package Viget\PostTypeArchivePages
 */

namespace Viget\PostTypeArchivePages;

/**
 * Adds a page dropdown per post type to Settings → Reading, beside core's Posts page.
 *
 * @package Viget\PostTypeArchivePages
 */
class Settings {

	/**
	 * Option name for the page assignments.
	 */
	const OPTION_NAME = Core::OPTION_NAME;

	/**
	 * Settings section ID.
	 */
	const SECTION = 'vgptap_archive_pages';

	/**
	 * Instance of this class.
	 *
	 * @var Settings|null
	 */
	private static ?Settings $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Settings
	 */
	public static function get_instance(): Settings {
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
	 * Initialize the settings.
	 *
	 * @return void
	 */
	private function init(): void {
		add_action( 'admin_init', [ $this, 'register_settings' ] );
	}

	/**
	 * Registers the setting, and a field per post type in a Settings → Reading section.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		$post_types = vgptap()->get_post_types();

		if ( ! $post_types ) {
			return;
		}

		register_setting(
			'reading',
			self::OPTION_NAME,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
				'default'           => [],
			]
		);

		register_setting(
			'reading',
			Auto_Assign::OPTION_NAME,
			[
				'type'              => 'integer',
				'sanitize_callback' => [ $this, 'sanitize_auto_assign' ],
				'default'           => 1,
			]
		);

		add_settings_section(
			self::SECTION,
			esc_html__( 'Archive Pages', 'viget-post-type-archive-pages' ),
			[ $this, 'render_section' ],
			'reading',
			[
				'before_section' => '<div id="' . self::SECTION . '">',
				'after_section'  => '</div>',
			]
		);

		foreach ( $post_types as $post_type ) {
			$object = get_post_type_object( $post_type );

			add_settings_field(
				'vgptap_page_' . $post_type,
				/* translators: %s: Post type plural name. */
				esc_html( sprintf( __( '%s page', 'viget-post-type-archive-pages' ), $object->labels->name ) ),
				[ $this, 'render_page_field' ],
				'reading',
				self::SECTION,
				[
					'post_type' => $post_type,
					'label_for' => 'vgptap_page_' . $post_type,
				]
			);
		}

		add_settings_field(
			Auto_Assign::OPTION_NAME,
			esc_html__( 'New pages', 'viget-post-type-archive-pages' ),
			[ $this, 'render_auto_assign_field' ],
			'reading',
			self::SECTION
		);
	}

	/**
	 * Renders the section description.
	 *
	 * @return void
	 */
	public function render_section(): void {
		echo '<p>' . esc_html__( 'Show a page’s content on a post type’s archive. The archive moves to the page’s address.', 'viget-post-type-archive-pages' ) . '</p>';
	}

	/**
	 * Renders a post type's page dropdown.
	 *
	 * Lists unpublished pages too, so an archive page can be chosen before it's
	 * published. The saved page is always listed, even in the trash. Without it,
	 * the form would submit "none" and drop the assignment.
	 *
	 * @param array $args Field arguments, with `post_type` and `label_for`.
	 *
	 * @return void
	 */
	public function render_page_field( array $args ): void {
		$saved_id = vgptap()->get_saved_assignments()[ $args['post_type'] ] ?? 0;

		// Not hierarchical, which would leave out pages whose parent isn't listed. The walker still indents.
		$pages = get_pages(
			[
				'hierarchical' => false,
				'post_status'  => [ 'publish', 'future', 'draft', 'pending', 'private' ],
			]
		);
		$pages = $pages ? $pages : [];
		$saved = $saved_id ? get_post( $saved_id ) : null;

		if ( $saved && 'page' === $saved->post_type && ! \in_array( $saved_id, wp_list_pluck( $pages, 'ID' ), true ) ) {
			$pages[] = $saved;
		}

		add_filter( 'list_pages', [ $this, 'add_status_label' ], 10, 2 );

		printf(
			'<select name="%1$s" id="%2$s"><option value="0">%3$s</option>%4$s</select>',
			esc_attr( self::OPTION_NAME . '[' . $args['post_type'] . ']' ),
			esc_attr( $args['label_for'] ),
			esc_html__( '— Use the archive template —', 'viget-post-type-archive-pages' ),
			walk_page_dropdown_tree( $pages, 0, [ 'selected' => $saved_id ] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core's walker escapes the options.
		);

		remove_filter( 'list_pages', [ $this, 'add_status_label' ] );

		$note = $this->get_field_note( $args['post_type'], $saved_id );

		if ( $note ) {
			echo '<p class="description">' . esc_html( $note ) . '</p>';
		}
	}

	/**
	 * Renders the checkbox for assigning pages automatically.
	 *
	 * @return void
	 */
	public function render_auto_assign_field(): void {
		printf(
			'<label><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( Auto_Assign::OPTION_NAME ),
			checked( vgptap()->auto_assign->is_enabled(), true, false ),
			esc_html__( 'Assign a page automatically when it’s published at an archive’s address', 'viget-post-type-archive-pages' ),
			esc_html__( 'Applies to post types that haven’t had a page. If you remove a page above, it stays removed.', 'viget-post-type-archive-pages' )
		);
	}

	/**
	 * Adds an unpublished page's status to its name in the dropdown, such as "Resources (Draft)".
	 *
	 * @param string   $title Page title.
	 * @param \WP_Post $page  Page.
	 *
	 * @return string
	 */
	public function add_status_label( string $title, \WP_Post $page ): string {
		$status = 'publish' === $page->post_status ? null : get_post_status_object( $page->post_status );

		/* translators: 1: Page title. 2: Page status, such as Draft. */
		return $status ? sprintf( __( '%1$s (%2$s)', 'viget-post-type-archive-pages' ), $title, $status->label ) : $title;
	}

	/**
	 * Gets a note for a post type's field when the archive won't be where its page suggests.
	 *
	 * @param string $post_type Post type slug.
	 * @param int    $page_id   Saved page ID, or 0.
	 *
	 * @return string Note, or empty when there's nothing to say.
	 */
	public function get_field_note( string $post_type, int $page_id ): string {
		global $wp_rewrite;

		$page = $page_id ? get_post( $page_id ) : null;

		if ( ! $page ) {
			return '';
		}

		if ( \in_array( $page_id, vgptap()->get_reserved_page_ids(), true ) ) {
			return __( 'This page is now the homepage or Posts page, so the archive uses its template. It’s used here again if that changes.', 'viget-post-type-archive-pages' );
		}

		if ( ! is_post_publicly_viewable( $page ) ) {
			return __( 'The archive uses its template until this page is published.', 'viget-post-type-archive-pages' );
		}

		$object = get_post_type_object( $post_type );

		// Core puts the permalink structure's opening part, such as /blog/, before archives but not pages.
		if ( ! $object || empty( $object->rewrite['with_front'] ) || '/' . $wp_rewrite->root === $wp_rewrite->front ) {
			return '';
		}

		return sprintf(
			/* translators: 1: Archive URL. 2: Page path. 3: Start of the permalink structure. 4: Code. */
			__( 'The archive is at %1$s, not /%2$s/, because permalinks start with %3$s. A developer can change this by registering the post type with %4$s in its rewrite settings.', 'viget-post-type-archive-pages' ),
			get_post_type_archive_link( $post_type ),
			get_page_uri( $page ),
			$wp_rewrite->front,
			"'with_front' => false"
		);
	}

	/**
	 * Saves the checkbox as 1 or 0. Unchecked, the form submits nothing.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return int
	 */
	public function sanitize_auto_assign( $value ): int {
		return $value ? 1 : 0;
	}

	/**
	 * Keeps valid assignments: a page per post type, not the front page or Posts page, and not used twice.
	 *
	 * Only new choices are checked. An unchanged one is kept even when it isn't
	 * in effect, such as when its page became the homepage, so it comes back
	 * later. So is one for a post type without a field, such as one that isn't
	 * registered right now. A rejected choice leaves the saved one in place, and
	 * says why.
	 *
	 * @param mixed $input Raw input.
	 *
	 * @return array<string, int>
	 */
	public function sanitize_settings( $input ): array {
		if ( ! \is_array( $input ) ) {
			return [];
		}

		$saved      = vgptap()->get_saved_assignments();
		$post_types = vgptap()->get_post_types();
		$choices    = array_map( 'absint', array_intersect_key( $input, array_flip( $post_types ) ) );
		$sanitized  = array_filter(
			$choices,
			fn( $page_id, $post_type ) => $page_id && ( $saved[ $post_type ] ?? 0 ) === $page_id && 'page' === get_post_type( $page_id ),
			ARRAY_FILTER_USE_BOTH
		);

		foreach ( array_diff_key( $choices, $sanitized ) as $post_type => $page_id ) {
			if ( ! $page_id ) {
				// Every field without a page submits 0. Save it only when a page was removed, now or before.
				if ( isset( $saved[ $post_type ] ) && ( ! $saved[ $post_type ] || get_post( $saved[ $post_type ] ) ) ) {
					$sanitized[ $post_type ] = 0;
				}
				continue;
			}

			$error = $this->get_choice_error( $page_id, $sanitized );

			if ( ! $error ) {
				$sanitized[ $post_type ] = $page_id;
				continue;
			}

			add_settings_error(
				self::OPTION_NAME,
				'vgptap_page_' . $post_type,
				/* translators: 1: Post type plural name. 2: Reason. */
				sprintf( __( '%1$s page not changed: %2$s', 'viget-post-type-archive-pages' ), get_post_type_object( $post_type )->labels->name, $error )
			);

			$saved_id = $saved[ $post_type ] ?? 0;

			if ( $saved_id && ! \in_array( $saved_id, $sanitized, true ) ) {
				$sanitized[ $post_type ] = $saved_id;
			}
		}

		$without_field = array_diff_key( $saved, array_flip( $post_types ) );

		return $sanitized + array_diff( $without_field, array_filter( $sanitized ) );
	}

	/**
	 * Gets why a page can't be chosen.
	 *
	 * @param int                $page_id Page ID.
	 * @param array<string, int> $taken   Assignments already accepted.
	 *
	 * @return string Reason, or empty when it can be.
	 */
	private function get_choice_error( int $page_id, array $taken ): string {
		if ( 'page' !== get_post_type( $page_id ) ) {
			return __( 'the choice isn’t a page.', 'viget-post-type-archive-pages' );
		}

		$title = get_the_title( $page_id );

		if ( \in_array( $page_id, vgptap()->get_reserved_page_ids(), true ) ) {
			/* translators: %s: Page title. */
			return sprintf( __( '“%s” is the homepage or Posts page.', 'viget-post-type-archive-pages' ), esc_html( $title ) );
		}

		if ( \in_array( $page_id, $taken, true ) ) {
			/* translators: %s: Page title. */
			return sprintf( __( '“%s” is already another post type’s archive page.', 'viget-post-type-archive-pages' ), esc_html( $title ) );
		}

		return '';
	}
}
