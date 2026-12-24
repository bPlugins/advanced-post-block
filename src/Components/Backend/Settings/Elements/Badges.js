import { __ } from '@wordpress/i18n';
import { useInstanceId } from '@wordpress/compose';
import { PanelBody, PanelRow, SelectControl, ToggleControl, RangeControl, TextControl, __experimentalNumberControl as NumberControl } from '@wordpress/components';

import { HelpTooltip, Label, Notice } from '../../../../../../bpl-tools/Components';

import { badgePositions } from '../../../../utils/options';
import { getBadgeSettings, badgeLabel, MAX_BADGES } from '../../../../utils/badges';

// One badge: its switch and, while it is on, its label, its number of days and a note.
const BadgeOption = ({ type, title, help, note, numberLabel, numberKey, max, badges, updateObj }) => {
	const settings = getBadgeSettings(badges, type);
	const labelId = useInstanceId(BadgeOption, 'apbBadgeLabel');

	return <>
		<hr />

		<ToggleControl className='bPlMT20' label={<>{title} {help && <HelpTooltip text={help} />}</>} checked={settings.enabled} onChange={val => updateObj('badges', val, type, 'enabled')} />

		{settings.enabled && <>
			<PanelRow className='bPlGap5 bPlMT10'>
				<Label className='' htmlFor={labelId}>{__('Label:', 'advanced-post-block')}</Label>
				<TextControl __nextHasNoMarginBottom id={labelId} value={settings.label} onChange={val => updateObj('badges', val, type, 'label')} placeholder={badgeLabel(type)} />
			</PanelRow>

			{numberKey && <NumberControl className='bPlMT10' label={numberLabel} labelPosition='left' value={settings[numberKey]} onChange={val => updateObj('badges', Math.max(1, parseInt(val) || 1), type, numberKey)} min={1} max={max} step={1} />}

			{note && <Notice>{note}</Notice>}
		</>}
	</>;
};

const Badges = ({ attributes, updateObj }) => {
	const { layout, subLayout, postType } = attributes;

	const badges = attributes.badges || {};
	const { enabled = false, position = 'topLeft', max = 2 } = badges;

	const optionProps = { badges, updateObj };

	// Only the Post type has a sticky option in WordPress.
	const stickyNote = 'post' === postType ?
		__('Shows on sticky posts only.', 'advanced-post-block') :
		__('Shows on sticky posts only, and only Posts can be sticky.', 'advanced-post-block');

	// Where the cards put the badges when it is not a corner (Single/Badges.js, SubLayout/Overlay.js).
	const isBesideTitle = 'accordion' === layout;
	const isAboveTitle = !isBesideTitle && 'overlay-content' === subLayout;

	return <PanelBody className='bPlPanelBody' title={__('Badges', 'advanced-post-block')} initialOpen={false}>
		<ToggleControl label={<>{__('Show Badges', 'advanced-post-block')} <HelpTooltip text={__('Small labels such as "Featured" or "New" on the posts that earn them.', 'advanced-post-block')} /></>} checked={enabled} onChange={val => updateObj('badges', val, 'enabled')} />

		{enabled && <>
			{isBesideTitle && <Notice>{__('In the accordion the badges sit beside the title.', 'advanced-post-block')}</Notice>}

			{isAboveTitle && <Notice>{__('In this sub-layout the text fills the card, so the badges sit above the title.', 'advanced-post-block')}</Notice>}

			{!isBesideTitle && !isAboveTitle && <SelectControl className='bPlMT20' label={<>{__('Position:', 'advanced-post-block')} <HelpTooltip text={__('The corner of the image the badges sit in. A post without an image shows them above its title.', 'advanced-post-block')} /></>} labelPosition='left' value={position} onChange={val => updateObj('badges', val, 'position')} options={badgePositions} />}

			{!isBesideTitle && 'overlay-content-hover' === subLayout && <Notice>{__('The badges show in the corner until the card is pointed at, then above the title.', 'advanced-post-block')}</Notice>}

			{!isBesideTitle && 'overlay-half-content' === subLayout && <Notice>{__('This sub-layout keeps its text at the bottom, so the badges always sit at the top.', 'advanced-post-block')}</Notice>}

			<RangeControl className='bPlMT20' label={<>{__('Badges per Post:', 'advanced-post-block')} <HelpTooltip text={__('When a post earns more badges than this, the ones higher in this list are shown.', 'advanced-post-block')} /></>} value={max} onChange={val => updateObj('badges', val, 'max')} min={1} max={MAX_BADGES} step={1} />

			<BadgeOption type='sticky' title={__('Featured', 'advanced-post-block')} note={stickyNote} {...optionProps} />

			<BadgeOption type='new' title={__('New', 'advanced-post-block')} help={__('On posts published in the last days you set.', 'advanced-post-block')} numberLabel={__('Days:', 'advanced-post-block')} numberKey='days' max={365} {...optionProps} />

			<hr />

			<Notice status='premium' isIcon={true}>{__('Updated, Popular, Hot and custom badges, badge icons, and ribbon and sticker shapes are available in the Premium version.', 'advanced-post-block')}</Notice>
		</>}
	</PanelBody>;
};
export default Badges;
