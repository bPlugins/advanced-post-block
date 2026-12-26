<?php
/**
 * Plugin bootstrap: constants, version, block category and the plugin-list link.
 *
 * @package APB
 */

/**
 * Loads the plugin the way WordPress does and checks what it hooks in.
 */
class PluginTest extends WP_UnitTestCase {

	/**
	 * The constants every other file relies on.
	 */
	public function test_constants() {
		$this->assertTrue( defined( 'APB_VERSION' ) );
		$this->assertTrue( defined( 'APB_DIR_URL' ) );
		$this->assertTrue( defined( 'APB_DIR_PATH' ) );
		$this->assertTrue( defined( 'APB_OPTIONS_KEY' ) );
		$this->assertFileExists( APB_DIR_PATH . 'plugin.php' );
		$this->assertFileExists( APB_DIR_PATH . 'build/block.json' );
		$this->assertFileExists( APB_DIR_PATH . 'build/render.php' );
	}

	/**
	 * WordPress.org reads the readme, the plugin list reads the header: they must agree.
	 */
	public function test_version_header_matches_readme_stable_tag() {
		$header = get_file_data( APB_DIR_PATH . 'plugin.php', [ 'Version' => 'Version' ] )['Version'];
		$readme = file_get_contents( APB_DIR_PATH . 'readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertSame( 1, preg_match( '/^Stable tag:\s*(\S+)/mi', $readme, $m ) );
		$this->assertSame( $m[1], $header );
	}

	/**
	 * The block's own inserter category comes after the core categories.
	 */
	public function test_block_category() {
		$categories = apply_filters( 'block_categories_all', [ [ 'slug' => 'text', 'title' => 'Text' ], [ 'slug' => 'media', 'title' => 'Media' ] ], null );

		$this->assertSame( [ 'text', 'media' ], array_slice( array_column( $categories, 'slug' ), 0, 2 ), 'Core categories stay on top' );
		$this->assertSame( 'APBlock', end( $categories )['slug'] );
	}

	/**
	 * The Freemius SDK path has no double slash.
	 */
	public function test_sdk_path_has_no_double_slash() {
		$source = file_get_contents( APB_DIR_PATH . 'includes/fs.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the plugin's own file.

		$this->assertStringNotContainsString( "'/vendor/", $source );
		$this->assertStringContainsString( "APB_DIR_PATH . 'vendor/freemius/start.php'", $source );
	}

	/**
	 * "Help & Demos" is added to this plugin's row only.
	 */
	public function test_plugin_action_link() {
		$basename = plugin_basename( APB_DIR_PATH . 'plugin.php' );
		$links    = apply_filters( 'plugin_action_links', [], $basename );

		$this->assertArrayHasKey( 'help-and-demos', $links );
		$this->assertStringContainsString( 'page=advanced-post-block', $links['help-and-demos'] );
		$this->assertSame( [], apply_filters( 'plugin_action_links', [], 'other/other.php' ), 'Only this plugin gets the link' );
	}

	/**
	 * The layout libraries are registered under the plugin's own names, also when another plugin
	 * registered a script named "easyTicker" (the name this plugin used before 2.7.0).
	 */
	public function test_libraries_register_beside_another_easy_ticker() {
		foreach ( [ 'apb-easy-ticker', 'apb-swiper', 'apb-masonry' ] as $handle ) {
			wp_deregister_script( $handle );
		}
		wp_deregister_style( 'apb-swiper' );
		wp_register_script( 'easyTicker', 'https://example.org/other-plugin/easy-ticker.js', [], '3.2.1', true );

		APBPlugin::registerLibraries();

		foreach ( [ 'apb-easy-ticker', 'apb-swiper', 'apb-masonry' ] as $handle ) {
			$this->assertTrue( wp_script_is( $handle, 'registered' ), $handle );
		}
		$this->assertTrue( wp_style_is( 'apb-swiper', 'registered' ) );
		$this->assertStringContainsString( 'other-plugin', wp_scripts()->registered['easyTicker']->src, "The other plugin's script is left alone" );
		$this->assertStringContainsString( 'apb-easy-ticker', file_get_contents( APB_DIR_PATH . 'build/block.json' ) );

		wp_deregister_script( 'easyTicker' );
	}
}
