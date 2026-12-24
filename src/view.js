import { createRoot } from 'react-dom';

import './style.scss';
import APBPosts from './Components/Frontend/APBPosts';
import { setGoogleFonts } from '../../bpl-tools/utils/googleFonts';
import { isGoogleFontsOn } from './utils/functions';

// Google Font links only after an administrator turned Google Fonts on (const apbgooglefonts)
setGoogleFonts(isGoogleFontsOn());

// The REST address render.php printed for the page (var apbViewConfig). A Contributor can type a
// look-alike block wrapper into a Custom HTML block, so a block's own data-request is used only
// when it points there.
const getTrustedRestUrl = () => {
	try {
		const restUrl = window.apbViewConfig?.restUrl;

		return 'string' === typeof restUrl && restUrl ? new URL(restUrl, window.location.href) : null;
	} catch (error) {
		return null;
	}
};

const isTrustedRestUrl = (url, trustedUrl) => {
	if (!trustedUrl || 'string' !== typeof url || !url) return false;

	try {
		const requestUrl = new URL(url, window.location.href);

		// Plain permalinks carry the route in ?rest_route=.
		return requestUrl.origin === window.location.origin
			&& requestUrl.origin === trustedUrl.origin
			&& requestUrl.pathname === trustedUrl.pathname
			&& requestUrl.searchParams.get('rest_route') === trustedUrl.searchParams.get('rest_route');
	} catch (error) {
		return false;
	}
};

document.addEventListener('DOMContentLoaded', () => {
	const trustedRestUrl = getTrustedRestUrl();

	const postsEls = document.querySelectorAll('.wp-block-ap-block-posts');
	postsEls.forEach(postsEl => {
		// One broken block never stops the others.
		try {
			// render.php ids are apbAdvancedPosts-N. The id also builds the block's CSS selectors.
			if (!/^[A-Za-z][\w-]*$/.test(postsEl.id || '')) return;

			const nonce = JSON.parse(postsEl.dataset.nonce);
			const attributes = JSON.parse(postsEl.dataset.attributes);

			// The signed query, the REST address and the filter choices printed by render.php.
			let request = {};
			try {
				request = JSON.parse(postsEl.dataset.request || '{}');
			} catch (error) {
				request = {};
			}
			if (!request || 'object' !== typeof request || Array.isArray(request)) {
				request = {};
			}

			// Without an address the block falls back to the admin-ajax action, which still only
			// answers a query the server signed. The frontend never sends a REST nonce.
			if (!isTrustedRestUrl(request.url, trustedRestUrl)) {
				delete request.url;
			}
			delete request.nonce;

			createRoot(postsEl).render(<APBPosts nonce={nonce} attributes={attributes} id={postsEl.id} request={request} />);

			postsEl.removeAttribute('data-nonce');
			postsEl.removeAttribute('data-attributes');
			postsEl.removeAttribute('data-request');
		} catch (error) {
			// Not a block render.php printed: left as it is.
		}
	});
});
