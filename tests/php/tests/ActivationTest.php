<?php
/**
 * Activation and admin: the opt-in redirect, never deactivating another plugin, the menu position.
 *
 * @package APB
 */

/**
 * What happens around activation, and where the plugin sits in the admin menu.
 */
class ActivationTest extends WP_UnitTestCase {

	/**
	 * Every redirect the plugin tried: the location.
	 *
	 * @var string[]
	 */
	private $redirects = [];

	/**
	 * The lite SDK's admin part, as the plugin builds it in wp-admin.
	 *
	 * @var FreemiusLiteAdmin
	 */
	private $fs;

	/**
	 * Logs in an administrator and records redirects instead of sending them.
	 */
	public function set_up() {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$this->redirects = [];
		add_filter(
			'wp_redirect',
			function ( $location ) {
				$this->redirects[] = $location;
				return false;
			}
		);

		delete_option( 'advanced-post-block-redirect' );
		delete_transient( 'advanced-post-block-activation-redirect' );

		$this->fs = new FreemiusLiteAdmin(
			(object) [
				'id'   => '14262',
				'slug' => 'advanced-post-block',
			],
			APB_DIR_PATH . 'plugin.php'
		);
	}

	/**
	 * Cleans the request flags a test set.
	 */
	public function tear_down() {
		unset( $_GET['activate-multi'] );
		parent::tear_down();
	}

	/**
	 * Visiting wp-admin without having just activated the plugin never redirects.
	 */
	public function test_no_redirect_without_activation() {
		$this->fs->maybe_redirect();

		$this->assertSame( [], $this->redirects );
	}

	/**
	 * After a single activation the opt-in screen opens once, never twice.
	 */
	public function test_redirect_once_after_a_single_activation() {
		$this->fs->on_activate();
		$this->fs->maybe_redirect();

		$this->assertCount( 1, $this->redirects );
		$this->assertStringContainsString( 'page=advanced-post-block-opt-in', $this->redirects[0] );

		$this->fs->on_activate();
		$this->fs->maybe_redirect();

		$this->assertCount( 1, $this->redirects );
	}

	/**
	 * A bulk activation never redirects, and does not leave a redirect for later.
	 */
	public function test_no_redirect_after_a_bulk_activation() {
		$this->fs->on_activate();
		$_GET['activate-multi'] = 'true';
		$this->fs->maybe_redirect();
		unset( $_GET['activate-multi'] );
		$this->fs->maybe_redirect();

		$this->assertSame( [], $this->redirects );
	}

	/**
	 * The SDK hook the Pro plugin calls deactivates nothing.
	 */
	public function test_never_deactivates_another_plugin() {
		$active = [ 'advanced-post-block/plugin.php', 'advanced-post-block-pro/plugin.php' ];
		update_option( 'active_plugins', $active );

		apb_fs()->set_basename( true, WP_PLUGIN_DIR . '/advanced-post-block-pro/plugin.php' );

		$this->assertSame( $active, get_option( 'active_plugins' ) );
	}

	/**
	 * The free plugin knows when Pro is active, so it can stay idle.
	 */
	public function test_knows_when_pro_is_active() {
		$dir     = WP_PLUGIN_DIR . '/advanced-post-block-pro';
		$madeFile = false;
		$madeDir  = false;

		// Without a real Pro plugin here, a stand-in file is created and removed again.
		if ( ! file_exists( $dir . '/plugin.php' ) ) {
			update_option( 'active_plugins', [ 'advanced-post-block-pro/plugin.php' ] );
			$this->assertFalse( apb_is_pro_active(), 'An active plugin whose file is missing does not count.' );

			$madeDir  = ! file_exists( $dir ) && mkdir( $dir );
			$madeFile = false !== file_put_contents( $dir . '/plugin.php', "<?php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		try {
			update_option( 'active_plugins', [ 'advanced-post-block/plugin.php', 'advanced-post-block-pro/plugin.php' ] );
			$this->assertTrue( apb_is_pro_active() );

			update_option( 'active_plugins', [ 'advanced-post-block/plugin.php' ] );
			$this->assertFalse( apb_is_pro_active() );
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
}
