import { Children, useEffect, useRef } from 'react';

const isPlainObject = value => !!value && 'object' === typeof value && Object.getPrototypeOf(value) === Object.prototype;

const withoutUndefined = obj => Object.fromEntries(
	Object.entries(obj)
		.filter(([, value]) => undefined !== value)
		.map(([key, value]) => [key, isPlainObject(value) ? withoutUndefined(value) : value])
);

/**
 * A Swiper slider. Swiper itself is a separate script (apb-swiper, public/js/swiper-bundle.min.js)
 * that the page loads only when a block uses the slider or news ticker layout.
 *
 * React renders the slides, then Swiper takes over the container. In loop mode Swiper moves the
 * slides around, so React never updates a running slider: a change to its settings or to its
 * slides mounts a fresh one instead (see the key in SwiperBox).
 */
const SwiperRun = ({ className = '', style, options, navigation, pagination, onInit, children }) => {
	const ref = useRef(null);

	useEffect(() => {
		const SwiperLib = window.Swiper;
		const el = ref.current;

		if ('function' !== typeof SwiperLib || !el) {
			return;
		}

		// Unset options keep Swiper's defaults, as with Swiper's React component (e.g. a block saved
		// without a mobile column count still shows one slide per view on phones).
		const params = withoutUndefined(options || {});

		if (true === navigation) {
			params.navigation = {
				nextEl: el.querySelector(':scope > .swiper-button-next'),
				prevEl: el.querySelector(':scope > .swiper-button-prev')
			};
		} else if (navigation) {
			// Buttons rendered outside the slider, passed as refs.
			params.navigation = { nextEl: navigation.nextRef?.current, prevEl: navigation.prevRef?.current };
		} else {
			params.navigation = false;
		}

		params.pagination = pagination ? { ...pagination, el: el.querySelector(':scope > .swiper-pagination') } : false;

		const swiper = new SwiperLib(el, params);
		onInit?.(swiper);

		return () => swiper.destroy(true, false);
	}, []);

	return <div ref={ref} className={`swiper ${className}`} style={style}>
		<div className='swiper-wrapper'>{children}</div>

		{pagination && <div className='swiper-pagination'></div>}

		{true === navigation && <>
			<div className='swiper-button-prev'></div>
			<div className='swiper-button-next'></div>
		</>}
	</div>;
};

/**
 * @param {object}         props
 * @param {string}         props.className  - Classes added to the slider container.
 * @param {object}         props.style      - Inline style of the slider container.
 * @param {object}         props.options    - Swiper options (plain values only).
 * @param {boolean|object} props.navigation - true renders Swiper's arrows; { prevRef, nextRef } uses your own buttons.
 * @param {object|false}   props.pagination - Swiper pagination options, or false.
 * @param {Function}       props.onInit     - Called with the Swiper instance once it is running.
 */
const SwiperBox = props => {
	const { options, navigation, pagination, children } = props;

	const key = JSON.stringify([
		options,
		pagination,
		true === navigation ? 'arrows' : !!navigation,
		Children.map(children, child => child?.key)
	]);

	return <SwiperRun key={key} {...props} />;
};
export default SwiperBox;

export const SwiperSlide = ({ className = '', children }) => <div className={`swiper-slide ${className}`.trim()}>{children}</div>;
