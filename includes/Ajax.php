<?php
namespace APB;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Ajax class
 * Handles AJAX requests for fetching posts.
 *
 * @package APB
 */
class Ajax {
	/**
	 * The nonce action of the apbPosts request. Its own action, not core's wp_rest.
	 */
	const NONCE_ACTION = 'apb_load_posts';

	/**
	 * Constructor.
	 * Registers AJAX actions.
	 */
	public function __construct() {
		add_action( 'wp_ajax_apbPosts', [ $this, 'postsAjax' ] );
		add_action( 'wp_ajax_nopriv_apbPosts', [ $this, 'postsAjax' ] );
	}

	/**
	 * Handles the apbPosts AJAX request: the fallback the front end uses when the REST API can't
	 * be reached. Like the REST route, it only answers the query the server signed when it rendered
	 * the block, so a visitor can't make it run a query of their own.
	 *
	 * @return void
	 */
	public function postsAjax() {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		// The block prints this nonce (render.php, data-nonce) for every visitor, logged out too.
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			wp_send_json_error( __( 'Invalid Request', 'advanced-post-block' ) );
		}

		$query = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$sig = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';

		if ( ! Filter::verify( $query, $sig ) ) {
			wp_send_json_error( __( 'Invalid Request', 'advanced-post-block' ) );
		}

		$payload = Filter::unpack( $query );
		$queryAttr = $payload ? $payload['query'] : [];

		$postType = $queryAttr['postType'] ?? 'post';
		if ( ! is_string( $postType ) || ! is_post_type_viewable( $postType ) ) {
			wp_send_json_error( __( 'Invalid post type', 'advanced-post-block' ) );
		}

		$pageNumber = isset( $_POST['pageNumber'] ) ? max( 1, (int) sanitize_text_field( wp_unslash( $_POST['pageNumber'] ) ) ) : 1;

		// The total leaves out the skipped posts, as Posts::queryPosts() counts it for the REST route.
		$postsOffset = -1 === Posts::perPage( $queryAttr ) || ! is_numeric( $queryAttr['postsOffset'] ?? 0 ) ? 0 : max( 0, (int) ( $queryAttr['postsOffset'] ?? 0 ) );

		$allPosts = new \WP_Query(
			array_merge(
				Posts::arrangeQuery( $queryAttr ),
				[
					'posts_per_page' => 1,
					'fields' => 'ids',
					'no_found_rows' => false,
				]
			)
		);

		$totalPosts = max( 0, (int) $allPosts->found_posts - $postsOffset );

		wp_send_json_success(
			[
				// A page past the last one has no posts, as on the REST route.
				'posts' 		=> $pageNumber > Rest::lastPage( $queryAttr, $totalPosts ) ? [] : Posts::getPosts( $queryAttr, $pageNumber ),
				'totalPosts'	=> $totalPosts,
			]
		);
	}
}
new Ajax();
