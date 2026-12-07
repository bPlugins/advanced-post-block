import { primaryColor, secondaryColor, titleColor, contentColor } from '../../../bpl-tools/utils/data';
import { isValidCSS } from '../../../bpl-tools/utils/getCSS';

/**
 * Default colours that follow the site's Global Colors palette.
 *
 * block.json leaves these colours empty, and the CSS writes the reference below instead. The
 * palette variables are printed only once an administrator saves a palette, so until then each
 * reference shows its fallback: the colour the block has always had. A colour someone picked
 * is saved in the block and is never replaced.
 *
 * The same file ships in the free and the Pro plugin. The stylesheets (scss) use the same roles
 * for the few colours they set themselves.
 */
// A palette reference with the colour to use while no palette is saved.
export const paletteRef = (role, color) => `var(--apb-color-${role}, ${color})`;
const ref = paletteRef;

// A light tint of a palette colour: the given share of it, the rest white.
export const paletteTint = (role, color, share) => `color-mix(in srgb, ${paletteRef(role, color)} ${share}%, #fff)`;

const primary = ref('primary', primaryColor);
const onPrimary = ref('on-primary', '#fff');
const heading = ref('heading', titleColor);
const border = ref('border', '#0c0d3c1a');

export const defaultColors = {
	border,
	pagination: { color: onPrimary, bg: primary },
	paginationHover: { color: onPrimary, bg: ref('secondary', titleColor) },
	sliderPage: primary,
	sliderPrevNext: primary,
	metaLink: primary,
	metaOnImage: { color: onPrimary, bg: ref('secondary', primaryColor) },
	// Status badges (Featured, New…). Primary keeps them apart from the category label, which is Secondary.
	badge: { color: onPrimary, bg: primary },
	readMore: { color: onPrimary, bg: primary },
	readMoreHover: { color: onPrimary, bg: ref('secondary', secondaryColor) },
	accordion: {
		number: primary,
		indicator: ref('muted', '#6b7280'),
		indicatorActive: primary
	},
	timeline: {
		line: ref('border', '#e6e8ee'),
		dot: primary,
		dotActive: primary,
		date: { color: ref('muted', contentColor), bg: ref('surface', '#e6e8ee') },
		groupHeading: heading
	},
	filter: {
		item: heading,
		hover: primary,
		active: { color: onPrimary, bg: primary },
		activeBorder: primary,
		input: heading,
		focusBorder: primary,
		chip: { color: heading, bg: ref('surface', '#e3eeff') },
		reset: primary
	},
	// Text on the dark image overlay of the overlay sub-layouts, saved by subLayoutSwitch(). It has
	// to stay light whatever the palette is: plain text is white, and the rest is white with a
	// little Primary. With these shares even a black Primary keeps 4.5:1 on the overlay over a
	// white image, so do not raise them.
	overlay: {
		bg: '#000000b3',
		title: paletteTint('primary', primaryColor, 10),
		text: '#fff',
		link: paletteTint('primary', primaryColor, 25),
		icon: paletteTint('primary', primaryColor, 10)
	},
	// No fallback: these stay the theme's colours. plugin.php (onInit) points them at the
	// palette only once one is saved, so here they are only what an empty colour control shows.
	text: {
		title: 'var(--apb-color-heading)',
		excerpt: 'var(--apb-color-text)',
		meta: 'var(--apb-color-muted)'
	}
};

/**
 * A colour declaration. A browser from before 2023 drops color-mix(), so a tint is written after
 * the colour it is mixed into: light text on an overlay stays light there too.
 *
 * @param {string} property CSS property: color, fill.
 * @param {string} value    Saved colour.
 * @returns {string}
 */
export const colorCSS = (property, value) => {
	const base = 'string' === typeof value && value.match(/^color-mix\(.*,\s*(#[0-9a-f]{3,8})\s*\)$/i)?.[1];

	return `${base ? `${property}: ${base};` : ''}${isValidCSS(property, value)}`;
};

/**
 * A colour/background pair with each empty half filled from its default.
 *
 * @param {Object} colors   Saved pair: { color, bg, bgType, gradient }.
 * @param {Object} defaults Defaults from defaultColors: { color, bg }.
 * @returns {Object}
 */
export const withDefaultColors = (colors, defaults) => ({
	...(colors || {}),
	color: colors?.color || defaults.color || '',
	bg: colors?.bg || defaults.bg || ''
});

/**
 * A border with an empty colour filled from the palette's Border.
 *
 * @param {Object} value    Saved border: { width, style, color, radius, ... }.
 * @param {string} fallback The colour to use instead of the default, if any.
 * @returns {Object}
 */
export const withBorderColor = (value, fallback = border) => ({ ...(value || {}), color: value?.color || fallback });
