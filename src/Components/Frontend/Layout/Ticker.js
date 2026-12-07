import { useEffect } from 'react';
const $ = jQuery;

import SubLayout from '../../Common/SubLayout/SubLayout';
import { tickerConfig } from '../../../utils/configs';
import { prefix } from '../../../utils/data';

const Ticker = ({ posts, attributes, id }) => {
	const tickerSl = `#${id} .${prefix}TickerPosts`;

	useEffect(() => {
		if (posts?.length) {
			$(tickerSl).easyTicker(tickerConfig(attributes));
		}
	}, [posts?.length]);

	return <div className={`${prefix}TickerPosts`}>
		<div>
			{posts.map(post => <div key={post.id} className={`${prefix}TickerItem`}>
				<SubLayout {...{ post, attributes }} />
			</div>)}
		</div>
	</div>
}
export default Ticker;