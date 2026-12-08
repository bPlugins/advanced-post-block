<?php
/**
 * Post view count: only real views of a published post, once per visitor, never in a flood, only
 * with consent, and with no cookie.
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
	 * Starts as a logged-out visitor with a fresh post.
	 */
	public function set_up() {
		parent::set_up();

		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );

		wp_set_current_user( 0 );
		$this->post = self::factory()->post->create( [ 'post_status' => 'publish' ] );

		$_SERVER['REMOTE_ADDR']     = '203.0.113.10';
		$_SERVER['HTTP_USER_AGENT'] = 'Test browser';
	}

	/**
	 * Sends one view, as the tracker script does.
	 *
	 * @param int         $post_id Post ID sent.
	 * @param string|null $nonce   Nonce sent; the post's own nonce by default.
	 * @return array|null
	 */
	private function view( $post_id, $nonce = null ) {
		$_POST                = [
			'post_id' => $post_id,
			'nonce'   => null === $nonce ? wp_create_nonce( APB\Tracker::nonceAction( $post_id ) ) : $nonce,
		];
		$_REQUEST             = $_POST;
		$this->_last_response = '';

		try {
			$this->_handleAjax( 'apb_post_view' );
		} catch ( WPAjaxDieStopException $e ) {
			return [ 'stopped' => $e->getMessage() ];
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return json_decode( $this->_last_response, true );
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
	 * One visitor counts once per post, however often they call.
	 */
	public function test_a_visitor_counts_once() {
		$this->view( $this->post );
		$this->view( $this->post );
		$this->view( $this->post );

		$this->assertSame( 1, $this->views( $this->post ) );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.11';
		$this->view( $this->post );

		$this->assertSame( 2, $this->views( $this->post ), 'Another visitor counts.' );
	}

	/**
	 * A nonce from one post's page can't count another post.
	 */
	public function test_nonce_belongs_to_one_post() {
		$other = self::factory()->post->create( [ 'post_status' => 'publish' ] );

		$response = $this->view( $other, wp_create_nonce( APB\Tracker::nonceAction( $this->post ) ) );

		$this->assertArrayHasKey( 'stopped', $response );
		$this->assertSame( 0, $this->views( $other ) );
	}

	/**
	 * Drafts and private posts are never counted.
	 */
	public function test_only_published_posts() {
		$draft = self::factory()->post->create( [ 'post_status' => 'draft' ] );

		$response = $this->view( $draft );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 0, $this->views( $draft ) );
	}

	/**
	 * Even from many addresses, a post gains at most MAX_PER_MINUTE views a minute.
	 */
	public function test_flood_is_capped() {
		for ( $i = 0; $i < APB\Tracker::MAX_PER_MINUTE + 15; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '198.51.100.' . ( $i % 250 ) . '';
			$_SERVER['HTTP_USER_AGENT'] = 'Bot ' . $i;
			$this->view( $this->post );
		}

		$this->assertSame( APB\Tracker::MAX_PER_MINUTE, $this->views( $this->post ) );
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

		$response = $this->view( $this->post );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 0, $this->views( $this->post ) );
		$this->assertSame( [ 'statistics', plugin_basename( APB_DIR_PATH . 'plugin.php' ) ], $asked[0] ?? null );

		remove_filter( 'wp_has_consent', $deny, 10 );
		$this->view( $this->post );

		$this->assertSame( 1, $this->views( $this->post ), 'Counted once consent is given.' );
	}

	/**
	 * The apb_post_view_tracking filter switches the counter off: no script, no count.
	 */
	public function test_can_be_switched_off() {
		add_filter( 'apb_post_view_tracking', '__return_false' );

		// A fresh script registry, so a script another test enqueued doesn't count here.
		$GLOBALS['wp_scripts'] = new WP_Scripts(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->go_to( get_permalink( $this->post ) );
		do_action( 'wp_enqueue_scripts' );
		$this->assertFalse( wp_script_is( 'apb-post-view-tracker', 'enqueued' ), 'The tracker script is not loaded.' );

		$response = $this->view( $this->post );
		$this->assertFalse( $response['success'] );
		$this->assertSame( 0, $this->views( $this->post ) );

		remove_filter( 'apb_post_view_tracking', '__return_false' );
		$this->go_to( get_permalink( $this->post ) );
		do_action( 'wp_enqueue_scripts' );
		$this->assertTrue( wp_script_is( 'apb-post-view-tracker', 'enqueued' ), 'Loaded again once switched on.' );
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
