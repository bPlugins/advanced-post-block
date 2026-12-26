<?php
/**
 * Post view count: off until switched on, only real views of a published post, once per visitor,
 * never in a flood, only with consent, and with no cookie.
 *
 * @package APB
 */

if ( ! function_exists( 'wp_has_consent' ) ) {
	/**
	 * Stand-in for the WP Consent API's function: like the real one, it answers through the
	 * wp_has_consent filter, yes by default.
	 *
	 * @param string      $category     Consent category.
	 * @param string|null $requested_by Plugin asking.
	 * @return bool
	 */
	function wp_has_consent( $category, $requested_by = null ) {
		return (bool) apply_filters( 'wp_has_consent', true, $category, $requested_by );
	}
}

/**
 * The view endpoint is open to visitors, so it must not let a script inflate the count.
 */
class ViewCountTest extends WP_Ajax_UnitTestCase {

	/**
	 * A published post.
	 *
	 * @var int
	 */
	private $post;

	/**
	 * Starts as a logged-out visitor with a fresh post, on a site where view counting is on.
	 */
	public function set_up() {
		parent::set_up();

		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );

		// Core adds its privacy policy text on admin_init, which every AJAX call fires; after go_to()
		// left the admin, that reports a notice unrelated to this plugin.
		remove_action( 'admin_init', [ 'WP_Privacy_Policy_Content', 'add_suggested_content' ], 1 );

		APB\Options::updateOptions( [ 'view_counter' => true ] );

		wp_set_current_user( 0 );
		$this->post = self::factory()->post->create( [ 'post_status' => 'publish' ] );

		$_SERVER['REMOTE_ADDR']     = '203.0.113.10';
		$_SERVER['HTTP_USER_AGENT'] = 'Test browser';
	}

	/**
	 * Calls one of the tracker's AJAX actions.
	 *
	 * @param string $action AJAX action.
	 * @param array  $post   Posted values.
	 * @return array|null
	 */
	private function ajax( $action, $post ) {
		$_POST                = $post;
		$_REQUEST             = $_POST;
		$this->_last_response = '';

		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieStopException $e ) {
			return [ 'stopped' => $e->getMessage() ];
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return json_decode( $this->_last_response, true );
	}

	/**
	 * A token for the current visitor, as if issued $age seconds ago.
	 *
	 * @param int $post_id Post ID.
	 * @param int $age     Seconds since it was issued.
	 * @return array issued and token.
	 */
	private function token( $post_id, $age = 10 ) {
		$sign = new ReflectionMethod( APB\Tracker::class, 'sign' );
		if ( PHP_VERSION_ID < 80100 ) {
			$sign->setAccessible( true ); // Needed before PHP 8.1 only.
		}
		$issued = time() - $age;

		return [
			'issued' => $issued,
			'token'  => $sign->invoke( null, $post_id, $issued, APB\Tracker::visitor() ),
		];
	}

	/**
	 * Sends one view, as the tracker script does once the wait is over.
	 *
	 * @param int        $post_id Post ID sent.
	 * @param array|null $token   Token sent; by default a valid one for this post and visitor.
	 * @param string     $nonce   Nonce sent; the post's own nonce by default.
	 * @return array|null
	 */
	private function view( $post_id, $token = null, $nonce = null ) {
		return $this->ajax(
			'apb_post_view',
			array_merge(
				[
					'post_id' => $post_id,
					'nonce'   => null === $nonce ? wp_create_nonce( APB\Tracker::nonceAction( $post_id ) ) : $nonce,
				],
				null === $token ? $this->token( $post_id ) : $token
			)
		);
	}

	/**
	 * The stored count.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	private function views( $post_id ) {
		return (int) get_post_meta( $post_id, 'apb_post_views_count', true );
	}

	/**
	 * The token the page fetches works only after the wait, and only until it expires.
	 */
	public function test_token_must_wait() {
		$issued = $this->ajax( 'apb_post_view_token', [ 'post_id' => $this->post ] );

		$this->assertTrue( $issued['success'] );
		$this->assertSame( 0, $this->views( $this->post ), 'Asking for a token counts nothing.' );

		$data = $issued['data'];
		$this->assertFalse( $this->view( $this->post, [ 'issued' => $data['issued'], 'token' => $data['token'] ], $data['nonce'] )['success'], 'Sent at once' );
		$this->assertFalse( $this->view( $this->post, $this->token( $this->post, APB\Tracker::MAX_TOKEN_AGE + 5 ) )['success'], 'Too old' );
		$this->assertSame( 0, $this->views( $this->post ) );

		$this->assertTrue( $this->view( $this->post, $this->token( $this->post, APB\Tracker::MIN_TOKEN_AGE ) )['success'] );
		$this->assertSame( 1, $this->views( $this->post ) );
	}

	/**
	 * A token belongs to one post and one visitor, and can't be changed.
	 */
	public function test_token_belongs_to_one_post_and_visitor() {
		$other = self::factory()->post->create( [ 'post_status' => 'publish' ] );

		$this->assertFalse( $this->view( $other, $this->token( $this->post ) )['success'], 'Another post' );

		$token           = $this->token( $this->post );
		$token['issued'] = $token['issued'] - 1;
		$this->assertFalse( $this->view( $this->post, $token )['success'], 'Changed time' );

		$this->assertFalse( $this->view( $this->post, [ 'issued' => time() - 10 ] )['success'], 'No token' );

		$token                  = $this->token( $this->post );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.99';
		$this->assertFalse( $this->view( $this->post, $token )['success'], 'Another address' );

		$this->assertSame( 0, $this->views( $this->post ) + $this->views( $other ) );
	}

	/**
	 * A nonce from one post's request can't count another post.
	 */
	public function test_nonce_belongs_to_one_post() {
		$other = self::factory()->post->create( [ 'post_status' => 'publish' ] );

		$response = $this->view( $other, null, wp_create_nonce( APB\Tracker::nonceAction( $this->post ) ) );

		$this->assertArrayHasKey( 'stopped', $response );
		$this->assertSame( 0, $this->views( $other ) );
	}

	/**
	 * One visitor counts once per post, however often they call, and changing the browser string
	 * doesn't make them a new visitor; another address does.
	 */
	public function test_a_visitor_counts_once() {
		$this->view( $this->post );
		$this->view( $this->post );

		$_SERVER['HTTP_USER_AGENT'] = 'Another browser';
		$this->view( $this->post );

		$this->assertSame( 1, $this->views( $this->post ) );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.11';
		$this->view( $this->post );

		$this->assertSame( 2, $this->views( $this->post ), 'Another visitor counts.' );
	}

	/**
	 * Addresses in one IPv6 /64 network are one visitor.
	 */
	public function test_ipv6_network_is_one_visitor() {
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::10';
		$this->view( $this->post );

		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff::1';
		$this->view( $this->post );

		$this->assertSame( 1, $this->views( $this->post ) );

		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::10';
		$this->view( $this->post );

		$this->assertSame( 2, $this->views( $this->post ), 'Another /64 counts.' );
	}

	/**
	 * One visitor adds at most MAX_PER_VISITOR views a day, across all posts.
	 */
	public function test_visitor_daily_cap() {
		$posts = self::factory()->post->create_many( APB\Tracker::MAX_PER_VISITOR + 5, [ 'post_status' => 'publish' ] );

		foreach ( $posts as $post_id ) {
			$this->view( $post_id );
		}

		$this->assertSame( APB\Tracker::MAX_PER_VISITOR, array_sum( array_map( [ $this, 'views' ], $posts ) ) );
	}

	/**
	 * Even from many addresses, the site gains at most MAX_PER_MINUTE views a minute.
	 */
	public function test_flood_is_capped() {
		for ( $i = 0; $i < APB\Tracker::MAX_PER_MINUTE + 15; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '198.51.' . intdiv( $i, 250 ) . '.' . ( $i % 250 );
			$this->view( $this->post );
		}

		$this->assertSame( APB\Tracker::MAX_PER_MINUTE, $this->views( $this->post ) );
	}

	/**
	 * Drafts and private posts are never counted.
	 */
	public function test_only_published_posts() {
		$draft = self::factory()->post->create( [ 'post_status' => 'draft' ] );

		$this->assertFalse( $this->ajax( 'apb_post_view_token', [ 'post_id' => $draft ] )['success'] );
		$this->assertFalse( $this->view( $draft )['success'] );
		$this->assertSame( 0, $this->views( $draft ) );
	}

	/**
	 * A password-protected post counts only once the visitor has entered the password.
	 */
	public function test_password_protected_post_waits_for_the_password() {
		$locked = self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_password' => 'secret',
			]
		);

		$this->assertFalse( $this->view( $locked )['success'] );
		$this->assertSame( 0, $this->views( $locked ) );

		require_once ABSPATH . WPINC . '/class-phpass.php';
		$_COOKIE[ 'wp-postpass_' . COOKIEHASH ] = ( new PasswordHash( 8, true ) )->HashPassword( 'secret' );
		$result                                 = $this->view( $locked );
		unset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ] );

		$this->assertTrue( $result['success'] );
		$this->assertSame( 1, $this->views( $locked ) );
	}

	/**
	 * Delete data on uninstall also removes the counter's transients, and only those.
	 */
	public function test_uninstall_removes_view_transients() {
		global $wpdb;
		set_transient( 'apb_pv_visitor', [ 'start' => time() ], HOUR_IN_SECONDS );
		set_transient( 'apb_pv_rate', 3, MINUTE_IN_SECONDS );
		set_transient( 'apbx_other', 1, HOUR_IN_SECONDS );
		update_option( APB_OPTIONS_KEY, [ 'delete_data_on_uninstall' => true ] );

		apb_uninstall_cleanup();

		$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%transient%apb%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		sort( $names );
		$this->assertSame( [ '_transient_apbx_other', '_transient_timeout_apbx_other' ], $names );
	}

	/**
	 * Without consent to statistics, nothing is counted and nothing about the visitor is kept.
	 */
	public function test_waits_for_statistics_consent() {
		$asked = [];
		$deny  = function ( $allowed, $category, $requested_by ) use ( &$asked ) {
			$asked[] = [ $category, $requested_by ];
			return false;
		};
		add_filter( 'wp_has_consent', $deny, 10, 3 );

		$this->assertFalse( $this->ajax( 'apb_post_view_token', [ 'post_id' => $this->post ] )['success'], 'No token' );
		$this->assertFalse( $this->view( $this->post )['success'] );
		$this->assertSame( 0, $this->views( $this->post ) );
		$this->assertSame( [ 'statistics', plugin_basename( APB_DIR_PATH . 'plugin.php' ) ], $asked[0] ?? null );

		remove_filter( 'wp_has_consent', $deny, 10 );
		$this->view( $this->post );

		$this->assertSame( 1, $this->views( $this->post ), 'Counted once consent is given.' );
	}

	/**
	 * Loads a single post's page and says whether the tracker script was enqueued.
	 *
	 * @return bool
	 */
	private function scriptLoaded() {
		// A fresh script registry, so a script another test enqueued doesn't count here.
		$GLOBALS['wp_scripts'] = new WP_Scripts(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->go_to( get_permalink( $this->post ) );
		do_action( 'wp_enqueue_scripts' );

		return wp_script_is( 'apb-post-view-tracker', 'enqueued' );
	}

	/**
	 * The setting and the apb_post_view_tracking filter switch the counter off: no script, no
	 * token, no count, and existing counts stay.
	 */
	public function test_can_be_switched_off() {
		$this->view( $this->post );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.11';

		APB\Options::updateOptions( [ 'view_counter' => false ] );

		$this->assertFalse( $this->scriptLoaded(), 'The tracker script is not loaded.' );
		$this->assertFalse( $this->ajax( 'apb_post_view_token', [ 'post_id' => $this->post ] )['success'] );
		$this->assertFalse( $this->view( $this->post )['success'] );
		$this->assertSame( 1, $this->views( $this->post ), 'The existing count is kept.' );

		APB\Options::updateOptions( [ 'view_counter' => true ] );
		$this->assertTrue( $this->scriptLoaded(), 'Loaded again once switched on.' );

		add_filter( 'apb_post_view_tracking', '__return_false' );
		$this->assertFalse( $this->scriptLoaded(), 'The filter switches it off too.' );
		$this->assertFalse( $this->view( $this->post )['success'] );
		remove_filter( 'apb_post_view_tracking', '__return_false' );
	}

	/**
	 * The migration runs on admin page loads, never on admin-ajax.php. This test case pretends to be
	 * an AJAX request (wp_doing_ajax), so a plain request is simulated here.
	 */
	private function notAjax() {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_doing_ajax', '__return_false' );
	}

	/**
	 * Off on a new site; on after an update when posts already have counts. Decided once, by the
	 * admin_init migration.
	 */
	public function test_default_depends_on_existing_counts() {
		$this->notAjax();
		$options = get_option( APB_OPTIONS_KEY, [] );
		unset( $options['view_counter'] );
		update_option( APB_OPTIONS_KEY, $options );

		APB\Options::migrate();
		$this->assertFalse( APB\Options::viewCounter(), 'A new site starts with it off.' );

		unset( $options['view_counter'] );
		update_option( APB_OPTIONS_KEY, $options );
		update_post_meta( $this->post, 'apb_post_views_count', 7 );

		APB\Options::migrate();
		$this->assertTrue( APB\Options::viewCounter(), 'A site with counts keeps counting.' );

		delete_post_meta( $this->post, 'apb_post_views_count' );
		APB\Options::migrate();
		$this->assertTrue( APB\Options::viewCounter(), 'Decided once, then stored.' );

		$this->assertSame( 1, has_action( 'admin_init', [ APB\Options::class, 'migrate' ] ) );
		$this->assertFalse( has_action( 'init', [ APB\Options::class, 'viewCounter' ] ), 'Not on every request' );
	}

	/**
	 * Until the migration ran, a front-end request reads the counter as off and runs no query
	 * and no write. In the admin it is decided on the spot.
	 */
	public function test_front_end_never_runs_the_migration() {
		$this->notAjax();
		set_current_screen( 'front' ); // This test case starts on the 'ajax' screen, which is in the admin.
		$options = get_option( APB_OPTIONS_KEY, [] );
		unset( $options['view_counter'] );
		update_option( APB_OPTIONS_KEY, $options );
		update_post_meta( $this->post, 'apb_post_views_count', 7 );

		$queries = [];
		$watch   = function ( $query ) use ( &$queries ) {
			if ( false !== strpos( $query, 'apb_post_views_count' ) ) {
				$queries[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $watch );

		$this->assertFalse( APB\Options::viewCounter(), 'Off on the front end until decided' );
		$this->assertSame( [], $queries, 'No query on the front end' );
		$this->assertArrayNotHasKey( 'view_counter', get_option( APB_OPTIONS_KEY, [] ), 'Nothing written on the front end' );

		remove_filter( 'query', $watch );

		set_current_screen( 'dashboard' );
		$this->assertTrue( APB\Options::viewCounter(), 'Decided in the admin' );
		$this->assertTrue( get_option( APB_OPTIONS_KEY )['view_counter'] );
		set_current_screen( 'front' );
	}

	/**
	 * The 2.6.0 sale notice's dismissal is dropped from the options once; other options stay.
	 */
	public function test_migration_drops_the_old_sale_notice_key() {
		$this->notAjax();
		update_option(
			APB_OPTIONS_KEY,
			[
				'bfcm_2026_dismissed' => true,
				'google_fonts'        => true,
				'view_counter'        => true,
			]
		);

		APB\Options::migrate();

		$options = get_option( APB_OPTIONS_KEY );
		$this->assertArrayNotHasKey( 'bfcm_2026_dismissed', $options );
		$this->assertTrue( $options['google_fonts'] );
		$this->assertTrue( $options['view_counter'] );

		// admin-ajax.php (visitors too) leaves it to the next admin page.
		update_option( APB_OPTIONS_KEY, [ 'bfcm_2026_dismissed' => true ] );
		remove_filter( 'wp_doing_ajax', '__return_false' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		APB\Options::migrate();
		$this->assertSame( [ 'bfcm_2026_dismissed' => true ], get_option( APB_OPTIONS_KEY ), 'Not on AJAX requests' );
	}

	/**
	 * The page carries no nonce or token, so a cached copy of it still counts.
	 */
	public function test_page_holds_no_token() {
		$this->assertTrue( $this->scriptLoaded() );

		$data = wp_scripts()->get_data( 'apb-post-view-tracker', 'before' );
		$data = implode( '', (array) $data );

		$this->assertStringContainsString( '"postId":' . $this->post, $data );
		$this->assertStringNotContainsString( 'nonce', $data );
		$this->assertStringNotContainsString( 'token', $data );
	}

	/**
	 * The plugin tells the WP Consent API that it waits for consent.
	 */
	public function test_registers_with_the_consent_api() {
		$this->assertTrue( apply_filters( 'wp_consent_api_registered_' . plugin_basename( APB_DIR_PATH . 'plugin.php' ), false ) );
	}

	/**
	 * The plugin sets no cookie: the code that counts a view has no setcookie() call.
	 */
	public function test_sets_no_cookie() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$code = file_get_contents( APB_DIR_PATH . 'includes/Tracker.php' );

		$this->assertStringNotContainsString( 'setcookie', $code );
		$this->assertStringNotContainsString( 'apb_post_viewed_', $code );
	}

	/**
	 * Only a hash identifies the visitor: their address is not stored anywhere.
	 */
	public function test_address_is_not_stored() {
		global $wpdb;

		$this->view( $this->post );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s OR option_name LIKE %s", '%203.0.113.10%', '%203.0.113.10%' ) );

		$this->assertSame( 0, $found );
	}
}
