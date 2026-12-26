<?php
/**
 * Deletes the plugin's data when the plugin is deleted, if the administrator turned on
 * "Delete data on uninstall".
 *
 * It runs on the Freemius SDK's after_uninstall action, from the uninstall hook the SDK registers
 * when the plugin is deactivated. A root uninstall.php would make WordPress skip that hook. The SDK
 * skips it while Advanced Post Block Pro is active, and the cleanup itself returns while Pro is
 * installed but inactive, so deleting this plugin keeps the data Pro uses.
 *
 * @package APB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deletes the apb posts, the view counts, the options and the Template Library favorites.
 *
 * @return void
 */
function apb_uninstall_cleanup() {
	$apbOptions		= get_option( 'apb_options', [] );
	$isDeleteData	= isset( $apbOptions['delete_data_on_uninstall'] ) ? $apbOptions['delete_data_on_uninstall'] : false;

	if ( ! $isDeleteData ) {
		return;
	}

	// Advanced Post Block Pro uses the same posts, options and view counts. The SDK skips this cleanup
	// only while Pro is active, so keep the data while Pro is installed but inactive too. Pro shares
	// this plugin's text domain; its usual folder counts too.
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$thisPlugin = plugin_basename( dirname( __DIR__ ) . '/plugin.php' );
	foreach ( get_plugins() as $pluginFile => $pluginData ) {
		if ( $pluginFile !== $thisPlugin && ( 'advanced-post-block-pro/plugin.php' === $pluginFile || 'advanced-post-block' === ( $pluginData['TextDomain'] ?? '' ) ) ) {
			return;
		}
	}

	// 1. Delete all 'apb' posts and their meta/revisions. Every status, since `any` skips trash.
	$apb_post_ids = get_posts(
		[
			'post_type'			=> 'apb',
			'posts_per_page'	=> -1,
			'fields'			=> 'ids',
			'post_status'		=> array_keys( get_post_stati() ),
		]
	);

	if ( ! empty( $apb_post_ids ) ) {
		foreach ( $apb_post_ids as $apbPostId ) {
			wp_delete_post( $apbPostId, true ); // Force delete (bypass trash).
		}
	}

	// 2. Delete post view tracking meta from every post - the helper clears the meta cache too.
	delete_post_meta_by_key( 'apb_post_views_count' );

	// 3. Delete plugin options.
	delete_option( 'apb_options' ); // Includes the color palette and the Template Library setting.
	delete_option( 'apbFavoritesTemplates' ); // Template Library favorites.
	delete_metadata( 'user', 0, 'apb_favorite_templates', '', true ); // Each user's Template Library favorites.

	// 4. Delete the short-lived transients: the view counter's (per-visitor counts and the rate limit)
	// and the kept filter choices and posts answers (apb_f_, with the stamp that keys them). With a
	// persistent object cache they are not in the options table and simply expire.
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall; no API deletes transients by prefix.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_apb_pv_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_apb_pv_' ) . '%',
			$wpdb->esc_like( '_transient_apb_f_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_apb_f_' ) . '%'
		)
	);
}

/**
 * Uninstall callback for a plugin that was deactivated without an administrator (WP-CLI or a
 * script). The Freemius SDK registers its own uninstall hook only when an administrator
 * deactivates the plugin; this one runs the same cleanup and contacts no one.
 *
 * @return void
 */
function apb_uninstall_fallback() {
	apb_uninstall_cleanup();
}

/**
 * Runs the cleanup when the plugin is deleted without an administrator, such as `wp plugin uninstall`
 * after a deactivation in wp-admin. The uninstall hook the Freemius SDK registered then returns before
 * its after_uninstall action, because no user is logged in. plugin.php hooks this on
 * uninstall_{basename}, which WordPress fires right after it loads plugin.php to uninstall.
 *
 * @return void
 */
function apb_uninstall_without_admin() {
	if ( current_user_can( 'activate_plugins' ) ) {
		return; // The SDK's uninstall hook runs the cleanup through after_uninstall.
	}
	apb_uninstall_cleanup();
}
