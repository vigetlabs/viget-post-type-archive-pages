<?php
/**
 * Plugin Name:       Viget Post Type Archive Pages
 * Plugin URI:        https://github.com/vigetlabs/viget-post-type-archive-pages
 * Description:       Lets editors manage a post type's archive as a page: its content, fields and address.
 * Version:           1.0.0
 * Requires at least: 6.7
 * Requires PHP:      8.2
 * Author:            Viget
 * Author URI:        https://www.viget.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       viget-post-type-archive-pages
 * Domain Path:       /languages
 *
 * @package Viget\PostTypeArchivePages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VGPTAP_PLUGIN_VERSION', '1.0.0' );
define( 'VGPTAP_PLUGIN_FILE', __FILE__ );
define( 'VGPTAP_PLUGIN_PATH', plugin_dir_path( VGPTAP_PLUGIN_FILE ) );
define( 'VGPTAP_PLUGIN_URL', plugin_dir_url( VGPTAP_PLUGIN_FILE ) );

require_once VGPTAP_PLUGIN_PATH . 'includes/helpers.php';

// Initialize the plugin.
vgptap();
