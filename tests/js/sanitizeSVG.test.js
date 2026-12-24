/**
 * Every SVG the plugin injects (read-more icons, accordion indicators) goes through
 * src/utils/sanitizeSVG.js. CSS never survives it: no <style> element, no style attribute.
 */
import { sanitizeSVG } from '../../src/utils/sanitizeSVG';
import blockJson from '../../src/block.json';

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
});
