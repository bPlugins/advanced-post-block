/**
 * Mounting grids on demand (src/utils/mountPosts.js): at page load and again for the grids page
 * builders such as Elementor add later.
 */
import { createMounter, startMounting } from '../../src/utils/mountPosts';

const wrapper = (id, withData = true) => `<div class="wp-block-ap-block-posts" id="${id}"${withData ? ' data-attributes="{}" data-request="{}"' : ''}></div>`;

// Stands in for view.js: records the element and removes the data-* the way it does.
const fakeMount = () => {
	const mounted = [];
	const mountOne = el => {
		mounted.push(el.id);
		el.removeAttribute('data-attributes');
		el.removeAttribute('data-request');
	};

	return { mounted, mountOne };
};

describe('createMounter', () => {
	beforeEach(() => {
		document.body.innerHTML = '';
	});

	it('mounts every wrapper in the page once; a second call is a no-op', () => {
		document.body.innerHTML = wrapper('a') + wrapper('b');
		const { mounted, mountOne } = fakeMount();
		const mountAll = createMounter(mountOne);

		mountAll();
		mountAll();
		mountAll(document);

		expect(mounted).toEqual(['a', 'b']);
	});

	it('never hands the same element over twice, even when it keeps its data-* (failed mount)', () => {
		document.body.innerHTML = wrapper('a');
		const mountOne = jest.fn(() => {
			throw new Error('broken JSON');
		});
		const onError = jest.fn();
		const mountAll = createMounter(mountOne, onError);

		mountAll();
		mountAll();

		expect(mountOne).toHaveBeenCalledTimes(1);
		expect(onError).toHaveBeenCalledTimes(1);
	});

	it('one broken wrapper does not stop the others', () => {
		document.body.innerHTML = wrapper('a') + wrapper('b');
		const mounted = [];
		const mountAll = createMounter(el => {
			if ('a' === el.id) throw new Error('broken');
			mounted.push(el.id);
		});

		mountAll();

		expect(mounted).toEqual(['b']);
	});

	it('finds a wrapper inside the given root only, and the root itself', () => {
		document.body.innerHTML = `${wrapper('outside')}<section id="scope"><div>${wrapper('inside')}</div></section>`;
		const { mounted, mountOne } = fakeMount();
		const mountAll = createMounter(mountOne);

		mountAll(document.getElementById('scope'));
		expect(mounted).toEqual(['inside']);

		const outside = document.getElementById('outside');
		mountAll(outside);
		expect(mounted).toEqual(['inside', 'outside']);
	});

	it('skips wrappers without render.php data (already mounted, or not a printed block)', () => {
		document.body.innerHTML = wrapper('plain', false);
		const { mounted, mountOne } = fakeMount();

		createMounter(mountOne)();

		expect(mounted).toEqual([]);
	});

	it('mounts a wrapper added after the first run', () => {
		document.body.innerHTML = wrapper('a');
		const { mounted, mountOne } = fakeMount();
		const mountAll = createMounter(mountOne);

		mountAll();
		document.body.insertAdjacentHTML('beforeend', wrapper('later'));
		mountAll();

		expect(mounted).toEqual(['a', 'later']);
	});

	it('ignores a missing root', () => {
		const mountOne = jest.fn();

		createMounter(mountOne)(null);

		expect(mountOne).not.toHaveBeenCalled();
	});
});

describe('startMounting', () => {
	// startMounting() runs once per page in view.js; here each test removes the window listeners it added.
	let listeners = [];
	beforeEach(() => {
		const add = window.addEventListener.bind(window);
		jest.spyOn(window, 'addEventListener').mockImplementation((type, cb, options) => {
			listeners.push([type, cb]);
			add(type, cb, options);
		});
	});

	afterEach(() => {
		listeners.forEach(([type, cb]) => window.removeEventListener(type, cb));
		listeners = [];
		jest.restoreAllMocks();
		document.body.innerHTML = '';
		delete window.apbMountPosts;
		delete window.elementorFrontend;
	});

	it('mounts at once when the page has loaded, and exposes window.apbMountPosts', () => {
		document.body.innerHTML = wrapper('a');
		const mountAll = jest.fn();

		startMounting(mountAll);
		expect(mountAll).toHaveBeenCalledTimes(1);

		const el = document.getElementById('a');
		window.apbMountPosts(el);
		expect(mountAll).toHaveBeenLastCalledWith(el);
	});

	it('mounts the grids inside each element Elementor reports ready (hooks already there)', () => {
		const actions = {};
		window.elementorFrontend = { hooks: { addAction: (name, cb) => (actions[name] = cb) } };
		const mountAll = jest.fn();

		startMounting(mountAll);

		const scope = document.createElement('div');
		actions['frontend/element_ready/global']([scope]);
		expect(mountAll).toHaveBeenLastCalledWith(scope);
	});

	it('hooks Elementor once on its init event when its frontend starts later', () => {
		const addAction = jest.fn();
		const mountAll = jest.fn();

		startMounting(mountAll);
		expect(addAction).not.toHaveBeenCalled();

		window.elementorFrontend = { hooks: { addAction } };
		window.dispatchEvent(new Event('elementor/frontend/init'));
		window.dispatchEvent(new Event('elementor/frontend/init'));

		expect(addAction).toHaveBeenCalledTimes(1);
		expect(addAction.mock.calls[0][0]).toBe('frontend/element_ready/global');
	});
});
