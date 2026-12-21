/**
 * Loading spinner for the front end. The block's own, so the page doesn't load wp-components
 * (and its styles) for every visitor just to show this.
 *
 * @param {Object} props
 * @param {number} [props.size] - Width and height in pixels.
 */
const Spinner = ({ size = 18 }) => <svg className='apbSpinner' width={size} height={size} viewBox='0 0 100 100' aria-hidden='true' focusable='false'>
	<circle cx='50' cy='50' r='40' fill='none' stroke='currentColor' strokeOpacity='0.25' strokeWidth='12' />
	<path d='M50 10a40 40 0 0 1 40 40' fill='none' stroke='currentColor' strokeWidth='12' strokeLinecap='round' />
</svg>;

export default Spinner;
