import { useEffect, useRef } from 'react';

import SubLayout from '../../Common/SubLayout/SubLayout';
import { tickerConfig } from '../../../utils/configs';
import { prefix } from '../../../utils/data';

const Ticker = ({ posts, attributes }) => {
	const { subLayout, rowGap, tickerDirection, tickerSpeed, tickerVisible, tickerIsMousePause } = attributes;

	const tickerRef = useRef(null);
	const tickerWrapperRef = useRef(null);

	useEffect(() => {
		const tickerWrapEl = tickerWrapperRef.current;
		// jQuery and Easy Ticker are read when used, not when this file loads.
		const $ = window.jQuery;

		if (tickerWrapEl && posts?.length && $?.fn?.easyTicker) {
			// Re init ticker
			tickerWrapEl.innerHTML = '';
			const cloned = tickerRef.current.cloneNode(true);
			tickerWrapEl.appendChild(cloned);

			$(cloned).easyTicker(tickerConfig(attributes));
		}
	}, [posts, subLayout, rowGap, tickerDirection, tickerSpeed, tickerVisible, tickerIsMousePause]);

	return <>
		<div className={`${prefix}TickerWrapper`} ref={tickerWrapperRef}></div>
		<div className={`${prefix}TickerPosts`} ref={tickerRef}>
			<div>
				{posts.map((post, index) => <div key={post.id} className={`${prefix}TickerItem`}>
					<SubLayout {...{ post, attributes, index }} />
				</div>)}
			</div>
		</div>
	</>
}
export default Ticker;