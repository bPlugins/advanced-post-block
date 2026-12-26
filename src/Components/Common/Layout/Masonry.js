import { useLayoutEffect, useRef, useState } from 'react';

import SubLayout from '../SubLayout/SubLayout';
import { prefix } from '../../../utils/data';
import { count } from '../../../utils/columns';

/**
 * The column count for the window the block is shown in: the page, or the editor's preview frame.
 * Same breakpoints as the rest of the plugin (tablet from 641px, desktop from 1025px).
 */
const useColumnsCount = (ref, { desktop, tablet, mobile }) => {
	const [width, setWidth] = useState(() => window.innerWidth);

	useLayoutEffect(() => {
		const win = ref.current?.ownerDocument?.defaultView || window;
		const update = () => setWidth(win.innerWidth);

		update();
		win.addEventListener('resize', update);
		return () => win.removeEventListener('resize', update);
	}, []);

	// 1 to 6 columns, the Columns control's range, whatever the block saved.
	return width >= 1025 ? count(desktop, 3) : width >= 641 ? count(tablet, 2) : count(mobile, 1);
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
			<Masonry sequential columnsCount={columnsCount} gutter={`${columnGap}px`} itemStyle={{ gap: `${rowGap}px` }}>
				{posts.map((post, index) => <SubLayout key={post.id} {...{ post, attributes, index }} />)}
			</Masonry> :
			posts.map((post, index) => <SubLayout key={post.id} {...{ post, attributes, index }} />)}
	</div>
}
export default MyMasonry;
