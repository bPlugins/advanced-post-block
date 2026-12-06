import { tickerConfig } from '../../../../utils/configs';

/**
 * The gap between ticker items. Each item carries it as bottom padding, so Easy Ticker counts it
 * in both the box height and the scroll distance. The last visible item has none, so the box is
 * exactly as tall as the visible items plus the gaps between them.
 */
const Ticker = ({ attributes, mainSl, prefix }) => {
	const { layout, rowGap } = attributes;

	if ('ticker' !== layout) {
		return '';
	}

	const gap = Math.max(0, Number(rowGap) || 0);
	const { height, visible } = tickerConfig(attributes);
	const itemSl = `${mainSl} .${prefix}TickerItem`;

	let lastSl = '';
	if ('auto' === height) {
		const count = parseInt(visible, 10) || 0;
		lastSl = count > 0 ? `${itemSl}:nth-child(${count})` : `${itemSl}:last-child`;
	}

	return `
		${itemSl}{
			padding-bottom: ${gap}px;
		}
		${itemSl} > *{
			margin: 0;
		}
		${lastSl ? `${lastSl}{ padding-bottom: 0; }` : ''}
	`;
}
export default Ticker;
