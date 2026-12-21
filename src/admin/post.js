import './post.scss';

// The shortcode column of the list table: a click on the field copies the shortcode
document.addEventListener('click', e => {
	const input = e.target.closest ? e.target.closest('.apbAdminShortcode input') : null;
	if (!input) return;

	const tooltip = input.parentElement.querySelector('.apbShortcodeTooltip');

	input.select();
	input.setSelectionRange(0, 30);
	document.execCommand('copy');

	if (tooltip) {
		tooltip.textContent = wp.i18n.__('Copied Successfully!', 'advanced-post-block');
		setTimeout(() => {
			tooltip.textContent = wp.i18n.__('Copy To Clipboard', 'advanced-post-block');
		}, 1500);
	}
});
