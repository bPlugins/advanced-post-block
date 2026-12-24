<?php
namespace APB;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Functions class
 * Contains helper functions for data sanitization, content filtering, and post arrangement.
 *
 * @package APB
 */
class Functions {

	/**
	 * Recursively sanitizes an array of data.
	 *
	 * @param array $array The array to sanitize.
	 * @return array|false The sanitized array, or false if input is not an array.
	 */
	public static function sanitize_array( $array ) {
		if ( ! is_array( $array ) ) {
			return false;
		}

		foreach ( $array as $key => $value ) {
			if ( is_array( $value ) ) {
				$array[ $key ] = self::sanitize_array( $value );
			} elseif ( is_bool( $value ) || null === $value ) {
				// JSON bodies carry real booleans; sanitize_text_field() would turn true into "1".
				$array[ $key ] = $value;
			} elseif ( 'true' === $value ) {
				$array[ $key ] = true;
			} elseif ( 'false' === $value ) {
				$array[ $key ] = false;
			} elseif ( is_numeric( $value ) ) {
				$array[ $key ] = $value + 0; // preserves int/float type
			} else {
				$array[ $key ] = sanitize_text_field( $value );
			}
		}
		return $array;
	}

	/**
	 * A CSS length such as 350px, 2.5rem or 80%, or the fallback. Block attributes reach CSS through
	 * this, so a saved value can never add declarations or rules to the page.
	 *
	 * @param mixed  $value    The saved value.
	 * @param string $fallback What to use when the value is not a plain length.
	 * @return string
	 */
	public static function cssLength( $value, $fallback = '' ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = $value . 'px';
		}

		if ( is_string( $value ) && preg_match( '/^(?:\d+(?:\.\d+)?|\.\d+)(?:px|em|rem|%|vh|vw|vmin|vmax|ch|ex)$/D', trim( $value ) ) ) {
			return trim( $value );
		}

		return $fallback;
	}

	/**
	 * The block attributes without the Google Fonts link a typography setting stores. The link is
	 * worked out again in the browser, and only while Google Fonts are on, so the page doesn't
	 * need to carry it.
	 *
	 * @param mixed $data Attributes, or part of them.
	 * @return mixed
	 */
	public static function withoutFontLinks( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		unset( $data['googleFontLink'] );

		return array_map( [ self::class, 'withoutFontLinks' ], $data );
	}

	/**
	 * Filters an array to include only numeric values (IDs).
	 *
	 * @param array $array The array to filter. Anything else (a request can send a single value) gives an empty array.
	 * @return array The filtered array containing only numeric IDs.
	 */
	public static function filterNaN( $array ) {
		if ( ! is_array( $array ) ) {
			return [];
		}

		return array_filter(
			$array,
			function ( $id ) {
				return $id && is_numeric( $id );
			}
		);
	}

	/**
	 * Calculates the word count of a string after stripping HTML tags.
	 *
	 * @param string $content The content to count words in.
	 * @return int The word count.
	 */
	public static function wordCount( $content ) {
		return $content ? count(
			preg_split(
				'/[\s]+/',
				preg_replace( '/(<([^>]+)>)/i', '', $content )
			)
		) : 0;
	}

	/**
	 * Filters content to allow only specific HTML tags and returns plain text.
	 *
	 * @param string $rawContent The raw HTML content.
	 * @return string The filtered content.
	 */
	public static function applyContentFilter( $rawContent ) {
		$textAllowedHTML = [
			'a' => [
				'href' => [],
				'title' => [],
			],
			'br' => [],
			'em' => [],
			'strong' => [],
		];
		$innerAllowedHTML = array_merge( [ 'span' => [ $textAllowedHTML ] ], $textAllowedHTML );
		$allowedHTML = array_merge( [ 'p' => [ $innerAllowedHTML ] ], $innerAllowedHTML );
		$content = wp_kses( $rawContent, $allowedHTML );
		$plainText = trim( wp_strip_all_tags( $content ?? '' ) );

		return $plainText; // Custom filter is available in the premium version.
	}

	/**
	 * Arranges raw WP_Post objects into a structured array for frontend/editor use.
	 *
	 * @param array  $posts          Array of WP_Post objects.
	 * @param string $postType       The post type slug.
	 * @param string $fImgSize       Featured image size.
	 * @param string $excerptFrom    Where to pull the excerpt from ('excerpt', 'content').
	 * @param int    $excerptLength  Length of the excerpt.
	 * @return array	The arranged posts data.
	 */
	public static function arrangedPosts( $posts, $postType, $fImgSize = 'full', $excerptFrom = 'excerpt', $excerptLength = 25 ) {
		$arranged = [];

		$excerptLength = (int) $excerptLength;

		// Only taxonomies visitors can browse: a private taxonomy's terms stay out of the post data.
		$taxOfPostType = array_filter( array_diff( get_object_taxonomies( $postType ), array( 'post_format', 'category' ) ), 'is_taxonomy_viewable' );

		foreach ( $posts as $post ) {
			$id = $post->ID;
			$content = preg_replace( '/(<([^>]+)>)/i', '', $post->post_content );
			$contentWords = self::wordCount( $content );

			$thumbnail = [
				'url' => get_the_post_thumbnail_url( $post, $fImgSize ),
				'alt' => get_post_meta( get_post_thumbnail_id( $id ), '_wp_attachment_image_alt', true ),
			];

			$taxonomies = [];
			foreach ( $taxOfPostType as $key => $slug ) {
				$terms = wp_get_post_terms( $id, $slug );

				$links = '';
				foreach ( $terms as $index => $t ) {
					$link = get_term_link( $t->slug, $slug );

					// A term WordPress can't link to (get_term_link() gave a WP_Error) shows its name without a link.
					if ( is_wp_error( $link ) ) {
						$terms[ $index ]->link = '';
						$links .= esc_html( $t->name );
						continue;
					}

					$terms[ $index ]->link = $link;

					$links .= sprintf( "<a href='%s' rel='%s'>%s</a>", esc_url( $link ), esc_attr( $slug ), esc_html( $t->name ) );
				}
				$taxonomies[ $slug ] = $links;
			}

			// Build excerpt based on source
			if ( 'content' === $excerptFrom ) {
				// Like core's excerpts: shortcodes and dynamic blocks are dropped first, so text a shortcode
				// keeps for members (or any block's server-side output) never shows in the list.
				$content = excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );
				$contentOrExcerptArr = [ 'content' => $excerptLength > -1 ? wp_trim_words( self::applyContentFilter( $content ), $excerptLength + 5, '' ) : self::applyContentFilter( $content ) ];
			} else {
				$contentOrExcerptArr = [ 'excerpt' => self::applyContentFilter( strip_shortcodes( $post->post_excerpt ) ) ];
			}

			$arranged[] = array_merge(
				[
					'id' => $id,
					'link' => get_permalink( $post ),
					'name' => $post->post_name,
					'thumbnail' => $thumbnail,
					'title' => esc_html( $post->post_title ),
					'postMeta' => [], // use get_post_meta( $post->ID ) for the post meta fields
					'author' => [
						'name' => get_the_author_meta( 'display_name', $post->post_author ),
						'link' => get_author_posts_url( $post->post_author ),
					],
					'rawDate' => $post->post_date,
					'date' => get_the_date( 'M j, Y', $id ),
					'dateGMT' => $post->post_date_gmt,
					'modifiedDate' => $post->post_modified,
					'modifiedDateGMT' => $post->post_modified_gmt,
					'commentCount' => $post->comment_count,
					'commentStatus' => $post->comment_status,
					'views' => (int) get_post_meta( $id, 'apb_post_views_count', true ),
					'categories' => [
						'coma' => get_the_category_list( ', ', '', $id ),
						'space' => get_the_category_list( ' ', '', $id ),
					],
					'taxonomies' => $taxonomies,
					'readTime' => [
						'min' => floor( $contentWords / 200 ),
					],
					'status' => $post->post_status,
					// A fact for the status badges (src/utils/badges.js), which are decided in the browser.
					'isSticky' => is_sticky( $id ),
				],
				$contentOrExcerptArr
			);
		}

		return $arranged;
	}

	/**
	 * Strips everything but a safe, static subset of SVG from a string.
	 * No <script>, no SMIL (<animate>, <set>), no event handler attributes,
	 * no <use>/<image>/<foreignObject> references.
	 *
	 * @param mixed $svg Raw SVG markup from a block attribute.
	 * @return string Sanitized SVG markup, or '' if the input is not a string.
	 */
	public static function sanitizeSvg( $svg ) {
		if ( ! is_string( $svg ) || '' === trim( $svg ) ) {
			return '';
		}

		return wp_kses( $svg, self::svgAllowedHtml() );
	}

	/**
	 * The safe, static SVG subset sanitizeSvg() keeps, as a wp_kses() allowlist.
	 *
	 * @return array
	 */
	public static function svgAllowedHtml() {
		$common = [
			'id' => true,
			'class' => true,
			'style' => true,
			'transform' => true,
			'opacity' => true,
			'fill' => true,
			'fill-opacity' => true,
			'fill-rule' => true,
			'stroke' => true,
			'stroke-width' => true,
			'stroke-linecap' => true,
			'stroke-linejoin' => true,
			'stroke-opacity' => true,
			'stroke-dasharray' => true,
			'stroke-dashoffset' => true,
			'd' => true,
			'x' => true,
			'y' => true,
			'cx' => true,
			'cy' => true,
			'r' => true,
			'rx' => true,
			'ry' => true,
			'x1' => true,
			'y1' => true,
			'x2' => true,
			'y2' => true,
			'points' => true,
			'width' => true,
			'height' => true,
			'clip-path' => true,
			'clip-rule' => true,
			'mask' => true,
		];

		// wp_kses lower-cases attribute names, so viewBox must be listed as viewbox.
		$allowed = [
			'svg'            => $common + [
				'xmlns' => true,
				'viewbox' => true,
				'preserveaspectratio' => true,
				'aria-hidden' => true,
				'role' => true,
				'focusable' => true,
				'version' => true,
			],
			'g'              => $common,
			'path'           => $common,
			'rect'           => $common,
			'circle'         => $common,
			'ellipse'        => $common,
			'line'           => $common,
			'polyline'       => $common,
			'polygon'        => $common,
			'defs'           => [],
			'clippath'       => [
				'id' => true,
				'clippathunits' => true,
			],
			'lineargradient' => [
				'id' => true,
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
				'gradientunits' => true,
				'gradienttransform' => true,
			],
			'radialgradient' => [
				'id' => true,
				'cx' => true,
				'cy' => true,
				'r' => true,
				'fx' => true,
				'fy' => true,
				'gradientunits' => true,
				'gradienttransform' => true,
			],
			'stop'           => [
				'offset' => true,
				'stop-color' => true,
				'stop-opacity' => true,
				'style' => true,
			],
			'title'          => [],
			'desc'           => [],
		];

		return $allowed;
	}

	/**
	 * Sanitizes an icon attribute that may hold inline SVG or an image URL.
	 *
	 * @param mixed $icon Raw attribute value.
	 * @return string Safe SVG markup, a URL with no dangerous protocol, or ''.
	 */
	public static function sanitizeIcon( $icon ) {
		if ( ! is_string( $icon ) || '' === $icon ) {
			return '';
		}

		if ( 0 === strpos( ltrim( $icon ), '<svg' ) ) {
			return self::sanitizeSvg( $icon );
		}

		// Anything else is an image URL. Entity-encoded markup (what kses leaves a
		// Contributor) is not a URL, so it is dropped rather than echoed back.
		if ( false !== strpos( html_entity_decode( $icon, ENT_QUOTES | ENT_HTML5 ), '<' ) ) {
			return '';
		}

		return wp_kses_bad_protocol( $icon, wp_allowed_protocols() );
	}
}
