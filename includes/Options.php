<?php
namespace APB;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Options class
 * Handles plugin options and related AJAX requests.
 *
 * @package APB
 */
class Options {
	/**
	 * Constructor.
	 * Registers options-related hooks.
	 */
	public function __construct() {
		add_action( 'wp_ajax_apbSaveUninstallOption', [ $this, 'saveUninstallOption' ] );
		add_action( 'wp_ajax_apbSaveViewCounter', [ $this, 'saveViewCounter' ] );

		// Settles the view counter's default before anything saves the options (see viewCounter()).
		add_action( 'init', [ self::class, 'viewCounter' ], 1 );
		add_action( 'wp_ajax_apbSaveGoogleFonts', [ $this, 'saveGoogleFonts' ] );
	}

	/**
	 * Retrieves all plugin options, merged with defaults.
	 *
	 * @return array The plugin options.
	 */
	public static function getOptions() {
		$defaults = [
			'delete_data_on_uninstall' => false,
			// Whether an administrator connected the Template Library to the template server. Off until they do.
			'template_consent' => false,
			// Whether fonts chosen in a block's Typography settings load from Google Fonts. Off until an administrator turns it on.
			'google_fonts' => false,
		];

		$options = get_option( APB_OPTIONS_KEY, [] );

		return wp_parse_args( $options, $defaults );
	}

	/**
	 * Updates plugin options.
	 *
	 * @param array $new_options The options to update.
	 * @return bool True on success, false on failure.
	 */
	public static function updateOptions( $new_options ) {
		$options = self::getOptions();
		$updated_options = array_merge( $options, $new_options );
		return update_option( APB_OPTIONS_KEY, $updated_options );
	}

	/**
	 * Saves the "delete data on uninstall" option via AJAX.
	 *
	 * @return void
	 */
	public function saveUninstallOption() {
		check_ajax_referer( 'apbSaveUninstallOption', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'advanced-post-block' ) );
		}

		$enabled = isset( $_POST['enabled'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

		self::updateOptions( [ 'delete_data_on_uninstall' => $enabled ] );

		wp_send_json_success(
			[
				'enabled' => $enabled,
				'message' => $enabled
					? __( 'All plugin data will be deleted when uninstalled.', 'advanced-post-block' )
					: __( 'Plugin data will be preserved when uninstalled.', 'advanced-post-block' ),
			]
		);
	}

	/**
	 * Whether an administrator allowed fonts to load from Google Fonts.
	 *
	 * @return bool
	 */
	public static function googleFonts() {
		return (bool) self::getOptions()['google_fonts'];
	}

	/**
	 * Saves the "Load Google Fonts" option via AJAX.
	 *
	 * @return void
	 */
	public function saveGoogleFonts() {
		check_ajax_referer( 'apbSaveGoogleFonts', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'advanced-post-block' ) );
		}

		$enabled = isset( $_POST['enabled'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

		self::updateOptions( [ 'google_fonts' => $enabled ] );

		wp_send_json_success(
			[
				'enabled' => $enabled,
				'message' => $enabled
					? __( 'Google Fonts are on. Fonts chosen in the blocks now load from Google.', 'advanced-post-block' )
					: __( 'Google Fonts are off. Nothing is loaded from Google.', 'advanced-post-block' ),
			]
		);
	}

	/**
	 * Whether the plugin counts post views ("Count post views" on the Settings page).
	 *
	 * Off on new sites. The first time this runs after an update, it is switched on if posts already
	 * have view counts, so a site that used the counter keeps it.
	 *
	 * @return bool
	 */
	public static function viewCounter() {
		$options = get_option( APB_OPTIONS_KEY, [] );

		if ( is_array( $options ) && array_key_exists( 'view_counter', $options ) ) {
			return (bool) $options['view_counter'];
		}

		$counted = (bool) get_posts(
			[
				'post_type'              => 'any',
				'post_status'            => 'any',
				'meta_key'               => 'apb_post_views_count', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs once.
				'fields'                 => 'ids',
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'suppress_filters'       => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]
		);

		self::updateOptions( [ 'view_counter' => $counted ] );

		return $counted;
	}

	/**
	 * Saves the "Count post views" option via AJAX.
	 *
	 * @return void
	 */
	public function saveViewCounter() {
		check_ajax_referer( 'apbSaveViewCounter', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'advanced-post-block' ) );
		}

		$enabled = isset( $_POST['enabled'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

		self::updateOptions( [ 'view_counter' => $enabled ] );

		wp_send_json_success(
			[
				'enabled' => $enabled,
				'message' => $enabled
					? __( 'Post views are counted.', 'advanced-post-block' )
					: __( 'Post views are not counted. Existing counts are kept.', 'advanced-post-block' ),
			]
		);
	}
}
new Options();
