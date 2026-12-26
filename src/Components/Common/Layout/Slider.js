import SwiperBox, { SwiperSlide } from './SwiperBox';
import SubLayout from '../SubLayout/SubLayout';
import { setSliderHeight } from '../../../utils/configs';
import { prefix } from '../../../utils/data';

const Slider = ({ posts, attributes, id }) => {
	const { columns, columnGap, sliderIsLoop, sliderIsTouchMove, sliderIsAutoplay, sliderAutoplayOptions = { delay: 1.5 }, sliderSpeed, sliderEffect, sliderIsPage, sliderIsPageClickable, sliderIsPageDynamic, sliderIsPrevNext } = attributes;

	return <SwiperBox className={`${prefix}SliderPosts`}
		options={{
			spaceBetween: columnGap,
			slidesPerView: columns.mobile,
			breakpoints: { 641: { slidesPerView: columns.tablet }, 1025: { slidesPerView: columns.desktop } },
			loop: sliderIsLoop,
			allowTouchMove: sliderIsTouchMove,
			grabCursor: sliderIsTouchMove,
			autoplay: sliderIsAutoplay ? { delay: sliderAutoplayOptions?.delay * 1000 } : false,
			speed: sliderSpeed * 1000,
			effect: sliderEffect,
			fadeEffect: { crossFade: true },
			creativeEffect: {
				prev: {
					shadow: true,
					translate: ['-120%', 0, -500]
				},
				next: {
					shadow: true,
					translate: ['120%', 0, -500]
				}
			},
			allowSlideNext: true,
			allowSlidePrev: true,
			autoHeight: false // Frontend
		}}
		pagination={sliderIsPage ? {
			clickable: sliderIsPageClickable,
			dynamicBullets: sliderIsPageDynamic
		} : false}
		navigation={!!sliderIsPrevNext}
		onInit={() => setSliderHeight(id)}
	>
		{posts.map((post, index) => <SwiperSlide key={post.id}>
			<SubLayout {...{ post, attributes, index }} />
		</SwiperSlide>)}
	</SwiperBox>
}
export default Slider;
