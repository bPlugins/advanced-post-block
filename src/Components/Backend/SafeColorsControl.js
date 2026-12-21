import { ColorsControl } from '../../../../bpl-tools/Components';
import { sanitizeCSSValue } from '../../../../bpl-tools/utils/common';

// The ColorsControl properties that are printed as a colour, a background or a gradient.
const cssKeys = ['color', 'bg', 'gradient'];

/**
 * The colours a ColorsControl shows: every colour, background and gradient goes through
 * sanitizeCSSValue(). ColorsControl prints its swatches as style="background: <value>", so a
 * saved value such as url(https://…) would make the browser load it as soon as the panel
 * opens. A rejected value shows as empty, which is the default or fallback swatch.
 *
 * @param {Object} value { color, bgType, bg, gradient }
 * @returns {Object}
 */
export const safeColors = value => {
	if (!value || 'object' !== typeof value) {
		return value;
	}

	const shown = { ...value };

	cssKeys.forEach(key => {
		if (undefined !== shown[key] && null !== shown[key]) {
			shown[key] = sanitizeCSSValue(shown[key]);
		}
	});

	return shown;
}

/**
 * ColorsControl from bpl-tools, with the value it shows cleaned by safeColors().
 * Takes the same props. ColorsControl changes one property per pick and sends it as picked,
 * so what the user picks is stored unchanged.
 */
const SafeColorsControl = ({ value, ...props }) => <ColorsControl {...props} value={safeColors(value)} />;
export default SafeColorsControl;
