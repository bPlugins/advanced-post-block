<?php
/**
 * The frontend filter's settings and picks: one single-choice filter for each taxonomy it works with.
 *
 * @package APB
 */

use APB\Filter;
use APB\Posts;

/**
 * Filter settings and the query they build.
 */
class FilterTest extends WP_UnitTestCase {

	/**
	 * A block can filter by categories and by tags at once; a taxonomy listed twice keeps its first
	 * settings, and taxonomies the filter does not work with are left out.
	 */
	public function test_keeps_one_filter_per_taxonomy() {
		$filter = Filter::normalize(
			[
				'enabled'    => true,
				'taxonomies' => [
					[
						'taxonomy' => 'post_tag',
						'label'    => 'Topics',
					],
					[ 'taxonomy' => 'category' ],
					[
						'taxonomy' => 'post_tag',
						'label'    => 'Again',
					],
					[ 'taxonomy' => 'post_format' ],
				],
			]
		);

		$this->assertSame( [ 'post_tag', 'category' ], wp_list_pluck( $filter['taxonomies'], 'taxonomy' ) );
		$this->assertSame( 'Topics', $filter['taxonomies'][0]['label'] );
	}

	/**
	 * A pick in both filters shows only the posts that match both.
	 */
	public function test_category_and_tag_picks_narrow_together() {
		$news = self::factory()->category->create( [ 'slug' => 'news' ] );
		$tips = self::factory()->tag->create( [ 'slug' => 'tips' ] );

		$both     = self::factory()->post->create( [ 'post_category' => [ $news ] ] );
		$onlyNews = self::factory()->post->create( [ 'post_category' => [ $news ] ] );
		$onlyTips = self::factory()->post->create();
		wp_set_object_terms( $both, [ $tips ], 'post_tag' );
		wp_set_object_terms( $onlyTips, [ $tips ], 'post_tag' );

		$filter = Filter::normalize(
			[
				'enabled'    => true,
				'taxonomies' => [ [ 'taxonomy' => 'category' ], [ 'taxonomy' => 'post_tag' ] ],
			]
		);

		$ids = function ( $tax ) use ( $filter ) {
			$selection = Filter::selection( [ 'tax' => $tax ], $filter );
			$args      = Filter::apply( Posts::arrangeQuery( [ 'postType' => 'post' ] ), $filter, $selection );

			return array_map( 'intval', get_posts( array_merge( $args, [ 'fields' => 'ids' ] ) ) );
		};

		$this->assertEqualSets( [ $both ], $ids( [ 'category' => 'news', 'post_tag' => 'tips' ] ) );
		$this->assertEqualSets( [ $both, $onlyNews ], $ids( [ 'category' => 'news' ] ) );
		$this->assertEqualSets( [ $both, $onlyTips ], $ids( [ 'post_tag' => 'tips' ] ) );
	}

	/**
	 * A pick resolves to the IDs of existing terms the filter allows; anything else resolves to null.
	 */
	public function test_resolve_picks_to_allowed_term_ids() {
		$news = self::factory()->category->create( [ 'slug' => 'news' ] );
		self::factory()->category->create( [ 'slug' => 'other' ] );

		$filter = Filter::normalize(
			[
				'enabled'    => true,
				'taxonomies' => [
					[
						'taxonomy' => 'category',
						'terms'    => [ $news ],
					],
				],
			]
		);

		$resolve = function ( $slug ) use ( $filter ) {
			return Filter::resolve( Filter::selection( [ 'tax' => [ 'category' => $slug ] ], $filter ), $filter );
		};

		$this->assertSame( [ 'category' => [ $news ] ], $resolve( 'news' ) );
		$this->assertSame( [], $resolve( '' ), 'no pick' );
		$this->assertNull( $resolve( 'no-such-term' ) );
		$this->assertNull( $resolve( 'other' ), 'an existing term the filter does not offer' );
	}
}
