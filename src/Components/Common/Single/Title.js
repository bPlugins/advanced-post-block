import { decodeEntities } from '@wordpress/html-entities';

import { truncate, safeUrl } from '../../../utils/functions';
import { prefix } from '../../../utils/data';

const Title = ({ post, attributes }) => {
	const { link, title: postTitle } = post;

	const { isTitle, isTitleLink, isLinkNewTab, title = {} } = attributes;
	const { tag = 'h3', limit: titleLimit = {} } = title || {};

	// The tag is a saved block setting: only the tags the Title Tag control offers are rendered
	const Tag = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p'].includes(tag) ? tag : 'h3';

	// The server sends the title HTML-escaped. It is decoded to plain text first, so the limit never
	// cuts inside an entity and screen readers hear "&", not "&amp;". React prints it as text.
	const plainTitle = decodeEntities('string' === typeof postTitle ? postTitle : '');
	const truncatedTitle = truncate(plainTitle, titleLimit);

	return isTitle ? <>
		{isTitleLink ?
			<Tag className={`${prefix}Title`}>
				<a href={safeUrl(link) || undefined} target={isLinkNewTab ? '_blank' : '_self'} rel='noreferrer' aria-label={plainTitle || undefined}>{truncatedTitle}</a>
			</Tag> :
			<Tag className={`${prefix}Title`}>{truncatedTitle}</Tag>}
	</> : null;
};
export default Title;