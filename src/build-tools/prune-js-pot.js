/**
 * Drops strings from the babel-makepot JS POT that no shipped bundle translates.
 *
 * Usage, from the plugin root, after `npm run build` and before `wp i18n make-pot --merge`:
 *   node src/build-tools/prune-js-pot.js [--verbose]
 *
 * babel-plugin-makepot extracts the strings of every file babel transpiles, including bpl-tools
 * components that APB imports but tree shaking later removes from the bundle. Their strings would
 * reach the POT although no shipped file can show them. This script keeps an entry only when a
 * build/**\/*.js file still calls a gettext function for it with this plugin's text domain:
 *   __( text, domain )   _x( text, context, domain )
 *   _n( single, plural, number, domain )   _nx( single, plural, number, context, domain )
 * with the same msgid, msgctxt and msgid_plural as the entry. The callee may be a plain identifier
 * or a member property, as the minifier writes it: `(0,r.__)("text","advanced-post-block")`.
 * A string that is only a literal somewhere else in the bundle (a block.json default, an option
 * value) is not translated by that file, so it is dropped.
 *
 * The bundles are read with @babel/parser, so every escape the minifier chose (\', \", \n, \uXXXX,
 * literal unicode) is already decoded. Arguments count when they are string literals or template
 * literals without expressions. A bundle the parser cannot read keeps every entry whose msgid it
 * contains as text (the old check), with a warning.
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

// Argument positions of each gettext function.
const FUNCTIONS = {
	__: { msgid: 0, domain: 1 },
	_x: { msgid: 0, context: 1, domain: 2 },
	_n: { msgid: 0, plural: 1, domain: 3 },
	_nx: { msgid: 0, plural: 1, context: 3, domain: 4 }
};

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

// Key of one translatable string: msgctxt, msgid and msgid_plural ('' when absent).
const keyOf = (msgid, context, plural) => JSON.stringify([context || '', msgid, plural || '']);

// The name of a callee: __, r.__, r["__"], (0, r.__)
const calleeName = callee => {
	if (!callee) return null;
	if ('SequenceExpression' === callee.type) return calleeName(callee.expressions[callee.expressions.length - 1]);
	if ('Identifier' === callee.type) return callee.name;
	if ('MemberExpression' === callee.type || 'OptionalMemberExpression' === callee.type) {
		if (!callee.computed && 'Identifier' === callee.property.type) return callee.property.name;
		if (callee.computed && 'StringLiteral' === callee.property.type) return callee.property.value;
	}
	return null;
};

const stringValue = node => {
	if (!node) return null;
	if ('StringLiteral' === node.type) return node.value;
	if ('TemplateLiteral' === node.type && !node.expressions.length) return node.quasis[0].value.cooked;
	return null;
};

// 1. Every gettext call with this plugin's text domain in the bundles.
const translated = new Set();
const texts = [];
const parseFailed = [];

const SKIP = new Set(['loc', 'start', 'end', 'extra', 'comments', 'leadingComments', 'trailingComments', 'innerComments']);

const collect = node => {
	if (!node || 'object' !== typeof node) return;
	if (Array.isArray(node)) {
		node.forEach(collect);
		return;
	}
	if ('CallExpression' === node.type || 'OptionalCallExpression' === node.type) {
		const spec = FUNCTIONS[calleeName(node.callee)];
		if (spec) {
			const arg = i => (undefined === i ? null : stringValue(node.arguments[i]));
			const msgid = arg(spec.msgid);
			if (msgid && DOMAIN === arg(spec.domain)) {
				translated.add(keyOf(msgid, arg(spec.context), arg(spec.plural)));
			}
		}
	}
	for (const key of Object.keys(node)) {
		if (SKIP.has(key)) continue;
		const child = node[key];
		if (child && 'object' === typeof child) collect(child);
	}
};

bundleFiles.forEach(file => {
	const code = fs.readFileSync(file, 'utf8');
	try {
		const ast = parse(code, { sourceType: 'unambiguous', errorRecovery: true, allowReturnOutsideFunction: true });
		collect(ast.program);
		// Recovered syntax errors: the tree may miss some calls, so the text check backs it up.
		if (ast.errors?.length) {
			texts.push(code);
			parseFailed.push(path.relative(ROOT, file));
		}
	} catch (error) {
		texts.push(code);
		parseFailed.push(path.relative(ROOT, file));
	}
});

// 2. Fallback for a bundle the parser could not read: the msgid between quotes in its raw text.
const toUnicodeEscapes = s => s.replace(/[\u007f-\uffff]/g, c => `\\u${c.charCodeAt(0).toString(16).padStart(4, '0')}`);
const rawForms = s => {
	const json = JSON.stringify(s).slice(1, -1); // escapes " \ and control characters
	const single = json.replace(/\\"/g, '"').replace(/'/g, "\\'");
	return [...new Set([
		`"${json}"`, `"${toUnicodeEscapes(json)}"`,
		`'${single}'`, `'${toUnicodeEscapes(single)}'`,
		`\`${s.replace(/[`\\]/g, '\\$&').replace(/\$\{/g, '\\${')}\``
	])];
};
const inUnparsedText = s => texts.length && rawForms(s).some(form => texts.some(code => code.includes(form)));

// PO string handling: an entry's msgid / msgid_plural / msgctxt may span several quoted lines.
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
	const context = readField(lines, 'msgctxt');

	if (!msgid || translated.has(keyOf(msgid, context, plural)) || inUnparsedText(msgid)) kept.push(entry);
	else dropped.push((context ? `${context} | ` : '') + (plural ? `${msgid} | ${plural}` : msgid));
});

fs.writeFileSync(POT, [header, ...kept].join('\n\n') + '\n');

// eslint-disable-next-line no-console
console.log(`Pruned JS POT: kept ${kept.length} of ${entries.length} strings, dropped ${dropped.length} no build/**/*.js file translates.`);
if (parseFailed.length) {
	// eslint-disable-next-line no-console
	console.warn(`prune-js-pot: could not fully parse ${parseFailed.join(', ')}; their strings were matched as text only.`);
}
if (verbose) {
	// eslint-disable-next-line no-console
	dropped.forEach(s => console.log(`  - ${JSON.stringify(s)}`));
}
