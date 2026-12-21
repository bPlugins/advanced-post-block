import { isValidCSS, getBorderCSS, getMultiShadowCSS, getSpaceCSS } from '../../../../../../bpl-tools/utils/getCSS';
import { defaultColors, withBorderColor } from '../../../../utils/colors';

// The item carries `.apbPost`, so the shared modules (Typography, Title, Meta,
// Excerpt, ReadMore) and Base (border + shadow + Content Background) already
// style it. Here we emit the accordion-only bits: tokens, open=hover
// border/shadow, the optional header background, and body padding.
const Accordion = ({ attributes, mainSl, prefix }) => {
	const { accordion = {}, border = {}, hoverBorder = {}, hoverShadow = [], contentPadding, rowGap } = attributes;
	const { theme = 'classic', maxWidth = {}, styles = {} } = accordion || {};

	// Item spacing (Row Gap control).
	const gap = ('' !== rowGap && undefined !== rowGap && null !== rowGap) ? `${rowGap}px` : '';
	const { headerBG, hovHeaderBG, headerPadding, indicatorColor, indicatorActiveColor } = styles || {};
	// An empty colour follows the palette. A block saved before these options existed has no value
	// at all and keeps the theme's colour, as it always did.
	const paletteColor = (value, fallback) => undefined === value ? '' : value || fallback;
	const indicator = paletteColor(indicatorColor, defaultColors.accordion.indicator);
	const indicatorActive = paletteColor(indicatorActiveColor, defaultColors.accordion.indicatorActive);

	const wrapSl = `${mainSl} .${prefix}AccordionPosts`;
	const itemSl = `${wrapSl} .${prefix}AccordionItem`;
	const triggerSl = `${wrapSl} .${prefix}AccordionTrigger`;
	const bodySl = `${wrapSl} .${prefix}AccordionBody`;
	const indicatorSl = `${wrapSl} .${prefix}AccordionIndicator`;

	// Open/active accent = the Hover Border color (falls back to base border, then primary).
	const accentColor = hoverBorder?.color || border?.color || defaultColors.border;

	// Per-theme default header padding (overridden by the Header Padding control).
	const themeHeaderPadding = {
		classic: '20px 4px',
		'card-stack': '18px 20px'
	}[theme] || '18px 20px';

	return `
		${wrapSl} {
			${isValidCSS('--apb-acc-accent', accentColor)}
			${isValidCSS('--apb-acc-line', border?.color || defaultColors.border)}
			${isValidCSS('gap', gap)}
			${maxWidth?.desktop && isValidCSS('max-width', maxWidth.desktop) ? `${isValidCSS('max-width', maxWidth.desktop)} margin-inline: auto;` : ''}
		}

		${itemSl}.${prefix}IsOpen {
			${getBorderCSS(withBorderColor(hoverBorder))}
			${isValidCSS('box-shadow', getMultiShadowCSS(hoverShadow))}
		}

		${triggerSl} {
			${isValidCSS('padding', headerPadding ? getSpaceCSS(headerPadding) : themeHeaderPadding)}
			${headerBG ? isValidCSS('background', headerBG) : ''}
		}

		${hovHeaderBG ? `
		${itemSl}:hover .${prefix}AccordionTrigger,
		${itemSl}.${prefix}IsOpen .${prefix}AccordionTrigger {
			${isValidCSS('background', hovHeaderBG)}
		}` : ''}

		${bodySl} {
			${isValidCSS('padding', getSpaceCSS(contentPadding))}
		}

		${indicatorSl} {
			${isValidCSS('color', indicator)}
		}

		${indicatorSl}.${prefix}UpIcon {
			${isValidCSS('color', indicatorActive)}
		}
	`;
}
export default Accordion;
