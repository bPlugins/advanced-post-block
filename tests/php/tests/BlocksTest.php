<?php
/**
 * Block registration and the server-rendered wrapper.
 *
 * @package APB
 */

/**
 * The posts are drawn by React; the server prints the wrapper, the signed request and the
 * attributes the script reads. That output is what gets escaped, so it is pinned here.
 */
class BlocksTest extends WP_UnitTestCase {

	/**
	 * Renders one posts block and returns its HTML.
	 *
	 * @param array $attrs Block attributes.
	 * @return string
	 */
	private function render( $attrs = [] ) {
		// An empty array would serialise as "[]", which is not valid block markup.
		$json = $attrs ? serialize_block_attributes( $attrs ) . ' ' : '';

		return do_blocks( '<!-- wp:ap-block/posts ' . $json . '/-->' );
	}

	/**
	 * Reads a JSON data attribute printed with single quotes.
	 *
	 * @param string $html HTML.
	 * @param string $name Attribute name.
	 * @return mixed
	 */
	private function dataAttr( $html, $name ) {
		$this->assertSame( 1, preg_match( "/$name='([^']*)'/", $html, $m ), "$name is printed" );
		return json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true );
	}

	/**
	 * One dynamic block, rendered by render.php.
	 */
	public function test_block_is_registered() {
		$block = WP_Block_Type_Registry::get_instance()->get_registered( 'ap-block/posts' );

		$this->assertInstanceOf( WP_Block_Type::class, $block );
		$this->assertTrue( $block->is_dynamic(), 'ap-block/posts renders through render.php' );
		$this->assertArrayHasKey( 'dateQuery', $block->attributes );
		$this->assertArrayHasKey( 'maxPages', $block->attributes['loadMore']['default'] );
	}

	/**
	 * The wrapper carries a unique id and the request the frontend sends back.
	 */
	public function test_wrapper_and_signed_request() {
		$html = $this->render( [ 'postsPerPage' => 2 ] );

		$this->assertStringContainsString( 'wp-block-ap-block-posts', $html );
		$this->assertMatchesRegularExpression( "/id='apbAdvancedPosts-\d+'/", $html );

		$request = $this->dataAttr( $html, 'data-request' );
		$this->assertIsArray( $request );
		$this->assertStringContainsString( 'apb/v1/posts', $request['url'] );
		$this->assertTrue( APB\Filter::verify( $request['query'], $request['sig'] ), 'The printed query is signed' );

		$query = json_decode( $request['query'], true );
		$this->assertSame( 2, $query['query']['postsPerPage'] );
		$this->assertArrayNotHasKey( 'readMore', $query['query'], 'Only query keys are signed and sent back' );
	}

	/**
	 * Two blocks on one page never share an id.
	 */
	public function test_ids_are_unique() {
		preg_match_all( "/id='(apbAdvancedPosts-\d+)'/", $this->render() . $this->render(), $m );

		$this->assertCount( 2, $m[1] );
		$this->assertNotSame( $m[1][0], $m[1][1] );
	}

	/**
	 * A Contributor can save any attribute value. Markup in an icon is cleaned before it is
	 * printed, and nothing in the JSON can close the attribute or open a tag.
	 */
	public function test_attributes_are_sanitized_and_escaped() {
		$html = $this->render(
			[
				'readMore'  => [ 'icon' => '<svg viewBox="0 0 1 1" onload="alert(1)"><script>alert(2)</script><path d="M0 0"/></svg>' ],
				'accordion' => [ 'indicatorIconUp' => '<img src=x onerror=alert(3)>' ],
				'postsSearch' => "'><script>alert(4)</script>",
			]
		);

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'onerror', $html );

		$attributes = $this->dataAttr( $html, 'data-attributes' );
		$this->assertStringNotContainsString( 'onload', $attributes['readMore']['icon'] );
		$this->assertStringNotContainsString( 'script', $attributes['readMore']['icon'] );
		$this->assertStringContainsString( '<path', $attributes['readMore']['icon'], 'The harmless part of the SVG stays' );
		$this->assertSame( '', $attributes['accordion']['indicatorIconUp'], 'A non-SVG icon is dropped' );
	}

	/**
	 * The loading placeholder is printed server-side so the layout does not jump.
	 */
	public function test_loading_placeholder() {
		$html = $this->render( [ 'layout' => 'grid' ] );

		$this->assertStringContainsString( 'LoadingPlaceholder-', $html );
	}

	/**
	 * The REST address view.js trusts is printed once per page before the view script, whatever
	 * the number of blocks.
	 */
	public function test_view_config_is_printed_once() {
		$this->render();
		$this->render();

		$before = (array) wp_scripts()->get_data( 'ap-block-posts-view-script', 'before' );
		$config = array_values( preg_grep( '/^var apbViewConfig = /', array_filter( $before, 'is_string' ) ) );

		$this->assertCount( 1, $config );
		$this->assertSame( 'var apbViewConfig = ' . wp_json_encode( [ 'restUrl' => APB\Rest::url() ], JSON_HEX_TAG | JSON_HEX_AMP ) . ';', $config[0] );
	}

	/**
	 * An align saved as an array renders as the default, without a PHP warning.
	 */
	public function test_array_align_is_ignored() {
		$html = do_blocks( '<!-- wp:ap-block/posts {"align":["full","x"]} /-->' );

		$this->assertStringContainsString( 'alignwide', $html );
		$this->assertStringNotContainsString( 'Array', $html );

		$this->assertStringContainsString( 'alignfull', $this->render( [ 'align' => 'full' ] ) );
	}

	/**
	 * Only wide and full print an align class. Any other saved value (classes smuggled into the
	 * align attribute, an empty string) renders as the default, wide.
	 */
	public function test_only_wide_and_full_align() {
		$html = $this->render( [ 'align' => 'full wp-block-navigation__responsive-container is-menu-open' ] );

		$this->assertSame( 1, preg_match( '/<div\s+class="([^"]*)"/', $html, $m ) );
		$classes = preg_split( '/\s+/', trim( $m[1] ) );
		$this->assertContains( 'alignwide', $classes );
		$this->assertNotContains( 'alignfull', $classes );
		$this->assertStringNotContainsString( 'is-menu-open', $html );
		$this->assertStringNotContainsString( 'wp-block-navigation__responsive-container', $html );

		$this->assertSame( 1, preg_match( '/<div\s+class="([^"]*)"/', $this->render( [ 'align' => '' ] ), $m ) );
		$classes = preg_split( '/\s+/', trim( $m[1] ) );
		$this->assertNotContains( 'align', $classes, 'No bare align class' );
		$this->assertContains( 'alignwide', $classes );

		$this->assertSame( 1, preg_match( '/<div\s+class="([^"]*)"/', $this->render( [ 'align' => 'full' ] ), $m ) );
		$this->assertContains( 'alignfull', preg_split( '/\s+/', trim( $m[1] ) ) );
		$this->assertNotContains( 'alignwide', preg_split( '/\s+/', trim( $m[1] ) ) );
	}

	/**
	 * A block saved with a negative Posts Per Page and no isPostsPerPageAll (blocks from before
	 * 2.2.0) shows all posts: the browser and the signed query both get "All".
	 */
	public function test_negative_posts_per_page_is_all() {
		$html = $this->render( [ 'postsPerPage' => -1 ] );

		$attributes = $this->dataAttr( $html, 'data-attributes' );
		$this->assertTrue( $attributes['isPostsPerPageAll'] );
		$this->assertSame( -1, $attributes['postsPerPage'] );

		$query = json_decode( $this->dataAttr( $html, 'data-request' )['query'], true )['query'];
		$this->assertTrue( $query['isPostsPerPageAll'] );
		$this->assertSame( -1, APB\Posts::perPage( $query ) );

		$this->assertSame( 1, $this->dataAttr( $this->render( [ 'postsPerPage' => 0 ] ), 'data-attributes' )['postsPerPage'], '0 is read as 1' );
	}

	/**
	 * The admin-ajax fallback's nonce is the plugin's own action, printed for every visitor.
	 */
	public function test_nonce_is_the_plugins_own() {
		wp_set_current_user( 0 );
		$nonce = $this->dataAttr( $this->render(), 'data-nonce' );

		$this->assertIsString( $nonce );
		$this->assertNotEmpty( $nonce );
		$this->assertSame( 1, wp_verify_nonce( $nonce, 'apb_load_posts' ) );
		$this->assertFalse( wp_verify_nonce( $nonce, 'wp_rest' ) );
	}

	/**
	 * The fallback image is printed only when it is an http(s) address.
	 */
	public function test_default_image_is_url_sanitized() {
		$bad = $this->dataAttr( $this->render( [ 'image' => [ 'defaultImage' => 'javascript:alert(1)' ] ] ), 'data-attributes' );
		$this->assertSame( '', $bad['image']['defaultImage'] );

		$good = $this->dataAttr( $this->render( [ 'image' => [ 'defaultImage' => 'https://example.org/a.jpg?x=1&y=2' ] ] ), 'data-attributes' );
		$this->assertSame( 'https://example.org/a.jpg?x=1&y=2', $good['image']['defaultImage'] );
	}

	/**
	 * A Posts Per Page above the cap reaches the browser and the signed query as the cap.
	 */
	public function test_posts_per_page_is_capped_in_the_output() {
		$html = $this->render( [ 'postsPerPage' => 100000 ] );

		$this->assertSame( APB\Posts::MAX_POSTS_PER_PAGE, $this->dataAttr( $html, 'data-attributes' )['postsPerPage'] );

		$request = $this->dataAttr( $html, 'data-request' );
		$this->assertSame( APB\Posts::MAX_POSTS_PER_PAGE, json_decode( $request['query'], true )['query']['postsPerPage'] );
	}
}
