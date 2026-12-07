import { isValidCSS, getSpaceCSS } from '../../../../../bpl-tools/utils/getCSS';
import { defaultColors, colorCSS } from '../../../utils/colors';

const Meta = ({ attributes, postMetaSl, contentFlexAlign }) => {
	const { metaTextColor, metaLinkColor, metaIconColor, metaMargin, meta = {}, } = attributes;
	const { styles = {} } = meta || {};

	const { hoverColor = '', linkHoverColor = '', iconHoverColor = '', separatorColor = '' } = styles || {};

	return `
		${postMetaSl}{
			${isValidCSS('justify-content', contentFlexAlign)}
			${isValidCSS('margin', getSpaceCSS(metaMargin))}
		}
		${postMetaSl} .metaItem{
			${isValidCSS('color', metaTextColor)}
		}
		${postMetaSl} .metaItem:hover{
			${isValidCSS('color', hoverColor)}
		}
		${postMetaSl} a{
			${colorCSS('color', metaLinkColor || defaultColors.metaLink)}
		}
		${postMetaSl} a:hover{
			${isValidCSS('color', linkHoverColor)}
		}
		${postMetaSl} .metaItem svg{
			${colorCSS('fill', metaIconColor)}
			${colorCSS('color', metaIconColor)}
		}
		${postMetaSl} .metaItem:hover svg{
			${isValidCSS('fill', iconHoverColor)}
			${isValidCSS('color', iconHoverColor)}
		}
		${postMetaSl} .metaSeparator{
			${isValidCSS('color', separatorColor)}
		}
	`;
}
export default Meta;
