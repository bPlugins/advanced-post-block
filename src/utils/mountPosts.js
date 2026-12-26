// The wrapper render.php prints for every grid (block and [apb] shortcode).
export const postsSelector = '.wp-block-ap-block-posts';

/**
 * Builds the function that mounts the grids inside a part of the page. Page builders (Elementor's
 * editor, popups, AJAX templates) add grids after the page has loaded, so it can run any number of
 * times, on the whole page or on the part a builder just inserted.
 *
 * A wrapper is mounted once: render.php's data-attributes is removed on mount, so its presence
 * means "not mounted yet", and an element is remembered before it is handed over, so a second
 * call never creates another React root on it, even when the first mount failed.
 *
 * @param {Function} mountOne Mounts one wrapper (reads its data-* and renders the grid).
 * @param {Function} onError  Called with the error when one wrapper fails; the others still mount.
 * @return {Function} ( root = document ) => void
 */
export const createMounter = (mountOne, onError = () => {}) => {
	const seen = new WeakSet();

	const mountEl = postsEl => {
		if (seen.has(postsEl) || !postsEl.hasAttribute('data-attributes')) return;
		seen.add(postsEl);

		// One broken wrapper never stops the other grids.
		try {
			mountOne(postsEl);
		} catch (error) {
			onError(error);
		}
	};

	return (root = document) => {
		if (!root) return;

		if ('function' === typeof root.matches && root.matches(postsSelector)) {
			mountEl(root);
		}

		if ('function' === typeof root.querySelectorAll) {
			root.querySelectorAll(postsSelector).forEach(mountEl);
		}
	};
};

/**
 * Runs the mounter now, or at DOMContentLoaded while the page is still loading, and lets themes,
 * builders and Elementor mount grids they add later.
 *
 * @param {Function} mountAll What createMounter() returned.
 * @return {void}
 */
export const startMounting = mountAll => {
	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', () => mountAll());
	} else {
		mountAll();
	}

	// For themes and builders that load content by AJAX: window.apbMountPosts( insertedElement ).
	window.apbMountPosts = root => mountAll(root || document);

	// Elementor renders widgets after the page has loaded: in its editor, popups and AJAX templates.
	// 'global' runs for every element, so a shortcode inside a Text Editor widget is covered too.
	let hooked = false;
	const hookElementor = () => {
		const hooks = window.elementorFrontend?.hooks;
		if (hooked || !hooks || 'function' !== typeof hooks.addAction) return;
		hooked = true;

		hooks.addAction('frontend/element_ready/global', $scope => mountAll($scope?.[0]));
	};

	if (window.elementorFrontend?.hooks) {
		hookElementor();
	} else {
		// Elementor sends its init event to window as a DOM event and through jQuery; older versions
		// only through jQuery. Both are listened to, and the hook is added once.
		window.addEventListener('elementor/frontend/init', hookElementor);
		window.jQuery?.(window).on('elementor/frontend/init', hookElementor);
	}
};
