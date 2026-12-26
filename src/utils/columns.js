// The grid layouts read their column counts from these custom properties (src/scss/layouts/_grid.scss).
// includes/Posts.php sets the same ones on the loading placeholder.

// The Columns control's range.
export const MAX_COLUMNS = 6;

// One device's column count, 1 to MAX_COLUMNS; anything that is not a positive number gives the fallback.
export const count = (value, fallback) => {
	const number = parseInt(value, 10);
	return number > 0 ? Math.min(MAX_COLUMNS, number) : fallback;
};

export const columnsStyle = (columns) => {
	const { desktop, tablet, mobile } = columns || {};

	return {
		'--apb-columns': count(desktop, 3),
		'--apb-columns-tablet': count(tablet, 2),
		'--apb-columns-mobile': count(mobile, 1)
	};
};
