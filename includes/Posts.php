<?php
namespace APB;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

require_once APB_DIR_PATH . 'includes/Functions.php';

/**
 * Posts class
 * Handles post querying, formatting, and rendering of placeholders.
 *
 * @package APB
 */
class Posts {
	/**
	 * The most posts a page can have: the top of the Posts Per Page control. A larger number saved
	 * on a block (or sent from the editor) is read as this. "All posts" (isPostsPerPageAll) is separate.
	 */
	const MAX_POSTS_PER_PAGE = 36;

	/**
	 * The most posts "All" lists in one request. It keeps one block from loading a whole large site
	 * on every page view (with random order, that is a full sort on each request).
	 *
	 * @return int
	 */
	public static function allPostsLimit() {
		/**
		 * Filters the most posts a block set to "All" lists.
		 *
		 * @param int $limit Default 500.
		 */
		return max( 1, (int) apply_filters( 'apb_all_posts_limit', 500 ) );
	}

	/**
	 * Posts per page for a block: -1 for "All", otherwise 1 to MAX_POSTS_PER_PAGE.
	 *
	 * "All" is isPostsPerPageAll, or a negative postsPerPage: blocks saved before isPostsPerPageAll
	 * existed (and the control's own -1) store only that. Other values are read as integers and kept
	 * inside 1 to MAX_POSTS_PER_PAGE (0 counts as 1); a list or object counts as the default, 12.
	 *
	 * @param array $queryAttr Block or query attributes.
	 * @return int
	 */
	public static function perPage( $queryAttr ) {
		$queryAttr = is_array( $queryAttr ) ? $queryAttr : [];
		$isAll = $queryAttr['isPostsPerPageAll'] ?? false;

		if ( is_scalar( $isAll ) && rest_sanitize_boolean( $isAll ) ) {
			return -1;
		}

		$postsPerPage = $queryAttr['postsPerPage'] ?? 12;
		$postsPerPage = is_scalar( $postsPerPage ) ? (int) $postsPerPage : 12;

		return $postsPerPage < 0 ? -1 : min( self::MAX_POSTS_PER_PAGE, max( 1, $postsPerPage ) );
	}

	/**
	 * Builds WP_Query arguments based on block attributes.
	 *
	 * @param array $queryAttr Block attributes.
	 * @return array WP_Query arguments.
	 */
	public static function arrangeQuery( $queryAttr ) {
		$taxonomyRelation = 'OR' === ( $queryAttr['taxonomyRelation'] ?? '' ) ? 'OR' : 'AND';
		$selectedCategories = self::termIds( $queryAttr['selectedCategories'] ?? [] );
		$selectedTags = self::termIds( $queryAttr['selectedTags'] ?? [] );
		$postType = is_string( $queryAttr['postType'] ?? null ) ? $queryAttr['postType'] : 'post';
		$postsPerPage = self::perPage( $queryAttr );
		$isPostsPerPageAll = -1 === $postsPerPage;
		// The orders the block offers. Anything else saved on a block (Premium orders included) sorts by date.
		$postsOrderBy = in_array( $queryAttr['postsOrderBy'] ?? '', [ 'none', 'author', 'title', 'date', 'modified', 'rand' ], true ) ? $queryAttr['postsOrderBy'] : 'date';
		// A value that is not a string (an array) sorts the default way: casting it would warn.
		$postsOrder = is_string( $queryAttr['postsOrder'] ?? null ) && 'asc' === strtolower( $queryAttr['postsOrder'] ) ? 'asc' : 'desc';
		$postsOffset = is_numeric( $queryAttr['postsOffset'] ?? 0 ) ? absint( $queryAttr['postsOffset'] ?? 0 ) : 0;
		$isExcludeSticky = is_scalar( $queryAttr['isExcludeSticky'] ?? false ) && rest_sanitize_boolean( $queryAttr['isExcludeSticky'] ?? false );

		if ( ! post_type_exists( $postType ) || ! is_post_type_viewable( $postType ) ) {
			$postType = 'post';
		}

		$termsQuery = [ 'relation' => $taxonomyRelation ];

		if ( 'post' === $postType && count( $selectedCategories ) ) {
			$termsQuery[] = [
				'taxonomy'	=> 'category',
				'field'		=> 'term_id',
				'terms'		=> $selectedCategories,
			];
		}

		if ( 'post' === $postType && count( $selectedTags ) ) {
			$termsQuery[] = [
				'taxonomy'	=> 'post_tag',
				'field'		=> 'term_id',
				'terms'		=> $selectedTags,
			];
		}

		$postsInclude = Functions::filterNaN( $queryAttr['postsInclude'] ?? [] );
		$post__in = ! empty( $postsInclude ) ? [ 'post__in' => $postsInclude ] : [];
		$post__not_in = Functions::filterNaN( $queryAttr['postsExclude'] ?? [] );
		$postsAuthors = Functions::filterNaN( $queryAttr['postsAuthors'] ?? [] );
		$author__in = ! empty( $postsAuthors ) ? [ 'author__in' => $postsAuthors ] : [];

		if ( ! empty( $isExcludeSticky ) ) {
			$stickyPosts = get_option( 'sticky_posts' );
			if ( ! empty( $stickyPosts ) ) {
				$post__not_in = array_merge( $post__not_in, $stickyPosts );
			}
		}

		$query = array_merge(
			[
				'post_type'			=> $postType,
				'posts_per_page'	=> $isPostsPerPageAll ? self::allPostsLimit() : $postsPerPage,
				'orderby'			=> $postsOrderBy,
				'order'				=> $postsOrder,
				'tax_query'			=> count( $termsQuery ) > 1 ? $termsQuery : [], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The categories and tags chosen in the block; filtering by them is what the block does.
				'offset'			=> $isPostsPerPageAll ? 0 : $postsOffset,
				'post__not_in'		=> array_unique( $post__not_in ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- The posts excluded in the block; dropping them after the query would break the page count.
				'has_password'		=> false,
				'post_status'		=> 'publish',
			],
			$post__in,
			$author__in
		);

		// "Date Range". A preset with its own date window adds a second clause and WP_Query applies both.
		$dateClause = self::dateClause( $queryAttr['dateQuery'] ?? [] );
		if ( ! empty( $dateClause ) ) {
			$query['date_query'] = [ $dateClause ];
		}

		// Query Presets are available in the premium version.

		return $query;
	}

	/**
	 * Fetches posts based on attributes and page number.
	 *
	 * @param array $queryAttr Block attributes.
	 * @param int   $pageNumber Current page number.
	 * @return array Arranged posts data.
	 */
	public static function getPosts( $queryAttr, $pageNumber = 1 ) {
		$postsPerPage = self::perPage( $queryAttr );
		$postType = is_string( $queryAttr['postType'] ?? null ) ? $queryAttr['postType'] : 'post';
		$fImgSize = $queryAttr['fImgSize'] ?? 'full';
		$excerptLength = is_numeric( $queryAttr['excerptLength'] ?? null ) ? $queryAttr['excerptLength'] : 25;
		$isExcerptFromContent = $queryAttr['isExcerptFromContent'] ?? false;

		$queryAttr['isPostsPerPageAll'] = -1 === $postsPerPage;

		// Numbers only, to avoid PHP type errors. "All" has no pages and no offset.
		$pageNumber		= is_numeric( $pageNumber ) ? (int) $pageNumber : 1;
		$postsOffset	= is_numeric( $queryAttr['postsOffset'] ?? 0 ) ? max( 0, (int) ( $queryAttr['postsOffset'] ?? 0 ) ) : 0;

		// Extract excerptFrom with fallback to legacy isExcerptFromContent
		$excerptFrom = $queryAttr['excerptFrom'] ?? ( isset( $queryAttr['excerpt']['from'] ) ? $queryAttr['excerpt']['from'] : 'excerpt' );
		$excerptFrom = ( 'content' === $excerptFrom || ! empty( $isExcerptFromContent ) ) ? 'content' : 'excerpt';

		$offset = -1 === $postsPerPage ? 0 : ( $postsPerPage * max( 0, $pageNumber - 1 ) ) + $postsOffset;

		$newArgs = wp_parse_args( [ 'offset' => $offset ], self::arrangeQuery( $queryAttr ) );
		$posts = Functions::arrangedPosts(
			get_posts( $newArgs ),
			$postType,
			$fImgSize ?? 'full',
			$excerptFrom,
			$excerptLength ?? 25
		);

		return $posts;
	}

	/**
	 * Turns the block's "Date Range" setting into one WP_Query date_query clause.
	 * Only values the editor can produce get through, so anything else means no range.
	 *
	 * @param mixed $dateQuery The dateQuery attribute.
	 * @return array A date_query clause, or an empty array for no range.
	 */
	public static function dateClause( $dateQuery ) {
		$dateQuery = is_array( $dateQuery ) ? $dateQuery : [];

		$range = $dateQuery['range'] ?? '';
		// A saved value that is not a string (an array) means no date there.
		$after = is_string( $dateQuery['after'] ?? null ) ? trim( $dateQuery['after'] ) : '';
		$before = is_string( $dateQuery['before'] ?? null ) ? trim( $dateQuery['before'] ) : '';

		$clause = [];

		switch ( $range ) {
			case 'last':
				if ( preg_match( '/^[1-9]\d{0,3} (day|week|month|year)s? ago$/', $after ) ) {
					$clause['after'] = $after;
				}
				break;
			case 'custom':
				$after = self::isDate( $after ) ? $after : '';
				$before = self::isDate( $before ) ? $before : '';

				// Picked the wrong way round.
				if ( $after && $before && $after > $before ) {
					[ $after, $before ] = [ $before, $after ];
				}

				if ( $after ) {
					$clause['after'] = $after;
				}
				if ( $before ) {
					$clause['before'] = $before;
				}
				break;
		}

		if ( empty( $clause ) ) {
			return [];
		}

		// Both ends count: "before" a day reaches 23:59:59 of it.
		$clause['inclusive'] = true;
		$clause['column'] = 'post_date';

		return $clause;
	}

	/**
	 * Whether a value is a real YYYY-MM-DD date.
	 *
	 * @param string $value Date.
	 * @return bool
	 */
	private static function isDate( $value ) {
		return (bool) preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Term IDs from a block attribute: positive integers only.
	 *
	 * @param mixed $ids Saved IDs.
	 * @return int[]
	 */
	private static function termIds( $ids ) {
		if ( ! is_array( $ids ) ) {
			return [];
		}

		$ids = array_map( 'intval', array_filter( $ids, 'is_numeric' ) );

		return array_values(
			array_filter(
				$ids,
				function ( $id ) {
					return $id > 0;
				}
			)
		);
	}

	/**
	 * One device's column count: 1 to 6, the Columns control's range. Anything that is not a
	 * positive number gives the fallback. src/utils/columns.js reads the counts the same way.
	 *
	 * @param mixed $value    The saved count.
	 * @param int   $fallback The device's default.
	 * @return int
	 */
	public static function columnCount( $value, $fallback ) {
		$count = is_numeric( $value ) ? (int) $value : 0;

		return $count > 0 ? min( 6, $count ) : $fallback;
	}

	/**
	 * Picks the attributes that shape the query and the post data out of a block's attributes.
	 * This is what a block signs and sends back with every request.
	 *
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	public static function queryAttr( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : [];

		$keys = [ 'postType', 'taxonomyRelation', 'selectedCategories', 'selectedTags', 'postsAuthors', 'isPostsPerPageAll', 'postsPerPage', 'postsOrderBy', 'postsOrder', 'postsOffset', 'postsInclude', 'postsExclude', 'isExcludeSticky', 'dateQuery', 'fImgSize', 'excerptLength' ];

		$queryAttr = array_intersect_key( $attributes, array_flip( $keys ) );

		$from = $attributes['excerptFrom'] ?? ( $attributes['excerpt']['from'] ?? 'excerpt' );
		$queryAttr['excerptFrom'] = ( ! empty( $attributes['isExcerptFromContent'] ) || 'content' === $from ) ? 'content' : 'excerpt';

		return $queryAttr;
	}

	/**
	 * Fetches one page of posts and the total in a single query.
	 *
	 * @param array			$queryAttr	Query attributes from queryAttr().
	 * @param int			$pageNumber	Current page number.
	 * @param callable|null	$modifier	Optional callback that adjusts the WP_Query arguments.
	 * @return array [ 'posts' => arranged posts, 'totalPosts' => int ]
	 */
	public static function queryPosts( $queryAttr, $pageNumber = 1, $modifier = null ) {
		$postsPerPage = self::perPage( $queryAttr );
		$queryAttr['isPostsPerPageAll'] = -1 === $postsPerPage;

		$postsOffset = $queryAttr['isPostsPerPageAll'] || ! is_numeric( $queryAttr['postsOffset'] ?? 0 ) ? 0 : max( 0, (int) ( $queryAttr['postsOffset'] ?? 0 ) );
		$pageNumber = max( 1, (int) $pageNumber );

		$args = self::arrangeQuery( $queryAttr );

		if ( is_callable( $modifier ) ) {
			$args = call_user_func( $modifier, $args );
		}

		// One query returns the page and the total (no_found_rows off).
		$args = array_merge(
			$args,
			[
				'offset'				=> $queryAttr['isPostsPerPageAll'] ? 0 : ( $postsPerPage * ( $pageNumber - 1 ) ) + $postsOffset,
				'ignore_sticky_posts'	=> true,
				'no_found_rows'			=> false,
			]
		);

		$query = new \WP_Query( $args );
		$foundPosts = (int) $query->found_posts;

		// WP_Query leaves found_posts at 0 when the page has no posts (a page past the last one):
		// the total is then counted on its own.
		if ( empty( $query->posts ) && $pageNumber > 1 && ! $queryAttr['isPostsPerPageAll'] ) {
			$count = new \WP_Query(
				array_merge(
					$args,
					[
						'offset'			=> 0,
						'posts_per_page'	=> 1,
						'fields'			=> 'ids',
					]
				)
			);
			$foundPosts = (int) $count->found_posts;
		}

		return [
			'posts'			=> Functions::arrangedPosts(
				$query->posts,
				is_string( $queryAttr['postType'] ?? null ) ? $queryAttr['postType'] : 'post',
				$queryAttr['fImgSize'] ?? 'full',
				$queryAttr['excerptFrom'] ?? 'excerpt', // arrangedPosts() reads anything but 'content' as the excerpt.
				is_numeric( $queryAttr['excerptLength'] ?? null ) ? $queryAttr['excerptLength'] : 25
			),
			'totalPosts'	=> max( 0, $foundPosts - $postsOffset ),
		];
	}

	/**
	 * Prints a skeleton article for the loading state.
	 *
	 * @param string $prefix	CSS class prefix.
	 * @param string $minHeight	Optional CSS length from Functions::cssLength(), for the slider.
	 * @return void
	 */
	public static function skeletonArticle( $prefix, $minHeight = '' ) {
		$style = '' !== $minHeight ? " style='min-height:" . esc_attr( $minHeight ) . "'" : '';
		$articleEl = "<article class='" . $prefix . "Post' aria-hidden='true'" . $style . ">
			<span class='" . $prefix . 'LoadingItem ' . $prefix . "Thumb'></span>
			
			<div class='" . $prefix . "Text'>
				<div class='" . $prefix . "Title'>
					<span class='" . $prefix . "LoadingItem'></span>
					<span class='" . $prefix . "LoadingItem'></span>
				</div>
				<div class='" . $prefix . "Meta'>
					<span class='" . $prefix . "LoadingItem'></span>
				</div>
				<div class='" . $prefix . "Excerpt'>
					<span class='" . $prefix . "LoadingItem'></span>
					<span class='" . $prefix . "LoadingItem'></span>
					<span class='" . $prefix . "LoadingItem'></span>
					<span class='" . $prefix . "LoadingItem'></span>
				</div>
				<div class='" . $prefix . "ReadMore'>
					<span class='" . $prefix . "LoadingItem'></span>
				</div>
			</div>
		</article>";

		echo wp_kses(
			$articleEl,
			[
				'article' => [
					'class' => [],
					'aria-hidden' => [],
					'style' => [],
				],
				'div' => [ 'class' => [] ],
				'span' => [ 'class' => [] ],
			]
		);
	}

	/**
	 * Prints a skeleton accordion item for the loading state.
	 *
	 * @param string $prefix CSS class prefix.
	 * @return void
	 */
	public static function skeletonAccordionItem( $prefix ) {
		$itemEl = "<div class='" . $prefix . 'AccordionItem ' . $prefix . "Post' aria-hidden='true'>
			<div class='" . $prefix . "AccordionHeader'>
				<div class='" . $prefix . "AccordionTrigger'>
					<span class='" . $prefix . "AccordionHeaderText'>
						<span class='" . $prefix . "LoadingItem' style='width:55%; height:18px;'></span>
					</span>
					<span class='" . $prefix . 'AccordionIndicator ' . $prefix . "LoadingItem' style='width:18px;height:18px;'></span>
				</div>
			</div>
		</div>";

		echo wp_kses(
			$itemEl,
			[
				'div' => [
					'class' => [],
					'aria-hidden' => [],
				],
				'span' => [
					'class' => [],
					'style' => [],
				],
			]
		);
	}

	/**
	 * Generates a loading placeholder HTML based on layout and attributes.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $prefix CSS class prefix.
	 * @return string Loading placeholder HTML.
	 */
	public static function loadingPlaceholder( $attributes, $prefix ) {
		// How many posts the first page shows: IDs only, and never more placeholders than a page can
		// reasonably hold, even with "All" selected.
		$countQuery = new \WP_Query(
			array_merge(
				self::arrangeQuery( $attributes ?? [] ),
				[
					'fields' => 'ids',
					'no_found_rows' => true,
				]
			)
		);
		$postCount = min( 36, (int) $countQuery->post_count );

		$layout = $attributes['layout'] ?? '';
		// A block saved with only some of the devices keeps the defaults for the rest.
		$columns = array_merge(
			[
				'desktop' => 3,
				'tablet' => 2,
				'mobile' => 1,
			],
			is_array( $attributes['columns'] ?? null ) ? $attributes['columns'] : []
		);
		$sliderHeight = Functions::cssLength( $attributes['sliderHeight'] ?? '350px', '350px' );
		$sliderIsPage = $attributes['sliderIsPage'] ?? true;
		$sliderIsPrevNext = $attributes['sliderIsPrevNext'] ?? true;
		$tickerVisible = min( 12, max( 1, absint( $attributes['tickerVisible'] ?? 3 ) ) ); // The control's range.
		$newsTicker = is_array( $attributes['newsTicker'] ?? null ) ? $attributes['newsTicker'] : [];
		$accordion = $attributes['accordion'] ?? [];
		// The free themes; a Premium theme saved on the block shows Classic.
		$accordionTheme = in_array( $accordion['theme'] ?? '', [ 'classic', 'card-stack' ], true ) ? $accordion['theme'] : 'classic';
		$accordionMaxWidth = Functions::cssLength( $accordion['maxWidth']['desktop'] ?? '' );

		// The grid reads its column counts from these custom properties, as in src/utils/columns.js.
		$gridStyle = sprintf(
			'--apb-columns:%d;--apb-columns-tablet:%d;--apb-columns-mobile:%d',
			self::columnCount( $columns['desktop'], 3 ),
			self::columnCount( $columns['tablet'], 2 ),
			self::columnCount( $columns['mobile'], 1 )
		);

		$placeholderId = wp_unique_id( $prefix . 'LoadingPlaceholder-' );

		$loadingLabel = esc_html__( 'Loading posts…', 'advanced-post-block' );

		ob_start(); ?>
			<div class='<?php echo esc_attr( $prefix ); ?>LoadingPlaceholder' id='<?php echo esc_attr( $placeholderId ); ?>' role='status' aria-busy='true'>
				<span class='screen-reader-text'><?php echo esc_html( $loadingLabel ); ?></span>
				<?php
				switch ( $layout ) {
					case 'magazine1':
						?>
						<div class='<?php echo esc_attr( $prefix ); ?>Magazine1Posts'>
							<?php
							foreach ( range( 1, max( 1, $postCount ) ) as $item ) {
								self::skeletonArticle( $prefix );
							}
							?>
						</div>
						<?php
						break;
					case 'magazine2':
						?>
						<div class='<?php echo esc_attr( $prefix ); ?>Magazine2Posts'>
							<?php
							foreach ( range( 1, max( 1, $postCount ) ) as $item ) {
								self::skeletonArticle( $prefix );
							}
							?>
						</div>
						<?php
						break;
					case 'slider':
						?>
						<div class='<?php echo esc_attr( $prefix ); ?>SliderSkeleton'>
							<div class='swiper-wrapper'>
								<?php
								foreach ( range( 1, 2 ) as $item ) {
									self::skeletonArticle( $prefix, $sliderHeight );
								}
								?>
							</div>
							<?php if ( $sliderIsPage ) : ?>
								<div class='swiper-pagination'></div>
							<?php endif; ?>
							<?php if ( $sliderIsPrevNext ) : ?>
								<div class='swiper-button-prev'></div>
								<div class='swiper-button-next'></div>
							<?php endif; ?>
						</div>
						<?php
						break;
					case 'ticker':
						?>
						<div class='<?php echo esc_attr( $prefix ); ?>TickerPosts'>
							<?php
							foreach ( range( 1, $tickerVisible ) as $item ) {
								self::skeletonArticle( $prefix );
							}
							?>
						</div>
						<?php
						break;
					case 'newsTicker':
						$label = ! empty( $newsTicker['label'] ) && is_string( $newsTicker['label'] ) ? $newsTicker['label'] : __( 'Trending Now', 'advanced-post-block' );
						$theme = 'theme1'; // Theme 2 is a Premium setting.
						?>
						<div class='<?php echo esc_attr( $prefix ); ?>NewsTicker <?php echo esc_attr( $prefix . ucfirst( $theme ) ); ?> <?php echo esc_attr( $theme ); ?> <?php echo esc_attr( $prefix ); ?>NewsTickerSkeleton newsTickerSkeleton'>
							<div class='<?php echo esc_attr( $prefix ); ?>NewsTickerLabel newsTickerLabel'>
								<span><?php echo esc_html( $label ); ?></span>
							</div>
							<div class='<?php echo esc_attr( $prefix ); ?>NewsTickerPostsWrapper newsTickerPostsWrapper'>
								<span class='<?php echo esc_attr( $prefix ); ?>LoadingItem <?php echo esc_attr( $prefix ); ?>NewsTickerSkeletonBar newsTickerSkeletonBar'></span>
							</div>
						</div>
						<?php
						break;
					case 'accordion':
						?>
						<div class='<?php echo esc_attr( $prefix ); ?>AccordionPosts <?php echo esc_attr( $prefix ); ?>Theme<?php echo esc_attr( 'card-stack' === $accordionTheme ? 'CardStack' : 'Classic' ); ?> theme-<?php echo esc_attr( $accordionTheme ); ?>' style="<?php echo esc_attr( $accordionMaxWidth ? "max-width: $accordionMaxWidth;" : '' ); ?>">
							<?php
							foreach ( range( 1, max( 1, $postCount ) ) as $item ) {
								self::skeletonAccordionItem( $prefix );
							}
							?>
						</div>
						<?php
						break;
					default:
						?>
						<div class='<?php echo esc_attr( $prefix ); ?>GridPosts' style='<?php echo esc_attr( $gridStyle ); ?>'>
							<?php
							foreach ( range( 1, max( 1, $postCount ) ) as $item ) {
								self::skeletonArticle( $prefix );
							}
							?>
						</div>
						<?php
						break;
				}
				?>
			</div>
		<?php
		return ob_get_clean();
	}
}