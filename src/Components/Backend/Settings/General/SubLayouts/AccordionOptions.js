import { __ } from '@wordpress/i18n';
import { renderToString } from '@wordpress/element';
import { PanelBody, ToggleControl, SelectControl, __experimentalToggleGroupControl as ToggleGroupControl, __experimentalToggleGroupControlOptionIcon as ToggleGroupControlOptionIcon, __experimentalUnitControl as UnitControl } from '@wordpress/components';

import { Label, HelpTooltip, Notice } from '../../../../../../../bpl-tools/Components';
import { pxUnit, emUnit, remUnit } from '../../../../../../../bpl-tools/utils/options';

import { accordionThemes, accordionIconPositions, accordionIndicatorIcons } from '../../../../../utils/options';
import { accordionThemeSwitch } from '../../../../../utils/switcher';

const AccordionOptions = ({ attributes, setAttributes }) => {
	const { accordion = {} } = attributes;
	const { theme = 'classic', firstOpen = true, showIcon = true, iconPosition = 'right', indicatorIconUp = '', indicatorIconDown = '', maxWidth = {} } = accordion || {};

	const setAccordion = obj => setAttributes({ accordion: { ...accordion, ...obj } });

	// Each option stores a pair of SVG strings; the toggle group works with the option's index.
	const indicatorOptions = accordionIndicatorIcons.map(option => ({ label: option.label, icons: option.value, up: renderToString(option.value[0]), down: renderToString(option.value[1]) }));
	const activeIndex = indicatorOptions.findIndex(option => indicatorIconUp === option.up && indicatorIconDown === option.down);
	const activeIndicator = -1 === activeIndex ? undefined : String(activeIndex);

	return <PanelBody className='bPlPanelBody apbAccordionOptions' title={__('Accordion Options', 'advanced-post-block')} initialOpen={false}>
		<UnitControl className='bPlMB20' label={<>
			{__('Max Width:', 'advanced-post-block')}
			<HelpTooltip text={__('Cap the accordion width and center it. Leave empty for full width.', 'advanced-post-block')} />
		</>} labelPosition='left' value={maxWidth?.desktop} onChange={val => setAccordion({ maxWidth: { ...maxWidth, desktop: val } })} units={[pxUnit(), emUnit(), remUnit()]} />

		<SelectControl className='bPlMT20' label={<>
			{__('Theme:', 'advanced-post-block')}
			<HelpTooltip text={__('Pick a preset accordion style. Colors, border, background, shadow and typography stay driven by the standard controls.', 'advanced-post-block')} />
		</>} labelPosition='left' value={theme} onChange={val => setAttributes({ accordion: { ...accordion, theme: val }, ...accordionThemeSwitch(val, attributes) })} options={accordionThemes} />

		<ToggleControl className='bPlMT15' label={__('Open First Item By Default', 'advanced-post-block')} checked={firstOpen} onChange={val => setAccordion({ firstOpen: val })} />

		<ToggleControl className='bPlMT10' label={__('Show Expand Icon', 'advanced-post-block')} checked={showIcon} onChange={val => setAccordion({ showIcon: val })} />

		{showIcon && <>
			<SelectControl className='bPlMT20' label={__('Icon Position:', 'advanced-post-block')} labelPosition='left' value={iconPosition} onChange={val => setAccordion({ iconPosition: val })} options={accordionIconPositions} />

			<Label className='bPlMT20'>{__('Indicator Icon:', 'advanced-post-block')} <HelpTooltip text={__('First icon shows when open, second when closed.', 'advanced-post-block')} /></Label>
			<ToggleGroupControl className='bPlBtnGroup' label={__('Indicator Icon', 'advanced-post-block')} hideLabelFromVision value={activeIndicator} onChange={val => {
				const option = indicatorOptions[Number(val)];
				if (option) setAccordion({ indicatorIconUp: option.up, indicatorIconDown: option.down });
			}} __next40pxDefaultSize __nextHasNoMarginBottom>
				{indicatorOptions.map((option, i) => <ToggleGroupControlOptionIcon key={i} value={String(i)} label={option.label} icon={<span className='apbAccIndicatorPreview'>{option.icons[0]}{option.icons[1]}</span>} />)}
			</ToggleGroupControl>
		</>}

		<Notice className='bPlMT20' status='premium' isIcon={true}>{__('More themes (Thumbnail, Numbered FAQ, Split Panel, Minimal Lines), multiple open panels, animation speed, more indicator icons, and hover animations are available in the Premium version.', 'advanced-post-block')}</Notice>
	</PanelBody>
}
export default AccordionOptions;
