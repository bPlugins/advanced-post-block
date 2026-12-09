// Mirrors the default @wordpress/scripts babel setup, adding two i18n steps:
// - bpl-tools' strings get this plugin's text domain, so its translations apply to them
// - makepot extracts the strings from source during build. wp-cli's make-pot can't
//   parse build/index.js (the inlined Ace editor breaks its JS parser), so the
//   JS POT is generated here and merged in the i18n-pot script.
// Unit tests (Jest sets NODE_ENV=test) only load a few files, so makepot stays off there: it
// would rewrite the POT with just their strings.
module.exports = api => ({
	presets: ['@wordpress/babel-preset-default'],
	plugins: [
		['../bpl-tools/i18n/babel-plugin-text-domain', { domain: 'advanced-post-block' }],
		...(api.env('test') ? [] : [['@wordpress/babel-plugin-makepot', { output: 'languages/advanced-post-block-js.pot' }]])
	]
});
