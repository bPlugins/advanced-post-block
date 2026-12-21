import { renderHTML } from '../../../utils/functions';
import MetaImage from './MetaImage';

// The post's tags. Other taxonomies and custom icons are Premium settings, so only post_tag shows here.
const MetaTags = ({ post, attributes, separatorEl }) => {
	const tags = post?.taxonomies?.post_tag;

	if (!attributes.metaTaxonomies?.selected?.includes('post_tag') || !tags) {
		return null;
	}

	return <>
		{separatorEl}
		<span className='apbMetaItem metaItem'>
			<MetaImage item='tag' />

			{renderHTML(tags.split('a><a').join('a>, <a'))}
		</span>
	</>;
};
export default MetaTags;
