import { createRoot } from 'react-dom';

import './style.scss';
import APBPosts from './Components/Frontend/APBPosts';
import { setGoogleFonts } from '../../bpl-tools/utils/googleFonts';
import { isGoogleFontsOn } from './utils/functions';

// Google Font links only after an administrator turned Google Fonts on (const apbgooglefonts)
setGoogleFonts(isGoogleFontsOn());

document.addEventListener('DOMContentLoaded', () => {
	const postsEls = document.querySelectorAll('.wp-block-ap-block-posts');
	postsEls.forEach(postsEl => {
		const nonce = JSON.parse(postsEl.dataset.nonce);
		const attributes = JSON.parse(postsEl.dataset.attributes);

		// The signed query, the REST address and the filter choices printed by render.php.
		let request = {};
		try {
			request = JSON.parse(postsEl.dataset.request || '{}');
		} catch (error) {
			request = {};
		}

		createRoot(postsEl).render(<APBPosts nonce={nonce} attributes={attributes} id={postsEl.id} request={request} />);

		postsEl?.removeAttribute('data-nonce');
		postsEl?.removeAttribute('data-attributes');
		postsEl?.removeAttribute('data-request');
	});
});
