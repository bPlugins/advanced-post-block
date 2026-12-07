import { getTypoCSS } from '../../../../../bpl-tools/utils/getCSS';
import { googleFontLink } from '../../../utils/functions';

const Typography = ({ attributes, postTitleSl, postMetaSl, postSl, postReadMoreSl, prefix }) => {
	const { titleTypo, metaTypo, excerptTypo, readMoreTypo, badges } = attributes;

	return `
		${googleFontLink(titleTypo)}
		${googleFontLink(metaTypo)}
		${googleFontLink(excerptTypo)}
		${googleFontLink(readMoreTypo)}
		${badges?.enabled ? googleFontLink(badges.styles?.typography) : ''}
		${getTypoCSS(`${postTitleSl}, ${postTitleSl} a`, titleTypo)?.styles}
		${getTypoCSS(`${postMetaSl}, ${postMetaSl} *, ${postSl} .${prefix}CatsBadge`, metaTypo)?.styles}
		${getTypoCSS(`${postSl} .${prefix}Excerpt`, excerptTypo)?.styles}
		${getTypoCSS(`${postReadMoreSl} a`, readMoreTypo)?.styles}
	`;
}
export default Typography;
