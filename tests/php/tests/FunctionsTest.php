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

	/**
	 * Attribute values that load a file without a literal "url(": CSS escapes and other CSS functions.
	 *
	 * @return string[]
	 */
	public static function remotePayloads() {
		return [
			"mask=\"image-set('http://b.invalid/a' 1x)\"",
			"mask=\"-webkit-image-set('http://w.invalid/a' 1x)\"",
			'fill="\\75 rl(http://x.invalid/a)"',
			'clip-path="u\\72 l(http://y.invalid/a)"',
			'stroke="\\000075rl(http://z.invalid/a)"',
		];
	}

	/**
	 * The SVG cleaner removes every attribute with a CSS escape or a CSS function, except a
	 * url(#id) reference and the attributes that hold no CSS (d, points, viewBox, transform).
	 */
	public function test_sanitize_svg_removes_remote_css_values() {
		foreach ( self::remotePayloads() as $attribute ) {
			$name = strtok( $attribute, '=' );
			$out  = Functions::sanitizeSvg( "<svg viewBox=\"0 0 10 10\"><rect width=\"10\" height=\"10\" $attribute /></svg>" );

			// wp_kses() writes the attributes it keeps in its own order.
			$this->assertStringContainsString( '<rect ', $out, $attribute );
			$this->assertStringContainsString( 'width="10"', $out, $attribute );
			$this->assertStringContainsString( 'height="10"', $out, $attribute );
			$this->assertStringNotContainsString( "$name=", $out, $attribute );
			$this->assertStringNotContainsString( '.invalid', $out, $attribute );
			$this->assertStringNotContainsString( '\\', $out, $attribute );
		}

		// An entity-encoded parenthesis is read as one.
		$this->assertStringNotContainsString( 'fill=', Functions::sanitizeSvg( '<svg><rect fill="image-set&#40;\'http://e.invalid/a\' 1x)" /></svg>' ) );
		$this->assertStringNotContainsString( 'fill=', Functions::sanitizeIcon( '<svg><rect fill="url(http://e.invalid/a)" /></svg>' ) );

		$kept = Functions::sanitizeSvg( '<svg viewBox="0 0 10 10"><defs><clipPath id="c"><rect width="5" height="5"/></clipPath></defs><g clip-path="url(#c)" transform="rotate(45 5 5)"><path d="M0 0h10v10H0z" fill="url(#c)"/><polygon points="0,0 5,5 0,5"/></g></svg>' );
		$this->assertStringContainsString( 'clip-path="url(#c)"', $kept );
		$this->assertStringContainsString( 'fill="url(#c)"', $kept );
		$this->assertStringContainsString( 'transform="rotate(45 5 5)"', $kept );

		$this->assertStringNotContainsString( 'fill=', Functions::sanitizeSvg( '<svg><rect fill="url(#c) red"/></svg>' ), 'Exactly url(#id) only' );
	}

	/**
	 * Every SVG the plugin ships for the icon settings comes back from the cleaners unchanged: the
	 * block.json accordion defaults and the Read More icons in src/utils/readMoreIcons.js. The new
	 * attribute check changes nothing in them (byte for byte after wp_kses(), which writes the
	 * attributes in its own order), and the same attributes and values come back.
	 */
	public function test_bundled_icons_are_unchanged() {
		// build/ ships; src/ is not in the tree CI checks.
		$blockJson = json_decode( file_get_contents( APB_DIR_PATH . 'build/block.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the plugin's own file.
		$icons     = [
			$blockJson['attributes']['accordion']['default']['indicatorIconUp'],
			$blockJson['attributes']['accordion']['default']['indicatorIconDown'],
		];

		// The Read More icons are only in src/, which a shipping tree leaves out.
		$readMoreIcons = APB_DIR_PATH . 'src/utils/readMoreIcons.js';
		if ( file_exists( $readMoreIcons ) ) {
			preg_match_all( '/svg: `(<svg[^`]+)`/', file_get_contents( $readMoreIcons ), $m ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the plugin's own file.
			$this->assertNotEmpty( $m[1] );
			$icons = array_merge( $icons, $m[1] );
		}

		foreach ( $icons as $icon ) {
			$shape = function ( $svg ) {
				preg_match_all( '/\s([a-zA-Z-]+)=[\'"]([^\'"]*)[\'"]/', $svg, $attrs, PREG_SET_ORDER );
				$list = array_map(
					function ( $a ) {
						return strtolower( $a[1] ) . '=' . $a[2];
					},
					$attrs
				);
				sort( $list );
				return $list;
			};

			$kses = wp_kses( $icon, Functions::svgAllowedHtml() );
			$this->assertSame( $kses, Functions::withoutCssFunctions( $kses ), $icon );
			$this->assertSame( $kses, Functions::sanitizeSvg( $icon ), $icon );
			$this->assertSame( $shape( $icon ), $shape( Functions::sanitizeSvg( $icon ) ), $icon );
			$this->assertSame( $shape( $icon ), $shape( Functions::sanitizeIcon( $icon ) ), $icon );
		}
	}

	/**
	 * Excerpts run through the_content (from the content) and get_the_excerpt (a manual excerpt),
	 * with the post set up, so a membership plugin that hides a post's text hides it here too.
	 */
	public function test_excerpts_respect_content_filters() {
		$members = self::factory()->post->create_and_get(
			[
				'post_title'   => 'Members post',
				'post_content' => '<!-- wp:paragraph --><p>The secret recipe is here.</p><!-- /wp:paragraph -->',
				'post_excerpt' => 'Secret manual excerpt',
			]
		);
		$public  = self::factory()->post->create_and_get(
			[
				'post_content' => '<p>Open text &amp; more.</p>',
				'post_excerpt' => '',
			]
		);

		$seen          = [];
		$membersOnly   = function ( $content ) use ( $members, &$seen ) {
			$seen[] = get_the_ID();
			return get_the_ID() === $members->ID ? '<p>MEMBERS ONLY teaser</p>' : $content;
		};
		$excerptFilter = function ( $excerpt, $post ) use ( $members ) {
			return $post->ID === $members->ID ? 'MEMBERS ONLY excerpt' : $excerpt;
		};
		add_filter( 'the_content', $membersOnly );
		add_filter( 'get_the_excerpt', $excerptFilter, 10, 2 );

		$GLOBALS['post'] = $public; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$content = Functions::arrangedPosts( [ $members, $public ], 'post', 'full', 'content', -1 );
		$this->assertSame( 'MEMBERS ONLY teaser', $content[0]['content'] );
		$this->assertStringNotContainsString( 'secret', strtolower( wp_json_encode( $content[0] ) ) );
		$this->assertStringContainsString( 'Open text', $content[1]['content'] );
		$this->assertSame( [ $members->ID, $public->ID ], $seen, 'Each post is the current post while its filter runs' );

		$excerpt = Functions::arrangedPosts( [ $members, $public ], 'post', 'full', 'excerpt', -1 );
		$this->assertSame( 'MEMBERS ONLY excerpt', $excerpt[0]['excerpt'] );
		$this->assertSame( '', $excerpt[1]['excerpt'], 'No manual excerpt, no excerpt' );

		$this->assertSame( $public, $GLOBALS['post'], 'The current post comes back' );

		remove_filter( 'the_content', $membersOnly );
		remove_filter( 'get_the_excerpt', $excerptFilter, 10 );
		$GLOBALS['post'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * A the_content filter that builds this block's posts again gets empty excerpts there, instead
	 * of looping.
	 */
	public function test_excerpt_filters_cannot_recurse() {
		$post  = self::factory()->post->create_and_get( [ 'post_content' => '<p>Outer text.</p>' ] );
		$depth = 0;
		$inner = null;
		$again = function ( $content ) use ( $post, &$depth, &$inner ) {
			++$depth;
			if ( $depth < 5 ) {
				$inner = Functions::arrangedPosts( [ $post ], 'post', 'full', 'content', -1 );
			}
			return $content;
		};
		add_filter( 'the_content', $again );

		$outer = Functions::arrangedPosts( [ $post ], 'post', 'full', 'content', -1 );

		remove_filter( 'the_content', $again );

		$this->assertSame( 1, $depth, 'the_content ran once' );
		$this->assertSame( 'Outer text.', $outer[0]['content'] );
		$this->assertSame( '', $inner[0]['content'] );
	}

	/**
	 * The excerpt text filter gives the same output as the 2.7.1 version, whose kses allow-list
	 * was malformed (and redundant before wp_strip_all_tags()).
	 */
	public function test_apply_content_filter_output_is_unchanged() {
		$before = function ( $rawContent ) {
			$textAllowedHTML  = [
				'a'      => [
					'href'  => [],
					'title' => [],
				],
				'br'     => [],
				'em'     => [],
				'strong' => [],
			];
			$innerAllowedHTML = array_merge( [ 'span' => [ $textAllowedHTML ] ], $textAllowedHTML );
			$allowedHTML      = array_merge( [ 'p' => [ $innerAllowedHTML ] ], $innerAllowedHTML );

			return trim( wp_strip_all_tags( wp_kses( $rawContent, $allowedHTML ) ?? '' ) );
		};

		$samples = [
			'<p class="x">Hello <span style="color:red">world</span> &amp; <a href="https://e.org" onclick="x()" title="t">more</a></p>',
			'<p>AT&T &copy; &#169; &nbsp; &bogus;</p>',
			'<script>alert(1)</script> a < b > c',
			'<style>p{color:red}</style><div><strong>Bold</strong><em>em</em><br/>line</div>',
			'<p title="x>y">quoted</p><!-- comment --><img src=x onerror=alert(1)>',
			"Plain text\nwith lines\t and tabs",
			'<a href="javascript:alert(1)">js</a><span data-x="1"><p>nested</p></span>',
			'',
		];

		foreach ( $samples as $sample ) {
			$this->assertSame( $before( $sample ), Functions::applyContentFilter( $sample ), $sample );
		}
	}
}
