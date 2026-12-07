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
	 * The option that holds the favourite template IDs.
	 */
	const FAVORITES_OPTION = 'apbFavoritesTemplates';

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
		if ( $body && isset( $body->patterns ) && is_array( $body->patterns ) ) {
			foreach ( $body->patterns as $template ) {
				if ( isset( $template->category ) && is_array( $template->category ) && in_array( 'pro', $template->category, true ) ) {
					unset( $template->original_content );
				}
			}
		}

		wp_send_json_success( $body );
	}

	/**
	 * Returns a template's markup for insertion.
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

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- serialized block markup: kses strips HTML comments, which are the block delimiters, so sanitizing here would break every template. Gated by the nonce and capability checks above.
		$data = wp_unslash( $_POST['original_content'] ?? '' );
		$this->track_event( 'download', $pattern_id );
		wp_send_json_success( $data );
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
				$isPro = isset( $template->category ) && is_array( $template->category ) && in_array( 'pro', $template->category, true );

				// Count in all
				++$counts['all'];
				if ( $isPro ) {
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
							if ( $isPro ) {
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
			wp_send_json_error( $th->getMessage() );
		}
	}
	/**
	 * Reads or updates the site's favourite templates.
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

		// Always this plugin's own option, whatever the request says.
		$optionKey = self::FAVORITES_OPTION;

		// Save when a favorites payload is posted, then return the current state
		if ( isset( $_POST['favorites'] ) ) {
			$before = get_option(
				$optionKey,
				[
					'patterns' => [],
					'pages' => [],
				]
			);

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a JSON string, and every decoded value is hard-cast through absint() below.
			$raw = json_decode( wp_unslash( $_POST['favorites'] ), true );

			$favorites = [
				'patterns'	=> array_values( array_unique( array_map( 'absint', (array) ( $raw['patterns'] ?? [] ) ) ) ),
				'pages'		=> array_values( array_unique( array_map( 'absint', (array) ( $raw['pages'] ?? [] ) ) ) ),
			];

			update_option( $optionKey, $favorites, false );

			// Tell the pattern library which templates were added or removed.
			foreach ( [ 'patterns', 'pages' ] as $favType ) {
				$was = array_map( 'absint', (array) ( $before[ $favType ] ?? [] ) );

				foreach ( array_diff( $favorites[ $favType ], $was ) as $id ) {
					$this->track_event( 'favorite', $id );
				}

				foreach ( array_diff( $was, $favorites[ $favType ] ) as $id ) {
					$this->track_event( 'unfavorite', $id );
				}
			}
		}

		wp_send_json_success(
			get_option(
				$optionKey,
				[
					'patterns' => [],
					'pages' => [],
				]
			)
		);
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

		$response = wp_remote_get( $url, self::request_args() );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ) );

		return is_object( $body ) ? $body : null;
	}

	/**
	 * Whether the site owner agreed to share usage data.
	 *
	 * The apb_fs() helper is the Freemius SDK in Pro, and also in Free when another active
	 * plugin loads the full SDK - it knows if the site is registered and allows
	 * tracking. Otherwise it is freemius-lite, which keeps the opt-in in its
	 * accounts option: the site must have finished opting in (not skipped, not
	 * waiting on email confirmation) and still allow site and event tracking.
	 *
	 * @return bool
	 */
	private static function can_track() {
		if ( function_exists( 'apb_fs' ) && method_exists( apb_fs(), 'is_tracking_allowed' ) ) {
			$allowed = apb_fs()->is_tracking_allowed();
		} else {
			$slug		= 'advanced-post-block';
			$accounts	= (array) get_option( 'fs_lite_accounts', [] );
			$data		= (array) ( $accounts['plugin_data'][ $slug ] ?? [] );
			$site		= (object) ( $accounts['sites'][ $slug ] ?? [] );

			$allowed = ! empty( $site->public_key )
				&& empty( ( (array) ( $data['is_anonymous'] ?? [] ) )['is'] )
				&& empty( $accounts['admin_notices'][ $slug ]['activation_pending'] )
				&& ! empty( $data['is_site_tracking_allowed'] )
				&& ! empty( $data['is_events_tracking_allowed'] );
		}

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

		wp_remote_post(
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
