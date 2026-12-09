<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

if ( ! function_exists( 'apb_fs' ) ) {
	/**
	 * Freemius SDK instance for the plugin, created on first call.
	 *
	 * Nothing is sent to Freemius until the site owner clicks "Allow & Continue" on the opt-in
	 * screen; skipping it sends nothing.
	 *
	 * @return object
	 */
	function apb_fs() {
		global $apb_fs;

		if ( ! isset( $apb_fs ) ) {
			// The SDK leaves TLS certificate checks off unless told otherwise; its requests to Freemius are verified here.
			if ( ! defined( 'FS_SDK__SSLVERIFY' ) ) {
				define( 'FS_SDK__SSLVERIFY', true );
			}

			require_once APB_DIR_PATH . '/vendor/freemius/start.php';

			$apb_fs = fs_dynamic_init(
				[
					'id'				=> '14262',
					'slug'				=> 'advanced-post-block',
					'premium_slug'		=> 'advanced-post-block-pro',
					'type'				=> 'plugin',
					'public_key'		=> 'pk_87f141adce326dfb96ba4e12d8a36',
					'is_premium'		=> false,
					'premium_suffix'	=> 'Pro',
					'has_addons'		=> false,
					'has_paid_plans'	=> true,
					'menu'				=> [
						'slug'			=> 'edit.php?post_type=apb',
						'first-path'	=> 'edit.php?post_type=apb&page=advanced-post-block',
						'contact'		=> false,
						'support'		=> false,
						'affiliation'	=> false,
						'pricing'		=> false, // The plugin's own Pricing page links to the hosted checkout.
					],
				]
			);

			// The SDK deactivates the free plugin when Pro is activated (and the other way round).
			// Neither plugin deactivates another: while Pro is active this one stays idle, and the
			// administrator decides which plugin to keep.
			$apb_fs->add_filter( 'deactivate_on_activation', '__return_false' );

			// Data cleanup on delete (see includes/Uninstall.php).
			require_once APB_DIR_PATH . 'includes/Uninstall.php';
			$apb_fs->add_action( 'after_uninstall', 'apb_uninstall_cleanup' );

			// Until the administrator opts in or skips, the SDK prints "You are just one step away -
			// Complete ... Activation Now" on every admin screen, with no way to dismiss it. The opt-in
			// screen after activation and the "Opt In" link on the Plugins screen stay; the nag doesn't.
			$apb_fs->add_filter(
				'show_admin_notice',
				static function ( $show, $notice ) {
					if ( is_array( $notice ) && 'update-nag' === ( $notice['type'] ?? '' ) && empty( $notice['sticky'] ) && empty( $notice['title'] ) ) {
						return false;
					}

					return $show;
				},
				10,
				2
			);

			// The SDK's own pricing page is off ('pricing' => false): its links open the plugin's Pricing tab.
			$apb_fs->add_filter(
				'pricing_url',
				static function () {
					return admin_url( 'edit.php?post_type=apb&page=advanced-post-block#/pricing' );
				}
			);
		}

		return $apb_fs;
	}

	apb_fs();
	do_action( 'apb_fs_loaded' );
}
