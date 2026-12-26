<?php
namespace APB;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Tracker class
 * Handles post view tracking via AJAX.
 *
 * Off until an administrator turns on "Count post views" (sites that already had counts keep it on).
 * Sets no cookie: a visitor is recognised for a day by a keyed hash of their IP address kept on the
 * server. With the WP Consent API active (CookieYes, Complianz and other consent tools support it), a
 * view is counted only with the visitor's consent to statistics.
 *
 * A view takes two requests. The page asks for a token, which is fetched fresh so it works on pages
 * served from a page cache, then sends the view with it at least MIN_TOKEN_AGE seconds later. The token
 * is signed for one post and one visitor, so a script has to request it from the same address and wait.
 *
 * @package APB
 */
class Tracker {

	/**
	 * A visitor counts once per post in this time.
	 */
	const VISITOR_WINDOW = DAY_IN_SECONDS;

	/**
	 * The most views one visitor (one IP address) can add in VISITOR_WINDOW, across all posts.
	 */
	const MAX_PER_VISITOR = 50;

	/**
	 * The most views the whole site can gain in a minute, so a flood from many addresses is bounded.
	 */
	const MAX_PER_MINUTE = 300;

	/**
	 * A view is counted only this many seconds or more after its token was issued.
	 */
	const MIN_TOKEN_AGE = 3;

	/**
	 * A token is valid for this many seconds.
	 */
	const MAX_TOKEN_AGE = 30 * MINUTE_IN_SECONDS;

	/**
	 * Constructor.
	 * Registers hooks for tracking.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', [ $this, 'wpEnqueueScripts' ] );
		add_action( 'wp_ajax_apb_post_view_token', [ $this, 'issueToken' ] );
		add_action( 'wp_ajax_nopriv_apb_post_view_token', [ $this, 'issueToken' ] );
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
		 * @param bool $enabled Whether to count views. Default: the "Count post views" setting.
		 * @param int  $post_id Post ID.
		 */
		return (bool) apply_filters( 'apb_post_view_tracking', Options::viewCounter(), (int) $post_id );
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

		// No nonce or token here: a page cache may serve this page for hours, so the script fetches both.
		wp_add_inline_script(
			'apb-post-view-tracker',
			'const apbPostViewTracker = ' . wp_json_encode(
				[
					'ajaxUrl'	=> admin_url( 'admin-ajax.php' ),
					'postId'	=> $post->ID,
					'wait'		=> ( self::MIN_TOKEN_AGE + 1 ) * 1000,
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
	 * Who is viewing, as a keyed hash of their IP address (an IPv6 address by its /64 network, which
	 * one connection usually holds). Only the hash is kept, for a day; the address itself is never stored.
	 * The browser is not part of it: changing the browser string doesn't make a new visitor.
	 *
	 * @return string
	 */
	public static function visitor() {
		// REMOTE_ADDR only: forwarded-for headers are set by the client and could be changed per request.
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$packed = '' !== $ip ? @inet_pton( $ip ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- An invalid address only means "unknown".

		if ( false !== $packed && 16 === strlen( $packed ) ) {
			$ip = bin2hex( substr( $packed, 0, 8 ) ) . '::/64';
		}

		/**
		 * Filters what identifies a visitor for the view count, for example the real client IP on a
		 * site behind a proxy that hides it. Returned as given; it is hashed before it is stored.
		 *
		 * @param string $visitor The IP address (an IPv6 address as its /64 network).
		 */
		$visitor = (string) apply_filters( 'apb_post_view_visitor', $ip );

		return substr( hash_hmac( 'sha256', 'visitor|' . $visitor, wp_salt( 'nonce' ) ), 0, 32 );
	}

	/**
	 * The signature of a token for one post, one visitor and one time.
	 *
	 * @param int    $post_id Post ID.
	 * @param int    $issued  When the token was issued (Unix time).
	 * @param string $visitor The visitor hash.
	 * @return string
	 */
	private static function sign( $post_id, $issued, $visitor ) {
		return hash_hmac( 'sha256', 'view|' . absint( $post_id ) . '|' . (int) $issued . '|' . $visitor, wp_salt( 'nonce' ) );
	}

	/**
	 * The post ID a request is about, if it's a published post of a viewable type whose views are
	 * counted and the visitor allows statistics. Otherwise answers with an error and stops.
	 *
	 * @return int
	 */
	private static function countablePost() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read before the nonce check, which needs the post ID; incrementView() checks it.
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;

		if ( ! $post_id ) {
			wp_send_json_error( __( 'Invalid Post ID', 'advanced-post-block' ) );
		}

		if ( 'publish' !== get_post_status( $post_id ) ) {
			wp_send_json_error( __( 'Post is not published', 'advanced-post-block' ) );
		}

		if ( ! is_post_type_viewable( get_post_type( $post_id ) ) ) {
			wp_send_json_error( __( 'Post type is not viewable', 'advanced-post-block' ) );
		}

		// A password-protected post counts only after the visitor has entered the password: the
		// cookie WordPress then sets comes with this request.
		if ( post_password_required( $post_id ) ) {
			wp_send_json_error( __( 'Views are not counted', 'advanced-post-block' ) );
		}

		// Switched off, or the visitor did not allow statistics: the WP Consent API keeps the choice
		// in a cookie the browser sends with this request.
		if ( ! self::isEnabled( $post_id ) || ! self::hasConsent() ) {
			wp_send_json_error( __( 'Views are not counted', 'advanced-post-block' ) );
		}

		return $post_id;
	}

	/**
	 * Gives the page a token for counting its view, and the nonce for the request that uses it. Fetched
	 * when the page loads, so a page served from a cache still gets a fresh one. Stores nothing.
	 *
	 * @return void
	 */
	public function issueToken() {
		$post_id = self::countablePost();
		$issued  = time();

		wp_send_json_success(
			[
				'issued' => $issued,
				'token'  => self::sign( $post_id, $issued, self::visitor() ),
				'nonce'  => wp_create_nonce( self::nonceAction( $post_id ) ),
			]
		);
	}

	/**
	 * Takes one view from an allowance stored in a transient, which starts again after $period.
	 *
	 * @param string $key    Transient name.
	 * @param int    $max    Views allowed in a period.
	 * @param int    $period Length of a period in seconds.
	 * @return bool False when the allowance is used up.
	 */
	private static function withinLimit( $key, $max, $period ) {
		$now   = time();
		$limit = get_transient( $key );

		if ( ! is_array( $limit ) || $now - (int) ( $limit['start'] ?? 0 ) >= $period ) {
			$limit = [
				'start' => $now,
				'count' => 0,
			];
		}

		if ( $limit['count'] >= $max ) {
			return false;
		}

		++$limit['count'];
		set_transient( $key, $limit, $period + MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Increments the view count for a post via AJAX.
	 *
	 * Counts a published, viewable post only with a token issued for this post and this visitor
	 * MIN_TOKEN_AGE to MAX_TOKEN_AGE seconds ago; once per visitor per post per day; at most
	 * MAX_PER_VISITOR views per visitor per day; and at most MAX_PER_MINUTE views a minute on the site.
	 *
	 * @return void
	 */
	public function incrementView() {
		$post_id = self::countablePost();

		check_ajax_referer( self::nonceAction( $post_id ), 'nonce' );

		$issued  = isset( $_POST['issued'] ) ? absint( wp_unslash( $_POST['issued'] ) ) : 0;
		$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$visitor = self::visitor();
		$age     = time() - $issued;

		if ( ! $issued || ! hash_equals( self::sign( $post_id, $issued, $visitor ), $token ) ) {
			wp_send_json_error( __( 'Invalid token', 'advanced-post-block' ) );
		}

		if ( $age < self::MIN_TOKEN_AGE || $age > self::MAX_TOKEN_AGE ) {
			wp_send_json_error( __( 'Expired token', 'advanced-post-block' ) );
		}

		// One record per visitor a day: the posts they were counted for.
		$key  = 'apb_pv_' . $visitor;
		$seen = get_transient( $key );
		if ( ! is_array( $seen ) || time() - (int) ( $seen['start'] ?? 0 ) >= self::VISITOR_WINDOW ) {
			$seen = [
				'start' => time(),
				'posts' => [],
			];
		}

		// Already counted, or the visitor used up their views for today: answered like a counted view,
		// so it gives nothing away.
		if ( in_array( $post_id, $seen['posts'], true ) || count( $seen['posts'] ) >= self::MAX_PER_VISITOR ) {
			wp_send_json_success( __( 'Already viewed', 'advanced-post-block' ) );
		}

		if ( ! self::withinLimit( 'apb_pv_rate', self::MAX_PER_MINUTE, MINUTE_IN_SECONDS ) ) {
			wp_send_json_success( __( 'Already viewed', 'advanced-post-block' ) );
		}

		$seen['posts'][] = $post_id;
		set_transient( $key, $seen, max( MINUTE_IN_SECONDS, self::VISITOR_WINDOW - ( time() - $seen['start'] ) ) );

		self::addView( $post_id );

		wp_send_json_success( __( 'View incremented', 'advanced-post-block' ) );
	}

	/**
	 * Adds one view to a post's count in a single database statement, so two views counted at the
	 * same moment both count (reading the count and writing it back would lose one).
	 *
	 * @param int $post_id The post.
	 * @return void
	 */
	public static function addView( $post_id ) {
		global $wpdb;

		$increment = function () use ( $wpdb, $post_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic increment has no API; the meta cache is cleared below.
			return (int) $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->postmeta} SET meta_value = meta_value + 1 WHERE post_id = %d AND meta_key = %s AND meta_value REGEXP '^[0-9]+$'",
					$post_id,
					'apb_post_views_count'
				)
			);
		};

		if ( ! $increment() ) {
			wp_cache_delete( $post_id, 'post_meta' );

			if ( metadata_exists( 'post', $post_id, 'apb_post_views_count' ) ) {
				// A count that is not a number (edited by hand) starts again.
				update_post_meta( $post_id, 'apb_post_views_count', 1 );
			} elseif ( ! add_post_meta( $post_id, 'apb_post_views_count', 1, true ) ) {
				// Another request added the first view in between.
				$increment();
			}
		}

		wp_cache_delete( $post_id, 'post_meta' );
	}
}
new Tracker();
