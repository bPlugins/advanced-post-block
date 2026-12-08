<?php
/**
 * Google Fonts: off by default, and only an administrator can turn them on.
 *
 * @package APB
 */

/**
 * A font chosen in the block must not reach Google until an administrator allowed it.
 */
class GoogleFontsTest extends WP_Ajax_UnitTestCase {

	/**
	 * Starts from a site that never saved the plugin's options.
	 */
	public function set_up() {
		parent::set_up();

		delete_option( APB_OPTIONS_KEY );

		// WordPress checks for updates on admin_init, which every AJAX call fires.
		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );
	}

	/**
	 * Calls the save handler and returns its JSON response.
	 *
	 * @param bool $enabled The value to save.
	 * @return array|null
	 */
	private function save( $enabled ) {
		$_POST = [
			'nonce'   => wp_create_nonce( 'apbSaveGoogleFonts' ),
			'enabled' => $enabled ? 'true' : 'false',
		];
		$this->_last_response = '';

		try {
			$this->_handleAjax( 'apbSaveGoogleFonts' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return json_decode( $this->_last_response, true );
	}

	/**
	 * The inline code printed before a block script.
	 *
	 * @param string $handle Script handle.
	 * @return string
	 */
	private function before( $handle ) {
		return implode( "\n", (array) wp_scripts()->get_data( $handle, 'before' ) );
	}

	/**
	 * Re-runs the plugin's init, as the next page load would.
	 */
	private function reinit() {
		unregister_block_type( 'ap-block/posts' );
		$plugin = new APBPlugin();
		$plugin->onInit();
		$plugin->enqueueBlockEditorAssets();
	}

	/**
	 * Nothing tells the scripts to load Google Fonts on a new site.
	 */
	public function test_off_by_default() {
		$this->assertFalse( APB\Options::googleFonts() );

		$this->reinit();

		$this->assertStringContainsString( 'const apbgooglefonts = false;', $this->before( 'ap-block-posts-view-script' ) );
		$this->assertStringContainsString( 'const apbgooglefonts = false;', $this->before( 'ap-block-posts-editor-script' ) );
	}

	/**
	 * An editor cannot turn them on; an administrator can, and the scripts are told so.
	 */
	public function test_only_an_administrator_turns_them_on() {
		$this->_setRole( 'editor' );
		$response = $this->save( true );

		$this->assertFalse( $response['success'] );
		$this->assertFalse( APB\Options::googleFonts() );

		$this->_setRole( 'administrator' );
		$response = $this->save( true );

		$this->assertTrue( $response['success'] );
		$this->assertTrue( $response['data']['enabled'] );
		$this->assertTrue( APB\Options::googleFonts() );

		$this->reinit();

		$this->assertStringContainsString( 'const apbgooglefonts = true;', $this->before( 'ap-block-posts-view-script' ) );
		$this->assertStringContainsString( 'const apbgooglefonts = true;', $this->before( 'ap-block-posts-editor-script' ) );
	}

	/**
	 * Saving the setting keeps the plugin's other options.
	 */
	public function test_other_options_are_kept() {
		update_option( APB_OPTIONS_KEY, [ 'delete_data_on_uninstall' => true ] );

		$this->_setRole( 'administrator' );
		$this->save( true );
		$this->save( false );

		$options = get_option( APB_OPTIONS_KEY );
		$this->assertTrue( $options['delete_data_on_uninstall'] );
		$this->assertFalse( $options['google_fonts'] );
	}
}
