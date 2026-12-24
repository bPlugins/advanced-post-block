import { __ } from '@wordpress/i18n';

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
	const articles = [...document.querySelectorAll(`#${CSS.escape(String(id))} .swiper .swiper-slide article`)];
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

/**
 * The free ticker settings: direction, a speed word, how many posts show and pause on hover. An exact
 * speed in milliseconds, the interval and a fixed height are Premium settings, so a value the Premium
 * version saved on the block falls back to the default here.
 */
export const freeTicker = (attributes) => {
	const { tickerDirection, tickerSpeed, tickerVisible, tickerIsMousePause } = attributes;

	return {
		direction: ['up', 'down'].includes(tickerDirection) ? tickerDirection : 'up',
		speed: ['slow', 'medium', 'fast'].includes(tickerSpeed) ? tickerSpeed : 'slow',
		visible: Math.min(12, Math.max(1, parseInt(tickerVisible, 10) || 3)),
		mousePause: false !== tickerIsMousePause
	};
}

// The gap between items is CSS (see Style/Layouts/Ticker.js), so the ticker counts it in its height.
export const tickerConfig = (attributes) => {
	return {
		easing: 'swing',
		interval: 2000,
		height: 'auto',
		...freeTicker(attributes)
	}
}

/**
 * The free news ticker settings: label, speed, Up/Down and pause on hover. Theme 2, the other types and
 * the fade animations are Premium settings, so the ticker stays Theme 1, vertical, sliding.
 */
export const freeNewsTicker = (newsTicker) => {
	const { label, direction, speed, pauseOnHover } = newsTicker || {};

	return {
		label: 'string' === typeof label && label ? label : __('Trending Now', 'advanced-post-block'),
		direction: 'down' === direction ? 'down' : 'up',
		speed: Math.min(20000, Math.max(500, parseInt(speed, 10) || 3000)),
		pauseOnHover: false !== pauseOnHover
	};
}