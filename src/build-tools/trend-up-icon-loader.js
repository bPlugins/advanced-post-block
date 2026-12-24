/**
 * Webpack pre-loader for bpl-tools' utils/icons.js and Admin/utils/icons.js.
 *
 * The free plugin marks Pro features with a "trend up" icon instead of the bpl-tools crown. This
 * rewrites the `export const crownIcon = <svg>…</svg>` declaration in those two files to the
 * trendUpIcon markup from src/utils/icons.js, keeping the export name, so every bpl-tools import
 * (inspector notices, template library, dashboard Welcome page) gets the new icon while bpl-tools
 * itself, and every other plugin built from it, keeps the crown.
 *
 * It throws when either declaration is missing, so a change in bpl-tools can't bring the crown back
 * unnoticed.
 */
const fs = require('fs');
const path = require('path');

const ICONS = path.resolve(__dirname, '../utils/icons.js');
const CROWN = /export const crownIcon\s*=\s*<svg[\s\S]*?<\/svg>;?/;
const TREND_UP = /export const trendUpIcon\s*=\s*(<svg[\s\S]*?<\/svg>);/;

module.exports = function trendUpIconLoader(source) {
	this.addDependency(ICONS);

	const trendUp = fs.readFileSync(ICONS, 'utf8').match(TREND_UP);
	if (!trendUp) {
		throw new Error(`trend-up-icon-loader: no \`export const trendUpIcon = <svg>…</svg>;\` in ${ICONS}`);
	}

	if (!CROWN.test(source)) {
		throw new Error(`trend-up-icon-loader: no \`export const crownIcon = <svg>…</svg>\` in ${this.resourcePath}; update the loader for the new bpl-tools icons file`);
	}

	return source.replace(CROWN, () => `export const crownIcon = ${trendUp[1]};`);
};
