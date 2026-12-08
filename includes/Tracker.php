<?php
namespace APB;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Tracker class
 * Handles post view tracking via AJAX.
 *
 * Sets no cookie: a visitor is recognised for a day by a keyed hash kept on the server. With the
 * WP Consent API active (CookieYes, Complianz and other consent tools support it), a view is counted
 * only with the visitor's consent to statistics. Sites can switch the counter off with the
 * apb_post_view_tracking filter.
 *
 * @package APB
 */
class Tracker {

	/**
	 * A visitor counts once per post in this time.
	 */
	const VISITOR_WINDOW = DAY_IN_SECONDS;

	/**
	 * The most views one post can gain in a minute, so a flood of requests can't inflate it.
	 */
	const MAX_PER_MINUTE = 120;

	/**
	 * Constructor.
	 * Registers hooks for tracking.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', [ $this, 'wpEnqueueScripts' ] );
		add_action( 'wp_ajax_apb_post_view', [ $this, 'incrementView' ] );
		add_action( 'wp_ajax_nopriv_apb_post_view', [ $this, 'incrementView' ] );

		// Tells the WP Consent API that the view counter asks for consent before it counts.
		add_filter( 'wp_consent_api_registered_' . plugin_basename( APB_DIR_PATH . 'plugin.php' ), '__return_true' );
	}

	/**
	 * Whether views of this post are counted at all.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function isEnabled( $post_id ) {
		/**
		 * Filters whether the plugin counts views of a post. Return false to switch the view counter off,
		 * on the whole site or for some posts: the tracker script is then not loaded and nothing is counted.
		 *
		 * @param bool $enabled Whether to count views. Default true.
		 * @param int  $post_id Post ID.
		 */
		return (bool) apply_filters( 'apb_post_view_tracking', true, (int) $post_id );
	}

	/**
	 * Whether the visitor allows statistics. Without the WP Consent API there is nothing to ask, so a
	 * view counts; the API itself also answers yes while no consent tool sets a consent type.
	 *
	 * @return bool
	 */
	public static function hasConsent() {
		return ! function_exists( 'wp_has_consent' ) || wp_has_consent( 'statistics', plugin_basename( APB_DIR_PATH . 'plugin.php' ) );
	}

	/**
	 * Enqueues the post view tracking script on single post pages.
	 *
	 * @return void
	 */
	public function wpEnqueueScripts() {
		if ( ! is_single() ) {
			return;
		}

		global $post;
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( ! self::isEnabled( $post->ID ) ) {
			return;
		}

		// The script itself waits for statistics consent when the WP Consent API is active.
		wp_enqueue_script( 'apb-post-view-tracker', APB_DIR_URL . 'public/js/tracker.js', [], APB_VERSION, true );

		wp_add_inline_script(
			'apb-post-view-tracker',
			'const apbPostViewTracker = ' . wp_json_encode(
				[
					'ajaxUrl'	=> admin_url( 'admin-ajax.php' ),
					// Only valid for this post, so a nonce taken from one page can't count another post.
					'nonce'		=> wp_create_nonce( self::nonceAction( $post->ID ) ),
					'postId'	=> $post->ID,
				]
			) . ';',
			'before'
		);
	}

	/**
	 * The nonce action for one post's view.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function nonceAction( $post_id ) {
		return 'apb_post_view_' . absint( $post_id );
	}

	/**
	 * Who is viewing, as a keyed hash of their IP address and browser. Only the hash is kept, for
	 * a day, so a visitor counts once per post; the IP address itself is never stored.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function visitorKey( $post_id ) {
		// REMOTE_ADDR only: forwarded-for headers are set by the client and could be changed per request.
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		/**
		 * Filters what identifies a visitor for the view count, for example the real client IP on a
		 * site behind a proxy that hides it. Returned as given; it is hashed before it is stored.
		 *
		 * @param string $visitor IP address and browser.
		 * @param int    $post_id Post ID.
		 */
		$visitor = (string) apply_filters( 'apb_post_view_visitor', $ip . '|' . $agent, $post_id );

		return 'apb_pv_' . substr( hash_hmac( 'sha256', $visitor . '|' . $post_id, wp_salt( 'nonce' ) ), 0, 32 );
	}

	/**
	 * Takes one view from the post's allowance for the current minute.
	 *
	 * @param int $post_id Post ID.
	 * @return bool False when the post already gained the most views allowed this minute.
	 */
	private static function withinRate( $post_id ) {
		$key  = 'apb_pv_rate_' . $post_id;
		$rate = get_transient( $key );
		$now  = (int) floor( time() / MINUTE_IN_SECONDS );

		if ( ! is_array( $rate ) || ( $rate['minute'] ?? 0 ) !== $now ) {
			$rate = [
				'minute' => $now,
				'count'  => 0,
			];
		}

		if ( $rate['count'] >= self::MAX_PER_MINUTE ) {
			return false;
		}

		++$rate['count'];
		set_transient( $key, $rate, 2 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Increments the view count for a post via AJAX.
	 *
	 * Counts only a published, viewable post, with the nonce printed on that post's own page, once
	 * per visitor per day, and never faster than MAX_PER_MINUTE for one post.
	 *
	 * @return void
	 */
	public function incrementView() {
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;

		if ( ! $post_id ) {
			wp_send_json_error( __( 'Invalid Post ID', 'advanced-post-block' ) );
		}

		check_ajax_referer( self::nonceAction( $post_id ), 'nonce' );

		// Security Check: Ensure post exists and is published
		$post_status = get_post_status( $post_id );
		if ( 'publish' !== $post_status ) {
			wp_send_json_error( __( 'Post is not published', 'advanced-post-block' ) );
		}

		// Security Check: Ensure post type is viewable
		$post_type = get_post_type( $post_id );
		if ( ! is_post_type_viewable( $post_type ) ) {
			wp_send_json_error( __( 'Post type is not viewable', 'advanced-post-block' ) );
		}

		// Switched off, or the visitor did not allow statistics: the WP Consent API keeps the choice
		// in a cookie the browser sends with this request.
		if ( ! self::isEnabled( $post_id ) || ! self::hasConsent() ) {
			wp_send_json_error( __( 'Views are not counted', 'advanced-post-block' ) );
		}

		// The same visitor again within a day: answered like a counted view, so it gives nothing away.
		$visitor = self::visitorKey( $post_id );
		if ( get_transient( $visitor ) ) {
			wp_send_json_success( __( 'Already viewed', 'advanced-post-block' ) );
		}

		if ( ! self::withinRate( $post_id ) ) {
			wp_send_json_success( __( 'Already viewed', 'advanced-post-block' ) );
		}

		set_transient( $visitor, 1, self::VISITOR_WINDOW );

		$views = get_post_meta( $post_id, 'apb_post_views_count', true );
		$views = $views ? (int) $views : 0;
		update_post_meta( $post_id, 'apb_post_views_count', $views + 1 );

		wp_send_json_success( __( 'View incremented', 'advanced-post-block' ) );
	}
}
new Tracker();
