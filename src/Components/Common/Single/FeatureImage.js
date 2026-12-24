import { prefix } from '../../../utils/data';
import MetaCategoryBadge from './MetaCategoryBadge';
import Badges from './Badges';
import { getBadges } from '../../../utils/badges';
import { safeUrl } from '../../../utils/functions';

const FeatureImage = ({ post, attributes }) => {
	const { link, thumbnail = {} } = post;
	const { url, alt } = thumbnail || {};

	const { isFImg, isFImgLink, isLinkNewTab, image = {}, metaCategoryIn, badges } = attributes;
	const { defaultImage = '' } = image || {};

	const finalImgUrl = safeUrl(url) || safeUrl(defaultImage);

	// Badges and a category label in the same corner (the label's is the bottom left) are stacked, so neither covers the other.
	const isStacked = 'image' === metaCategoryIn && 'bottomLeft' === (badges?.position || 'topLeft') && getBadges(post, attributes).length > 0;
	const categoryBadge = <MetaCategoryBadge post={post} attributes={attributes} location='image' />;

	return (isFImg && finalImgUrl) ? <figure className={`${prefix}Thumb`}>
		{isFImgLink ? <a href={safeUrl(link) || undefined} target={isLinkNewTab ? '_blank' : '_self'} rel='noreferrer' aria-label={alt}>
			<img src={finalImgUrl} alt={alt} />
		</a> : <img src={finalImgUrl} alt={alt} />}

		<Badges post={post} attributes={attributes} location='image'>{isStacked && categoryBadge}</Badges>

		{!isStacked && categoryBadge}
	</figure> : null;
};
export default FeatureImage;