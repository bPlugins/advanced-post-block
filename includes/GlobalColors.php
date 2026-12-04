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

	const VERSION = '1.1.0';
	const OPTION  = 'apb_options'; // The plugin's options (APB_OPTIONS_KEY); the palette is one key of it.
	const KEY     = 'color_palette';
	const HANDLE  = 'apb-global-colors';
	const PREFIX  = '--apb-color-';

	/**
	 * The fixed roles and their default colours. Every palette fills the same slots.
	 * Keep in sync with ROLES in bpl-tools/GlobalColors/config.js.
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
									'colors' => [
										'type'                 => 'object',
										'additionalProperties' => [ 'type' => 'string' ],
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
	 * Validates the palette's colours whenever the plugin's options are stored. The other options
	 * pass through untouched, and so does anything else already stored next to the colours: this
	 * class neither reads nor changes it.
	 *
	 * @param mixed $options The plugin's options.
	 * @return mixed
	 */
	public static function sanitizeOptions( $options ) {
		if ( ! is_array( $options ) || ! array_key_exists( self::KEY, $options ) ) {
			return $options;
		}

		if ( is_array( $options[ self::KEY ] ) ) {
			$options[ self::KEY ]['colors'] = self::sanitize( $options[ self::KEY ] )['colors'];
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
	 * Saves a palette's colours next to the plugin's other options.
	 *
	 * @param mixed $palette Palette.
	 * @return bool
	 */
	public static function save( $palette ) {
		$options = self::options();
		$stored  = self::stored();

		$options[ self::KEY ]           = null === $stored ? [] : $stored;
		$options[ self::KEY ]['colors'] = self::sanitize( $palette )['colors'];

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
		return [ 'colors' => self::ROLES ];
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
		return self::sanitize( self::stored() );
	}

	/**
	 * Validates a palette: a valid colour for every role, and nothing else.
	 *
	 * @param mixed $value Raw palette.
	 * @return array
	 */
	public static function sanitize( $value ) {
		$value  = is_array( $value ) ? $value : [];
		$colors = isset( $value['colors'] ) && is_array( $value['colors'] ) ? $value['colors'] : [];
		$clean  = [];

		// A missing or invalid role gets its default.
		foreach ( self::ROLES as $slug => $fallback ) {
			$color          = self::color( $colors[ $slug ] ?? '' );
			$clean[ $slug ] = '' === $color ? $fallback : $color;
		}

		return [ 'colors' => $clean ];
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
	 * The palette as CSS variables.
	 *
	 * @return string
	 */
	public static function css() {
		$css = '';

		foreach ( self::get()['colors'] as $slug => $color ) {
			$css .= self::PREFIX . $slug . ':' . $color . ';';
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
			'option'    => self::OPTION,
			'optionKey' => self::KEY,
			'styleId'   => self::HANDLE . '-inline-css',
		];

		wp_register_script( self::HANDLE, false, [], self::VERSION, false );
		wp_enqueue_script( self::HANDLE );
		wp_add_inline_script( self::HANDLE, 'window.apbGlobalColors = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';' );
	}
}
