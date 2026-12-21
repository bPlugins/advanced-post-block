const fs = require('fs');
const path = require('path');
const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const ESLintPlugin = require('eslint-webpack-plugin');
const postcss = require('postcss');
const { Compilation, sources } = require('webpack');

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
 */
const CLEAN_CSS = 'APBCleanCSSPlugin';

const escapeRegExp = str => str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

const cleaner = ({ remove = [], scope = [], keyframes = {} }) => ({
	postcssPlugin: 'apb-clean-css',
	Once(root) {
		const renames = Object.entries(keyframes).map(([from, to]) => [new RegExp(`(^|[\\s,])${escapeRegExp(from)}(?=$|[\\s,])`, 'g'), to]);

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
					/\.help \.rateUs\b/
				],
				// The spacing utilities apply only inside the block's settings panels and popovers.
				scope: [{ match: /^\.(gap|mt|mb|ml|mr)\d+$/, prefix: ':where(.bPlPanelBody, .bPlDropdownPopover, .bPlInspectorInfo) ' }]
			},
			'template-library.css': {
				remove: [/\.templateProBadge\b/],
				keyframes: { slideUp: 'apbSlideUp' }
			}
		}),
		...(hasESLintConfig ? [new ESLintPlugin()] : [])
	],
	optimization: {}
};