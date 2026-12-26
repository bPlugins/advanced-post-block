<?php
/**
 * The admin-ajax stand-in for the posts REST route.
 *
 * @package APB
 */

use APB\Filter;

/**
 * The apbPosts action is open to visitors, so like the REST route it only answers a query the
 * server signed: a visitor can't make it run a query of their own.
 */
class LegacyAjaxTest extends WP_Ajax_UnitTestCase {

	/**
	 * Starts as a logged-out visitor with three published posts and one draft.
	 */
	public function set_up() {
		parent::set_up();

		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );

		self::factory()->post->create_many( 3, [ 'post_status' => 'publish' ] );
		self::factory()->post->create( [ 'post_status' => 'draft' ] );
		wp_set_current_user( 0 );
	}

	/**
	 * Sends one apbPosts request.
	 *
	 * @param array $post Posted values; a valid nonce is added unless one is given.
	 * @return array|null
	 */
	private function call( $post ) {
		$_POST                = array_merge( [ '_wpnonce' => wp_create_nonce( 'apb_load_posts' ) ], $post );
		$_REQUEST             = $_POST;
		$this->_last_response = '';

		try {
			$this->_handleAjax( 'apbPosts' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return json_decode( $this->_last_response, true );
	}

	/**
	 * A query signed by the server is answered: published posts only.
	 */
	public function test_signed_query_is_answered() {
		$q = wp_json_encode(
			[
				'query'  => Posts_Query_Fixture::attrs(),
				'filter' => [],
			]
		);

		$answer = $this->call(
			[
				'q'   => $q,
				'sig' => Filter::sign( $q ),
			]
		);

		$this->assertTrue( $answer['success'] );
		$this->assertCount( 3, $answer['data']['posts'] );
		$this->assertSame( 3, $answer['data']['totalPosts'] );
	}

	/**
	 * The nonce is the plugin's own action: core's wp_rest nonce is refused.
	 */
	public function test_nonce_action() {
		$q   = wp_json_encode(
			[
				'query'  => Posts_Query_Fixture::attrs(),
				'filter' => [],
			]
		);
		$sig = Filter::sign( $q );

		$this->assertFalse( $this->call( [ 'q' => $q, 'sig' => $sig, '_wpnonce' => wp_create_nonce( 'wp_rest' ) ] )['success'] );
		$this->assertFalse( $this->call( [ 'q' => $q, 'sig' => $sig, '_wpnonce' => '' ] )['success'] );
		$this->assertTrue( $this->call( [ 'q' => $q, 'sig' => $sig ] )['success'] );
	}

	/**
	 * A page past the last one has no posts; a negative Posts Per Page shows every post on page 1.
	 */
	public function test_pages_and_negative_posts_per_page() {
		$answer = function ( $attrs, $page ) {
			$q = wp_json_encode(
				[
					'query'  => array_merge( Posts_Query_Fixture::attrs(), $attrs ),
					'filter' => [],
				]
			);

			return $this->call(
				[
					'q'          => $q,
					'sig'        => Filter::sign( $q ),
					'pageNumber' => $page,
				]
			)['data'];
		};

		$this->assertCount( 1, $answer( [ 'postsPerPage' => 2 ], 2 )['posts'] );
		$this->assertSame( [], $answer( [ 'postsPerPage' => 2 ], 3 )['posts'] );
		$this->assertSame( [], $answer( [ 'postsPerPage' => 2 ], '99999999999999999999' )['posts'] );
		$this->assertSame( 3, $answer( [ 'postsPerPage' => 2 ], 999 )['totalPosts'] );

		$all = $answer( [ 'postsPerPage' => -1, 'postsOffset' => 1 ], 1 );
		$this->assertCount( 3, $all['posts'], 'All posts, offset ignored' );
		$this->assertSame( 3, $all['totalPosts'] );
		$this->assertSame( [], $answer( [ 'postsPerPage' => -1 ], 2 )['posts'] );
	}

	/**
	 * The total leaves out the posts the offset skips, as the REST route counts it, and "All posts"
	 * ignores the offset.
	 */
	public function test_total_leaves_out_the_offset() {
		foreach ( [ [ false, 2 ], [ true, 3 ] ] as list( $all, $expected ) ) {
			$q = wp_json_encode(
				[
					'query'  => array_merge(
						Posts_Query_Fixture::attrs(),
						[
							'postsOffset'       => 1,
							'isPostsPerPageAll' => $all,
						]
					),
					'filter' => [],
				]
			);

			$answer = $this->call(
				[
					'q'   => $q,
					'sig' => Filter::sign( $q ),
				]
			);

			$label = $all ? 'All posts' : 'Offset 1';
			$this->assertTrue( $answer['success'], $label );
			$this->assertSame( $expected, $answer['data']['totalPosts'], $label );
			$this->assertCount( $expected, $answer['data']['posts'], $label );
		}
	}

	/**
	 * Raw query attributes, a missing signature and a changed query are all refused.
	 */
	public function test_unsigned_or_changed_query_is_refused() {
		$this->assertFalse( $this->call( [ 'queryAttr' => [ 'isPostsPerPageAll' => true, 'postsOrderBy' => 'rand' ] ] )['success'], 'The old raw attributes' );

		$q = wp_json_encode( [ 'query' => Posts_Query_Fixture::attrs() ] );
		$this->assertFalse( $this->call( [ 'q' => $q ] )['success'], 'No signature' );

		$changed = wp_json_encode( [ 'query' => array_merge( Posts_Query_Fixture::attrs(), [ 'isPostsPerPageAll' => true ] ) ] );
		$this->assertFalse(
			$this->call(
				[
					'q'   => $changed,
					'sig' => Filter::sign( $q ),
				]
			)['success'],
			'A query changed after signing'
		);
	}
}

/**
 * The query attributes render.php signs for a plain block.
 */
class Posts_Query_Fixture {

	/**
	 * Query attributes as APB\Posts::queryAttr() builds them.
	 *
	 * @return array
	 */
	public static function attrs() {
		return APB\Posts::queryAttr(
			[
				'postType'     => 'post',
				'postsPerPage' => 6,
			]
		);
	}
}
