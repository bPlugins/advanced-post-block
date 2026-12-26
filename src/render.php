<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

$prefix = 'apbAdvancedPosts';
$apbId = wp_unique_id( "$prefix-" );

// Icon attributes carry inline SVG. Clean them here so a Contributor can't
// store markup that runs when the frontend injects it. The JSON below is also
// hex-encoded so stored HTML entities can't decode back into tags.
if ( isset( $attributes['readMore'] ) && is_array( $attributes['readMore'] ) ) {
	$attributes['readMore']['icon'] = APB\Functions::sanitizeIcon( $attributes['readMore']['icon'] ?? '' );
}
if ( isset( $attributes['accordion'] ) && is_array( $attributes['accordion'] ) ) {
	$attributes['accordion']['indicatorIconUp'] = APB\Functions::sanitizeSvg( $attributes['accordion']['indicatorIconUp'] ?? '' );
	$attributes['accordion']['indicatorIconDown'] = APB\Functions::sanitizeSvg( $attributes['accordion']['indicatorIconDown'] ?? '' );
}

// The fallback image goes into an <img src> in the browser: http(s) addresses only.
if ( isset( $attributes['image'] ) && is_array( $attributes['image'] ) && isset( $attributes['image']['defaultImage'] ) ) {
	$attributes['image']['defaultImage'] = is_string( $attributes['image']['defaultImage'] ) ? esc_url_raw( $attributes['image']['defaultImage'], [ 'http', 'https' ] ) : '';
}

$layout = $attributes['layout'] ?? '';
// Only the alignments the block offers: anything else saved on it would print as classes.
$align = in_array( $attributes['align'] ?? null, [ 'wide', 'full' ], true ) ? $attributes['align'] : 'wide';

// The frontend filter. Its settings are cleaned here, and the query is signed, so the browser
// can send the query back without being able to change it.
$apbPostType = is_string( $attributes['postType'] ?? null ) ? $attributes['postType'] : 'post';
$apbFilterStyles = $attributes['frontendFilter']['styles'] ?? null;
$apbFilter = APB\Filter::normalize( $attributes['frontendFilter'] ?? [], $apbPostType );
$apbFilter['enabled'] = $apbFilter['enabled'] && APB\Filter::supportsLayout( $layout );

// The server pages by at most this many posts; the browser does its page math with the same number.
// A negative count (blocks saved before "All" had its own setting) is "All", in both.
$apbPerPage = APB\Posts::perPage( $attributes ?? [] );
$attributes['postsPerPage'] = $apbPerPage;
$attributes['isPostsPerPageAll'] = -1 === $apbPerPage;

$apbQueryAttr = APB\Posts::queryAttr( $attributes ?? [] );
$apbQuery = APB\Filter::pack(
	[
		'query' => $apbQueryAttr,
		'filter' => $apbFilter,
	]
);
$apbRequest = [
	'url'		=> APB\Rest::url(),
	'query'		=> $apbQuery,
	'sig'		=> APB\Filter::sign( $apbQuery ),
	'facets'	=> $apbFilter['enabled'] ? APB\Filter::facets( $apbQueryAttr, $apbFilter, ! wp_is_serving_rest_request() && ! is_user_logged_in() ) : null, // The block renderer route takes request attributes, and a logged-in visitor's choices are not shared: never cache those.
];

// Page 1 with nothing picked goes out with the page, read from the signed query the way the REST
// route reads it, so view.js can show the posts without asking for them again.
$apbInitial = APB\Rest::firstPage( $apbQuery, ! wp_is_serving_rest_request() );
if ( null !== $apbInitial ) {
	$apbRequest['initial'] = $apbInitial;
}

// view.js sends requests only to this address, never to one taken from a block's own data: a
// Contributor can type a look-alike block wrapper into a Custom HTML block. Printed once per page.
$apbViewHandle = 'ap-block-posts-view-script';
$apbViewBefore = wp_scripts()->get_data( $apbViewHandle, 'before' );
if ( ! is_array( $apbViewBefore ) || ! preg_grep( '/^var apbViewConfig = /', array_filter( $apbViewBefore, 'is_string' ) ) ) {
	wp_add_inline_script( $apbViewHandle, 'var apbViewConfig = ' . wp_json_encode( [ 'restUrl' => APB\Rest::url() ], JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
}

$attributes['frontendFilter'] = is_array( $apbFilterStyles ) ? array_merge( $apbFilter, [ 'styles' => $apbFilterStyles ] ) : $apbFilter;

// Each layout library loads only on pages that use its layout.
APBPlugin::registerLibraries();

if ( 'ticker' === $layout ) {
	wp_enqueue_script( 'apb-easy-ticker' );
}

if ( 'slider' === $layout || 'newsTicker' === $layout ) {
	wp_enqueue_script( 'apb-swiper' );
	wp_enqueue_style( 'apb-swiper' );
}

if ( 'masonry' === $layout ) {
	wp_enqueue_script( 'apb-masonry' );
}

$skeletonAllowedTags = [
	'div'		=> [
		'class' => [],
		'id' => [],
		'role' => [],
		'style' => [],
		'aria-busy' => [],
		'aria-hidden' => [],
	],
	'article'	=> [
		'class' => [],
		'aria-hidden' => [],
		'style' => [],
	],
	'span'		=> [
		'class' => [],
		'style' => [],
	],
];
?>
<div
	<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() is properly escaped ?>
	<?php echo get_block_wrapper_attributes( [ 'class' => "align$align" ] ); ?>
	id='<?php echo esc_attr( $apbId ); ?>'
	data-nonce='<?php echo esc_attr( wp_json_encode( wp_create_nonce( APB\Ajax::NONCE_ACTION ) ) ); ?>'
	data-attributes='<?php echo esc_attr( wp_json_encode( APB\Functions::withoutFontLinks( $attributes ?? [] ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>'
	data-request='<?php echo esc_attr( wp_json_encode( $apbRequest, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>'
>
	<?php echo wp_kses( APB\Posts::loadingPlaceholder( $attributes ?? [], 'apb' ), $skeletonAllowedTags ); ?>
</div>