import { prefix } from './data';

export const masonryConfig = (container, attributes) => {
	const { columnGap, rowGap } = attributes;

	return {
		container,
		baseWidth: 400,
		gutterX: columnGap,
		gutterY: rowGap,
		minify: false,
		ultimateGutter: 5,
		surroundingGutter: false
	}
}

export const sliderConfig = (attributes) => {
	const { columns, columnGap, sliderIsLoop, sliderIsTouchMove, sliderIsAutoplay, sliderAutoplayOptions = { delay: 1.5 }, sliderSpeed, sliderEffect, sliderIsPageClickable, sliderIsPageDynamic } = attributes;

	return {
		direction: 'horizontal',
		slidesPerView: columns?.mobile,
		breakpoints: {
			641: { slidesPerView: columns?.tablet },
			1025: { slidesPerView: columns?.desktop },
		},
		spaceBetween: columnGap,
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
				translate: ['-120%', 0, -500],
			},
			next: {
				shadow: true,
				translate: ['120%', 0, -500],
			}
		},
		allowSlideNext: true,
		allowSlidePrev: true,
		autoHeight: false, // Frontend
		notificationClass: null,

		// Controllers
		pagination: {
			el: '.swiper-pagination',
			clickable: sliderIsPageClickable,
			dynamicBullets: sliderIsPageDynamic
		},
		navigation: {
			nextEl: '.swiper-button-next',
			prevEl: '.swiper-button-prev',
		}
	}
}

/**
 * Gives every slide the height of the tallest one: the whole post (image and text), or its text where
 * the text is taller, as in the overlay sub layouts. Measured again as each image loads.
 */
export const setSliderHeight = (id) => {
	const articles = [...document.querySelectorAll(`#${id} .swiper .swiper-slide article`)];
	if (!articles.length) {
		return;
	}

	const measure = () => {
		articles.forEach(article => { article.style.height = ''; });
		const tallest = Math.max(...articles.map(article => Math.max(article.scrollHeight, article.querySelector(`.${prefix}Text`)?.clientHeight || 0)));
		articles.forEach(article => { article.style.height = `${tallest}px`; });
	};

	measure();

	articles.forEach(article => article.querySelectorAll('img').forEach(img => {
		if (!img.complete) {
			img.addEventListener('load', measure, { once: true });
		}
	}));
}

// The gap between items is CSS (see Style/Layouts/Ticker.js), so the ticker counts it in its height.
export const tickerConfig = () => {
	return {
		direction: 'up',
		easing: 'swing',
		speed: 'slow',
		interval: 2000,
		height: 'auto',
		visible: 3,
		mousePause: true
	}
}