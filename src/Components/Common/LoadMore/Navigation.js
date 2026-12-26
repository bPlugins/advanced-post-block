import { prefix } from '../../../utils/data';

const Navigation = ({ id, currentPage, totalPages, prevLabel, nextLabel, setPageNumber, scrollTop }) => {
	const { enabled = false, offset: scrollTopOffset = 50 } = scrollTop || {};

	const handlePageChange = newPage => {
		setPageNumber(newPage);
		if (enabled) {
			const element = document.getElementById(id);
			if (element) {
				const top = element.getBoundingClientRect().top + window.scrollY - scrollTopOffset;
				window.scrollTo({ top, behavior: 'smooth' });
			}
		}
	};

	return <ul className={`${prefix}LoadMore ${prefix}LoadMoreNavigation`}>
		<li
			className={`${prefix}LoadMoreBtn ${currentPage === 1 ? `${prefix}Active ${prefix}Disabled` : ''}`}
			onClick={() => currentPage === 1 ? null : handlePageChange(currentPage - 1)}
		>
			{prevLabel}
		</li>

		<li
			className={`${prefix}LoadMoreBtn ${currentPage === totalPages ? `${prefix}Active ${prefix}Disabled` : ''}`}
			onClick={() => currentPage === totalPages ? null : handlePageChange(currentPage + 1)}
		>
			{nextLabel}
		</li>
	</ul>
};

export default Navigation;
