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
	 * True while arrangedPosts() runs the the_content or get_the_excerpt filters. A filter that
	 * builds this block's posts again meanwhile gets empty excerpts instead of looping.
	 *
	 * @var bool
	 */
	private static $isFilteringExcerpt = false;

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
		$content = wp_kses(
			$rawContent,
			[
				'a' => [
					'href' => [],
					'title' => [],
				],
				'br' => [],
				'em' => [],
				'strong' => [],
				'span' => [],
				'p' => [],
			]
		);
		$plainText = trim( wp_strip_all_tags( $content ?? '' ) );

		return $plainText; // Custom filter is available in the premium version.
	}

	/**
	 * A post's featured image for the browser: the url and alt as before, plus the width and height
	 * of the chosen size (the img gets them so the card keeps its space while the file loads) and a
	 * srcset, so the browser can pick a smaller file for a narrow card. The srcset stops at the chosen
	 * size: picking "medium" never makes the browser download a larger file than it does today.
	 * A post without a featured image keeps url false, and gets 0, 0 and an empty srcset.
	 *
	 * @param \WP_Post $post     Post.
	 * @param string   $fImgSize Featured image size.
	 * @return array
	 */
	public static function thumbnail( $post, $fImgSize = 'full' ) {
		$thumbId = (int) get_post_thumbnail_id( $post );
		$src = $thumbId ? wp_get_attachment_image_src( $thumbId, $fImgSize ) : false;
		$width = $src ? (int) $src[1] : 0;
		$height = $src ? (int) $src[2] : 0;

		$srcset = '';
		if ( $src && $width > 0 ) {
			// Sizes wider than the chosen one are left out of the srcset (core's own limit still applies).
			$capWidth = function ( $max ) use ( $width ) {
				return $max ? min( (int) $max, $width ) : $width;
			};
			add_filter( 'max_srcset_image_width', $capWidth, PHP_INT_MAX );
			$srcset = (string) wp_get_attachment_image_srcset( $thumbId, $fImgSize );
			remove_filter( 'max_srcset_image_width', $capWidth, PHP_INT_MAX );
		}

		return [
			'url' => get_the_post_thumbnail_url( $post, $fImgSize ),
			'alt' => get_post_meta( $thumbId, '_wp_attachment_image_alt', true ),
			'width' => $width,
			'height' => $height,
			'srcset' => $srcset,
		];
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

		// Each post is set up as the current post while its data is built, as in the loop, so filters
		// (the_content, get_the_excerpt) see the post they run for. The current post comes back after.
		$previousPost = $GLOBALS['post'] ?? null;

		foreach ( $posts as $post ) {
			$id = $post->ID;

			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Set up like the loop does, restored below.
			setup_postdata( $post );
			$content = preg_replace( '/(<([^>]+)>)/i', '', $post->post_content );
			$contentWords = self::wordCount( $content );

			$thumbnail = self::thumbnail( $post, $fImgSize );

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

			$contentOrExcerptArr = self::excerpt( $post, $excerptFrom, $excerptLength );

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

		$GLOBALS['post'] = $previousPost; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the current post.
		if ( $previousPost instanceof \WP_Post ) {
			setup_postdata( $previousPost );
		}

		return $arranged;
	}

	/**
	 * A post's excerpt for the list, as plain text: [ 'content' => … ] or [ 'excerpt' => … ].
	 *
	 * Built the way core builds excerpts, so plugins that filter a post's text (membership and
	 * paywall plugins) decide what shows here too. From the content: shortcodes and dynamic blocks
	 * are dropped first, then the_content runs. A manual excerpt goes through get_the_excerpt; a post
	 * without one has an empty excerpt.
	 *
	 * @param \WP_Post $post          The post, set up as the current post.
	 * @param string   $excerptFrom   'content', or anything else for the manual excerpt.
	 * @param int      $excerptLength Words to keep from the content (plus five), or -1 for all.
	 * @return array
	 */
	private static function excerpt( $post, $excerptFrom, $excerptLength ) {
		$key = 'content' === $excerptFrom ? 'content' : 'excerpt';

		// A filter below that builds this block's posts again gets no text, instead of a loop.
		if ( self::$isFilteringExcerpt ) {
			return [ $key => '' ];
		}

		self::$isFilteringExcerpt = true;

		try {
			if ( 'content' === $key ) {
				$content = excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );

				// As in wp_trim_excerpt(): blocks are already gone and images are never shown.
				$blocksRemoved = remove_filter( 'the_content', 'do_blocks', 9 );
				$imagesRemoved = remove_filter( 'the_content', 'wp_filter_content_tags', 12 );

				$content = apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
				$content = str_replace( ']]>', ']]&gt;', $content );

				if ( $blocksRemoved ) {
					add_filter( 'the_content', 'do_blocks', 9 );
				}
				if ( $imagesRemoved ) {
					add_filter( 'the_content', 'wp_filter_content_tags', 12 );
				}

				$text = self::applyContentFilter( $content );

				return [ 'content' => $excerptLength > -1 ? wp_trim_words( $text, $excerptLength + 5, '' ) : $text ];
			}

			$excerpt = (string) $post->post_excerpt;
			if ( '' !== trim( $excerpt ) ) {
				$excerpt = (string) apply_filters( 'get_the_excerpt', $excerpt, $post ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
			}

			return [ 'excerpt' => self::applyContentFilter( strip_shortcodes( $excerpt ) ) ];
		} finally {
			self::$isFilteringExcerpt = false;
		}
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

		return self::withoutCssFunctions( wp_kses( $svg, self::svgAllowedHtml() ) );
	}

	/**
	 * Removes every attribute that could still load a file after wp_kses(): a value with a CSS escape
	 * (a backslash) or a CSS function (image-set(), url() to anything but a fragment, a function
	 * name spelled with escapes). Only a reference to an element of the same SVG, url(#id), is kept.
	 * Path data, points, viewBox and transform hold no CSS and stay as they are.
	 * src/utils/sanitizeSVG.js applies the same rule in the browser.
	 *
	 * @param string $svg SVG markup that went through wp_kses().
	 * @return string
	 */
	public static function withoutCssFunctions( $svg ) {
		if ( ! is_string( $svg ) || '' === $svg ) {
			return '';
		}

		$processor = new \WP_HTML_Tag_Processor( $svg );

		while ( $processor->next_tag() ) {
			foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $name ) {
				if ( in_array( strtolower( $name ), [ 'd', 'points', 'viewbox', 'transform' ], true ) ) {
					continue;
				}

				$value = $processor->get_attribute( $name );

				if ( is_string( $value ) && self::isUnsafeSvgValue( $value ) ) {
					$processor->remove_attribute( $name );
				}
			}
		}

		return $processor->get_updated_html();
	}

	/**
	 * Whether an SVG attribute value holds a backslash, or a "(" other than in url(#id).
	 *
	 * @param string $value The decoded attribute value.
	 * @return bool
	 */
	private static function isUnsafeSvgValue( $value ) {
		if ( false !== strpos( $value, '\\' ) ) {
			return true;
		}

		return false !== strpos( $value, '(' ) && ! preg_match( '/^url\(#[A-Za-z_][\w.:-]*\)$/D', $value );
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
