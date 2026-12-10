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

		add_settings_section(
			self::SECTION,
			esc_html__( 'Archive Pages', 'viget-post-type-archive-pages' ),
			[ $this, 'render_section' ],
			'reading'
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
	 * @param array $args Field arguments, with `post_type` and `label_for`.
	 *
	 * @return void
	 */
	public function render_page_field( array $args ): void {
		wp_dropdown_pages(
			[
				'name'              => esc_attr( self::OPTION_NAME . '[' . $args['post_type'] . ']' ),
				'id'                => esc_attr( $args['label_for'] ),
				'selected'          => (int) vgptap()->get_page_id( $args['post_type'] ),
				'show_option_none'  => esc_html__( '— Use the archive template —', 'viget-post-type-archive-pages' ),
				'option_none_value' => '0',
			]
		);
	}

	/**
	 * Keeps valid assignments: a page per post type, not the front page or Posts page, and not used twice.
	 *
	 * @param mixed $input Raw input.
	 *
	 * @return array<string, int>
	 */
	public function sanitize_settings( $input ): array {
		if ( ! \is_array( $input ) ) {
			return [];
		}

		$reserved  = vgptap()->get_reserved_page_ids();
		$sanitized = [];

		foreach ( vgptap()->get_post_types() as $post_type ) {
			$page_id = absint( $input[ $post_type ] ?? 0 );

			if ( ! $page_id || 'page' !== get_post_type( $page_id ) || \in_array( $page_id, $reserved, true ) || \in_array( $page_id, $sanitized, true ) ) {
				continue;
			}

			$sanitized[ $post_type ] = $page_id;
		}

		return $sanitized;
	}
}
