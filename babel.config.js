// Mirrors the default @wordpress/scripts babel setup, adding two i18n steps:
// - bpl-tools' strings get this plugin's text domain, so its translations apply to them
// - makepot extracts the strings from source during build, and the i18n-pot script merges
//   that JS POT into the main one. wp-cli's make-pot can parse build/*.js as well (no Ace
//   editor is bundled any more), but the pipeline is built on the babel POT: bpl-tools'
//   normalize-js-pot.js files its strings under the bundles' handles and
//   src/build-tools/prune-js-pot.js drops strings tree shaking removed, before the merge.
// Unit tests (Jest sets NODE_ENV=test) only load a few files, so makepot stays off there: it
// would rewrite the POT with just their strings.
module.exports = api => ({
	presets: ['@wordpress/babel-preset-default'],
	plugins: [
		['../bpl-tools/i18n/babel-plugin-text-domain', { domain: 'advanced-post-block' }],
		...(api.env('test') ? [] : [['@wordpress/babel-plugin-makepot', { output: 'languages/advanced-post-block-js.pot' }]])
	]
});
