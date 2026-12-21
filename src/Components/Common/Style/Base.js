import { isValidCSS, getBackgroundCSS, getBorderCSS, getSpaceCSS, getMultiShadowCSS } from '../../../../../bpl-tools/utils/getCSS';
import { withBorderColor } from '../../../utils/colors';

const Base = ({ attributes, postSl, newsTickerSl, contentFlexAlign, prefix }) => {
	const { contentBG, hoverContentBG = {}, contentPadding, border, hoverBorder = {}, shadow = [], hoverShadow = [] } = attributes;

	return `
		${postSl}{
			${getBorderCSS(withBorderColor(border))}
			${isValidCSS('box-shadow', getMultiShadowCSS(shadow))}
		}
		${postSl}:hover{
			${getBorderCSS(withBorderColor(hoverBorder))}
			${isValidCSS('box-shadow', getMultiShadowCSS(hoverShadow))}
		}

		${postSl}:not(.${prefix}Overlay){
			${getBackgroundCSS(contentBG)}
		}
		${postSl}:not(.${prefix}Overlay):hover{
			${getBackgroundCSS(hoverContentBG)}
		}

		${newsTickerSl}{
			${getBackgroundCSS(contentBG)}
			${getBorderCSS(withBorderColor(border))}
			${isValidCSS('box-shadow', getMultiShadowCSS(shadow))}
		}
		${newsTickerSl}:hover{
			${getBackgroundCSS(hoverContentBG)}
			${getBorderCSS(withBorderColor(hoverBorder))}
			${isValidCSS('box-shadow', getMultiShadowCSS(hoverShadow))}
		}

		${postSl} .${prefix}Text{
			${isValidCSS('padding', getSpaceCSS(contentPadding))}
		}
		${postSl}.${prefix}Overlay .${prefix}Text{
			${getBackgroundCSS(contentBG)}
			${isValidCSS('align-items', contentFlexAlign)}
		}

		${postSl}.${prefix}Overlay:hover .${prefix}Text{
			${getBackgroundCSS(hoverContentBG)}
		}

		${postSl} .${prefix}Text .${prefix}CatsBadge.${prefix}AboveContent{
			${isValidCSS('justify-content', contentFlexAlign)}
		}
	`;
}
export default Base;
