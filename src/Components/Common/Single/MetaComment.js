import { __, sprintf } from '@wordpress/i18n';
import MetaImage from './MetaImage';
import { safeUrl } from '../../../utils/functions';

const MetaComment = ({ post, attributes, separatorEl }) => {
	const { link, title, commentCount, commentStatus } = post;

	const { isMetaComment } = attributes;

	const postUrl = safeUrl(link);

	return (isMetaComment && 'open' === commentStatus) ? <>
		{separatorEl}
		<span className='apbMetaItem metaItem'>
			<MetaImage item='comment' />

			<a href={postUrl ? `${postUrl}#comments` : undefined} target='_blank' rel='noreferrer' aria-label={sprintf( /* translators: %s: Post title. */ __('Comments of %s', 'advanced-post-block'), title)}>{commentCount}</a>
		</span>
	</> : null;
};
export default MetaComment;