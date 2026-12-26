<?php
/**
 * The posts REST route.
 *
 * @package APB
 */

use APB\Filter;

/**
 * GET /apb/v1/posts answers two callers: visitors, who send back the query the page was
 * signed with (`q` + `sig`), and the editor, which sends raw attributes (`attrs`) and must
 * be able to edit posts.
 */
class RestTest extends WP_Test_REST_TestCase {

	const ROUTE = '/apb/v1/posts';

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
	 * Drops the server and the posts cache between tests.
	 */
	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_cache_flush();

		parent::tear_down();
	}

	/**
	 * Sends a GET request to the route.
	 *
	 * @param array $params Query parameters.
	 * @return WP_REST_Response
	 */
	private function get( $params ) {
		$request = new WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params( $params );

		return $this->server->dispatch( $request );
	}

	/**
	 * The query a block prints, as JSON.
	 *
	 * @param array $query Query attributes.
	 * @return string
	 */
	private function payload( $query = [] ) {
		return wp_json_encode(
			[
				'query'  => array_merge(
					[
						'postType'     => 'post',
						'postsPerPage' => 2,
					],
					$query
				),
				'filter' => [],
			]
		);
	}

	/**
	 * The route exists.
	 */
	public function test_route_is_registered() {
		$this->assertArrayHasKey( self::ROUTE, $this->server->get_routes() );
	}

	/**
	 * A visitor's signed query is answered, one page at a time.
	 */
	public function test_signed_query() {
		$q = $this->payload();

		$response = $this->get(
			[
				'q'    => $q,
				'sig'  => Filter::sign( $q ),
				'page' => 2,
			]
		);

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 5, $data['totalPosts'] );
		$this->assertCount( 2, $data['posts'] );
	}

	/**
	 * The query as render.php prints it, packed for sanitize_text_field(), is answered.
	 */
	public function test_packed_query() {
		$q = Filter::pack( json_decode( $this->payload(), true ) );

		$response = $this->get(
			[
				'q'   => $q,
				'sig' => Filter::sign( $q ),
			]
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 2, $response->get_data()['posts'] );
	}

	/**
	 * A changed query, or none, is refused.
	 */
	public function test_unsigned_or_tampered_query_is_refused() {
		$q = $this->payload();

		$this->assertErrorResponse( 'apb_invalid_signature', $this->get( [ 'q' => $q ] ), 403 );
		$this->assertErrorResponse(
			'apb_invalid_signature',
			$this->get(
				[
					'q'   => $this->payload( [ 'postsPerPage' => 99 ] ),
					'sig' => Filter::sign( $q ),
				]
			),
			403
		);
		$this->assertErrorResponse( 'apb_invalid_signature', $this->get( [] ), 403 );
	}

	/**
	 * Raw attributes need a user who can edit posts.
	 */
	public function test_editor_attributes_need_edit_posts() {
		$attrs = $this->payload();

		$this->assertErrorResponse( 'apb_forbidden', $this->get( [ 'attrs' => $attrs ] ), 401 );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertErrorResponse( 'apb_forbidden', $this->get( [ 'attrs' => $attrs ] ), 403 );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'contributor' ] ) );
		$response = $this->get( [ 'attrs' => $attrs ] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 5, $response->get_data()['totalPosts'] );
	}

	/**
	 * A Contributor sending a single value where a list belongs gets posts, not a fatal error (SEC-2).
	 */
	public function test_editor_scalar_lists_do_not_crash() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'contributor' ] ) );

		$response = $this->get(
			[
				'attrs' => $this->payload(
					[
						'postsInclude' => '5',
						'postsExclude' => 7,
						'postsAuthors' => 'x',
					]
				),
			]
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 5, $response->get_data()['totalPosts'], 'The bad values are ignored' );
	}

	/**
	 * Booleans from the editor's JSON keep their meaning.
	 */
	public function test_editor_booleans() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$response = $this->get( [ 'attrs' => $this->payload( [ 'isPostsPerPageAll' => true ] ) ] );
		$this->assertCount( 5, $response->get_data()['posts'], 'true means every post' );

		$response = $this->get( [ 'attrs' => $this->payload( [ 'isPostsPerPageAll' => false ] ) ] );
		$this->assertCount( 2, $response->get_data()['posts'], 'false keeps the page size' );
	}

	/**
	 * How many answers (posts entries) the route has kept so far. The test site has no persistent
	 * object cache, so they are transients (Filter::storedSet()).
	 *
	 * @return int
	 */
	private function cachedEntries() {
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
	 * A page past the last one has no posts, in the same shape as any page. Once the query's total
	 * is known it is answered without a query, and it is never stored. With "All" (a negative Posts
	 * Per Page too) every page after the first is past the last.
	 */
	public function test_pages_past_the_last_are_empty() {
		$q    = $this->payload();
		$args = [
			'q'   => $q,
			'sig' => Filter::sign( $q ),
		];

		$first = $this->get( $args )->get_data();
		$this->assertCount( 2, $first['posts'] );

		$before = did_action( 'pre_get_posts' );
		$past   = $this->get( array_merge( $args, [ 'page' => 999999 ] ) );
		$this->assertSame( 0, did_action( 'pre_get_posts' ) - $before, 'answered from the known total' );
		$this->assertSame( 200, $past->get_status() );
		$this->assertSame( array_keys( $first ), array_keys( $past->get_data() ) );
		$this->assertSame( [], $past->get_data()['posts'] );
		$this->assertSame( $first['totalPosts'], $past->get_data()['totalPosts'] );
		$this->assertSame( 1, $this->cachedEntries() );

		// Without a known total (another query) the page is still empty.
		$q2   = $this->payload( [ 'postsOrder' => 'asc' ] );
		$past = $this->get(
			[
				'q'    => $q2,
				'sig'  => Filter::sign( $q2 ),
				'page' => PHP_INT_MAX,
			]
		)->get_data();
		$this->assertSame( [], $past['posts'] );
		$this->assertSame( $first['totalPosts'], $past['totalPosts'] );

		foreach ( [ [ 'isPostsPerPageAll' => true ], [ 'postsPerPage' => -1 ] ] as $all ) {
			$qa   = $this->payload( $all );
			$data = $this->get(
				[
					'q'    => $qa,
					'sig'  => Filter::sign( $qa ),
					'page' => 2,
				]
			)->get_data();
			$this->assertSame( [], $data['posts'], wp_json_encode( $all ) );

			$data = $this->get(
				[
					'q'   => $qa,
					'sig' => Filter::sign( $qa ),
				]
			)->get_data();
			$this->assertCount( $first['totalPosts'], $data['posts'], 'page 1 has every post: ' . wp_json_encode( $all ) );
		}
	}

	/**
	 * Only pages the query has are cached; a page past the last one is answered but not stored.
	 */
	public function test_pages_past_the_last_are_not_cached() {
		$q = $this->payload();

		$this->get(
			[
				'q'    => $q,
				'sig'  => Filter::sign( $q ),
				'page' => 3,
			]
		);
		$this->assertSame( 1, $this->cachedEntries(), 'page 3 of 5 posts at 2 a page exists' );

		$response = $this->get(
			[
				'q'    => $q,
				'sig'  => Filter::sign( $q ),
				'page' => 999999,
			]
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [], $response->get_data()['posts'] );
		$this->assertSame( 1, $this->cachedEntries(), 'a page past the last is not stored' );
	}

	/**
	 * Unsaved editor attributes are never cached.
	 */
	public function test_editor_requests_are_not_cached() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$response = $this->get( [ 'attrs' => $this->payload( [ 'postsPerPage' => 3 ] ) ] );
		$this->assertCount( 3, $response->get_data()['posts'] );
		$this->assertSame( 0, $this->cachedEntries() );
	}

	/**
	 * A filter pick is cached under the term it names; picks that name no allowed term are not cached.
	 */
	public function test_filter_picks_are_cached_by_term() {
		$news = self::factory()->category->create( [ 'slug' => 'news' ] );
		self::factory()->post->create(
			[
				'post_status'   => 'publish',
				'post_category' => [ $news ],
			]
		);

		$q = wp_json_encode(
			[
				'query'  => [
					'postType'     => 'post',
					'postsPerPage' => 2,
				],
				'filter' => [
					'enabled'    => true,
					'taxonomies' => [ [ 'taxonomy' => 'category' ] ],
				],
			]
		);
		$pick = function ( $slug ) use ( $q ) {
			return $this->get(
				[
					'q'   => $q,
					'sig' => Filter::sign( $q ),
					'tax' => [ 'category' => $slug ],
				]
			);
		};

		$this->assertSame( 1, $pick( 'news' )->get_data()['totalPosts'] );
		$this->assertSame( 1, $this->cachedEntries() );

		// The same term picked again (the slug's first value counts) reuses the entry.
		$this->assertSame( 1, $pick( 'news,anything' )->get_data()['totalPosts'] );
		$this->assertSame( 1, $this->cachedEntries() );

		foreach ( [ 'no-such-term', 'random-' . wp_generate_password( 8, false ) ] as $slug ) {
			$data = $pick( $slug )->get_data();
			$this->assertSame( 0, $data['totalPosts'], 'a pick that matches nothing returns nothing' );
			$this->assertSame( [], $data['posts'] );
		}
		$this->assertSame( 1, $this->cachedEntries(), 'unknown picks are not stored' );
	}

	/**
	 * Broken JSON and post types visitors cannot see are rejected.
	 */
	public function test_invalid_payloads() {
		$broken = '{not json';
		$this->assertErrorResponse(
			'apb_invalid_query',
			$this->get(
				[
					'q'   => $broken,
					'sig' => Filter::sign( $broken ),
				]
			),
			400
		);

		register_post_type( 'apb_private_type', [ 'public' => false ] );
		$q = $this->payload( [ 'postType' => 'apb_private_type' ] );
		$this->assertErrorResponse(
			'apb_invalid_post_type',
			$this->get(
				[
					'q'   => $q,
					'sig' => Filter::sign( $q ),
				]
			),
			400
		);
		unregister_post_type( 'apb_private_type' );
	}
}
