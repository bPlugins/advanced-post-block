import { __ } from '@wordpress/i18n';
import { TabPanel, PanelBody, Button } from '@wordpress/components';

import { Badge, BoxControl, ColorControl, HelpTooltip, Notice, Typography } from '../../../../../../bpl-tools/Components';
import SafeColorsControl from '../../SafeColorsControl';
import { SpaceControl } from '../../../../../../bpl-tools/Components/Deprecated';

import { normalHoverTabs } from '../../../../../../bpl-tools/utils/options';
import { defaultColors } from '../../../../utils/colors';

const MetaData = (props) => {
	const { attributes, setAttributes, updateObj } = props;
	const { isMeta, metaCategoryIn, metaTypo, metaTextColor, metaLinkColor, metaIconColor, metaMargin, meta = {} } = attributes;
	const { styles = {} } = meta || {};

	const { hoverColor = '', linkHoverColor = '', iconHoverColor = '', separatorColor = '' } = styles || {};

	if (!isMeta) return null;

	return <PanelBody className='bPlPanelBody' title={__('Meta Data', 'advanced-post-block')} initialOpen={false}>
		<Typography className='bPlMT15' value={metaTypo} onChange={val => setAttributes({ metaTypo: val })} defaults={{ fontSize: { desktop: 13, tablet: 13, mobile: 13 }, textTransform: 'uppercase' }} />

		<TabPanel className='bPlTabPanel small bPlMT10' activeClass='activeTab' tabs={normalHoverTabs}>{tab => <>
			{'normal' === tab.name && <>
				<ColorControl label={__('Text Color:', 'advanced-post-block')} value={metaTextColor} onChange={val => setAttributes({ metaTextColor: val })} fallback={defaultColors.text.meta} />

				<ColorControl label={__('Link Color:', 'advanced-post-block')} value={metaLinkColor} onChange={val => setAttributes({ metaLinkColor: val })} fallback={defaultColors.metaLink} />

				<ColorControl label={__('Icon Color:', 'advanced-post-block')} value={metaIconColor} onChange={val => setAttributes({ metaIconColor: val })} fallback={defaultColors.text.meta} />
			</>}

			{'hover' === tab.name && <>
				<ColorControl label={__('Text Hover Color:', 'advanced-post-block')} value={hoverColor} onChange={val => updateObj('meta', val, 'styles', 'hoverColor')} defaultColor='' />

				<ColorControl label={__('Link Hover Color:', 'advanced-post-block')} value={linkHoverColor} onChange={val => updateObj('meta', val, 'styles', 'linkHoverColor')} defaultColor='' />

				<ColorControl label={__('Icon Hover Color:', 'advanced-post-block')} value={iconHoverColor} onChange={val => updateObj('meta', val, 'styles', 'iconHoverColor')} defaultColor='' />

				<ColorControl label={<>{__('Separator Color:', 'advanced-post-block')} <Badge size='regular' label={__('NEW', 'advanced-post-block')} /></>} value={separatorColor} onChange={val => updateObj('meta', val, 'styles', 'separatorColor')} defaultColor='' />
			</>}
		</>}</TabPanel>

		<hr />
		<SpaceControl className='bPlMT20' label={<>{__('Margin:', 'advanced-post-block')} <HelpTooltip text={__('Space around the meta data elements.', 'advanced-post-block')} /></>} value={metaMargin} onChange={val => setAttributes({ metaMargin: val })} defaults={{ side: 4, bottom: '15px' }} />

		{['image', 'aboveContent'].includes(metaCategoryIn) && <>
			<hr />
			<CategoriesBadge {...props} />
		</>}

		<Notice status='premium' isIcon={true}>{__('Custom meta alignment is available in the Premium version.', 'advanced-post-block')}</Notice>
	</PanelBody>
}
export default MetaData;

const CategoriesBadge = ({ attributes, setAttributes, updateObj }) => {
	const { metaColorsOnImage, categoryOnImage = {} } = attributes;
	const { styles = {} } = categoryOnImage || {};

	const { padding = { top: '3px', right: '8px', bottom: '3px', left: '8px' }, radius = { top: '3px', right: '3px', bottom: '3px', left: '3px' }, margin = { top: '0px', right: '0px', bottom: '10px', left: '10px' }, typography = {} } = styles || {};
	// The empty {} default reaches the editor as [] (the block is registered in PHP); a change written into [] would be lost.
	const typoValue = Array.isArray(typography) ? {} : typography;
	const hasTypography = Object.keys(typography || {}).length > 0;

	return <PanelBody className='bPlPanelBody' title={__('Categories Badge', 'advanced-post-block')} initialOpen={false}>
		{/* No defaults: a reset clears the property, so it falls back to the Meta typography again. */}
		<Typography label={<>{__('Typography:', 'advanced-post-block')} <HelpTooltip text={__('Settings left empty use the Meta typography.', 'advanced-post-block')} /></>} value={typoValue} onChange={val => updateObj('categoryOnImage', val, 'styles', 'typography')} />

		{hasTypography && <Button className='bPlMT10' variant='secondary' size='small' onClick={() => updateObj('categoryOnImage', {}, 'styles', 'typography')}>{__('Use Meta Typography', 'advanced-post-block')}</Button>}

		<SafeColorsControl className='bPlMT20' label={__('Colors:', 'advanced-post-block')} value={metaColorsOnImage} onChange={val => setAttributes({ metaColorsOnImage: val })} fallbacks={defaultColors.metaOnImage} />

		<BoxControl className='bPlMT20' label={<>{__('Padding:', 'advanced-post-block')} <Badge size='regular' label={__('NEW', 'advanced-post-block')} /></>} values={padding} onChange={val => updateObj('categoryOnImage', val, 'styles', 'padding')} />

		<BoxControl className='bPlMT20' label={<>{__('Border Radius:', 'advanced-post-block')} <Badge size='regular' label={__('NEW', 'advanced-post-block')} /></>} values={radius} onChange={val => updateObj('categoryOnImage', val, 'styles', 'radius')} />

		<BoxControl className='bPlMT20' label={__('Margin', 'advanced-post-block')} values={margin} onChange={val => updateObj('categoryOnImage', val, 'styles', 'margin')} />
	</PanelBody>
}