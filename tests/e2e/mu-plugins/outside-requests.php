<?php
/**
 * Plugin Name: Outside request recorder (tests only)
 * Description: Records every HTTP request PHP sends to another host, with the plugins whose files
 *              sent it, for tests/e2e/specs/outside-requests.spec.js. CI loads it as a must-use
 *              plugin (.github/actions/wp-env, input mu-plugins). Never shipped.
 *
 * GET  /?rest_route=/outside-requests/v1/log  the requests recorded so far
 * POST /?rest_route=/outside-requests/v1/log  with X-HTTP-Method-Override: DELETE, forgets them
 *
 * @package AdvancedPostBlock\Tests
 */

defined( 'ABSPATH' ) || exit;

const OUTSIDE_REQUESTS_OPTION = 'outside_requests_log';

/**
 * Notes a request that is about to leave the site. Answers nothing: the request goes ahead as usual.
 *
 * @param false|array|WP_Error $preempt A short-circuit answer from an earlier filter, or false.
 * @param array                $args    Request arguments.
 * @param string               $url     Request URL.
 * @return false|array|WP_Error The unchanged $preempt.
 */
function outside_requests_record( $preempt, $args, $url ) {
	if ( false !== $preempt ) {
		return $preempt; // Answered by another filter: nothing leaves the site.
	}

	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! $host || in_array( $host, [ wp_parse_url( home_url(), PHP_URL_HOST ), 'localhost', '127.0.0.1' ], true ) ) {
		return $preempt;
	}

	// The plugins whose files are on the call stack sent it (directly or through WordPress).
	$plugins_dir = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
	$plugins     = [];
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		$file = isset( $frame['file'] ) ? wp_normalize_path( $frame['file'] ) : '';
		if ( 0 === strpos( $file, $plugins_dir ) ) {
			$plugins[ strtok( substr( $file, strlen( $plugins_dir ) ), '/' ) ] = true;
		}
	}

	$log   = get_option( OUTSIDE_REQUESTS_OPTION, [] );
	$log[] = [
		'url'     => $url,
		'host'    => $host,
		'plugins' => array_keys( $plugins ),
		'during'  => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : 'cli',
	];
	update_option( OUTSIDE_REQUESTS_OPTION, array_slice( $log, -500 ), false );

	return $preempt;
}
add_filter( 'pre_http_request', 'outside_requests_record', PHP_INT_MAX, 3 );

add_action(
	'rest_api_init',
	function () {
		$admin = function () {
			return current_user_can( 'manage_options' );
		};

		register_rest_route(
			'outside-requests/v1',
			'/log',
			[
				[
					'methods'             => 'GET',
					'permission_callback' => $admin,
					'callback'            => function () {
						return rest_ensure_response( get_option( OUTSIDE_REQUESTS_OPTION, [] ) );
					},
				],
				[
					'methods'             => 'DELETE',
					'permission_callback' => $admin,
					'callback'            => function () {
						delete_option( OUTSIDE_REQUESTS_OPTION );
						return rest_ensure_response( [] );
					},
				],
			]
		);
	}
);
