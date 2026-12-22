import { subscribe } from '@wordpress/data';
import domReady from '@wordpress/dom-ready';
import { createRoot } from 'react-dom/client';

import './style.scss';
import TemplateLibrary from './TemplateLibrary';

// The editor has no slot for a button in the header's left part (plugins get the ⋮ menu and
// pinned sidebar icons). The button goes right after the document tools, not inside them: the
// tools are a role="toolbar" whose every control must be a ToolbarItem, so a plain button inside
// makes WordPress warn "Using custom components as toolbar controls is deprecated".
const TOOLBAR = '.editor-document-tools, .edit-post-header-toolbar';

const mountTemplateLibrary = () => {
	const templateLibraryWrap = document.createElement('div');
	templateLibraryWrap.classList.add('apbTemplateLibrary');
	createRoot(templateLibraryWrap).render(<TemplateLibrary />);

	// The header can re-render (fullscreen, distraction free mode), so put the button back when it
	// is gone. The check is cheap while it stays in place.
	subscribe(() => {
		if (templateLibraryWrap.isConnected) {
			return;
		}
		setTimeout(() => {
			const toolbar = document.querySelector(TOOLBAR);
			if (toolbar && !templateLibraryWrap.isConnected) {
				toolbar.after(templateLibraryWrap);
			}
		}, 1);
	});
};
domReady(mountTemplateLibrary);
