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

		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			wp_send_json_error( __( 'Invalid Request', 'advanced-post-block' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked against its signature below, then decoded.
		$query = isset( $_POST['q'] ) ? wp_unslash( $_POST['q'] ) : '';
		$sig = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';

		if ( ! Filter::verify( $query, $sig ) ) {
			wp_send_json_error( __( 'Invalid Request', 'advanced-post-block' ) );
		}

		$payload = json_decode( $query, true );
		$queryAttr = isset( $payload['query'] ) && is_array( $payload['query'] ) ? $payload['query'] : [];

		$postType = $queryAttr['postType'] ?? 'post';
		if ( ! is_string( $postType ) || ! is_post_type_viewable( $postType ) ) {
			wp_send_json_error( __( 'Invalid post type', 'advanced-post-block' ) );
		}

		$pageNumber = isset( $_POST['pageNumber'] ) ? max( 1, (int) sanitize_text_field( wp_unslash( $_POST['pageNumber'] ) ) ) : 1;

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

		wp_send_json_success(
			[
				'posts' 		=> Posts::getPosts( $queryAttr, $pageNumber ),
				'totalPosts'	=> (int) $allPosts->found_posts,
			]
		);
	}
}
new Ajax();
