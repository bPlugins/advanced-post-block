// The grid layouts read their column counts from these custom properties (src/scss/layouts/_grid.scss).
// includes/Posts.php sets the same ones on the loading placeholder.
const count = (value, fallback) => {
	const number = parseInt(value, 10);
	return number > 0 ? number : fallback;
};

export const columnsStyle = (columns) => {
	const { desktop, tablet, mobile } = columns || {};

	return {
		'--apb-columns': count(desktop, 3),
		'--apb-columns-tablet': count(tablet, 2),
		'--apb-columns-mobile': count(mobile, 1)
	};
};
