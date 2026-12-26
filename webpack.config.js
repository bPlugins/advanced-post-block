const fs = require('fs');
const path = require('path');
const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const ESLintPlugin = require('eslint-webpack-plugin');
const postcss = require('postcss');
const { Compilation, sources } = require('webpack');
const AssetPhpGuardPlugin = require('./src/build-tools/asset-php-guard-plugin');

// Lint while building from the GitHub repository. The WordPress.org zip leaves out the hidden
// .eslintrc.js, so a build from the zip skips linting instead of failing.
const hasESLintConfig = fs.existsSync(path.resolve(__dirname, '.eslintrc.js'));

/**
 * CleanCSSPlugin: cleans the stylesheets webpack writes, after Sass and before minifying.
 *
 * The shared bpl-tools components bring styles that APB doesn't use, and some that would change
 * WordPress's own editor or any element with a common class name. This plugin removes or scopes
 * those rules in the built files, so bpl-tools itself stays unchanged.
 *
 * Options, keyed by the CSS file name (e.g. 'index.css'):
 * - remove:    RegExps tested against each selector of a rule; matching selectors are dropped, and the
 *              rule when none are left.
 * - scope:     [{ match: RegExp, prefix: String }]; a matching selector gets the prefix in front of it.
 * - keyframes: { oldName: 'newName' }; renames @keyframes and the animations that use them.
 * - customProperties: { '--old-prefix-': '--new-prefix-' }; renames custom properties with that prefix,
 *              where they are declared and in every var() that reads them.
 * - dropUnusedKeyframes: true removes the @keyframes no animation in the file uses (after the removals).
 */
const CLEAN_CSS = 'APBCleanCSSPlugin';

const escapeRegExp = str => str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

const cleaner = ({ remove = [], scope = [], keyframes = {}, customProperties = {}, dropUnusedKeyframes = false }) => ({
	postcssPlugin: 'apb-clean-css',
	Once(root) {
		const renames = Object.entries(keyframes).map(([from, to]) => [new RegExp(`(^|[\\s,])${escapeRegExp(from)}(?=$|[\\s,])`, 'g'), to]);
		const propRenames = Object.entries(customProperties).map(([from, to]) => [new RegExp(`(^|[^\\w-])${escapeRegExp(from)}`, 'g'), to]);

		root.walkRules(rule => {
			// Selectors inside @keyframes are percentages, not element selectors.
			if ('atrule' === rule.parent?.type && /keyframes$/i.test(rule.parent.name)) {
				return;
			}

			// Patterns are written for single spaces, as the minified file has them.
			const selectors = rule.selectors
				.map(selector => selector.replace(/\s+/g, ' ').trim())
				.filter(selector => !remove.some(pattern => pattern.test(selector)))
				.map(selector => {
					const scoped = scope.find(({ match }) => match.test(selector));
					return scoped ? `${scoped.prefix}${selector}` : selector;
				});

			if (!selectors.length) {
				const parent = rule.parent;
				rule.remove();

				// Drop an at-rule (e.g. @media) the removal left empty.
				if (parent && 'atrule' === parent.type && !parent.nodes.length) {
					parent.remove();
				}
				return;
			}

			rule.selectors = selectors;
		});

		if (renames.length) {
			root.walkAtRules(/keyframes$/i, atRule => {
				renames.forEach(([pattern, to]) => {
					atRule.params = atRule.params.replace(pattern, `$1${to}`);
				});
			});

			root.walkDecls(/^(-webkit-)?animation(-name)?$/i, decl => {
				renames.forEach(([pattern, to]) => {
					decl.value = decl.value.replace(pattern, `$1${to}`);
				});
			});
		}

		if (propRenames.length) {
			root.walkDecls(decl => {
				propRenames.forEach(([pattern, to]) => {
					decl.prop = decl.prop.replace(pattern, `$1${to}`);
					decl.value = decl.value.replace(pattern, `$1${to}`);
				});
			});
		}

		// @keyframes whose rules were removed above (no animation in the file uses them).
		if (dropUnusedKeyframes) {
			const used = new Set();
			root.walkDecls(/^(-webkit-)?animation(-name)?$/i, decl => {
				decl.value.split(/[\s,]+/).forEach(token => used.add(token));
			});

			root.walkAtRules(/keyframes$/i, atRule => {
				if (!used.has(atRule.params.trim())) {
					atRule.remove();
				}
			});
		}
	}
});

class CleanCSSPlugin {
	constructor(files = {}) {
		this.files = files;
	}

	apply(compiler) {
		compiler.hooks.thisCompilation.tap(CLEAN_CSS, compilation => {
			compilation.hooks.processAssets.tapPromise({ name: CLEAN_CSS, stage: Compilation.PROCESS_ASSETS_STAGE_OPTIMIZE }, async assets => {
				for (const file of Object.keys(assets)) {
					const options = this.files[file];
					if (!options) {
						continue;
					}

					const { source, map } = compilation.getAsset(file).source.sourceAndMap();
					const result = await postcss([cleaner(options)]).process(source.toString(), {
						from: file,
						to: file,
						map: map ? { prev: map, inline: false, annotation: false, sourcesContent: true } : false
					});

					compilation.updateAsset(file, map ?
						new sources.SourceMapSource(result.css, file, result.map.toJSON()) :
						new sources.RawSource(result.css)
					);
				}
			});
		});
	}
}

// Immer's production error message links to a bit.ly short URL; WordPress.org asks plugins not to
// use URL shorteners, so the bundles point at the same error list on GitHub instead.
const SHORT_URLS = {
	'https://bit.ly/3cXEKWf': 'https://github.com/immerjs/immer/blob/main/src/utils/errors.ts'
};

class ExpandShortUrlsPlugin {
	apply(compiler) {
		compiler.hooks.thisCompilation.tap('ExpandShortUrls', compilation => {
			compilation.hooks.processAssets.tap({ name: 'ExpandShortUrls', stage: Compilation.PROCESS_ASSETS_STAGE_OPTIMIZE }, assets => {
				for (const file of Object.keys(assets).filter(f => f.endsWith('.js'))) {
					const original = compilation.getAsset(file).source;
					const code = original.source().toString();
					const replaced = new sources.ReplaceSource(original);
					for (const [short, full] of Object.entries(SHORT_URLS)) {
						for (let i = code.indexOf(short); -1 !== i; i = code.indexOf(short, i + short.length)) {
							replaced.replace(i, i + short.length - 1, full);
						}
					}
					if (replaced.getReplacements().length) {
						compilation.updateAsset(file, replaced);
					}
				}
			});
		});
	}
}

const plugins = defaultConfig.plugins.filter(p => {
	if (Object.values(p).length === 2 && Object.values(p)?.[1]['filename'] && Object.values(p)?.[1]['filename'] === '[name]-rtl.css') {
		return false;
	}
	return true;
});

module.exports = {
	...defaultConfig,
	entry: {
		...defaultConfig.entry(),
		'admin/dashboard': './src/admin/dashboard.js',
		'admin/post': './src/admin/post.js',
		'template-library': './src/template-library/index.js'
	},
	plugins: [
		...plugins,
		new CleanCSSPlugin({
			// Editor styles from the bpl-tools components
			'index.css': {
				remove: [
					// Rules that would change WordPress's own editor
					/^\.edit-post-visual-editor \.editor-styles-wrapper$/,
					/^(\.block-editor-block-list__block|\.wp-block)\[data-align=["']?full["']?\]$/,
					/^\.components-button\.has-icon \.dashicon$/,
					// Components and upsells APB doesn't render
					/\.onSale\b/,
					/^\.bPlNowEditing\b/,
					/\.CalendarDay/,
					/^\.bPlToolbar\b/,
					/^\.bPlCustomPopover/,
					/^\.bPlMediaArea\b/,
					/^\.bPlPanelBody \.flex[1-6]$/,
					/\.help \.rateUs\b/,
					// bpl-tools' block icon colour (global, !important); APB's icon sets its foreground instead
					/svg\.bPlBlockIcon\b/,
					// Classes no APB component renders
					/\.(bPlAutoTab|bPlColorPopover|bPlMediaPlaceholder|bPlUrlInput|bplItemTitle)(?![\w-])/,
					/\.helpItem(?![\w-])/,
					/\.bPlTabPanel\.mini(?![\w-])/,
					// Notice styles APB never uses (it shows info, warning and premium notices) and the
					// date picker's navigation buttons (APB has no date picker)
					/\.bPlNotice\.(success|danger)(?![\w-])/,
					/DayPickerNavigation/,
					// Spacing utility sizes APB doesn't use
					/^\.(bPlGap0|bPlGap3|bPlGap10|bPlGap15|bPlGap20|bPlGap35|bPlMT0|bPlMT3|bPlMT30|bPlMT35|bPlMB0|bPlMB3|bPlMB10|bPlMB15|bPlMB30|bPlMB35|bPlML\d+|bPlMR\d+)$/
				],
				scope: [
					// The spacing utilities apply only inside the block's settings panels and popovers.
					{ match: /^\.bPl(Gap|MT|MB|ML|MR)\d+$/, prefix: ':where(.bPlPanelBody, .bPlDropdownPopover, .bPlInspectorInfo) ' },
					// The sortable list lives in the block inspector only.
					{ match: /^\.bplSortableListItem\b/, prefix: ':where(.block-editor-block-inspector) ' }
				],
				keyframes: {
					bPlDeviceControlReveal: 'apbDeviceControlReveal',
					bPlIconLibraryOpen: 'apbIconLibraryOpen',
					bPlLoadingSpin: 'apbLoadingSpin'
				}
			},
			'template-library.css': {
				remove: [/\.templateProBadge\b/],
				// The library's spinner and centring helper apply only in the library (its button and its modal).
				scope: [{ match: /^\.bPl(Spinner|PlaceCenter)\b/, prefix: ':where(#bpl-template-library-portal, .apbTemplateLibrary) ' }],
				keyframes: { bPlTemplatesSlideUp: 'apbTemplatesSlideUp' }
			},
			// Dashboard styles from the bpl-tools admin components
			'admin/dashboard.css': {
				remove: [
					// Video modal, old dashboard layout and the fetching Pricing / Feature Comparison pages:
					// the free dashboard links its videos and bundles its plan data.
					/\.(bPlVideoModal\w*|closeModal|bPlDashboardContainer|bPlDashboardButtons|bPlDashboardDemosGallery|bPlDashboardPricingLoading|bPlDashboardFeatureCompareLoading)(?![\w-])/,
					/\.(pricingMultiPlanFeatures|pricingFeatureCheck|pricingLicense\w*|pricingLoadingSpinner|fcSpinner)(?![\w-])/,
					// Demo toolbar actions, white / outline button variants and the 'fixing' changelog type:
					// the dashboard renders none of them (its changelog maps 'fixing' to 'fix').
					/\.toolbar \.actions(?![\w-])/,
					/\.bPlButton\.variant-\w+\.(white|outline)(?![\w-])/,
					/\.changelog\.fixing(?![\w-])/
				],
				// Library-named globals get the plugin's own prefix: the brand colours that
				// src/admin/dashboard.scss sets on :root (no script reads or sets them) and the animations.
				customProperties: { '--bpl-dashboard-': '--apb-dashboard-' },
				keyframes: {
					bPlOverviewPulse: 'apbOverviewPulse',
					bplSettingsPop: 'apbSettingsPop',
					bplSettingsToastIn: 'apbSettingsToastIn',
					bPlVideoBtnSlideInLeft: 'apbVideoBtnSlideInLeft',
					bPlVideoBtnSlideInRight: 'apbVideoBtnSlideInRight'
				},
				dropUnusedKeyframes: true
			}
		}),
		new ExpandShortUrlsPlugin(),
		// The generated build/**/*.asset.php files stop when WordPress is not loaded.
		new AssetPhpGuardPlugin(),
		...(hasESLintConfig ? [new ESLintPlugin()] : [])
	],
	module: {
		...defaultConfig.module,
		rules: [
			...defaultConfig.module.rules,
			// The free plugin shows a trend-up icon, not the bpl-tools crown, on its Pro notices and buttons.
			{
				test: /bpl-tools[\\/](Admin[\\/])?utils[\\/]icons\.js$/,
				enforce: 'pre',
				use: [path.resolve(__dirname, 'src/build-tools/trend-up-icon-loader.js')]
			},
			// The colour panel's upgrade note names only what Pro adds: the free plugin sets any colour.
			{
				test: /bpl-tools[\\/]GlobalColors[\\/]Panel\.js$/,
				enforce: 'pre',
				use: [path.resolve(__dirname, 'src/build-tools/global-colors-note-loader.js')]
			},
			// A package the bpl-tools files (../bpl-tools) import comes from this plugin's node_modules
			// first, so the bundles get the versions this plugin's package-lock.json pins rather than
			// bpl-tools/node_modules' copy; packages this plugin doesn't list still come from bpl-tools.
			// Scoped to bpl-tools' own files: a global resolve.modules with an absolute path first would
			// also make every package take the top-level copy of its own dependencies over the nested
			// version it needs (react-router's cookie 1.x).
			{
				test: /[\\/]bpl-tools[\\/]/,
				exclude: /[\\/]node_modules[\\/]/,
				resolve: { modules: [path.resolve(__dirname, 'node_modules'), 'node_modules'] }
			}
		]
	},
	optimization: {}
};