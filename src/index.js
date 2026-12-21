import { registerBlockType, updateCategory } from '@wordpress/blocks';

import './editor.scss';
import metadata from './block.json';
import Edit from './Components/Backend/Edit';
import { __ } from '@wordpress/i18n';
import { postsIcon, pluginIcon } from './utils/icons';
import { pricingUrl } from './utils/data';
import { enableGlobalColors } from '../../bpl-tools/GlobalColors';

// The plugin's own colour palette (--apb-color-*): colour options offer it. PHP side: includes/GlobalColors.php.
enableGlobalColors({ prefix: 'apb', title: __('Advanced Post Block Colors', 'advanced-post-block'), icon: pluginIcon, upgradeUrl: pricingUrl });

// Update Block Category Icon
updateCategory('APBlock', { icon: postsIcon(20, '#146EF5') }); // Core doesn't colour category icons.

registerBlockType(metadata, {
	// Core colours the icon from foreground in the inserter and List View: no global CSS needed.
	icon: { src: postsIcon(), foreground: '#146EF5' },

	// Build in Functions
	edit: Edit,

	save: () => null
});