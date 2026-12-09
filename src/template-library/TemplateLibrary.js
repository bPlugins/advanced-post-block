import { __ } from '@wordpress/i18n';

import BPLTemplateLibrary from '../../../bpl-tools/TemplateLibrary';

import { pluginIcon } from '../utils/icons';
import { prefix, pricingUrl } from '../utils/data';

/**
 * Plugin-specific TemplateLibrary wrapper for Advanced Post Block
 * Provides all plugin-specific configuration and translations
 */
const TemplateLibrary = () => {
	const nonce = apbtemplatenonce;
	// Printed by PHP: whether an administrator has connected the library, and whether this user may
	const { granted = false, canGrant = false } = 'undefined' !== typeof apbtemplateconsent ? apbtemplateconsent : {};

	return <BPLTemplateLibrary
		prefix={prefix}
		logo={pluginIcon}
		buttonLabel={__('Template Library', 'advanced-post-block')}
		modalTitle={__('Templates Library', 'advanced-post-block')}

		types={['patterns']}

		pricingUrl={pricingUrl}

		ajaxActionMain='apb_templates_main'
		ajaxActionTemplates='apb_templates'
		ajaxActionImport='apb_template_import'
		ajaxActionCounts='apb_template_counts'

		// The import request reports the template's ID only; the template is inserted from the copy in the editor
		sendContent={false}

		nonce={nonce}

		// Nothing is requested from the template server until the library is connected
		consent={{
			granted,
			canGrant,
			ajaxAction: 'apb_template_consent',
			host: 'templates.bplugins.com',
			termsUrl: 'https://bplugins.com/terms-of-service/',
			privacyUrl: 'https://bplugins.com/privacy-policy/'
		}}
	/>;
};
export default TemplateLibrary;
