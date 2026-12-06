<?php
/**
 * The [apb] shortcode: renders only the plugin's own shortcode posts.
 *
 * @package APB
 */

/**
 * Anyone who can write a shortcode can pass any ID, so the ID must not reach other posts.
 */
class ShortcodeTest extends WP_UnitTestCase {

	/**
	 * Block markup of an Advanced Posts block.
	 *
	 * @var string
	 */
	private $block = '<!-- wp:ap-block/posts {"layout":"default"} /-->';

	/**
	 * Logged out, as a visitor.
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( 0 );
	}

	/**
	 * A published shortcode post renders its Advanced Posts block.
	 */
	public function test_renders_a_shortcode_post() {
		$id = self::factory()->post->create(
			[
				'post_type'    => 'apb',
				'post_status'  => 'publish',
				'post_content' => $this->block,
			]
		);

		$this->assertStringContainsString( 'wp-block-ap-block-posts', do_shortcode( "[apb id={$id}]" ) );
	}

	/**
	 * Posts and pages render nothing, whatever their content or status.
	 */
	public function test_other_post_types_render_nothing() {
		foreach ( [ 'post', 'page' ] as $type ) {
			foreach ( [ 'publish', 'private', 'draft' ] as $status ) {
				$id = self::factory()->post->create(
					[
						'post_type'    => $type,
						'post_status'  => $status,
						'post_content' => '<!-- wp:paragraph --><p>Secret ' . $type . ' ' . $status . '</p><!-- /wp:paragraph -->' . $this->block,
					]
				);

				$this->assertSame( '', do_shortcode( "[apb id={$id}]" ), "{$type} ({$status})" );
			}
		}

		// Not even for an administrator.
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$id = self::factory()->post->create(
			[
				'post_status'  => 'private',
				'post_content' => '<!-- wp:paragraph --><p>Secret</p><!-- /wp:paragraph -->',
			]
		);
		$this->assertSame( '', do_shortcode( "[apb id={$id}]" ) );
	}

	/**
	 * A shortcode post shows only its Advanced Posts block, never other blocks someone added.
	 */
	public function test_only_the_posts_block_renders() {
		$id = self::factory()->post->create(
			[
				'post_type'    => 'apb',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Not the block</p><!-- /wp:paragraph -->' . $this->block,
			]
		);

		$output = do_shortcode( "[apb id={$id}]" );
		$this->assertStringNotContainsString( 'Not the block', $output );
		$this->assertStringContainsString( 'wp-block-ap-block-posts', $output );

		$empty = self::factory()->post->create(
			[
				'post_type'    => 'apb',
				'post_status'  => 'publish',
				'post_content' => '',
			]
		);
		$this->assertSame( '', do_shortcode( "[apb id={$empty}]" ) );
	}

	/**
	 * Drafts and private shortcode posts stay hidden from visitors.
	 */
	public function test_unpublished_shortcode_posts_stay_hidden() {
		foreach ( [ 'draft', 'private', 'pending' ] as $status ) {
			$id = self::factory()->post->create(
				[
					'post_type'    => 'apb',
					'post_status'  => $status,
					'post_content' => $this->block,
				]
			);

			$this->assertSame( '', do_shortcode( "[apb id={$id}]" ), $status );
		}
	}
}
