import { __ } from '@wordpress/i18n';
import { prefix } from '../../../utils/data';
import Spinner from '../Spinner';

const Button = ({ currentPage, totalPages, setPageNumber, label = __('Load More', 'advanced-post-block'), isLoading }) => {
	if (currentPage >= totalPages) return null;

	return <div className={`${prefix}LoadMore ${prefix}LoadMoreButton loadMoreButton`}>
		<button className={`${prefix}LoadMoreBtn loadMoreBtn`} onClick={() => setPageNumber(currentPage + 1)} disabled={isLoading} aria-busy={isLoading}>
			{label}

			{isLoading && <div className={`${prefix}LoadMoreBtnSpinner loadMoreBtnSpinner`}>
				<Spinner />
			</div>}
		</button>
	</div>
};

export default Button;
