/**
 * Posts per page in the browser (src/utils/perPage.js), read the way includes/Posts.php reads it.
 */
import { perPage, isAllPosts, withPerPage } from '../../src/utils/perPage';
import { count } from '../../src/utils/columns';

describe('perPage', () => {
	it('reads a negative count as "All", as blocks saved before isPostsPerPageAll store it', () => {
		expect(perPage({ postsPerPage: -1 })).toBe(-1);
		expect(perPage({ postsPerPage: '-1', isPostsPerPageAll: false })).toBe(-1);
		expect(perPage({ postsPerPage: -5 })).toBe(-1);
		expect(isAllPosts({ postsPerPage: -1 })).toBe(true);
	});

	it('reads isPostsPerPageAll like the server', () => {
		expect(perPage({ postsPerPage: 6, isPostsPerPageAll: true })).toBe(-1);
		expect(perPage({ postsPerPage: 6, isPostsPerPageAll: 'true' })).toBe(-1);
		expect(perPage({ postsPerPage: 6, isPostsPerPageAll: 'false' })).toBe(6);
		expect(perPage({ postsPerPage: 6, isPostsPerPageAll: ['x'] })).toBe(6);
	});

	it('keeps a count inside 1 to 36', () => {
		expect(perPage({ postsPerPage: 0 })).toBe(1);
		expect(perPage({ postsPerPage: 12 })).toBe(12);
		expect(perPage({ postsPerPage: 500 })).toBe(36);
		expect(perPage({ postsPerPage: '6abc' })).toBe(6);
		expect(perPage({ postsPerPage: 'abc' })).toBe(1);
		expect(perPage({ postsPerPage: [3] })).toBe(12);
		expect(perPage({})).toBe(12);
	});

	it('sets both attributes, and returns the same object when nothing changes', () => {
		expect(withPerPage({ postsPerPage: -1, layout: 'grid' })).toEqual({ postsPerPage: -1, isPostsPerPageAll: true, layout: 'grid' });

		const attributes = { postsPerPage: 6, isPostsPerPageAll: false };
		expect(withPerPage(attributes)).toBe(attributes);
	});
});

describe('column counts', () => {
	it('stay inside the Columns control range, 1 to 6', () => {
		expect(count(3, 2)).toBe(3);
		expect(count(99, 2)).toBe(6);
		expect(count(0, 2)).toBe(2);
		expect(count('x', 1)).toBe(1);
	});
});
