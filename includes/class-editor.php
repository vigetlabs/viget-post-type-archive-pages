<?php
/**
 * Editor class
 *
 * @package Viget\PostTypeArchivePages
 */

namespace Viget\PostTypeArchivePages;

/**
 * Makes inherited Query Loops in an archive page's editor preview the archive's post type.
 *
 * @package Viget\PostTypeArchivePages
 */
class Editor {

	/**
	 * Script handle.
	 */
	const SCRIPT_HANDLE = 'vgptap-editor';

	/**
	 * Instance of this class.
	 *
	 * @var Editor|null
	 */
	private static ?Editor $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Editor
	 */
	public static function get_instance(): Editor {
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
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_assets' ] );
	}

	/**
	 * Gets the archive post type for a page being edited: its assigned type, or `post` for the Posts page.
	 *
	 * @param \WP_Post|null $post Post being edited.
	 *
	 * @return string Post type slug, or empty when the page isn't an archive page.
	 */
	public function get_archive_post_type( ?\WP_Post $post ): string {
		if ( ! $post || 'page' !== $post->post_type ) {
			return '';
		}

		$post_type = vgptap()->get_page_id( 'post' ) === $post->ID ? 'post' : vgptap()->get_post_type_for_page( $post->ID );

		return $post_type && post_type_exists( $post_type ) ? $post_type : '';
	}

	/**
	 * Enqueues the editor script when editing a page.
	 *
	 * It does nothing until the page is an archive page, which publishing can
	 * make it while the editor is open.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$post = get_post();

		if ( ! $post || 'page' !== $post->post_type ) {
			return;
		}

		$post_type = $this->get_archive_post_type( $post );

		$asset_file = VGPTAP_PLUGIN_PATH . 'build/editor.asset.php';
		$asset      = file_exists( $asset_file )
			? require $asset_file
			: [
				'dependencies' => [],
				'version'      => VGPTAP_PLUGIN_VERSION,
			];

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			VGPTAP_PLUGIN_URL . 'build/editor.js',
			$asset['dependencies'],
			$asset['version'],
			[ 'in_footer' => true ]
		);

		wp_add_inline_script( self::SCRIPT_HANDLE, 'window.vgptapArchivePages = ' . wp_json_encode( [ 'postType' => $post_type ] ) . ';', 'before' );
	}
}
