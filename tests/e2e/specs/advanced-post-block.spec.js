// Editor → front end, the way a user meets the block:
//  1. insert "Advanced Posts", pick the Grid layout, the preview lists the posts; turn on
//     pagination and publish
//  2. the published page renders the posts and pages through them over REST
//  3. a page with the frontend filter narrows the posts by category
//  4. default colours stay as they were until a Global Colors palette is saved, then follow it
//  5. the Featured and New badges show on the posts that earn them, and nowhere while they are off
//
// Every post, term and page made here is deleted again by id, so the suite can also run
// against a real development site (WP_BASE_URL), not only the throwaway wp-env one.
const { test, expect } = require('@playwright/test');

const PREFIX = 'APB e2e';
const created = { posts: [], pages: [], categories: [] };

// The post editor renders blocks inside an iframe when every registered block supports it; fall back to the page otherwise.
const canvas = async page => {
	const iframe = page.locator('iframe[name="editor-canvas"]');
	return (await iframe.count()) ? page.frameLocator('iframe[name="editor-canvas"]') : page;
};

const collectPageErrors = page => {
	const errors = [];
	page.on('pageerror', err => errors.push(err.message));
	return errors;
};

// ?rest_route= works with plain permalinks too (wp-env's default), /wp-json/ does not
const rest = async (page, method, route, data) => {
	if (!rest.nonce) {
		await page.goto('/wp-admin/');
		rest.nonce = (await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
	}
	// Some servers (nginx on Local) refuse DELETE on "/"; WordPress honours the override header on a POST.
	const headers = { 'X-WP-Nonce': rest.nonce, ...('DELETE' === method ? { 'X-HTTP-Method-Override': 'DELETE' } : {}) };
	const response = await page.request.fetch(`/?rest_route=${route}`, { method: 'DELETE' === method ? 'POST' : method, headers, data });
	expect(response.ok(), `${method} ${route}: ${await response.text()}`).toBeTruthy();
	return response.json();
};

const pageMarkup = attrs => `<!-- wp:ap-block/posts ${JSON.stringify(attrs)} /-->`;

// beforeAll/afterAll get a bare browser: give their context the project's site and admin session
const adminPage = async browser => {
	const { baseURL, storageState, ignoreHTTPSErrors } = test.info().project.use;
	const context = await browser.newContext({ baseURL, storageState, ignoreHTTPSErrors });
	return context.newPage();
};

// Titles of the posts the block is showing
const titles = block => block.locator('.apbTitle').allInnerTexts();

test.describe.configure({ mode: 'serial' });

test.describe('Advanced Post Block', () => {
	let pageUrl;

	test.beforeAll(async ({ browser }) => {
		const page = await adminPage(browser);
		rest.nonce = null;

		const news = await rest(page, 'POST', '/wp/v2/categories', { name: `${PREFIX} News ${Date.now()}` });
		const tips = await rest(page, 'POST', '/wp/v2/categories', { name: `${PREFIX} Tips ${Date.now()}` });
		created.categories.push(news.id, tips.id);

		// Five posts in the past (a future date would schedule them), so the order is predictable: 5, 4, 3, 2, 1
		for (let i = 1; i <= 5; i++) {
			const post = await rest(page, 'POST', '/wp/v2/posts', {
				title: `${PREFIX} post ${i}`,
				status: 'publish',
				date: `2020-01-0${i}T10:00:00`,
				categories: [i <= 3 ? news.id : tips.id]
			});
			created.posts.push(post.id);
		}
		await page.context().close();
	});

	test.afterAll(async ({ browser }) => {
		const page = await adminPage(browser);
		rest.nonce = null;
		for (const id of created.pages) await rest(page, 'DELETE', `/wp/v2/pages/${id}&force=true`);
		for (const id of created.posts) await rest(page, 'DELETE', `/wp/v2/posts/${id}&force=true`);
		for (const id of created.categories) await rest(page, 'DELETE', `/wp/v2/categories/${id}&force=true`);
		await page.context().close();
	});

	test('inserts the block, previews the posts and publishes', async ({ page }) => {
		const errors = collectPageErrors(page);

		// Edit a draft made over REST, not post-new.php: a brand-new page opens the "Choose a pattern" modal when
		// the theme has starter patterns (Twenty Twenty-Five, wp-env's default), and it covers the inserter.
		const draft = await rest(page, 'POST', '/wp/v2/pages', { title: `${PREFIX} editor page`, status: 'draft' });
		created.pages.push(draft.id);

		// Should the modal show anyway, close it whenever it appears (it opens late, once the previews load)
		await page.addLocatorHandler(page.getByRole('dialog', { name: /choose a pattern/i }), async dialog => {
			await dialog.getByRole('button', { name: /close/i }).click();
		});

		await page.goto(`/wp-admin/post.php?post=${draft.id}&action=edit`);
		// Skip the welcome guide; both preference scopes have been used across WordPress versions
		await page.waitForFunction(() => window.wp?.data?.dispatch('core/preferences'));
		await page.evaluate(() => {
			const prefs = window.wp.data.dispatch('core/preferences');
			prefs.set('core/edit-post', 'welcomeGuide', false);
			prefs.set('core', 'welcomeGuide', false);
			prefs.set('core', 'enableChoosePatternModal', false);
		});
		await page.getByRole('dialog', { name: /welcome/i }).getByRole('button', { name: /close/i }).click({ timeout: 3_000 }).catch(() => {});

		await page.getByRole('button', { name: /block inserter/i }).first().click();
		await page.getByRole('searchbox', { name: /search/i }).fill('Advanced Posts');
		await page.getByRole('option', { name: 'Advanced Posts', exact: true }).click();
		// The inserter's hover preview can stay open over the canvas; moving the pointer away closes it
		await page.mouse.move(0, 0);

		const editor = await canvas(page);
		const block = editor.locator('[data-type="ap-block/posts"]').first();
		await expect(block).toBeVisible();

		// A new block asks for a layout first
		await block.locator('.apbLayout', { has: editor.locator('.label', { hasText: /^Grid$/ }) }).first().click();
		await expect(block.locator('.apbTitle').first(), 'the preview lists posts').toBeVisible({ timeout: 30_000 });

		// Two per page with numbered pages, and only this test's posts
		await page.evaluate(({ categories }) => {
			const { select, dispatch } = window.wp.data;
			const apb = select('core/block-editor').getBlocks().find(b => 'ap-block/posts' === b.name);
			dispatch('core/block-editor').updateBlockAttributes(apb.clientId, {
				postsPerPage: 2,
				selectedCategories: categories,
				loadMore: { ...apb.attributes.loadMore, type: 'pagination' }
			});
		}, { categories: created.categories });

		await expect.poll(() => titles(block), { message: 'the preview follows the query' }).toEqual([`${PREFIX} post 5`, `${PREFIX} post 4`]);
		await expect(block.locator('.apbPageNumber-3')).toBeVisible();

		await page.getByRole('button', { name: 'Publish', exact: true }).click();
		await page.getByLabel('Editor publish').getByRole('button', { name: 'Publish', exact: true }).click();
		// Not the "View page" link: the admin bar of an existing draft already has one
		await expect.poll(() => page.evaluate(() => {
			const editor = window.wp.data.select('core/editor');
			return !editor.isSavingPost() && editor.getCurrentPostAttribute('status');
		}), { message: 'the draft is published' }).toBe('publish');
		pageUrl = `/?page_id=${draft.id}`;

		expect(errors, 'uncaught JS errors in the editor').toEqual([]);
	});

	test('renders the published page and pages through the posts', async ({ page }) => {
		test.skip(!pageUrl, 'depends on the editor test');
		const errors = collectPageErrors(page);

		await page.goto(pageUrl);
		const block = page.locator('.wp-block-ap-block-posts').first();

		await expect.poll(() => titles(block)).toEqual([`${PREFIX} post 5`, `${PREFIX} post 4`]);
		await expect(block, 'view.js reads the signed request and removes it').not.toHaveAttribute('data-request', /.+/);

		await block.locator('.apbPageNumber-3').click();
		await expect.poll(() => titles(block), { message: 'page 3 comes from the REST route' }).toEqual([`${PREFIX} post 1`]);
		await expect(block.locator('.apbPageNumber-3')).toHaveClass(/apbActivePage/);

		expect(errors, 'uncaught JS errors on the front end').toEqual([]);
	});

	test('filters the posts by category on the front end', async ({ page }) => {
		const errors = collectPageErrors(page);

		const made = await rest(page, 'POST', '/wp/v2/pages', {
			title: `${PREFIX} filter page`,
			status: 'publish',
			content: pageMarkup({
				layout: 'grid',
				postsPerPage: 10,
				selectedCategories: created.categories,
				frontendFilter: { enabled: true, taxonomies: [{ taxonomy: 'category', allLabel: 'All', hideEmpty: true }] }
			})
		});
		created.pages.push(made.id);

		await page.goto(`/?page_id=${made.id}`);
		const block = page.locator('.wp-block-ap-block-posts').first();
		await expect.poll(() => titles(block)).toHaveLength(5);

		await block.locator('.apbFilterItem', { hasText: `${PREFIX} Tips` }).click();
		await expect.poll(() => titles(block), { message: 'only the Tips posts are left' }).toEqual([`${PREFIX} post 5`, `${PREFIX} post 4`]);
		await expect(block.locator('.apbFilterResultCount')).toHaveText(/^2 /);

		await block.locator('.apbFilterItem', { hasText: /^All$/ }).click();
		await expect.poll(() => titles(block)).toHaveLength(5);

		expect(errors, 'uncaught JS errors on the front end').toEqual([]);
	});

	// Badges: decided in the browser from what the server says about each post.
	test('shows the Featured and New badges on the posts that earn them', async ({ page }) => {
		const errors = collectPageErrors(page);

		// One sticky post from 2020 and one published just now; the other posts earn nothing
		const stickyId = created.posts[2];
		const fresh = await rest(page, 'POST', '/wp/v2/posts', { title: `${PREFIX} fresh post`, status: 'publish', categories: [created.categories[0]] });
		created.posts.push(fresh.id);
		await rest(page, 'POST', `/wp/v2/posts/${stickyId}`, { sticky: true });

		try {
			const query = { layout: 'grid', postsPerPage: 10, selectedCategories: created.categories };
			const made = await rest(page, 'POST', '/wp/v2/pages', {
				title: `${PREFIX} badges page`,
				status: 'publish',
				// Only what was changed is saved; everything else comes from the defaults
				content: [pageMarkup({ ...query, badges: { enabled: true } }), pageMarkup(query)].join('\n\n')
			});
			created.pages.push(made.id);

			await page.goto(`/?page_id=${made.id}`);
			const [withBadges, without] = [page.locator('.wp-block-ap-block-posts').nth(0), page.locator('.wp-block-ap-block-posts').nth(1)];
			await expect.poll(() => titles(withBadges)).toHaveLength(6);
			await expect.poll(() => titles(without)).toHaveLength(6);

			const badgesOf = id => withBadges.locator(`.apbPost-${id} .apbBadge`).allInnerTexts();
			expect(await badgesOf(stickyId), 'the sticky post is Featured').toEqual(['Featured']);
			expect(await badgesOf(fresh.id), 'the post published just now is New').toEqual(['New']);
			expect(await badgesOf(created.posts[0]), 'an old post that is not sticky has no badge').toEqual([]);
			// These posts have no feature image, so the badges sit above the title
			await expect(withBadges.locator(`.apbPost-${stickyId} .apbText > .apbBadges.inContent`)).toBeVisible();
			await expect(without.locator('.apbBadge'), 'badges are off unless turned on').toHaveCount(0);
		} finally {
			// Deleting a post does not take it off the sticky list
			await rest(page, 'POST', `/wp/v2/posts/${stickyId}`, { sticky: false });
		}

		expect(errors, 'uncaught JS errors on the front end').toEqual([]);
	});

	// Global Colors: a block's default colours follow the site palette, but only once an administrator saves one.
	// The site's own palette is put back afterwards, so this can run against a real development site too.
	test.describe('Global Colors', () => {
		// The palette is the color_palette key of the plugin's options
		const OPTION = 'apb_options';
		const KEY = 'color_palette';
		const primary = 'rgb(47, 125, 79)'; // #2f7d4f, the palette saved below
		const heading = 'rgb(19, 36, 22)'; // #132416
		let saved; // what the site had: undefined until read, null when no palette was saved
		let pageId;

		// Saves a palette, or removes it with null
		const settings = async (page, palette) => {
			const data = { [OPTION]: { [KEY]: palette } };
			await rest(page, 'GET', '/wp/v2/settings'); // sets the nonce
			const response = await page.request.post('/?rest_route=/wp/v2/settings', { headers: { 'X-WP-Nonce': rest.nonce }, data });
			return { status: response.status(), body: await response.json() };
		};

		const readColors = page => page.evaluate(() => {
			const css = el => el ? { color: getComputedStyle(el).color, bg: getComputedStyle(el).backgroundColor } : null;
			const [plain, picked] = [...document.querySelectorAll('.wp-block-ap-block-posts')];
			return {
				printed: getComputedStyle(document.documentElement).getPropertyValue('--apb-color-primary').trim(),
				plain: css(plain.querySelector('.apbReadMore a')),
				picked: css(picked.querySelector('.apbReadMore a')),
				title: getComputedStyle(plain.querySelector('.apbTitle a, .apbTitle')).color,
				reference: getComputedStyle(picked.querySelector('.apbTitle a, .apbTitle')).color
			};
		});

		test.beforeAll(async ({ browser }) => {
			const page = await adminPage(browser);
			rest.nonce = null;
			saved = (await rest(page, 'GET', '/wp/v2/settings'))[OPTION]?.[KEY] || null;
			expect((await settings(page, null)).status, 'the site palette is removed for the tests').toBe(200);

			// One block left on its defaults, one with colours picked by hand. "--" is escaped inside a
			// block comment, as the editor does.
			const query = { layout: 'grid', postsPerPage: 2, selectedCategories: created.categories };
			const content = [
				pageMarkup(query),
				pageMarkup({ ...query, readMoreColors: { color: '#ffffff', bg: '#010203' }, titleColor: 'var(--apb-color-primary, rgb(1, 2, 3))' })
			].join('\n\n').replace(/--apb/g, '\\u002d\\u002dapb');
			const made = await rest(page, 'POST', '/wp/v2/pages', { title: `${PREFIX} global colors page`, status: 'publish', content });
			created.pages.push(made.id);
			pageId = made.id;
			await page.context().close();
		});

		test.afterAll(async ({ browser }) => {
			const page = await adminPage(browser);
			rest.nonce = null;
			const { status } = await settings(page, saved);
			expect(status, 'the site palette is put back').toBe(200);
			await page.context().close();
		});

		test('keeps the colours a block always had until a palette is saved', async ({ page }) => {
			const errors = collectPageErrors(page);
			await page.goto(`/?page_id=${pageId}`);
			await expect.poll(() => page.locator('.apbReadMore a').count()).toBe(4);

			const colors = await readColors(page);
			expect(colors.printed, 'no palette is printed').toBe('');
			expect(colors.plain, 'the default Read More button is unchanged').toEqual({ color: 'rgb(255, 255, 255)', bg: 'rgb(20, 110, 245)' });
			expect(colors.picked, 'a picked colour stays').toEqual({ color: 'rgb(255, 255, 255)', bg: 'rgb(1, 2, 3)' });
			expect(colors.reference, 'a palette reference uses the colour saved with it').toBe('rgb(1, 2, 3)');
			expect(colors.title, 'the title keeps the theme colour').not.toBe(heading);

			expect(errors, 'uncaught JS errors on the front end').toEqual([]);
		});

		test('follows the palette once an administrator saves one', async ({ page }) => {
			const errors = collectPageErrors(page);
			const { status } = await settings(page, { colors: { primary: '#2f7d4f', 'on-primary': '#fffff0', heading: '#132416' } });
			expect(status).toBe(200);

			await page.goto(`/?page_id=${pageId}`);
			await expect.poll(() => page.locator('.apbReadMore a').count()).toBe(4);

			const colors = await readColors(page);
			expect(colors.printed, 'the palette is printed').toBe('#2f7d4f');
			expect(colors.plain, 'the default colours follow the palette').toEqual({ color: 'rgb(255, 255, 240)', bg: primary });
			expect(colors.picked, 'a picked colour still stays').toEqual({ color: 'rgb(255, 255, 255)', bg: 'rgb(1, 2, 3)' });
			expect(colors.reference, 'a palette reference follows the palette').toBe(primary);
			expect(colors.title, 'the title follows Heading').toBe(heading);

			expect(errors, 'uncaught JS errors on the front end').toEqual([]);
		});
	});
});
