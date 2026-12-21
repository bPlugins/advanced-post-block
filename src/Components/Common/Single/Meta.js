import { Fragment } from 'react';

import PostMetaAuthor from './MetaAuthor';
import PostMetaDate from './MetaDate';
import PostMetaCategory from './MetaCategory';
import MetaTags from './MetaTags';
import PostMetaReadTime from './MetaReadTime';
import PostMetaComment from './MetaComment';
import PostMetaViewCount from './MetaViewCount';
import { prefix } from '../../../utils/data';

const Meta = ({ post, attributes }) => {
	const { isMeta, isMetaAuthor, isMetaDate, isMetaCategory, metaCategoryIn, metaTaxonomies, isMetaReadTime, isMetaComment, meta = {} } = attributes;
	const { separator = '' } = meta;

	// The standard order and gap; sorting the items and changing the gap are Premium settings.
	const sorting = ['author', 'date', 'category', 'readTime', 'comment', 'viewCount', 'taxonomy'];
	const gap = '10px';

	const componentMap = (separatorEl) => ({
		author: <PostMetaAuthor {...{ post, attributes, separatorEl }} />,
		date: <PostMetaDate {...{ post, attributes, separatorEl }} />,
		category: <PostMetaCategory {...{ post, attributes, separatorEl }} />,
		readTime: <PostMetaReadTime {...{ post, attributes, separatorEl }} />,
		comment: <PostMetaComment {...{ post, attributes, separatorEl }} />,
		viewCount: <PostMetaViewCount {...{ post, attributes, separatorEl }} />,
		taxonomy: <MetaTags {...{ post, attributes, separatorEl }} />
	});

	// Only the items switched on, in the standard order.
	const visibleMetaElements = sorting.filter(key => {
		if (key === 'author') return isMetaAuthor;
		if (key === 'date') return isMetaDate;
		if (key === 'category') return isMetaCategory && !['image', 'aboveContent'].includes(metaCategoryIn);
		if (key === 'readTime') return isMetaReadTime;
		if (key === 'comment') return isMetaComment;
		if (key === 'viewCount') return meta.viewCount?.isVisible;
		// Tags only; the other taxonomies are Premium.
		if (key === 'taxonomy') return metaTaxonomies?.selected?.includes('post_tag') && !!post?.taxonomies?.post_tag;

		return false;
	});

	if (!isMeta || visibleMetaElements.length === 0) return null;

	const isShowSeparator = separator && visibleMetaElements.length > 1;

	const separatorEl = (index) => (index && separator) ? <span className={`${prefix}MetaSeparator metaSeparator`}>{separator}</span> : null;

	return <div className={`${prefix}Meta`} style={{ columnGap: `${isShowSeparator ? `calc(${gap} / 2)` : gap}` }}>
		{visibleMetaElements.map((key, index) => <Fragment key={key}>
			{componentMap(separatorEl(index))[key]}
		</Fragment>)}
	</div>;
};
export default Meta;
