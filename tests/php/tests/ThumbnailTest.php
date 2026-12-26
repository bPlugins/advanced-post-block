<?php
/**
 * Featured image data sent to the browser.
 *
 * @package APB
 */

use APB\Functions;

/**
 * Functions::arrangedPosts() sends each post's image with its width, height and a srcset that stops
 * at the block's image size, so the browser can download a right-sized file.
 */
class ThumbnailTest extends WP_UnitTestCase {

	/**
	 * A post with a 2000 x 1000 featured image and core's sizes, as an upload would leave them. The
	 * files do not need to exist: the sizes come from the attachment metadata.
	 *
	 * @return WP_Post
	 */
	private function postWithImage() {
		$post = self::factory()->post->create_and_get();
		$imageId = self::factory()->attachment->create_object(
			[
				'file'           => '2026/12/apb-photo.jpg',
				'post_parent'    => $post->ID,
				'post_mime_type' => 'image/jpeg',
			]
		);

		$size = function ( $width, $height ) {
			return [
				'file'      => "apb-photo-{$width}x{$height}.jpg",
				'width'     => $width,
				'height'    => $height,
				'mime-type' => 'image/jpeg',
			];
		};
		wp_update_attachment_metadata(
			$imageId,
			[
				'width'  => 2000,
				'height' => 1000,
				'file'   => '2026/12/apb-photo.jpg',
				'sizes'  => [
					'thumbnail'    => $size( 150, 150 ),
					'medium'       => $size( 300, 150 ),
					'medium_large' => $size( 768, 384 ),
					'large'        => $size( 1024, 512 ),
				],
			]
		);
		update_post_meta( $imageId, '_wp_attachment_image_alt', 'A photo' );
		set_post_thumbnail( $post, $imageId );

		return $post;
	}

	/**
	 * Widths in a srcset, smallest first.
	 *
	 * @param string $srcset srcset attribute value.
	 * @return int[]
	 */
	private function srcsetWidths( $srcset ) {
		preg_match_all( '/ (\d+)w(?:,|$)/', $srcset, $matches );
		$widths = array_map( 'intval', $matches[1] );
		sort( $widths );

		return $widths;
	}

	/**
	 * The chosen size gives its own url, width and height, and a srcset of the same-shaped sizes up to it.
	 */
	public function test_image_sends_size_and_srcset() {
		$thumbnail = Functions::arrangedPosts( [ $this->postWithImage() ], 'post', 'large' )[0]['thumbnail'];

		$this->assertStringEndsWith( 'apb-photo-1024x512.jpg', $thumbnail['url'] );
		$this->assertSame( 'A photo', $thumbnail['alt'] );
		$this->assertSame( 1024, $thumbnail['width'] );
		$this->assertSame( 512, $thumbnail['height'] );

		// The square thumbnail has another shape, and the original is wider than the chosen size.
		$this->assertSame( [ 300, 768, 1024 ], $this->srcsetWidths( $thumbnail['srcset'] ) );
		$this->assertStringContainsString( 'apb-photo-300x150.jpg 300w', $thumbnail['srcset'] );
		$this->assertFalse( has_filter( 'max_srcset_image_width' ), 'The srcset limit must not outlive the call' );
	}

	/**
	 * "full" (the block's default) offers every size, so a narrow card can take a small file.
	 */
	public function test_full_size_offers_every_size() {
		$thumbnail = Functions::arrangedPosts( [ $this->postWithImage() ], 'post', 'full' )[0]['thumbnail'];

		$this->assertStringEndsWith( 'apb-photo.jpg', $thumbnail['url'] );
		$this->assertSame( 2000, $thumbnail['width'] );
		$this->assertSame( 1000, $thumbnail['height'] );
		$this->assertSame( [ 300, 768, 1024, 2000 ], $this->srcsetWidths( $thumbnail['srcset'] ) );
	}

	/**
	 * A small chosen size never lets the browser pick a larger file than today. With only one
	 * candidate left, core gives no srcset at all.
	 */
	public function test_small_size_offers_nothing_larger() {
		$thumbnail = Functions::arrangedPosts( [ $this->postWithImage() ], 'post', 'medium_large' )[0]['thumbnail'];
		$this->assertSame( [ 300, 768 ], $this->srcsetWidths( $thumbnail['srcset'] ) );

		$thumbnail = Functions::arrangedPosts( [ $this->postWithImage() ], 'post', 'medium' )[0]['thumbnail'];
		$this->assertSame( 300, $thumbnail['width'] );
		$this->assertSame( '', $thumbnail['srcset'] );
	}

	/**
	 * A post without a featured image keeps the values the browser already handles (url false, so
	 * the fallback image shows) and gets no size or srcset.
	 */
	public function test_post_without_image_keeps_its_fallback_values() {
		$post = self::factory()->post->create_and_get();

		$thumbnail = Functions::arrangedPosts( [ $post ], 'post', 'large' )[0]['thumbnail'];

		$this->assertSame(
			[
				'url'    => false,
				'alt'    => false,
				'width'  => 0,
				'height' => 0,
				'srcset' => '',
			],
			$thumbnail
		);
	}
}
