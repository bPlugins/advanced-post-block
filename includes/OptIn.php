<?php
/**
 * How the Freemius opt-in behaves around activation, and what carries over from 2.6.0.
 *
 * - The SDK sends the administrator to the opt-in screen after every activation. Here it does so
 *   only after the plugin's first activation on the site (not on bulk or WP-CLI activation).
 * - The SDK forgets a "Skip" when the same version is activated again. Here a skip stays a skip.
 * - 2.6.0 asked through freemius-lite. A site that skipped there, or never answered, stays skipped,
 *   so the SDK doesn't ask again on every admin screen; a site that opted in there gets the SDK's
 *   usual opt-in. Either way the plugin's freemius-lite data is removed once.
 *
 * Nothing here contacts Freemius: skip_connection() only stores the answer on the site.
 *
 * @package APB
 */

namespace APB;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation redirect, kept skips and the freemius-lite carry-over.
 */
class OptIn {
	/**
	 * Key in the plugin's options (apb_options): when the plugin was first activated, for the one
	 * redirect to the opt-in screen. A time while that redirect is due, 0 once it is spent or not
	 * wanted, missing until the first activation.
	 */
	const FIRST_ACTIVATION = 'fs_first_activation';

	/**
	 * Key in the plugin's options (apb_options): set once the freemius-lite carry-over has run.
	 */
	const LITE_MIGRATED = 'fs_lite_migrated';

	/**
	 * The plugin's slug in freemius-lite's data.
	 */
	const SLUG = 'advanced-post-block';

	/**
	 * Seconds after the first activation in which the redirect may still happen. The SDK's own
	 * "just activated" mark lasts 60 seconds.
	 */
	const REDIRECT_WINDOW = 120;

	/**
	 * Whether the administrator had skipped the opt-in before this activation.
	 *
	 * @var bool
	 */
	private static $wasAnonymous = false;

	/**
	 * Whether the SDK already had an opt-in answer before this activation (skipped, opted in or
	 * waiting for the email confirmation): the plugin ran on the site before.
	 *
	 * @var bool
	 */
	private static $wasKnown = false;

	/**
	 * Hooks into activation, the SDK's redirect and admin_init.
	 *
	 * @param object $fs The plugin's Freemius instance.
	 * @return void
	 */
	public static function init( $fs ) {
		// The SDK's own activation handler runs at priority 10 on the same hook.
		$hook = 'activate_' . plugin_basename( APB_DIR_PATH . 'plugin.php' );
		add_action( $hook, [ self::class, 'beforeActivation' ], 5 );
		add_action( $hook, [ self::class, 'afterActivation' ], 20 );

		$fs->add_filter( 'redirect_on_activation', [ self::class, 'redirectOnActivation' ] );

		// Before the SDK's admin_init (priority 10), which adds the opt-in notice.
		add_action( 'admin_init', [ self::class, 'migrateFromLite' ], 5 );
	}

	/**
	 * Notes whether the administrator had skipped the opt-in, before the SDK forgets it.
	 *
	 * @return void
	 */
	public static function beforeActivation() {
		$fs = apb_fs();

		self::$wasAnonymous = (bool) $fs->is_anonymous();
		self::$wasKnown     = self::$wasAnonymous || $fs->is_registered() || $fs->is_pending_activation();
	}

	/**
	 * Skips the opt-in again if the SDK forgot the skip, and notes the first activation.
	 *
	 * @return void
	 */
	public static function afterActivation() {
		$fs = apb_fs();

		if ( self::$wasAnonymous && ! $fs->is_anonymous() ) {
			$fs->skip_connection( fs_is_network_admin() );
		}
		$wasKnown           = self::$wasKnown;
		self::$wasAnonymous = false;
		self::$wasKnown     = false;

		// The mark is new in 2.7.1. A site that ran 2.7.0 has none yet, but the SDK knows its answer:
		// that activation is not the first one.
		if ( null === self::option( self::FIRST_ACTIVATION ) ) {
			self::setOption( self::FIRST_ACTIVATION, ! $wasKnown && self::isSingleActivation() ? time() : 0 );
		}
	}

	/**
	 * The SDK's redirect_on_activation filter: only right after the plugin's first activation.
	 *
	 * @param bool $redirect Whether the SDK redirects.
	 * @return bool
	 */
	public static function redirectOnActivation( $redirect ) {
		$activated = self::option( self::FIRST_ACTIVATION );

		if ( ! is_int( $activated ) || $activated <= 0 ) {
			return false;
		}

		self::setOption( self::FIRST_ACTIVATION, 0 );

		return $redirect && ( time() - $activated ) <= self::REDIRECT_WINDOW;
	}

	/**
	 * Whether this activation is a single one from the Plugins screen: not WP-CLI, not bulk.
	 *
	 * @return bool
	 */
	private static function isSingleActivation() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return false;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads which Plugins screen action runs; WordPress checked its nonce.
		$actions = [
			isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '',
			isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : '',
		];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return ! in_array( 'activate-selected', $actions, true );
	}

	/**
	 * Whether the current admin screen is one of the plugin's own screens or the Plugins screen.
	 *
	 * @return bool
	 */
	public static function isOwnScreen() {
		global $pagenow, $typenow;

		if ( 'plugins.php' === $pagenow ) {
			return true;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return 'apb' === ( $screen->post_type ?? $typenow );
	}

	/**
	 * Carries the answer given to freemius-lite in 2.6.0 over to the Freemius SDK, then removes the
	 * plugin's freemius-lite data. Runs once, for an administrator.
	 *
	 * @return void
	 */
	public static function migrateFromLite() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) || null !== self::option( self::LITE_MIGRATED ) ) {
			return;
		}

		self::setOption( self::LITE_MIGRATED, true );

		$accounts = get_option( 'fs_lite_accounts', [] );
		$accounts = is_array( $accounts ) ? $accounts : [];
		$sections = [ 'plugin_data', 'sites', 'admin_notices' ];

		$hasLiteData = false;
		foreach ( $sections as $section ) {
			if ( isset( $accounts[ $section ][ self::SLUG ] ) ) {
				$hasLiteData = true;
			}
		}

		// 2.6.0 (freemius-lite) set this option the first time it showed its opt-in screen.
		$redirected = false !== get_option( self::SLUG . '-redirect', false );

		if ( ! $hasLiteData && ! $redirected ) {
			return; // A new install, or a site that never ran 2.6.0.
		}

		// The site saw freemius-lite's opt-in screen after activating 2.6.0: no redirect to this one.
		self::setOption( self::FIRST_ACTIVATION, 0 );

		$fs = apb_fs();
		if ( ! self::optedInWithLite( $accounts ) && ! $fs->is_registered() && ! $fs->is_anonymous() && ! $fs->is_pending_activation() ) {
			$fs->skip_connection( fs_is_network_admin() );
		}

		// The plugin's own freemius-lite data. Other bPlugins plugins share fs_lite_accounts and
		// fs_lite_unique_id, so those go only when no other plugin's entry is left in them.
		delete_option( self::SLUG . '-redirect' );

		$othersLeft = false;
		foreach ( $sections as $section ) {
			if ( isset( $accounts[ $section ] ) && is_array( $accounts[ $section ] ) ) {
				unset( $accounts[ $section ][ self::SLUG ] );
				$othersLeft = $othersLeft || ! empty( $accounts[ $section ] );
			}
		}

		if ( $othersLeft ) {
			if ( $hasLiteData ) {
				update_option( 'fs_lite_accounts', $accounts, false );
			}
		} else {
			delete_option( 'fs_lite_accounts' );
			delete_option( 'fs_lite_unique_id' );
		}
	}

	/**
	 * Whether the site opted in through freemius-lite: install keys stored, not skipped, no email
	 * confirmation pending. The same test freemius-lite made.
	 *
	 * @param array $accounts The fs_lite_accounts option.
	 * @return bool
	 */
	private static function optedInWithLite( $accounts ) {
		$site       = $accounts['sites'][ self::SLUG ] ?? null;
		$site       = is_object( $site ) ? get_object_vars( $site ) : $site;
		$pluginData = $accounts['plugin_data'][ self::SLUG ] ?? [];

		$hasKeys = is_array( $site ) && ! empty( $site['public_key'] ) && ! empty( $site['secret_key'] );
		$skipped = is_array( $pluginData ) && ! empty( $pluginData['is_anonymous']['is'] );
		$pending = ! empty( $accounts['admin_notices'][ self::SLUG ]['activation_pending'] );

		return $hasKeys && ! $skipped && ! $pending;
	}

	/**
	 * One key of the plugin's options, or null when it isn't set.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private static function option( $key ) {
		$options = get_option( APB_OPTIONS_KEY, [] );

		return is_array( $options ) && array_key_exists( $key, $options ) ? $options[ $key ] : null;
	}

	/**
	 * Saves one key of the plugin's options, leaving the others as they are.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return void
	 */
	private static function setOption( $key, $value ) {
		$options         = get_option( APB_OPTIONS_KEY, [] );
		$options         = is_array( $options ) ? $options : [];
		$options[ $key ] = $value;

		update_option( APB_OPTIONS_KEY, $options );
	}
}
