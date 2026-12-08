import { useState, useEffect } from 'react';
import { __ } from '@wordpress/i18n';

import useWPAjax from '../../../../bpl-tools/hooks/useWPAjax';

/**
 * "Count post views" card on the Settings page. Off on new sites; a site whose posts already had view
 * counts keeps it on after updating. While it is off, the tracker script isn't loaded and nothing is
 * counted, and existing counts stay.
 */
const ViewCounterSetting = ({ viewCounter = false, viewCounterNonce }) => {
	const [enabled, setEnabled] = useState(!!viewCounter);
	const [notice, setNotice] = useState('');

	const { data, saveData, isLoading, error } = useWPAjax('apbSaveViewCounter', { nonce: viewCounterNonce }, false);

	useEffect(() => {
		if (data) {
			setEnabled(!!data.enabled);
			setNotice(data.message || '');
		}
	}, [data]);

	useEffect(() => {
		if (error) setNotice(__('Failed to save setting.', 'advanced-post-block'));
	}, [error]);

	const toggle = () => {
		if (isLoading) return;
		setNotice('');
		saveData({ enabled: String(!enabled) });
	};

	return <section className='settingsCard'>
		<header className='settingsCardHead'>
			<div>
				<h2>{__('Count post views', 'advanced-post-block')}</h2>
				<p>{__('When this is on, a view is added to a post each time a visitor opens it, once per visitor per day. Blocks can show the count in their meta row. The plugin sets no cookie: a returning visitor is recognised by a one-way hash of their IP address, kept on your server for one day. With a consent tool that supports the WP Consent API, only visitors who allow statistics are counted. When it is off, nothing is counted and existing counts are kept.', 'advanced-post-block')}</p>
			</div>
		</header>

		<footer className='settingsCardFoot'>
			<div className='toggleRow'>
				<label className='settingsToggle'>
					<input
						type='checkbox'
						checked={enabled}
						onChange={toggle}
						disabled={isLoading}
						aria-label={__('Count post views', 'advanced-post-block')}
					/>
					<span className='toggleSlider' />
				</label>

				<div className='toggleLabel'>
					<strong>{enabled ? __('View counting is ON', 'advanced-post-block') : __('View counting is OFF', 'advanced-post-block')}</strong>
					<span>{notice || (enabled ? __('Views of single posts are counted', 'advanced-post-block') : __('Nothing is counted', 'advanced-post-block'))}</span>
				</div>
			</div>

			{isLoading && <span className='settingsSaving'>{__('Saving…', 'advanced-post-block')}</span>}
		</footer>
	</section>;
};
export default ViewCounterSetting;
