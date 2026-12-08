import { __ } from '@wordpress/i18n';
import { PanelBody } from '@wordpress/components';

// From their own files, not the ProControls barrel, which would bundle every Pro control's styles.
import PremiumBadge from '../../../../../../../bpl-tools/ProControls/PremiumPanel/PremiumBadge';
import PremiumPanel from '../../../../../../../bpl-tools/ProControls/PremiumPanel';

import { pricingUrl } from '../../../../../utils/data';

const TickerOptions = () => {
	return <PanelBody className='bPlPanelBody apbTickerOptions' title={<>
		{__('Ticker Options', 'advanced-post-block')}
		<PremiumBadge />
	</>} initialOpen={false}>
		<PremiumPanel title={__('Ticker Options', 'advanced-post-block')} description={__('Ticker speed, direction, and animation style controls are available in the Premium version.', 'advanced-post-block')} pricingUrl={pricingUrl} />
	</PanelBody>
}
export default TickerOptions;
