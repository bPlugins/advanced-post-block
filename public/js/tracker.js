/**
 * APB Post View Tracker
 * Tracks post views via AJAX. Sets no cookie.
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

	const { ajaxUrl, nonce, postId } = apbPostViewTracker;

	let sent = false;
	const send = () => {
		if (sent) {
			return;
		}
		sent = true;

		fetch(ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: `action=apb_post_view&post_id=${postId}&nonce=${nonce}`
		});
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
