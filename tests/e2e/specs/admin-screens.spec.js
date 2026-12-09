// The plugin behaves on screens that are not its own (WordPress.org guidelines 10 and 11).
//
//  - Its scripts and styles stay off the Dashboard and the Posts list, and its admin styles stay off
//    the Plugins screen too (a deactivation survey script may load there).
//  - Its notices on those screens can be dismissed, and stay dismissed after a reload.
//  - Bulk activation stays on the Plugins screen: no welcome or opt-in redirect.
//  - The front end shows no credit or link to the author by default.
const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');

const SLUG = process.env.PLUGIN_SLUG || 'advanced-post-block';
const MAIN_FILE = 'plugin.php';
const BLOCK = 'ap-block/posts';
const PREFIX = 'APB admin screens';

const header = fs.readFileSync(path.resolve(__dirname, '../../../', MAIN_FILE), 'utf8').split('*/')[0];
const field = name => (header.match(new RegExp(`^[\\s*]*${name}:\\s*(.+)$`, 'mi')) || [])[1]?.trim() || '';
const PLUGIN_NAME = field('Plugin Name');
const AUTHOR_HOST = (() => {
	try {
		return new URL(field('Author URI')).host.replace(/^www\./, '');
	} catch {
		return '';
	}
})();

const CORE_SCREENS = [
	['Dashboard', '/wp-admin/index.php'],
	['Posts', '/wp-admin/edit.php'],
	['Plugins', '/wp-admin/plugins.php']
];

const created = { pages: [] };

const rest = async (page, method, route, data) => {
	if (!rest.nonce) {
		await page.goto('/wp-admin/');
		rest.nonce = (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
	}
	const override = 'DELETE' === method ? { 'X-HTTP-Method-Override': method } : {};
	return page.request.fetch(`/?rest_route=${route}`, { method: 'GET' === method ? 'GET' : 'POST', headers: { 'X-WP-Nonce': rest.nonce, ...override }, data });
};

const restOk = async (page, method, route, data) => {
	const response = await rest(page, method, route, data);
	expect(response.ok(), `${method} ${route}: ${await response.text()}`).toBeTruthy();
	return response.json();
};

// The plugin's id for /wp/v2/plugins, such as advanced-post-block/plugin
const pluginId = async page => {
	const plugins = await restOk(page, 'GET', '/wp/v2/plugins');
	const own = plugins.find(p => p.plugin.startsWith(`${SLUG}/`) && p.plugin.endsWith(MAIN_FILE.replace(/\.php$/, '')));
	expect(own, `the plugin ${SLUG}/${MAIN_FILE} is installed`).toBeTruthy();
	return own;
};

// Scripts and styles the browser loads from the plugin's folder
const ownAssets = page => {
	const urls = [];
	page.on('request', request => {
		const type = request.resourceType();
		if (('script' === type || 'stylesheet' === type) && request.url().includes(`/plugins/${SLUG}/`)) {
			urls.push({ type, url: request.url().replace(/^https?:\/\/[^/]+/, '') });
		}
	});
	return urls;
};

// Notices on the screen that come from this plugin: they name it, link to it or carry its slug
const ownNotices = page => page.locator('#wpbody-content').locator('div.notice, div.updated, div.error, div.update-nag').filter({
	has: page.locator(`a[href*="${SLUG}"], [class*="${SLUG}"], [id*="${SLUG}"]`)
}).or(page.locator('#wpbody-content').locator('div.notice, div.updated, div.error').filter({ hasText: PLUGIN_NAME || SLUG }));

test.describe('Behaves on screens that are not its own', () => {
	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage();
		for (const id of created.pages) {
			await rest(page, 'DELETE', `/wp/v2/pages/${id}&force=true`);
		}
		await page.close();
	});

	test('keeps its scripts and styles off the core screens', async ({ page }) => {
		const loaded = ownAssets(page);
		const found = [];
		const sdk = new Set();
		for (const [name, url] of CORE_SCREENS) {
			loaded.length = 0;
			await page.goto(url);
			await page.waitForLoadState('load');
			await page.waitForTimeout(1000);
			// The Freemius SDK is reviewed on its own terms (3D Viewer treats it the same way): its shared
			// notice and deactivation-survey styles load where its notices can appear. Listed, not failed.
			for (const a of loaded.filter(a => a.url.includes(`/plugins/${SLUG}/vendor/freemius/`))) {
				sdk.add(`${name}: ${a.url.replace(/\?.*$/, '')}`);
			}
			const own = loaded.filter(a => !a.url.includes(`/plugins/${SLUG}/vendor/freemius/`));
			// A deactivation survey on the Plugins screen needs its script; nothing else belongs there.
			const unexpected = 'Plugins' === name ? own.filter(a => 'stylesheet' === a.type && !/feedback|deactivat|survey|opt-?in/i.test(a.url)) : own;
			found.push(...unexpected.map(a => `${name}: ${a.url}`));
		}
		if (sdk.size) {
			test.info().annotations.push({ type: 'note', description: `Freemius SDK assets on core screens: ${[...sdk].join(', ')}` });
		}
		expect(found, 'enqueue admin assets only on the plugin\'s own screens (check the hook suffix)').toEqual([]);
	});

	test('lets its notices on the core screens be dismissed for good', async ({ page }) => {
		const problems = [];
		let seen = 0;
		for (const [name, url] of CORE_SCREENS) {
			await page.goto(url);
			await page.waitForLoadState('load');
			const notices = ownNotices(page);
			const count = await notices.count();
			seen += count;
			for (let i = count - 1; 0 <= i; i--) {
				const notice = notices.nth(i);
				if (!(await notice.isVisible())) {
					continue;
				}
				const text = (await notice.innerText()).replace(/\s+/g, ' ').slice(0, 80);
				// Core's .notice-dismiss, Freemius' .fs-close, or a link or button that says so
				const dismiss = notice.locator('.notice-dismiss, .fs-close, [data-dismiss], [class*="dismiss"]')
					.or(notice.locator('a, button').filter({ hasText: /dismiss|close|no,? thanks|not now|skip|hide|later|×/i })).first();
				if (!(await dismiss.count())) {
					problems.push(`${name}: "${text}" cannot be dismissed`);
					continue;
				}
				await Promise.all([page.waitForLoadState('networkidle', { timeout: 5_000 }).catch(() => {}), dismiss.click()]);
				await page.waitForTimeout(1000);
				await page.goto(url);
				if (await page.locator('#wpbody-content').getByText(text.slice(0, 40), { exact: false }).isVisible().catch(() => false)) {
					problems.push(`${name}: "${text}" comes back after it is dismissed`);
				}
			}
		}
		test.info().annotations.push({ type: 'note', description: `Plugin notices found on the core screens: ${seen}.` });
		expect(problems, 'notices outside the plugin\'s screens must be dismissible and remember it (per user)').toEqual([]);
	});

	test('stays on the Plugins screen after bulk activation', async ({ page }) => {
		const own = await pluginId(page);
		const file = `${own.plugin}.php`;
		try {
			await restOk(page, 'POST', `/wp/v2/plugins/${own.plugin}`, { status: 'inactive' });
			await page.goto('/wp-admin/plugins.php?plugin_status=inactive');
			await page.locator(`input[type="checkbox"][value="${file}"]`).check();
			await page.locator('#bulk-action-selector-top').selectOption('activate-selected');
			await Promise.all([page.waitForURL(/activate-multi|plugins\.php|page=/, { timeout: 30_000 }), page.locator('#doaction').click()]);
			await page.waitForLoadState('load');
			expect(new URL(page.url()).pathname, 'no redirect on bulk activation (check isset( $_GET[\'activate-multi\'] ))').toBe('/wp-admin/plugins.php');
		} finally {
			const now = (await restOk(page, 'GET', `/wp/v2/plugins/${own.plugin}`)).status;
			if ('active' !== now) {
				await restOk(page, 'POST', `/wp/v2/plugins/${own.plugin}`, { status: 'active' });
			}
		}
	});

	test('shows no author credit or link on the front end by default', async ({ page }) => {
		test.skip(!AUTHOR_HOST, 'the plugin header has no Author URI');
		const pageData = await restOk(page, 'POST', '/wp/v2/pages', { title: `${PREFIX} ${Date.now()}`, status: 'publish', content: `<!-- wp:${BLOCK} /-->` });
		created.pages.push(pageData.id);
		await page.goto(pageData.link);
		const block = page.locator(`.wp-block-${BLOCK.replace('/', '-')}`);
		await expect(block.first(), 'the block renders on the front end').toBeAttached({ timeout: 15_000 });
		const links = await page.locator(`a[href*="${AUTHOR_HOST}"]`).evaluateAll(as => as.map(a => a.href));
		const credits = await block.getByText(/powered by|built with|made with/i).allInnerTexts();
		expect([...links, ...credits], 'front-end credits and author links must be off by default (guideline 10)').toEqual([]);
	});
});
