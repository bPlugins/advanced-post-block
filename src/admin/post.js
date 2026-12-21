import { __ } from '@wordpress/i18n';

import './post.scss';

// The older copy command, for pages without the Clipboard API (http). It works on the selection.
const copyBySelection = () => {
	try {
		return document.execCommand('copy');
	} catch (e) {
		return false;
	}
};

const copyText = text => window.isSecureContext && navigator.clipboard?.writeText ?
	navigator.clipboard.writeText(text).then(() => true, copyBySelection) :
	Promise.resolve(copyBySelection());

// The shortcode column of the list table: a click on the field copies the shortcode
document.addEventListener('click', e => {
	const input = e.target.closest ? e.target.closest('.apbAdminShortcode input') : null;
	if (!input) return;

	const tooltip = input.parentElement.querySelector('.apbShortcodeTooltip');

	// Selected either way, so it can be copied by hand if copying fails.
	input.select();
	input.setSelectionRange(0, input.value.length);

	copyText(input.value).then(copied => {
		if (!tooltip) return;

		tooltip.textContent = copied ?
			__('Copied Successfully!', 'advanced-post-block') :
			__('Copy failed. Press Ctrl+C (Cmd+C on a Mac) to copy.', 'advanced-post-block');

		clearTimeout(input.apbTooltipTimer);
		input.apbTooltipTimer = setTimeout(() => {
			tooltip.textContent = __('Copy To Clipboard', 'advanced-post-block');
		}, copied ? 1500 : 4000);
	});
});
