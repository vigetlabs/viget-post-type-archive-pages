<?php
/**
 * Plugin Name: VGPTAP Test Fixtures (wp-env only)
 * Description: Registers a Resources post type with an archive so archive pages can be
 *              smoke-tested locally. Not part of the shipped plugin — only loaded inside
 *              the local wp-env environment.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'init',
	function () {
		register_post_type(
			'vgptap_resource',
			[
				'label'        => 'Resources',
				'public'       => true,
				'has_archive'  => true,
				'show_in_rest' => true,
				'supports'     => [ 'title', 'editor' ],
			]
		);
	}
);
