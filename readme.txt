=== Advanced Post Block ===
Contributors: bplugins, abuhayat, charlescormier, farazi1, freemius
Donate link: https://www.buymeacoffee.com/abuhayat
Tags: block, post grid, post slider, post filter, post list
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.6.1
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.txt

Advanced Post Block lets you add dynamic post grids, lists, sliders, and tickers. Filter content by category, tag, author, or custom post type.

== Description ==
**The Gutenberg block to display posts, pages, and custom post types beautifully**

[**Advanced Post Block**](https://bplugins.com/products/advanced-post-block/) | [**Documentation**](https://bplugins.com/docs/advanced-post-block/) | [**Pricing**](https://bplugins.com/products/advanced-post-block/pricing/) | [**Support**](https://bplugins.com/support/) | [**Demo**](https://bplugins.com/products/advanced-post-block/#demos)

Advanced Post Block shows your posts, pages, and custom post types in grids, lists, masonry, sliders, tickers, accordions, and magazine layouts. Pick the posts with flexible query controls, style every part of each post, and let visitors filter, page through, or load more posts without a page reload. It works in the block editor, needs no code, and also works anywhere through a shortcode.

https://youtube.com/watch?v=pVgYL0n-oD4

### Layouts

- **Grid:** Posts in columns.
- **Masonry:** A staggered, flowing layout.
- **Slider:** A carousel of posts.
- **Ticker:** A scrolling list of headlines.
- **News Ticker:** Headlines in a compact bar with a label, for breaking news.
- **Accordion:** Collapsible panels, with **Classic** and **Card Stack** themes.
- **Magazine 1:** A large hero post beside a scrollable list.
- **Magazine 2:** A full-width hero post above a grid.

Each layout has sub-layouts: Default, Title Meta, Left or Right Image, Overlay Content, Overlay Content Hover, Overlay Box, and Overlay Half Content.

### Key Features

- **Template Library:** Import ready-made layouts in one click from the editor toolbar, with search, category and Free/Pro filters, live previews, and Favorites. Connect it once to load the layouts.
- **Query:** Posts, pages, or any custom post type; posts per page; categories, tags, and authors with AND/OR; order and offset; include or exclude posts by title or ID; exclude sticky posts.
- **Date Range:** Any time, the last N days, weeks, months, or years, or a custom range.
- **Frontend Filter:** Visitors filter by category, by tag, or by both without a reload, with an "All" choice, result count, Clear button, and full styling.
- **Pagination:** Numbered pages, prev/next, or a Load More button, with a page limit and full styling.
- **Element Control:** Show, hide, and drag to reorder the image, title, metadata, excerpt, and Read More.
- **Featured Image:** Image size, fallback image, link, width, height, fit, grayscale, and hover radius.
- **Title and Excerpt:** Tag, link, word or character limit, typography, colors, and spacing.
- **Metadata:** Author (with link), date or "time ago", categories, reading time, comments, and view count, with a separator and its own colors.
- **Post Badges:** **Featured** on sticky posts and **New** on recent posts, with your own labels and styles.
- **Read More:** Label, icon, typography, colors, borders, shadow, and hover animation.
- **Plugin Colors:** Set eight colors once in the **Advanced Post Block Colors** panel and every block follows them.
- **Slider Options:** Loop, touch, autoplay, speed, effect, pagination, and arrows.
- **Container Design:** Backgrounds, borders, shadows, and padding for posts and content.
- **Shortcode:** Show any saved block with `[apb id="..."]`.
- **Responsive:** Separate settings for desktop, tablet, and mobile.

### Pro Features

[**Advanced Post Block Pro**](https://bplugins.com/products/advanced-post-block/pricing/) is a separate plugin that adds:

- **Layouts:** **Grid 1** and **Timeline**, plus the **List Left/Right Even-Odd** and **Overlay Content Box** sub-layouts.
- **Templates:** Pro layouts in the Template Library.
- **Accordion:** Four more themes, multiple open panels, and more icons and animations.
- **Ticker and News Ticker:** Direction, speed, interval, height, visible posts, label, theme, and animation.
- **Query:** Presets (Popular, Random, Related, and more), custom taxonomies, search, more order options, and excluding the current post.
- **Frontend Filter:** Any taxonomy as pills, dropdowns, or checkboxes, search, sort, author, and month filters, a sidebar, and shareable filter URLs.
- **More:** Infinite scroll, lazy loading, SEO plugin excerpts, custom meta icons and date formats, taxonomy terms in the meta row, ready-made and saved color palettes, more badges, and the `apb_query` filter.

### How to Use

https://youtube.com/watch?v=milYZrqLJsE

1. Install and activate **Advanced Post Block**.
2. Open a post or page in the block editor and click **+**.
3. Add the **Advanced Post Block** block.
4. Choose a layout and the posts to show, then style it in the block settings.
5. Save and publish.

Did you like this plugin, or have a feature request? [Share your feedback](mailto:support@bplugins.com).

### Other plugins by bPlugins

[**B Blocks**](https://bblockswp.com), [**Html5 Video Player**](https://bplugins.com/products/html5-video-player/), [**PDF Poster**](https://bplugins.com/products/pdf-poster/), [**Html5 Audio Player**](https://bplugins.com/products/html5-audio-player/), [**StreamCast**](https://bplugins.com/products/streamcast-radio-player/), and [**3D Viewer**](https://bplugins.com/products/3d-viewer/).


== Installation ==

### From Gutenberg Editor:
1. Go to the WordPress Block/Gutenberg Editor
2. Search For **Advanced Post Block**
3. Click on the **Advanced Post Block** to add the block

### Download & Upload:
1. Download the **Advanced Post Block** plugin (*.zip file*)
2. In your admin area, go to the Plugins menu and click on **Add New**
3. Click on **Upload Plugin** and choose the **`advanced-post-block.zip`** file and click on **Install Now**
4. Activate the plugin and Enjoy!

### Manually:
1. Download and upload the **Advanced Post Block** plugin to the **`/wp-content/plugins/`** directory
2. Activate the plugin through the Plugins menu in WordPress


== Frequently Asked Questions ==

= Does this plugin support custom post type? =

Yes! All the custom posts that come to your site. You just need to select that custom post from the right setting panel.

= I have a custom post type, but it's not showing up for selection! =

It's possible that your custom post type is not supported by the REST API. You can add REST API support for your custom content types by following the steps outlined in this article: [Adding REST API Support for Custom Content Types](https://developer.wordpress.org/rest-api/extending-the-rest-api/adding-rest-api-support-for-custom-content-types).

= How are post views counted, and is any personal data stored? =

View counting is off on new sites. Turn it on under Advanced Posts > Help & Demos > Settings > Count post views; sites whose posts already had view counts keep it on after updating. While it is off, nothing is counted and existing counts are kept.

When it is on and someone opens a single post, their browser asks your site for a short-lived token and sends the view with it a few seconds later. Each visitor counts once per post per day, one visitor adds at most 50 views a day, and the site counts at most 300 views a minute. To recognize a returning visitor, the plugin keeps a one-way hash of their IP address on your server for one day; the IP address itself is never stored, nothing is sent to any other server, and the plugin sets no cookie.

If your consent tool supports the WP Consent API (CookieYes, Complianz and others do, with the free WP Consent API plugin installed), views are counted only from visitors who allow statistics, starting from the moment they allow it. You can also switch the counter off from code with `add_filter( 'apb_post_view_tracking', '__return_false' );`.

= What is available post queries? =

You can choose the post type, filter posts by categories, tags and authors, and set the posts per page, order by, order, and offset. Custom taxonomies are part of the Pro plugin.

= Can I change post layouts? =

Yes! This plugin has eight main layouts (Grid, Masonry, Slider, Ticker, News Ticker, Magazine 1, Magazine 2 and Accordion) and multiple sub-layouts.

= I want to slide the post! Is it possible? =

Yes! There is a slider layout to slide the posts.

= Is this support responsive for different devices? =

Yes! You can set different columns for different devices.

= Does this plugin have pagination? =

Yes! This plugin has pagination, prev/next navigation and a Load More button to fetch more posts, but not for the slider and ticker layouts. Infinite scroll is available in the Premium version.

= Can I visible or hide post elements? =

Yes! you can every element, you can show or hide the title, feature image, meta-data, excerpt, read more button, etc.

= Can I change the styles of the post elements? =

Yes! you can change content alignment, background, padding, and border. all element's(title, metadata, excerpt, read more button) typography, colors, and spacing.

= Where can I get support? =

You can post your questions on the [support forum here](https://wordpress.org/support/plugin/advanced-post-block/)


== Screenshots ==

1. Add "Advanced Posts" Block
2. General Configuration
3. Elements and Style Config
4. Preview - Grid Layout
5. Preview - Overlay Half Content
6. Preview - List Style
7. Preview - Overlay Box
8. Preview - Left Image
9. Preview - Masonry
10. Preview - Grid List


== Changelog ==

= 2.6.1 - 9 Dec 2026 =
* **Privacy:** Template Library: It no longer contacts the template server until an administrator clicks **Connect**, and an administrator can disconnect it again. Its requests no longer include your site URL, and nothing is requested when the editor loads.
* **Privacy:** Title Typography: No Google font is loaded by default. The title uses your theme's font until you choose one.
* **Privacy:** Admin Dashboard: The plugin's logo and preview images are bundled with the plugin, and the dashboard no longer loads a web font, so opening it contacts no other server.
* **Improvement:** Plugin Colors: The color panel only holds what the free plugin does - the eight colors. Ready-made palettes, saved palettes, and custom colors are part of the separate Pro plugin.
* **Improvement:** Template Library: Pro templates are listed with a link to the Pro plugin, and their content is no longer sent to the editor.
* **Improvement:** Admin Dashboard: Removed the license screen, which belongs to the Pro plugin.
* **Security:** Template Library: Each user now has their own favorites, so one user can no longer change another's. Existing favorites carry over.
* **Privacy:** Google Fonts: A font chosen in the Typography settings loads from Google only after an administrator turns on **Load Google Fonts** in Help & Demos > Settings. It is off by default. If your site already uses a Google font, turn it on to keep that font.
* **Privacy:** Demos: Each demo opens on the demo site in a new tab instead of loading in a frame inside the dashboard.
* **Improvement:** Usage tracking opt-in: The opt-in screen opens only right after the plugin is activated on its own, not after a bulk activation or on a later visit.
* **Improvement:** While Advanced Post Block Pro is active, the free plugin pauses itself and never deactivates Pro.
* **Improvement:** Admin Menu: The Advanced Posts menu moved below the core content menus.
* **Update:** Libraries: Swiper 14.5.0, react-responsive-masonry 2.9.0 and jQuery Easy Ticker 3.5.0. Each now loads only on pages that use its layout, so pages without a slider, news ticker, masonry or ticker load about 140 KB less.
* **Security:** Shortcode: `[apb id=...]` now shows only the plugin's own shortcode posts, and only their Advanced Posts block, never the content of other posts or pages.
* **Privacy:** Post View Count: View counting is now a setting, Count post views, and is off on new sites. Sites whose posts already have view counts keep it on.
* **Security:** Post View Count: A view needs a token signed for that post and visitor, sent at least 3 seconds after the page asked for it. Each visitor (IP address) counts once per post and at most 50 times a day, and the site counts at most 300 views a minute, so views can no longer be inflated by scripted requests or a changed browser name. The token is fetched when the page loads, so pages served from a page cache are counted.
* **Privacy:** Post View Count: The plugin no longer sets the `apb_post_viewed_*` cookies. With the WP Consent API (used by CookieYes, Complianz and others), views are counted only from visitors who allow statistics. The new `apb_post_view_tracking` filter switches the view counter off.
* **Security:** Style values saved in the block (such as the slider height, pagination gap, and accordion colors and width) are checked before they reach the page's CSS.
* **Privacy:** Usage tracking opt-in: The opt-in screen shows the plugin icon and the Freemius logo from files bundled with the plugin, so opening it contacts no other server.
* **Update:** Usage tracking opt-in: Uses the Freemius SDK 2.13.5, the same as Advanced Post Block Pro, instead of Freemius Lite. Nothing is sent before you opt in, and activating Pro never deactivates the free plugin.
* **Improvement:** Removed the Black Friday notice, its link on the Plugins screen, and the sale page.
* **Improvement:** Settings of the separate Pro plugin saved on a block (accordion themes, multiple open panels and animation speed, the Overlay Content Box sub-layout, meta order and spacing, and Pro order options) no longer take effect in the free plugin. The block uses the free setting instead.
* **Privacy:** Admin Dashboard: The tutorial video is a link that opens YouTube in a new tab. Nothing from YouTube loads in the dashboard.
* **Security:** Posts: The older admin-ajax request for posts, used only when the REST API is blocked, now answers only the query the server signed, like the REST route. The loading placeholder shows at most 36 items.
* **Improvement:** Admin: The shortcode list's script and styles load only on the Advanced Posts list, not on other post types' screens.
* **Improvement:** The plugin no longer loads `wp-admin/includes/plugin.php` on the front end.
* **Improvement:** The block no longer prints the Google Fonts links stored in its typography settings into the page; they are worked out again in the browser, and only while Google Fonts are on.
* **Improvement:** Readme: Every external service the plugin can connect to is now documented, the description is shorter so WordPress.org shows the whole of it, and a broken license link is fixed.
* **Improvement:** Block settings: Removed the "Go for Pro Plan" card from the bottom of the sidebar.
* **Improvement:** Admin Dashboard: The Welcome page no longer has the Pro ads panel, and the dashboard's code carries no Pro plan switch.
* **Fix:** Uninstall: The "Delete data on uninstall" cleanup now runs through the Freemius uninstall hook, and deleting this plugin while Advanced Post Block Pro is active keeps the posts and settings Pro uses.
* **Improvement:** Readme: The plugin name in the readme now matches the plugin's own name.
* **Fix:** Layout libraries: The plugin registers jQuery Easy Ticker under its own name (`apb-easy-ticker`). When another plugin had registered a script named `easyTicker`, the Slider, News Ticker and Masonry libraries were never registered.
* **Security:** Image border: A border saved with a different value per side is checked before it reaches the page's stylesheet, so a contributor can no longer add their own CSS rules through it.
* **Security:** Post title: The Title Tag saved on a block is limited to the tags the control offers (H1-H6, div, span and p).
* **Security:** Template Library: Importing a template sends only the template's ID. The plugin no longer reads block markup from that request; the template is inserted from the copy the editor already has.
* **Security:** Frontend Filter: The post IDs in the term-count query are passed to the database as prepared values.
* **Fix:** Loading placeholder: A block whose Columns setting holds only some of the devices no longer triggers a PHP warning.
* **Improvement:** The plugin no longer adds `targetEl` and `copyBPlAdminShortcode` to the page's global scope, and the shortcode column has no inline `onclick`.
* **Improvement:** Template Library: A failed template count shows a general message instead of the server's error text.
* **Improvement:** Admin Dashboard: The getting started guide lists only the layouts this plugin has.
* **Improvement:** Smaller download: Removed two unused icon files and the English (en_US) language files, which only repeated the plugin's own text, and moved the changelog of 2.4.0 and earlier to `changelog.txt`.
* **Improvement:** Usage tracking opt-in: Removed the "You are just one step away" notice that stayed on every admin screen until you opted in or skipped. The opt-in screen after activation and the **Opt In** link on the Plugins screen are unchanged.
* **Improvement:** Readme: Credits Font Awesome Free for the icons it supplies, and jQuery Easy Ticker's file names its license and source.
* **Improvement:** Frontend Filter: A block can show a category filter and a tag filter together. Turn each one on with **Filter by Categories** and **Filter by Tags**; each has its own label, "All" label, and terms.
* **Update:** Libraries: React Router 7.18.7 and Immer 11.2.14.

= 2.6.0 - 2 Dec 2026 =
* **New:** Plugin Colors: Set eight colors in the new **Advanced Post Block Colors** panel (Primary, Secondary, On Primary, Heading, Text, Muted, Surface, and Border), and every block color you have not changed follows them. Color pickers get a **Palette** tab. Existing blocks keep their colors until you click **Save colors**.
* **New:** Frontend Filter: Let visitors filter the posts by category or tag without reloading the page, with an "All" choice, a label, hide empty terms, chosen terms only, a result count, a Clear button, and custom "no results" text. Filter requests are signed, so visitors can only change what the filter offers. Not available in the Ticker and News Ticker layouts.
* **New:** Frontend Filter Styling: Colors for the normal, hover, and active choices, the active border, the label, the result count, and the Clear button, plus border, padding, and spacing.
* **New:** Date Range: Show only posts from **Any Time**, **In the Last…** days, weeks, months, or years, or a **Custom Range**.
* **New:** Post Badges: **Featured** on sticky posts and **New** on recent posts, on the image or above the title, with your own labels, number of days, colors, typography, padding, radius, and position.
* **New:** Pagination: **Limit Number of Pages** caps how many pages visitors can go through.
* **New:** Category Badge Typography: Give the category badge its own typography. Until you do, it uses the meta typography.
* **Improvement:** Include Posts and Exclude Posts: Search posts by title or pick them from a list. Chosen posts show their titles, and typing IDs still works.
* **Improvement:** Exclude Current Post now works in the editor preview too.
* **Fix:** Clicking a post link in the editor preview a second time no longer crashes the editor.

= 2.5.3 - 17 Nov 2026 =
* **Improvement:** Fix minor issues.

= 2.5.2 - 26 Oct 2026 =
* **Security:** Read More Icon: Custom SVG icons are now sanitized on the server and again in the browser before they are rendered. Scripts, animation triggers, and event handler attributes are removed, closing a stored XSS that a Contributor could trigger from a post (reported by Patchstack).
* **Security:** Accordion Layout: The custom Up/Down indicator icons go through the same SVG sanitization.
* **Security:** Block Output: Block settings embedded in the front-end markup are now hex-encoded, so saved HTML entities can no longer turn back into live markup in the browser.
* **Fix:** Admin Dashboard: Quick links (Open Editor, ShortCode Generator) no longer contain a double slash and now open the correct admin screens.
* **Fix:** Admin Dashboard: The dashboard script no longer throws an error when the Freemius opt-in screen is shown in its place.

= 2.5.1 - 4 Oct 2026 =
* **New:** Template Library: Imports and favorites now help rank the most popular templates - only reported when you allow usage tracking.
* **Improvement:** Translations: The admin dashboard, block settings, and front-end labels (view counts, comment links, ticker navigation) are now fully translatable.
* **Fix:** Slider: The Autoplay Delay labels used the wrong text domain and could not be translated.

= 2.5.0 - 6 Sep 2026 =
* **New:** Magazine 2 Layout: A full-width hero post above a responsive grid of the remaining posts, with its own **Magazine Grid Layout** selector, column and gap controls, and a responsive hero min-height.
* **New:** Load More Button: A third Load More type that appends the next posts in place, with a custom button label and a loading state.
* **New:** Exclude Sticky Posts: Completely remove sticky posts from any query.
* **New:** Meta Author Link: Link the author name to their author archive.
* **New:** Meta Date as Time Ago: Show the post date as "3 days ago" instead of a fixed date.
* **New:** Meta Reading Time: Show the estimated reading time in the meta row, with a custom label.
* **New:** Post View Count: Display tracked post views in the meta row.
* **New:** Meta Separator Color: Give the separator character between meta items its own color.
* **New:** Category Badge Spacing: Padding and border radius controls for the on-image category badge.
* **New:** Image Grayscale: Apply a grayscale filter to the feature image, on normal state and on hover.

= Older versions =
The changes in 2.4.0 and earlier are in `changelog.txt`, in the plugin folder.


== Source Code ==

The JavaScript and CSS in the `build` folder are compiled. Their human-readable source ships with the plugin in the `src` folder, together with `package.json`, `webpack.config.js` and `babel.config.js`, and is also public on GitHub:

* **Plugin:** [github.com/bPlugins/advanced-post-block](https://github.com/bPlugins/advanced-post-block). The `main` branch is the source of the latest release.
* **Shared components that `src` imports:** [github.com/bPlugins/bpl-tools](https://github.com/bPlugins/bpl-tools), version [2.1.1](https://github.com/bPlugins/bpl-tools/tree/v2.1.1)
* **Usage-tracking opt-in (`vendor/freemius`):** the Freemius WordPress SDK 2.13.5, [github.com/Freemius/wordpress-sdk](https://github.com/Freemius/wordpress-sdk)

To build it yourself, with Node.js 18 or later:

1. Put the `advanced-post-block` and `bpl-tools` folders side by side in the same parent folder.
2. In `bpl-tools`, run `npm install --legacy-peer-deps`.
3. In `advanced-post-block`, run `npm install`, then `npm run build`.
4. The compiled files are written to `build`.

You can also report bugs and contribute on GitHub.


== External services ==

This plugin can connect to the services below. Each one is contacted only after the action described for it, and none of them is contacted when the plugin is simply installed and active.

= bPlugins Template Library (templates.bplugins.com) =
Loads ready-made layouts into the Template Library in the block editor. It is off by default: nothing is requested from the server until an administrator opens the Template Library and clicks **Connect**. An administrator can disconnect it again from the bottom of the library's sidebar.

* **When:** Only after an administrator connected it, and only when someone opens the Template Library, browses or searches it.
* **Data sent:** The plugin slug and version, the template type (patterns or pages), category, search keywords, and page number. Your web server makes these requests, so the server receives its IP address. Your site URL is not sent. Template thumbnails load from the same server in your browser without a referrer, so the server sees your IP address and browser but not your site address.
* **Usage reporting (separate opt-in):** If you also allowed usage tracking, importing a template or adding or removing a favorite sends the event name, the template ID, and the plugin slug. Nothing is reported if you did not opt in.
* **Terms of service:** https://bplugins.com/terms-of-service/
* **Privacy policy:** https://bplugins.com/privacy-policy/

= Usage tracking (Freemius: wp.freemius.com and api.freemius.com) =
Optional and off by default. The plugin uses the Freemius SDK, which bPlugins sells the Pro plugin through. After activation it shows an opt-in screen; nothing is sent if you click **Skip**. You can opt out later from the plugin's row on the Plugins screen or from its Account page.

* **When:** Only after you click **Allow & Continue** on the opt-in screen. Your browser then sends the opt-in to wp.freemius.com, and from then on the plugin tells api.freemius.com when it is activated, deactivated, updated or uninstalled, and syncs the site data once a day. If you skipped the opt-in, deactivating the plugin sends nothing unless you fill in the deactivation feedback form and untick **Anonymous feedback**.
* **Data sent:** Your WordPress user's first and last name and email address; the site's homepage URL and title, language, and WordPress and PHP versions; the plugin and SDK versions and whether the plugin is active; and, unless you turn it off on the opt-in screen, the names, slugs and versions of your plugins and themes.
* **Terms of service:** https://freemius.com/terms/
* **Privacy policy:** https://freemius.com/privacy/

= Google Fonts (fonts.googleapis.com and fonts.gstatic.com) =
Off by default. Fonts load from Google only after an administrator turns on **Load Google Fonts** in **Advanced Posts > Help & Demos > Settings**, and only for a block that has a font chosen in its Typography settings, by you or by a template you imported from the Template Library. While it is off, nothing is requested from Google and a chosen font shows only if your theme or the visitor's device has it.

* **When:** Only while Load Google Fonts is on, when a page that shows such a block is opened, in the editor and on your site.
* **Data sent:** The browser of the person viewing the page requests the font from Google, which receives the font name, their IP address, and their browser details.
* **Terms of service:** https://developers.google.com/fonts/terms
* **Privacy policy:** https://policies.google.com/privacy

= bPlugins product API (api.bplugins.com) =
Loads the current plans and prices of Advanced Post Block Pro for the plugin's own **Pricing** and **Feature Comparison** pages.

* **When:** Only when an administrator opens one of those pages.
* **Data sent:** The product ID. The request is made by your browser, so the server also receives your IP address and the address of your site as the origin of the request.
* **Terms of service:** https://bplugins.com/terms-of-service/
* **Privacy policy:** https://bplugins.com/privacy-policy/

= Freemius checkout (checkout.freemius.com) =
Processes the purchase when you buy the Pro plugin. The buy buttons on the **Pricing** and **Feature Comparison** pages open the checkout in a new browser tab. The plugin loads no Freemius script for this.

* **When:** Only when you click a buy button.
* **Data sent:** The plan, number of sites, and billing cycle you chose, and what you type into the checkout (such as your name, email address, and payment details), which goes directly to Freemius. Your browser opens the checkout, so Freemius also receives your IP address and browser details.
* **Terms of service:** https://freemius.com/terms/
* **Privacy policy:** https://freemius.com/privacy/

= Demo site (apb.bplugins.com) =
The **Demos** page of the plugin's dashboard links to demo layouts. The page itself loads nothing from the demo site; a demo opens on the demo site in a new browser tab.

* **When:** Only when you click a demo.
* **Data sent:** Your browser opens the demo page in a new tab, so the demo site receives your IP address and browser details. Nothing from your site is sent.
* **Terms of service:** https://bplugins.com/terms-of-service/
* **Privacy policy:** https://bplugins.com/privacy-policy/

= YouTube (youtube.com) =
The plugin's dashboard links to a tutorial video on YouTube. Nothing is embedded: the dashboard shows a thumbnail bundled with the plugin.

* **When:** Only when you click the video, which opens it on YouTube in a new tab.
* **Data sent:** Your browser opens the YouTube page, which receives your IP address and browser details. Nothing from your site is sent.
* **Terms of service:** https://www.youtube.com/t/terms
* **Privacy policy:** https://policies.google.com/privacy

= WordPress.org (api.wordpress.org and ps.w.org) =
The **Our Plugins** page of the plugin's dashboard lists the other bPlugins plugins from the WordPress.org Plugin Directory, with their icons.

* **When:** Only when you open that page.
* **Data sent:** A request for the plugins by the author "bplugins". Your browser makes it, so WordPress.org receives your IP address and browser details.
* **Privacy policy:** https://wordpress.org/about/privacy/

== Third-Party Libraries ==

This plugin bundles the following third-party JavaScript/PHP libraries.

= jQuery Easy Ticker =
* **Source:** https://github.com/vaakash/jquery-easy-ticker
* **GitHub:** https://github.com/vaakash/jquery-easy-ticker
* **License:** MIT – [https://github.com/vaakash/jquery-easy-ticker/blob/master/LICENSE](https://github.com/vaakash/jquery-easy-ticker/blob/master/LICENSE)
* **Version and file:** 3.5.0, `public/js/easy-ticker.min.js` (the official build from the project's `dist` folder, with the license and source link added to its first line; readable source in its `src` folder).
* **Purpose:** Scrolls the posts in the Ticker layout. Loaded only on pages with a Ticker layout.

= Swiper =
* **Source:** https://swiperjs.com/
* **GitHub:** https://github.com/nolimits4web/swiper
* **License:** MIT – [https://github.com/nolimits4web/swiper/blob/master/LICENSE](https://github.com/nolimits4web/swiper/blob/master/LICENSE)
* **Version and files:** 14.5.0, `public/js/swiper-bundle.min.js` and `public/css/swiper-bundle.min.css` (the official bundle from the `swiper` npm package, which also ships the readable `swiper-bundle.js`).
* **Purpose:** Touch slider for the Slider and News Ticker layouts. Loaded only on pages with one of those layouts.

= react-responsive-masonry =
* **Source:** https://github.com/cedricdelpoux/react-responsive-masonry
* **GitHub:** https://github.com/cedricdelpoux/react-responsive-masonry
* **License:** MIT – [https://github.com/cedricdelpoux/react-responsive-masonry/blob/master/LICENCE.md](https://github.com/cedricdelpoux/react-responsive-masonry/blob/master/LICENCE.md)
* **Version and file:** 2.9.0, `public/js/react-responsive-masonry.min.js` (the official browser build from the package's `umd` folder, which also ships the readable `react-responsive-masonry.js`).
* **Purpose:** Arranges the posts in the Masonry layout. Loaded only on pages with a Masonry layout.

= Freemius SDK =
* **Source:** [https://freemius.com/](https://freemius.com/)
* **GitHub:** [https://github.com/Freemius/wordpress-sdk](https://github.com/Freemius/wordpress-sdk)
* **License:** GPLv3 – [https://github.com/Freemius/wordpress-sdk/blob/master/LICENSE.txt](https://github.com/Freemius/wordpress-sdk/blob/master/LICENSE.txt)
* **Version and folder:** 2.13.5, `vendor/freemius`
* **Purpose:** The usage-tracking opt-in screen, and the Account page after you opt in. No data is sent before you opt in.
* **External Services:** Contacts `wp.freemius.com` and `api.freemius.com` only after you opt in. See "Usage tracking" under External services above.

= Libraries bundled into the build =
These are compiled into the JavaScript in `build/`. Their readable source is in `node_modules` after the build steps under Source Code.

* **React Router (react-router-dom) 7.18.7:** Page navigation inside the plugin's dashboard. MIT. https://github.com/remix-run/react-router
* **Immer 11.2.14:** Updates nested block settings in the editor controls. MIT. https://github.com/immerjs/immer
* **dnd kit (core 6.3.1, sortable 10.0.0, modifiers 9.0.0, utilities 3.2.2):** Drag-and-drop sorting in the editor controls. MIT. https://github.com/clauderic/dnd-kit

= Font Awesome Free (icons) =
* **Source:** https://fontawesome.com/
* **GitHub:** https://github.com/FortAwesome/Font-Awesome
* **License:** Icons: CC BY 4.0 – https://fontawesome.com/license/free
* **Version and files:** Font Awesome Free 7 SVG icons, compiled into the JavaScript in `build/`.
* **Purpose:** The Read More button icons you can choose in the block, and some icons of the editor controls and the Template Library.

= bpl-tools =
* Source / GitHub: https://github.com/bPlugins/bpl-tools
* License: GPL-2.0-or-later – https://www.gnu.org/licenses/gpl-2.0.html
* Purpose: Shared utility library providing admin dashboard components and common Gutenberg editor controls.
* External Services: Its dashboard pages connect to bPlugins, Freemius, and WordPress.org, and link to YouTube. Each one is described under External services above.