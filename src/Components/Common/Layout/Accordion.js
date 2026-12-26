import { Fragment, useState, useEffect, useMemo } from 'react';

import { sanitizeSVG } from '../../../utils/sanitizeSVG';

import Title from '../Single/Title';
import Meta from '../Single/Meta';
import Excerpt from '../Single/Excerpt';
import ReadMore from '../Single/ReadMore';
import MetaCategoryBadge from '../Single/MetaCategoryBadge';
import Badges from '../Single/Badges';
import { classNames } from '../../../utils/functions';
import { prefix } from '../../../utils/data';

const AccordionItem = ({ post, attributes, index, id, isOpen, onToggle }) => {
	const { accordion = {}, elementsSort: savedSort } = attributes;
	// A saved value that is not a list (a string) keeps the default order.
	const elementsSort = Array.isArray(savedSort) ? savedSort : ['title', 'meta', 'excerpt'];
	const { showIcon = true, iconPosition = 'right', indicatorIconUp = '', indicatorIconDown = '' } = accordion || {};

	// Body respects the Elements → Sort order for meta/excerpt (title is in the header).
	const bodyOrder = [...new Set([...elementsSort, 'meta', 'excerpt'])].filter(key => ['meta', 'excerpt'].includes(key));

	const headerId = `${id}-accHeader-${index}`;
	const panelId = `${id}-accPanel-${index}`;


	// Indicator markup is author-controlled: sanitize before injecting.
	const safeIconUp = useMemo(() => sanitizeSVG(indicatorIconUp), [indicatorIconUp]);
	const safeIconDown = useMemo(() => sanitizeSVG(indicatorIconDown), [indicatorIconDown]);

	// Custom indicator icons (up shown when open, down when closed); otherwise the CSS morph.
	// key forces a remount on toggle so the swap-in animation replays.
	const indicator = showIcon ?
		<span key={isOpen ? 'up' : 'down'} className={`${prefix}AccordionIndicator ${isOpen ? `${prefix}UpIcon upIcon` : `${prefix}DownIcon downIcon`}`} aria-hidden='true' dangerouslySetInnerHTML={{ __html: isOpen ? safeIconUp : safeIconDown }} /> :
		null;

	const onKeyDown = e => {
		if ('Enter' === e.key || ' ' === e.key || 'Spacebar' === e.key) {
			e.preventDefault();
			onToggle();
		}
	};

	return <div className={classNames(`${prefix}AccordionItem`, 'apbPost', `${prefix}Post-${post.id}`, { [`${prefix}IsOpen`]: isOpen, 'is-open': isOpen })}>
		<h3 className={`${prefix}AccordionHeader`}>
			<div
				role='button'
				tabIndex={0}
				id={headerId}
				className={`${prefix}AccordionTrigger`}
				aria-expanded={isOpen}
				aria-controls={panelId}
				onClick={onToggle}
				onKeyDown={onKeyDown}
			>
				{'left' === iconPosition && indicator}

				<span className={`${prefix}AccordionHeaderText`}>
					<Title post={post} attributes={attributes} />

					<Badges post={post} attributes={attributes} location='inline' />

					{/* Category on the right of the title when position is "With Title" */}
					<MetaCategoryBadge post={post} attributes={attributes} location='aboveContent' />
				</span>

				{'right' === iconPosition && indicator}
			</div>
		</h3>

		<div id={panelId} className={`${prefix}AccordionPanel`} role='region' aria-labelledby={headerId}>
			<div className={`${prefix}AccordionPanelInner`}>
				<div className={`${prefix}AccordionBody`}>
					{bodyOrder.map(key => <Fragment key={key}>
						{'meta' === key ?
							<Meta post={post} attributes={attributes} /> :
							<Excerpt post={post} attributes={attributes} />}
					</Fragment>)}

					<ReadMore post={post} attributes={attributes} />
				</div>
			</div>
		</div>
	</div>;
};

// The free themes. A block saved with a Premium theme shows Classic.
const freeThemes = ['classic', 'card-stack'];

const Accordion = ({ posts, attributes, id }) => {
	const { accordion = {} } = attributes;
	const { theme: savedTheme = 'classic', firstOpen = true } = accordion || {};
	const theme = freeThemes.includes(savedTheme) ? savedTheme : 'classic';

	const [openItems, setOpenItems] = useState(() => (firstOpen && posts?.length ? [posts[0].id] : []));

	// Posts load asynchronously (empty on first render), so the useState initializer
	// can miss the first item. Re-sync whenever firstOpen toggles or the posts arrive/change.
	const firstPostId = posts?.[0]?.id;
	useEffect(() => {
		setOpenItems(firstOpen && firstPostId ? [firstPostId] : []);
	}, [firstOpen, firstPostId]);

	// One panel open at a time: opening one closes the other.
	const toggle = postId => {
		setOpenItems(prev => prev.includes(postId) ? [] : [postId]);
	};

	// Visual tokens (colors, radius, shadow, fonts) come from the Style module; the animation uses
	// the stylesheet's default speed. Item spacing uses the shared Row Gap control (Layout panel).
	return <div className={`${prefix}AccordionPosts ${prefix}Theme${'card-stack' === theme ? 'CardStack' : 'Classic'} theme-${theme}`}>
		{posts.map((post, index) => <AccordionItem
			key={post.id}
			post={post}
			attributes={attributes}
			index={index}
			id={id}
			isOpen={openItems.includes(post.id)}
			onToggle={() => toggle(post.id)}
		/>)}
	</div>;
};
export default Accordion;
