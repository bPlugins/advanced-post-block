/**
 * AssetPhpGuardPlugin: puts the ABSPATH guard in the build/**\/*.asset.php files.
 *
 * DependencyExtractionWebpackPlugin (from @wordpress/scripts) writes each bundle's dependency list
 * as `<?php return array(...);`. WordPress loads those files with include, but a visitor could also
 * open one by its URL. This plugin rewrites every emitted *.asset.php to
 *   <?php if ( ! defined( 'ABSPATH' ) ) { exit; } return array(...);
 * so it stops when WordPress is not loaded, like every other PHP file in the plugin. Included from
 * WordPress, the file still returns the same array.
 *
 * It runs at the REPORT stage of processAssets, after DependencyExtractionWebpackPlugin adds the
 * files (ANALYSE stage), and leaves a file alone when it already has the guard or does not start
 * with `<?php return` (a *.asset.php copied from src/ would keep its own content).
 */
const { Compilation, sources } = require('webpack');

const NAME = 'APBAssetPhpGuardPlugin';
const GUARD = "if ( ! defined( 'ABSPATH' ) ) { exit; }";
const START = /^<\?php\s+return\b/;

const addGuard = code => {
	if (code.includes(GUARD) || !START.test(code)) {
		return code;
	}
	return code.replace(/^<\?php\s+/, `<?php ${GUARD} `);
};

class AssetPhpGuardPlugin {
	apply(compiler) {
		compiler.hooks.thisCompilation.tap(NAME, compilation => {
			compilation.hooks.processAssets.tap({ name: NAME, stage: Compilation.PROCESS_ASSETS_STAGE_REPORT }, assets => {
				for (const file of Object.keys(assets).filter(f => f.endsWith('.asset.php'))) {
					const code = compilation.getAsset(file).source.source().toString();
					const guarded = addGuard(code);
					if (guarded !== code) {
						compilation.updateAsset(file, new sources.RawSource(guarded));
					}
				}
			});
		});
	}
}

module.exports = AssetPhpGuardPlugin;
module.exports.addGuard = addGuard;
module.exports.GUARD = GUARD;
