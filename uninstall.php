<?php
/**
 * Uninstall routine for Viget Post Type Archive Pages
 *
 * Removes the settings, page assignments and stored archive paths. The pages are content, so they stay.
 *
 * @package Viget\PostTypeArchivePages
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'vgptap_pages' );
delete_option( 'vgptap_paths' );
delete_option( 'vgptap_auto_assign' );
