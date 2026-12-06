import { __ } from '@wordpress/i18n';

import { Typography as BTypography } from '../../../../bpl-tools/Components';
import { isGoogleFontsOn } from '../../utils/functions';

// While Google Fonts are off, the control explains that instead of offering its "Load Google Font" toggle.
const Typography = props => <BTypography
	{...props}
	googleFontsNote={isGoogleFontsOn() ? '' : __('Google Fonts are off on this site, so this font shows only if the theme or the visitor\'s device has it. An administrator can turn Google Fonts on in Advanced Posts > Help & Demos > Settings.', 'advanced-post-block')}
/>;
export default Typography;
