<?php
/**
 * Request sanitising and SVG cleaning.
 *
 * @package APB
 */

use APB\Functions;

/**
 * Helpers that stand between saved or requested values and the page.
 */
class FunctionsTest extends WP_UnitTestCase {

	/**
	 * Booleans and null keep their type; strings are cleaned; nested arrays too.
	 */
	public function test_sanitize_array() {
		$clean = Functions::sanitize_array(
			[
				'yes'    => true,
				'no'     => false,
				'none'   => null,
				'strYes' => 'true',
				'strNo'  => 'false',
				'int'    => '12',
				'float'  => '1.5',
				'html'   => '<b>bold</b> text',
				'nested' => [ 'flag' => true ],
			]
		);

		$this->assertTrue( $clean['yes'], 'A JSON true must not become "1"' );
		$this->assertFalse( $clean['no'] );
		$this->assertNull( $clean['none'] );
		$this->assertTrue( $clean['strYes'] );
		$this->assertFalse( $clean['strNo'] );
		$this->assertSame( 12, $clean['int'] );
		$this->assertSame( 1.5, $clean['float'] );
		$this->assertSame( 'bold text', $clean['html'] );
		$this->assertTrue( $clean['nested']['flag'] );

		$this->assertFalse( Functions::sanitize_array( 'not an array' ) );
	}

	/**
	 * Only numeric IDs survive.
	 */
	public function test_filter_nan() {
		$this->assertSame( [ 3, 7 ], array_values( array_map( 'intval', Functions::filterNaN( [ 3, 'x', '7', null ] ) ) ) );
	}

	/**
	 * A single value where a list belongs gives no IDs instead of a TypeError.
	 */
	public function test_filter_nan_needs_a_list() {
		foreach ( [ 5, '5', 'x', null, true ] as $value ) {
			$this->assertSame( [], Functions::filterNaN( $value ) );
		}
	}

	/**
	 * Terms of a taxonomy visitors cannot browse stay out of the post data.
	 */
	public function test_arranged_posts_leave_out_private_taxonomies() {
		register_taxonomy( 'apb_secret', 'post', [ 'public' => false ] );
		register_taxonomy( 'apb_open', 'post', [ 'public' => true ] );
		$post = self::factory()->post->create_and_get();
		wp_set_object_terms( $post->ID, 'Hidden term', 'apb_secret' );
		wp_set_object_terms( $post->ID, 'Shown term', 'apb_open' );

		$taxonomies = Functions::arrangedPosts( [ $post ], 'post' )[0]['taxonomies'];

		unregister_taxonomy( 'apb_secret' );
		unregister_taxonomy( 'apb_open' );

		$this->assertArrayNotHasKey( 'apb_secret', $taxonomies );
		$this->assertStringContainsString( 'Shown term', $taxonomies['apb_open'] );
	}

	/**
	 * A term get_term_link() can't link (it returns a WP_Error) shows its name without a link.
	 */
	public function test_arranged_posts_survive_a_term_link_error() {
		$post = self::factory()->post->create_and_get();
		wp_set_object_terms( $post->ID, 'Real tag', 'post_tag' );

		// A term whose slug no longer resolves, next to a real one.
		$ghost = new WP_Term(
			(object) [
				'term_id'  => PHP_INT_MAX,
				'name'     => 'Ghost tag',
				'slug'     => 'apb-ghost-tag',
				'taxonomy' => 'post_tag',
			]
		);
		$this->assertWPError( get_term_link( 'apb-ghost-tag', 'post_tag' ) );

		$addGhost = function ( $terms, $objectIds, $taxonomies ) use ( $ghost ) {
			return in_array( 'post_tag', (array) $taxonomies, true ) && is_array( $terms ) ? array_merge( $terms, [ $ghost ] ) : $terms;
		};
		add_filter( 'get_object_terms', $addGhost, 10, 3 );
		$taxonomies = Functions::arrangedPosts( [ $post ], 'post' )[0]['taxonomies'];
		remove_filter( 'get_object_terms', $addGhost, 10 );

		$this->assertStringContainsString( '>Real tag</a>', $taxonomies['post_tag'] );
		$this->assertStringContainsString( 'Ghost tag', $taxonomies['post_tag'] );
		$this->assertStringNotContainsString( '>Ghost tag</a>', $taxonomies['post_tag'] );
	}

	/**
	 * Scripts and event handlers go; the drawing stays.
	 */
	public function test_sanitize_svg() {
		$svg = Functions::sanitizeSvg( '<svg viewBox="0 0 10 10" onload="alert(1)"><script>alert(2)</script><path d="M0 0h10" fill="red"/><a href="javascript:alert(3)">x</a></svg>' );

		$this->assertStringNotContainsString( 'onload', $svg );
		$this->assertStringNotContainsString( '<script', $svg );
		$this->assertStringNotContainsString( 'javascript:', $svg );
		$this->assertStringContainsString( '<path d="M0 0h10" fill="red"', $svg );
		$this->assertStringContainsString( 'viewbox="0 0 10 10"', strtolower( $svg ) );

		$this->assertSame( '', Functions::sanitizeSvg( '' ) );
		$this->assertSame( '', Functions::sanitizeSvg( [ 'not', 'a', 'string' ] ) );
	}

	/**
	 * An icon is inline SVG or an image URL, nothing else.
	 */
	public function test_sanitize_icon() {
		$this->assertStringStartsWith( '<svg', Functions::sanitizeIcon( '<svg><path d="M0 0"/></svg>' ) );
		$this->assertSame( 'https://example.com/icon.png', Functions::sanitizeIcon( 'https://example.com/icon.png' ) );
		$this->assertSame( '', Functions::sanitizeIcon( '<img src=x onerror=alert(1)>' ), 'Other markup is dropped' );
		$this->assertSame( '', Functions::sanitizeIcon( '&lt;img src=x onerror=alert(1)&gt;' ), 'Entity-encoded markup too' );
		$this->assertStringNotContainsString( 'javascript', Functions::sanitizeIcon( 'javascript:alert(1)' ) );
		$this->assertSame( '', Functions::sanitizeIcon( null ) );
	}

	/**
	 * Each arranged post says whether it is sticky: the Featured badge is decided from it in the browser.
	 */
	public function test_arranged_posts_say_which_are_sticky() {
		$sticky = self::factory()->post->create_and_get( [ 'post_title' => 'Sticky' ] );
		$plain = self::factory()->post->create_and_get( [ 'post_title' => 'Plain' ] );
		stick_post( $sticky->ID );

		$arranged = Functions::arrangedPosts( [ $sticky, $plain ], 'post' );

		$this->assertTrue( $arranged[0]['isSticky'] );
		$this->assertFalse( $arranged[1]['isSticky'] );

		// The dates the New badge is decided from.
		$this->assertSame( $sticky->post_date_gmt, $arranged[0]['dateGMT'] );
	}

	/**
	 * Excerpt From = Content leaves out shortcodes and dynamic blocks, like core's excerpts, so text a
	 * shortcode keeps for members never shows in the list.
	 */
	public function test_content_excerpt_leaves_out_shortcodes_and_blocks() {
		add_shortcode( 'apb_test_members', static function ( $atts, $content = '' ) { return $content; } );
		$post = self::factory()->post->create_and_get(
			[
				'post_content' => "<!-- wp:paragraph --><p>Public intro.</p><!-- /wp:paragraph -->\n[apb_test_members]Members secret[/apb_test_members]\n<!-- wp:latest-posts /-->",
				'post_excerpt' => 'Manual [apb_test_members]Hidden[/apb_test_members] excerpt',
			]
		);

		$content = Functions::arrangedPosts( [ $post ], 'post', 'full', 'content', -1 )[0]['content'];
		$this->assertStringContainsString( 'Public intro.', $content );
		$this->assertStringNotContainsString( 'Members secret', $content );

		$excerpt = Functions::arrangedPosts( [ $post ], 'post', 'full', 'excerpt', -1 )[0]['excerpt'];
		$this->assertStringNotContainsString( 'Hidden', $excerpt );

		remove_shortcode( 'apb_test_members' );
	}
}
