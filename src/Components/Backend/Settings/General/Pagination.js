import { __ } from '@wordpress/i18n';
import { PanelBody, SelectControl, TextControl, ToggleControl, RangeControl, __experimentalUnitControl as UnitControl, __experimentalNumberControl as NumberControl } from '@wordpress/components';

import { Badge, BtnGroup, HelpTooltip, Notice } from '../../../../../../bpl-tools/Components';
import SafeColorsControl from '../../SafeColorsControl';
import { SpaceControl } from '../../../../../../bpl-tools/Components/Deprecated';
import { pxUnit, emUnit } from '../../../../../../bpl-tools/utils/options';

import { loadMoreTypes, flexAligns } from '../../../../utils/options';
import { defaultColors } from '../../../../utils/colors';
import { isAllPosts } from '../../../../utils/perPage';

const Pagination = ({ attributes, setAttributes, updateObj }) => {
	const { isPagination, paginationPrevLabel, paginationNextLabel, paginationColors, paginationHovColors, paginationPadding, paginationSpacing, loadMore = {} } = attributes;
	const { type = '', alignment = 'center', maxPages = 0, scrollTop = {}, button = {} } = loadMore || {};
	const { enabled = false, offset: scrollTopOffset = 50 } = scrollTop || {};
	const { label: btnLabel = 'Load More' } = button || {};

	const loadMoreType = isPagination ? 'pagination' : type;

	if (isAllPosts(attributes)) return null;

	return <PanelBody className='bPlPanelBody' title={__('Load More / Pagination', 'advanced-post-block')} initialOpen={false}>
		<SelectControl
			label={<>
				{__('Type', 'advanced-post-block')}
				<HelpTooltip text={__('Choose how to load more posts. Note: Posts Per Page must not be -1.', 'advanced-post-block')} />
			</>}
			labelPosition='left'
			value={loadMoreType}
			onChange={val => setAttributes({ isPagination: false, loadMore: { ...loadMore, type: val } })}
			options={loadMoreTypes}
		/>
		<Notice status='warning'>{__('Load More / Pagination will not work if \'Post Per Page\' is -1', 'advanced-post-block')}</Notice>


		<BtnGroup className='bPlMT20' label={__('Alignment', 'advanced-post-block')} value={alignment} onChange={val => updateObj('loadMore', val, 'alignment')} options={flexAligns} isIcon={true} />

		<NumberControl
			className='bPlMT20'
			label={<>{__('Limit Number of Pages:', 'advanced-post-block')} <HelpTooltip text={__('The most pages visitors can go through, for example 5 stops at page 5 even when there are more posts. 0 shows every page.', 'advanced-post-block')} /></>}
			labelPosition='side'
			value={maxPages}
			onChange={val => updateObj('loadMore', Math.max(0, parseInt(val, 10) || 0), 'maxPages')}
			min={0}
			step={1}
		/>


		{['pagination', 'navigation'].includes(loadMoreType) && <>
			<ToggleControl className='bPlMT20' label={__('Back to Top on Change', 'advanced-post-block')} checked={enabled} onChange={val => updateObj('loadMore', val, 'scrollTop', 'enabled')} />

			{enabled && <RangeControl className='bPlMT20' label={__('Top Offset (px)', 'advanced-post-block')} value={scrollTopOffset} onChange={val => updateObj('loadMore', val, 'scrollTop', 'offset')} min={0} max={500} step={1} />}

			<TextControl className='bPlMT20' label={__('Previous Label:', 'advanced-post-block')} value={paginationPrevLabel} onChange={val => setAttributes({ paginationPrevLabel: val })} />

			<TextControl className='bPlMT20' label={__('Next Label:', 'advanced-post-block')} value={paginationNextLabel} onChange={val => setAttributes({ paginationNextLabel: val })} />
		</>}


		{'button' === loadMoreType && <TextControl className='bPlMT20' label={<>{__('Button Label', 'advanced-post-block')} <Badge size='regular' label={__('NEW', 'advanced-post-block')} /></>} value={btnLabel} onChange={val => updateObj('loadMore', val, 'button', 'label')} />}


		<SafeColorsControl label={__('Colors', 'advanced-post-block')} value={paginationColors} onChange={val => setAttributes({ paginationColors: val })} fallbacks={defaultColors.pagination} />

		<SafeColorsControl label={__('Active/Hover Colors', 'advanced-post-block')} value={paginationHovColors} onChange={val => setAttributes({ paginationHovColors: val })} fallbacks={defaultColors.paginationHover} />

		<SpaceControl className='bPlMT20' label={__('Padding:', 'advanced-post-block')} value={paginationPadding} onChange={val => setAttributes({ paginationPadding: val })} defaults={{ vertical: '8px', horizontal: '15px' }} />

		{'button' !== loadMoreType && <UnitControl className='bPlMT20' label={__('Space Between:', 'advanced-post-block')} labelPosition='left' value={paginationSpacing} onChange={val => setAttributes({ paginationSpacing: val })} units={[pxUnit(), emUnit()]} />}

		<Notice status='premium' isIcon={true}>{__('Infinity Scroll is available in the Pro version.', 'advanced-post-block')}</Notice>
	</PanelBody>
}
export default Pagination;
