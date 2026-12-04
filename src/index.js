import { registerBlockType, updateCategory } from '@wordpress/blocks';

import './editor.scss';
import metadata from './block.json';
import Edit from './Components/Backend/Edit';
import { __ } from '@wordpress/i18n';
import { postsIcon, pluginIcon } from './utils/icons';
import { pricingUrl } from './utils/data';
import { enableGlobalColors } from '../../bpl-tools/GlobalColors';

// Colour options offer the site palette; Pro unlocks ready-made palettes and custom colours (decided in PHP).
// The plugin's own colour palette (--apb-color-*); PHP side: includes/GlobalColors.php.
enableGlobalColors({ prefix: 'apb', title: __('Advanced Post Block Colors', 'advanced-post-block'), icon: pluginIcon, upgradeUrl: pricingUrl });

// Update Block Category Icon
updateCategory('APBlock', { icon: postsIcon(20) });

registerBlockType(metadata, {
	icon: postsIcon(),

	// Build in Functions
	edit: Edit,

	save: () => null
});