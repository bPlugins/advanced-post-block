/**
 * Drops strings from the babel-makepot JS POT that no shipped bundle contains.
 *
 * Usage, from the plugin root, after `npm run build` and before `wp i18n make-pot --merge`:
 *   node src/build-tools/prune-js-pot.js [--verbose]
 *
 * babel-plugin-makepot extracts the strings of every file babel transpiles, including bpl-tools
 * components that APB imports but tree shaking later removes from the bundle. Their strings would
 * reach the POT although no shipped file can show them. This script drops an entry when neither its
 * msgid nor its msgid_plural (if it has one) is a string literal in any build/**\/*.js file.
 *
 * A string counts as present when either check finds it:
 * 1. The literals of each bundle, read with @babel/parser: string literals and the cooked text of
 *    template literal parts, so every escape the minifier chose (\', \", \n, \uXXXX, literal
 *    unicode) is already decoded.
 * 2. The raw bundle text, for the string between quotes in its literal form and in its
 *    JSON-escaped forms (with non-ASCII characters literal or as \uXXXX).
 * Either check alone keeps the string, so an entry is dropped only when both miss it.
 *
 * Runs in place on languages/advanced-post-block-js.pot.
 */
const fs = require('fs');
const path = require('path');
const { parse } = require('@babel/parser');

const DOMAIN = 'advanced-post-block';
const ROOT = process.cwd();
const POT = path.join(ROOT, 'languages', `${DOMAIN}-js.pot`);
const BUILD = path.join(ROOT, 'build');
const verbose = process.argv.includes('--verbose');

if (!fs.existsSync(POT)) {
	// eslint-disable-next-line no-console
	console.error(`${path.relative(ROOT, POT)} not found: run a cold build first (npm run clean:cache && npm run build).`);
	process.exit(1);
}

const bundleFiles = (dir => {
	const out = [];
	const walk = d => fs.readdirSync(d, { withFileTypes: true }).forEach(e => {
		const p = path.join(d, e.name);
		if (e.isDirectory()) walk(p);
		else if (e.name.endsWith('.js')) out.push(p);
	});
	walk(dir);
	return out;
})(BUILD);

if (!bundleFiles.length) {
	// eslint-disable-next-line no-console
	console.error('No build/**/*.js files: run npm run build first.');
	process.exit(1);
}

// 1. Literal values from the syntax tree of each bundle.
const literals = new Set();
const texts = [];
const parseFailed = [];

const collect = node => {
	if (!node || 'object' !== typeof node) return;
	if (Array.isArray(node)) {
		node.forEach(collect);
		return;
	}
	if ('StringLiteral' === node.type) literals.add(node.value);
	if ('TemplateElement' === node.type && null != node.value?.cooked) literals.add(node.value.cooked);
	for (const key of Object.keys(node)) {
		if ('loc' === key || 'start' === key || 'end' === key || 'extra' === key || 'comments' === key || 'leadingComments' === key || 'trailingComments' === key) continue;
		const child = node[key];
		if (child && 'object' === typeof child) collect(child);
	}
};

bundleFiles.forEach(file => {
	const code = fs.readFileSync(file, 'utf8');
	texts.push(code);
	try {
		collect(parse(code, { sourceType: 'unambiguous', errorRecovery: true, allowReturnOutsideFunction: true }).program);
	} catch (error) {
		parseFailed.push(path.relative(ROOT, file));
	}
});

// 2. The same strings searched for in the raw text, in the forms a minifier writes.
const toUnicodeEscapes = s => s.replace(/[\u007f-\uffff]/g, c => `\\u${c.charCodeAt(0).toString(16).padStart(4, '0')}`);
const rawForms = s => {
	const json = JSON.stringify(s).slice(1, -1); // escapes " \ and control characters
	const single = json.replace(/\\"/g, '"').replace(/'/g, "\\'");
	const forms = new Set([
		`"${json}"`, `"${toUnicodeEscapes(json)}"`,
		`'${single}'`, `'${toUnicodeEscapes(single)}'`,
		`\`${s.replace(/[`\\]/g, '\\$&').replace(/\$\{/g, '\\${')}\``
	]);
	return [...forms];
};
const inText = s => rawForms(s).some(form => texts.some(code => code.includes(form)));

const isShipped = s => literals.has(s) || inText(s);

// PO string handling: an entry's msgid / msgid_plural may span several quoted lines.
const unescapePo = s => s.replace(/\\(["\\ntr]|u[0-9a-fA-F]{4})/g, (m, c) => {
	if ('n' === c) return '\n';
	if ('t' === c) return '\t';
	if ('r' === c) return '\r';
	if ('u' === c[0]) return String.fromCharCode(parseInt(c.slice(1), 16));
	return c;
});

const readField = (lines, name) => {
	const start = lines.findIndex(line => line.startsWith(`${name} "`));
	if (-1 === start) return null;
	let value = lines[start].slice(name.length + 2, -1);
	for (let i = start + 1; i < lines.length && lines[i].startsWith('"'); i++) {
		value += lines[i].slice(1, -1);
	}
	return unescapePo(value);
};

const chunks = fs.readFileSync(POT, 'utf8').split(/\n\n+/);
const header = chunks.shift();
const entries = chunks.map(chunk => chunk.trim()).filter(Boolean);

const kept = [];
const dropped = [];

entries.forEach(entry => {
	const lines = entry.split('\n');
	const msgid = readField(lines, 'msgid');
	const plural = readField(lines, 'msgid_plural');
	const strings = [msgid, plural].filter(s => null !== s && '' !== s);

	if (!strings.length || strings.some(isShipped)) kept.push(entry);
	else dropped.push(plural ? `${msgid} | ${plural}` : msgid);
});

fs.writeFileSync(POT, [header, ...kept].join('\n\n') + '\n');

// eslint-disable-next-line no-console
console.log(`Pruned JS POT: kept ${kept.length} of ${entries.length} strings, dropped ${dropped.length} found in no build/**/*.js file.${parseFailed.length ? ` (text search only for ${parseFailed.join(', ')})` : ''}`);
if (verbose) {
	// eslint-disable-next-line no-console
	dropped.forEach(s => console.log(`  - ${JSON.stringify(s)}`));
}
