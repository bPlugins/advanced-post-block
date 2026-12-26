<?php
namespace APB;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Rest class
 * Serves posts to the block over the REST API.
 *
 * GET /wp-json/apb/v1/posts
 * - Visitors send the query string the block printed (`q`) with its signature (`sig`). No nonce
 *   is involved, so the request works from a cached page.
 * - The editor sends unsaved attributes (`attrs`) and must be logged in as someone who can edit posts.
 *
 * @package APB
 */
class Rest {
	const REST_NAMESPACE = 'apb/v1';
	const ROUTE = '/posts';

	/**
	 * Constructor.
	 * Registers the route.
	 */
	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'registerRoutes' ] );
	}

	/**
	 * The full URL of the posts route.
	 *
	 * @return string
	 */
	public static function url() {
		return rest_url( self::REST_NAMESPACE . self::ROUTE );
	}

	/**
	 * Registers the posts route.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			[
				'methods'				=> \WP_REST_Server::READABLE,
				'callback'				=> [ $this, 'getPosts' ],
				'permission_callback'	=> [ $this, 'canRead' ],
				'args'					=> [
					'q'			=> [
						'type' => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'sig'		=> [
						'type' => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'attrs'		=> [ 'type' => 'string' ],
					'page'		=> [
						'type' => 'integer',
						'default' => 1,
						'minimum' => 1,
					],
					'facets'	=> [
						'type' => 'boolean',
						'default' => false,
					],
				],
			]
		);
	}

	/**
	 * A signed query is public. Unsigned attributes are only accepted from editors.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function canRead( $request ) {
		if ( null !== $request->get_param( 'attrs' ) ) {
			return current_user_can( 'edit_posts' ) ? true : new \WP_Error( 'apb_forbidden', __( 'Invalid Request', 'advanced-post-block' ), [ 'status' => rest_authorization_required_code() ] );
		}

		if ( Filter::verify( $request->get_param( 'q' ), $request->get_param( 'sig' ) ) ) {
			return true;
		}

		return new \WP_Error( 'apb_invalid_signature', __( 'Invalid Request', 'advanced-post-block' ), [ 'status' => 403 ] );
	}

	/**
	 * Returns one page of posts, narrowed by the visitor's filter pick.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function getPosts( $request ) {
		$isEditor = null !== $request->get_param( 'attrs' );
		$read = self::readQuery( (string) $request->get_param( $isEditor ? 'attrs' : 'q' ) );

		if ( is_wp_error( $read ) ) {
			return $read;
		}

		list( $queryAttr, $filter ) = $read;

		$selection = Filter::selection( [ 'tax' => $request->get_param( 'tax' ) ], $filter );
		$pageNumber = max( 1, (int) $request->get_param( 'page' ) );
		$withFacets = rest_sanitize_boolean( $request->get_param( 'facets' ) );

		$response = rest_ensure_response( self::loadPosts( $queryAttr, $filter, $selection, $pageNumber, $withFacets, ! $isEditor ) );

		// A signed query has no per-visitor data, so a browser or CDN may keep the answer for a
		// minute. Not for logged-in visitors (the REST API treats a request without a nonce as
		// logged out, so their login cookie is checked too), unsaved editor attributes or random order.
		if ( ! $isEditor && ! self::isRandom( $queryAttr ) && ! is_user_logged_in() && empty( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) {
			$response->header( 'Cache-Control', 'public, max-age=60' );
		}

		return $response;
	}

	/**
	 * Reads a query the block printed (or the editor's attributes) the way every caller must, so
	 * the same query always gives the same cache key.
	 *
	 * @param string $packed A query made by Filter::pack(), already checked with Filter::verify(), or the editor's JSON.
	 * @return array|\WP_Error [ query attributes, clean filter settings ].
	 */
	public static function readQuery( $packed ) {
		// Both paths clean the query attributes: Filter::unpack() runs sanitize_array() on them.
		$payload = Filter::unpack( $packed );

		if ( null === $payload ) {
			return new \WP_Error( 'apb_invalid_query', __( 'Invalid Request', 'advanced-post-block' ), [ 'status' => 400 ] );
		}

		$queryAttr = $payload['query'];

		$postType = $queryAttr['postType'] ?? 'post';
		if ( ! is_string( $postType ) || ! is_post_type_viewable( $postType ) ) {
			return new \WP_Error( 'apb_invalid_post_type', __( 'Invalid post type', 'advanced-post-block' ), [ 'status' => 400 ] );
		}

		return [ $queryAttr, Filter::normalize( $payload['filter'] ?? [], $postType ) ];
	}

	/**
	 * Page 1 of a signed query with nothing picked in the filter, for render.php to print with
	 * the block. It is the same answer the REST route gives for that request, from the same cache.
	 *
	 * @param string $packed	The signed query render.php prints.
	 * @param bool   $isSigned	Whether the query comes from the site (false for a block rendered
	 *							from request attributes, which is never cached).
	 * @return array|null [ 'posts' => [], 'totalPosts' => int ], or null when it is not printed.
	 */
	public static function firstPage( $packed, $isSigned = true ) {
		static $isRunning = false;

		// A block rendered while its posts are being built (a filter on their content that renders
		// blocks) leaves its posts to the browser, instead of starting the query again.
		if ( $isRunning ) {
			return null;
		}

		$read = self::readQuery( $packed );

		if ( is_wp_error( $read ) ) {
			return null;
		}

		list( $queryAttr, $filter ) = $read;

		$isRunning = true;

		try {
			$data = self::loadPosts( $queryAttr, $filter, Filter::selection( [], $filter ), 1, false, $isSigned );
		} finally {
			$isRunning = false;
		}

		// "All" can be hundreds of posts: past a normal page the browser asks for them, as before.
		return count( $data['posts'] ) <= Posts::MAX_POSTS_PER_PAGE ? $data : null;
	}

	/**
	 * One page of posts with its total, and the filter choices when asked for. Used by the REST
	 * route and by render.php, so a printed page and a later request give the same answer.
	 *
	 * @param array $queryAttr	Query attributes from readQuery().
	 * @param array $filter		Clean filter settings from readQuery().
	 * @param array $selection	Clean picks from Filter::selection().
	 * @param int   $pageNumber	Page to load.
	 * @param bool  $withFacets	Add the filter choices (only when the filter is on).
	 * @param bool  $isSigned	Whether the query comes from the site (a saved block or a signed
	 *							query). Only those are cached; unsaved editor attributes never are.
	 * @return array [ 'posts' => [], 'totalPosts' => int, 'facets' => [] when asked for ]
	 */
	public static function loadPosts( $queryAttr, $filter, $selection, $pageNumber = 1, $withFacets = false, $isSigned = true ) {
		$pageNumber = max( 1, (int) $pageNumber );
		$withFacets = $filter['enabled'] && $withFacets;

		// The cache key holds only values the site resolved itself: the signed query, the picked
		// terms' IDs and a page that exists. Random order must stay random, unsaved editor
		// attributes can be anything, and a pick that matches no allowed term has nothing to keep.
		// Kept values outlive the request even without a persistent object cache (Filter::storedSet()).
		// Only answers built for a logged-out visitor are shared between visitors: a logged-in visitor's
		// posts can hold text that a membership plugin shows only to them. (The REST route runs logged
		// out: the front end sends no nonce.)
		$isShared = $isSigned && ! is_user_logged_in();
		$useCache = $isShared && ! self::isRandom( $queryAttr );
		$terms = $useCache ? Filter::resolve( $selection, $filter ) : null;
		$useCache = $useCache && null !== $terms;
		$cacheKey = $useCache ? Filter::cacheKey( 'posts', [ $queryAttr, $filter, $terms, $pageNumber, $withFacets, get_locale() ] ) : '';
		$data = $useCache ? Filter::storedGet( $cacheKey ) : false;

		if ( is_array( $data ) ) {
			return $data;
		}

		// The query's total, kept from an earlier page: a page past the last one is then answered
		// without a query.
		$totalKey = $useCache ? Filter::cacheKey( 'total', [ $queryAttr, $filter, $terms, get_locale() ] ) : '';
		$knownTotal = $useCache && $pageNumber > 1 ? Filter::storedGet( $totalKey ) : false;

		// A transient gives numbers back as strings.
		if ( is_numeric( $knownTotal ) && $pageNumber > self::lastPage( $queryAttr, (int) $knownTotal ) ) {
			$data = [
				'posts'			=> [],
				'totalPosts'	=> (int) $knownTotal,
			];
		} else {
			$data = Posts::queryPosts(
				$queryAttr,
				$pageNumber,
				function ( $args ) use ( $filter, $selection ) {
					return Filter::apply( $args, $filter, $selection );
				}
			);

			if ( $useCache ) {
				Filter::storedSet( $totalKey, (int) $data['totalPosts'], 5 * MINUTE_IN_SECONDS );
			}
		}

		// A page past the query's last page has no posts (with "All" that is every page after the
		// first), and it is never stored.
		$isPastLastPage = $pageNumber > self::lastPage( $queryAttr, $data['totalPosts'] );
		if ( $isPastLastPage ) {
			$data['posts'] = [];
		}

		if ( $withFacets ) {
			$data['facets'] = Filter::facets( $queryAttr, $filter, $isShared );
		}

		if ( $useCache && ! $isPastLastPage ) {
			Filter::storedSet( $cacheKey, $data, 5 * MINUTE_IN_SECONDS );
		}

		return $data;
	}

	/**
	 * Whether a query is in random order, which is never cached.
	 *
	 * @param array $queryAttr Query attributes.
	 * @return bool
	 */
	public static function isRandom( $queryAttr ) {
		return 'rand' === ( $queryAttr['postsOrderBy'] ?? '' );
	}

	/**
	 * The last page a query has, the way Posts::queryPosts() pages it.
	 *
	 * @param array $queryAttr	The block's query attributes.
	 * @param int   $totalPosts	Posts the query matches.
	 * @return int At least 1.
	 */
	public static function lastPage( $queryAttr, $totalPosts ) {
		$postsPerPage = Posts::perPage( $queryAttr );

		if ( $postsPerPage < 1 ) {
			return 1; // "All" has one page.
		}

		return max( 1, (int) ceil( max( 0, (int) $totalPosts ) / $postsPerPage ) );
	}
}
new Rest();
