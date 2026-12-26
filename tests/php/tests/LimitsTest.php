<?php
/**
 * The ceiling on "All", the labelled query signature, the facet cache that lasts between requests
 * and the view count that never loses a view.
 *
 * @package APB
 */

use APB\Filter;
use APB\Posts;
use APB\Tracker;

/**
 * Limits and counters.
 */
class LimitsTest extends WP_UnitTestCase {

	/**
	 * "All" lists at most 500 posts, and a site can change that.
	 */
	public function test_all_has_a_ceiling() {
		$this->assertSame( 500, Posts::allPostsLimit() );
		$this->assertSame( 500, Posts::arrangeQuery( [ 'isPostsPerPageAll' => true ] )['posts_per_page'] );
		$this->assertSame( 500, Posts::arrangeQuery( [ 'postsPerPage' => -1 ] )['posts_per_page'] );
		$this->assertSame( 6, Posts::arrangeQuery( [ 'postsPerPage' => 6 ] )['posts_per_page'] );

		self::factory()->post->create_many( 3 );
		$limit = static function () {
			return 2;
		};
		add_filter( 'apb_all_posts_limit', $limit );

		$data = Posts::queryPosts( [ 'isPostsPerPageAll' => true ] );
		$this->assertCount( 2, $data['posts'] );
		$this->assertSame( 2, Posts::arrangeQuery( [ 'isPostsPerPageAll' => true, 'postsOrderBy' => 'rand' ] )['posts_per_page'] );

		remove_filter( 'apb_all_posts_limit', $limit );
	}

	/**
	 * A limit below 1 from the filter still lists one post, never "no limit".
	 */
	public function test_all_ceiling_is_at_least_one() {
		$zero = static function () {
			return 0;
		};
		add_filter( 'apb_all_posts_limit', $zero );
		$this->assertSame( 1, Posts::allPostsLimit() );
		remove_filter( 'apb_all_posts_limit', $zero );
	}

	/**
	 * Query signatures carry their purpose; a page cached with the old, unlabelled signature of
	 * the query's JSON still works, and nothing else is accepted.
	 */
	public function test_query_signature_is_labelled() {
		$q = Filter::pack( [ 'query' => [ 'postsPerPage' => 3 ], 'filter' => [] ] );

		$this->assertSame( hash_hmac( 'sha256', 'apb-query|' . $q, wp_salt( 'nonce' ) ), Filter::sign( $q ) );
		$this->assertTrue( Filter::verify( $q, Filter::sign( $q ) ) );

		$legacy = hash_hmac( 'sha256', $q, wp_salt( 'nonce' ) );
		$this->assertTrue( Filter::verify( $q, $legacy ), 'A signature from a page cached before the label still works.' );

		// The legacy form is accepted for the query's JSON only.
		$other = 'view|1|2|abc';
		$this->assertFalse( Filter::verify( $other, hash_hmac( 'sha256', $other, wp_salt( 'nonce' ) ) ) );

		$this->assertFalse( Filter::verify( $q . ' ', Filter::sign( $q ) ) );
		$this->assertFalse( Filter::verify( $q, '' ) );
		$this->assertFalse( Filter::verify( [ $q ], Filter::sign( $q ) ) );
	}

	/**
	 * Without a persistent object cache, kept results go to a transient, so they outlive the request.
	 */
	public function test_stored_values_outlive_the_request() {
		$this->assertFalse( (bool) wp_using_ext_object_cache() );

		$key = Filter::cacheKey( 'facets', [ 'test' ] );
		Filter::storedSet( $key, [ 'taxonomies' => [] ], MINUTE_IN_SECONDS );

		$this->assertSame( [ 'taxonomies' => [] ], get_transient( 'apb_f_' . md5( $key ) ) );

		wp_cache_flush(); // What the end of a request does to the default object cache.
		$this->assertSame( [ 'taxonomies' => [] ], Filter::storedGet( $key ) );
	}

	/**
	 * Each call adds exactly one view, starting from no count, a count, or a count edited by hand.
	 */
	public function test_add_view() {
		$post = self::factory()->post->create();

		Tracker::addView( $post );
		$this->assertSame( '1', get_post_meta( $post, 'apb_post_views_count', true ) );

		Tracker::addView( $post );
		Tracker::addView( $post );
		$this->assertSame( '3', get_post_meta( $post, 'apb_post_views_count', true ) );

		update_post_meta( $post, 'apb_post_views_count', 'abc' );
		Tracker::addView( $post );
		$this->assertSame( '1', get_post_meta( $post, 'apb_post_views_count', true ) );

		$this->assertCount( 1, get_post_meta( $post, 'apb_post_views_count' ) );
	}

	/**
	 * Two views counted at the same moment: the second request reads the count before the first one
	 * writes it. Both count.
	 */
	public function test_add_view_does_not_lose_a_concurrent_view() {
		$post = self::factory()->post->create();
		update_post_meta( $post, 'apb_post_views_count', 10 );

		// The other request read the count (10) and is about to write.
		$staleRead = (int) get_post_meta( $post, 'apb_post_views_count', true );
		Tracker::addView( $post );
		Tracker::addView( $post ); // The other request's view, counted in the database, not from $staleRead.

		$this->assertSame( 10, $staleRead );
		$this->assertSame( '12', get_post_meta( $post, 'apb_post_views_count', true ) );
	}
}
