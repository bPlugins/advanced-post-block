import { count } from './columns';

// The featured image's <img> attributes. The server sends a srcset that stops at the block's image
// size (Functions::thumbnail()), so with `sizes` the browser downloads a file about as wide as the
// card, never a larger one than the chosen size. Width and height keep the card's space while the
// file loads (the stylesheet still sets the shown size), and images below the first row load lazily.

// The stylesheet's breakpoints (src/scss/_variables.scss): tablet up to 1024px, mobile up to 640px.
const TABLET = 1024;
const MOBILE = 640;

// The share of the window one of n columns takes, rounded up. The block is seldom as wide as the
// window, so this errs towards a larger file, never a blurry one.
const vw = columns => `${Math.ceil(100 / columns)}vw`;

const columnsSizes = ({ desktop, tablet, mobile } = {}) => `(max-width: ${MOBILE}px) ${vw(count(mobile, 1))}, (max-width: ${TABLET}px) ${vw(count(tablet, 2))}, ${vw(count(desktop, 3))}`;

/**
 * The `sizes` value: how wide the image is shown, by layout.
 *
 * @param {Object} attributes Block attributes.
 * @param {number} index      The post's place in the list.
 * @return {string}
 */
export const thumbnailSizes = (attributes, index) => {
	const { layout, columns } = attributes || {};

	switch (layout) {
		case 'magazine1':
			// The first post takes two thirds of the row, the list beside it the last third. Below
			// tablet width they stack.
			return 0 === index ? `(max-width: ${TABLET}px) 100vw, 67vw` : `(max-width: ${TABLET}px) 100vw, 34vw`;
		case 'magazine2':
			// The first post spans the block, the rest are a grid below it.
			return 0 === index ? '100vw' : columnsSizes(columns);
		case 'ticker':
			// One post per line, the block's full width.
			return '100vw';
		default:
			return columnsSizes(columns);
	}
};

/**
 * How many posts the first screen shows, by layout: their images are not lazy, so the largest of
 * them (the page's LCP image) starts loading at once.
 *
 * @param {Object} attributes Block attributes.
 * @return {number}
 */
export const eagerCount = (attributes) => {
	const { layout, columns, tickerVisible } = attributes || {};

	switch (layout) {
		case 'magazine1':
		case 'magazine2':
		case 'accordion':
			return 1;
		case 'ticker':
			return Math.min(12, Math.max(1, parseInt(tickerVisible, 10) || 3));
		case 'slider':
			// The slides in view and the next group, so a slide never comes in blank.
			return 2 * count(columns?.desktop, 3);
		default:
			return count(columns?.desktop, 3);
	}
};

/**
 * Attributes for a post's featured image.
 *
 * @param {Object|null} thumbnail  The post's thumbnail data, or null when the fallback image is shown
 *                                 (it has no srcset or known size).
 * @param {Object}      attributes Block attributes.
 * @param {number}      index      The post's place in the list; without one the image is not lazy.
 * @return {Object} Props for <img>.
 */
export const thumbnailProps = (thumbnail, attributes, index) => {
	const { srcset, width, height } = thumbnail || {};

	const isLazy = Number.isInteger(index) && index >= eagerCount(attributes);
	const props = { decoding: 'async', loading: isLazy ? 'lazy' : 'eager' };

	if ('string' === typeof srcset && srcset) {
		props.srcSet = srcset;
		props.sizes = thumbnailSizes(attributes, index);
	}

	if (width > 0 && height > 0) {
		props.width = width;
		props.height = height;
	}

	return props;
};
