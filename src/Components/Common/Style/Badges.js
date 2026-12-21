import { isValidCSS, getColorsCSS, getBoxCSS, getTypoCSS } from '../../../../../bpl-tools/utils/getCSS';
import { defaultColors, withDefaultColors } from '../../../utils/colors';

// Status badges (Single/Badges.js). Nothing is printed while they are off.
const Badges = ({ attributes, postSl, prefix, contentFlexAlign }) => {
	const { badges } = attributes;

	if (!badges?.enabled) {
		return '';
	}

	const { styles = {} } = badges;
	const { colors, typography = {}, padding = { top: '4px', right: '10px', bottom: '4px', left: '10px' }, radius = '50px', offset = {} } = styles || {};

	const badgesSl = `${postSl} .${prefix}Badges`;
	const badgeSl = `${postSl} .${prefix}Badge`;

	return `
		${getTypoCSS(badgeSl, typography)?.styles}
		${badgesSl}{
			${isValidCSS('--apb-badge-x', offset?.x)}
			${isValidCSS('--apb-badge-y', offset?.y)}
		}
		${badgesSl}.${prefix}InContent{
			justify-content: ${contentFlexAlign};
		}
		${badgeSl}{
			${getColorsCSS(withDefaultColors(colors, defaultColors.badge))}
			${isValidCSS('padding', getBoxCSS(padding))}
			${isValidCSS('border-radius', radius)}
		}
		${badgesSl} .${prefix}CatsBadge{
			position: static;
			margin: 0;
		}
	`;
}
export default Badges;
