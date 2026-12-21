<?php
/**
 * Block values that reach CSS: only plain lengths get through.
 *
 * @package APB
 */

/**
 * A contributor saves block attributes, so none of them may add CSS rules to the page.
 */
class CssValuesTest extends WP_UnitTestCase {

	/**
	 * Lengths pass; anything that could add CSS falls back.
	 */
	public function test_css_length() {
		$this->assertSame( '350px', APB\Functions::cssLength( '350px' ) );
		$this->assertSame( '2.5rem', APB\Functions::cssLength( ' 2.5rem ' ) );
		$this->assertSame( '80%', APB\Functions::cssLength( '80%' ) );
		$this->assertSame( '12px', APB\Functions::cssLength( 12 ) );

		$this->assertSame( '350px', APB\Functions::cssLength( '1px}body{display:none}', '350px' ) );
		$this->assertSame( '', APB\Functions::cssLength( '10px; position:fixed' ) );
		$this->assertSame( '', APB\Functions::cssLength( 'url(https://example.com/x.gif)' ) );
		$this->assertSame( '', APB\Functions::cssLength( [ 'desktop' => '10px' ] ) );
	}

	/**
	 * The slider skeleton and the accordion width printed by PHP can't carry injected CSS.
	 */
	public function test_loading_placeholder_rejects_injected_css() {
		$slider = APB\Posts::loadingPlaceholder(
			[
				'layout'       => 'slider',
				'sliderHeight' => '1px}body{display:none}',
			],
			'apb'
		);

		$this->assertStringNotContainsString( 'display:none', $slider );
		$this->assertSame( 2, substr_count( $slider, 'style="min-height:350px"' ), 'Each skeleton article carries the height' );
		$this->assertStringNotContainsString( '<style', $slider, 'The height sits on each skeleton article, not in a <style> tag' );

		$accordion = APB\Posts::loadingPlaceholder(
			[
				'layout'    => 'accordion',
				'accordion' => [ 'maxWidth' => [ 'desktop' => '500px;position:fixed' ] ],
			],
			'apb'
		);

		$this->assertStringNotContainsString( 'position:fixed', $accordion );
		$this->assertStringNotContainsString( 'max-width', $accordion );
	}
}
