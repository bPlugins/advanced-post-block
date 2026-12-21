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
		${postMetaSl} .apbMetaItem{
			${isValidCSS('color', metaTextColor)}
		}
		${postMetaSl} .apbMetaItem:hover{
			${isValidCSS('color', hoverColor)}
		}
		${postMetaSl} a{
			${colorCSS('color', metaLinkColor || defaultColors.metaLink)}
		}
		${postMetaSl} a:hover{
			${isValidCSS('color', linkHoverColor)}
		}
		${postMetaSl} .apbMetaItem svg{
			${colorCSS('fill', metaIconColor)}
			${colorCSS('color', metaIconColor)}
		}
		${postMetaSl} .apbMetaItem:hover svg{
			${isValidCSS('fill', iconHoverColor)}
			${isValidCSS('color', iconHoverColor)}
		}
		${postMetaSl} .apbMetaSeparator{
			${isValidCSS('color', separatorColor)}
		}
	`;
}
export default Meta;
