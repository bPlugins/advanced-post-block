import { __ } from '@wordpress/i18n';

import { gridIcon, masonryIcon, sliderIcon, tickerIcon } from '../../utils/icons';
import { gutenbergTabIcon, templateTabIcon, shortcodeTabIcon, pageBuilderTabIcon, postSectionDemoIcon, allPostsDemoIcon } from './icons';

// Bundled with the plugin, so the dashboard loads no image from another server
import logo from '../../assets/image/icon.png';
import thumbnail from '../../assets/image/thumbnail.webp';

const slug = 'advanced-post-block';

export const dashboardInfo = (info) => {
	const {
		version,
		adminUrl = '',
		deleteDataOnUninstall = false,
		uninstallNonce = '',
		googleFonts = false,
		googleFontsNonce = '',
		viewCounter = false,
		viewCounterNonce = '',
		currentUser = null
	} = info;

	return {
		name: 'Advanced Post Block',
		displayName: `Advanced Post Block - ${__('Showcase Posts with Grid, List, Card Layouts and Filters', 'advanced-post-block')}`,
		description: __('Advanced Post Block is a powerful and flexible block plugin that allows you to display posts, display blog posts, and embed custom posts in a fully customizable and responsive layout.', 'advanced-post-block'),
		slug,
		version,
		adminUrl,
		currentUser,
		displayOurPlugins: true,
		media: {
			logo,
			thumbnail,
			video: 'https://www.youtube.com/watch?v=milYZrqLJsE',
			isYoutube: true
		},
		pages: {
			org: `https://wordpress.org/plugins/${slug}/`,
			// landing: `https://bplugins.com/products/${slug}/`,
			docs: `https://bplugins.com/docs/${slug}/`,
			pricing: `https://bplugins.com/products/${slug}/pricing/`,
			featureRequest: `https://bplugins.com/products/${slug}/roadmap-and-ideas/`
		},
		freemius: {
			product_id: 14262,
			plan_id: 23856,
			public_key: 'pk_87f141adce326dfb96ba4e12d8a36'
		},
		deleteDataOnUninstall,
		uninstallNonce,
		googleFonts,
		googleFontsNonce,
		viewCounter,
		viewCounterNonce,
		startButton: {
			label: __('Start Now', 'advanced-post-block'),
			url: `${adminUrl}post-new.php?post_type=apb`
		}
	}
}

export const welcomeInfo = (adminUrl) => ({
	keywords: [__('Grid', 'advanced-post-block'), __('Masonry', 'advanced-post-block'), __('Slider', 'advanced-post-block'), __('Ticker', 'advanced-post-block'), __('News Ticker', 'advanced-post-block'), __('Accordion', 'advanced-post-block'), __('Magazine 1', 'advanced-post-block'), __('Magazine 2', 'advanced-post-block')],
	keywordsLabel: __('Layouts', 'advanced-post-block'),
	gettingStarted: {
		tabs: [
			{
				key: 'gutenberg',
				label: 'Gutenberg',
				icon: gutenbergTabIcon,
				steps: [
					{
						num: 1,
						title: __('Add the APB Block', 'advanced-post-block'),
						body: __('Open the block editor on any post or page. Click the <strong>+</strong> icon in the top-left corner or type <strong>/Advanced Posts</strong> to find and insert the Advanced Posts block.', 'advanced-post-block'),
						link: { url: `${adminUrl}post-new.php`, label: __('Open Editor', 'advanced-post-block') }
					},
					{
						num: 2,
						title: __('Choose a Layout', 'advanced-post-block'),
						body: __('Select the layout from - <strong>Grid</strong>, <strong>Masonry</strong>, <strong>Slider</strong>, <strong>Ticker</strong>, <strong>News Ticker</strong>, <strong>Accordion</strong>, <strong>Magazine 1</strong>, or <strong>Magazine 2</strong>. Switching layouts is non-destructive; your query settings are preserved.', 'advanced-post-block')
					},
					{
						num: 3,
						title: __('Configure the Posts Query', 'advanced-post-block'),
						body: __('In the <strong>Posts Query</strong> panel, filter by categories, tags, or authors, skip posts with <strong>Post Offset</strong>, target exact posts with <strong>Include/Exclude Posts</strong>, and control the number and order of posts. Then pick a <strong>Load More / Pagination</strong> type to split long lists across pages.', 'advanced-post-block')
					},
					{
						num: 4,
						title: __('Style Elements & Publish', 'advanced-post-block'),
						body: __('Use the <strong>Elements</strong> tab to show or hide the image, title, meta, excerpt and Read More and to reorder the title, meta and excerpt, then the <strong>Style</strong> tab to set colors, typography, borders, and hover effects. Publish when ready.', 'advanced-post-block')
					}
				]
			},
			{
				key: 'template',
				label: __('Template Library', 'advanced-post-block'),
				icon: templateTabIcon,
				steps: [
					{
						num: 1,
						title: __('Open the Template Library', 'advanced-post-block'),
						body: __('In the block editor, click the <strong>Template Library</strong> button in the top toolbar (next to the block inserter) to open the templates modal.', 'advanced-post-block'),
						link: { url: `${adminUrl}post-new.php`, label: __('Open Editor', 'advanced-post-block') }
					},
					{
						num: 2,
						title: __('Browse & Filter Templates', 'advanced-post-block'),
						body: __('Switch between the <strong>Patterns</strong> and <strong>Favorites</strong> tabs, then narrow the gallery by access (<strong>All</strong>, <strong>Free</strong>, <strong>Pro</strong>), by category (Grid, List, Magazine, Masonry, Overlay), or search templates by name.', 'advanced-post-block')
					},
					{
						num: 3,
						title: __('Preview & Save Favorites', 'advanced-post-block'),
						body: __('Click the <strong>eye</strong> icon on a template to open its live demo in a new tab, or the <strong>heart</strong> icon to save it - favorites stay one click away under the <strong>Favorites</strong> tab.', 'advanced-post-block')
					},
					{
						num: 4,
						title: __('Import & Customize', 'advanced-post-block'),
						body: __('Hit <strong>+ Import</strong> and the template is inserted right into your content as editable blocks - then tweak the query, elements, and styles as usual. Pro templates show <strong>Get Access</strong>: they are part of the Pro plugin.', 'advanced-post-block')
					}
				]
			},
			{
				key: 'shortcode',
				label: __('ShortCode', 'advanced-post-block'),
				icon: shortcodeTabIcon,
				steps: [
					{
						num: 1,
						title: __('Open ShortCode Generator', 'advanced-post-block'),
						body: __('Go to <strong>Advanced Posts &rsaquo; ShortCode Generator</strong> in your WordPress admin and click <strong>Add New ShortCode</strong>.', 'advanced-post-block'),
						link: { url: `${adminUrl}edit.php?post_type=apb`, label: __('ShortCode Generator', 'advanced-post-block') }
					},
					{
						num: 2,
						title: __('Configure the Block', 'advanced-post-block'),
						body: __('In the block editor, use the sidebar to choose your layout, set the Posts Query filters (post type, categories, tags, order), and adjust Elements and Style settings.', 'advanced-post-block')
					},
					{
						num: 3,
						title: __('Publish & Copy the Shortcode', 'advanced-post-block'),
						body: __('Publish the post. Return to the ShortCode Generator list - the shortcode <code>[apb id=POST_ID]</code> is shown in the list table. Click it to copy to clipboard.', 'advanced-post-block')
					},
					{
						num: 4,
						title: __('Paste Anywhere', 'advanced-post-block'),
						body: __('Paste the copied shortcode (e.g. <code>[apb id=123]</code>) into any post, page, widget area, or block using the <strong>Shortcode</strong> block.', 'advanced-post-block')
					}
				]
			},
			{
				key: 'pageBuilder',
				label: __('Page Builder', 'advanced-post-block'),
				icon: pageBuilderTabIcon,
				steps: [
					{
						num: 1,
						title: __('Create a ShortCode', 'advanced-post-block'),
						body: __('Go to <strong>Advanced Posts &rsaquo; ShortCode Generator</strong>, click <strong>Add New ShortCode</strong>, configure your layout and query, then publish. Note the shortcode from the list table.', 'advanced-post-block'),
						link: { url: `${adminUrl}edit.php?post_type=apb`, label: __('ShortCode Generator', 'advanced-post-block') }
					},
					{
						num: 2,
						title: __('Add a Shortcode Widget', 'advanced-post-block'),
						body: __('Add the Page Builder <strong>Shortcode</strong> widget to your page and insert to the page.', 'advanced-post-block')
					},
					{
						num: 3,
						title: __('Enter & Preview', 'advanced-post-block'),
						body: __('Type <code>[apb id=YOUR_ID]</code> into the widget\'s Shortcode field (replace <em>YOUR_ID</em> with your actual post ID) and click <strong>Preview</strong> to see the posts rendered live.', 'advanced-post-block')
					}
				]
			}
		]
	},
	changelogs: [
		{
			version: '2.7.1 - 24 Dec 2026',
			type: 'fix',
			list: [
				'<strong>Fix:</strong> The opt-in screen opens only after the first activation, and a skipped opt-in stays skipped.',
				'<strong>Fix:</strong> Sites updating from 2.6.0 keep their opt-in answer.',
				'<strong>Fix:</strong> <strong>Excerpt From: Content</strong> leaves out shortcodes and dynamic blocks, and excerpts respect plugins that hide post text from visitors.',
				'<strong>Fix:</strong> <strong>Delete data on uninstall</strong> now also works with WP-CLI and removes the view counter\'s temporary data.',
				'<strong>Fix:</strong> The block works in the Widgets editor and Elementor\'s editor, the Our Plugins tab works on WordPress 6.5, a page number picked in Pagination no longer carries over to other pages, and the comments link no longer has a double slash.',
				'<strong>Security:</strong> Sanitized the Load More, pagination and filter queries, colour values, and inline styles in post content. The Template Library leaves out templates with blocks it does not know. Post data leaves out private taxonomies, the editor\'s post preview ignores malformed filters, and password-protected posts are counted only after the password is entered.',
				'<strong>Security:</strong> Blocks load posts only from the site\'s own REST address (a hand-made copy of the block can no longer change it or load outside styles), post links and images accept only http(s) addresses, SVG icons and Template Library block settings are checked more strictly, and posts per page is capped at 36 (All posts at 500).',
				'<strong>Improvement:</strong> The first page of posts loads with the page, post images load at the size they are shown and lazily below the first row, front-end class names start with apb (the old names are still printed for now), the block no longer changes the editor or other blocks, the front end no longer loads wp-components or wp-api, and button groups in the settings use the current WordPress toggle control.',
				'<strong>Removed:</strong> The "Pro is active" notice and unused CSS.',
				'<strong>Update:</strong> React Router 7.18.8, Immer 11.2.26 and react-responsive-masonry 2.9.1.'
			]
		},
		{
			version: '2.7.0 - 10 Dec 2026',
			type: 'security',
			list: [
				'<strong>Privacy:</strong> Nothing is loaded from other servers until you allow it. The Template Library connects only after you click <strong>Connect</strong>, Google Fonts are off by default, the dashboard\'s logo and images are bundled, demos and the tutorial video open in a new tab, and the Pricing and Feature Comparison pages use plan data bundled with the plugin.',
				'<strong>Privacy:</strong> Counting post views is now a setting, off on new sites. It sets no cookies and follows the WP Consent API.',
				'<strong>Security:</strong> Hardened the view counter, the <code>[apb]</code> shortcode, post requests, Template Library favorites and imports, style values, the title tag, image borders and the filter\'s database query.',
				'<strong>Security:</strong> Freemius requests check the server\'s TLS certificate.',
				'<strong>New:</strong> Ticker Options: Choose the direction, a slow, medium, or fast speed, how many posts show at once, and pause on hover.',
				'<strong>New:</strong> News Ticker Options: Set your own label, up or down, how long each post stays, and pause on hover.',
				'<strong>New:</strong> Meta Data: Show the post\'s tags in the meta row.',
				'<strong>New:</strong> The Frontend Filter can show a category filter and a tag filter together.',
				'<strong>Improvement:</strong> Swiper 14.5, react-responsive-masonry 2.9 and jQuery Easy Ticker 3.5 load only on pages that use them, so other pages load about 140 KB less.',
				'<strong>Improvement:</strong> Template Library: Pro templates show a blue <strong>Get Access</strong> button.',
				'<strong>Improvement:</strong> Pro features (ready-made palettes, the license screen, Pro ads and Pro block settings) are no longer part of the free plugin, and the Black Friday notice is removed.',
				'<strong>Improvement:</strong> Usage tracking uses the Freemius SDK 2.13.5. The opt-in screen shows only right after activation, without a notice on every admin screen.',
				'<strong>Improvement:</strong> The Advanced Posts menu sits below the core content menus, admin scripts load only where they are needed, and the download is smaller.',
				'<strong>Improvement:</strong> Our Plugins: The list and icons are bundled with the plugin, so the page loads nothing from WordPress.org, and the cards open WordPress\'s own install and Plugins screens. The plugin no longer installs or activates other plugins itself.',
				'<strong>Fix:</strong> Slider: The arrows no longer show twice, and posts are no longer cut off.',
				'<strong>Fix:</strong> Badge typography is saved, uninstalling keeps the data Pro uses (even while Pro is inactive), the loading placeholder no longer causes a PHP warning, and the layout libraries load even when another plugin registers <code>easyTicker</code>.',
				'<strong>Update:</strong> React Router 7.18.7 and Immer 11.2.14.'
			]
		},
		{
			version: '2.6.0 - 2 Dec 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> Plugin Colors: Set eight colors in the new <strong>Advanced Post Block Colors</strong> panel (Primary, Secondary, On Primary, Heading, Text, Muted, Surface, and Border), and every block color you have not changed follows them. Color pickers get a <strong>Palette</strong> tab. Existing blocks keep their colors until you click <strong>Save colors</strong>.',
				'<strong>New:</strong> Frontend Filter: Let visitors filter the posts by category or tag without reloading the page, with an "All" choice, a label, hide empty terms, chosen terms only, a result count, a Clear button, and custom "no results" text. Filter requests are signed, so visitors can only change what the filter offers. Not available in the Ticker and News Ticker layouts.',
				'<strong>New:</strong> Frontend Filter Styling: Colors for the normal, hover, and active choices, the active border, the label, the result count, and the Clear button, plus border, padding, and spacing.',
				'<strong>New:</strong> Date Range: Show only posts from <strong>Any Time</strong>, <strong>In the Last…</strong> days, weeks, months, or years, or a <strong>Custom Range</strong>.',
				'<strong>New:</strong> Post Badges: <strong>Featured</strong> on sticky posts and <strong>New</strong> on recent posts, on the image or above the title, with your own labels, number of days, colors, typography, padding, radius, and position.',
				'<strong>New:</strong> Pagination: <strong>Limit Number of Pages</strong> caps how many pages visitors can go through.',
				'<strong>New:</strong> Category Badge Typography: Give the category badge its own typography. Until you do, it uses the meta typography.',
				'<strong>Improvement:</strong> Include Posts and Exclude Posts: Search posts by title or pick them from a list. Chosen posts show their titles, and typing IDs still works.',
				'<strong>Improvement:</strong> Exclude Current Post (Pro) now works in the editor preview too.',
				'<strong>Fix:</strong> Clicking a post link in the editor preview a second time no longer crashes the editor.'
			]
		},
		{
			version: '2.5.3 - 17 Nov 2026',
			type: 'new',
			list: [
				'<strong>Improvement:</strong> Fix minor issues.'
			]
		},
		{
			version: '2.5.2 - 26 Oct 2026',
			type: 'security',
			list: [
				'<strong>Security:</strong> Read More Icon: Custom SVG icons are now sanitized on the server and again in the browser before they are rendered. Scripts, animation triggers, and event handler attributes are removed, closing a stored XSS that a Contributor could trigger from a post (reported by Patchstack).',
				'<strong>Security:</strong> Accordion Layout: The custom Up/Down indicator icons go through the same SVG sanitization.',
				'<strong>Security:</strong> Block Output: Block settings embedded in the front-end markup are now hex-encoded, so saved HTML entities can no longer turn back into live markup in the browser.',
				'<strong>Fix:</strong> Admin Dashboard: Quick links (Open Editor, ShortCode Generator) no longer contain a double slash and now open the correct admin screens.',
				'<strong>Fix:</strong> Admin Dashboard: The dashboard script no longer throws an error when the Freemius opt-in screen is shown in its place.'
			]
		},
		{
			version: '2.5.1 - 4 Oct 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> Template Library: Imports and favorites now help rank the most popular templates - only reported when you allow usage tracking.',
				'<strong>Update:</strong> Translations: The admin dashboard, block settings, and front-end labels (view counts, comment links, ticker navigation) are now fully translatable.',
				'<strong>Fix:</strong> Slider: The Autoplay Delay labels used the wrong text domain and could not be translated.'
			]
		},
		{
			version: '2.5.0 - 6 Sep 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> Magazine 2 Layout: A full-width hero post above a responsive grid of the remaining posts, with its own <strong>Magazine Grid Layout</strong> selector, column and gap controls, and a responsive hero min-height.',
				'<strong>New:</strong> Load More Button: A third Load More type that appends the next posts in place, with a custom button label and a loading state.',
				'<strong>New:</strong> Exclude Sticky Posts: Completely remove sticky posts from any query.',
				'<strong>New:</strong> Meta Author Link: Link the author name to their author archive.',
				'<strong>New:</strong> Meta Date as Time Ago: Show the post date as "3 days ago" instead of a fixed date.',
				'<strong>New:</strong> Meta Reading Time: Show the estimated reading time in the meta row, with a custom label.',
				'<strong>New:</strong> Post View Count: Display tracked post views in the meta row.',
				'<strong>New:</strong> Category Badge Spacing: Padding and border radius controls for the on-image category badge.',
				'<strong>New:</strong> Meta Separator Color: Give the separator character between meta items its own color.',
				'<strong>New:</strong> Image Grayscale: Apply a grayscale filter to the feature image, on normal state and on hover.'
			]
		},
		{
			version: '2.4.0 - 18 Aug 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> Magazine 1 Layout: The hero-plus-sidebar magazine layout is now free - pair a large featured post with a scrollable list of secondary posts, with its own sidebar list layout and responsive hero min-height.',
				'<strong>New:</strong> Overlay Half Content Sub Layout: Text sits over the bottom half of the image behind a soft gradient.',
				'<strong>New:</strong> Load More / Pagination: Numbered <strong>Pagination</strong> and prev/next <strong>Navigation</strong> - with custom labels, alignment, colors, active/hover colors, padding, spacing, and back-to-top on page change.',
				'<strong>New:</strong> Query Controls: Select <strong>Pages</strong> as a post source, filter posts by <strong>Tags</strong>, skip posts with <strong>Post Offset</strong>, and target exact posts with <strong>Include Posts</strong> and <strong>Exclude Posts</strong>.',
				'<strong>New:</strong> Element Sorting: Drag and drop to reorder the title, meta data, and excerpt inside each post.',
				'<strong>New:</strong> Feature Image: Pick any registered <strong>image size</strong>, set a <strong>fallback image</strong> for posts without a thumbnail, and animate the corner radius on hover.',
				'<strong>New:</strong> Title Limit: Trim titles by word or character count.',
				'<strong>New:</strong> Meta Separator: Add a custom character between meta data items.'
			]
		},
		{
			version: '2.3.0 - 30 Jul 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> Accordion Layout: Added a new collapsible Accordion layout to display posts as expandable panels - great for FAQs, docs, and long-form lists. Includes <strong>Classic</strong> and <strong>Card Stack</strong> themes, single open mode, expand-icon controls, and full styling.'
			]
		},
		{
			version: '2.2.2 - 22 Jul 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> Template Library: Browse and import professionally designed post layouts with one click using the new <strong>Template Library</strong> button in the editor toolbar - complete with search, filters, and live preview.'
			]
		},
		{
			version: '2.2.1 - 25 Jun 2026',
			type: 'update',
			list: [
				'<strong>Update:</strong> Admin Dashboard: Improved UI with better feature organization.'
			]
		},
		{
			version: '2.2.0 - 06 May 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> Advanced Image Controls: Added custom width, height, lazy loading (Pro), and default placeholders. Plus, new grayscale effects, precision border/radius controls, and smooth zoom/scale hover animations (Scale Up in Pro).',
				'<strong>New:</strong> Post Title Customization: Choose SEO title tags, set word or character limits (ellipsis in Pro), and customize text alignment and hover colors for a professional look.',
				'<strong>New:</strong> Refined Metadata & Badges: Separators (including colors), plus gaps and alignment (Pro). Added "Time Ago" formats, View Count tracking (custom icon in Pro), hover colors for meta elements, and more category badge positions (Pro).',
				'<strong>New:</strong> Interactive Container Design: Elevate your blocks with shadow effects, hover borders, and interactive hover shadows for containers, plus hover background support for content areas.',
				'<strong>New:</strong> SEO-Ready Content (Pro): Pull excerpts directly from Yoast SEO, Rank Math, or AIOSEO meta descriptions. Added custom hover color support for excerpts to match your design.',
				'<strong>New:</strong> Engaging "Read More" Buttons: Arrow icons and hover animations (more icons, icon gap, placement and the pulse animation in Pro).'
			]
		},
		{
			version: '2.1.0 - 07 Apr 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> News Ticker Layout: Added a new professional news ticker layout (Free).',
				'<strong>New:</strong> News Ticker Options: Enhanced News Ticker with direction and speed (free since 2.7.0) and animation controls (Pro).',
				'<strong>New:</strong> Magazine Layouts: Introduced Magazine 1 and Magazine 2 layouts for editorial-style post displays (Pro at the time; free since 2.4.0).',
				'<strong>New:</strong> Magazine Min Height: Added a responsive minimum height setting for the magazine hero post (Pro at the time; free since 2.4.0).'
			]
		},
		{
			version: '2.0.8 - 14 Mar 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> List - Left Even Odd Sub-Layout: Added a new alternating left-aligned list layout for visually distinct even/odd post rows (Pro).',
				'<strong>New:</strong> List - Right Even Odd Sub-Layout: Added a new alternating right-aligned list layout for visually distinct even/odd post rows (Pro).',
				'<strong>Fix:</strong> Fixed the issue of posts not loading in the frontend.'
			]
		},
		{
			version: '2.0.7 - 12 Mar 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> Query Preset: Introduced a query preset option to select from predefined query configurations, making it easier to set up common post queries (Pro).',
				'<strong>New:</strong> Taxonomy Relation: Added a new setting to select the relation (AND/OR) between different taxonomy filters, providing more advanced control over the post query.',
				'<strong>New:</strong> Search Query: Introduced a search field in the block settings to filter posts by a specific search term, allowing for more precise content display (Pro).',
				'<strong>New:</strong> Author Filter: Added the ability to filter posts by specific authors, allowing for more personalized content curation.',
				'<strong>New:</strong> Exclude Sticky Posts: Introduced an option to exclude sticky posts from the query, providing better control over post visibility.',
				'<strong>New:</strong> Post View Tracking: Introduced post view tracking to show view counts in the post meta (sorting by popularity in Pro).',
				'<strong>Update:</strong> AJAX Post Fetching: Implemented AJAX-based post fetching in the editor/backend for a more reliable and faster loading experience.',
				'<strong>Fix:</strong> Security Hardening: Enhanced security by restricting license access, improving XSS protection, and enforcing strict type casting for query parameters.'
			]
		},
		{
			version: '2.0.6 - 28 Feb 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> Added a Layout Selector for new blocks to improve the initial setup experience.',
				'<strong>New:</strong> Added helpful descriptions and tooltips to various complex settings in the block sidebar.',
				'<strong>Fix:</strong> Critical performance issue resolved in the editor by refactoring data-fetching logic to significantly reduce store calls and prevent infinite loops.',
				'<strong>Update:</strong> Optimized data retrieval for authors, taxonomies, and comments to improve overall editor responsiveness.',
				'<strong>Fix:</strong> Improved fallback Grid layout display to ensure blocks render correctly even if initial configuration is missing.'
			]
		},
		{
			version: '2.0.5 - 22 Feb 2026',
			type: 'update',
			list: [
				'<strong>New:</strong> ShortCode feature for free users - Easy shortcode support for displaying posts anywhere on your site.',
				'<strong>Update:</strong> Admin Dashboard - Improved UI with better navigation and clearer feature organization.',
				'<strong>Fix:</strong> Critical performance improvements and bug fixes.'
			]
		},
		{
			version: '2.0.4 - 22 Jan 2026',
			type: 'new',
			list: [
				'<strong>New:</strong> Infinite Scroll - Auto-load posts as users scroll down (Pro).',
				'<strong>New:</strong> Navigation Pagination - Add next/previous buttons for manual browsing.',
				'<strong>New:</strong> Load More Button - On-demand post loading with a clickable button.'
			]
		},
		{
			version: '2.0.3 - 11 Dec 2025',
			type: 'update',
			list: [
				'<strong>Fix:</strong> Remove unwanted data from posts query'
			]
		},
		{
			version: '2.0.2 - 03 Dec 2025',
			type: 'new',
			list: [
				'<strong>Fix:</strong> Offset query issue',
				'<strong>New:</strong> More options in Order by Query.'
			]
		},
		{
			version: '2.0.1 - 01 Sep 2025',
			type: 'update',
			list: [
				'<strong>Update:</strong> Custom Post type label',
				'<strong>New:</strong> Additional class for pagination page numbers'
			]
		},
		{
			version: '2.0.0 - 20 Aug 2025',
			type: 'fix',
			list: [
				'<strong>Fix:</strong> Post Type Issues',
				'<strong>Update:</strong> SDK',
				'<strong>Update:</strong> UI redesign',
				'<strong>New:</strong> Admin Dashboard'
			]
		},
		{
			version: '1.16.1 - 3 Jul 2025',
			type: 'fix',
			list: [
				'<strong>Fix:</strong> Pagination issue'
			]
		},
		{
			version: '1.16.0 - 18 Jun 2025',
			type: 'fix',
			list: [
				'<strong>Update:</strong> Upgrade Page',
				'<strong>Fix:</strong> A license issue for other users (Pro)',
				'<strong>Update:</strong> SDK'
			]
		}
	],
	changelogsLimit: 6,
	changelogsReadMoreLabel: __('View More Changelogs', 'advanced-post-block'),
})

export const demoInfo = {
	allInOneLabel: __('See All Demos', 'advanced-post-block'),
	allInOneLink: 'https://apb.bplugins.com/all-demos-in-one-place/',
	// Each demo opens on the demo site in a new tab (bpl-tools Demos); the dashboard itself loads nothing from it.
	demos: [
		{
			icon: gridIcon,
			title: __('Grid', 'advanced-post-block'),
			children: [
				{
					title: __('Retro Print Teal', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/retro-print-teal/'
				},
				{
					title: __('Willow Journal', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/willow-journal/'
				},
				{
					title: __('Sable Folio', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/sable-folio/'
				},
				{
					title: __('Solstice Review', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/solstice-review/'
				},
				{
					title: __('Slate Ledger', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/slate-ledger/'
				},
				{
					title: __('Lumen Review', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/lumen-review/'
				},
				{
					title: __('Vellum Folio', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/vellum-folio/'
				},
				{
					title: __('Meridian Journal Gallery', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/meridian-journal-gallery/'
				},
				{
					title: __('Slate Stand Gallery', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/slate-stand-gallery/'
				},
				{
					title: __('Slate Edition', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/slate-edition/'
				},
				{
					title: __('Meridian Edition', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/meridian-edition/'
				},
				{
					title: __('Vellum Ledger', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/vellum-ledger/'
				},
				{
					title: __('Obsidian Review', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/obsidian-review/'
				},
				{
					title: __('Obsidian Journal', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/obsidian-journal/'
				},
				{
					title: __('Obsidian Press', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/obsidian-press/'
				},
				{
					title: __('Meridian Daily', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/meridian-daily/'
				},
				{
					title: __('Aurora Daily', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/aurora-daily/'
				},
				{
					title: __('Vista Daily', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/vista-daily/'
				},
				{
					title: __('Compact Cyber Neon', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/compact-cyber-neon/'
				},
				{
					title: __('Compact Neo Brutal', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/compact-neo-brutal/'
				},
				{
					title: __('Compact Elite Clean', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/compact-elite-clean/'
				},
				{
					title: __('Minimal Cyber Neon', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/minimal-cyber-neon/'
				},
				{
					title: __('Minimal Neo Brutal', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/minimal-neo-brutal/'
				},
				{
					title: __('Minimal Elite Clean', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/minimal-elite-clean/'
				},
				{
					title: __('Default', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/grid-default-layout/',
				},
				{
					title: __('Title Meta', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/grid-title-meta-layout/'
				},
				{
					title: __('Side Image', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/grid-side-image-layout/'
				},
				{
					title: __('Overlay', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/grid-overlay-layout/'
				}
			]
		},
		{
			// Grid demos built with the List - Right Even Odd sub-layout, which is in the Pro plugin only.
			title: __('Grid - Even Odd List (Pro)', 'advanced-post-block'),
			children: [
				{
					title: __('Strata Daily', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/strata-daily/'
				},
				{
					title: __('Meridian Ledger', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/meridian-ledger/'
				}
			]
		},
		{
			title: __('Grid 1 (Pro)', 'advanced-post-block'),
			children: [
				{
					title: __('Basalt Press', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/basalt-press/'
				},
				{
					title: __('Lumen Folio', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/lumen-folio/'
				}
			]
		},
		{
			icon: masonryIcon,
			title: __('Masonry', 'advanced-post-block'),
			children: [
				{
					title: __('Vista Dispatch', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/vista-dispatch/'
				},
				{
					title: __('Default', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/masonry-default-layout/'
				},
				{
					title: __('Title Meta', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/masonry-title-meta-layout/'
				},
				{
					title: __('Side Image', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/masonry-side-image-layout/'
				},
				{
					title: __('Overlay', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/masonry-overlay-layout/'
				}
			]
		},
		{
			icon: sliderIcon,
			title: __('Slider', 'advanced-post-block'),
			children: [
				{
					title: __('Side Image', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/slider-side-image-layout/'
				},
				{
					title: __('Overlay', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/slider-overlay-layout/'
				}
			]
		},
		{
			title: __('Magazine 1 with Pro styling', 'advanced-post-block'),
			children: [
				{
					title: __('Mica Gazette', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/mica-gazette/'
				},
				{
					title: __('Quartz Stand', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/quartz-stand/'
				}
			]
		},
		{
			icon: tickerIcon,
			title: __('Ticker', 'advanced-post-block'),
			children: [
				{
					title: __('Side Image', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/ticker-side-image-layout/'
				},
				{
					title: __('Overlay', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/ticker-overlay-layout/'
				}
			]
		},
		{
			icon: postSectionDemoIcon,
			title: __('Post Section', 'advanced-post-block'),
			children: [
				{
					title: __('Post Section (Design 1)', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/design-1/'
				},
				{
					title: __('Post Section (Design 2)', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/post-section-design-2/'
				},
				{
					title: __('Post Section (Design 3)', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/post-section-design-3/'
				},
				{
					title: __('Post Section (Design 4)', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/post-section-design-4/'
				},
				{
					title: __('Post Section (Design 5)', 'advanced-post-block'),
					url: 'https://apb.bplugins.com/demo/post-section-design-5/'
				}
			]
		},
		{
			icon: allPostsDemoIcon,
			title: __('All Posts', 'advanced-post-block'),
			url: 'https://apb.bplugins.com/demo/all-posts/'
		}
	]
}

export const pricingInfo = {
	logo, // Optional
	pluginId: 14262,
	planId: 23856,
	licenses: [
		1,
		3,
		null
	],
	button: {
		label: __('Buy Now ➜', 'advanced-post-block')
	},
	featured: {
		selected: 3, // choose from licenses item
	}
}

export const settingsInfo = {
	ajaxAction: 'apbSaveUninstallOption',
	cleanupItems: [
		__('All shortcode posts (apb post type)', 'advanced-post-block'),
		__('Post view tracking data', 'advanced-post-block'),
		__('Advanced Post Block Colors: the color palette', 'advanced-post-block'),
		__('Plugin settings and Template Library favorites', 'advanced-post-block')
	]
}

/**
 * Advanced Post Block's plans, prices and features for the Pricing and Feature Comparison pages.
 * Bundled with the plugin (copied from bPlugins' product data for product 14262 on 10 Dec 2026), so those
 * pages request nothing from another server. Update it here when the plans or prices change; the checkout
 * always shows the current price.
 */
export const productInfo = {
	id: 14262,
	plans: [
		{
			id: 23855,
			name: 'free',
			title: 'Free',
			description: null,
			features: [
				{ title: 'Grid, Masonry, Slider, Ticker, News Ticker layouts' },
				{ title: 'Accordion with Classic & Card Stack themes' },
				{ title: 'Magazine 1 & Magazine 2 hero layouts' },
				{ title: 'Overlay & Left/Right Image sub-layouts' },
				{ title: 'Template Library with one-click import' },
				{ title: 'Show posts, pages & custom post types' },
				{ title: 'Filter posts by category, tag & author' },
				{ title: 'Post Offset, Include/Exclude & sticky' },
				{ title: 'Pagination, Prev/Next & Load More button' },
				{ title: 'Drag & drop title, meta, excerpt order' },
				{ title: 'Image size, fallback, fitting & grayscale' },
				{ title: 'Author link, time ago, reading time & views' },
				{ title: 'Tags in the post meta row' },
				{ title: 'Ticker & News Ticker direction, speed & pause' },
				{ title: 'Title limits & category badge styling' },
				{ title: 'Typography, colors, borders & shortcodes' },
				{ title: 'Responsive columns for every device' },
				{ title: 'Shortcode support for any page builder' }
			]
		},
		{
			id: 23856,
			name: 'pro',
			title: 'Pro',
			description: null,
			pricing: [
				{ licenses: 1, monthly: 4.99, annual: 47.88, lifetime: 149.99 },
				{ licenses: 3, monthly: 8.99, annual: 83.88, lifetime: 259.99 },
				{ licenses: 5, monthly: 12.99, annual: 119.88, lifetime: 359.99 },
				{ licenses: null, monthly: 33.99, annual: 323.88, lifetime: 979.99 }
			],
			features: [
				{ title: 'Grid, Masonry, Slider, Ticker, News Ticker layouts' },
				{ title: 'Accordion with Classic & Card Stack themes' },
				{ title: 'Magazine 1 & Magazine 2 hero layouts' },
				{ title: 'Grid 1 and Timeline premium layouts' },
				{ title: 'Four extra accordion themes' },
				{ title: 'Ticker interval, height & exact speed' },
				{ title: 'News Ticker themes, types & fade animations' },
				{ title: 'Overlay & Left/Right Image sub-layouts' },
				{ title: 'Even-Odd & Overlay Content Box sub-layouts' },
				{ title: 'Template Library with one-click import' },
				{ title: 'Full Pro catalog in the Template Library' },
				{ title: 'Show posts, pages & custom post types' },
				{ title: 'Query Presets: Popular, Sticky, Related' },
				{ title: 'Filter posts by category, tag & author' },
				{ title: 'Custom taxonomy & search query filters' },
				{ title: 'Post Offset, Include/Exclude & sticky' },
				{ title: 'Exclude the current post from any query' },
				{ title: 'Pagination, Prev/Next & Load More button' },
				{ title: 'Infinite Scroll with offset & spinner' },
				{ title: 'Drag & drop title, meta, excerpt order' },
				{ title: 'Image size, fallback, fitting & grayscale' },
				{ title: 'Lazy loading & Scale Up hover animation' },
				{ title: 'Author link, time ago, reading time & views' },
				{ title: 'Tags in the post meta row' },
				{ title: 'Ticker & News Ticker direction, speed & pause' },
				{ title: 'Title limits & category badge styling' },
				{ title: 'Title/excerpt ellipsis & SEO excerpts' },
				{ title: 'Typography, colors, borders & shortcodes' },
				{ title: 'Meta gap & sorting, custom icons & date formats' },
				{ title: 'Reading time seconds & custom taxonomy terms' },
				{ title: 'Category badge Top Left & Right positions' },
				{ title: '14 Read More icons with pulse animation' },
				{ title: 'Responsive columns for every device' },
				{ title: 'Shortcode support for any page builder' },
				{ title: 'The apb_query filter for developers' }
			]
		}
	]
};
