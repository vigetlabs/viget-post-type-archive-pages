<?php
/**
 * Auto_Assign class
 *
 * @package Viget\PostTypeArchivePages
 */

namespace Viget\PostTypeArchivePages;

/**
 * Assigns a page to a post type when it's published at the archive's address, and says so.
 *
 * WordPress shows the archive at that address, so without this the page can't be reached.
 *
 * @package Viget\PostTypeArchivePages
 */
class Auto_Assign {

	/**
	 * Option for whether pages are assigned automatically. On unless saved as 0.
	 */
	const OPTION_NAME = 'vgptap_auto_assign';

	/**
	 * REST field on pages, holding the notice for the editor after a save.
	 */
	const REST_FIELD = 'vgptap_notice';

	/**
	 * Script handle for the editor notice.
	 */
	const SCRIPT_HANDLE = 'vgptap-notice';

	/**
	 * Transient prefix for assignments a user hasn't been told about: [ page_id => post_type ].
	 */
	const PENDING = 'vgptap_assigned_';

	/**
	 * Instance of this class.
	 *
	 * @var Auto_Assign|null
	 */
	private static ?Auto_Assign $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Auto_Assign
	 */
	public static function get_instance(): Auto_Assign {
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
		add_action( 'wp_after_insert_post', [ $this, 'assign_on_publish' ], 10, 4 );

		// Tell the user: in the admin, or in the editor, which hides admin notices.
		add_action( 'admin_notices', [ $this, 'render_notices' ] );
		add_action( 'rest_api_init', [ $this, 'register_rest_field' ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_notice' ] );
	}

	/**
	 * Whether pages are assigned automatically.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return (bool) get_option( self::OPTION_NAME, 1 );
	}

	/**
	 * Assigns a page when it's published, or a published page moves, to an archive's address.
	 *
	 * Other saves are ignored, so pages that existed before the plugin stay as they are.
	 *
	 * @param int           $post_id     Post ID.
	 * @param \WP_Post      $post        Post.
	 * @param bool          $update      Whether an existing post was updated.
	 * @param \WP_Post|null $post_before Post before the update, or null for a new one.
	 *
	 * @return void
	 */
	public function assign_on_publish( int $post_id, \WP_Post $post, bool $update, ?\WP_Post $post_before ): void {
		if ( 'page' !== $post->post_type || 'publish' !== $post->post_status || ! $this->is_enabled() ) {
			return;
		}

		$changed = ! $post_before
			|| 'publish' !== $post_before->post_status
			|| $post->post_name !== $post_before->post_name
			|| $post->post_parent !== $post_before->post_parent;

		if ( ! $changed || vgptap()->get_post_type_for_page( $post_id ) || \in_array( $post_id, vgptap()->get_reserved_page_ids(), true ) ) {
			return;
		}

		$post_type = $this->get_match( $post );

		if ( ! $post_type ) {
			return;
		}

		$assignments               = vgptap()->get_saved_assignments();
		$assignments[ $post_type ] = $post_id;
		update_option( Core::OPTION_NAME, $assignments );

		// A scheduled page publishes with no user, so tell its author.
		$user_id = get_current_user_id();
		$user_id = $user_id ? $user_id : (int) $post->post_author;
		$pending = $this->get_pending( $user_id );

		$pending[ $post_id ] = $post_type;
		set_transient( self::PENDING . $user_id, $pending, WEEK_IN_SECONDS );
	}

	/**
	 * Gets the post type whose archive is at a page's address, unless its page was already chosen or removed.
	 *
	 * Compares full addresses rather than slugs. With a permalink structure like
	 * /blog/%postname%/, the archive is under /blog/ and doesn't block the page.
	 *
	 * @param \WP_Post $page Page.
	 *
	 * @return string Post type slug, or empty when there's none.
	 */
	private function get_match( \WP_Post $page ): string {
		$address = untrailingslashit( _get_page_link( $page ) );
		$saved   = vgptap()->get_saved_assignments();

		foreach ( vgptap()->get_post_types() as $post_type ) {
			// A saved 0 means someone removed the page. A page that's since been trashed or deleted can be replaced.
			$is_open = ! isset( $saved[ $post_type ] )
				|| ( $saved[ $post_type ] && \in_array( get_post_status( $saved[ $post_type ] ), [ false, 'trash' ], true ) );

			if ( $is_open && untrailingslashit( (string) get_post_type_archive_link( $post_type ) ) === $address ) {
				return $post_type;
			}
		}

		return '';
	}

	/**
	 * Gets the assignments a user hasn't been told about.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return array<int, string>
	 */
	private function get_pending( int $user_id ): array {
		$pending = get_transient( self::PENDING . $user_id );

		return \is_array( $pending ) ? $pending : [];
	}

	/**
	 * Gets the notice for a page that was assigned.
	 *
	 * @param int    $page_id   Page ID.
	 * @param string $post_type Post type slug.
	 *
	 * @return string Notice, or empty when the page isn't assigned anymore.
	 */
	private function get_message( int $page_id, string $post_type ): string {
		$object = get_post_type_object( $post_type );

		if ( ! $object || vgptap()->get_page_id( $post_type ) !== $page_id ) {
			return '';
		}

		return sprintf(
			/* translators: 1: Page title. 2: Post type plural name. */
			__( '“%1$s” is now the archive page for %2$s, because it has the archive’s address.', 'viget-post-type-archive-pages' ),
			html_entity_decode( get_the_title( $page_id ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
			$object->labels->name
		);
	}

	/**
	 * Gets the settings URL, for users who can change them.
	 *
	 * @return string
	 */
	private function get_settings_url(): string {
		return current_user_can( 'manage_options' ) ? admin_url( 'options-reading.php#' . Settings::SECTION ) : '';
	}

	/**
	 * Shows the current user the pages assigned since their last admin screen.
	 *
	 * @return void
	 */
	public function render_notices(): void {
		$screen = get_current_screen();

		// The editor hides these, so they'd be marked as seen without being seen.
		if ( $screen && $screen->is_block_editor() ) {
			return;
		}

		$user_id = get_current_user_id();
		$pending = $this->get_pending( $user_id );

		if ( ! $pending ) {
			return;
		}

		delete_transient( self::PENDING . $user_id );

		$url = $this->get_settings_url();

		foreach ( $pending as $page_id => $post_type ) {
			$message = esc_html( $this->get_message( $page_id, $post_type ) );

			if ( ! $message ) {
				continue;
			}

			if ( $url ) {
				$message .= sprintf( ' <a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Change this in Settings → Reading', 'viget-post-type-archive-pages' ) );
			}

			wp_admin_notice(
				$message,
				[
					'type'        => 'info',
					'dismissible' => true,
				]
			);
		}
	}

	/**
	 * Adds the notice to the response when a page is saved, for the editor to show.
	 *
	 * @return void
	 */
	public function register_rest_field(): void {
		register_rest_field(
			'page',
			self::REST_FIELD,
			[
				'get_callback' => [ $this, 'get_rest_notice' ],
				'schema'       => [
					'description' => __( 'Notice after a save that made the page an archive page.', 'viget-post-type-archive-pages' ),
					'type'        => [ 'object', 'null' ],
					'context'     => [ 'edit' ],
					'readonly'    => true,
					'properties'  => [
						'message'   => [ 'type' => 'string' ],
						'post_type' => [ 'type' => 'string' ],
					],
				],
			]
		);
	}

	/**
	 * Gets a page's notice after a save, once.
	 *
	 * @param array            $page    Prepared page.
	 * @param string           $field   Field name.
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return array{message: string, post_type: string}|null
	 */
	public function get_rest_notice( array $page, string $field, \WP_REST_Request $request ): ?array {
		$user_id = get_current_user_id();
		$page_id = $page['id'] ?? 0;

		// Reading a page doesn't mark the notice as seen.
		if ( ! $user_id || 'GET' === $request->get_method() ) {
			return null;
		}

		$pending = $this->get_pending( $user_id );

		if ( ! isset( $pending[ $page_id ] ) ) {
			return null;
		}

		$post_type = $pending[ $page_id ];
		$message   = $this->get_message( $page_id, $post_type );

		unset( $pending[ $page_id ] );

		if ( $pending ) {
			set_transient( self::PENDING . $user_id, $pending, WEEK_IN_SECONDS );
		} else {
			delete_transient( self::PENDING . $user_id );
		}

		return $message ? [
			'message'   => $message,
			'post_type' => $post_type,
		] : null;
	}

	/**
	 * Enqueues the script that shows the notice, wherever pages are edited with blocks.
	 *
	 * @return void
	 */
	public function enqueue_editor_notice(): void {
		$screen = get_current_screen();

		if ( ! $screen || ! $this->is_enabled() || ( 'page' !== $screen->post_type && 'site-editor' !== $screen->base ) ) {
			return;
		}

		$asset_file = VGPTAP_PLUGIN_PATH . 'build/notice.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			VGPTAP_PLUGIN_URL . 'build/notice.js',
			array_merge( $asset['dependencies'], [ 'wp-editor', 'wp-notices' ] ),
			$asset['version'],
			[ 'in_footer' => true ]
		);

		$data = [
			'settingsUrl'   => $this->get_settings_url(),
			'settingsLabel' => __( 'Change this in Settings → Reading', 'viget-post-type-archive-pages' ),
		];

		wp_add_inline_script( self::SCRIPT_HANDLE, 'window.vgptapNotice = ' . wp_json_encode( $data ) . ';', 'before' );
	}
}
