import { withSelect } from '@wordpress/data';
import { InspectorControls, BlockControls, AlignmentToolbar } from '@wordpress/block-editor';
import { TabPanel } from '@wordpress/components';

// From their own files, not the ProControls barrel, which would bundle every Pro control's styles.
import FrontShortCode from '../../../../../bpl-tools/ProControls/FrontShortCode/FrontShortCode';
import { tabController, updateData } from '../../../../../bpl-tools/utils/functions';

import General from './General';
import Elements from './Elements';
import Style from './Style';
import { generalStyleTabs } from '../../../utils/options';
import { shortCodePostType } from '../../../utils/data';

const Settings = ({ attributes, setAttributes, taxOfPostType, currentPostType, currentPostId, imageSizes }) => {
	const { contentAlign } = attributes;

	const updateObj = (key, val, ...props) => {
		setAttributes({ [key]: updateData(attributes[key], val, ...props) });
	}

	const props = {
		attributes,
		setAttributes,
		updateObj
	}

	return <>
		<InspectorControls>
			{currentPostType === shortCodePostType && <div className='bPlInspectorInfo'>
				<FrontShortCode postType={shortCodePostType} shortCode={`[${shortCodePostType} id=${currentPostId}]`} />
			</div>}

			<TabPanel className='bPlTabPanel' activeClass='activeTab' tabs={generalStyleTabs} onSelect={() => tabController()}>{tab => <>
				{'general' === tab.name && <General {...props} />}

				{'elements' === tab.name && <Elements {...props} taxOfPostType={taxOfPostType} imageSizes={imageSizes} />}

				{'style' === tab.name && <Style {...props} />}
			</>}</TabPanel>
		</InspectorControls>


		<BlockControls>
			<AlignmentToolbar value={contentAlign} onChange={val => setAttributes({ contentAlign: val })} />
		</BlockControls>
	</>;
};
export default withSelect((select, { attributes }) => {
	const { postType } = attributes;

	const { getTaxonomies } = select('core');
	// The Widgets screen has no post editor store: no device preview and no current post there.
	const editor = select('core/editor');
	const { getSettings } = select('core/block-editor');

	const taxonomies = getTaxonomies({ per_page: -1 });
	const taxOfPostType = taxonomies?.filter(tax => tax.types.includes(postType) && tax.slug !== 'category')
		?.map(({ name, slug, rest_base }) => ({ name, slug, rest_base }));

	return {
		device: editor?.getDeviceType?.()?.toLowerCase() || 'desktop',

		currentPostId: editor?.getCurrentPostId?.(),

		currentPostType: editor?.getCurrentPostType?.(),

		taxOfPostType,

		imageSizes: getSettings()?.imageSizes?.map(s => ({ label: s.name, value: s.slug }))
	}
})(Settings);