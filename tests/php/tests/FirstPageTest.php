<?php
/**
 * Page 1 printed with the block, and the posts cache on sites without a persistent object cache.
 *
 * @package APB
 */

use APB\Filter;
use APB\Rest;

/**
 * render.php prints page 1 of the unfiltered view (data-request's `initial`) from the same code
 * and cache as the REST route, so view.js needs no request for it. Answers to signed queries are
 * kept in transients when there is no persistent object cache (the test site has none).
 */
class FirstPageTest extends WP_Test_REST_TestCase {

	/**
	 * REST server.
	 *
	 * @var WP_REST_Server
	 */
	private $server;

	/**
	 * Five published posts and a fresh REST server.
	 */
	public function set_up() {
		parent::set_up();

		self::factory()->post->create_many( 5, [ 'post_status' => 'publish' ] );

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );
	}

	/**
	 * Drops the server and the runtime cache between tests.
	 */
	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_cache_flush();

		parent::tear_down();
	}

	/**
	 * Renders one posts block and returns the request it printed.
	 *
	 * @param array $attrs Block attributes.
	 * @return array
	 */
	private function printedRequest( $attrs ) {
		$html = do_blocks( '<!-- wp:ap-block/posts ' . serialize_block_attributes( $attrs ) . ' /-->' );

		$this->assertSame( 1, preg_match( "/data-request='([^']*)'/", $html, $m ), 'data-request is printed' );

		return json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true );
	}

	/**
	 * Sends a GET request to the posts route.
	 *
	 * @param array $params Query parameters.
	 * @return WP_REST_Response
	 */
	private function get( $params ) {
		$request = new WP_REST_Request( 'GET', '/apb/v1/posts' );
		$request->set_query_params( $params );

		return $this->server->dispatch( $request );
	}

	/**
	 * A REST answer as the browser reads it.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return array
	 */
	private function asJson( $response ) {
		return json_decode( wp_json_encode( $response->get_data() ), true );
	}

	/**
	 * Starts what a new request would: an empty runtime cache, and the change tracking set up the
	 * way the plugin does when it loads.
	 */
	private function newRequest() {
		remove_action( 'wp_cache_set_last_changed', [ Filter::class, 'onLastChanged' ] );
		wp_cache_flush();
		Filter::trackChanges();
	}

	/**
	 * Posts queries run so far.
	 *
	 * @return int
	 */
	private function postQueries() {
		return did_action( 'pre_get_posts' );
	}

	/**
	 * Kept answers (posts entries) in the options table.
	 *
	 * @return int
	 */
	private function keptAnswers() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test inspection.
		$values = $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_apb_f_' ) . '%' ) );

		return count(
			array_filter(
				array_map( 'maybe_unserialize', $values ),
				function ( $value ) {
					return is_array( $value ) && array_key_exists( 'posts', $value );
				}
			)
		);
	}

	/**
	 * An unfiltered block prints page 1, equal to the REST answer for its signed query, and the
	 * REST route then answers from the kept copy without a posts query.
	 */
	public function test_render_prints_page_one_equal_to_the_rest_answer() {
		$request = $this->printedRequest( [ 'postsPerPage' => 2 ] );

		$this->assertArrayHasKey( 'initial', $request );
		$this->assertCount( 2, $request['initial']['posts'] );
		$this->assertSame( 5, $request['initial']['totalPosts'] );
		$this->assertSame( 1, $this->keptAnswers(), 'render.php kept the answer' );

		$this->newRequest();
		$before   = $this->postQueries();
		$response = $this->get(
			[
				'q'   => $request['query'],
				'sig' => $request['sig'],
			]
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $request['initial'], $this->asJson( $response ) );
		$this->assertSame( 0, $this->postQueries() - $before, 'the REST route read the copy render.php kept' );
	}

	/**
	 * With the filter on, page 1 with nothing picked is printed too, in the REST route's shape.
	 */
	public function test_filtered_block_prints_page_one() {
		$request = $this->printedRequest(
			[
				'postsPerPage'   => 3,
				'frontendFilter' => [
					'enabled'    => true,
					'taxonomies' => [ [ 'taxonomy' => 'category' ] ],
				],
			]
		);

		$this->assertArrayHasKey( 'initial', $request );
		$this->assertNotEmpty( $request['facets'] );

		$response = $this->get(
			[
				'q'   => $request['query'],
				'sig' => $request['sig'],
			]
		);
		$this->assertSame( $request['initial'], $this->asJson( $response ) );
	}

	/**
	 * "All" with more posts than a page holds leaves them to the browser, as before.
	 */
	public function test_large_all_is_not_printed() {
		// One more post than the largest page, with the five from set_up().
		self::factory()->post->create_many( APB\Posts::MAX_POSTS_PER_PAGE - 4, [ 'post_status' => 'publish' ] );

		$request = $this->printedRequest( [ 'isPostsPerPageAll' => true ] );
		$this->assertArrayNotHasKey( 'initial', $request );

		$request = $this->printedRequest( [ 'postsPerPage' => APB\Posts::MAX_POSTS_PER_PAGE ] );
		$this->assertCount( APB\Posts::MAX_POSTS_PER_PAGE, $request['initial']['posts'] );
	}

	/**
	 * A block rendered while another block's posts are being built (a filter that renders blocks)
	 * leaves its posts to the browser instead of querying again.
	 */
	public function test_nested_block_leaves_its_posts_to_the_browser() {
		$nested = '';
		$render = function ( $posts ) use ( &$nested ) {
			if ( '' === $nested ) {
				$nested = do_blocks( '<!-- wp:ap-block/posts {"postsPerPage":1} /-->' );
			}
			return $posts;
		};

		add_filter( 'posts_results', $render );
		$request = $this->printedRequest( [ 'postsPerPage' => 2 ] );
		remove_filter( 'posts_results', $render );

		$this->assertArrayHasKey( 'initial', $request );
		$this->assertSame( 1, preg_match( "/data-request='([^']*)'/", $nested, $m ), 'the nested block is printed' );
		$this->assertArrayNotHasKey( 'initial', json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true ) );
	}

	/**
	 * Editor requests (unsaved attributes) never carry a printed page and are never kept.
	 */
	public function test_editor_requests_have_no_initial_and_are_not_kept() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$response = $this->get(
			[
				'attrs' => wp_json_encode(
					[
						'query'  => [
							'postType'     => 'post',
							'postsPerPage' => 2,
						],
						'filter' => [],
					]
				),
			]
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayNotHasKey( 'initial', $response->get_data() );
		$this->assertSame( 0, $this->keptAnswers() );
		$this->assertArrayNotHasKey( 'Cache-Control', $response->get_headers() );
	}

	/**
	 * Without a persistent object cache a second identical signed request is answered from the
	 * transient, and a page that changes the posts is seen by the next request.
	 */
	public function test_signed_answers_outlive_the_request() {
		$this->assertFalse( (bool) wp_using_ext_object_cache(), 'the test site has no persistent object cache' );

		$q    = Filter::pack(
			[
				'query'  => [
					'postType'     => 'post',
					'postsPerPage' => 2,
				],
				'filter' => [],
			]
		);
		$args = [
			'q'    => $q,
			'sig'  => Filter::sign( $q ),
			'page' => 2,
		];

		$first = $this->asJson( $this->get( $args ) );
		$this->assertSame( 1, $this->keptAnswers() );

		$this->newRequest();
		$before = $this->postQueries();
		$this->assertSame( $first, $this->asJson( $this->get( $args ) ) );
		$this->assertSame( 0, $this->postQueries() - $before, 'answered from the transient' );

		// A new post moves the stamp, so the next request does not read the old answer.
		self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$this->newRequest();
		$this->assertSame( 6, $this->get( $args )->get_data()['totalPosts'] );
	}

	/**
	 * The stamp stays put between requests and moves when posts or terms change.
	 */
	public function test_stamp_moves_only_on_changes() {
		$stamp = Filter::lastChanged();

		$this->newRequest();
		$this->assertSame( $stamp, Filter::lastChanged() );

		$postId = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$this->assertNotSame( $stamp, Filter::lastChanged() );

		$stamp = Filter::lastChanged();
		$this->newRequest();
		wp_set_post_categories( $postId, [ self::factory()->category->create() ] );
		$this->assertNotSame( $stamp, Filter::lastChanged() );
	}

	/**
	 * Random order is printed (random per page view) but never kept, and never cached by a CDN.
	 */
	public function test_random_order_is_never_kept() {
		$request = $this->printedRequest(
			[
				'postsPerPage' => 2,
				'postsOrderBy' => 'rand',
			]
		);
		$this->assertArrayHasKey( 'initial', $request );

		$response = $this->get(
			[
				'q'   => $request['query'],
				'sig' => $request['sig'],
			]
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 0, $this->keptAnswers() );
		$this->assertArrayNotHasKey( 'Cache-Control', $response->get_headers() );
		$this->assertTrue( Rest::isRandom( [ 'postsOrderBy' => 'rand' ] ) );
	}

	/**
	 * Anonymous answers to a signed, ordered query may be cached for a minute; a logged-in
	 * visitor's are not.
	 */
	public function test_cache_control_only_for_anonymous_requests() {
		$request = $this->printedRequest( [ 'postsPerPage' => 2 ] );
		$args    = [
			'q'   => $request['query'],
			'sig' => $request['sig'],
		];

		$headers = $this->get( $args )->get_headers();
		$this->assertSame( 'public, max-age=60', $headers['Cache-Control'] ?? null );

		// A logged-in visitor's request without a nonce runs logged out, but still carries the cookie.
		$_COOKIE[ LOGGED_IN_COOKIE ] = 'someone|1|token|hash';
		$headers                     = $this->get( $args )->get_headers();
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertArrayNotHasKey( 'Cache-Control', $headers );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertArrayNotHasKey( 'Cache-Control', $this->get( $args )->get_headers() );
	}

	/**
	 * A logged-in visitor's page 1 is printed for them but never shared: a membership plugin can
	 * show them text that logged-out visitors must not get, from the page or from the REST route.
	 */
	public function test_logged_in_answers_are_never_shared() {
		$mark = function ( $text ) {
			return is_user_logged_in() ? $text . ' MEMBERSONLY' : $text;
		};
		add_filter( 'the_content', $mark );
		add_filter( 'get_the_excerpt', $mark );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$member = $this->printedRequest( [ 'postsPerPage' => 2 ] );

		$this->assertStringContainsString( 'MEMBERSONLY', wp_json_encode( $member['initial'] ), 'the member sees their own text' );
		$this->assertSame( 0, $this->keptAnswers(), 'a logged-in answer is not kept' );

		wp_set_current_user( 0 );
		$this->newRequest();
		$visitor  = $this->printedRequest( [ 'postsPerPage' => 2 ] );
		$response = $this->get(
			[
				'q'   => $visitor['query'],
				'sig' => $visitor['sig'],
			]
		);

		remove_filter( 'the_content', $mark );
		remove_filter( 'get_the_excerpt', $mark );

		$this->assertStringNotContainsString( 'MEMBERSONLY', wp_json_encode( $visitor['initial'] ) );
		$this->assertStringNotContainsString( 'MEMBERSONLY', wp_json_encode( $this->asJson( $response ) ) );
		$this->assertSame( 1, $this->keptAnswers(), 'the logged-out answer is kept' );
	}
}
