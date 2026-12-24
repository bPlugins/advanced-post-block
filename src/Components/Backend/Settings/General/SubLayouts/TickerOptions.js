import { __ } from '@wordpress/i18n';
import { PanelBody, RangeControl, SelectControl, ToggleControl } from '@wordpress/components';

import { Badge, BtnGroup, HelpTooltip, Notice } from '../../../../../../../bpl-tools/Components';

import { freeTicker } from '../../../../../utils/configs';
import { tickerDirections, tickerSpeeds } from '../../../../../utils/options';

const TickerOptions = ({ attributes, setAttributes }) => {
	// The values the ticker runs with, so a Premium value saved on the block shows its free fallback.
	const { direction, speed, visible, mousePause } = freeTicker(attributes);

	return <PanelBody className='bPlPanelBody apbTickerOptions' title={<>
		{__('Ticker Options', 'advanced-post-block')}
		<Badge size='regular' label={__('NEW', 'advanced-post-block')} />
	</>} initialOpen={false}>
		<BtnGroup label={<>{__('Direction:', 'advanced-post-block')} <HelpTooltip text={__('Choose the direction for the ticker animation.', 'advanced-post-block')} /></>} value={direction} onChange={val => setAttributes({ tickerDirection: val })} options={tickerDirections} />

		<SelectControl className='bPlMT20' label={__('Speed:', 'advanced-post-block')} labelPosition='left' value={speed} onChange={val => setAttributes({ tickerSpeed: val })} options={tickerSpeeds} />

		<RangeControl className='bPlMT20' label={__('Posts Visible:', 'advanced-post-block')} value={visible} onChange={val => setAttributes({ tickerVisible: val })} min={1} max={12} step={1} beforeIcon='visibility' />

		<ToggleControl className='bPlMT20' label={__('Pause on Hover', 'advanced-post-block')} checked={mousePause} onChange={val => setAttributes({ tickerIsMousePause: val })} />

		<Notice status='premium' isIcon={true}>{__('Exact speed in milliseconds, the interval between moves, and a fixed height are available in the Premium version.', 'advanced-post-block')}</Notice>
	</PanelBody>
}
export default TickerOptions;
