import { isValidCSS, getColorsCSS, getSpaceCSS, getBorderCSS, getMultiShadowCSS } from '../../../../../bpl-tools/utils/getCSS';
import { defaultColors, withDefaultColors } from '../../../utils/colors';

const ReadMore = ({ attributes, postReadMoreSl }) => {
	const { readMoreAlign, readMoreColors, readMoreHovColors, readMorePadding, readMoreBorder, readMore = {} } = attributes;
	const { styles = {} } = readMore || {};

	const { shadow = [], hoverBorder = { radius: '3px' }, hoverShadow = [], hoverAnimation = 'none' } = styles || {};

	return `
		${postReadMoreSl}{
			${isValidCSS('text-align', readMoreAlign)}
		}
		${postReadMoreSl} a{
			${getColorsCSS(withDefaultColors(readMoreColors, defaultColors.readMore))}
			${isValidCSS('padding', getSpaceCSS(readMorePadding))}
			${getBorderCSS(readMoreBorder)}
			${isValidCSS('box-shadow', getMultiShadowCSS(shadow))}
		}
		${postReadMoreSl} a:hover{
			${getColorsCSS(withDefaultColors(readMoreHovColors, defaultColors.readMoreHover))}
			${getBorderCSS(hoverBorder)}
			${isValidCSS('box-shadow', getMultiShadowCSS(hoverShadow))}
			${'zoom-in' === hoverAnimation ? 'transform: scale(1.05);' : ''}
			${'zoom-out' === hoverAnimation ? 'transform: scale(0.95);' : ''}
		}
	`;
}
export default ReadMore;
