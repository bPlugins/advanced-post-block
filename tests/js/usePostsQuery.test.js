/**
 * Page 1 printed by render.php (src/hooks/usePostsQuery.js): the hook starts settled on it with
 * no request, and asks the server for everything else.
 */
import { createElement, act } from 'react';
import { createRoot } from 'react-dom/client';

import usePostsQuery, { getInitial } from '../../src/hooks/usePostsQuery';

global.IS_REACT_ACT_ENVIRONMENT = true;

const initial = { posts: [{ id: 1 }, { id: 2 }], totalPosts: 5 };
const request = { url: 'https://example.com/wp-json/apb/v1/posts', query: '{"query":{}}', sig: 'abc', initial };
const empty = { tax: {} };
const picked = { tax: { category: ['news'] } };

// Renders the hook and keeps its latest result.
const renderHook = props => {
	const result = { current: null };
	const container = document.createElement('div');
	const root = createRoot(container);

	const Probe = probeProps => {
		result.current = usePostsQuery(probeProps);
		return null;
	};

	const render = next => act(() => {
		root.render(createElement(Probe, next));
	});

	render(props);

	return { result, rerender: render, unmount: () => act(() => root.unmount()) };
};

const flush = () => act(() => new Promise(resolve => setTimeout(resolve, 0)));

describe('getInitial', () => {
	it('answers page 1 of the signed query with nothing picked', () => {
		expect(getInitial(request, empty, 1)).toBe(initial);
		expect(getInitial(request, empty, '1')).toBe(initial);
	});

	it('is null for any other request', () => {
		expect(getInitial(request, empty, 2)).toBeNull();
		expect(getInitial(request, picked, 1)).toBeNull();
		expect(getInitial({ ...request, initial: undefined }, empty, 1)).toBeNull();
		expect(getInitial({ ...request, initial: { posts: 'x' } }, empty, 1)).toBeNull();
		// The editor sends attributes; its requests never start from a printed page.
		expect(getInitial({ url: request.url, attrs: '{}', nonce: 'n', initial }, empty, 1)).toBeNull();
	});
});

describe('usePostsQuery with a printed page 1', () => {
	let fetchMock;

	beforeEach(() => {
		fetchMock = jest.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ posts: [{ id: 3 }, { id: 4 }], totalPosts: 5 }) }));
		window.fetch = fetchMock;
	});

	it('starts settled on it, with no request', async () => {
		const { result, unmount } = renderHook({ request, selection: empty, pageNumber: 1 });
		await flush();

		expect(fetchMock).not.toHaveBeenCalled();
		expect(result.current.posts).toEqual(initial.posts);
		expect(result.current.totalPosts).toBe(5);
		expect(result.current.isLoading).toBe(false);
		expect(result.current.hasLoaded).toBe(true);
		unmount();
	});

	it('asks for page 2 and adds it to the printed posts with Load More', async () => {
		const { result, rerender, unmount } = renderHook({ request, selection: empty, pageNumber: 1, loadMoreType: 'button' });

		rerender({ request, selection: empty, pageNumber: 2, loadMoreType: 'button' });
		expect(result.current.isLoading).toBe(true);
		await flush();

		expect(fetchMock).toHaveBeenCalledTimes(1);
		expect(fetchMock.mock.calls[0][0]).toContain('page=2');
		expect(result.current.posts.map(post => post.id)).toEqual([1, 2, 3, 4]);
		unmount();
	});

	it('asks again after a filter pick, and back on page 1 with nothing picked', async () => {
		const { rerender, unmount } = renderHook({ request, selection: empty, pageNumber: 1 });

		rerender({ request, selection: picked, pageNumber: 1 });
		await flush();
		expect(fetchMock).toHaveBeenCalledTimes(1);
		expect(fetchMock.mock.calls[0][0]).toContain('tax%5Bcategory%5D=news');

		rerender({ request, selection: empty, pageNumber: 1 });
		await flush();
		expect(fetchMock).toHaveBeenCalledTimes(2);
		unmount();
	});

	it('asks on retry', async () => {
		const { result, unmount } = renderHook({ request, selection: empty, pageNumber: 1 });

		act(() => result.current.retry());
		await flush();

		expect(fetchMock).toHaveBeenCalledTimes(1);
		unmount();
	});

	it('asks when the page did not start on page 1 or with a pick', async () => {
		const first = renderHook({ request, selection: empty, pageNumber: 3 });
		await flush();
		expect(fetchMock).toHaveBeenCalledTimes(1);
		first.unmount();

		const second = renderHook({ request, selection: picked, pageNumber: 1 });
		await flush();
		expect(fetchMock).toHaveBeenCalledTimes(2);
		second.unmount();
	});

	it('ignores it in the editor', async () => {
		const { unmount } = renderHook({ request: { url: request.url, attrs: '{}', initial }, selection: empty, pageNumber: 1 });
		await flush();

		expect(fetchMock).toHaveBeenCalledTimes(1);
		expect(fetchMock.mock.calls[0][0]).toContain('attrs=');
		unmount();
	});
});
