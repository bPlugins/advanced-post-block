/**
 * APB Post View Tracker
 * Tracks post views via AJAX. Sets no cookie.
 *
 * Asks the site for a token, then sends the view with it a few seconds later; the token is fetched
 * here rather than printed in the page, so a page served from a page cache still counts.
 *
 * With the WP Consent API active (CookieYes, Complianz and other consent tools support it), the view
 * is sent only with the visitor's consent to statistics, and as soon as they give it on this page.
 *
 * @package APB
 */
(function () {
	if (window.apbViewTracked) {
		return;
	}
	window.apbViewTracked = true;

	const { ajaxUrl, postId, wait = 4000 } = apbPostViewTracker;

	const post = (action, data = {}) => fetch(ajaxUrl, {
		method: 'POST',
		credentials: 'same-origin',
		body: new URLSearchParams({ action, post_id: postId, ...data })
	}).then(res => res.json());

	let sent = false;
	const send = () => {
		if (sent) {
			return;
		}
		sent = true;

		post('apb_post_view_token')
			.then(res => {
				if (!res || !res.success) {
					return;
				}

				const { issued, token, nonce } = res.data;
				setTimeout(() => post('apb_post_view', { issued, token, nonce }).catch(() => { }), wait);
			})
			.catch(() => { });
	};

	// Without the WP Consent API there is nothing to wait for. With it, wp_has_consent() also answers
	// yes while no consent tool sets a consent type.
	const allowed = () => 'function' !== typeof window.wp_has_consent || window.wp_has_consent('statistics');

	// The visitor allows statistics after the page loaded.
	document.addEventListener('wp_listen_for_consent_change', function (e) {
		if (e.detail && 'allow' === e.detail.statistics) {
			send();
		}
	});

	const start = () => {
		if (allowed()) {
			send();
		}
	};

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
