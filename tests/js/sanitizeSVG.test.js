/**
 * Every SVG the plugin injects (read-more icons, accordion indicators) goes through
 * src/utils/sanitizeSVG.js. CSS never survives it: no <style> element, no style attribute.
 */
import { renderToString } from '@wordpress/element';

import { sanitizeSVG, isUnsafeValue } from '../../src/utils/sanitizeSVG';
import { readMoreIcons } from '../../src/utils/readMoreIcons';
import { accordionIndicatorIcons } from '../../src/utils/options';
import blockJson from '../../src/block.json';

// Attribute values that load a file without a literal "url(": CSS escapes and other CSS functions.
const REMOTE_PAYLOADS = [
	[`mask="image-set('http://b.invalid/a' 1x)"`, 'b.invalid'],
	[`mask="-webkit-image-set('http://w.invalid/a' 1x)"`, 'w.invalid'],
	['fill="\\75 rl(http://x.invalid/a)"', 'x.invalid'],
	['clip-path="u\\72 l(http://y.invalid/a)"', 'y.invalid'],
	['stroke="\\000075rl(http://z.invalid/a)"', 'z.invalid']
];

// Every SVG the plugin ships for these settings, as the editor saves it.
const bundledIcons = () => [
	...blockJson.attributes.accordion.default.indicatorIconUp ? [blockJson.attributes.accordion.default.indicatorIconUp, blockJson.attributes.accordion.default.indicatorIconDown] : [],
	...accordionIndicatorIcons.flatMap(option => option.value.map(icon => renderToString(icon))),
	...readMoreIcons.map(icon => icon.value).filter(Boolean),
	...readMoreIcons.map(icon => icon.value).filter(Boolean).map(svg => svg.replace('<svg', `<svg width='24px' height='24px'`))
];

// Tags, attributes and values of an SVG, whatever the quoting.
const shape = svg => {
	const doc = new DOMParser().parseFromString(svg, 'image/svg+xml');
	const walk = node => [node.localName, Array.from(node.attributes).map(a => `${a.name}=${a.value}`).sort(), Array.from(node.children).map(walk)];
	return walk(doc.documentElement);
};

const REMOTE_CSS = 'body{background:image-set("https://x.invalid/a.png" 1x)}';

describe('sanitizeSVG', () => {
	it('removes <style> elements and style attributes', () => {
		const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10" style="background:url(https://x.invalid/b.png)"><style>${REMOTE_CSS}</style><g style="fill:red"><path d="M0 0h10v10H0z" style="fill:blue" /></g></svg>`;
		const out = sanitizeSVG(svg);

		expect(out).toContain('<path');
		expect(out).not.toMatch(/<style/i);
		expect(out).not.toMatch(/style=/i);
		expect(out).not.toContain('x.invalid');
		expect(out).not.toContain('image-set');
	});

	it('removes <style> in any case or namespace', () => {
		const svg = `<svg xmlns="http://www.w3.org/2000/svg" xmlns:x="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><STYLE>${REMOTE_CSS}</STYLE><x:style>${REMOTE_CSS}</x:style><defs><style type="text/css">${REMOTE_CSS}</style></defs><path d="M0 0h10v10H0z" STYLE="fill:red" /></svg>`;
		const out = sanitizeSVG(svg);

		expect(out).toContain('<path');
		expect(out).not.toMatch(/style/i);
		expect(out).not.toContain('x.invalid');
	});

	it('keeps the plugin\'s own icons drawable', () => {
		const { indicatorIconUp, indicatorIconDown } = blockJson.attributes.accordion.default;
		const readMore = `<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 640 640'><path d='M384 64L544 64z' /></svg>`;

		[indicatorIconUp, indicatorIconDown, readMore].forEach(svg => {
			const d = svg.match(/ d='([^']+)'/)[1];
			const out = sanitizeSVG(svg);
			expect(out).toMatch(/^<svg[^>]*viewBox="[^"]+"/);
			expect(out).toContain(`d="${d}"`);
		});
	});

	it('returns an empty string for markup that is not an SVG', () => {
		expect(sanitizeSVG('')).toBe('');
		expect(sanitizeSVG(`<style>${REMOTE_CSS}</style>`)).toBe('');
	});

	it.each(REMOTE_PAYLOADS)('removes an attribute that loads a file: %s', (attribute, host) => {
		const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" ${attribute} /></svg>`;
		const out = sanitizeSVG(svg);
		const name = attribute.split('=')[0];

		expect(out).toContain('<rect');
		expect(out).toContain('width="10"');
		expect(out).not.toContain(host);
		expect(out).not.toContain(`${name}=`);
	});

	it('keeps a reference to an element of the same SVG, and parentheses in path data and transforms', () => {
		const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><defs><clipPath id="c"><rect width="5" height="5" /></clipPath></defs><g clip-path="url(#c)" transform="rotate(45 5 5)"><path d="M0 0h10v10H0z" fill="url(#c)" /></g></svg>`;
		const out = sanitizeSVG(svg);

		expect(out).toContain('clip-path="url(#c)"');
		expect(out).toContain('fill="url(#c)"');
		expect(out).toContain('transform="rotate(45 5 5)"');
	});

	it('reads values the same way as the PHP cleaner', () => {
		expect(isUnsafeValue('url(#a)')).toBe(false);
		expect(isUnsafeValue('red')).toBe(false);
		expect(isUnsafeValue('url(#a) red')).toBe(true);
		expect(isUnsafeValue('url(http://x.invalid/a)')).toBe(true);
		expect(isUnsafeValue('rgb(0,0,0)')).toBe(true);
		expect(isUnsafeValue('a\\b')).toBe(true);
	});

	it('leaves every bundled icon as it is', () => {
		const icons = bundledIcons();

		expect(icons.length).toBeGreaterThanOrEqual(12);

		icons.forEach(svg => {
			expect(shape(sanitizeSVG(svg))).toEqual(shape(svg));
		});
	});
});
