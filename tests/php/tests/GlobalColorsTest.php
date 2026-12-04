<?php
/**
 * Plugin colours: the palette kept inside the plugin's options.
 *
 * @package APB
 */

/**
 * The palette is stored as data, validated on the way in, and printed as CSS variables.
 * Blocks save a reference to a variable, so nothing here may let other text into the CSS.
 */
class GlobalColorsTest extends WP_UnitTestCase {

	/**
	 * Starts every test without a saved palette.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( APB\GlobalColors::OPTION );
	}

	/**
	 * Sends a palette to the settings route.
	 *
	 * @param mixed $palette Palette.
	 * @return WP_REST_Response
	 */
	private function save( $palette ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( [ APB\GlobalColors::OPTION => [ APB\GlobalColors::KEY => $palette ] ] ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * A new site gets the default palette, with every role present.
	 */
	public function test_defaults_when_nothing_is_saved() {
		$palette = APB\GlobalColors::get();

		$this->assertSame( APB\GlobalColors::ROLES, $palette['colors'] );
		$this->assertSame( [], $palette['custom'] );
		$this->assertCount( 8, $palette['colors'] );
		$this->assertStringStartsWith( ':root{--apb-color-primary:#3b4bdb;', APB\GlobalColors::css() );
		$this->assertStringContainsString( '--apb-color-on-primary:#ffffff;', APB\GlobalColors::css() );
	}

	/**
	 * Only hex, rgb(a) and hsl(a) colours are accepted.
	 */
	public function test_color_grammar() {
		foreach ( [ '#fff', '#FFFF', '#3b4bdb', '#3b4bdb80', 'rgb(1, 2, 3)', 'rgba(1,2,3,0.5)', 'hsl(210, 50%, 40%)', 'hsla(210,50%,40%,0.5)' ] as $valid ) {
			$this->assertNotSame( '', APB\GlobalColors::color( $valid ), "$valid is a colour" );
		}

		$this->assertSame( '#3b4bdb', APB\GlobalColors::color( ' #3B4BDB ' ), 'Trimmed and lower-cased' );
		$this->assertSame( 'rgba(1,2,3,0.5)', APB\GlobalColors::color( 'rgba(1, 2, 3, 0.5)' ), 'Spaces removed' );

		foreach ( [ '', 'red', '#12', '#zzzzzz', 'var(--x)', 'url(x)', '#fff;}body{display:none', 'rgb(1,2,3);color:red', 'expression(alert(1))', '</style><script>', [ '#fff' ], null, 12 ] as $invalid ) {
			$this->assertSame( '', APB\GlobalColors::color( $invalid ) );
		}
	}

	/**
	 * A missing or invalid role falls back to its default; unknown keys are dropped.
	 */
	public function test_sanitize_keeps_every_role() {
		$clean = APB\GlobalColors::sanitize(
			[
				'colors' => [
					'primary'   => '#FF0000',
					'secondary' => 'not a colour',
					'evil'      => '#000000',
				],
				'extra'  => 'x',
			]
		);

		$this->assertSame( [ 'colors', 'custom', 'palettes' ], array_keys( $clean ) );
		$this->assertSame( array_keys( APB\GlobalColors::ROLES ), array_keys( $clean['colors'] ) );
		$this->assertSame( '#ff0000', $clean['colors']['primary'] );
		$this->assertSame( APB\GlobalColors::ROLES['secondary'], $clean['colors']['secondary'] );

		$this->assertSame( APB\GlobalColors::defaults(), APB\GlobalColors::sanitize( 'not an array' ) );
	}

	/**
	 * Custom colours are stored only when a Pro plugin unlocks them.
	 */
	public function test_custom_colors_need_premium() {
		$custom = [
			[
				'slug'  => 'brand-pink',
				'name'  => 'Brand Pink',
				'color' => '#e0457b',
			],
		];

		add_filter( 'apb_global_colors_premium', '__return_false', 99 );
		$this->assertSame( [], APB\GlobalColors::sanitize( [ 'custom' => $custom ] )['custom'], 'Dropped without Pro' );

		add_filter( 'apb_global_colors_premium', '__return_true', 100 );
		APB\GlobalColors::save( [ 'custom' => $custom ] );
		$this->assertSame( $custom, APB\GlobalColors::get()['custom'] );
		$this->assertStringContainsString( '--apb-color-brand-pink:#e0457b;', APB\GlobalColors::css() );

		// Without Pro the saved list stays as it is, so a lapsed licence does not delete colours in use.
		remove_filter( 'apb_global_colors_premium', '__return_true', 100 );
		APB\GlobalColors::save( [ 'colors' => [ 'primary' => '#000000' ] ] );
		$this->assertSame( $custom, APB\GlobalColors::get()['custom'] );
		$this->assertSame( '#000000', APB\GlobalColors::get()['colors']['primary'] );
	}

	/**
	 * Saved palettes are stored only with Pro, and a lapsed licence keeps the ones already saved.
	 */
	public function test_saved_palettes_need_premium() {
		$palettes = [
			[
				'slug'   => 'brand',
				'name'   => 'Brand',
				'colors' => array_merge( APB\GlobalColors::ROLES, [ 'primary' => '#e0457b' ] ),
			],
		];

		add_filter( 'apb_global_colors_premium', '__return_false', 99 );
		$this->assertSame( [], APB\GlobalColors::sanitize( [ 'palettes' => $palettes ] )['palettes'], 'Dropped without Pro' );

		add_filter( 'apb_global_colors_premium', '__return_true', 100 );
		// An administrator saves them through the settings route, as the panel does.
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertSame( 200, $this->save( [ 'palettes' => $palettes ] )->get_status() );
		$this->assertSame( $palettes, APB\GlobalColors::get()['palettes'] );
		$this->assertStringNotContainsString( '#e0457b', APB\GlobalColors::css(), 'A saved palette is not printed until it is applied' );

		remove_filter( 'apb_global_colors_premium', '__return_true', 100 );
		APB\GlobalColors::save( [ 'colors' => [ 'primary' => '#000000' ] ] );
		$this->assertSame( $palettes, APB\GlobalColors::get()['palettes'], 'Kept without Pro' );
	}

	/**
	 * A saved palette gets a unique safe slug, a plain-text name and a valid colour for every role.
	 */
	public function test_saved_palette_rules() {
		add_filter( 'apb_global_colors_premium', '__return_true', 100 );

		$clean = APB\GlobalColors::sanitize(
			[
				'palettes' => [
					[
						'slug'   => 'My Brand!',
						'name'   => '<b>My</b> Brand',
						'colors' => [
							'primary' => '#E0457B',
							'text'    => 'red;}body{display:none',
							'evil'    => '#000000',
						],
					],
					[
						'slug'   => 'my-brand',
						'name'   => 'Same slug again',
						'colors' => [ 'primary' => '#111111' ],
					],
					[
						'slug' => 'no-colors',
						'name' => 'No colours',
					],
					'not an array',
				],
			]
		)['palettes'];

		$this->assertCount( 1, $clean );
		$this->assertSame( 'my-brand', $clean[0]['slug'] );
		$this->assertSame( 'My Brand', $clean[0]['name'] );
		$this->assertSame( array_keys( APB\GlobalColors::ROLES ), array_keys( $clean[0]['colors'] ) );
		$this->assertSame( '#e0457b', $clean[0]['colors']['primary'] );
		$this->assertSame( APB\GlobalColors::ROLES['text'], $clean[0]['colors']['text'], 'Invalid colour replaced by the default' );

		$many = array_map(
			function ( $i ) {
				return [
					'slug'   => "p$i",
					'name'   => "P$i",
					'colors' => APB\GlobalColors::ROLES,
				];
			},
			range( 1, APB\GlobalColors::MAX_PALETTES + 5 )
		);
		$this->assertCount( APB\GlobalColors::MAX_PALETTES, APB\GlobalColors::sanitize( [ 'palettes' => $many ] )['palettes'] );
	}

	/**
	 * A custom colour cannot replace a role, repeat a slug, or carry anything but a colour.
	 */
	public function test_custom_color_rules() {
		add_filter( 'apb_global_colors_premium', '__return_true', 100 );

		$clean = APB\GlobalColors::sanitize(
			[
				'custom' => [
					[
						'slug'  => 'primary',
						'name'  => 'Tries to replace a role',
						'color' => '#000000',
					],
					[
						'slug'  => 'Brand Pink!',
						'name'  => '<b>Brand</b> Pink',
						'color' => '#E0457B',
					],
					[
						'slug'  => 'brand-pink',
						'name'  => 'Same slug again',
						'color' => '#111111',
					],
					[
						'slug'  => 'broken',
						'name'  => 'Broken',
						'color' => 'red;}body{display:none',
					],
					'not an array',
				],
			]
		)['custom'];

		$this->assertSame(
			[
				[
					'slug'  => 'brand-pink',
					'name'  => 'Brand Pink',
					'color' => '#e0457b',
				],
			],
			$clean
		);

		$many = [];
		for ( $i = 0; $i < APB\GlobalColors::MAX_CUSTOM + 10; $i++ ) {
			$many[] = [
				'slug'  => "c-$i",
				'name'  => "C $i",
				'color' => '#123456',
			];
		}
		$this->assertCount( APB\GlobalColors::MAX_CUSTOM, APB\GlobalColors::sanitize( [ 'custom' => $many ] )['custom'] );
	}

	/**
	 * Whatever is in the database, the printed CSS holds declarations only.
	 */
	public function test_css_is_built_from_validated_values() {
		add_filter( 'apb_global_colors_premium', '__return_true', 100 );

		// Written straight to the database, past the sanitize callback.
		global $wpdb;
		$wpdb->insert(
			$wpdb->options,
			[
				'option_name'  => APB\GlobalColors::OPTION,
				'option_value' => maybe_serialize(
					[
						APB\GlobalColors::KEY => [
							'colors' => [ 'primary' => '#fff}</style><script>alert(1)</script>' ],
							'custom' => [
								[
									'slug'  => 'x}body{color:red',
									'name'  => 'x',
									'color' => '#000000',
								],
							],
						],
					]
				),
			]
		);
		wp_cache_delete( APB\GlobalColors::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		$css = APB\GlobalColors::css();

		$this->assertMatchesRegularExpression( '/^:root\{(?:--apb-color-[a-z0-9-]+:[#a-z0-9(),.%]+;)+\}$/', $css );
		$this->assertStringContainsString( '--apb-color-primary:' . APB\GlobalColors::ROLES['primary'] . ';', $css );
		$this->assertStringContainsString( '--apb-color-x-body-color-red:#000000;', $css );
	}

	/**
	 * Only an administrator can save the palette.
	 */
	public function test_saving_needs_manage_options() {
		$palette = [ 'colors' => [ 'primary' => '#ff0000' ] ];

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertSame( 403, $this->save( $palette )->get_status() );
		$this->assertFalse( APB\GlobalColors::isSaved() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$response = $this->save( $palette );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '#ff0000', $response->get_data()[ APB\GlobalColors::OPTION ][ APB\GlobalColors::KEY ]['colors']['primary'] );
		$this->assertSame( '#ff0000', APB\GlobalColors::get()['colors']['primary'] );
		$this->assertCount( 8, get_option( APB\GlobalColors::OPTION )[ APB\GlobalColors::KEY ]['colors'], 'Every role is stored' );

		// A property the schema does not know is refused, not stored.
		$this->assertSame( 400, $this->save( [ 'css' => 'body{display:none}' ] )->get_status() );
	}

	/**
	 * Until an administrator saves a palette nothing is printed, so every default colour
	 * keeps its fallback: updating the plugin does not repaint a site.
	 */
	public function test_nothing_is_printed_until_a_palette_is_saved() {
		$this->assertFalse( APB\GlobalColors::isSaved() );

		wp_deregister_style( APB\GlobalColors::HANDLE );
		do_action( 'enqueue_block_assets' );

		$this->assertTrue( wp_style_is( APB\GlobalColors::HANDLE, 'enqueued' ), 'The handle is there for the editor to fill' );
		$this->assertFalse( wp_styles()->get_data( APB\GlobalColors::HANDLE, 'after' ) );

		wp_dequeue_style( APB\GlobalColors::HANDLE );
		wp_deregister_style( APB\GlobalColors::HANDLE );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertSame( 200, $this->save( APB\GlobalColors::defaults() )->get_status() );

		$this->assertTrue( APB\GlobalColors::isSaved(), 'Saving the default palette as it is counts as saving' );
		do_action( 'enqueue_block_assets' );
		$this->assertStringContainsString( '--apb-color-primary:#3b4bdb;', wp_styles()->get_data( APB\GlobalColors::HANDLE, 'after' )[0] );
	}

	/**
	 * The palette is one key of the plugin's options: saving or removing it leaves the other
	 * options alone, and the settings route cannot change them.
	 */
	public function test_palette_lives_inside_the_plugin_options() {
		update_option( APB\GlobalColors::OPTION, [ 'delete_data_on_uninstall' => true ] );
		$this->assertFalse( APB\GlobalColors::isSaved(), 'Other options are not a palette' );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertSame( 200, $this->save( [ 'colors' => [ 'primary' => '#ff0000' ] ] )->get_status() );

		$options = get_option( APB\GlobalColors::OPTION );
		$this->assertTrue( $options['delete_data_on_uninstall'], 'The other options are kept' );
		$this->assertSame( '#ff0000', $options[ APB\GlobalColors::KEY ]['colors']['primary'] );
		$this->assertTrue( APB\Options::getOptions()['delete_data_on_uninstall'] );

		// The settings route only writes the palette, whatever else is sent.
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( [ APB\GlobalColors::OPTION => [ 'delete_data_on_uninstall' => false ] ] ) );
		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertTrue( get_option( APB\GlobalColors::OPTION )['delete_data_on_uninstall'], 'Not writable through the settings route' );
		$this->assertTrue( APB\GlobalColors::isSaved() );

		// The plugin's own options code keeps the palette.
		APB\Options::updateOptions( [ 'delete_data_on_uninstall' => false ] );
		$this->assertSame( '#ff0000', APB\GlobalColors::get()['colors']['primary'] );

		// A palette written without save() is still validated.
		update_option( APB\GlobalColors::OPTION, [ APB\GlobalColors::KEY => [ 'colors' => [ 'primary' => 'red;}body{display:none' ] ] ] );
		$this->assertSame( APB\GlobalColors::ROLES['primary'], get_option( APB\GlobalColors::OPTION )[ APB\GlobalColors::KEY ]['colors']['primary'] );

		// null removes the palette and nothing else.
		APB\Options::updateOptions( [ 'delete_data_on_uninstall' => true ] );
		$this->assertSame( 200, $this->save( null )->get_status() );
		$this->assertFalse( APB\GlobalColors::isSaved() );
		$this->assertSame( [ 'delete_data_on_uninstall' => true ], get_option( APB\GlobalColors::OPTION ) );
	}

	/**
	 * The variables are printed once, wherever blocks are.
	 */
	public function test_style_is_enqueued_once() {
		APB\GlobalColors::save( APB\GlobalColors::defaults() );
		wp_deregister_style( APB\GlobalColors::HANDLE );
		do_action( 'enqueue_block_assets' );
		APB\GlobalColors::enqueueStyle();

		$this->assertTrue( wp_style_is( APB\GlobalColors::HANDLE, 'enqueued' ) );
		$inline = wp_styles()->get_data( APB\GlobalColors::HANDLE, 'after' );
		$this->assertCount( 1, $inline, 'A second plugin calling in does not print it again' );
		$this->assertStringContainsString( '--apb-color-primary:', $inline[0] );
	}
}
