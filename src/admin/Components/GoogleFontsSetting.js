import { useState, useEffect } from 'react';
import { __ } from '@wordpress/i18n';

import useWPAjax from '../../../../bpl-tools/hooks/useWPAjax';

/**
 * "Load Google Fonts" card on the Settings page. Off by default: until an administrator turns it on,
 * a font chosen in the block's Typography settings is never requested from Google (readme: External services).
 */
const GoogleFontsSetting = ({ googleFonts = false, googleFontsNonce }) => {
	const [enabled, setEnabled] = useState(!!googleFonts);
	const [notice, setNotice] = useState('');

	const { data, saveData, isLoading, error } = useWPAjax('apbSaveGoogleFonts', { nonce: googleFontsNonce }, false);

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
				<h2>{__('Load Google Fonts', 'advanced-post-block')}</h2>
				<p>{__('When this is on, a font chosen in the Typography settings of an Advanced Post Block loads from Google Fonts, in the editor and on your site. The browser of each visitor then requests the font from Google, which receives their IP address. When it is off, nothing is requested from Google and the chosen font shows only if your theme or the visitor\'s device has it.', 'advanced-post-block')}</p>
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
						aria-label={__('Load Google Fonts', 'advanced-post-block')}
					/>
					<span className='toggleSlider' />
				</label>

				<div className='toggleLabel'>
					<strong>{enabled ? __('Google Fonts are ON', 'advanced-post-block') : __('Google Fonts are OFF', 'advanced-post-block')}</strong>
					<span>{notice || (enabled ? __('Chosen fonts load from Google', 'advanced-post-block') : __('Nothing is loaded from Google', 'advanced-post-block'))}</span>
				</div>
			</div>

			{isLoading && <span className='settingsSaving'>{__('Saving…', 'advanced-post-block')}</span>}
		</footer>
	</section>;
};
export default GoogleFontsSetting;
