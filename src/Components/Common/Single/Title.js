import { sanitizeHTML } from '../../../../../bpl-tools/utils/common';

import { truncate, safeUrl } from '../../../utils/functions';
import { prefix } from '../../../utils/data';

const Title = ({ post, attributes }) => {
	const { link, title: postTitle } = post;

	const { isTitle, isTitleLink, isLinkNewTab, title = {} } = attributes;
	const { tag = 'h3', limit: titleLimit = {} } = title || {};

	// The tag is a saved block setting: only the tags the Title Tag control offers are rendered
	const Tag = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p'].includes(tag) ? tag : 'h3';

	const truncatedTitle = truncate(postTitle, titleLimit);

	return isTitle ? <>
		{isTitleLink ?
			<Tag className={`${prefix}Title`}>
				<a href={safeUrl(link) || undefined} target={isLinkNewTab ? '_blank' : '_self'} rel='noreferrer' dangerouslySetInnerHTML={{ __html: sanitizeHTML(truncatedTitle, { style: false }) }} aria-label={postTitle} />
			</Tag> :
			<Tag className={`${prefix}Title`} dangerouslySetInnerHTML={{ __html: sanitizeHTML(truncatedTitle, { style: false }) }} />}
	</> : null;
};
export default Title;