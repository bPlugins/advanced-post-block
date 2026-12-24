import MetaImage from './MetaImage';
import { safeUrl } from '../../../utils/functions';

const MetaAuthor = ({ post, attributes, separatorEl }) => {
	const { author } = post;
	const { name, link } = author || {};

	const { isMetaAuthor, isMetaAuthorLink = true } = attributes;

	return (isMetaAuthor && name) ? <>
		{separatorEl}
		<span className='apbMetaItem metaItem'>
			<MetaImage item='author' />

			{!isMetaAuthorLink ?
				<span>{name}</span> :
				<a href={safeUrl(link) || undefined} target='_blank' rel='noreferrer' aria-label={name}>{name}</a>}
		</span>
	</> : null;
};
export default MetaAuthor;