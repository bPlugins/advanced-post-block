import TitleMeta from '../Single/TitleMeta';
import MetaCategoryBadge from '../Single/MetaCategoryBadge';
import Badges from '../Single/Badges';
import ReadMore from '../Single/ReadMore';
import { classNames, safeUrl } from '../../../utils/functions';
import { thumbnailProps } from '../../../utils/thumbnail';
import { prefix } from '../../../utils/data';

const Overlay = ({ post, attributes, postClass, index }) => {
	const { title, thumbnail } = post;
	const { url: thumbUrl } = thumbnail;

	const { subLayout, image = {}, badges } = attributes;
	const { defaultImage = '' } = image || {};

	// The fallback image stands in for a missing thumbnail here too, otherwise an
	// overlay post without a feature image renders as a bare block of text.
	const finalImgUrl = safeUrl(thumbUrl) || safeUrl(defaultImage);
	const imgProps = thumbnailProps(safeUrl(thumbUrl) ? thumbnail : null, attributes, index);

	const isHover = Boolean('overlay-content-hover' === subLayout && finalImgUrl);

	// Where the badges fit depends on where the text is. Text that fills the card takes them above
	// its title. A hover card shows them in its corner until the text comes in. The box and
	// half-content cards keep a corner free, the half-content one only at the top.
	const isBadgesInText = ['overlay-content', 'overlay-content-hover'].includes(subLayout);
	const isBadgesOnCard = !isBadgesInText || isHover;
	const cardAttributes = 'overlay-half-content' === subLayout && badges ? { ...attributes, badges: { ...badges, position: String(badges.position || 'topLeft').replace('bottom', 'top') } } : attributes;

	const className = classNames(postClass, `${prefix}Overlay`, {
		[`${prefix}OverlayHover`]: isHover,
		[`${prefix}OverlayBox`]: 'overlay-box' === subLayout,
		[`${prefix}OverlayHalfContent`]: 'overlay-half-content' === subLayout
	});

	return <article className={className}>
		{finalImgUrl && <img src={finalImgUrl} alt={title} {...imgProps} />}

		{isBadgesOnCard && <Badges post={post} attributes={cardAttributes} location='card' isCopy={isBadgesInText} />}

		<div className={`${prefix}Text`}>
			{isBadgesInText && <Badges post={post} attributes={attributes} location='text' />}

			<MetaCategoryBadge post={post} attributes={attributes} location='aboveContent' />

			<TitleMeta post={post} attributes={attributes} />

			{'overlay-box' !== subLayout && 'overlay-half-content' !== subLayout && <>
				<ReadMore post={post} attributes={attributes} />
			</>}
		</div>
	</article>;
};

export default Overlay;