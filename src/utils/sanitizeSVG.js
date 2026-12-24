import { sanitizeSVG as bplSanitizeSVG } from '../../../bpl-tools/utils/common';

// What may stay in the tree: elements and text. Processing instructions (<?x ...?>), comments and
// CDATA sections are dropped. The result is set as innerHTML, and the HTML parser reads those
// differently from the SVG parser: `<?x a="><img onerror=...>"?>` becomes a live <img> there.
const KEPT_NODE_TYPES = [1, 3]; // ELEMENT_NODE, TEXT_NODE

const removeOtherNodes = node => {
	Array.from(node.childNodes).forEach(child => {
		if (!KEPT_NODE_TYPES.includes(child.nodeType)) {
			child.remove();
		} else if (1 === child.nodeType) {
			removeOtherNodes(child);
		}
	});
};

/**
 * The bpl-tools SVG sanitizer, then everything that is not an element or text removed from the
 * result. Use this one in the plugin, not the bpl-tools export directly.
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
