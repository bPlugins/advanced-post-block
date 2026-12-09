// A clean install, the way a WordPress.org reviewer tries it (3D Viewer's clean-install test).
//
// CI runs it on the declared minimum PHP and on 8.3, with WP_DEBUG and WP_DEBUG_DISPLAY on, so a
// notice prints straight into the page. It activates the plugin from wp-admin, then opens the
// plugin's screens, the block editor and a page with the block, and fails on:
//  - output during activation, or an error page after it;
//  - another plugin (Hello Dolly) losing its active state;
//  - a PHP error, warning, notice or deprecation from the plugin's files, on screen or in debug.log;
//  - a JS error thrown from the plugin's scripts;
//  - a 4xx for any of the plugin's files (an asset still enqueued but missing from the zip);
//  - free builds: an iframe in the plugin's admin screens (guideline 7: link out instead).
// debug.log needs the must-use plugin in tests/e2e/mu-plugins; elsewhere that part is skipped.
const { test, expect } = require('@playwright/test');

const SLUG = process.env.PLUGIN_SLUG || 'advanced-post-block';
const MAIN_FILE = process.env.PLUGIN_MAIN_FILE || 'plugin.php';
const FREE_BUILD = 'false' !== process.env.FREE_BUILD;
const BLOCK = 'ap-block/posts';
const CPT = 'apb';
const PREFIX = 'APB clean install';
const IGNORE = process.env.DEBUG_IGNORE && '^$' !== process.env.DEBUG_IGNORE ? new RegExp(process.env.DEBUG_IGNORE) : null;
const OWN = `/plugins/${SLUG}/`;

const created = { pages: [] };

const rest = async (page, method, route, data) => {
	if (!rest.nonce) {
		await page.goto('/wp-admin/');
		rest.nonce = (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
	}
	const override = 'DELETE' === method ? { 'X-HTTP-Method-Override': 'DELETE' } : {};
	return page.request.fetch(`/?rest_route=${route}`, { method: 'GET' === method ? 'GET' : 'POST', headers: { 'X-WP-Nonce': rest.nonce, ...override }, data });
};

const restOk = async (page, method, route, data) => {
	const response = await rest(page, method, route, data);
	expect(response.ok(), `${method} ${route}: ${await response.text()}`).toBeTruthy();
	return response.json();
};

// PHP errors printed into the page (WP_DEBUG_DISPLAY) that come from the plugin's own files
const phpOutput = async page => {
	const text = (await page.locator('body').innerText().catch(() => '')) || '';
	const found = text.match(/(Fatal error|Parse error|Warning|Notice|Deprecated|Strict Standards|Uncaught \w+):?\s+[^\n]*?(in|thrown in) \S+ on line \d+|thrown in \S+ on line \d+/g) || [];
	const own = found.filter(line => line.includes(OWN) && !(IGNORE && IGNORE.test(line)));
	// A fatal error with display off elsewhere still ends on WordPress's error page
	if (/There has been a critical error on this website/i.test(text)) {
		own.push('WordPress shows "There has been a critical error on this website"');
	}
	return own;
};

test.describe('Clean install', () => {
	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage();
		for (const id of created.pages) {
			await rest(page, 'DELETE', `/wp/v2/pages/${id}&force=true`);
		}
		if (created.helloWasInactive) {
			await rest(page, 'POST', '/wp/v2/plugins/hello', { status: 'inactive' });
		}
		await page.close();
	});

	test('activates quietly and every screen stays free of errors', async ({ page, context }) => {
		test.setTimeout(240_000);
		const problems = [];
		let where = 'start';
		page.on('pageerror', error => {
			const stack = `${error.stack || ''}`;
			if (stack.includes(OWN)) {
				problems.push(`${where}: JS error from the plugin: ${error.message.slice(0, 160)}`);
			} else {
				test.info().annotations.push({ type: 'note', description: `${where}: JS error elsewhere: ${error.message.slice(0, 120)}` });
			}
		});
		context.on('response', response => {
			if (response.url().includes(OWN) && 400 <= response.status()) {
				problems.push(`${where}: ${response.status()} for ${response.url().replace(/^https?:\/\/[^/]+/, '').slice(0, 140)}`);
			}
		});
		const look = async (url, name) => {
			where = name;
			const response = await page.goto(url);
			await page.waitForLoadState('load');
			if (response && 400 <= response.status()) {
				problems.push(`${name}: answers ${response.status()}`);
			}
			problems.push(...(await phpOutput(page)).map(line => `${name}: ${line.slice(0, 200)}`));
			if (FREE_BUILD && name.startsWith('admin:')) {
				const frames = await page.locator('iframe:not([name="editor-canvas"])').evaluateAll(fs => fs.map(f => f.src).filter(src => src && !src.startsWith('about:')));
				problems.push(...frames.map(src => `${name}: iframe ${src.slice(0, 120)} (link out in a new tab instead)`));
			}
		};

		// A clean slate: debug.log emptied, Hello Dolly active, the plugin inactive
		const logReadable = (await rest(page, 'DELETE', '/ci/v1/debug-log')).ok();
		const plugins = await restOk(page, 'GET', '/wp/v2/plugins');
		const own = plugins.find(p => p.plugin === `${SLUG}/${MAIN_FILE.replace(/\.php$/, '')}`);
		expect(own, `${SLUG}/${MAIN_FILE} is installed`).toBeTruthy();
		const hello = plugins.find(p => 'hello' === p.plugin);
		if (hello && 'active' !== hello.status) {
			await restOk(page, 'POST', '/wp/v2/plugins/hello', { status: 'active' });
			created.helloWasInactive = true;
		}
		if ('active' === own.status) {
			await restOk(page, 'POST', `/wp/v2/plugins/${own.plugin}`, { status: 'inactive' });
		}

		try {
			// Activate from the Plugins screen, as a person would
			where = 'activation';
			await page.goto('/wp-admin/plugins.php?plugin_status=inactive');
			const row = page.locator(`tr[data-plugin="${SLUG}/${MAIN_FILE}"]`);
			await expect(row, 'the plugin is listed on the Plugins screen').toHaveCount(1);
			const [landing] = await Promise.all([page.waitForNavigation({ timeout: 60_000 }), row.locator('.activate a').click()]);
			await page.waitForLoadState('load');
			expect.soft(landing ? landing.status() : 200, `the page after activation (${page.url()}) loads`).toBeLessThan(400);
			expect.soft(await page.locator('body').innerText(), 'activation printed output').not.toMatch(/unexpected output/i);
			problems.push(...(await phpOutput(page)).map(line => `after activation: ${line.slice(0, 200)}`));

			await page.goto('/wp-admin/plugins.php');
			await expect(page.locator(`tr[data-plugin="${SLUG}/${MAIN_FILE}"]`), 'the plugin is active').toHaveClass(/\bactive\b/);
			if (hello) {
				await expect(page.locator('tr[data-plugin="hello.php"]'), 'another plugin stays active').toHaveClass(/\bactive\b/);
			}
		} finally {
			const now = (await restOk(page, 'GET', `/wp/v2/plugins/${own.plugin}`)).status;
			if ('active' !== now) {
				await restOk(page, 'POST', `/wp/v2/plugins/${own.plugin}`, { status: 'active' });
			}
		}

		// Every screen of the plugin, the Plugins screen, the block editor and the front end
		await look('/wp-admin/plugins.php', 'admin: Plugins');
		await look(`/wp-admin/edit.php?post_type=${CPT}`, `admin: edit.php?post_type=${CPT}`);
		const menuPages = await page.locator(`#adminmenu a[href*="page=${SLUG}"]`).evaluateAll(links => [...new Set(links.map(a => a.href))]);
		for (const href of menuPages) {
			await look(href, `admin: ${href.replace(/^.*\/wp-admin\//, '')}`);
		}

		const markup = `<!-- wp:${BLOCK} /-->`;
		const published = await restOk(page, 'POST', '/wp/v2/pages', { title: `${PREFIX} ${Date.now()}`, status: 'publish', content: markup });
		const draft = await restOk(page, 'POST', '/wp/v2/pages', { title: `${PREFIX} draft ${Date.now()}`, status: 'draft', content: markup });
		created.pages.push(published.id, draft.id);

		await look(`/wp-admin/post.php?post=${draft.id}&action=edit`, 'block editor');
		const canvas = (await page.locator('iframe[name="editor-canvas"]').count()) ? page.frameLocator('iframe[name="editor-canvas"]') : page;
		await expect(canvas.locator(`[data-type="${BLOCK}"]`).first(), 'the block loads in the editor').toBeVisible({ timeout: 60_000 });
		await page.waitForTimeout(2000);

		await look(published.link, 'front end');
		await expect(page.locator(`.wp-block-${BLOCK.replace('/', '-')}`).first(), 'the block renders').toBeAttached();

		// debug.log, which also catches what happened in REST and AJAX requests
		if (logReadable) {
			const lines = await restOk(page, 'GET', '/ci/v1/debug-log');
			const own = lines.filter(line => /PHP (Fatal|Parse|Warning|Notice|Deprecated)/i.test(line) && line.includes(OWN) && !(IGNORE && IGNORE.test(line)));
			problems.push(...own.map(line => `debug.log: ${line.slice(0, 200)}`));
		} else {
			test.info().annotations.push({ type: 'note', description: 'debug.log not checked: tests/e2e/mu-plugins is not loaded on this site.' });
		}

		test.info().annotations.push({ type: 'note', description: `PHP ${process.env.PHP_VERSION || '?'}; ${menuPages.length + 5} screens checked.` });
		expect(problems, 'a clean install shows no errors').toEqual([]);
	});
});
