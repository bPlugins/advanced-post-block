import { withSelect } from '@wordpress/data';
import { InspectorControls, BlockControls, AlignmentToolbar } from '@wordpress/block-editor';
import { TabPanel } from '@wordpress/components';

// From their own files, not the ProControls barrel, which would bundle every Pro control's styles.
import FrontShortCode from '../../../../../bpl-tools/ProControls/FrontShortCode/FrontShortCode';
import AdvertiseCard from '../../../../../bpl-tools/ProControls/AdvertiseCard';
import { tabController, updateData } from '../../../../../bpl-tools/utils/functions';

import General from './General';
import Elements from './Elements';
import Style from './Style';
import { generalStyleTabs } from '../../../utils/options';
import { pricingUrl, shortCodePostType } from '../../../utils/data';

const Settings = ({ attributes, setAttributes, taxOfPostType, currentPostType, currentPostId, imageSizes }) => {
	const { contentAlign } = attributes;

	// Set max excerpt length
	// const [maxExcerptLength, setMaxExcerptLength] = useState(50);
	// useEffect(() => {
	// 	const allMaxExcerptLength = [];
	// 	posts?.map(post => {
	// 		allMaxExcerptLength.push(post?.excerpt?.replace(/(<p class='?"?read-more'?"?(.*?)<\/p>)/g, '').trim().split(' ').length);

	// 		setMaxExcerptLength(Math.max(...allMaxExcerptLength));
	// 	});
	// }, [posts]);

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


			<AdvertiseCard planLink={pricingUrl} />
		</InspectorControls>


		<BlockControls>
			<AlignmentToolbar value={contentAlign} onChange={val => setAttributes({ contentAlign: val })} />
		</BlockControls>
	</>;
};
export default withSelect((select, { attributes }) => {
	const { postType } = attributes;

	const { getTaxonomies } = select('core');
	const { getDeviceType, getCurrentPostId, getCurrentPostType } = select('core/editor');
	const { getSettings } = select('core/block-editor');

	const taxonomies = getTaxonomies({ per_page: -1 });
	const taxOfPostType = taxonomies?.filter(tax => tax.types.includes(postType) && tax.slug !== 'category')
		?.map(({ name, slug, rest_base }) => ({ name, slug, rest_base }));

	return {
		device: getDeviceType()?.toLowerCase(),

		currentPostId: getCurrentPostId(),

		currentPostType: getCurrentPostType(),

		taxOfPostType,

		imageSizes: getSettings()?.imageSizes?.map(s => ({ label: s.name, value: s.slug }))
	}
})(Settings);