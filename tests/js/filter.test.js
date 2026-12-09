/**
 * The visitor's filter selection (src/utils/filter.js): nothing survives that the current settings
 * do not offer, so a changed setting cannot leave a pick the visitor has no control to remove.
 */
import { cleanSelection, emptySelection, fillFilter, getFilter, isSelectionEmpty, supportsFilter } from '../../src/utils/filter';

// fillFilter adds the defaults each plugin needs (Pro has search, sort, author and date too)
const filter = fillFilter({ enabled: true, taxonomies: [{ taxonomy: 'category' }, { taxonomy: 'post_tag' }] });

describe('cleanSelection', () => {
	it('empties the selection while the filter is off', () => {
		expect(cleanSelection({ tax: { category: ['news'] } }, fillFilter({ ...filter, enabled: false }))).toEqual(emptySelection());
	});

	it('drops taxonomies the filter no longer offers and empty picks', () => {
		const clean = cleanSelection({ tax: { category: ['news', 'sport'], genre: ['jazz'], post_tag: [''] } }, filter);
		expect(Object.keys(clean.tax)).toEqual(['category']);
		expect(clean.tax.category[0]).toBe('news');
	});

	it('survives a broken selection', () => {
		expect(cleanSelection(null, filter)).toEqual(emptySelection());
		expect(cleanSelection({ tax: { category: 'news' } }, filter)).toEqual(emptySelection());
	});
});

describe('getFilter', () => {
	const facets = taxonomies => getFilter({ frontendFilter: { enabled: true, taxonomies } }).taxonomies.map(facet => facet.taxonomy);

	it('keeps a filter for each taxonomy it works with, in the saved order', () => {
		expect(facets([{ taxonomy: 'post_tag' }, { taxonomy: 'category' }])).toEqual(['post_tag', 'category']);
	});

	it('keeps one filter per taxonomy and leaves out the ones it does not offer', () => {
		expect(facets([{ taxonomy: 'category', label: 'First' }, { taxonomy: 'genre' }, { taxonomy: 'category', label: 'Second' }])).toEqual(['category']);
		expect(getFilter({ frontendFilter: { enabled: true, taxonomies: [{ taxonomy: 'category', label: 'First' }, { taxonomy: 'category', label: 'Second' }] } }).taxonomies[0].label).toBe('First');
	});
});

describe('isSelectionEmpty', () => {
	it('is empty with no picks', () => {
		expect(isSelectionEmpty(emptySelection())).toBe(true);
		expect(isSelectionEmpty({ tax: { category: [] } })).toBe(true);
		expect(isSelectionEmpty({ tax: { category: ['news'] } })).toBe(false);
	});
});

describe('supportsFilter', () => {
	it('is off for the ticker layouts', () => {
		expect(supportsFilter('ticker')).toBe(false);
		expect(supportsFilter('newsTicker')).toBe(false);
		expect(supportsFilter('default')).toBe(true);
	});
});
