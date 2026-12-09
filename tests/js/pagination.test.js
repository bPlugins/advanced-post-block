/**
 * How far the pager may go (src/utils/paginationStorage.js). The server caps the same way.
 */
import { pagedTotal } from '../../src/utils/paginationStorage';

describe('pagedTotal', () => {
	it('pages through every post without a page limit', () => {
		expect(pagedTotal(57, { postsPerPage: 6 })).toBe(57);
		expect(pagedTotal(57, { postsPerPage: 6, loadMore: { maxPages: 0 } })).toBe(57);
	});

	it('stops at the page limit', () => {
		expect(pagedTotal(57, { postsPerPage: 6, loadMore: { maxPages: 3 } })).toBe(18);
		expect(pagedTotal(10, { postsPerPage: 6, loadMore: { maxPages: 3 } })).toBe(10);
	});

	it('ignores a broken limit or a missing page size', () => {
		expect(pagedTotal(57, { postsPerPage: 6, loadMore: { maxPages: 'x' } })).toBe(57);
		expect(pagedTotal(57, { postsPerPage: 0, loadMore: { maxPages: 3 } })).toBe(57);
		expect(pagedTotal(57)).toBe(57);
	});
});
