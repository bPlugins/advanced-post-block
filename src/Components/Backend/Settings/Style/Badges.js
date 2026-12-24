import { __ } from '@wordpress/i18n';
import { PanelBody, __experimentalUnitControl as UnitControl } from '@wordpress/components';

import { BoxControl, HelpTooltip, Notice, Typography } from '../../../../../../bpl-tools/Components';
import SafeColorsControl from '../../SafeColorsControl';
import { pxUnit, perUnit, emUnit, remUnit } from '../../../../../../bpl-tools/utils/options';

import { defaultColors } from '../../../../utils/colors';

const Badges = ({ attributes, updateObj }) => {
	const { layout } = attributes;
	const { enabled = false, styles = {} } = attributes.badges || {};

	if (!enabled) return null;

	const { colors, typography = {}, padding = { top: '4px', right: '10px', bottom: '4px', left: '10px' }, radius = '50px', offset = {} } = styles || {};
	// The empty {} default reaches the editor as [] (the block is registered in PHP); a change written into [] would be lost.
	const typoValue = Array.isArray(typography) ? {} : typography;
	const isAccordion = 'accordion' === layout;

	return <PanelBody className='bPlPanelBody' title={__('Badges', 'advanced-post-block')} initialOpen={false}>
		<Typography value={typoValue} onChange={val => updateObj('badges', val, 'styles', 'typography')} defaults={{ fontSize: { desktop: 12, tablet: 12, mobile: 12 }, fontWeight: 600 }} />

		<SafeColorsControl className='bPlMT20' label={__('Colors:', 'advanced-post-block')} value={colors} onChange={val => updateObj('badges', val, 'styles', 'colors')} fallbacks={defaultColors.badge} />

		<BoxControl className='bPlMT20' label={__('Padding:', 'advanced-post-block')} values={padding} onChange={val => updateObj('badges', val, 'styles', 'padding')} />

		<UnitControl className='bPlMT20' label={__('Border Radius:', 'advanced-post-block')} labelPosition='left' value={radius} onChange={val => updateObj('badges', val, 'styles', 'radius')} units={[pxUnit(), perUnit(), emUnit()]} />

		{!isAccordion && <>
			<UnitControl className='bPlMT20' label={<>{__('Side Offset:', 'advanced-post-block')} <HelpTooltip text={__('Space between the badges and the side of the image.', 'advanced-post-block')} /></>} labelPosition='left' value={offset?.x ?? '10px'} onChange={val => updateObj('badges', val, 'styles', 'offset', 'x')} units={[pxUnit(), emUnit(), remUnit()]} />

			<UnitControl className='bPlMT10' label={<>{__('Top/Bottom Offset:', 'advanced-post-block')} <HelpTooltip text={__('Space between the badges and the top or bottom of the image.', 'advanced-post-block')} /></>} labelPosition='left' value={offset?.y ?? '10px'} onChange={val => updateObj('badges', val, 'styles', 'offset', 'y')} units={[pxUnit(), emUnit(), remUnit()]} />
		</>}

		<Notice status='premium' isIcon={true}>{__('Ribbon and sticker shapes and a color pair for each badge are available in the Premium version.', 'advanced-post-block')}</Notice>
	</PanelBody>;
};
export default Badges;
