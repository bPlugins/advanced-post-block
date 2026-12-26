import { useEffect } from 'react';

import SubLayout from '../../Common/SubLayout/SubLayout';
import { tickerConfig } from '../../../utils/configs';
import { prefix } from '../../../utils/data';

const Ticker = ({ posts, attributes, id }) => {
	const tickerSl = `#${CSS.escape(String(id))} .${prefix}TickerPosts`;

	useEffect(() => {
		// jQuery and Easy Ticker come with the ticker layout (render.php): read when used, not when this file loads.
		const $ = window.jQuery;

		if (posts?.length && $?.fn?.easyTicker) {
			$(tickerSl).easyTicker(tickerConfig(attributes));
		}
	}, [posts?.length]);

	return <div className={`${prefix}TickerPosts`}>
		<div>
			{posts.map((post, index) => <div key={post.id} className={`${prefix}TickerItem`}>
				<SubLayout {...{ post, attributes, index }} />
			</div>)}
		</div>
	</div>
}
export default Ticker;