<?php
/**
 * Template Library: consent before any request, what is sent, and what reaches the editor.
 *
 * @package APB
 */

/**
 * The library talks to an external server, so it must stay silent until an administrator
 * connects it, and must not send the site URL when it does.
 */
class TemplatesTest extends WP_Ajax_UnitTestCase {

	/**
	 * Every request the plugin tried to send: [ url, args ].
	 *
	 * @var array
	 */
	private $requests = [];

	/**
	 * Starts disconnected, as an editor, with the HTTP API answered locally.
	 */
	public function set_up() {
		parent::set_up();

		delete_option( APB\GlobalColors::OPTION );
		delete_option( APB\Templates\Templates::FAVORITES_OPTION );
		$this->requests = [];

		// WordPress checks for updates on admin_init, which every AJAX call fires.
		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );

		add_filter( 'pre_http_request', [ $this, 'answer' ], 10, 3 );
		$this->_setRole( 'editor' );
	}

	/**
	 * Records a request to the template server and answers it with a free, a Pro and an unsafe template.
	 *
	 * @param mixed  $response Short-circuit value.
	 * @param array  $args     Request arguments.
	 * @param string $url      Request URL.
	 * @return array|WP_Error
	 */
	public function answer( $response, $args, $url ) {
		// Anything else stays offline and out of the record.
		if ( false === strpos( $url, 'templates.bplugins.com' ) ) {
			return new WP_Error( 'offline', 'No outside requests in tests.' );
		}

		$this->requests[] = [ $url, $args ];

		return [
			'headers'  => [],
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => null,
			'body'     => wp_json_encode(
				[
					'count'    => 3,
					'patterns' => [
						[
							'ID'               => 1,
							'title'            => 'Free one',
							'category'         => [ 'free', 'grid' ],
							'original_content' => '<!-- wp:ap-block/posts /-->',
						],
						[
							'ID'               => 2,
							'title'            => 'Pro one',
							'category'         => [ 'pro', 'grid' ],
							'original_content' => '<!-- wp:ap-block/posts {"layout":"timeline"} /-->',
						],
						[
							'ID'               => 3,
							'title'            => 'Unsafe one',
							'category'         => [ 'free', 'grid' ],
							'original_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:html --><script>alert(1)</script><!-- /wp:html --></div><!-- /wp:group -->',
						],
					],
				]
			),
		];
	}

	/**
	 * Calls one of the library's AJAX actions and returns the decoded answer.
	 *
	 * @param string $action Action name.
	 * @param array  $post   Posted fields.
	 * @return array
	 */
	private function call( $action, $post = [] ) {
		$_POST                = $post;
		$_POST['_wpnonce']    = wp_create_nonce( 'apb_template' );
		$this->_last_response = '';

		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return json_decode( $this->_last_response, true );
	}

	/**
	 * Until an administrator connects the library, no handler contacts the server.
	 */
	public function test_nothing_is_requested_without_consent() {
		$this->assertFalse( APB\Templates\Templates::has_consent() );

		foreach ( [ 'apb_templates_main', 'apb_templates', 'apb_template_counts' ] as $action ) {
			$this->assertFalse( $this->call( $action, [ 'type' => 'patterns' ] )['success'], $action );
		}

		// Favourites and imports are local, and report nothing while disconnected.
		$this->assertTrue( $this->call( 'apb_template_favorites', [ 'favorites' => wp_json_encode( [ 'patterns' => [ 1 ] ] ) ] )['success'] );
		$this->assertTrue(
			$this->call(
				'apb_template_import',
				[
					'id'               => 1,
					'original_content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->',
				]
			)['success']
		);

		$this->assertSame( [], $this->requests );
	}

	/**
	 * Only an administrator can connect or disconnect the library.
	 */
	public function test_only_an_administrator_decides() {
		$this->assertFalse( $this->call( 'apb_template_consent', [ 'allow' => '1' ] )['success'] );
		$this->assertFalse( APB\Templates\Templates::has_consent() );

		$this->_setRole( 'administrator' );
		$this->assertTrue( $this->call( 'apb_template_consent', [ 'allow' => '1' ] )['data']['granted'] );
		$this->assertTrue( APB\Templates\Templates::has_consent() );

		$this->assertFalse( $this->call( 'apb_template_consent', [ 'allow' => '0' ] )['data']['granted'] );
		$this->assertFalse( APB\Templates\Templates::has_consent() );
		$this->assertSame( [], $this->requests, 'Connecting sends nothing by itself' );
	}

	/**
	 * Once connected, the request names the plugin, not the site, and a Pro template's
	 * markup is not passed on to the editor.
	 */
	public function test_connected_requests() {
		APB\Options::updateOptions( [ APB\Templates\Templates::CONSENT_KEY => true ] );

		$answer = $this->call(
			'apb_templates',
			[
				'type'     => 'patterns',
				'category' => 'all',
				'search'   => 'news & blog,grid',
			]
		);

		$this->assertTrue( $answer['success'] );
		$this->assertCount( 1, $this->requests );

		list( $url, $args ) = $this->requests[0];
		$this->assertStringStartsWith( 'https://templates.bplugins.com/wp-json/gutenberg-templates/v1/blocks?', $url );
		$this->assertStringContainsString( 'keywords=news%20%26%20blog%2Cgrid', $url, 'The search is encoded, not pasted into the URL' );
		$this->assertStringStartsWith( 'AdvancedPostBlock/', $args['user-agent'] );
		$this->assertStringNotContainsString( 'example.org', $args['user-agent'] . $url, 'The site URL is not sent' );

		$templates = $answer['data']['patterns'];
		$this->assertArrayHasKey( 'original_content', $templates[0], 'A free template can be imported' );
		$this->assertArrayNotHasKey( 'original_content', $templates[1], 'A Pro template is only listed' );
		$this->assertSame( 'Pro one', $templates[1]['title'] );
		$this->assertSame( [ 1, 2 ], array_column( $templates, 'ID' ), 'A template with a Custom HTML block is left out' );
	}

	/**
	 * Each user has their own favourites, in their own user meta, whatever prefix is posted: one
	 * user can't change another's. A user with none yet starts from the old site-wide list.
	 */
	public function test_favorites_belong_to_each_user() {
		update_option( APB\Templates\Templates::FAVORITES_OPTION, [ 'patterns' => [ 3 ], 'pages' => [] ] );

		$first = get_current_user_id();
		$this->assertSame( [ 3 ], $this->call( 'apb_template_favorites' )['data']['patterns'], 'Starts from the old site-wide list' );

		$answer = $this->call(
			'apb_template_favorites',
			[
				'prefix'    => 'other_plugin',
				'favorites' => wp_json_encode(
					[
						'patterns' => [ 5, '7', 5, 'x' ],
						'pages'    => [],
					]
				),
			]
		);

		$this->assertSame( [ 5, 7, 0 ], $answer['data']['patterns'] );
		$this->assertSame( [ 5, 7, 0 ], get_user_meta( $first, APB\Templates\Templates::FAVORITES_META, true )['patterns'] );
		$this->assertSame( [ 3 ], get_option( APB\Templates\Templates::FAVORITES_OPTION )['patterns'], 'The site-wide list is not changed' );
		$this->assertFalse( get_option( 'other_pluginFavoritesTemplates' ) );

		// Another editor saving their own list leaves the first user's alone.
		$this->_setRole( 'editor' );
		$this->assertNotSame( $first, get_current_user_id() );
		$this->call( 'apb_template_favorites', [ 'favorites' => wp_json_encode( [ 'patterns' => [ 9 ] ] ) ] );

		$this->assertSame( [ 5, 7, 0 ], get_user_meta( $first, APB\Templates\Templates::FAVORITES_META, true )['patterns'] );
		$this->assertSame( [ 9 ], get_user_meta( get_current_user_id(), APB\Templates\Templates::FAVORITES_META, true )['patterns'] );
	}

	/**
	 * An import only reports the template's ID: markup posted with it is never read or sent back.
	 */
	public function test_import_does_not_echo_posted_markup() {
		$answer = $this->call(
			'apb_template_import',
			[
				'id'               => 1,
				'original_content' => '<script>alert(1)</script>',
			]
		);

		$this->assertTrue( $answer['success'] );
		$this->assertArrayNotHasKey( 'data', $answer );
		$this->assertStringNotContainsString( 'script', $this->_last_response );
	}

	/**
	 * Calls the private template check.
	 *
	 * @param string $content Template markup.
	 * @return bool
	 */
	private function isSafe( $content ) {
		$method = new ReflectionMethod( APB\Templates\Templates::class, 'is_safe_template' );
		$method->setAccessible( true );

		return $method->invoke( null, $content );
	}

	/**
	 * The settings of the plugin's block may hold no markup, except icons the plugin's SVG cleaner
	 * keeps as they are. The check runs on the markup as the library modal inserts it.
	 */
	public function test_block_settings_with_markup_are_refused() {
		// Serialized the way WordPress (and so the library) saves block settings: " < > & as \u00XX.
		$block = function ( $attrs ) {
			return '<!-- wp:ap-block/posts ' . serialize_block_attributes( $attrs ) . ' /-->';
		};
		$icon = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 640 640'><path d='M598.6 297.4L598.7 297.3z' /></svg>";

		$this->assertTrue( $this->isSafe( $block( [ 'layout' => 'grid', 'readMoreLabel' => 'Read more', 'titleTypo' => [ 'googleFontLink' => 'https://fonts.googleapis.com/css2?family=Roboto&display=swap' ] ] ) ) );
		$this->assertTrue( $this->isSafe( $block( [ 'readMore' => [ 'icon' => $icon ] ] ) ), 'A clean SVG icon, as the library ships them' );
		$this->assertTrue( $this->isSafe( $block( [ 'accordion' => [ 'indicatorIconUp' => str_replace( "'", '"', $icon ) ] ] ) ) );
		$this->assertTrue( $this->isSafe( $block( [ 'metaCategoryIcon' => ' ' ] ) ) );

		$this->assertFalse( $this->isSafe( $block( [ 'readMoreLabel' => '<img src=x onerror=alert(1)>' ] ) ) );
		$this->assertFalse( $this->isSafe( $block( [ 'readMoreLabel' => '&lt;img src=x onerror=alert(1)&gt;' ] ) ) );
		$this->assertFalse( $this->isSafe( $block( [ 'readMoreLabel' => '&#60;img src=x onerror=alert(1)>' ] ) ) );
		$this->assertFalse( $this->isSafe( $block( [ 'title' => [ 'tag' => '&#x3C;script' ] ] ) ) );
		$this->assertFalse( $this->isSafe( $block( [ 'frontendFilter' => [ 'items' => [ [ 'label' => '<b>x</b>' ] ] ] ] ) ), 'Nested settings too' );
		$this->assertFalse( $this->isSafe( $block( [ 'readMore' => [ 'icon' => str_replace( '<path', "<path onload='alert(1)'", $icon ) ] ] ) ), 'An icon the cleaner changes' );
		$this->assertFalse( $this->isSafe( $block( [ 'readMore' => [ 'icon' => str_replace( '<path', '<path onload="alert(1)"', $icon ) ] ] ) ) );
		$this->assertFalse( $this->isSafe( '<!-- wp:ap-block/posts ' . wp_json_encode( [ 'readMoreLabel' => 'Say "hi"' ] ) . ' /-->' ), 'Its \\" breaks the JSON once the modal rewrites it' );
		$this->assertFalse( $this->isSafe( $block( [ 'readMore' => [ 'icon' => '<img src=x onerror=alert(1)>' ] ] ) ) );
		$this->assertFalse( $this->isSafe( $block( [ 'readMore' => [ 'icon' => 'javascript:alert(1)' ] ] ) ) );
		$this->assertFalse( $this->isSafe( $block( [ 'accordion' => [ 'indicatorIconDown' => $icon . '<!-- x -->' ] ] ) ) );
		$this->assertFalse( $this->isSafe( $block( [ 'readMoreIcon' => $icon ] ) ), 'Only the icon settings may hold an SVG' );

		// Invalid JSON for WordPress, but the library modal turns \" into " before it parses.
		$this->assertFalse( $this->isSafe( '<!-- wp:ap-block/posts {"a":\"\u003cimg src=x onerror=alert(1)\u003e\"} /-->' ) );
		$this->assertFalse( $this->isSafe( '<!-- wp:ap-block/posts {"layout":"grid",} /-->' ), 'Settings WordPress cannot decode' );
		$this->assertTrue( $this->isSafe( '<!-- wp:ap-block/posts /-->' ), 'No settings at all is fine' );
	}

	/**
	 * An icon with an attribute that loads a file without a literal url( (CSS escapes,
	 * image-set()) is changed by the cleaner, so a template with it is refused.
	 */
	public function test_icons_that_load_files_are_refused() {
		$block = function ( $attrs ) {
			return '<!-- wp:ap-block/posts ' . serialize_block_attributes( $attrs ) . ' /-->';
		};

		foreach ( FunctionsTest::remotePayloads() as $attribute ) {
			$icon = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 10 10'><rect width='10' height='10' $attribute /></svg>";

			$this->assertFalse( $this->isSafe( $block( [ 'readMore' => [ 'icon' => $icon ] ] ) ), $attribute );
			$this->assertFalse( $this->isSafe( $block( [ 'accordion' => [ 'indicatorIconUp' => $icon ] ] ) ), $attribute );
		}

		$fragment = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 10 10'><defs><clipPath id='c'><rect width='5' height='5' /></clipPath></defs><path d='M0 0h10v10H0z' clip-path='url(#c)' transform='rotate(45 5 5)' /></svg>";
		$this->assertTrue( $this->isSafe( $block( [ 'readMore' => [ 'icon' => $fragment ] ] ) ), 'A url(#id) reference stays' );
	}
}
