<?php
/**
 * Advanced Post Block colours: the plugin's own palette.
 *
 * The palette is one key (color_palette) of the plugin's options (apb_options) and is printed as
 * CSS variables (--apb-color-*). A block
 * saves a reference to a variable instead of the colour, and its default colours use the
 * variables too, so changing the palette repaints them.
 *
 * The variables are printed only once an administrator has saved a palette. Until then a
 * block's default colours use the fallback after the comma, which is the colour the block
 * had before the palette existed, so installing or updating the plugin never repaints a site.
 *
 * Only validated values are stored, and the CSS is always generated from them: no
 * stylesheet text is ever saved or read back. The editor side is bpl-tools/GlobalColors,
 * enabled with the same prefix in src/index.js.
 *
 * @package APB
 */

namespace APB;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores, validates and prints the plugin's palette.
 */
class GlobalColors {

	const VERSION    = '1.0.0';
	const OPTION     = 'apb_options'; // The plugin's options (APB_OPTIONS_KEY); the palette is one key of it.
	const KEY        = 'color_palette';
	const HANDLE     = 'apb-global-colors';
	const PREFIX     = '--apb-color-';
	const MAX_CUSTOM = 30;

	/**
	 * The most palettes an administrator can save (Pro). Keep in sync with MAX_PALETTES in
	 * bpl-tools/GlobalColors/config.js.
	 */
	const MAX_PALETTES = 20;

	/**
	 * The fixed roles and their default colours (the Indigo palette). Every palette fills the
	 * same slots. Keep in sync with ROLES in bpl-tools/GlobalColors/config.js.
	 */
	const ROLES = [
		'primary'    => '#3b4bdb',
		'secondary'  => '#2a36a8',
		'on-primary' => '#ffffff',
		'heading'    => '#12142e',
		'text'       => '#2b2f52',
		'muted'      => '#5a5f7d',
		'surface'    => '#eef0fb',
		'border'     => '#d5d9ee',
	];

	/**
	 * Whether the hooks are already added.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Adds the hooks once.
	 */
	public static function init() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( 'init', [ __CLASS__, 'register' ] );
		add_filter( 'rest_pre_update_setting', [ __CLASS__, 'restUpdate' ], 10, 3 );
		add_action( 'enqueue_block_assets', [ __CLASS__, 'enqueueStyle' ] );
		// Before the block scripts, so they find the palette when they start.
		add_action( 'enqueue_block_editor_assets', [ __CLASS__, 'enqueueEditorData' ], 1 );
	}

	/**
	 * Shows the plugin's options to /wp/v2/settings, which needs manage_options. Only the palette
	 * can be changed there: restUpdate() takes every write.
	 *
	 * No registered default: get_option() would return it for a site that never saved. The palette
	 * key is simply missing until an administrator saves one; get() fills in the defaults.
	 */
	public static function register() {
		$color  = [ 'type' => 'string' ];
		$colors = [
			'type'                 => 'object',
			'additionalProperties' => $color,
		];

		register_setting(
			'options',
			self::OPTION,
			[
				'type'              => 'object',
				'sanitize_callback' => [ __CLASS__, 'sanitizeOptions' ],
				'show_in_rest'      => [
					'schema' => [
						'type'                 => 'object',
						// The plugin's other options are stored next to the palette.
						'additionalProperties' => true,
						'properties'           => [
							// null removes the saved palette.
							self::KEY => [
								'type'                 => [ 'object', 'null' ],
								'additionalProperties' => false,
								'properties'           => [
									'colors'   => $colors,
									'custom'   => [
										'type'     => 'array',
										'maxItems' => self::MAX_CUSTOM,
										'items'    => [
											'type'                 => 'object',
											'additionalProperties' => false,
											'properties'           => [
												'slug'  => $color,
												'name'  => $color,
												'color' => $color,
											],
										],
									],
									// Palettes an administrator saved to switch back to later. Not printed.
									'palettes' => [
										'type'     => 'array',
										'maxItems' => self::MAX_PALETTES,
										'items'    => [
											'type'                 => 'object',
											'additionalProperties' => false,
											'properties'           => [
												'slug'   => $color,
												'name'   => $color,
												'colors' => $colors,
											],
										],
									],
								],
							],
						],
					],
				],
			]
		);
	}

	/**
	 * Takes every write /wp/v2/settings makes to the plugin's options: only the palette is saved
	 * or removed, and the other options stay exactly as they are.
	 *
	 * @param bool   $updated Whether another filter already handled the write.
	 * @param string $name    Setting name.
	 * @param mixed  $value   Submitted value.
	 * @return bool
	 */
	public static function restUpdate( $updated, $name, $value ) {
		if ( self::OPTION !== $name ) {
			return $updated;
		}

		if ( is_array( $value ) && array_key_exists( self::KEY, $value ) ) {
			if ( null === $value[ self::KEY ] ) {
				self::delete();
			} else {
				self::save( $value[ self::KEY ] );
			}
		}

		return true;
	}

	/**
	 * Validates the palette whenever the plugin's options are stored. The other options pass
	 * through untouched.
	 *
	 * @param mixed $options The plugin's options.
	 * @return mixed
	 */
	public static function sanitizeOptions( $options ) {
		if ( ! is_array( $options ) || ! array_key_exists( self::KEY, $options ) ) {
			return $options;
		}

		if ( is_array( $options[ self::KEY ] ) ) {
			$options[ self::KEY ] = self::sanitize( $options[ self::KEY ] );
		} else {
			unset( $options[ self::KEY ] );
		}

		return $options;
	}

	/**
	 * The plugin's options as they are stored.
	 *
	 * @return array
	 */
	private static function options() {
		$options = get_option( self::OPTION, [] );

		return is_array( $options ) ? $options : [];
	}

	/**
	 * The palette as it is stored, or null when none was saved.
	 *
	 * @return array|null
	 */
	private static function stored() {
		$options = self::options();

		return isset( $options[ self::KEY ] ) && is_array( $options[ self::KEY ] ) ? $options[ self::KEY ] : null;
	}

	/**
	 * Saves a palette next to the plugin's other options.
	 *
	 * @param mixed $palette Palette.
	 * @return bool
	 */
	public static function save( $palette ) {
		$options              = self::options();
		$options[ self::KEY ] = self::sanitize( $palette );

		return update_option( self::OPTION, $options );
	}

	/**
	 * Removes the saved palette: blocks go back to their own default colours.
	 *
	 * @return bool
	 */
	public static function delete() {
		$options = self::options();
		if ( ! array_key_exists( self::KEY, $options ) ) {
			return false;
		}
		unset( $options[ self::KEY ] );

		return update_option( self::OPTION, $options );
	}

	/**
	 * The palette a new site starts with.
	 *
	 * @return array
	 */
	public static function defaults() {
		return [
			'colors'   => self::ROLES,
			'custom'   => [],
			'palettes' => [],
		];
	}

	/**
	 * Whether a Pro plugin unlocks ready-made palettes, saved palettes and custom colours. A Pro
	 * plugin answers through the filter.
	 *
	 * @return bool
	 */
	public static function isPremium() {
		return (bool) apply_filters( 'apb_global_colors_premium', false );
	}

	/**
	 * Whether an administrator has saved a palette.
	 *
	 * @return bool
	 */
	public static function isSaved() {
		return null !== self::stored();
	}

	/**
	 * The saved palette, complete and valid.
	 *
	 * @return array
	 */
	public static function get() {
		return self::clean( self::stored(), true );
	}

	/**
	 * Validates a palette before it is stored.
	 *
	 * @param mixed $value Submitted option value.
	 * @return array
	 */
	public static function sanitize( $value ) {
		$clean = self::clean( $value, true );

		// Custom colours and saved palettes are Pro: without it, the saved lists stay as they are.
		if ( ! self::isPremium() ) {
			$stored            = self::clean( self::stored(), true );
			$clean['custom']   = $stored['custom'];
			$clean['palettes'] = $stored['palettes'];
		}

		return $clean;
	}

	/**
	 * Keeps valid colours and fills every missing or invalid role with its default.
	 *
	 * @param mixed $value      Raw palette.
	 * @param bool  $withCustom Whether to keep custom colours and saved palettes.
	 * @return array
	 */
	private static function clean( $value, $withCustom ) {
		$value  = is_array( $value ) ? $value : [];
		$colors = isset( $value['colors'] ) && is_array( $value['colors'] ) ? $value['colors'] : [];
		$clean  = [
			'colors'   => self::roleColors( $colors ),
			'custom'   => [],
			'palettes' => [],
		];

		if ( ! $withCustom ) {
			return $clean;
		}

		$clean['palettes'] = self::cleanPalettes( $value['palettes'] ?? [] );

		if ( empty( $value['custom'] ) || ! is_array( $value['custom'] ) ) {
			return $clean;
		}

		$seen = [];
		foreach ( $value['custom'] as $item ) {
			if ( count( $clean['custom'] ) >= self::MAX_CUSTOM || ! is_array( $item ) ) {
				continue;
			}
			$slug  = self::slug( $item['slug'] ?? '' );
			$color = self::color( $item['color'] ?? '' );
			// A custom colour never replaces a role and never repeats.
			if ( '' === $slug || '' === $color || isset( self::ROLES[ $slug ] ) || isset( $seen[ $slug ] ) ) {
				continue;
			}
			$seen[ $slug ] = true;
			$name          = is_string( $item['name'] ?? null ) ? sanitize_text_field( $item['name'] ) : '';

			$clean['custom'][] = [
				'slug'  => $slug,
				'name'  => '' === $name ? $slug : mb_substr( $name, 0, 60 ),
				'color' => $color,
			];
		}

		return $clean;
	}

	/**
	 * Every role with a valid colour: a missing or invalid one gets its default.
	 *
	 * @param array $colors Raw role colours.
	 * @return array
	 */
	private static function roleColors( $colors ) {
		$clean = [];
		foreach ( self::ROLES as $slug => $default ) {
			$color          = self::color( $colors[ $slug ] ?? '' );
			$clean[ $slug ] = '' === $color ? $default : $color;
		}

		return $clean;
	}

	/**
	 * Saved palettes: a unique slug, a plain-text name and a colour for every role.
	 *
	 * @param mixed $palettes Raw palettes.
	 * @return array
	 */
	private static function cleanPalettes( $palettes ) {
		$clean = [];
		$seen  = [];

		foreach ( is_array( $palettes ) ? $palettes : [] as $item ) {
			if ( count( $clean ) >= self::MAX_PALETTES || ! is_array( $item ) || empty( $item['colors'] ) || ! is_array( $item['colors'] ) ) {
				continue;
			}
			$slug = self::slug( $item['slug'] ?? '' );
			if ( '' === $slug || isset( $seen[ $slug ] ) ) {
				continue;
			}
			$seen[ $slug ] = true;
			$name          = is_string( $item['name'] ?? null ) ? sanitize_text_field( $item['name'] ) : '';

			$clean[] = [
				'slug'   => $slug,
				'name'   => '' === $name ? $slug : mb_substr( $name, 0, 60 ),
				'colors' => self::roleColors( $item['colors'] ),
			];
		}

		return $clean;
	}

	/**
	 * A hex, rgb(a) or hsl(a) colour, or the empty string. Nothing else can reach the CSS.
	 *
	 * @param mixed $value Colour.
	 * @return string
	 */
	public static function color( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = strtolower( trim( $value ) );

		if ( preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/D', $value ) ) {
			return $value;
		}

		$number = '\s*-?\d{1,3}(?:\.\d{1,4})?%?\s*';
		if ( preg_match( '/^(?:rgb|hsl)a?\(' . $number . ',' . $number . ',' . $number . '(?:,' . $number . ')?\)$/D', $value ) ) {
			return preg_replace( '/\s+/', '', $value );
		}

		return '';
	}

	/**
	 * A slug that is safe inside a CSS variable name.
	 *
	 * @param mixed $value Slug.
	 * @return string
	 */
	public static function slug( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$slug = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $value ) ), '-' );

		return substr( $slug, 0, 40 );
	}

	/**
	 * The palette as CSS variables.
	 *
	 * @return string
	 */
	public static function css() {
		$palette = self::get();
		$css     = '';

		foreach ( $palette['colors'] as $slug => $color ) {
			$css .= self::PREFIX . $slug . ':' . $color . ';';
		}
		foreach ( $palette['custom'] as $item ) {
			$css .= self::PREFIX . $item['slug'] . ':' . $item['color'] . ';';
		}

		return ':root{' . $css . '}';
	}

	/**
	 * Prints the variables on the frontend, in the editor and in the editor canvas, once a
	 * palette is saved. Before that nothing is printed and every fallback applies.
	 */
	public static function enqueueStyle() {
		if ( wp_style_is( self::HANDLE, 'registered' ) ) {
			wp_enqueue_style( self::HANDLE );
			return;
		}

		wp_register_style( self::HANDLE, false, [], self::VERSION );
		wp_enqueue_style( self::HANDLE );
		if ( self::isSaved() ) {
			wp_add_inline_style( self::HANDLE, self::css() );
		}
	}

	/**
	 * Hands the palette to the editor. Reading is open to everyone who can edit; only an
	 * administrator can save.
	 */
	public static function enqueueEditorData() {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}

		$data = [
			'palette'   => self::get(),
			'defaults'  => self::defaults(),
			'isSaved'   => self::isSaved(),
			'canEdit'   => current_user_can( 'manage_options' ),
			'isPremium' => self::isPremium(),
			'option'    => self::OPTION,
			'optionKey' => self::KEY,
			'styleId'   => self::HANDLE . '-inline-css',
		];

		wp_register_script( self::HANDLE, false, [], self::VERSION, false );
		wp_enqueue_script( self::HANDLE );
		wp_add_inline_script( self::HANDLE, 'window.apbGlobalColors = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';' );
	}
}
