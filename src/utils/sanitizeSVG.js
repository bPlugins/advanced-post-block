import { sanitizeSVG as bplSanitizeSVG } from '../../../bpl-tools/utils/common';

// What may stay in the tree: elements and text. Processing instructions (<?x ...?>), comments and
// CDATA sections are dropped. The result is set as innerHTML, and the HTML parser reads those
// differently from the SVG parser: `<?x a="><img onerror=...>"?>` becomes a live <img> there.
const KEPT_NODE_TYPES = [1, 3]; // ELEMENT_NODE, TEXT_NODE

// CSS is never kept: a <style> element (any namespace or case) is removed with its contents and a
// style attribute is removed from every element. CSS can load remote files (url(), image-set(),
// @import) and restyle the page around the icon. includes/Functions.php (sanitizeSvg) drops <style> too.
const isStyleElement = node => 'style' === String(node.localName || node.nodeName || '').toLowerCase();

// Attributes that hold no CSS: path data, points, viewBox and transform keep their parentheses.
const NO_CSS_ATTRIBUTES = ['d', 'points', 'viewbox', 'transform'];

/**
 * Whether an attribute value could still load a file: it holds a CSS escape (a backslash, as in
 * `\75 rl(`) or a CSS function (image-set(), -webkit-image-set(), url() to another file). Only a
 * reference to an element of the same SVG, exactly url(#id), is kept. The bpl-tools sanitizer looks
 * for a literal url( only. includes/Functions.php (withoutCssFunctions) applies the same rule.
 *
 * @param {string} value Attribute value.
 * @returns {boolean}
 */
export const isUnsafeValue = value => {
	const text = String(value);

	if (text.includes('\\')) return true;

	return text.includes('(') && !/^url\(#[A-Za-z_][\w.:-]*\)$/.test(text);
};

const removeOtherNodes = node => {
	Array.from(node.attributes || []).forEach(attr => {
		const name = String(attr.localName || attr.name).toLowerCase();

		if ('style' === name || (!NO_CSS_ATTRIBUTES.includes(name) && isUnsafeValue(attr.value))) {
			node.removeAttributeNode(attr);
		}
	});

	Array.from(node.childNodes).forEach(child => {
		if (!KEPT_NODE_TYPES.includes(child.nodeType) || (1 === child.nodeType && isStyleElement(child))) {
			child.remove();
		} else if (1 === child.nodeType) {
			removeOtherNodes(child);
		}
	});
};

/**
 * The bpl-tools SVG sanitizer, then everything that is not an element or text, every <style>
 * element, every style attribute and every attribute with a CSS escape or function (see
 * isUnsafeValue) removed from the result. Use this one in the plugin, not the
 * bpl-tools export directly.
 *
 * @param {string} svg SVG markup.
 * @returns {string} Safe SVG markup, or '' when it can't be parsed.
 */
export const sanitizeSVG = svg => {
	const sanitized = bplSanitizeSVG(svg);

	if (!sanitized) return '';

	try {
		const doc = new DOMParser().parseFromString(sanitized, 'image/svg+xml');
		const root = doc.documentElement;

		if (!root || 'svg' !== root.localName.toLowerCase() || doc.getElementsByTagName('parsererror').length) {
			return '';
		}

		// Nodes before or after the root element too.
		Array.from(doc.childNodes).forEach(child => {
			if (child !== root) child.remove();
		});
		removeOtherNodes(root);

		return new XMLSerializer().serializeToString(root);
	} catch (error) {
		return '';
	}
};

export default sanitizeSVG;
