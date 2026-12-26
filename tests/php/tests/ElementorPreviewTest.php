<?php
/**
 * Elementor's editor preview: the block's frontend files load there even before a grid exists.
 *
 * @package APB
 */

/**
 * Fires Elementor's preview hook the way Elementor does and checks what gets enqueued.
 */
class ElementorPreviewTest extends WP_UnitTestCase {

	/**
	 * The view script's inline "before" code, restored after each test.
	 *
	 * @var mixed
	 */
	private $before;

	/**
	 * Starts from nothing enqueued.
	 */
	public function set_up() {
		parent::set_up();

		$this->before = wp_scripts()->get_data( 'ap-block-posts-view-script', 'before' );
		$this->dequeueAll();
	}

	/**
	 * Leaves the queues and the inline code as they were.
	 */
	public function tear_down() {
		$this->dequeueAll();
		wp_scripts()->add_data( 'ap-block-posts-view-script', 'before', $this->before );

		parent::tear_down();
	}

	/**
	 * Dequeues everything the preview hook enqueues.
	 */
	private function dequeueAll() {
		$blockType = WP_Block_Type_Registry::get_instance()->get_registered( 'ap-block/posts' );

		foreach ( array_merge( $blockType->view_script_handles, [ 'apb-easy-ticker', 'apb-swiper', 'apb-masonry' ] ) as $handle ) {
			wp_dequeue_script( $handle );
		}
		foreach ( array_merge( $blockType->style_handles, [ 'apb-swiper' ] ) as $handle ) {
			wp_dequeue_style( $handle );
		}
	}

	/**
	 * The handles block.json's viewScript and style registered are enqueued by Elementor's hook.
	 */
	public function test_preview_hook_enqueues_view_script_and_style() {
		$blockType = WP_Block_Type_Registry::get_instance()->get_registered( 'ap-block/posts' );

		$this->assertContains( 'ap-block-posts-view-script', $blockType->view_script_handles );
		$this->assertContains( 'ap-block-posts-style', $blockType->style_handles );
		$this->assertFalse( wp_script_is( 'ap-block-posts-view-script', 'enqueued' ), 'Nothing is enqueued without Elementor' );
		$this->assertFalse( wp_style_is( 'ap-block-posts-style', 'enqueued' ) );

		do_action( 'elementor/preview/enqueue_scripts' );

		foreach ( $blockType->view_script_handles as $handle ) {
			$this->assertTrue( wp_script_is( $handle, 'enqueued' ), $handle );
		}
		foreach ( $blockType->style_handles as $handle ) {
			$this->assertTrue( wp_style_is( $handle, 'enqueued' ), $handle );
		}

		// A grid added later may use any layout.
		foreach ( [ 'apb-easy-ticker', 'apb-swiper', 'apb-masonry' ] as $handle ) {
			$this->assertTrue( wp_script_is( $handle, 'enqueued' ), $handle );
		}
		$this->assertTrue( wp_style_is( 'apb-swiper', 'enqueued' ) );
	}

	/**
	 * view.js gets the REST address it trusts, once, however often the hook runs.
	 */
	public function test_preview_hook_prints_the_rest_address_once() {
		do_action( 'elementor/preview/enqueue_scripts' );
		do_action( 'elementor/preview/enqueue_scripts' );

		$before = implode( "\n", array_filter( (array) wp_scripts()->get_data( 'ap-block-posts-view-script', 'before' ), 'is_string' ) );

		$this->assertSame( 1, substr_count( $before, 'var apbViewConfig = ' ) );
		$this->assertStringContainsString( wp_json_encode( APB\Rest::url(), JSON_HEX_TAG | JSON_HEX_AMP ), $before );
	}
}
