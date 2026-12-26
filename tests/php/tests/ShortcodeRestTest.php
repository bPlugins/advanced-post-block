<?php
/**
 * The ShortCode (apb) post type in the core REST API.
 *
 * @package APB
 */

/**
 * The block editor reads shortcode posts through /wp/v2/apb, but they are block settings, not
 * content: only users who can edit them (the post type's edit_pages) may list or read them.
 */
class ShortcodeRestTest extends WP_Test_REST_TestCase {

	/**
	 * A published shortcode post.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * A published shortcode post and a fresh REST server.
	 */
	public function set_up() {
		parent::set_up();

		$this->id = self::factory()->post->create(
			[
				'post_type'    => 'apb',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:ap-block/posts {"layout":"default"} /-->',
			]
		);

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	/**
	 * Drops the REST server between tests.
	 */
	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tear_down();
	}

	/**
	 * Status codes of the collection and the single post for the current user.
	 *
	 * @return int[]
	 */
	private function statuses() {
		return [
			rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/apb' ) )->get_status(),
			rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/apb/' . $this->id ) )->get_status(),
		];
	}

	/**
	 * The post type uses the plugin's controller.
	 */
	public function test_uses_the_plugin_controller() {
		$this->assertInstanceOf( APB\Admin\ShortcodeRestController::class, get_post_type_object( 'apb' )->get_rest_controller() );
	}

	/**
	 * Visitors get 401 for the list and for a single post.
	 */
	public function test_logged_out_is_refused() {
		wp_set_current_user( 0 );

		$this->assertSame( [ 401, 401 ], $this->statuses() );

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/apb' ) );
		$this->assertErrorResponse( 'rest_forbidden', $response, 401 );
	}

	/**
	 * A logged-in user who can't edit posts gets 403.
	 */
	public function test_subscriber_is_refused() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$this->assertSame( [ 403, 403 ], $this->statuses() );
	}

	/**
	 * Contributors and Authors can edit posts but not shortcodes (built like pages): 403.
	 */
	public function test_contributor_and_author_are_refused() {
		foreach ( [ 'contributor', 'author' ] as $role ) {
			wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );

			$this->assertSame( [ 403, 403 ], $this->statuses(), $role );
		}
	}

	/**
	 * Editors and administrators read the list and the post.
	 */
	public function test_editor_and_admin_can_read() {
		foreach ( [ 'editor', 'administrator' ] as $role ) {
			wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );

			$this->assertSame( [ 200, 200 ], $this->statuses(), $role );

			$list = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/apb' ) )->get_data();
			$this->assertContains( $this->id, wp_list_pluck( $list, 'id' ), $role );
		}
	}
}
