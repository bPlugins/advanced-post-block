<?php
/**
 * Activation and admin: never deactivating another plugin, no tracking before opt-in, the opt-in redirect, skip and notice, the 2.6.0 carry-over, the menu position.
 *
 * @package APB
 */

/**
 * What happens around activation, and where the plugin sits in the admin menu.
 */
class ActivationTest extends WP_UnitTestCase {

	/**
	 * Logs in an administrator, as the SDK only acts for one.
	 */
	public function set_up() {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * The SDK keeps its state in memory as well as in the database, which the test rolls back: a
	 * skip made by a test is undone here.
	 */
	public function tear_down() {
		$this->forgetOptInAnswer();
		unset( $_REQUEST['action'] );

		parent::tear_down();
	}

	/**
	 * Puts the SDK back to "neither opted in nor skipped".
	 */
	private function forgetOptInAnswer() {
		$reset = new ReflectionMethod( apb_fs(), 'reset_anonymous_mode' );
		$reset->setAccessible( true );
		$reset->invoke( apb_fs(), false );
	}

	/**
	 * Runs the plugin's activation hook. The SDK hooks its own handler only in wp-admin; it is
	 * added here as wp-admin adds it, at priority 10.
	 */
	private function activate() {
		$hook = 'activate_' . plugin_basename( APB_DIR_PATH . 'plugin.php' );
		if ( ! has_action( $hook, [ apb_fs(), '_activate_plugin_event_hook' ] ) ) {
			add_action( $hook, [ apb_fs(), '_activate_plugin_event_hook' ] );
		}

		do_action( $hook );
	}

	/**
	 * Activating Pro while this plugin is active deactivates neither of them. The Freemius SDK would
	 * deactivate the free plugin at that point; the plugin switches that step off.
	 */
	public function test_never_deactivates_another_plugin() {
		$this->assertFalse( apb_fs()->apply_filters( 'deactivate_on_activation', true ), 'deactivate_on_activation is switched off.' );

		$active = [ 'advanced-post-block/plugin.php', 'advanced-post-block-pro/plugin.php' ];
		update_option( 'active_plugins', $active );

		// The SDK's activation handler, outside the free plugin's own activate_ hook: it takes this as
		// the Pro version being activated, the step that would deactivate the free plugin.
		apb_fs()->_activate_plugin_event_hook();

		$this->assertSame( $active, get_option( 'active_plugins' ) );
	}

	/**
	 * Nothing is sent before the site owner opts in: a new install is neither registered nor tracked.
	 */
	public function test_not_registered_before_opt_in() {
		$this->assertFalse( apb_fs()->is_registered() );
		$this->assertFalse( apb_fs()->is_tracking_allowed() );
	}

	/**
	 * The free plugin knows when Pro is active, so it can stay idle.
	 */
	public function test_knows_when_pro_is_active() {
		$isProActive = require APB_DIR_PATH . 'includes/pro-active.php';
		$dir     = WP_PLUGIN_DIR . '/advanced-post-block-pro';
		$madeFile = false;
		$madeDir  = false;

		// Without a real Pro plugin here, a stand-in file is created and removed again.
		if ( ! file_exists( $dir . '/plugin.php' ) ) {
			update_option( 'active_plugins', [ 'advanced-post-block-pro/plugin.php' ] );
			$this->assertFalse( $isProActive(), 'An active plugin whose file is missing does not count.' );

			$madeDir  = ! file_exists( $dir ) && mkdir( $dir );
			$madeFile = false !== file_put_contents( $dir . '/plugin.php', "<?php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		try {
			update_option( 'active_plugins', [ 'advanced-post-block/plugin.php', 'advanced-post-block-pro/plugin.php' ] );
			$this->assertTrue( $isProActive() );

			update_option( 'active_plugins', [ 'advanced-post-block/plugin.php' ] );
			$this->assertFalse( $isProActive() );
		} finally {
			if ( $madeFile ) {
				unlink( $dir . '/plugin.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			if ( $madeDir ) {
				rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
		}
	}

	/**
	 * The menu sits below the core content menus, not between them.
	 */
	public function test_menu_position() {
		$this->assertSame( 58, get_post_type_object( 'apb' )->menu_position );
	}

	/**
	 * The SDK's "You are just one step away" nag, which sits on every admin screen and can't be
	 * dismissed, is not shown. Its other notices are.
	 */
	public function test_opt_in_nag_is_not_shown() {
		$nag = [
			'type'   => 'update-nag',
			'sticky' => false,
			'title'  => '',
		];

		$this->assertFalse( apb_fs()->apply_filters( 'show_admin_notice', true, $nag ) );
		$this->assertTrue( apb_fs()->apply_filters( 'show_admin_notice', true, array_merge( $nag, [ 'title' => 'Heads up' ] ) ), 'A titled notice stays' );
		$this->assertTrue( apb_fs()->apply_filters( 'show_admin_notice', true, array_merge( $nag, [ 'sticky' => true ] ) ), 'A sticky notice has its own close button' );
		$this->assertTrue( apb_fs()->apply_filters( 'show_admin_notice', true, array_merge( $nag, [ 'type' => 'success' ] ) ) );
	}

	/**
	 * The SDK would send the administrator to the opt-in screen after every activation. Only the
	 * plugin's first activation on the site does.
	 */
	public function test_redirects_to_opt_in_only_after_first_activation() {
		$this->activate();
		$this->assertTrue( apb_fs()->apply_filters( 'redirect_on_activation', true ), 'First activation' );

		$this->activate();
		$this->assertFalse( apb_fs()->apply_filters( 'redirect_on_activation', true ), 'Next activation' );
	}

	/**
	 * A site that ran 2.7.0 has no first-activation mark, but the SDK knows its answer: reactivating
	 * it after the upgrade sends no one to the opt-in or Help & Demos screen.
	 */
	public function test_reactivation_after_2_7_0_upgrade_does_not_redirect() {
		apb_fs()->skip_connection();
		$options = get_option( APB_OPTIONS_KEY, [] );
		unset( $options[ \APB\OptIn::FIRST_ACTIVATION ] );
		update_option( APB_OPTIONS_KEY, $options );

		$this->activate();

		$this->assertFalse( apb_fs()->apply_filters( 'redirect_on_activation', true ) );
		$this->assertTrue( apb_fs()->is_anonymous(), 'The skip stays' );
	}

	/**
	 * A bulk activation from the Plugins screen spends the first activation without a redirect.
	 */
	public function test_bulk_activation_does_not_redirect() {
		$_REQUEST['action'] = 'activate-selected';
		$this->activate();

		$this->assertFalse( apb_fs()->apply_filters( 'redirect_on_activation', true ) );
	}

	/**
	 * The SDK forgets a skip when the same version is activated again; the plugin skips again.
	 */
	public function test_skip_survives_reactivation() {
		$hook = 'activate_' . plugin_basename( APB_DIR_PATH . 'plugin.php' );

		apb_fs()->skip_connection();
		remove_action( $hook, [ \APB\OptIn::class, 'afterActivation' ], 20 );
		$this->activate();
		add_action( $hook, [ \APB\OptIn::class, 'afterActivation' ], 20 );
		$this->assertFalse( apb_fs()->is_anonymous(), 'The SDK alone forgets the skip' );

		apb_fs()->skip_connection();
		$this->activate();
		$this->assertTrue( apb_fs()->is_anonymous(), 'The skip stays' );

		$this->forgetOptInAnswer();
		$this->activate();
		$this->assertFalse( apb_fs()->is_anonymous(), 'No skip without one' );
	}

	/**
	 * The SDK's sticky "We made a few tweaks to the plugin, Opt in to make ... better!" notice shows
	 * only on the plugin's own screens and the Plugins screen. Its other notices stay.
	 */
	public function test_opt_in_notice_only_on_own_screens() {
		global $pagenow;
		$notice = [
			'id'     => 'connect_account',
			'type'   => 'update-nag',
			'sticky' => true,
			'title'  => '',
		];

		$pagenow = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		set_current_screen( 'dashboard' );
		$this->assertFalse( apb_fs()->apply_filters( 'show_admin_notice', true, $notice ), 'Dashboard' );
		$this->assertTrue( apb_fs()->apply_filters( 'show_admin_notice', true, array_merge( $notice, [ 'id' => 'activation_pending' ] ) ), 'Other sticky notices stay' );

		$pagenow = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		set_current_screen( 'edit-apb' );
		$this->assertTrue( apb_fs()->apply_filters( 'show_admin_notice', true, $notice ), 'The plugin\'s screens' );

		$pagenow = 'plugins.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		set_current_screen( 'plugins' );
		$this->assertTrue( apb_fs()->apply_filters( 'show_admin_notice', true, $notice ), 'Plugins screen' );

		set_current_screen( 'front' );
	}

	/**
	 * A site that skipped the opt-in in 2.6.0 (freemius-lite) stays skipped, and only this plugin's
	 * freemius-lite data is removed.
	 */
	public function test_carries_over_freemius_lite_skip() {
		update_option(
			'fs_lite_accounts',
			[
				'plugin_data' => [
					'advanced-post-block' => [ 'is_anonymous' => [ 'is' => true ] ],
					'button-block'        => [ 'is_site_tracking_allowed' => false ],
				],
				'sites'       => [],
			],
			false
		);
		update_option( 'advanced-post-block-redirect', true );
		update_option( 'fs_lite_unique_id', 'abc' );

		\APB\OptIn::migrateFromLite();

		$this->assertTrue( apb_fs()->is_anonymous() );
		$this->assertSame( [ 'button-block' ], array_keys( get_option( 'fs_lite_accounts' )['plugin_data'] ) );
		$this->assertFalse( get_option( 'advanced-post-block-redirect' ) );
		$this->assertSame( 'abc', get_option( 'fs_lite_unique_id' ), 'Another plugin still uses it' );
		$this->assertFalse( apb_fs()->apply_filters( 'redirect_on_activation', true ), 'freemius-lite already showed its opt-in' );

		$this->forgetOptInAnswer();
		\APB\OptIn::migrateFromLite();
		$this->assertFalse( apb_fs()->is_anonymous(), 'Runs once' );
	}

	/**
	 * A site that opted in with freemius-lite is not skipped; with no other plugin left in
	 * freemius-lite's data, its options go.
	 */
	public function test_freemius_lite_opt_in_is_not_skipped() {
		update_option(
			'fs_lite_accounts',
			[
				'plugin_data' => [ 'advanced-post-block' => [ 'is_site_tracking_allowed' => true ] ],
				'sites'       => [
					'advanced-post-block' => (object) [
						'public_key' => 'pk_test',
						'secret_key' => 'sk_test',
					],
				],
			],
			false
		);
		update_option( 'fs_lite_unique_id', 'abc' );

		\APB\OptIn::migrateFromLite();

		$this->assertFalse( apb_fs()->is_anonymous() );
		$this->assertFalse( get_option( 'fs_lite_accounts' ) );
		$this->assertFalse( get_option( 'fs_lite_unique_id' ) );
	}

	/**
	 * A new install has nothing to carry over: the shared freemius-lite data stays as it is.
	 */
	public function test_new_install_keeps_shared_freemius_lite_data() {
		$accounts = [ 'plugin_data' => [ 'button-block' => [ 'is_site_tracking_allowed' => false ] ] ];
		update_option( 'fs_lite_accounts', $accounts, false );

		\APB\OptIn::migrateFromLite();

		$this->assertFalse( apb_fs()->is_anonymous() );
		$this->assertSame( $accounts, get_option( 'fs_lite_accounts' ) );
	}

	/**
	 * Deactivated without an administrator (WP-CLI), the SDK registers no uninstall hook, so the
	 * plugin registers its own; it never replaces the SDK's.
	 */
	public function test_uninstall_fallback_after_deactivation_without_an_admin() {
		$basename = plugin_basename( APB_DIR_PATH . 'plugin.php' );
		wp_set_current_user( 0 );

		update_option( 'uninstall_plugins', [] );
		do_action( 'deactivate_' . $basename, false );
		$this->assertSame( 'apb_uninstall_fallback', get_option( 'uninstall_plugins' )[ $basename ] ?? null );
		$this->assertTrue( function_exists( 'apb_uninstall_fallback' ) );

		$sdk = [ 'Freemius', '_uninstall_plugin_hook' ];
		update_option( 'uninstall_plugins', [ $basename => $sdk ] );
		do_action( 'deactivate_' . $basename, false );
		$this->assertSame( $sdk, get_option( 'uninstall_plugins' )[ $basename ] );
	}

	/**
	 * `wp plugin uninstall` after a deactivation in wp-admin: the SDK's uninstall hook returns before
	 * after_uninstall because no user is logged in, so the plugin runs the cleanup itself. With an
	 * administrator it leaves the cleanup to the SDK.
	 */
	public function test_uninstall_without_an_admin_after_sdk_hook() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$basename = plugin_basename( APB_DIR_PATH . 'plugin.php' );
		wp_cache_set( 'plugins', [ '' => [ $basename => [ 'Name' => 'Advanced Post Block', 'TextDomain' => 'advanced-post-block' ] ] ], 'plugins' );

		$this->assertSame( 10, has_action( 'uninstall_' . $basename, 'apb_uninstall_without_admin' ) );

		// An administrator: the plugin's own callback leaves everything to the SDK.
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin );
		$shortcode = self::factory()->post->create( [ 'post_type' => 'apb' ] );
		update_option( APB_OPTIONS_KEY, [ 'delete_data_on_uninstall' => true ] );
		apb_uninstall_without_admin();
		$this->assertNotNull( get_post( $shortcode ) );
		$this->assertNotFalse( get_option( APB_OPTIONS_KEY ) );

		// No user (WP-CLI): what uninstall_plugin() does with the SDK's registered callback.
		wp_set_current_user( 0 );
		add_action( 'uninstall_' . $basename, [ 'Freemius', '_uninstall_plugin_hook' ] );
		do_action( 'uninstall_' . $basename );

		wp_cache_delete( 'plugins', 'plugins' );

		$this->assertNull( get_post( $shortcode ) );
		$this->assertFalse( get_option( APB_OPTIONS_KEY ) );
		$this->assertFalse( defined( 'WP_FS__UNINSTALL_MODE' ), 'The SDK hook returned early, as with WP-CLI.' );
	}

	/**
	 * With "Delete data on uninstall" off, a delete without an administrator keeps everything.
	 */
	public function test_uninstall_without_an_admin_keeps_data_when_off() {
		$basename  = plugin_basename( APB_DIR_PATH . 'plugin.php' );
		$shortcode = self::factory()->post->create( [ 'post_type' => 'apb' ] );
		update_option( APB_OPTIONS_KEY, [ 'delete_data_on_uninstall' => false ] );
		wp_set_current_user( 0 );

		do_action( 'uninstall_' . $basename );

		$this->assertNotNull( get_post( $shortcode ) );
		$this->assertNotFalse( get_option( APB_OPTIONS_KEY ) );
	}

	/**
	 * The cleanup functions are declared as they are, not inside function_exists() checks.
	 */
	public function test_uninstall_functions_are_not_wrapped() {
		$source = file_get_contents( APB_DIR_PATH . 'includes/Uninstall.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the plugin's own file.

		$this->assertStringNotContainsString( 'function_exists( \'apb_uninstall', $source );
		$this->assertTrue( function_exists( 'apb_uninstall_cleanup' ) );
		$this->assertTrue( function_exists( 'apb_uninstall_fallback' ) );
	}

	/**
	 * Delete data on uninstall keeps everything while Pro is installed: found by its text domain or
	 * by its folder. Without Pro the data goes.
	 *
	 * @dataProvider pro_installs
	 *
	 * @param array $plugins   Installed plugins besides this one, as get_plugins() lists them.
	 * @param bool  $keepsData Whether the data stays.
	 */
	public function test_uninstall_keeps_data_while_pro_is_installed( $plugins, $keepsData ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$basename = plugin_basename( APB_DIR_PATH . 'plugin.php' );
		$listed   = array_merge(
			[
				$basename => [
					'Name'       => 'Advanced Post Block',
					'TextDomain' => 'advanced-post-block',
				],
			],
			$plugins
		);
		wp_cache_set( 'plugins', [ '' => $listed ], 'plugins' );

		$shortcode = self::factory()->post->create( [ 'post_type' => 'apb' ] );
		update_option( APB_OPTIONS_KEY, [ 'delete_data_on_uninstall' => true ] );

		apb_uninstall_cleanup();

		wp_cache_delete( 'plugins', 'plugins' );

		$this->assertSame( $keepsData, null !== get_post( $shortcode ) );
		$this->assertSame( $keepsData, false !== get_option( APB_OPTIONS_KEY ) );
	}

	/**
	 * Plugin lists for test_uninstall_keeps_data_while_pro_is_installed().
	 *
	 * @return array
	 */
	public static function pro_installs() {
		return [
			'no Pro'                  => [ [ 'hello.php' => [ 'Name' => 'Hello', 'TextDomain' => 'hello-dolly' ] ], false ],
			'Pro by its text domain'  => [ [ 'apb-pro-renamed/plugin.php' => [ 'Name' => 'Advanced Post Block Pro', 'TextDomain' => 'advanced-post-block' ] ], true ],
			'Pro by its folder'       => [ [ 'advanced-post-block-pro/plugin.php' => [ 'Name' => 'Advanced Post Block Pro', 'TextDomain' => 'advanced-post-block-pro' ] ], true ],
		];
	}
}
