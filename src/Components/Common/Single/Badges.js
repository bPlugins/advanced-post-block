import { classNames } from '../../../utils/functions';
import { prefix } from '../../../utils/data';
import { getBadges, showsImage, BADGE_POSITIONS } from '../../../utils/badges';

/**
 * The status badges of one post.
 *
 * `location` says where the card puts them:
 * - image:   in a corner of the feature image
 * - card:    in a corner of the card itself (overlay sub-layouts)
 * - content: above the title, only for a card that shows no image
 * - text:    above the title, always
 * - inline:  beside the title (accordion)
 *
 * `children` is the category label when it shares the corner: the two are stacked, so neither covers the other.
 * `isCopy` marks badges that the card also shows in its text, so they are not read out twice.
 */
const Badges = ({ post, attributes, location = 'image', isCopy = false, children = null }) => {
	const items = getBadges(post, attributes);

	if (!items.length || ('content' === location && showsImage(post, attributes))) {
		return null;
	}

	const { position } = attributes.badges || {};
	const isCorner = 'image' === location || 'card' === location;
	const corner = BADGE_POSITIONS.includes(position) ? position : 'topLeft';

	const className = classNames(`${prefix}Badges`, `${prefix}BadgesPill`, isCorner ? `${prefix}${corner.charAt(0).toUpperCase()}${corner.slice(1)} ${corner}` : ('inline' === location ? `${prefix}Inline inline` : `${prefix}InContent inContent`), { [`${prefix}OnCard`]: 'card' === location, onCard: 'card' === location });
	const Tag = 'inline' === location ? 'span' : 'div';

	return <Tag className={className} aria-hidden={isCopy ? 'true' : undefined}>
		{items.map(({ key, label, className: itemClass }) => <span key={key} className={`${prefix}Badge ${itemClass}`}>
			<span className={`${prefix}BadgeLabel`}>{label}</span>
		</span>)}

		{children}
	</Tag>;
};
export default Badges;
