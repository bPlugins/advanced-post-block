<?php
/**
 * Tells the free plugin whether Advanced Post Block Pro is active, so it can stay idle.
 *
 * @package APB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'apb_is_pro_active' ) ) {
	/**
	 * Whether Advanced Post Block Pro is active on this site or network (and its file exists).
	 *
	 * @return bool
	 */
	function apb_is_pro_active() {
		$plugins = wp_get_active_and_valid_plugins();
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, wp_get_active_network_plugins() );
		}

		foreach ( $plugins as $plugin ) {
			if ( 'advanced-post-block-pro/plugin.php' === plugin_basename( $plugin ) ) {
				return true;
			}
		}

		return false;
	}
}
