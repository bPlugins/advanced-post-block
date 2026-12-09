<?php
/**
 * Prints, as JSON, which copies of the plugin loaded in this request: run by tests/ci/coexist.sh as
 * `wp eval-file coexist-inspect.php <folder> <folder> <block name>`.
 *
 * @package APB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$folders = array_slice( $args, 0, 2 );
$block   = $args[2] ?? '';
$loaded  = array_fill_keys( $folders, 0 );
foreach ( get_included_files() as $file ) {
	foreach ( $folders as $folder ) {
		if ( false !== strpos( $file, '/plugins/' . $folder . '/' ) && false === strpos( $file, '/tests/ci/' ) ) {
			++$loaded[ $folder ];
		}
	}
}

$type = WP_Block_Type_Registry::get_instance()->get_registered( $block );
echo wp_json_encode(
	array(
		'php'           => PHP_VERSION,
		'active'        => array_values( (array) get_option( 'active_plugins', array() ) ),
		'loaded'        => $loaded,
		'block'         => (bool) $type,
		'block_from'    => $type && ! empty( $type->editor_script_handles ) ? wp_scripts()->registered[ $type->editor_script_handles[0] ]->src ?? '' : '',
	)
);
echo "\n";
