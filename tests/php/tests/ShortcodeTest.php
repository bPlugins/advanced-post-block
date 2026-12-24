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

	/**
	 * Shortcode output keeps the SVG icons, the block wrapper's data-* attributes view.js reads, and
	 * matches the block rendered on its own.
	 */
	public function test_output_keeps_svg_icons_and_wrapper_attributes() {
		$icon  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" aria-hidden="true"><path d="M1 8h14" stroke="currentColor"></path></svg>';
		$block = '<!-- wp:ap-block/posts ' . wp_json_encode( [ 'layout' => 'grid', 'readMore' => [ 'icon' => $icon ] ] ) . ' /-->';
		$id    = self::factory()->post->create(
			[
				'post_type'    => 'apb',
				'post_status'  => 'publish',
				'post_content' => $block,
			]
		);

		// An icon printed by the server, like a Read More link with its SVG.
		$withIcon = function ( $content ) use ( $icon ) {
			return $content . '<a class="apbReadMore" href="https://example.com/">Read More' . $icon . '</a>';
		};
		add_filter( 'render_block_ap-block/posts', $withIcon );
		$output = do_shortcode( "[apb id={$id}]" );
		$plain  = render_block( parse_blocks( $block )[0] );
		remove_filter( 'render_block_ap-block/posts', $withIcon );

		$this->assertStringContainsString( '<svg', $output );
		$this->assertStringContainsString( '<path d="M1 8h14"', $output );
		foreach ( [ 'data-attributes=', 'data-request=', 'data-nonce=', 'aria-busy=' ] as $attribute ) {
			$this->assertStringContainsString( $attribute, $output, $attribute );
		}
		// The Read More icon view.js draws, inside the hex-encoded attributes.
		$this->assertStringContainsString( '\u003Csvg', $output );

		// The same markup as the block rendered on its own, apart from the unique IDs.
		$normalize = function ( $html ) {
			return preg_replace( [ '/-\d+\b/', '/\s+/' ], [ '-N', ' ' ], $html );
		};
		$this->assertSame( substr_count( $normalize( $plain ), '<' ), substr_count( $normalize( $output ), '<' ) );
	}
}
