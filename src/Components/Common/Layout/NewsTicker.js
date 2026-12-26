import { useRef } from 'react';
import { __ } from '@wordpress/i18n';

import SwiperBox, { SwiperSlide } from './SwiperBox';
import Title from '../Single/Title';
import { prefix } from '../../../utils/data';
import { freeNewsTicker } from '../../../utils/configs';

// Theme 1, vertical and sliding; the label, Up/Down, speed and pause on hover come from the block.
const NewsTicker = ({ posts, attributes, id }) => {
	const prevRef = useRef(null);
	const nextRef = useRef(null);

	const { label, direction, speed, pauseOnHover } = freeNewsTicker(attributes.newsTicker);

	const containerClass = `${prefix}NewsTicker ${prefix}Theme1 theme1 type-vertical`;

	const prevClass = `${prefix}NewsTickerPrev-${id}`;
	const nextClass = `${prefix}NewsTickerNext-${id}`;

	// The block wrapper carries the id; it is never repeated here.
	return <div className={containerClass} style={{ '--nt-speed': `${speed}ms` }}>
		<div className={`${prefix}NewsTickerLabel newsTickerLabel`}>
			<span>{label}</span>
		</div>

		<div className={`${prefix}NewsTickerPostsWrapper newsTickerPostsWrapper ${pauseOnHover ? 'pause-on-hover' : ''}`}>
			<div style={{ position: 'relative', width: '100%' }}>
				<div style={{ visibility: 'hidden', pointerEvents: 'none', opacity: 0 }} aria-hidden="true">
					<article className='apbPost'>
						{posts.length > 0 && <Title post={posts[0]} attributes={attributes} />}
					</article>
				</div>
				<SwiperBox
					className={`${prefix}NewsTickerPosts newsTickerPosts`}
					style={{ position: 'absolute', top: 0, left: 0, width: '100%', height: '100%' }}
					options={{
						direction: 'vertical',
						slidesPerView: 1,
						loop: true,
						autoplay: {
							delay: speed,
							disableOnInteraction: false,
							pauseOnMouseEnter: pauseOnHover,
							reverseDirection: 'down' === direction
						},
						effect: 'slide',
						speed: 400,
						allowTouchMove: false
					}}
					navigation={{ prevRef, nextRef }}
				>
					{posts.map((post) => <SwiperSlide className='article' key={post.id}>
						<article className='apbPost'>
							<Title post={post} attributes={attributes} />
						</article>
					</SwiperSlide>)}
				</SwiperBox>
			</div>
		</div>

		<div className={`${prefix}NewsTickerNav newsTickerNav`}>
			<button ref={prevRef} className={`${prefix}NewsTickerNavBtn newsTickerNavBtn ${prevClass}`} aria-label={__('Previous', 'advanced-post-block')}>
				<svg width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='currentColor' strokeWidth='3' strokeLinecap='round' strokeLinejoin='round'>
					<polyline points='18 15 12 9 6 15' />
				</svg>
			</button>
			<button ref={nextRef} className={`${prefix}NewsTickerNavBtn newsTickerNavBtn ${nextClass}`} aria-label={__('Next', 'advanced-post-block')}>
				<svg width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='currentColor' strokeWidth='3' strokeLinecap='round' strokeLinejoin='round'>
					<polyline points='6 9 12 15 18 9' />
				</svg>
			</button>
		</div>
	</div>;
}
export default NewsTicker;
