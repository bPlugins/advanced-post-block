<?php
namespace APB\Templates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Template Library: AJAX endpoints the editor's library modal calls.
 *
 * The templates come from the bPlugins template server (see "External services" in readme.txt).
 * Nothing is requested from it until an administrator has connected the library on this site,
 * and the requests carry no site URL.
 *
 * @package APB
 */
class Templates {
	/**
	 * The key of the plugin's options that says the library is connected.
	 */
	const CONSENT_KEY = 'template_consent';

	/**
	 * The option that held the favourite template IDs for the whole site, before each user had their own.
	 */
	const FAVORITES_OPTION = 'apbFavoritesTemplates';

	/**
	 * User meta key of each user's favourite templates.
	 */
	const FAVORITES_META = 'apb_favorite_templates';

	/**
	 * Settings of the plugin's block that hold an icon (inline SVG or an image URL), with the
	 * cleaner each one goes through. Any other setting is plain text, numbers or CSS.
	 */
	const ICON_ATTRIBUTES = [
		'readMore.icon'					=> 'sanitizeIcon',
		'accordion.indicatorIconUp'		=> 'sanitizeSvg',
		'accordion.indicatorIconDown'	=> 'sanitizeSvg',
		'metaAuthorIcon'				=> 'sanitizeIcon',
		'metaDateIcon'					=> 'sanitizeIcon',
		'metaCategoryIcon'				=> 'sanitizeIcon',
		'metaReadTimeIcon'				=> 'sanitizeIcon',
		'metaCommentIcon'				=> 'sanitizeIcon',
		'meta.viewCount.icon'			=> 'sanitizeIcon',
	];

	/**
	 * Registers the AJAX handlers.
	 */
	public function __construct() {
		add_action( 'wp_ajax_apb_template_consent', [ $this, 'apb_template_consent' ] );
		add_action( 'wp_ajax_apb_templates_main', [ $this, 'apb_templates_main' ] );
		add_action( 'wp_ajax_apb_templates', [ $this, 'apb_templates' ] );
		add_action( 'wp_ajax_apb_template_import', [ $this, 'apb_template_import' ] );
		add_action( 'wp_ajax_apb_template_counts', [ $this, 'apb_template_counts' ] );
		add_action( 'wp_ajax_apb_template_favorites', [ $this, 'apb_template_favorites' ] );
	}

	/**
	 * Sends the library's categories for one template type.
	 *
	 * @return void
	 */
	public function apb_templates_main() {
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
		$type = sanitize_text_field( wp_unslash( $_POST['type'] ?? 'patterns' ) );

		if ( ! wp_verify_nonce( $nonce, 'apb_template' ) ) {
			wp_send_json_error( __( 'Invalid Request', 'advanced-post-block' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'advanced-post-block' ) );
		}

		self::require_consent();

		$typeFilter = 'patterns' === $type ? 'patterns-category' : 'pages-category';
		$body = self::request( "taxonomy/taxonomies/plugin,type,{$typeFilter}" );

		// Filter categories to only include those that have templates for this plugin
		if ( $body && isset( $body->{$typeFilter} ) ) {
			$categoryFilter = $this->get_plugin_categories( $type );
			$body->{$typeFilter} = array_filter(
				$body->{$typeFilter},
				function ( $cat ) use ( $categoryFilter ) {
					return in_array( $cat->name, $categoryFilter, true );
				}
			);
			$body->{$typeFilter} = array_values( $body->{$typeFilter} );
		}

		wp_send_json_success( $body );
	}

	/**
	 * Fetches this plugin's template categories from the library API.
	 *
	 * @param string $type Template type, such as patterns or pages.
	 * @return array
	 */
	private function get_plugin_categories( $type ) {
		$body = self::request(
			'blocks',
			[
				'type'		=> 'patterns' === $type ? 'patterns' : 'pages',
				'start'		=> 0,
				'limit'		=> 1000,
				'plugin'	=> 'advanced-post-block',
				'fields'	=> 'category',
			]
		);

		if ( ! $body || ! isset( $body->patterns ) ) {
			return [];
		}

		$categories = [];
		foreach ( $body->patterns as $pattern ) {
			if ( isset( $pattern->category ) && is_array( $pattern->category ) ) {
				$categories = array_merge( $categories, $pattern->category );
			}
		}

		return array_unique( $categories );
	}

	/**
	 * Sends one page of templates.
	 *
	 * @return void
	 */
	public function apb_templates() {
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if ( ! wp_verify_nonce( $nonce, 'apb_template' ) ) {
			wp_send_json_error( __( 'Invalid Request', 'advanced-post-block' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'advanced-post-block' ) );
		}

		$type = sanitize_text_field( wp_unslash( $_POST['type'] ?? 'patterns' ) );
		$category = sanitize_text_field( wp_unslash( $_POST['category'] ?? 'all' ) );
		$pageNumber = max( 1, absint( wp_unslash( $_POST['pageNumber'] ?? 1 ) ) );
		$perPage = min( 100, max( 1, absint( wp_unslash( $_POST['perPage'] ?? 12 ) ) ) );
		$start = $pageNumber - 1;
		$search = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) );

		self::require_consent();

		$body = self::request(
			'blocks',
			[
				'type'		=> 'patterns' === $type ? 'patterns' : 'pages',
				'start'		=> $start,
				'end'		=> $pageNumber,
				'limit'		=> $perPage,
				'plugin'	=> 'advanced-post-block',
				'category'	=> $category,
				'keywords'	=> $search,
				'fields'	=> 'ID,category,keywords,original_content,thumbnail,title,type,url,preview_url',
			]
		);

		// A template tagged "pro" is built with options that only exist in the separate Pro plugin,
		// so this plugin lists it (title, thumbnail, demo link) and never passes its markup on.
		// Any other template's markup goes to the editor's preview and insert only when it passes
		// is_safe_template(); one that doesn't is left out of the list.
		if ( $body && isset( $body->patterns ) && is_array( $body->patterns ) ) {
			foreach ( $body->patterns as $key => $template ) {
				if ( isset( $template->category ) && is_array( $template->category ) && in_array( 'pro', $template->category, true ) ) {
					unset( $template->original_content );
				} elseif ( isset( $template->original_content ) && ! self::is_safe_template( $template->original_content ) ) {
					unset( $body->patterns[ $key ] );
				}
			}
			$body->patterns = array_values( $body->patterns );
		}

		wp_send_json_success( $body );
	}

	/**
	 * Whether a template's markup is safe to hand to the editor's preview and insert.
	 *
	 * The library's templates are this plugin's block (settings only, no saved HTML) inside simple
	 * layout and text blocks. Markup with any other block (Custom HTML, classic content, embeds),
	 * with HTML saved in the plugin's own block, or with HTML that wp_kses_post() would change is
	 * refused. wp_kses_post() is not run on the whole template because it rewrites the block
	 * settings (a Google Fonts URL's "&", the bundled SVG icons) and would break every template.
	 * The plugin's block settings may hold no markup either, except icons the plugin's own SVG
	 * cleaner leaves as they are (see has_safe_attributes()).
	 *
	 * @param mixed $content Template markup from the library.
	 * @return bool
	 */
	private static function is_safe_template( $content ) {
		if ( ! is_string( $content ) || '' === trim( $content ) ) {
			return false;
		}

		$content = self::as_inserted( $content );

		$allowed = [ 'ap-block/posts', 'core/group', 'core/columns', 'core/column', 'core/heading', 'core/paragraph', 'core/spacer', 'core/separator' ];

		$check = function ( $blocks ) use ( &$check, $allowed ) {
			foreach ( $blocks as $block ) {
				$name = $block['blockName'] ?? null;
				$html = implode( '', array_filter( (array) ( $block['innerContent'] ?? [] ), 'is_string' ) );

				if ( null === $name ) {
					// Text between blocks is classic content: only whitespace is allowed.
					if ( '' !== trim( $html ) ) {
						return false;
					}
					continue;
				}

				if ( ! in_array( $name, $allowed, true ) ) {
					return false;
				}

				// The plugin's block is dynamic: it saves settings only, never HTML.
				if ( 'ap-block/posts' === $name ? '' !== trim( $html ) : wp_kses_post( $html ) !== $html ) {
					return false;
				}

				// Settings WordPress can't decode (null) could still be read by the editor's own parser.
				$attrs = array_key_exists( 'attrs', $block ) ? $block['attrs'] : [];
				if ( 'ap-block/posts' === $name && ( ! is_array( $attrs ) || ! self::has_safe_attributes( $attrs ) ) ) {
					return false;
				}

				if ( ! empty( $block['innerBlocks'] ) && ! $check( $block['innerBlocks'] ) ) {
					return false;
				}
			}
			return true;
		};

		return $check( parse_blocks( $content ) );
	}

	/**
	 * A template's markup as the editor inserts it. The library modal (bpl-tools
	 * TemplateLibrary/Components/Templates.js) makes these replacements before it parses the
	 * markup, so the check runs on the same text: a \" that it turns into " could otherwise end a
	 * JSON string early and bring in settings the check never saw.
	 *
	 * @param string $content Template markup from the library.
	 * @return string
	 */
	private static function as_inserted( $content ) {
		return str_replace(
			[ '\\"', '\\\\u003cbr\\\\u003e', '\\\\u003cstrong\\\\u003e', '\\\\u003c/strong\\\\u003e', '\\\\u003cem\\\\u003e', '\\\\u003c/em\\\\u003e' ],
			[ '"', '<br/>', '<strong>', '</strong>', '<em>', '</em>' ],
			$content
		);
	}

	/**
	 * Whether the settings of the plugin's block are free of markup. A text setting with a tag in
	 * it, or an entity that decodes to one, is refused. An icon setting may hold an SVG, but only
	 * one the plugin's cleaner (APB\Functions) returns unchanged (see is_unchanged_icon()).
	 *
	 * @param mixed  $attrs Block settings, or one value of them.
	 * @param string $path  Dot path of $attrs inside the settings.
	 * @return bool
	 */
	private static function has_safe_attributes( $attrs, $path = '' ) {
		if ( is_string( $attrs ) ) {
			if ( isset( self::ICON_ATTRIBUTES[ $path ] ) ) {
				return self::is_unchanged_icon( $attrs, call_user_func( [ \APB\Functions::class, self::ICON_ATTRIBUTES[ $path ] ], $attrs ) );
			}

			return ! self::has_markup( $attrs );
		}

		if ( ! is_array( $attrs ) ) {
			return true; // Numbers, booleans, null.
		}

		foreach ( $attrs as $key => $value ) {
			if ( is_string( $key ) && self::has_markup( $key ) ) {
				return false;
			}

			if ( ! self::has_safe_attributes( $value, '' === $path ? (string) $key : "$path.$key" ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the cleaner left an icon as it was. wp_kses() writes the SVG it keeps in its own way
	 * (attribute order, quotes, case), so an SVG counts as unchanged when both have the same tags,
	 * attributes, values and text, in the same order. Anything else must come back exactly.
	 *
	 * @param string $icon    The icon as saved in the template.
	 * @param string $cleaned The icon after the plugin's cleaner.
	 * @return bool
	 */
	private static function is_unchanged_icon( $icon, $cleaned ) {
		if ( $cleaned === $icon ) {
			return true;
		}

		if ( 0 !== strpos( ltrim( $icon ), '<svg' ) || 0 !== strpos( ltrim( $cleaned ), '<svg' ) ) {
			return false;
		}

		$tokens = self::markup_tokens( $icon );

		return null !== $tokens && self::markup_tokens( $cleaned ) === $tokens;
	}

	/**
	 * The tags (with their attributes and values) and texts of a piece of markup, in order.
	 *
	 * @param string $markup Markup.
	 * @return array|null Null when the markup holds anything but tags and text, or can't be read to the end.
	 */
	private static function markup_tokens( $markup ) {
		$tokens = [];
		$processor = new \WP_HTML_Tag_Processor( $markup );

		while ( $processor->next_token() ) {
			$type = $processor->get_token_type();

			if ( '#tag' === $type ) {
				$token = ( $processor->is_tag_closer() ? '/' : '' ) . strtolower( (string) $processor->get_tag() );

				$names = $processor->is_tag_closer() ? [] : (array) $processor->get_attribute_names_with_prefix( '' );
				sort( $names );
				foreach ( $names as $name ) {
					$value = $processor->get_attribute( $name );
					$token .= ' ' . $name . '=' . ( true === $value ? '' : trim( (string) $value ) );
				}

				$tokens[] = $token;
			} elseif ( '#text' === $type ) {
				$text = trim( $processor->get_modifiable_text() );
				if ( '' !== $text ) {
					$tokens[] = '#text ' . $text;
				}
			} else {
				return null; // A comment, or anything else an icon has no use for.
			}
		}

		return $processor->paused_at_incomplete_token() ? null : $tokens;
	}

	/**
	 * Whether a text holds a "<", raw or as an entity (&lt; &#60; &#x3c;).
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function has_markup( $text ) {
		return (bool) preg_match( '/<|&lt;?|&#0*60;?|&#x0*3c;?/i', $text );
	}

	/**
	 * Reports a template import, for the download count. The editor inserts the template from
	 * the copy it already holds, so no markup is read from the request or sent back.
	 *
	 * @return void
	 */
	public function apb_template_import() {
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if ( ! wp_verify_nonce( $nonce, 'apb_template' ) ) {
			wp_send_json_error( __( 'Invalid Request', 'advanced-post-block' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'advanced-post-block' ) );
		}

		$pattern_id = absint( wp_unslash( $_POST['id'] ?? 0 ) );

		// The editor already holds the template's markup and inserts it from there, so this request
		// carries only the template's ID, for the download count.
		$this->track_event( 'download', $pattern_id );
		wp_send_json_success();
	}

	/**
	 * Sends the template counts per category.
	 *
	 * @return void
	 */
	public function apb_template_counts() {
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
		$type = sanitize_text_field( wp_unslash( $_POST['type'] ?? 'patterns' ) );

		if ( ! wp_verify_nonce( $nonce, 'apb_template' ) ) {
			wp_send_json_error( __( 'Invalid Request', 'advanced-post-block' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'advanced-post-block' ) );
		}

		self::require_consent();

		try {
			// Fetch all templates for this plugin to count free/pro per category
			$body = self::request(
				'blocks',
				[
					'type'		=> 'patterns' === $type ? 'patterns' : 'pages',
					'start'		=> 0,
					'end'		=> 10000,
					'limit'		=> 10000,
					'plugin'	=> 'advanced-post-block',
					'fields'	=> 'ID,category',
				]
			);

			if ( null === $body ) {
				wp_send_json_error( __( 'Failed to fetch templates', 'advanced-post-block' ) );
				return;
			}

			if ( ! $body || ! isset( $body->patterns ) ) {
				wp_send_json_success(
					[
						'all' => 0,
						'free' => 0,
						'pro' => 0,
						'categories' => [],
					]
				);
				return;
			}

			// Count free/pro per category
			$counts = [
				'all' => 0,
				'free' => 0,
				'pro' => 0,
				'categories' => [],
			];

			foreach ( $body->patterns as $template ) {
				$inProCategory = isset( $template->category ) && is_array( $template->category ) && in_array( 'pro', $template->category, true );

				// Count in all
				++$counts['all'];
				if ( $inProCategory ) {
					++$counts['pro'];
				} else {
					++$counts['free'];
				}

				// Count per category
				if ( isset( $template->category ) && is_array( $template->category ) ) {
					foreach ( $template->category as $cat ) {
						if ( 'free' !== $cat && 'pro' !== $cat ) {
							if ( ! isset( $counts['categories'][ $cat ] ) ) {
								$counts['categories'][ $cat ] = [
									'total' => 0,
									'free' => 0,
									'pro' => 0,
								];
							}
							++$counts['categories'][ $cat ]['total'];
							if ( $inProCategory ) {
								++$counts['categories'][ $cat ]['pro'];
							} else {
								++$counts['categories'][ $cat ]['free'];
							}
						}
					}
				}
			}

			wp_send_json_success( $counts );
		} catch ( \Throwable $th ) {
			wp_send_json_error( __( 'Could not count the templates.', 'advanced-post-block' ) );
		}
	}
	/**
	 * The current user's favourite templates. Each user has their own list; one who has none yet
	 * starts from the list that used to be shared by the whole site.
	 *
	 * @return array{patterns: int[], pages: int[]}
	 */
	private static function get_favorites() {
		$userId = get_current_user_id();
		$saved = metadata_exists( 'user', $userId, self::FAVORITES_META )
			? get_user_meta( $userId, self::FAVORITES_META, true )
			: get_option( self::FAVORITES_OPTION, [] );

		return [
			'patterns'	=> array_values( array_unique( array_map( 'absint', (array) ( $saved['patterns'] ?? [] ) ) ) ),
			'pages'		=> array_values( array_unique( array_map( 'absint', (array) ( $saved['pages'] ?? [] ) ) ) ),
		];
	}

	/**
	 * Reads or updates the current user's favourite templates.
	 *
	 * @return void
	 */
	public function apb_template_favorites() {
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if ( ! wp_verify_nonce( $nonce, 'apb_template' ) ) {
			wp_send_json_error( __( 'Invalid Request', 'advanced-post-block' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'advanced-post-block' ) );
		}

		// Save when a favorites payload is posted, then return the current state
		if ( isset( $_POST['favorites'] ) ) {
			$before = self::get_favorites();

			// A JSON list of numeric IDs, so sanitize_text_field() leaves it intact; absint() below casts each ID.
			$raw = json_decode( sanitize_text_field( wp_unslash( $_POST['favorites'] ) ), true );

			$favorites = [
				'patterns'	=> array_values( array_unique( array_map( 'absint', (array) ( $raw['patterns'] ?? [] ) ) ) ),
				'pages'		=> array_values( array_unique( array_map( 'absint', (array) ( $raw['pages'] ?? [] ) ) ) ),
			];

			// Only this user's own list: one user can't change another's favourites.
			update_user_meta( get_current_user_id(), self::FAVORITES_META, $favorites );

			// Tell the pattern library which templates were added or removed.
			foreach ( [ 'patterns', 'pages' ] as $favType ) {
				$was = $before[ $favType ];

				foreach ( array_diff( $favorites[ $favType ], $was ) as $id ) {
					$this->track_event( 'favorite', $id );
				}

				foreach ( array_diff( $was, $favorites[ $favType ] ) as $id ) {
					$this->track_event( 'unfavorite', $id );
				}
			}
		}

		wp_send_json_success( self::get_favorites() );
	}

	/**
	 * Connects or disconnects the library. Only an administrator decides whether this site may
	 * contact the template server; it is off until they turn it on.
	 *
	 * @return void
	 */
	public function apb_template_consent() {
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if ( ! wp_verify_nonce( $nonce, 'apb_template' ) ) {
			wp_send_json_error( __( 'Invalid Request', 'advanced-post-block' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient Permissions', 'advanced-post-block' ) );
		}

		$allow = '1' === sanitize_text_field( wp_unslash( $_POST['allow'] ?? '' ) );

		\APB\Options::updateOptions( [ self::CONSENT_KEY => $allow ] );

		wp_send_json_success( [ 'granted' => self::has_consent() ] );
	}

	/**
	 * Whether an administrator has connected the library on this site.
	 *
	 * @return bool
	 */
	public static function has_consent() {
		return ! empty( \APB\Options::getOptions()[ self::CONSENT_KEY ] );
	}

	/**
	 * Ends the request unless the library is connected, so nothing reaches the template server.
	 *
	 * @return void
	 */
	private static function require_consent() {
		if ( ! self::has_consent() ) {
			wp_send_json_error( __( 'The Template Library is not connected.', 'advanced-post-block' ) );
		}
	}

	/**
	 * Base URL of the pattern library. Filterable so a local copy of the
	 * library can be used while developing.
	 *
	 * @return string
	 */
	private static function api_base() {
		return untrailingslashit( apply_filters( 'apb_templates_api_base', 'https://templates.bplugins.com' ) );
	}

	/**
	 * What every request to the pattern library is sent with. WordPress adds the site URL to its
	 * default User-Agent; this one names the plugin and nothing about the site.
	 *
	 * @return array
	 */
	private static function request_args() {
		return [
			'timeout'		=> 15,
			'user-agent'	=> 'AdvancedPostBlock/' . APB_VERSION,
		];
	}

	/**
	 * Reads one route of the pattern library. Only called once the library is connected.
	 *
	 * @param string $route Route under the library's REST namespace.
	 * @param array  $query Query arguments.
	 * @return object|null The decoded body, or null when the request failed.
	 */
	private static function request( $route, $query = [] ) {
		if ( ! self::has_consent() ) {
			return null;
		}

		$url = self::api_base() . '/wp-json/gutenberg-templates/v1/' . $route;
		if ( $query ) {
			$url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $query ) ), $url );
		}

		$response = wp_safe_remote_get( $url, self::request_args() ); // The base URL can be filtered, so only public hosts.

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ) );

		return is_object( $body ) ? $body : null;
	}

	/**
	 * Whether the site owner agreed to share usage data.
	 *
	 * The apb_fs() helper is the Freemius SDK: the site must have finished opting in (not
	 * skipped, not waiting on email confirmation) and not opted out of tracking since.
	 *
	 * @return bool
	 */
	private static function can_track() {
		$allowed = function_exists( 'apb_fs' )
			&& apb_fs()->is_registered()
			&& apb_fs()->is_tracking_allowed();

		return (bool) apply_filters( 'apb_templates_tracking_allowed', $allowed );
	}

	/**
	 * Tell the pattern library about an import or a favourite change.
	 *
	 * Fire and forget: the request is non-blocking, so the user never waits
	 * for it, and a failure never affects the import. Nothing is sent unless
	 * the library is connected and the site owner opted in to usage tracking.
	 *
	 * @param string $event      download, favorite or unfavorite.
	 * @param int    $pattern_id Pattern ID from the library.
	 * @return void
	 */
	private function track_event( $event, $pattern_id ) {
		$pattern_id = absint( $pattern_id );

		if ( ! $pattern_id || ! self::has_consent() || ! self::can_track() ) {
			return;
		}

		wp_safe_remote_post(
			self::api_base() . '/wp-json/gutenberg-templates/v1/track',
			array_merge(
				self::request_args(),
				[
					'blocking'	=> false,
					'timeout'	=> 2,
					'body'		=> [
						'event'		=> $event,
						'id'		=> $pattern_id,
						'plugin'	=> 'advanced-post-block',
					],
				]
			)
		);
	}
}
new Templates();
