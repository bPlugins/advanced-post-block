import { isValidCSS, getColorsCSS, getSpaceCSS } from '../../../../../bpl-tools/utils/getCSS';
import { defaultColors, withDefaultColors } from '../../../utils/colors';

const Pagination = ({ attributes, loadMoreSl }) => {
	const { paginationColors, paginationHovColors, paginationPadding, paginationSpacing, loadMore = {} } = attributes;
	const { alignment = 'center' } = loadMore || {};

	return `
		${loadMoreSl}{
			${isValidCSS('gap', paginationSpacing)}
			${isValidCSS('justify-content', alignment)}
		}
		${loadMoreSl} .loadMoreBtn{
			font-size: 15px;
			${getColorsCSS(withDefaultColors(paginationColors, defaultColors.pagination))}
			${isValidCSS('padding', getSpaceCSS(paginationPadding))}
		}
		${loadMoreSl} .loadMoreBtn:hover,
		${loadMoreSl} .loadMoreBtn.active{
			${getColorsCSS(withDefaultColors(paginationHovColors, defaultColors.paginationHover))}
		}

		@media only screen and (max-width: 640px) {
			${loadMoreSl}{
				${isValidCSS('gap', paginationSpacing ? `calc( ${paginationSpacing} / 2 )` : '')}
			}
			${loadMoreSl} .loadMoreBtn{
				font-size: 12px;
				${isValidCSS('padding', getSpaceCSS(paginationPadding)?.split(' ').map(v => `calc( ${v} / 2 )`).join(' '))}
			}
		}
	`;
}
export default Pagination;
