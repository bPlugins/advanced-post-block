import { isValidCSS, getColorsCSS, getSpaceCSS, getBorderCSS, getTypoCSS } from '../../../../../bpl-tools/utils/getCSS';

import { getFilter } from '../../../utils/filter';
import { defaultColors, withDefaultColors, withBorderColor } from '../../../utils/colors';
import { googleFontLink } from '../../../utils/functions';

const Filter = ({ attributes, mainSl, prefix }) => {
	const { enabled, alignment, styles } = getFilter(attributes);

	if (!enabled) return '';

	const { gap, marginBottom, typo, labelColor, item, resultCountColor, resetColor } = styles;

	// An empty colour follows the site palette, falling back to the colour it always had (utils/colors.js).
	const fallback = defaultColors.filter;
	const colors = {
		item: withDefaultColors(item.colors, { color: fallback.item }),
		hover: withDefaultColors(item.hoverColors, { color: fallback.hover }),
		active: withDefaultColors(item.activeColors, fallback.active),
		activeBorder: item.activeBorderColor || fallback.activeBorder,
		input: withDefaultColors(styles.input?.colors, { color: fallback.input }),
		focusBorder: styles.input?.focusBorderColor || fallback.focusBorder,
		chip: withDefaultColors(styles.chip?.colors, fallback.chip),
		reset: resetColor || fallback.reset
	};

	const layoutSl = `${mainSl} .${prefix}FilterLayout`;
	const filterSl = `${mainSl} .${prefix}Filter`;
	const itemSl = `${filterSl} .${prefix}FilterItem`;
	const statusSl = `${mainSl} .${prefix}FilterStatus`;
	const textSl = `${itemSl}, ${statusSl}, ${statusSl} button, ${mainSl} .${prefix}FilterNoResults`;

	const justify = { left: 'flex-start', center: 'center', right: 'flex-end' }[alignment] || 'flex-start';

	return `
		${googleFontLink(typo)}
		${getTypoCSS(textSl, typo)?.styles}

		${layoutSl}{
			${isValidCSS('--apb-filter-gap', gap)}
			${isValidCSS('--apb-filter-space', marginBottom)}
			--apb-filter-justify: ${justify};
		}

		${filterSl} .${prefix}FilterLabel{
			${isValidCSS('color', labelColor)}
		}

		${itemSl}{
			${getColorsCSS(colors.item)}
			${isValidCSS('padding', getSpaceCSS(item.padding))}
			${getBorderCSS(withBorderColor(item.border))}
		}
		${itemSl}:hover:not(:disabled):not(.${prefix}Active){
			${getColorsCSS(colors.hover)}
		}
		${itemSl}.${prefix}Active{
			${getColorsCSS(colors.active)}
			${isValidCSS('border-color', colors.activeBorder)}
		}

		${statusSl} .${prefix}FilterResultCount{
			${isValidCSS('color', resultCountColor)}
		}
		${mainSl} .${prefix}FilterReset{
			${isValidCSS('color', colors.reset)}
		}
	`;
}
export default Filter;
