import FeatureImage from '../Single/FeatureImage';
import TitleMeta from '../Single/TitleMeta';
import MetaCategoryBadge from '../Single/MetaCategoryBadge';
import Badges from '../Single/Badges';
import ReadMore from '../Single/ReadMore';
import { classNames } from '../../../utils/functions';
import { prefix } from '../../../utils/data';

const SideImage = ({ post, attributes, postClass, index }) => {
	const { thumbnail } = post;

	const { subLayout, isFImg } = attributes;

	const isLeftImg = 'left-image' === subLayout;
	const isRightImg = 'right-image' === subLayout;
	const className = classNames(postClass, `${prefix}SideImage`, {
		[`${prefix}Grid`]: isFImg && thumbnail.url,
		'grid': isFImg && thumbnail.url,
		[`${prefix}LeftImage`]: isLeftImg,
		'leftImage': isLeftImg,
		[`${prefix}RightImage`]: isRightImg,
		'rightImage': isRightImg
	});

	return <article className={className}>
		{isLeftImg && <FeatureImage post={post} attributes={attributes} index={index} />}

		<div className={`${prefix}Text`}>
			<Badges post={post} attributes={attributes} location='content' />

			<MetaCategoryBadge post={post} attributes={attributes} location='aboveContent' />

			<TitleMeta post={post} attributes={attributes} />

			<ReadMore post={post} attributes={attributes} />
		</div>

		{isRightImg && <FeatureImage post={post} attributes={attributes} index={index} />}
	</article>;
};
export default SideImage;