<?php
/**
 * Helpers for Viget Post Type Archive Pages
 *
 * @package Viget\PostTypeArchivePages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'vgptap' ) ) {
	/**
	 * Return the Viget Post Type Archive Pages core instance.
	 *
	 * @return Viget\PostTypeArchivePages\Core
	 */
	function vgptap(): Viget\PostTypeArchivePages\Core {
		if ( ! class_exists( Viget\PostTypeArchivePages\Core::class ) ) {
			require_once VGPTAP_PLUGIN_PATH . 'includes/class-core.php';
		}
		return Viget\PostTypeArchivePages\Core::get_instance();
	}
}
