import { useLayoutEffect, useRef, useState } from 'react';

import SubLayout from '../SubLayout/SubLayout';
import { prefix } from '../../../utils/data';

/**
 * The column count for the window the block is shown in: the page, or the editor's preview frame.
 * Same breakpoints as the rest of the plugin (tablet from 641px, desktop from 1025px).
 */
const useColumnsCount = (ref, { desktop = 3, tablet = 2, mobile = 1 }) => {
	const [width, setWidth] = useState(() => window.innerWidth);

	useLayoutEffect(() => {
		const win = ref.current?.ownerDocument?.defaultView || window;
		const update = () => setWidth(win.innerWidth);

		update();
		win.addEventListener('resize', update);
		return () => win.removeEventListener('resize', update);
	}, []);

	return width >= 1025 ? desktop : width >= 641 ? tablet : mobile;
}

/**
 * Masonry comes from react-responsive-masonry, a separate script (apb-masonry,
 * public/js/react-responsive-masonry.min.js) the page loads only when a block uses this layout.
 */
const MyMasonry = ({ posts, attributes }) => {
	const { columns, columnGap, rowGap } = attributes;
	const ref = useRef(null);
	const columnsCount = useColumnsCount(ref, columns || {});

	// The browser build exposes the Masonry component itself as window.ReactResponsiveMasonry.
	const lib = window.ReactResponsiveMasonry;
	const Masonry = lib?.Masonry || lib?.default || lib;

	return <div ref={ref} className={`${prefix}MasonryPosts`}>
		{Masonry ?
			// Sequential: posts go into the columns in turn, so they read left to right and never move
			// after the page loads (2.9's height-based mode re-sorts them as images finish loading).
			<Masonry sequential columnsCount={columnsCount} style={{ gap: `${columnGap}px` }} itemStyle={{ gap: `${rowGap}px` }}>
				{posts.map(post => <SubLayout key={post.id} {...{ post, attributes }} />)}
			</Masonry> :
			posts.map(post => <SubLayout key={post.id} {...{ post, attributes }} />)}
	</div>
}
export default MyMasonry;
