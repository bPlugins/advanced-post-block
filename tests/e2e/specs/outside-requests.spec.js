// No outside requests before consent (WordPress.org guidelines 6, 7 and 9).
//
// Opens every screen of the plugin as an administrator, without connecting the Template Library
// or opting in to usage tracking, and records:
//  - every request the browser sends to another host, and
//  - every request PHP sends to another host from the plugin's own files. That part needs the
//    must-use plugin in tests/e2e/mu-plugins, which CI installs; elsewhere it is skipped.
//
// A screen may only reach the hosts listed for it in SCREEN_HOSTS (it exists to show what those
// hosts send), and each of those must be described under "== External services ==" in readme.txt.
// Everything else, such as the links in .github/compliance/hosts.txt, must not load on its own.
const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');

// The plugin's folder name on the site under test (wp-env mounts both builds as advanced-post-block)
const SLUG = process.env.PLUGIN_SLUG || 'advanced-post-block';
const BLOCK = 'ap-block/posts';
const CPT = 'apb';
const PREFIX = 'APB outside requests';

// Dashboard screens that load data from a server as soon as they open. The key is the end of the URL.
// None: Pricing and Feature Comparison use bundled plan data (productInfo in data.js), and Our Plugins
// a bundled list with bundled icons (bpl-tools Admin/OurPlugins/data.js).
const SCREEN_HOSTS = {};

// WordPress itself loads these in wp-admin (avatars, emoji fallback); they are not the plugin's doing.
const isCoreHost = host => 's.w.org' === host || 'gravatar.com' === host || host.endsWith('.gravatar.com');

const readmeServices = () => {
	const readme = fs.readFileSync(path.resolve(__dirname, '../../../readme.txt'), 'utf8');
	const match = readme.match(/^==\s*External services\s*==\s*$([\s\S]*?)(?=^==[^=]|$(?![\s\S]))/im);
	return match ? match[1].toLowerCase() : '';
};

const created = { pages: [] };

const rest = async (page, method, route, data) => {
	if (!rest.nonce) {
		await page.goto('/wp-admin/');
		rest.nonce = (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
	}
	const headers = { 'X-WP-Nonce': rest.nonce, ...('DELETE' === method ? { 'X-HTTP-Method-Override': 'DELETE' } : {}) };
	return page.request.fetch(`/?rest_route=${route}`, { method: 'DELETE' === method ? 'POST' : method, headers, data });
};

const restOk = async (page, method, route, data) => {
	const response = await rest(page, method, route, data);
	expect(response.ok(), `${method} ${route}: ${await response.text()}`).toBeTruthy();
	return response.json();
};

// Every outside host the browser contacts, by the screen it happened on
const recordOutsideRequests = (context, baseURL) => {
	const own = new URL(baseURL).host;
	const seen = [];
	context.on('request', request => {
		const url = request.url();
		if (!/^(https?|wss?):/.test(url)) {
			return; // data:, blob:, about:
		}
		const host = new URL(url).host;
		if (host !== own && !isCoreHost(host)) {
			seen.push({ host, url, screen: recordOutsideRequests.screen });
		}
	});
	return seen;
};

// Waits until the page goes quiet, lazy requests included. The block editor never quite does
// (it keeps saving and previewing), so this gives up after a while: recording goes on regardless.
const settle = async page => {
	await page.waitForLoadState('networkidle', { timeout: 10_000 }).catch(() => {});
	await page.waitForTimeout(1500);
};

const visit = async (page, url, screen) => {
	recordOutsideRequests.screen = screen;
	await page.goto(url);
	await settle(page);
};

test.describe.configure({ mode: 'serial' });

test.describe('No outside requests before consent', () => {
	let phpLog = false; // whether the recorder mu-plugin is there

	test.beforeAll(async ({ browser }) => {
		const { baseURL, storageState, ignoreHTTPSErrors } = test.info().project.use;
		const context = await browser.newContext({ baseURL, storageState, ignoreHTTPSErrors });
		const page = await context.newPage();
		rest.nonce = null;
		phpLog = (await rest(page, 'DELETE', '/outside-requests/v1/log')).ok();

		const markup = `<!-- wp:${BLOCK} /-->`;
		const published = await restOk(page, 'POST', '/wp/v2/pages', { title: `${PREFIX} published`, status: 'publish', content: markup });
		const draft = await restOk(page, 'POST', '/wp/v2/pages', { title: `${PREFIX} draft`, status: 'draft', content: markup });
		created.pages.push(published.id, draft.id);
		created.publishedLink = published.link;
		created.draftId = draft.id;
		await context.close();
	});

	test.afterAll(async ({ browser }) => {
		const { baseURL, storageState, ignoreHTTPSErrors } = test.info().project.use;
		const context = await browser.newContext({ baseURL, storageState, ignoreHTTPSErrors });
		const page = await context.newPage();
		rest.nonce = null;
		for (const id of created.pages) {
			await restOk(page, 'DELETE', `/wp/v2/pages/${id}&force=true`);
		}
		await context.close();
	});

	test('every screen of the plugin stays on the site', async ({ page, context, baseURL }) => {
		test.setTimeout(240_000); // a dozen screens, each given time to go quiet
		const outside = recordOutsideRequests(context, baseURL);
		const screens = [];

		// The plugin's admin pages, found in its menu, and every tab of its dashboard
		await visit(page, `/wp-admin/edit.php?post_type=${CPT}`, `edit.php?post_type=${CPT}`);
		// Free: the dashboard under the post type. Pro without a license: Freemius
		// replaces the whole menu with one link to its activation page (admin.php?page=advanced-post-block).
		const menuPages = await page.locator('#adminmenu a[href*="page=advanced-post-block"]').evaluateAll(links => [...new Set(links.map(a => a.href))]);
		for (const href of menuPages) {
			await visit(page, href, href.replace(/.*\?/, ''));
			screens.push(href);
			const tabs = await page.locator('a[href^="#/"]').evaluateAll(links => [...new Set(links.map(a => a.getAttribute('href')))]);
			for (const tab of tabs) {
				await visit(page, `${href.replace(/#.*/, '')}${tab}`, tab);
				screens.push(tab);
			}
		}
		expect(screens.length, 'found the plugin dashboard in the admin menu').toBeGreaterThan(0);

		// The Plugins screen, where the usage-tracking opt-in lives
		await visit(page, '/wp-admin/plugins.php', 'plugins.php');

		// The usage-tracking opt-in screen. The Freemius SDK shows it on the dashboard page until the site owner
		// allows or skips it (Pro without a license: the activation screen). Its plugin icon
		// (vendor/freemius/assets/img) and the Freemius logo are bundled files, so it must not reach ps.w.org
		// or img.freemius.com before anyone opts in.
		await visit(page, `/wp-admin/edit.php?post_type=${CPT}&page=${SLUG}`, 'opt-in screen');

		// The block editor with the block in a page, and the Template Library before it is connected
		await visit(page, `/wp-admin/post.php?post=${created.draftId}&action=edit`, 'block editor');
		const iframe = page.locator('iframe[name="editor-canvas"]');
		const canvas = (await iframe.count()) ? page.frameLocator('iframe[name="editor-canvas"]') : page;
		await expect(canvas.locator(`[data-type="${BLOCK}"]`).first()).toBeVisible({ timeout: 30_000 });
		await settle(page);

		// Other bPlugins plugins add the same button; this one sits in the plugin's own wrapper
		const libraryButton = page.locator('.apbTemplateLibrary .bPlTemplatesButton');
		// undefined: a build without the Connect step (Pro); granted: someone connected it on this site
		// plugin.php prints it as a top-level `const`, which is not a property of window
		const consent = await page.evaluate(() => ('undefined' !== typeof apbtemplateconsent ? apbtemplateconsent : null)); // eslint-disable-line no-undef
		const hasConsent = !!consent && !consent.granted;
		if (hasConsent && await libraryButton.waitFor({ state: 'visible', timeout: 15_000 }).then(() => true, () => false)) {
			recordOutsideRequests.screen = 'Template Library (not connected)';
			await libraryButton.click();
			await expect(page.getByRole('heading', { name: /connect to the template library/i })).toBeVisible();
			await settle(page);
		} else {
			test.info().annotations.push({ type: 'note', description: !consent ? 'This build has no Template Library Connect step; the library was not opened.' : consent.granted ? 'The Template Library is already connected on this site; it was not opened.' : 'The Template Library button is not in the editor toolbar; the library was not opened.' });
		}

		// The published page on the front end
		await visit(page, created.publishedLink, 'front end');

		// Browser: only the hosts a screen exists for, and each of them described in the readme
		const services = readmeServices();
		const unexpected = outside.filter(({ host, screen }) => {
			const key = Object.keys(SCREEN_HOSTS).find(end => String(screen).endsWith(end));
			return !(key && SCREEN_HOSTS[key].includes(host));
		});
		expect(unexpected.map(({ screen, url }) => `${screen}: ${url}`), 'requests to other hosts before consent').toEqual([]);

		const allowedSeen = [...new Set(outside.filter(r => !unexpected.includes(r)).map(({ screen, host }) => `${host} (${screen})`))];
		test.info().annotations.push({ type: 'note', description: `Screens checked: ${screens.length + 4}. Expected outside requests seen: ${allowedSeen.join(', ') || 'none'}.` });

		const undocumented = [...new Set(outside.map(({ host }) => host))].filter(host => !services.includes(host));
		expect(undocumented, 'hosts missing from "== External services ==" in readme.txt').toEqual([]);

		// PHP: nothing from the plugin's own files
		if (!phpLog) {
			test.info().annotations.push({ type: 'note', description: 'tests/e2e/mu-plugins/outside-requests.php is not installed here, so requests sent by PHP were not checked.' });
			return;
		}
		const log = await (await rest(page, 'GET', '/outside-requests/v1/log')).json();
		const fromPlugin = log.filter(entry => entry.plugins.includes(SLUG));
		expect(fromPlugin.map(({ during, url }) => `${during}: ${url}`), 'requests sent by the plugin\'s PHP before consent').toEqual([]);
	});
});
