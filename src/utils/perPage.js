// Posts per page, read the way includes/Posts.php (Posts::perPage) reads it, so the browser's page
// math matches the server's pages.

// The top of the Posts Per Page control. "All posts" is separate.
export const MAX_POSTS_PER_PAGE = 36;

// The isPostsPerPageAll flag as PHP's rest_sanitize_boolean() reads a scalar: 'false', '0' and ''
// are off. Anything that is not a boolean, number or string (an array) is off.
const isOn = value => {
	if ('string' === typeof value) return !['', 'false', '0'].includes(value.toLowerCase());
	if ('boolean' === typeof value || 'number' === typeof value) return Boolean(value);
	return false;
};

// A scalar as PHP's (int) cast reads it: leading digits, otherwise 0.
const toInt = value => {
	if ('boolean' === typeof value) return Number(value);
	const number = parseInt(value, 10);
	return Number.isNaN(number) ? 0 : number;
};

/**
 * Posts per page for a block: -1 for "All", otherwise 1 to MAX_POSTS_PER_PAGE. A negative count
 * means "All" too: blocks saved before isPostsPerPageAll existed store only that. Other values are
 * read as integers and kept inside 1 to MAX_POSTS_PER_PAGE (0 counts as 1); a list or object
 * counts as the default, 12.
 *
 * @param {Object} attributes Block attributes.
 * @returns {number}
 */
export const perPage = ({ isPostsPerPageAll, postsPerPage = 12 } = {}) => {
	if (isOn(isPostsPerPageAll)) return -1;

	const isScalar = ['string', 'number', 'boolean'].includes(typeof postsPerPage);
	const count = isScalar ? toInt(postsPerPage) : 12;

	return count < 0 ? -1 : Math.min(MAX_POSTS_PER_PAGE, Math.max(1, count));
};

// Whether a block shows all its posts on one page.
export const isAllPosts = attributes => -1 === perPage(attributes || {});

/**
 * The attributes with postsPerPage and isPostsPerPageAll set the way the server reads them. The
 * same object comes back when nothing changes.
 *
 * @param {Object} attributes Block attributes.
 * @returns {Object}
 */
export const withPerPage = attributes => {
	const count = perPage(attributes || {});
	const isAll = -1 === count;

	if (attributes && count === attributes.postsPerPage && isAll === attributes.isPostsPerPageAll) {
		return attributes;
	}

	return { ...attributes, postsPerPage: count, isPostsPerPageAll: isAll };
};
