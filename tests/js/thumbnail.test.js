/**
 * Featured images get a right-sized file (srcset + sizes), their own width and height, and lazy
 * loading below the first screen (src/utils/thumbnail.js, Common/Single/FeatureImage.js).
 */
// data.js pulls in SVG shapes Jest cannot parse; the components only need the class prefix
jest.mock('../../src/utils/data', () => ({ prefix: 'apb' }));

import { TextEncoder } from 'util';

import { thumbnailProps, thumbnailSizes, eagerCount } from '../../src/utils/thumbnail';
import FeatureImage from '../../src/Components/Common/Single/FeatureImage';
import Overlay from '../../src/Components/Common/SubLayout/Overlay';

// react-dom/server needs TextEncoder, which Jest's jsdom does not have.
global.TextEncoder = global.TextEncoder || TextEncoder;
const { renderToStaticMarkup } = require('react-dom/server');

const thumbnail = {
	url: 'https://example.com/wp-content/uploads/photo-768x512.jpg',
	alt: 'A photo',
	width: 768,
	height: 512,
	srcset: 'https://example.com/wp-content/uploads/photo-300x200.jpg 300w, https://example.com/wp-content/uploads/photo-768x512.jpg 768w'
};
const grid = { layout: 'grid', columns: { desktop: 3, tablet: 2, mobile: 1 }, isFImg: true, image: {} };

// The <img> markup a component prints.
const imgOf = element => renderToStaticMarkup(element).match(/<img[^>]*>/)?.[0] || '';

describe('thumbnailSizes', () => {
	it('follows the block columns at the stylesheet breakpoints', () => {
		expect(thumbnailSizes(grid, 0)).toBe('(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 34vw');
		expect(thumbnailSizes({ layout: 'grid', columns: { desktop: 4, tablet: 3, mobile: 2 } }, 0)).toBe('(max-width: 640px) 50vw, (max-width: 1024px) 34vw, 25vw');
	});

	it('falls back to 3 / 2 / 1 columns for missing or broken values', () => {
		expect(thumbnailSizes({ layout: 'masonry' }, 0)).toBe('(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 34vw');
		expect(thumbnailSizes({ layout: 'grid', columns: { desktop: 'x', tablet: 0, mobile: 99 } }, 0)).toBe('(max-width: 640px) 17vw, (max-width: 1024px) 50vw, 34vw');
	});

	it('gives the magazine lead post its larger share', () => {
		expect(thumbnailSizes({ layout: 'magazine1', columns: grid.columns }, 0)).toBe('(max-width: 1024px) 100vw, 67vw');
		expect(thumbnailSizes({ layout: 'magazine1', columns: grid.columns }, 2)).toBe('(max-width: 1024px) 100vw, 34vw');
		expect(thumbnailSizes({ layout: 'magazine2', columns: grid.columns }, 0)).toBe('100vw');
		expect(thumbnailSizes({ layout: 'magazine2', columns: grid.columns }, 1)).toBe(thumbnailSizes(grid, 1));
	});
});

describe('thumbnailProps', () => {
	it('keeps the first row eager and lazy-loads the rest', () => {
		expect([0, 1, 2, 3, 4].map(index => thumbnailProps(thumbnail, grid, index).loading)).toEqual(['eager', 'eager', 'eager', 'lazy', 'lazy']);
		expect(thumbnailProps(thumbnail, { ...grid, layout: 'magazine1' }, 1).loading).toBe('lazy');
		expect(thumbnailProps(thumbnail, { ...grid, layout: 'slider' }, 5).loading).toBe('eager');
		expect(thumbnailProps(thumbnail, { ...grid, layout: 'slider' }, 6).loading).toBe('lazy');
		expect(eagerCount({ layout: 'ticker', tickerVisible: 5 })).toBe(5);
	});

	it('is never lazy without a place in the list', () => {
		expect(thumbnailProps(thumbnail, grid).loading).toBe('eager');
	});

	it('sends srcset, sizes, width and height of the post image', () => {
		expect(thumbnailProps(thumbnail, grid, 0)).toEqual({
			decoding: 'async',
			loading: 'eager',
			srcSet: thumbnail.srcset,
			sizes: thumbnailSizes(grid, 0),
			width: 768,
			height: 512
		});
	});

	it('leaves srcset and the size out when they are unknown', () => {
		expect(thumbnailProps(null, grid, 0)).toEqual({ decoding: 'async', loading: 'eager' });
		expect(thumbnailProps({ url: thumbnail.url, alt: '', width: 0, height: 0, srcset: '' }, grid, 0)).toEqual({ decoding: 'async', loading: 'eager' });
		expect(thumbnailProps({ url: thumbnail.url, alt: '' }, grid, 0)).toEqual({ decoding: 'async', loading: 'eager' });
	});
});

describe('FeatureImage', () => {
	const post = { id: 1, link: 'https://example.com/post/', thumbnail };

	it('prints srcset, sizes, width, height, decoding and loading', () => {
		const img = imgOf(<FeatureImage post={post} attributes={grid} index={3} />);

		expect(img).toContain(`src="${thumbnail.url}"`);
		expect(img).toContain('alt="A photo"');
		expect(img).toContain(`srcSet="${thumbnail.srcset}"`);
		expect(img).toContain(`sizes="${thumbnailSizes(grid, 3)}"`);
		expect(img).toContain('width="768"');
		expect(img).toContain('height="512"');
		expect(img).toContain('decoding="async"');
		expect(img).toContain('loading="lazy"');
	});

	it('keeps the first image eager', () => {
		expect(imgOf(<FeatureImage post={post} attributes={grid} index={0} />)).toContain('loading="eager"');
	});

	it('prints the fallback image without the post image srcset or size', () => {
		const img = imgOf(<FeatureImage post={{ ...post, thumbnail: { url: false, alt: '', width: 0, height: 0, srcset: '' } }} attributes={{ ...grid, image: { defaultImage: 'https://example.com/fallback.jpg' } }} index={0} />);

		expect(img).toContain('src="https://example.com/fallback.jpg"');
		expect(img).not.toMatch(/srcSet|sizes|width=|height=/);
	});

	it('prints the same attributes in the overlay sub-layout', () => {
		const img = imgOf(<Overlay post={{ ...post, title: 'Title' }} attributes={{ ...grid, subLayout: 'overlay-content' }} postClass='apbPost' index={4} />);

		expect(img).toContain(`srcSet="${thumbnail.srcset}"`);
		expect(img).toContain('width="768"');
		expect(img).toContain('loading="lazy"');
	});
});
