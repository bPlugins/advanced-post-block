import { primaryColor, secondaryColor } from '../../../bpl-tools/utils/data';
import { paletteRef, defaultColors } from './colors';

// Presets the border/hover-border SIDES + radius so the dynamic Base border
// renders per accordion theme (card = all sides, line themes = a single edge).
// Colour/width still come from the Border / Hover Border controls.
export const accordionThemeSwitch = (theme, attributes) => {
	const { border = {}, hoverBorder = {} } = attributes;

	const defaultValue = {
		gap: 15,
		side: 'all', radius: '8px', width: '1px', hoverWidth: '1px',
		padding: { side: 4, top: '0px', right: '20px', bottom: '18px', left: '20px' }
	};

	const config = {
		classic: {
			gap: 0,
			side: 'bottom', radius: '0px', width: '1px', hoverWidth: '1px',
			padding: { side: 4, top: '0px', right: '4px', bottom: '20px', left: '4px' }
		},
		'card-stack': defaultValue
	}[theme] || defaultValue;

	return {
		border: { ...border, side: config.side, width: config.width, radius: config.radius },
		hoverBorder: { ...hoverBorder, side: config.side, width: config.hoverWidth, radius: config.radius },
		rowGap: config.gap,
		contentPadding: config.padding
	};
};

// Colours are saved as palette references, so they follow the palette: the standard sub-layouts
// use the roles, the overlay ones light tints that stay readable on the dark overlay.
export const subLayoutSwitch = (val, attributes) => {
	const { columns } = attributes;
	const { overlay } = defaultColors;
	let newAttrs = {};

	switch (val) {
		case 'default':
		case 'title-meta':
		case 'left-image':
		case 'right-image':
			newAttrs = {
				contentBG: { color: '' },
				hoverContentBG: { color: '' },
				titleColor: paletteRef('primary', primaryColor),
				metaCategoryIn: 'image',
				metaTextColor: '',
				metaLinkColor: paletteRef('secondary', secondaryColor),
				metaIconColor: paletteRef('primary', primaryColor),
				excerptColor: ''
			};
			break;

		case 'overlay-content':
		case 'overlay-content-hover':
		case 'overlay-box':
		case 'overlay-content-box':
			newAttrs = {
				contentBG: { color: overlay.bg },
				hoverContentBG: { color: overlay.bg },
				titleColor: overlay.title,
				metaCategoryIn: 'content',
				metaTextColor: overlay.text,
				metaLinkColor: overlay.link,
				metaIconColor: overlay.icon,
				excerptColor: overlay.text
			};
			break;

		case 'overlay-half-content':
			newAttrs = {
				contentBG: { type: 'gradient', gradient: 'linear-gradient(0deg, #000000bf 0%, #0000 100%)' },
				hoverContentBG: { type: 'gradient', gradient: 'linear-gradient(0deg, #000000bf 0%, #0000 100%)' },
				// The gradient fades out behind the title, so the title stays pure white.
				titleColor: overlay.text,
				metaCategoryIn: 'content',
				metaTextColor: overlay.text,
				metaLinkColor: overlay.link,
				metaIconColor: overlay.icon,
				excerptColor: overlay.text
			};
			break;

		default:
			break;
	}

	if (['left-image', 'right-image'].includes(val)) {
		newAttrs.columns = { ...columns, desktop: 2 };
	} else {
		newAttrs.columns = { ...columns, desktop: 3 };
	}

	if (['overlay-box', 'overlay-content-box'].includes(val)) {
		newAttrs.contentAlign = 'center';
	} else {
		newAttrs.contentAlign = 'left';
	}

	return newAttrs;
}