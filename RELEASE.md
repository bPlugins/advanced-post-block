# Release process

Branches: `development` (all files, daily work) → `testing` (shipping files only, generated) → tag `x.y.z` → `main` (released source).

## One-time setup
1. `git checkout -b development && git push -u origin development` (and make it the default branch on GitHub)
2. GitHub → Settings → Actions → General → Workflow permissions → **Read and write**
3. Free plugin only: Settings → Secrets → `SVN_USERNAME`, `SVN_PASSWORD` (wordpress.org committer)
4. Optional but recommended: `brew install gh && gh auth login` (lets `npm run release` verify the testing run is green)

## Every release
1. On `development`: bump `Version:` and the `APB_VERSION` define in `plugin.php`, and `Stable tag:` + changelog in `readme.txt`. Commit.
2. **Build from a released bpl-tools version.** `npm run ship` refuses unless `../bpl-tools` is clean and checked out at a `vX.Y.Z` tag on GitHub, because the release must be rebuildable from the public source. If this release needs bpl-tools changes, commit them there, list them under Unreleased in its `CHANGELOG.md` and run `npm run release:patch` (or `:minor` / `:major`) in bpl-tools first. Otherwise check out its latest release.
3. `npm run ship` → bundle, record the bpl-tools version in `.bpl-tools-ref` (and `readme.txt` → Source Code, where it has that line), commit the rebuilt `build/` + `languages/`, push development, copy shipping files to `testing`, push.
   (`npm run push:testing` alone if you already shipped and committed. It checks that `.bpl-tools-ref` still matches the bpl-tools checkout, and tells you to re-run `npm run ship` if not.)
4. Watch Actions → **Testing branch**: lint + coding standards (`phpcs.xml.dist`) + PHP 7.4 compatibility, Plugin Check, WP-CLI smoke, PHPUnit (`tests/php`) and Playwright e2e (`tests/e2e`). wp-env runs on PHP 7.4 + 8.3; e2e on 8.3. Mondays 03:00 UTC the last `testing` tree is re-run against current WordPress.
5. Green → `npm run release` → confirms the recorded bpl-tools version is tagged on GitHub, tags `testing` as the version, fast-forwards `main`.
   Actions → **Release** re-runs the checks on the tag and publishes the GitHub Release
   (free plugin: also commits to WordPress.org SVN).

## Tests, locally
- Coding standards: `~/.composer/vendor/bin/phpcs` (or `phpcbf` to auto-fix) in the plugin folder; the ruleset is `phpcs.xml.dist`.
- PHPUnit: `composer install -d tests/php`, then with the WordPress test suite checked out: `WP_TESTS_DIR=/path/to/wordpress-develop/tests/phpunit tests/php/vendor/bin/phpunit -c tests/php/phpunit.xml.dist`.
- Playwright: `cd tests/e2e && npm ci && npx playwright install chromium`, then against a site with the plugin active: `WP_BASE_URL=https://plugins.local WP_USERNAME=... WP_PASSWORD=... npx playwright test` (`npm run report` opens the HTML report).

Shipping list lives in two places — keep them in sync: `package.json` → `zip`, and `SHIP=(...)` in `bin/push-testing.sh` + `bin/release.sh`.

The e2e suite creates its own posts, categories and pages and deletes them again by id, so it is safe to point at a development site. Local's self-signed certificate is accepted (`ignoreHTTPSErrors`); pass `CHROMIUM_PATH` to use an already-installed Chromium.
