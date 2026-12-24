import { __ } from '@wordpress/i18n';
import { PanelBody, TextControl, ToggleControl, __experimentalNumberControl as NumberControl } from '@wordpress/components';

import { Badge, BtnGroup, Notice } from '../../../../../../../bpl-tools/Components';

import { freeNewsTicker } from '../../../../../utils/configs';
import { tickerDirections } from '../../../../../utils/options';

const NewsTickerOptions = ({ attributes, setAttributes }) => {
	const { newsTicker } = attributes;
	// The values the news ticker runs with, so a Premium value saved on the block shows its free fallback.
	// The speed field shows what was typed; the ticker keeps it between 500 and 20000 ms.
	const { direction, speed, pauseOnHover } = freeNewsTicker(newsTicker);

	const update = (key, val) => setAttributes({ newsTicker: { ...newsTicker, [key]: val } });

	return <PanelBody className='bPlPanelBody apbNewsTickerOptions' title={<>
		{__('News Ticker Options', 'advanced-post-block')}
		<Badge size='regular' label={__('NEW', 'advanced-post-block')} />
	</>} initialOpen={false}>
		<TextControl label={__('Label:', 'advanced-post-block')} value={newsTicker?.label ?? ''} onChange={val => update('label', val)} placeholder={__('Trending Now', 'advanced-post-block')} />

		<BtnGroup className='bPlMT20' label={__('Direction:', 'advanced-post-block')} value={direction} onChange={val => update('direction', val)} options={tickerDirections} />

		<NumberControl className='bPlMT20' label={__('Speed (ms):', 'advanced-post-block')} labelPosition='side' value={newsTicker?.speed ?? speed} min={500} max={20000} step={100} onChange={val => update('speed', parseInt(val, 10) || 3000)} />
		<Notice>{__('How long each post stays before the next one comes in.', 'advanced-post-block')}</Notice>

		<ToggleControl className='bPlMT20' label={__('Pause on Hover', 'advanced-post-block')} checked={pauseOnHover} onChange={val => update('pauseOnHover', val)} />

		<Notice status='premium' isIcon={true}>{__('Theme 2, Horizontal, Marquee and Typewriter types, and fade animations are available in the Premium version.', 'advanced-post-block')}</Notice>
	</PanelBody>
}
export default NewsTickerOptions;
