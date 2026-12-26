<?php
/**
 * Plugin Name: Advanced Post Block
 * Description: Enhance your WordPress posts with customizable layouts, responsive design, and feature-rich elements.
 * Version: 2.7.1
 * Author: bPlugins
 * Author URI: https://bplugins.com
 * Plugin URI: https://bplugins.com/products/advanced-post-block/
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.txt
 * Text Domain: advanced-post-block
 * Requires at least: 6.5
 * Requires PHP: 7.4
 */

// ABS PATH
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

// The data cleanup, the uninstall callback includes/fs.php registers after a WP-CLI deactivation, and
// the cleanup for a delete without an administrator (WP-CLI). Loaded before anything else so they
// exist whenever WordPress loads this file to uninstall.
require_once __DIR__ . '/includes/Uninstall.php';
add_action( 'uninstall_' . plugin_basename( __FILE__ ), 'apb_uninstall_without_admin' );

/*
 * Advanced Post Block Pro contains everything this plugin does. While Pro is active this plugin
 * stays idle, so the block and its settings are never loaded twice. It never deactivates Pro, or
 * itself: the administrator decides which plugin to keep.
 */
$apb_pro_is_active = require __DIR__ . '/includes/pro-active.php';

if ( function_exists( 'apb_fs' ) || $apb_pro_is_active() ) {
	return; // Pro is active: this plugin stays idle and shows no notice.
} else {
	define( 'APB_VERSION', '2.7.1' );
	define( 'APB_DIR_URL', plugin_dir_url( __FILE__ ) );
	define( 'APB_DIR_PATH', plugin_dir_path( __FILE__ ) );
	define( 'APB_OPTIONS_KEY', 'apb_options' );

	require_once APB_DIR_PATH . 'includes/fs.php';
	require_once APB_DIR_PATH . 'includes/admin/ShortcodeRestController.php';
	require_once APB_DIR_PATH . 'includes/admin/CPT.php';
	require_once APB_DIR_PATH . 'includes/Posts.php';
	require_once APB_DIR_PATH . 'includes/Tracker.php';
	require_once APB_DIR_PATH . 'includes/Ajax.php';
	require_once APB_DIR_PATH . 'includes/Filter.php';
	require_once APB_DIR_PATH . 'includes/Rest.php';
	require_once APB_DIR_PATH . 'includes/Options.php';
	require_once APB_DIR_PATH . 'includes/Templates/Templates.php';
	require_once APB_DIR_PATH . 'includes/GlobalColors.php';

	// The plugin's own colour palette; blocks save a reference to it.
	\APB\GlobalColors::init();

	/**
	 * APBPlugin class
	 * Main plugin class responsible for initialization, enqueuing assets, and registering block types.
	 *
	 * @package APB
	 */
	class APBPlugin {
		/**
		 * Constructor.
		 * Registers hooks for plugin initialization and asset enqueuing.
		 */
		public function __construct() {
			add_action( 'init', [ $this, 'onInit' ] );
			add_filter( 'block_categories_all', [ $this, 'blockCategories' ] );
			add_action( 'admin_enqueue_scripts', [ $this, 'adminEnqueueScripts' ] );
			add_action( 'enqueue_block_editor_assets', [ $this, 'enqueueBlockEditorAssets' ] );
			add_action( 'enqueue_block_assets', [ $this, 'enqueueBlockAssets' ] );
			add_action( 'elementor/preview/enqueue_scripts', [ $this, 'elementorPreviewAssets' ] );
			add_filter( 'render_block_data', [ $this, 'renderBlockData' ] );

			add_filter( 'plugin_action_links', [ $this, 'pluginActionLinks' ], 10, 2 );
		}

		/**
		 * WordPress builds the wrapper's align class from the block's saved attributes as they are,
		 * before they are checked against block.json. A saved align other than the block's own wide
		 * or full would print as classes there (or warn, when it is not a string), so the block
		 * renders without it (the default).
		 *
		 * @param array $parsedBlock The parsed block.
		 * @return array
		 */
		public function renderBlockData( $parsedBlock ) {
			if ( 'ap-block/posts' === ( $parsedBlock['blockName'] ?? '' ) && is_array( $parsedBlock['attrs'] ?? null ) && array_key_exists( 'align', $parsedBlock['attrs'] ) && ! in_array( $parsedBlock['attrs']['align'], [ 'wide', 'full' ], true ) ) {
				unset( $parsedBlock['attrs']['align'] );
			}

			return $parsedBlock;
		}

		/**
		 * Adds custom action links to the plugin entry on the plugins page.
		 *
		 * @param array  $links  The existing action links.
		 * @param string $file   The plugin file name.
		 * @return array	Modified action links.
		 */
		public function pluginActionLinks( $links, $file ) {
			if ( plugin_basename( __FILE__ ) === $file ) {
				$helpDemosLink = admin_url( 'edit.php?post_type=apb&page=advanced-post-block#/welcome' );

				$links['help-and-demos'] = sprintf( '<a href="%s" style="%s">%s</a>', esc_url( $helpDemosLink ), 'color:#FF7A00;font-weight:bold', esc_html__( 'Help & Demos', 'advanced-post-block' ) );
			}

			return $links;
		}

		/**
		 * Initializes the plugin by registering the block type.
		 *
		 * @return void
		 */
		public function onInit() {
			self::registerLibraries();
			register_block_type( __DIR__ . '/build' );

			// Core registers the block.json script translations without a path, which
			// only resolves against WP_LANG_DIR - point them at the plugin's languages folder too.
			wp_set_script_translations( 'ap-block-posts-editor-script', 'advanced-post-block', APB_DIR_PATH . 'languages' );
			wp_set_script_translations( 'ap-block-posts-view-script', 'advanced-post-block', APB_DIR_PATH . 'languages' );

			// A font chosen in the block's Typography settings loads from Google Fonts only after an
			// administrator turned that on (Help & Demos > Settings). Until then the scripts never add
			// the Google Fonts link and nothing is requested from Google. The editor gets the same
			// flag in enqueueBlockEditorAssets(); the two scripts never share a page.
			wp_add_inline_script(
				'ap-block-posts-view-script',
				sprintf( 'const apbgooglefonts = %s;', wp_json_encode( \APB\Options::googleFonts() ) ),
				'before'
			);

			// Titles, excerpts and meta text have no colour of their own and use the theme's. Once an
			// administrator saves a palette they follow it too. Not before: a var()
			// without a value would make them inherit instead of using the theme's colours. A colour
			// picked in the block is printed under the block's id and still wins.
			if ( \APB\GlobalColors::isSaved() ) {
				wp_add_inline_style(
					'ap-block-posts-style',
					'.wp-block-ap-block-posts .apbTitle,.wp-block-ap-block-posts .apbTitle a{color:var(--apb-color-heading)}'
					. '.wp-block-ap-block-posts .apbExcerpt{color:var(--apb-color-text)}'
					. '.wp-block-ap-block-posts .apbMeta .apbMetaItem{color:var(--apb-color-muted)}'
					. '.wp-block-ap-block-posts .apbMeta .apbMetaItem svg{fill:var(--apb-color-muted);color:var(--apb-color-muted)}'
					. '.wp-block-ap-block-posts .apbFilterLabel{color:var(--apb-color-heading)}'
					. '.wp-block-ap-block-posts .apbFilterResultCount{color:var(--apb-color-muted)}'
				);
			}
		}

		/**
		 * Registers custom block categories.
		 *
		 * @param array $categories The existing block categories.
		 * @return array Modified block categories.
		 */
		public function blockCategories( $categories ) {
			// After the core categories, so the inserter keeps them on top.
			return array_merge(
				$categories,
				[
					[
						'slug'	=> 'APBlock',
						'title'	=> __( 'Advanced Post Block', 'advanced-post-block' ),
					],
				]
			);
		}

		/**
		 * Enqueues scripts and styles for the admin dashboard.
		 *
		 * @param string $hook The current admin page hook.
		 * @return void
		 */
		public function adminEnqueueScripts( $hook ) {
			if ( strpos( $hook, 'advanced-post-block' ) ) {
				wp_enqueue_style( 'apb-admin-dashboard', APB_DIR_URL . 'build/admin/dashboard.css', [], APB_VERSION );

				$asset_file = include APB_DIR_PATH . 'build/admin/dashboard.asset.php';
				wp_enqueue_script( 'apb-admin-dashboard', APB_DIR_URL . 'build/admin/dashboard.js', array_merge( $asset_file['dependencies'], [ 'wp-util', 'wp-core-data' ] ), APB_VERSION, true ); // wp-core-data: Our Plugins reads the installed plugins from the core store.
				wp_set_script_translations( 'apb-admin-dashboard', 'advanced-post-block', APB_DIR_PATH . 'languages' );
			}
		}

		/**
		 * Enqueues assets for the block editor.
		 *
		 * @return void
		 */
		public function enqueueBlockEditorAssets() {
			$google_fonts = \APB\Options::googleFonts();

			wp_add_inline_script(
				'ap-block-posts-editor-script',
				sprintf(
					'const apbpricingurl = %s; const apbgooglefonts = %s; const apbgooglefontsurl = %s;',
					// The Pricing tab is for administrators only: other roles get the public pricing page.
					wp_json_encode( current_user_can( 'manage_options' ) ? admin_url( 'edit.php?post_type=apb&page=advanced-post-block#/pricing' ) : 'https://bplugins.com/products/advanced-post-block/pricing/' ),
					wp_json_encode( $google_fonts ),
					// While Google Fonts are off, the Typography controls link administrators to the setting.
					wp_json_encode( ! $google_fonts && current_user_can( 'manage_options' ) ? admin_url( 'edit.php?post_type=apb&page=advanced-post-block#/settings' ) : '' )
				),
				'before'
			);

			// The build lists the packages the library imports; wp-util adds wp.ajax, which it calls as a global.
			$template_asset = include APB_DIR_PATH . 'build/template-library.asset.php';
			wp_enqueue_script( 'apb-template-library-script', APB_DIR_URL . 'build/template-library.js', array_merge( $template_asset['dependencies'], [ 'wp-util' ] ), $template_asset['version'], false );
			wp_set_script_translations( 'apb-template-library-script', 'advanced-post-block', APB_DIR_PATH . 'languages' );

			wp_enqueue_style( 'apb-template-library-style', APB_DIR_URL . 'build/template-library.css', [], APB_VERSION );

			wp_add_inline_script(
				'apb-template-library-script',
				sprintf(
					'const apbtemplatenonce = %s; const apbtemplateconsent = %s;',
					wp_json_encode( wp_create_nonce( 'apb_template' ) ),
					wp_json_encode(
						[
							// The library contacts the template server only after an administrator connects it.
							'granted'	=> \APB\Templates\Templates::has_consent(),
							'canGrant'	=> current_user_can( 'manage_options' ),
						]
					)
				),
				'before'
			);
		}

		/**
		 * Loads the block's frontend script and style in Elementor's editor preview. Elementor renders a
		 * widget there by AJAX, so when the first [apb] shortcode is added to a page that had none,
		 * render_block() enqueues them in that request and they never reach the preview: the grid
		 * would stay on "Loading posts…". Runs only when Elementor fires its preview hook.
		 *
		 * @return void
		 */
		public function elementorPreviewAssets() {
			$blockType = \WP_Block_Type_Registry::get_instance()->get_registered( 'ap-block/posts' );
			if ( ! $blockType ) {
				return;
			}

			// The handles WordPress registered from block.json (viewScript and style).
			foreach ( $blockType->view_script_handles as $handle ) {
				wp_enqueue_script( $handle );
			}
			foreach ( $blockType->style_handles as $handle ) {
				wp_enqueue_style( $handle );
			}

			// The REST address view.js trusts, printed once per page: render.php skips it once it is there.
			$before = wp_scripts()->get_data( 'ap-block-posts-view-script', 'before' );
			if ( ! is_array( $before ) || ! preg_grep( '/^var apbViewConfig = /', array_filter( $before, 'is_string' ) ) ) {
				wp_add_inline_script( 'ap-block-posts-view-script', 'var apbViewConfig = ' . wp_json_encode( [ 'restUrl' => \APB\Rest::url() ], JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
			}

			// Every layout library, as in the block editor: the preview can't tell which layout a grid
			// added later will use.
			self::registerLibraries();
			wp_enqueue_script( 'apb-easy-ticker' );
			wp_enqueue_script( 'apb-swiper' );
			wp_enqueue_style( 'apb-swiper' );
			wp_enqueue_script( 'apb-masonry' );
		}

		/**
		 * Enqueues assets shared by the editor and frontend.
		 *
		 * @return void
		 */
		public function enqueueBlockAssets() {
			self::registerLibraries();
		}

		/**
		 * Registers the layout libraries. Each is its own file, loaded on the frontend only when a
		 * block uses its layout (see render.php); the editor loads them all (see block.json).
		 *
		 * @return void
		 */
		public static function registerLibraries() {
			if ( wp_script_is( 'apb-easy-ticker', 'registered' ) ) {
				return;
			}

			// Ticker layout: jQuery Easy Ticker, https://github.com/vaakash/jquery-easy-ticker.
			wp_register_script( 'apb-easy-ticker', APB_DIR_URL . 'public/js/easy-ticker.min.js', [ 'jquery' ], '3.5.0', true );

			// Slider and News Ticker layouts: Swiper, https://github.com/nolimits4web/swiper.
			wp_register_script( 'apb-swiper', APB_DIR_URL . 'public/js/swiper-bundle.min.js', [], '14.5.0', true );
			wp_register_style( 'apb-swiper', APB_DIR_URL . 'public/css/swiper-bundle.min.css', [], '14.5.0' );

			// Masonry layout: react-responsive-masonry, https://github.com/cedricdelpoux/react-responsive-masonry.
			// Its browser build reads prop types from a global PropTypes, which WordPress doesn't load.
			// It only uses them to describe its props, so a no-op stand-in (what prop-types itself
			// ships for production) is set for the moment the file runs, then removed.
			wp_register_script( 'apb-masonry', APB_DIR_URL . 'public/js/react-responsive-masonry.min.js', [ 'react' ], '2.9.1', true );
			wp_add_inline_script(
				'apb-masonry',
				'window.apbPropTypesStandIn=!window.PropTypes;if(window.apbPropTypesStandIn){var apbNoop=function(){};apbNoop.isRequired=apbNoop;var apbOf=function(){return apbNoop;};window.PropTypes={any:apbNoop,array:apbNoop,bigint:apbNoop,bool:apbNoop,func:apbNoop,number:apbNoop,object:apbNoop,string:apbNoop,symbol:apbNoop,node:apbNoop,element:apbNoop,elementType:apbNoop,arrayOf:apbOf,instanceOf:apbOf,objectOf:apbOf,oneOf:apbOf,oneOfType:apbOf,shape:apbOf,exact:apbOf,checkPropTypes:apbNoop,resetWarningCache:apbNoop};}',
				'before'
			);
			wp_add_inline_script( 'apb-masonry', 'if(window.apbPropTypesStandIn){delete window.PropTypes;}delete window.apbPropTypesStandIn;', 'after' );
		}

		/**
		 * Renders the dashboard container for the React app.
		 *
		 * @return void
		 */
		public static function renderDashboard() {
			?>
			<div
				id='apbDashboard'
				data-info='
				<?php
				echo esc_attr(
					wp_json_encode(
						[
							'version' => APB_VERSION,
							'adminUrl' => admin_url(),
							'currentUser' => [
								'name' => wp_get_current_user()->display_name,
							],
							'deleteDataOnUninstall' => (bool) \APB\Options::getOptions()['delete_data_on_uninstall'],
							'uninstallNonce' => wp_create_nonce( 'apbSaveUninstallOption' ),
							'googleFonts' => \APB\Options::googleFonts(),
							'googleFontsNonce' => wp_create_nonce( 'apbSaveGoogleFonts' ),
							'viewCounter' => \APB\Options::viewCounter(),
							'viewCounterNonce' => wp_create_nonce( 'apbSaveViewCounter' ),
						],
						// Escaped quotes and ampersands: esc_attr() keeps existing entities, so an entity in the
						// display name would otherwise end the JSON string after the browser decodes it.
						JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
					)
				);
				?>
				'
			></div>
			<?php
		}
	}
	new APBPlugin();
}