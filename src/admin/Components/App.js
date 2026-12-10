import { __ } from '@wordpress/i18n';
import { HashRouter as Router, Routes, Route, Navigate } from 'react-router-dom';

// The free variant: no plan flag and no Pro ad panel in this bundle (WordPress.org guideline 5)
import Welcome from '../../../../bpl-tools/Admin/Welcome/Free';
import Demos from '../../../../bpl-tools/Admin/Demos';
// The plan data is bundled (productInfo), so these pages request nothing (WordPress.org guidelines 7 and 9)
import Pricing from '../../../../bpl-tools/Admin/Pricing/Base';
import FeatureCompare from '../../../../bpl-tools/Admin/FeatureCompare/Base';
import OurPlugins from '../../../../bpl-tools/Admin/OurPlugins';
import Settings from '../../../../bpl-tools/Admin/Settings';

import Layout from './Layout';
import GoogleFontsSetting from './GoogleFontsSetting';
import ViewCounterSetting from './ViewCounterSetting';
import { demoInfo, pricingInfo, productInfo, settingsInfo, welcomeInfo } from '../utils/data';

// Plain wording instead of the bpl-tools defaults ("Ready to unlock everything?").
const featureCompareHero = { description: __('See what Advanced Post Block Pro adds to the free plugin.', 'advanced-post-block') };
const featureCompareCta = { title: __('Want the Pro features?', 'advanced-post-block') };

const App = (props) => {
	const { adminUrl } = props;

	return <Router>
		<Routes>
			<Route path='/' element={<Layout {...props} />}>
				<Route index element={<Welcome {...props} {...welcomeInfo(adminUrl)} />} />

				<Route path='welcome' element={<Welcome {...props} {...welcomeInfo(adminUrl)} />} />

				<Route path='demos' element={<Demos {...props} demoInfo={demoInfo} />} />

				<Route path='pricing' element={<Pricing pricingInfo={pricingInfo} options={{}} {...props} product={productInfo} />} />

				<Route path='feature-comparison' element={<FeatureCompare plans={['free', 'pro']} {...props} product={productInfo} hero={featureCompareHero} ctaBanner={featureCompareCta} />} />

				<Route path='settings' element={<Settings {...props} {...settingsInfo}>
					<GoogleFontsSetting {...props} />
					<ViewCounterSetting {...props} />
				</Settings>} />

				<Route path='our-plugins' element={<OurPlugins {...props} />} />

				<Route path='*' element={<Navigate to='/welcome' replace />} />
			</Route>
		</Routes>
	</Router>
}
export default App;