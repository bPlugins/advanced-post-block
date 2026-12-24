import { __ } from '@wordpress/i18n';
import { createInterpolateElement } from '@wordpress/element';
import { PanelBody, SelectControl, RangeControl, ToggleControl, PanelRow, __experimentalUnitControl as UnitControl } from '@wordpress/components';
import { Label, Device, HelpTooltip, Notice, BtnGroup, Badge } from '../../../../../../bpl-tools/Components';

import { pxUnit, emUnit, vhUnit } from '../../../../../../bpl-tools/utils/options';
import { layouts, subLayouts, contentHeights } from '../../../../utils/options';
import { subLayoutSwitch, accordionThemeSwitch } from '../../../../utils/switcher';
import scrollTo from '../../../../utils/scrollTo';

const Layout = ({ attributes, setAttributes, device }) => {
	const { layout, subLayout, columns, columnGap, rowGap, isContentEqualHight, accordion = {}, sliderHeight, content } = attributes;
	const { theme = 'classic' } = accordion || {};

	const isGrid = 'grid' === layout;
	const isSlider = 'slider' === layout;
	const isTicker = 'ticker' === layout;
	const isNewsTicker = 'newsTicker' === layout;
	const isMagazine1 = 'magazine1' === layout;
	const isMagazine2 = 'magazine2' === layout;
	const isAccordion = 'accordion' === layout;

	return <PanelBody className='bPlPanelBody' title={__('Layout', 'advanced-post-block')} initialOpen={true}>
		<Label className='bPlMB5'>
			{__('Layout:', 'advanced-post-block')}
			<HelpTooltip text={__('Choose your preferred post layout. Magazine 1 and Magazine 2 are available in the free version.', 'advanced-post-block')} />
		</Label>

		<BtnGroup
			value={layout}
			onChange={val => {
				const isSliderOrTicker = ['slider', 'ticker'].includes(val);
				const needsLeftImage =
					(isSliderOrTicker && ['default', 'title-meta'].includes(subLayout)) ||
					('ticker' === val && 'overlay-half-content' === subLayout);
				const needsDefault =
					'magazine1' === val && ['left-image', 'right-image'].includes(subLayout);

				// Preset the border sides for the accordion theme; reset to all
				// sides when leaving the accordion so other layouts aren't affected.
				const borderAttrs = 'accordion' === val
					? accordionThemeSwitch(theme, attributes)
					: isAccordion
						? { border: { ...attributes.border, side: 'all' }, hoverBorder: { ...attributes.hoverBorder, side: 'all' } }
						: {};

				setAttributes({
					layout: val,
					subLayout: needsLeftImage ? 'left-image' : needsDefault ? 'default' : subLayout,
					columns: isSliderOrTicker ? { ...columns, desktop: 2 } : columns,
					...borderAttrs
				});
			}}
			options={layouts}
			isTextIcon={true}
		/>

		{isSlider && <div className='bPlMT10 bPlMB5'>{createInterpolateElement(__('Configure the <span>Slider Options</span>.', 'advanced-post-block'), { span: <span className='apbLink' onClick={() => scrollTo(document.querySelector('.bPlPanelBody.apbSliderOptions'))} /> })}</div>}
		{isTicker && <div className='bPlMT10 bPlMB5'>{createInterpolateElement(__('Configure the <span>Ticker Options</span>.', 'advanced-post-block'), { span: <span className='apbLink' onClick={() => scrollTo(document.querySelector('.bPlPanelBody.apbTickerOptions'))} /> })}</div>}
		{isNewsTicker && <div className='bPlMT10 bPlMB5'>{createInterpolateElement(__('Configure the <span>News Ticker Options</span>.', 'advanced-post-block'), { span: <span className='apbLink' onClick={() => scrollTo(document.querySelector('.bPlPanelBody.apbNewsTickerOptions'))} /> })}</div>}

		{!isNewsTicker && !isAccordion && <>
			<SelectControl
				className='bPlMT20'
				label={<>
					{__('Sub Layout:', 'advanced-post-block')}
					<HelpTooltip text={__('Select a sub-layout for your post grid. Some settings may change based on this selection.', 'advanced-post-block')} />
				</>}
				value={subLayout}
				onChange={val => {
					setAttributes({
						subLayout: val,
						...(!isMagazine1 && !isMagazine2 ? subLayoutSwitch(val, attributes) : {})
					});
				}}
				options={
					isMagazine1 || isMagazine2
						? subLayouts.filter(l => !['left-image', 'right-image'].includes(l.value))
						: isTicker
							? subLayouts.filter(l => l.value !== 'overlay-half-content')
							: subLayouts
				}
			/>

			<Notice status='warning'>{__('Some settings may change when sub layout will be changed.', 'advanced-post-block')}</Notice>
		</>}

		{(isMagazine1 || isMagazine2) && <>
			<Label className='bPlMT20'>
				{isMagazine1
					? __('Sidebar List Layout:', 'advanced-post-block')
					: <>{__('Magazine Grid Layout:', 'advanced-post-block')} <Badge size='regular' label={__('NEW', 'advanced-post-block')} /></>
				}
				<HelpTooltip text={__('Select a sub-layout for the secondary items.', 'advanced-post-block')} />
			</Label>

			<SelectControl
				value={attributes.magazine?.subLayout || (isMagazine1 ? 'left-image' : 'default')}
				onChange={val => setAttributes({
					magazine: { ...attributes.magazine, subLayout: val },
					...(isMagazine2 ? subLayoutSwitch(val, attributes) : {})
				})}
				options={isMagazine1 ? [
					{ label: __('List - Left Image', 'advanced-post-block'), value: 'left-image' },
					{ label: __('List - Right Image', 'advanced-post-block'), value: 'right-image' }
				] : subLayouts}
			/>

			<PanelRow className='bPlGap5 bPlMT20'>
				<Label>
					{__('First Post Min Height:', 'advanced-post-block')}
					<HelpTooltip text={__('Set the minimum height for the first (hero) post in the magazine layout.', 'advanced-post-block')} />
				</Label>
				<Device />
			</PanelRow>

			<UnitControl
				value={attributes.magazine?.minHeight?.[device]}
				onChange={val => setAttributes({
					magazine: {
						...attributes.magazine,
						minHeight: { ...attributes.magazine?.minHeight, [device]: val }
					}
				})}
				units={[pxUnit(), emUnit(), vhUnit()]}
			/>
		</>}

		{!isTicker && !isNewsTicker && !isMagazine1 && !isAccordion && <>
			<PanelRow className='bPlGap5 bPlMT20'>
				<Label className='bPlMB5'>
					{__('Columns:', 'advanced-post-block')}
					<HelpTooltip text={__('Number of columns to display on different devices.', 'advanced-post-block')} />
				</Label>
				<Device />
			</PanelRow>

			<RangeControl
				value={columns[device]}
				onChange={val => setAttributes({ columns: { ...columns, [device]: val } })}
				min={1} max={6} step={1}
				beforeIcon='grid-view'
			/>
		</>}

		{!isTicker && !isNewsTicker && !isAccordion && <>
			<Label>
				{__('Column Gap:', 'advanced-post-block')}
				<HelpTooltip text={__('Horizontal space between post items.', 'advanced-post-block')} />
			</Label>

			<RangeControl
				value={columnGap}
				onChange={val => setAttributes({ columnGap: val })}
				min={0} max={100} step={1}
				beforeIcon='arrow-right-alt'
			/>
		</>}

		{!isSlider && !isNewsTicker && <>
			<Label>
				{isAccordion ? __('Gap:', 'advanced-post-block') : __('Row Gap:', 'advanced-post-block')}
				<HelpTooltip text={__('Vertical space between post items.', 'advanced-post-block')} />
			</Label>

			<RangeControl
				value={rowGap}
				onChange={val => setAttributes({ rowGap: val })}
				min={0} max={150} step={1}
				beforeIcon='arrow-down-alt'
			/>
		</>}

		{isGrid && <ToggleControl
			className='bPlMT20'
			label={<>
				{__('Post Equal Height', 'advanced-post-block')}
				<HelpTooltip text={__('Ensures all items in the same row have matching heights.', 'advanced-post-block')} />
			</>}
			checked={isContentEqualHight}
			onChange={val => setAttributes({ isContentEqualHight: val })}
		/>}

		{isSlider && <UnitControl
			className='bPlMT20'
			label={__('Slider Min Height:', 'advanced-post-block')}
			labelPosition='left'
			value={sliderHeight}
			onChange={val => setAttributes({ sliderHeight: val })}
			units={[pxUnit(), emUnit(), vhUnit()]}
		/>}

		{!isTicker && !isNewsTicker && !isMagazine1 && !isMagazine2 && !isAccordion && <SelectControl
			className='bPlMT20'
			label={__('Content Height:', 'advanced-post-block')}
			labelPosition='left'
			value={content?.height}
			onChange={val => setAttributes({ content: { ...content, height: val } })}
			options={contentHeights}
		/>}

		<Notice status='premium' isIcon={true}>
			{__('Grid 1 and Timeline layouts, plus the even/odd list and overlay content box sub layouts, are available in the Premium version.', 'advanced-post-block')}
		</Notice>
	</PanelBody>
};
export default Layout;
