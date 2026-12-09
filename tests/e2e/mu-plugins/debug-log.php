<?php
/**
 * Plugin Name: debug.log reader (tests only)
 * Description: Lets tests/e2e/specs/clean-install.spec.js read and clear wp-content/debug.log over REST.
 *              CI loads it as a must-use plugin (.github/actions/wp-env, input mu-plugins). Never shipped.
 *
 * GET  /?rest_route=/ci/v1/debug-log  the last 500 lines
 * POST /?rest_route=/ci/v1/debug-log  with X-HTTP-Method-Override: DELETE, empties the file
 *
 * @package AdvancedPostBlock\Tests
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	static function () {
		$file  = WP_CONTENT_DIR . '/debug.log';
		$admin = static function () {
			return current_user_can( 'manage_options' );
		};

		register_rest_route(
			'ci/v1',
			'/debug-log',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $admin,
					'callback'            => static function () use ( $file ) {
						$lines = is_readable( $file ) ? file( $file, FILE_IGNORE_NEW_LINES ) : array();
						return rest_ensure_response( array_slice( (array) $lines, -500 ) );
					},
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => $admin,
					'callback'            => static function () use ( $file ) {
						if ( file_exists( $file ) ) {
							file_put_contents( $file, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
						}
						return rest_ensure_response( true );
					},
				),
			)
		);
	}
);
