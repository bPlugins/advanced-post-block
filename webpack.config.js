const fs = require('fs');
const path = require('path');
const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const ESLintPlugin = require('eslint-webpack-plugin');

// Lint while building from the GitHub repository. The WordPress.org zip leaves out the hidden
// .eslintrc.js, so a build from the zip skips linting instead of failing.
const hasESLintConfig = fs.existsSync(path.resolve(__dirname, '.eslintrc.js'));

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
		...(hasESLintConfig ? [new ESLintPlugin()] : [])
	],
	optimization: {}
};