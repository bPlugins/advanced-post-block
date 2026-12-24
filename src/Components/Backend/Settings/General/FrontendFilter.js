import { Fragment } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { PanelBody, SelectControl, TextControl, ToggleControl } from '@wordpress/components';

import { HelpTooltip, Notice } from '../../../../../../bpl-tools/Components';
import { updateData } from '../../../../../../bpl-tools/utils/functions';

import { fillFilter, supportsFilter, taxonomyFacetDefaults, filterTaxonomies } from '../../../../utils/filter';
import AsyncTokenField from './AsyncTokenField';

const FrontendFilter = ({ attributes, setAttributes }) => {
	const { layout, postType = 'post', frontendFilter } = attributes;

	const filter = fillFilter(frontendFilter);
	const { enabled, alignment, taxonomies, resultCount, reset, noResults } = filter;

	// Every write starts from the filled-in settings, so a block saved by an older version
	// never ends up with half an object.
	const update = (val, ...path) => setAttributes({ frontendFilter: updateData(filter, val, ...path) });

	// Categories and Tags, when the block's post type uses them.
	const postTaxonomies = useSelect(select => {
		const all = select('core').getTaxonomies({ per_page: -1 });

		return (all || []).filter(tax => filterTaxonomies.includes(tax.slug) && tax.types.includes(postType));
	}, [postType]);

	// Each taxonomy has its own filter, switched on and set up on its own. They show in the order they were added.
	const toggleFacet = (slug, isOn) => update(isOn ?
		[...taxonomies, { ...taxonomyFacetDefaults, taxonomy: slug }] :
		taxonomies.filter(facet => facet.taxonomy !== slug), 'taxonomies');

	const updateFacet = (index, values) => update(taxonomies.map((facet, i) => i === index ? { ...facet, ...values } : facet), 'taxonomies');

	if (!supportsFilter(layout)) {
		return <PanelBody className='bPlPanelBody' title={__('Frontend Filter', 'advanced-post-block')} initialOpen={false}>
			<Notice status='warning'>{__('The frontend filter is not available for the Ticker and News Ticker layouts.', 'advanced-post-block')}</Notice>
		</PanelBody>;
	}

	return <PanelBody className='bPlPanelBody' title={__('Frontend Filter', 'advanced-post-block')} initialOpen={false}>
		<ToggleControl
			label={<>{__('Enable Frontend Filter', 'advanced-post-block')} <HelpTooltip text={__('Let visitors narrow the posts without reloading the page.', 'advanced-post-block')} /></>}
			checked={enabled}
			onChange={val => update(val, 'enabled')}
		/>

		{enabled && <>
			<SelectControl className='bPlMT20' label={__('Alignment:', 'advanced-post-block')} labelPosition='left' value={alignment} onChange={val => update(val, 'alignment')} options={[
				{ label: __('Left', 'advanced-post-block'), value: 'left' },
				{ label: __('Center', 'advanced-post-block'), value: 'center' },
				{ label: __('Right', 'advanced-post-block'), value: 'right' }
			]} />

			{postTaxonomies.length ? postTaxonomies.map(tax => {
				const index = taxonomies.findIndex(facet => facet.taxonomy === tax.slug);
				const facet = taxonomies[index];

				// translators: %s: taxonomy name, such as Categories or Tags
				const toggleLabel = sprintf(__('Filter by %s', 'advanced-post-block'), tax.name);

				return <Fragment key={tax.slug}>
					<ToggleControl
						className='bPlMT20'
						label={toggleLabel}
						checked={Boolean(facet)}
						onChange={val => toggleFacet(tax.slug, val)}
					/>

					{facet && <>
						<TextControl className='bPlMT10' label={<>{__('Label:', 'advanced-post-block')} <HelpTooltip text={__('Shown before the choices. Leave empty to hide it.', 'advanced-post-block')} /></>} value={facet.label} onChange={val => updateFacet(index, { label: val })} />

						<TextControl className='bPlMT20' label={__('"All" Label:', 'advanced-post-block')} value={facet.allLabel} onChange={val => updateFacet(index, { allLabel: val })} />

						<ToggleControl className='bPlMT20' label={<>{__('Hide Empty Terms', 'advanced-post-block')} <HelpTooltip text={__('Leave out terms that have no posts in this block\'s query.', 'advanced-post-block')} /></>} checked={facet.hideEmpty} onChange={val => updateFacet(index, { hideEmpty: val })} />

						<AsyncTokenField
							label={<>{__('Only These Terms:', 'advanced-post-block')} <HelpTooltip text={__('Leave empty to offer every term.', 'advanced-post-block')} /></>}
							value={facet.terms || []}
							onChange={ids => updateFacet(index, { terms: ids })}
							apiPath={`/wp/v2/${tax.rest_base || tax.slug}`}
						/>
					</>}
				</Fragment>;
			}) : <Notice status='warning'>{__('The filter works with Categories or Tags, and the selected post type uses neither.', 'advanced-post-block')}</Notice>}

			<ToggleControl className='bPlMT20' label={__('Show Result Count', 'advanced-post-block')} checked={resultCount.enabled} onChange={val => update(val, 'resultCount', 'enabled')} />

			<ToggleControl className='bPlMT20' label={__('Show Clear Button', 'advanced-post-block')} checked={reset.enabled} onChange={val => update(val, 'reset', 'enabled')} />

			{reset.enabled && <TextControl className='bPlMT10' label={__('Clear Button Label:', 'advanced-post-block')} value={reset.label} onChange={val => update(val, 'reset', 'label')} />}

			<TextControl className='bPlMT20' label={__('No Results Text:', 'advanced-post-block')} value={noResults.text} onChange={val => update(val, 'noResults', 'text')} />
		</>}

		<Notice status='premium' isIcon={true}>{__('More filters on any taxonomy, dropdown, checkbox and searchable dropdown styles, multiple choices, post counts, sidebar positions, an Apply button, search, sort, author and month filters, active filter chips, and shareable filter URLs are available in the Premium version.', 'advanced-post-block')}</Notice>
	</PanelBody>;
};
export default FrontendFilter;
