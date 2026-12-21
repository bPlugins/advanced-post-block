import { isValidCSS } from '../../../../bpl-tools/utils/getCSS';

import { prefix } from '../../utils/data';
import { freeNewsTicker, freeTicker } from '../../utils/configs';
import { columnsStyle } from '../../utils/columns';

const SkeletonArticle = () => <article className={`${prefix}Post`}>
	<span className={`${prefix}LoadingItem ${prefix}Thumb`}></span>

	<div className={`${prefix}Text`}>
		<div className={`${prefix}Title`}>
			<span className={`${prefix}LoadingItem`}></span>
			<span className={`${prefix}LoadingItem`}></span>
		</div>
		<div className={`${prefix}Meta`}>
			<span className={`${prefix}LoadingItem`}></span>
		</div>
		<div className={`${prefix}Excerpt`}>
			<span className={`${prefix}LoadingItem`}></span>
			<span className={`${prefix}LoadingItem`}></span>
			<span className={`${prefix}LoadingItem`}></span>
			<span className={`${prefix}LoadingItem`}></span>
		</div>
		<div className={`${prefix}ReadMore`}>
			<span className={`${prefix}LoadingItem`}></span>
		</div>
	</div>
</article>

const SkeletonAccordionItem = () => <div className={`${prefix}AccordionItem ${prefix}Post`}>
	<div className={`${prefix}AccordionHeader`}>
		<div className={`${prefix}AccordionTrigger`}>
			<span className={`${prefix}AccordionHeaderText`}>
				<span className={`${prefix}LoadingItem`} style={{ width: '55%', height: '18px' }}></span>
			</span>
			<span className={`${prefix}AccordionIndicator ${prefix}LoadingItem`} style={{ width: '18px', height: '18px' }}></span>
		</div>
	</div>
</div>

const LoadingSkeleton = ({ attributes }) => {
	const { layout, columns, isPostsPerPageAll, postsPerPage, sliderHeight, sliderIsPage, sliderIsPrevNext, accordion, newsTicker } = attributes;
	const { visible: tickerVisible } = freeTicker(attributes);
	const { label: newsTickerLabel } = freeNewsTicker(newsTicker);
	const { theme: savedAccordionTheme = 'classic', maxWidth = { desktop: '' } } = accordion || {};
	// The free themes; a Premium theme saved on the block shows Classic.
	const accordionTheme = ['classic', 'card-stack'].includes(savedAccordionTheme) ? savedAccordionTheme : 'classic';

	const colD = columns?.desktop || 3;

	const numPosts = isPostsPerPageAll ? 6 : (Number(postsPerPage) || 6);

	const renderSkeletons = (count) => {
		return Array.from({ length: count }).map((_, index) => <SkeletonArticle key={index} />);
	};

	return <div className={`${prefix}LoadingPlaceholder`}>
		{layout === 'slider' ? <>
			<style>{`.${prefix}SliderSkeleton article { ${isValidCSS('min-height', sliderHeight)} }`}</style>
			<div className={`${prefix}SliderSkeleton`}>
				<div className='swiper-wrapper'>
					{renderSkeletons(Math.max(1, colD))}
				</div>
				{sliderIsPage && <div className='swiper-pagination'></div>}
				{sliderIsPrevNext && <>
					<div className='swiper-button-prev'></div>
					<div className='swiper-button-next'></div>
				</>}
			</div>
		</> :
			layout === 'ticker' ?
				<div className={`${prefix}TickerPosts`}>{renderSkeletons(tickerVisible)}</div> :
				layout === 'newsTicker' ?
					<div className={`${prefix}NewsTicker ${prefix}Theme1 theme1 ${prefix}NewsTickerSkeleton newsTickerSkeleton`}>
						<div className={`${prefix}NewsTickerLabel newsTickerLabel`}>
							<span>{newsTickerLabel}</span>
						</div>
						<div className={`${prefix}NewsTickerPostsWrapper newsTickerPostsWrapper`}>
							<span className={`${prefix}LoadingItem ${prefix}NewsTickerSkeletonBar newsTickerSkeletonBar`}></span>
						</div>
					</div> :
					layout === 'accordion' ?
						<div className={`${prefix}AccordionPosts ${prefix}Theme${'card-stack' === accordionTheme ? 'CardStack' : 'Classic'} theme-${accordionTheme}`} style={maxWidth?.desktop ? { maxWidth: maxWidth.desktop } : undefined}>
							{Array.from({ length: Math.max(1, numPosts) }).map((_, index) => <SkeletonAccordionItem key={index} />)}
						</div> :
						<div className={`${prefix}GridPosts`} style={columnsStyle(columns)}>{renderSkeletons(Math.max(1, numPosts))}</div>
		}
	</div>
};

export default LoadingSkeleton;
