<?php
namespace APB;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Filter class
 * The frontend filter: cleans the block's filter settings, signs the query a block prints,
 * lists the terms the filter offers and narrows the query by the term a visitor picked.
 *
 * A visitor never sends query arguments. The block's own query travels as a signed string,
 * and a visitor's pick is only accepted when the block's filter settings allow it, so the
 * pick can narrow the author's query but never widen it.
 *
 * @package APB
 */
class Filter {
	const CACHE_GROUP = 'apb_filter';

	/**
	 * The transient that holds when posts or terms last changed, on sites without a persistent
	 * object cache. Its name starts like the kept values, so uninstalling removes it with them.
	 */
	const STAMP = 'apb_f_stamp';

	/**
	 * Whether a cache key was built with the stamp since it last moved.
	 *
	 * @var bool
	 */
	private static $isStampUsed = true;

	/**
	 * Taxonomies the filter can be built on.
	 *
	 * @return array
	 */
	public static function taxonomies() {
		return [ 'category', 'post_tag' ];
	}

	/**
	 * Layouts the filter can sit above. The two tickers scroll a fixed run of posts.
	 *
	 * @param string $layout Block layout.
	 * @return bool
	 */
	public static function supportsLayout( $layout ) {
		return ! in_array( $layout, [ 'ticker', 'newsTicker' ], true );
	}

	/**
	 * Cleans the `frontendFilter` attribute: a single-choice pill filter for each of the block's
	 * taxonomies the filter works with (categories and tags).
	 *
	 * @param mixed  $filter     Raw attribute value.
	 * @param string $postType   The block's post type.
	 * @return array Clean settings, without the `styles` key.
	 */
	public static function normalize( $filter, $postType = 'post' ) {
		$filter = is_array( $filter ) ? $filter : [];

		$text = function ( $value, $default = '' ) {
			return is_string( $value ) ? sanitize_text_field( $value ) : $default;
		};
		$bool = function ( $value, $default = false ) {
			return null === $value ? $default : ( true === $value || 'true' === $value || 1 === $value || '1' === $value );
		};
		$section = function ( $key ) use ( $filter ) {
			return isset( $filter[ $key ] ) && is_array( $filter[ $key ] ) ? $filter[ $key ] : [];
		};

		$alignment = $text( $filter['alignment'] ?? '', 'left' );
		$alignment = in_array( $alignment, [ 'left', 'center', 'right' ], true ) ? $alignment : 'left';

		$taxonomies = [];
		$rawTaxonomies = isset( $filter['taxonomies'] ) && is_array( $filter['taxonomies'] ) ? $filter['taxonomies'] : [];

		foreach ( $rawTaxonomies as $facet ) {
			if ( ! is_array( $facet ) ) {
				continue;
			}

			$taxonomy = sanitize_key( $facet['taxonomy'] ?? '' );

			// A taxonomy has one filter: listed twice, its first settings count.
			if ( isset( $taxonomies[ $taxonomy ] ) || ! in_array( $taxonomy, self::taxonomies(), true ) || ! self::isTaxonomyAllowed( $taxonomy, $postType ) ) {
				continue;
			}

			$taxonomies[ $taxonomy ] = [
				'taxonomy'	=> $taxonomy,
				'label'		=> $text( $facet['label'] ?? '' ),
				'allLabel'	=> $text( $facet['allLabel'] ?? null, __( 'All', 'advanced-post-block' ) ),
				'terms'		=> array_values( array_filter( array_map( 'absint', (array) ( $facet['terms'] ?? [] ) ) ) ),
				'hideEmpty'	=> $bool( $facet['hideEmpty'] ?? null, true ),
			];
		}

		$resultCount = $section( 'resultCount' );
		$reset = $section( 'reset' );
		$noResults = $section( 'noResults' );

		return [
			'enabled'		=> $bool( $filter['enabled'] ?? null, false ),
			'alignment'		=> $alignment,
			'taxonomies'	=> array_values( $taxonomies ),
			'resultCount'	=> [ 'enabled' => $bool( $resultCount['enabled'] ?? null, true ) ],
			'reset'			=> [
				'enabled'	=> $bool( $reset['enabled'] ?? null, true ),
				'label'		=> $text( $reset['label'] ?? null, __( 'Clear all', 'advanced-post-block' ) ),
			],
			'noResults'		=> [
				'text'	=> $text( $noResults['text'] ?? null, __( 'No posts found', 'advanced-post-block' ) ),
			],
		];
	}

	/**
	 * Whether a taxonomy can be offered as a filter for a post type.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @param string $postType Post type slug.
	 * @return bool
	 */
	public static function isTaxonomyAllowed( $taxonomy, $postType ) {
		return taxonomy_exists( $taxonomy )
			&& is_taxonomy_viewable( $taxonomy )
			&& is_object_in_taxonomy( $postType, $taxonomy );
	}

	/**
	 * Packs a block's query for the browser as JSON that sanitize_text_field() leaves as it is:
	 * ASCII only, no <, >, %, quotes in values or spaces (all written as \uXXXX escapes), so the
	 * string still matches its signature once the request is sanitized.
	 *
	 * @param array $data [ 'query' => array, 'filter' => array ].
	 * @return string
	 */
	public static function pack( $data ) {
		$json = (string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );

		// Spaces and % only occur inside JSON strings, where their escapes mean the same.
		return str_replace( [ ' ', '%' ], [ '\\u0020', '\\u0025' ], $json );
	}

	/**
	 * Reads a query made by pack() and cleans its query attributes.
	 *
	 * @param string $packed The signed string, already checked with verify().
	 * @return array|null [ 'query' => clean array, 'filter' => raw array for normalize() ], or null.
	 */
	public static function unpack( $packed ) {
		$payload = is_string( $packed ) ? json_decode( $packed, true ) : null;

		if ( ! is_array( $payload ) ) {
			return null;
		}

		$query = isset( $payload['query'] ) && is_array( $payload['query'] ) ? Functions::sanitize_array( $payload['query'] ) : [];

		return [
			'query' => $query,
			'filter' => isset( $payload['filter'] ) && is_array( $payload['filter'] ) ? $payload['filter'] : [],
		];
	}

	/**
	 * Signs a string with the site's own secret. Unlike a nonce the result never expires,
	 * so a cached page keeps working.
	 *
	 * @param string $data The string to sign.
	 * @return string
	 */
	public static function sign( $data ) {
		// Labelled with its purpose, so a signature made here is never valid for another use of the key.
		return hash_hmac( 'sha256', 'apb-query|' . $data, wp_salt( 'nonce' ) );
	}

	/**
	 * Checks a signature made by sign().
	 *
	 * @param string $data		The signed string.
	 * @param string $signature	The signature sent with it.
	 * @return bool
	 */
	public static function verify( $data, $signature ) {
		if ( ! is_string( $data ) || ! is_string( $signature ) || '' === $signature ) {
			return false;
		}

		if ( hash_equals( self::sign( $data ), $signature ) ) {
			return true;
		}

		// Pages cached before the label was added (2.7.0) carry the unlabelled signature of the
		// query's JSON. The other signers (Tracker) sign strings that start with a word and "|",
		// never with "{", so accepting it for JSON only overlaps with nothing.
		return 0 === strpos( $data, '{' ) && hash_equals( hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) ), $signature );
	}

	/**
	 * Cleans what a visitor picked, keeping only what the filter settings allow.
	 *
	 * @param array $raw	Request values: tax (taxonomy => slug).
	 * @param array $filter	Clean filter settings from normalize().
	 * @return array [ 'tax' => [ taxonomy => [ slug ] ] ]
	 */
	public static function selection( $raw, $filter ) {
		$raw = is_array( $raw ) ? $raw : [];
		$selection = [ 'tax' => [] ];

		if ( empty( $filter['enabled'] ) ) {
			return $selection;
		}

		$rawTax = isset( $raw['tax'] ) && is_array( $raw['tax'] ) ? $raw['tax'] : [];

		foreach ( $filter['taxonomies'] as $facet ) {
			$value = $rawTax[ $facet['taxonomy'] ] ?? '';
			$value = is_array( $value ) ? implode( ',', array_filter( $value, 'is_scalar' ) ) : $value;

			if ( ! is_string( $value ) || '' === $value ) {
				continue;
			}

			// Pills are a single choice, so each filter takes one term: the first slug.
			$slugs = array_slice( array_values( array_filter( array_map( 'sanitize_title', explode( ',', $value ) ) ) ), 0, 1 );

			if ( $slugs ) {
				$selection['tax'][ $facet['taxonomy'] ] = $slugs;
			}
		}

		return $selection;
	}

	/**
	 * The IDs of the existing terms a pick names, kept to the terms the filter allows.
	 *
	 * @param array $facet	One taxonomy filter from normalize().
	 * @param array $slugs	Picked term slugs.
	 * @return int[] Sorted term IDs; empty when the pick matches no allowed term.
	 */
	public static function termIds( $facet, $slugs ) {
		$termIds = get_terms(
			[
				'taxonomy'		=> $facet['taxonomy'],
				'slug'			=> $slugs,
				'fields'		=> 'ids',
				'hide_empty'	=> false,
			]
		);
		$termIds = is_wp_error( $termIds ) ? [] : array_map( 'absint', $termIds );

		if ( ! empty( $facet['terms'] ) ) {
			$termIds = array_intersect( $termIds, $facet['terms'] );
		}

		$termIds = array_values( array_unique( array_filter( $termIds ) ) );
		sort( $termIds );

		return $termIds;
	}

	/**
	 * Turns a visitor's pick into the term IDs it stands for, so cache keys hold only values
	 * the site itself knows and not whatever text the request sent.
	 *
	 * @param array $selection	Clean picks from selection().
	 * @param array $filter		Clean filter settings.
	 * @return array|null [ taxonomy => [ term ID ] ], or null when a pick matches no allowed term.
	 */
	public static function resolve( $selection, $filter ) {
		$resolved = [];

		foreach ( $filter['taxonomies'] as $facet ) {
			$taxonomy = $facet['taxonomy'];

			if ( empty( $selection['tax'][ $taxonomy ] ) ) {
				continue;
			}

			$termIds = self::termIds( $facet, $selection['tax'][ $taxonomy ] );

			if ( empty( $termIds ) ) {
				return null;
			}

			$resolved[ $taxonomy ] = $termIds;
		}

		return $resolved;
	}

	/**
	 * Narrows WP_Query arguments by a visitor's pick.
	 *
	 * @param array  $args       Arguments from Posts::arrangeQuery().
	 * @param array  $filter     Clean filter settings.
	 * @param array  $selection  Clean picks from selection().
	 * @param string $skipTax    A taxonomy to leave out, used when counting that taxonomy's terms.
	 * @return array
	 */
	public static function apply( $args, $filter, $selection, $skipTax = '' ) {
		$clauses = [];

		foreach ( $filter['taxonomies'] as $facet ) {
			$taxonomy = $facet['taxonomy'];

			if ( $taxonomy === $skipTax || empty( $selection['tax'][ $taxonomy ] ) ) {
				continue;
			}

			$termIds = self::termIds( $facet, $selection['tax'][ $taxonomy ] );

			// A pick that matches no allowed term must return nothing, not everything.
			if ( empty( $termIds ) ) {
				$args['post__in'] = [ 0 ];
				continue;
			}

			$clauses[] = [
				'taxonomy'	=> $taxonomy,
				'field'		=> 'term_id',
				'terms'		=> $termIds,
				'operator'	=> 'IN',
			];
		}

		if ( $clauses ) {
			// The author's own tax query keeps its AND/OR relation as one nested group.
			$base = ! empty( $args['tax_query'] ) ? [ $args['tax_query'] ] : [];
			$args['tax_query'] = array_merge( [ 'relation' => 'AND' ], $base, $clauses ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		return $args;
	}

	/**
	 * Lists the terms the filter offers.
	 *
	 * @param array $queryAttr	The block's query attributes.
	 * @param array $filter		Clean filter settings.
	 * @param bool  $useCache	Whether to read and write the object cache. Only pass true when the
	 *							query and the filter come from the site (saved attributes or a signed
	 *							query), never for attributes the editor sends unsaved.
	 * @return array [ 'taxonomies' => [ taxonomy => [ 'name' => '', 'terms' => [] ] ] ]
	 */
	public static function facets( $queryAttr, $filter, $useCache = true ) {
		$cacheKey = self::cacheKey( 'facets', [ $queryAttr, $filter, get_locale() ] );
		$cached = $useCache ? self::storedGet( $cacheKey ) : false;

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$facets = [ 'taxonomies' => [] ];

		foreach ( $filter['taxonomies'] as $facet ) {
			$taxonomy = $facet['taxonomy'];
			$taxObject = get_taxonomy( $taxonomy );

			$termArgs = [
				'taxonomy'		=> $taxonomy,
				'hide_empty'	=> $facet['hideEmpty'],
				'orderby'		=> 'name',
				'order'			=> 'ASC',
				'number'		=> 200,
			];
			if ( ! empty( $facet['terms'] ) ) {
				$termArgs['include'] = $facet['terms'];
			}

			$terms = get_terms( $termArgs );
			$terms = is_wp_error( $terms ) ? [] : $terms;

			// Counted under the block's own query, so terms the query can never show are left out.
			$counts = $facet['hideEmpty'] ? self::termCounts( $queryAttr, $filter, $facet, $terms ) : null;

			$list = [];
			foreach ( $terms as $term ) {
				if ( is_array( $counts ) && 0 === ( $counts[ $term->term_id ] ?? 0 ) ) {
					continue;
				}

				$list[] = [
					'id'	=> (int) $term->term_id,
					'slug'	=> $term->slug,
					'name'	=> html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				];
			}

			$facets['taxonomies'][ $taxonomy ] = [
				'name'	=> $taxObject ? $taxObject->labels->singular_name : $taxonomy,
				'terms'	=> $list,
			];
		}

		if ( $useCache ) {
			self::storedSet( $cacheKey, $facets, 5 * MINUTE_IN_SECONDS );
		}

		return $facets;
	}

	/**
	 * Reads a value kept by storedSet().
	 *
	 * @param string $key A key from cacheKey().
	 * @return mixed The value, or false.
	 */
	public static function storedGet( $key ) {
		return wp_using_ext_object_cache() ? wp_cache_get( $key, self::CACHE_GROUP ) : get_transient( 'apb_f_' . md5( $key ) );
	}

	/**
	 * Keeps a costly result between requests: in the object cache when the site has a persistent
	 * one, otherwise in a transient (the default object cache forgets everything after the request).
	 * The key changes whenever posts or terms change, so an outdated value is never read.
	 *
	 * @param string $key		A key from cacheKey().
	 * @param mixed  $value		The value to keep.
	 * @param int    $expire	Seconds to keep it.
	 * @return void
	 */
	public static function storedSet( $key, $value, $expire ) {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_set( $key, $value, self::CACHE_GROUP, $expire );
		} else {
			set_transient( 'apb_f_' . md5( $key ), $value, $expire );
		}
	}

	/**
	 * Counts the block's posts per term, so terms with no posts in its query can be hidden.
	 *
	 * @param array $queryAttr	The block's query attributes.
	 * @param array $filter		Clean filter settings.
	 * @param array $facet		The taxonomy filter being counted.
	 * @param array $terms		WP_Term objects to count.
	 * @return array|null term id => count, or null when there are too many posts to count.
	 */
	public static function termCounts( $queryAttr, $filter, $facet, $terms ) {
		global $wpdb;

		if ( empty( $terms ) ) {
			return [];
		}

		$taxonomy = $facet['taxonomy'];

		/**
		 * Filters how many matching posts term counts are worked out for. Above it counts are skipped.
		 *
		 * @param int $limit Default 5000.
		 */
		$limit = (int) apply_filters( 'apb_filter_count_limit', 5000 );

		$args = self::apply( Posts::arrangeQuery( $queryAttr ), $filter, [ 'tax' => [] ], $taxonomy );
		$args = array_merge(
			$args,
			[
				'fields'					=> 'ids',
				'posts_per_page'			=> $limit + 1,
				'offset'					=> 0,
				'orderby'					=> 'none',
				'no_found_rows'				=> true,
				'ignore_sticky_posts'		=> true,
				'update_post_meta_cache'	=> false,
				'update_post_term_cache'	=> false,
			]
		);
		unset( $args['order'] );

		$postIds = array_map( 'absint', get_posts( $args ) );

		if ( count( $postIds ) > $limit ) {
			return null;
		}

		$counts = array_fill_keys( wp_list_pluck( $terms, 'term_id' ), 0 );

		if ( empty( $postIds ) ) {
			return $counts;
		}

		// One %d per post ID, so every ID is passed to prepare() as a value.
		$idPlaceholders = implode( ',', array_fill( 0, count( $postIds ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $idPlaceholders is a list of %d only; callers cache the result.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} AS tr INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s AND tr.object_id IN ( {$idPlaceholders} )", array_merge( [ $taxonomy ], $postIds ) ) );

		$postsByTerm = [];
		foreach ( (array) $rows as $row ) {
			$postsByTerm[ (int) $row->term_id ][ (int) $row->object_id ] = true;
		}

		$isHierarchical = is_taxonomy_hierarchical( $taxonomy );

		foreach ( $counts as $termId => $unused ) {
			$posts = $postsByTerm[ $termId ] ?? [];

			// A parent term also matches posts filed under its children, the way the query does.
			if ( $isHierarchical ) {
				$children = get_term_children( $termId, $taxonomy );

				foreach ( is_wp_error( $children ) ? [] : $children as $childId ) {
					$posts += $postsByTerm[ (int) $childId ] ?? [];
				}
			}

			$counts[ $termId ] = count( $posts );
		}

		return $counts;
	}

	/**
	 * Builds a cache key that changes whenever posts or terms change.
	 *
	 * @param string $name   What is being cached.
	 * @param mixed  $parts  Everything the cached value depends on.
	 * @return string
	 */
	public static function cacheKey( $name, $parts ) {
		return $name . ':' . md5( wp_json_encode( $parts ) ) . ':' . self::lastChanged();
	}

	/**
	 * When posts or terms last changed. With a persistent object cache that is core's own
	 * "last changed" pair. Without one, core starts a new pair on every request, which would give
	 * every request new keys and nothing kept would ever be read again; the time is then kept in
	 * a transient that moves whenever core's pair moves (see trackChanges()).
	 *
	 * @return string
	 */
	public static function lastChanged() {
		if ( wp_using_ext_object_cache() ) {
			return wp_cache_get_last_changed( 'posts' ) . ':' . wp_cache_get_last_changed( 'terms' );
		}

		$stamp = get_transient( self::STAMP );
		if ( ! is_string( $stamp ) || '' === $stamp ) {
			$stamp = self::moveStamp();
		}

		self::$isStampUsed = true;

		return $stamp;
	}

	/**
	 * Moves the stamp whenever core marks posts or terms as changed. Only needed without a
	 * persistent object cache; called once, when the plugin loads.
	 *
	 * @return void
	 */
	public static function trackChanges() {
		if ( wp_using_ext_object_cache() ) {
			return;
		}

		// Core sets its pair the first time a request reads it. Read it now, before listening,
		// so every later set is a real change.
		wp_cache_get_last_changed( 'posts' );
		wp_cache_get_last_changed( 'terms' );

		add_action( 'wp_cache_set_last_changed', [ __CLASS__, 'onLastChanged' ] );
	}

	/**
	 * Moves the stamp when posts or terms change.
	 *
	 * @param string $group The cache group core marked as changed.
	 * @return void
	 */
	public static function onLastChanged( $group ) {
		// Saving one post marks the groups many times; one write is enough unless a key was built
		// with the stamp in between.
		if ( ( 'posts' === $group || 'terms' === $group ) && self::$isStampUsed ) {
			self::moveStamp();
		}
	}

	/**
	 * Stores a new stamp.
	 *
	 * @return string
	 */
	private static function moveStamp() {
		$stamp = microtime();

		// No expiry: the stamp has to outlive the values keyed by it.
		set_transient( self::STAMP, $stamp );
		self::$isStampUsed = false;

		return $stamp;
	}
}
Filter::trackChanges();
