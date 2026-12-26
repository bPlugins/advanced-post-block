<?php
/**
 * Building and running the posts query.
 *
 * @package APB
 */

use APB\Posts;

/**
 * Posts::queryAttr() decides what a block may ask for, Posts::dateClause() turns the
 * Date Range into a date_query, and Posts::queryPosts() returns one page and the total.
 *
 * Premium options are not licensed here, so they behave as on a free site.
 */
class QueryTest extends WP_UnitTestCase {

	/**
	 * Post IDs by month, created once for the class.
	 *
	 * @var int[]
	 */
	private static $posts = [];

	/**
	 * Eight posts: two in each month from March to June 2025.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		foreach ( [ '2025-03', '2025-04', '2025-05', '2025-06' ] as $month ) {
			foreach ( [ '05', '25' ] as $day ) {
				self::$posts[] = $factory->post->create(
					[
						'post_date'   => "$month-$day 12:00:00",
						'post_status' => 'publish',
					]
				);
			}
		}
	}

	/**
	 * Total posts matching a set of attributes.
	 *
	 * @param array $attrs Query attributes.
	 * @return int
	 */
	private function total( $attrs ) {
		$attrs = array_merge(
			[
				'postType'     => 'post',
				'postsPerPage' => 3,
			],
			$attrs
		);

		return Posts::queryPosts( Posts::queryAttr( $attrs ), 1 )['totalPosts'];
	}

	/**
	 * Only the query keys pass; the date range is one of them.
	 */
	public function test_query_attr_allowlist() {
		$attr = Posts::queryAttr(
			[
				'postType'  => 'post',
				'dateQuery' => [ 'range' => 'last' ],
				'readMore'  => [ 'label' => 'x' ],
				'evil'      => 'x',
			]
		);

		$this->assertSame( 'post', $attr['postType'] );
		$this->assertSame( 'last', $attr['dateQuery']['range'] );
		$this->assertArrayNotHasKey( 'readMore', $attr );
		$this->assertArrayNotHasKey( 'evil', $attr );
		$this->assertSame( 'excerpt', $attr['excerptFrom'] );
	}

	/**
	 * Values the editor saves become date_query clauses that include both ends.
	 */
	public function test_date_clause_from_editor_values() {
		$this->assertSame( [], Posts::dateClause( [] ) );
		$this->assertSame( [], Posts::dateClause( null ) );
		$this->assertSame( [], Posts::dateClause( [ 'range' => '' ] ) );

		$this->assertSame(
			[
				'after'     => '30 days ago',
				'inclusive' => true,
				'column'    => 'post_date',
			],
			Posts::dateClause(
				[
					'range' => 'last',
					'after' => '30 days ago',
				]
			)
		);

		$clause = Posts::dateClause(
			[
				'range'  => 'custom',
				'after'  => '2025-04-01',
				'before' => '2025-05-31',
			]
		);
		$this->assertSame( '2025-04-01', $clause['after'] );
		$this->assertSame( '2025-05-31', $clause['before'] );
		$this->assertTrue( $clause['inclusive'] );
	}

	/**
	 * Anything the editor cannot produce means no range.
	 */
	public function test_date_clause_rejects_other_values() {
		$this->assertSame(
			[],
			Posts::dateClause(
				[
					'range' => 'last',
					'after' => "1 day ago' OR 1=1",
				]
			)
		);
		$this->assertSame(
			[],
			Posts::dateClause(
				[
					'range' => 'last',
					'after' => 'tomorrow',
				]
			)
		);
		$this->assertSame(
			[],
			Posts::dateClause(
				[
					'range' => 'nope',
					'after' => '2025-01-01',
				]
			)
		);
		$this->assertSame(
			[],
			Posts::dateClause(
				[
					'range'  => 'custom',
					'after'  => '2025-02-30',
					'before' => 'soon',
				]
			),
			'Impossible and non-dates are dropped'
		);

		// Premium: "this month" and the modified date. Unlicensed, they count as no range / the published date.
		$this->assertSame(
			[],
			Posts::dateClause(
				[
					'range' => 'this',
					'after' => 'first day of this month 00:00',
				]
			)
		);
		$this->assertSame(
			'post_date',
			Posts::dateClause(
				[
					'range'  => 'last',
					'after'  => '7 days ago',
					'column' => 'post_modified',
				]
			)['column']
		);
	}

	/**
	 * Dates picked the wrong way round are swapped.
	 */
	public function test_date_clause_swaps_reversed_dates() {
		$clause = Posts::dateClause(
			[
				'range'  => 'custom',
				'after'  => '2025-05-31',
				'before' => '2025-04-01',
			]
		);

		$this->assertSame( '2025-04-01', $clause['after'] );
		$this->assertSame( '2025-05-31', $clause['before'] );
	}

	/**
	 * The range reaches the database and counts both end days.
	 */
	public function test_query_posts_with_date_range() {
		$this->assertSame( 8, $this->total( [] ) );

		$range = [
			'range'  => 'custom',
			'after'  => '2025-04-05',
			'before' => '2025-05-25',
		];
		$this->assertSame( 4, $this->total( [ 'dateQuery' => $range ] ), '5 Apr and 25 May are both included' );

		$this->assertSame(
			2,
			$this->total(
				[
					'dateQuery' => [
						'range'  => 'custom',
						'before' => '2025-03-31',
					],
				]
			),
			'Open start'
		);
		$this->assertSame(
			2,
			$this->total(
				[
					'dateQuery' => [
						'range' => 'custom',
						'after' => '2025-06-01',
					],
				]
			),
			'Open end'
		);
	}

	/**
	 * One page of posts, with the total that drives the pager.
	 */
	public function test_query_posts_pages_and_offset() {
		$attr = Posts::queryAttr(
			[
				'postType'     => 'post',
				'postsPerPage' => 3,
			]
		);

		$first = Posts::queryPosts( $attr, 1 );
		$last  = Posts::queryPosts( $attr, 3 );

		$this->assertCount( 3, $first['posts'] );
		$this->assertCount( 2, $last['posts'] );
		$this->assertSame( 8, $first['totalPosts'] );
		$this->assertEmpty( array_intersect( array_column( $first['posts'], 'id' ), array_column( $last['posts'], 'id' ) ) );

		$this->assertSame( 6, $this->total( [ 'postsOffset' => 2 ] ), 'Skipped posts are not counted' );
	}

	/**
	 * Booleans survive in every form a request can carry them.
	 */
	public function test_posts_per_page_all_accepts_string_booleans() {
		foreach ( [ true, 'true', '1', 1 ] as $value ) {
			$result = Posts::queryPosts(
				Posts::queryAttr(
					[
						'postType'          => 'post',
						'postsPerPage'      => 3,
						'isPostsPerPageAll' => $value,
					]
				),
				1
			);
			$this->assertCount( 8, $result['posts'], var_export( $value, true ) . ' means all posts' );
		}
	}

	/**
	 * Excluded posts and sticky posts stay out.
	 */
	public function test_exclude_posts_and_sticky() {
		$this->assertSame( 6, $this->total( [ 'postsExclude' => [ self::$posts[0], self::$posts[1] ] ] ) );

		stick_post( self::$posts[2] );
		$this->assertSame( 7, $this->total( [ 'isExcludeSticky' => true ] ) );
		unstick_post( self::$posts[2] );
	}

	/**
	 * Only the orders the free block offers reach WP_Query; a Premium order saved on a block sorts by date.
	 */
	public function test_order_by_allowlist() {
		foreach ( [ 'none', 'author', 'title', 'date', 'modified', 'rand' ] as $orderBy ) {
			$this->assertSame( $orderBy, Posts::arrangeQuery( [ 'postsOrderBy' => $orderBy ] )['orderby'] );
		}

		foreach ( [ 'ID', 'name', 'comment_count', 'post__in', 'meta_value_num', 'date; DROP' ] as $orderBy ) {
			$this->assertSame( 'date', Posts::arrangeQuery( [ 'postsOrderBy' => $orderBy ] )['orderby'], $orderBy );
		}

		$this->assertSame( 'asc', Posts::arrangeQuery( [ 'postsOrder' => 'ASC' ] )['order'] );
		$this->assertSame( 'desc', Posts::arrangeQuery( [ 'postsOrder' => 'sideways' ] )['order'] );
	}

	/**
	 * Values from a block reach WP_Query only after cleaning: the relation is AND or OR, term IDs
	 * are positive integers, and the counts are non-negative integers.
	 */
	public function test_query_values_are_cleaned() {
		$args = Posts::arrangeQuery(
			[
				'taxonomyRelation'   => 'OR) --',
				'selectedCategories' => [ '3', 'x', -4, '5abc', 0, 7 ],
				'selectedTags'       => 'not a list',
				'postsPerPage'       => '6abc',
				'postsOffset'        => '2',
			]
		);

		$this->assertSame( 'AND', $args['tax_query']['relation'] );
		$this->assertSame( [ 3, 7 ], $args['tax_query'][0]['terms'] );
		$this->assertCount( 2, $args['tax_query'], 'No tag clause from a non-list' );
		$this->assertSame( 6, $args['posts_per_page'] );
		$this->assertSame( 2, $args['offset'] );

		$this->assertSame( 'OR', Posts::arrangeQuery( [ 'taxonomyRelation' => 'OR', 'selectedCategories' => [ 1 ] ] )['tax_query']['relation'] );
	}

	/**
	 * The loading placeholder shows the posts of the first page, never one per post on the site.
	 */
	public function test_placeholder_is_bounded() {
		$html = Posts::loadingPlaceholder(
			[
				'layout'            => 'grid',
				'postType'          => 'post',
				'postsPerPage'      => 3,
				'isPostsPerPageAll' => false,
			],
			'apb'
		);
		$this->assertSame( 3, preg_match_all( '/<article\b[^>]*\bclass=["\']apbPost["\']/', $html ) );

		$html = Posts::loadingPlaceholder(
			[
				'layout'        => 'ticker',
				'tickerVisible' => 100000,
			],
			'apb'
		);
		$this->assertSame( 12, preg_match_all( '/<article\b[^>]*\bclass=["\']apbPost["\']/', $html ), 'Posts Visible stops at the control\'s 12' );

		$html = Posts::loadingPlaceholder(
			[
				'layout'        => 'ticker',
				'tickerVisible' => 2,
			],
			'apb'
		);
		$this->assertSame( 2, preg_match_all( '/<article\b[^>]*\bclass=["\']apbPost["\']/', $html ), 'The ticker shows the chosen number of posts' );

		$html = Posts::loadingPlaceholder( [ 'layout' => 'ticker' ], 'apb' );
		$this->assertSame( 3, preg_match_all( '/<article\b[^>]*\bclass=["\']apbPost["\']/', $html ), 'Three posts by default' );
	}

	/**
	 * The news ticker placeholder shows the block's own label, escaped, and stays on Theme 1, which is
	 * the only free theme.
	 */
	public function test_news_ticker_placeholder_label() {
		$html = Posts::loadingPlaceholder(
			[
				'layout'     => 'newsTicker',
				'newsTicker' => [
					'label' => 'Breaking <b>Now</b>',
					'theme' => 'theme2',
				],
			],
			'apb'
		);
		$this->assertStringContainsString( 'Breaking &lt;b&gt;Now&lt;/b&gt;', $html );
		$this->assertStringContainsString( 'apbNewsTicker apbTheme1 theme1', $html );
		$this->assertStringContainsString( 'apbNewsTickerSkeleton newsTickerSkeleton', $html );
		$this->assertStringContainsString( "class='apbNewsTickerLabel newsTickerLabel'", $html );
		$this->assertStringContainsString( "class='apbNewsTickerPostsWrapper newsTickerPostsWrapper'", $html );

		$html = Posts::loadingPlaceholder(
			[
				'layout'     => 'newsTicker',
				'newsTicker' => [ 'label' => '' ],
			],
			'apb'
		);
		$this->assertStringContainsString( 'Trending Now', $html );
	}

	/**
	 * The accordion placeholder carries the prefixed theme class next to the old one, and a Premium
	 * theme saved on the block shows Classic.
	 */
	public function test_accordion_placeholder_theme_classes() {
		$html = Posts::loadingPlaceholder(
			[
				'layout'    => 'accordion',
				'accordion' => [ 'theme' => 'card-stack' ],
			],
			'apb'
		);
		$this->assertStringContainsString( 'apbAccordionPosts apbThemeCardStack theme-card-stack', $html );

		$html = Posts::loadingPlaceholder(
			[
				'layout'    => 'accordion',
				'accordion' => [ 'theme' => 'premium-theme' ],
			],
			'apb'
		);
		$this->assertStringContainsString( 'apbAccordionPosts apbThemeClassic theme-classic', $html );
	}

	/**
	 * A block saved with only some of the devices in Columns keeps the defaults for the rest.
	 */
	public function test_placeholder_with_partial_columns() {
		$html = Posts::loadingPlaceholder(
			[
				'layout'  => 'grid',
				'columns' => [ 'desktop' => 4 ],
			],
			'apb'
		);
		$this->assertStringContainsString( '--apb-columns:4;--apb-columns-tablet:2;--apb-columns-mobile:1', $html );

		$html = Posts::loadingPlaceholder(
			[
				'layout'  => 'grid',
				'columns' => 'three',
			],
			'apb'
		);
		$this->assertStringContainsString( '--apb-columns:3;--apb-columns-tablet:2;--apb-columns-mobile:1', $html );
	}

	/**
	 * Posts Per Page stops at the top of its control (36), in the query and in the page math.
	 * "All posts" is a separate switch and still returns every post.
	 */
	public function test_posts_per_page_is_capped() {
		$this->assertSame( 36, Posts::MAX_POSTS_PER_PAGE );

		$args = Posts::arrangeQuery( Posts::queryAttr( [ 'postsPerPage' => 100000 ] ) );
		$this->assertSame( 36, $args['posts_per_page'] );

		$this->assertSame( 12, Posts::arrangeQuery( Posts::queryAttr( [ 'postsPerPage' => 12 ] ) )['posts_per_page'], 'Values under the cap stay' );
		$this->assertSame( Posts::allPostsLimit(), Posts::arrangeQuery( Posts::queryAttr( [ 'postsPerPage' => 100000, 'isPostsPerPageAll' => true ] ) )['posts_per_page'] );

		$this->assertSame( 3, APB\Rest::lastPage( [ 'postsPerPage' => 100000 ], 100 ), '100 posts at 36 a page' );
		$this->assertSame( 1, APB\Rest::lastPage( [ 'postsPerPage' => 100000, 'isPostsPerPageAll' => true ], 100 ) );

		$this->assertCount( 8, Posts::queryPosts( Posts::queryAttr( [ 'postsPerPage' => 100000 ] ), 1 )['posts'] );
		$this->assertCount( 8, Posts::getPosts( [ 'postsPerPage' => 100000 ], 1 ) );
	}

	/**
	 * A date saved as something other than a string means no date, without a PHP warning.
	 */
	public function test_date_clause_ignores_non_string_dates() {
		$this->assertSame(
			[],
			Posts::dateClause(
				[
					'range'  => 'custom',
					'after'  => [ '2025-04-01' ],
					'before' => [ 'x' => 1 ],
				]
			)
		);
		$this->assertSame( [], Posts::dateClause( [ 'range' => 'last', 'after' => [ '30 days ago' ] ] ) );

		$clause = Posts::dateClause( [ 'range' => 'custom', 'after' => [ 1 ], 'before' => '2025-05-31' ] );
		$this->assertSame( '2025-05-31', $clause['before'] );
		$this->assertArrayNotHasKey( 'after', $clause );
	}

	/**
	 * A negative Posts Per Page means "All", as isPostsPerPageAll does: blocks saved before 2.2.0
	 * (or by hand) store only -1. The offset is ignored for "All"; 0 counts as 1.
	 */
	public function test_negative_posts_per_page_means_all() {
		foreach ( [ -1, '-1', -5 ] as $value ) {
			$attr = Posts::queryAttr(
				[
					'postType'     => 'post',
					'postsPerPage' => $value,
					'postsOffset'  => 2,
				]
			);

			$this->assertSame( -1, Posts::perPage( $attr ), var_export( $value, true ) );

			$args = Posts::arrangeQuery( $attr );
			$this->assertSame( Posts::allPostsLimit(), $args['posts_per_page'] ); // "All", up to its ceiling.
			$this->assertSame( 0, $args['offset'] );

			$result = Posts::queryPosts( $attr, 1 );
			$this->assertCount( 8, $result['posts'] );
			$this->assertSame( 8, $result['totalPosts'] );

			$this->assertCount( 8, Posts::getPosts( $attr, 1 ) );
			$this->assertSame( 1, APB\Rest::lastPage( $attr, 100 ) );
		}

		$this->assertSame( 1, Posts::perPage( [ 'postsPerPage' => 0 ] ) );
		$this->assertSame( 1, Posts::arrangeQuery( [ 'postsPerPage' => 0 ] )['posts_per_page'] );
		$this->assertSame( 12, Posts::perPage( [] ) );
		$this->assertSame( 12, Posts::perPage( [ 'postsPerPage' => [ 3 ] ] ) );
		$this->assertSame( 36, Posts::perPage( [ 'postsPerPage' => 37 ] ) );
		$this->assertSame( 5, Posts::perPage( [ 'postsPerPage' => 5, 'isPostsPerPageAll' => 'false' ] ) );
		$this->assertSame( 5, Posts::perPage( [ 'postsPerPage' => 5, 'isPostsPerPageAll' => [ 'x' ] ] ) );
	}

	/**
	 * Values saved as lists (or other non-strings) never reach a string cast: no "Array to string
	 * conversion" warning, and the defaults apply.
	 */
	public function test_array_values_do_not_warn() {
		$attr = [
			'postType'          => [ 'post' ],
			'postsOrder'        => [ 'asc' ],
			'postsOrderBy'      => [ 'title' ],
			'postsOffset'       => [ 2 ],
			'postsPerPage'      => [ 3 ],
			'isPostsPerPageAll' => [ true ],
			'isExcludeSticky'   => [ true ],
			'taxonomyRelation'  => [ 'OR' ],
			'excerptLength'     => [ 5 ],
			'excerptFrom'       => [ 'content' ],
		];

		$args = Posts::arrangeQuery( $attr );
		$this->assertSame( 'desc', $args['order'] );
		$this->assertSame( 'date', $args['orderby'] );
		$this->assertSame( 'post', $args['post_type'] );
		$this->assertSame( 12, $args['posts_per_page'] );
		$this->assertSame( 0, $args['offset'] );

		$this->assertCount( 8, Posts::getPosts( $attr, 1 ) );
		$this->assertCount( 8, Posts::queryPosts( $attr, 1 )['posts'] );
		$this->assertCount( 8, Posts::getPosts( $attr, [ 'not a number' ] ) );
	}

	/**
	 * Column counts on the loading placeholder stay inside the Columns control (1 to 6).
	 */
	public function test_placeholder_columns_are_clamped() {
		$html = Posts::loadingPlaceholder(
			[
				'layout'  => 'masonry',
				'columns' => [
					'desktop' => 500,
					'tablet'  => '9',
					'mobile'  => [ 2 ],
				],
			],
			'apb'
		);

		$this->assertStringContainsString( '--apb-columns:6;--apb-columns-tablet:6;--apb-columns-mobile:1', $html );
		$this->assertSame( 4, Posts::columnCount( 4, 3 ) );
		$this->assertSame( 3, Posts::columnCount( 0, 3 ) );
		$this->assertSame( 2, Posts::columnCount( 'x', 2 ) );
	}
}
