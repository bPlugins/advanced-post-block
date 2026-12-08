import { __ } from '@wordpress/i18n';
import { PanelBody } from '@wordpress/components';

// From their own files, not the ProControls barrel, which would bundle every Pro control's styles.
import PremiumBadge from '../../../../../../../bpl-tools/ProControls/PremiumPanel/PremiumBadge';
import PremiumPanel from '../../../../../../../bpl-tools/ProControls/PremiumPanel';

import { pricingUrl } from '../../../../../utils/data';

const NewsTickerOptions = () => {
	return <PanelBody className='bPlPanelBody apbNewsTickerOptions' title={<>
		{__('News Ticker Options', 'advanced-post-block')}
		<PremiumBadge />
	</>} initialOpen={false}>
		<PremiumPanel title={__('News Ticker Options', 'advanced-post-block')} description={__('News ticker themes, types, directions, animations and custom configuration are available in the Premium version.', 'advanced-post-block')} pricingUrl={pricingUrl} />
	</PanelBody>
}
export default NewsTickerOptions;
