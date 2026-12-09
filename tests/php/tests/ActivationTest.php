<?php
/**
 * Activation and admin: never deactivating another plugin, no tracking before opt-in, the menu position.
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
}
