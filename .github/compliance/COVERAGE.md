# WordPress.org compliance checklist: what CI checks

This file maps each item in the team's *WordPress.org Plugin Compliance Checklist* (Dec 6, 2026) to the CI gate that enforces it. Every gate runs on every push and pull request (`ci.yml`, on the checkout reduced to what the zip ships), on the `testing` branch and on release tags (see `.github/workflows/checks.yml`).

**Where each gate lives**
- `guidelines <check>` is `python3 .github/compliance/guidelines.py <check>`, run by the `guidelines` job. Add `--free` for a WordPress.org build, and `--offline` to skip the checks that call WordPress.org.
- `e2e outside-requests` and `e2e admin-screens` are the specs in `tests/e2e/specs/`.
- `PCP` is WordPress.org's Plugin Check in strict mode (the `plugin-check` job). `phpcs` is the `lint` job: `php -l` on every PHP version from Requires PHP to 8.5, WordPress Coding Standards + PHPCompatibilityWP from Requires PHP, and `escaping.xml` (escaping and translation calls in every shipped file, `vendor/` included, `phpcs:ignore` not honoured). `smoke` is the `wpcli` job, which fails on any PHP notice.
- `e2e clean-install` activates the plugin from wp-admin on PHP 7.4 and 8.3 with `WP_DEBUG_DISPLAY` on. `coexistence` runs free and Pro side by side in both load orders. `js` (in `ci.yml`) runs ESLint, `tests/js` and a fresh build.
- `allow.txt` lists the guideline errors a person has reviewed and accepted, each with its reason. `regressions.txt` holds patterns that must, or must never, come back.

**Status**
- **✔** CI fails when the rule is broken.
- **◐** CI catches the common cases, or only warns. A person still checks the rest.
- **✖** A person must check it at release sign-off.

## Part 1: The 18 guidelines

| # | Item | Status | Gate |
|---|---|---|---|
| 1 | Header and readme declare the same GPL-compatible licence | ✔ | guidelines readme |
| 1 | No known non-GPL library (GSAP, Highcharts, Fancybox 4/5, Font Awesome Pro) | ✔ | guidelines package |
| 1 | Every bundled library, font, icon and image is GPL-compatible and listed in the readme | ◐ | guidelines readme --free (Third-Party Libraries section required; each `X.Y.Z, \`path\`` line must match the file); review licences of new files |
| 2 | Removed code has not come back; no hidden switches that re-enable it | ◐ | guidelines trialware (filters that unlock features); review |
| 3 | Stable tag exists in /tags; WordPress.org copy is the latest release | ◐ | guidelines readme (Stable tag = Version); `release.yml` tags SVN |
| 4 | No obfuscation | ◐ | PCP; guidelines code (eval) |
| 4 | `build/` ships with `src/` + `package.json`, or the readme links a public repo | ✔ | guidelines package --free |
| 4 | The public repo has a tag for every version | ◐ | guidelines readme --free (the Source Code link must point at `tree/<Stable tag>`); `npm run release` tags it |
| 5 | No licence checks, Pro flags or Pro-only code in the free build | ✔ | guidelines trialware (+ `pro-markers.txt`) |
| 5 | No locked UI, caps, blurred cards or "locked" wording | ◐ | trialware markers (`isPremium`/`isPro`, the bpl-tools lock and ad components, readonly/disabled on `!isPremium`; plain "available in Pro" notes and panels are allowed); "locked" inside translation calls and gating words in the `.pot` warn; review the UI |
| 6 | Every outside host is described under `== External services ==` | ✔ | guidelines hosts; e2e outside-requests (hosts the browser contacts must be in the readme) |
| 6 | Terms and Privacy links open | ✔ | guidelines links (404/410/DNS fail) |
| 6 | The readme says who triggers each call and what is sent | ✖ | Review |
| 7 | Nothing goes out before opt-in: admin screens, editor, Template Library, front end | ✔ | e2e outside-requests (browser + PHP via the mu-plugin) |
| 7 | No Google Fonts, CDN assets or remote images without consent | ✔ | e2e outside-requests; guidelines code (remote enqueue) |
| 7 | No bundled library that phones home (SweetAlert2 11.4.9–11.22.3) | ✔ | guidelines package |
| 7 | Freemius: `'pricing' => false` in the free build, `is_premium` false, uninstall through `after_uninstall`, not a root `uninstall.php` | ✔ | guidelines freemius |
| 8 | No custom updater, no downloading or installing code | ✔ | guidelines code --free |
| 8 | No JS/CSS/fonts from CDNs | ✔ | guidelines code (enqueue); guidelines hosts; e2e outside-requests |
| 8 | No iframes of your own admin pages; no remote data lists | ◐ | guidelines code --free (iframes, video embeds, Freemius Checkout JS); e2e clean-install (iframes on the plugin's screens); review remote lists |
| 9 | No keyword stuffing, fake reviews, sockpuppets, legal-compliance claims | ◐ | guidelines readme warns on "official", "#1", "guaranteed", "GDPR compliant"; Parts 5 and 6 |
| 10 | No front-end credit or author link by default | ✔ | e2e admin-screens |
| 11 | Plugin assets stay off the Dashboard, Posts and Plugins screens | ✔ | e2e admin-screens |
| 11 | Notices on core screens are dismissible and stay dismissed | ✔ | e2e admin-screens (only notices that name or link the plugin) |
| 11 | No redirect on bulk activation (`activate-multi`), SDK opt-in included | ✔ | e2e admin-screens |
| 11 | Asset version is the plugin version, never `time()` | ✔ | guidelines code |
| 11 | Menu position does not collide with core (5, 10, 14, 15, 20, 25, 60–80) | ✔ | guidelines code --free |
| 11 | Activation never deactivates another plugin | ✔ | guidelines code --free |
| 11 | Promo banners only on the plugin's pages; one top-level menu; no hiding other notices | ✖ | Review |
| 12 | 5 tags or fewer | ✔ | guidelines readme |
| 12 | No competitor tags, affiliate cloaking or links in translations | ✖ | Review |
| 13 | No bundled jQuery, React, Lodash, Moment, Backbone, Underscore, PHPMailer, SimplePie | ✔ | guidelines package (file names + licence banners) |
| 13 | Bundled libraries are on their latest version | ◐ | guidelines readme checks the listed version is the bundled one; review for newer releases |
| 14 | Release-only SVN commits with real messages | ◐ | `release.yml` commits once per tag |
| 15 | Version = Stable tag = version constant; changelog entry for the version | ✔ | guidelines readme; lint job; `release.yml` uses that entry as the release notes |
| 16 | Complete plugin at submission | ✖ | New plugins only |
| 17 | No trademark at the start of the name or slug | ✖ | Review |
| 18 | Reread guidelines quarterly; answer the review team on time | ✖ | People |

## Part 2: Blocks

| Item | Status | Gate |
|---|---|---|
| `apiVersion` 3 in every `block.json` | ✔ | guidelines package |
| Own namespace (not `core`, `wordpress`), a title | ✔ | guidelines package |
| Title not confused with a core block; trademark rules | ✖ | Review |
| Block Directory rules (single block, no admin pages) | n/a | Our plugins are regular plugins |

## Part 3: Security and coding standards

| Item | Status | Gate |
|---|---|---|
| Sanitizing, escaping, nonces, `$wpdb->prepare()`, i18n | ✔ | PCP (strict) + phpcs + `escaping.xml` on every shipped file, annotations ignored |
| JS translation calls use the plugin's text domain, with literal strings; every string is in the `.pot`; `.po`/`.json` hold nothing the `.pot` lacks | ✔ | guidelines i18n |
| No `eval`, `create_function`, shell functions or backticks, `extract`, sessions, `ini_set`/`error_reporting`/`set_time_limit`, HEREDOC | ✔ | guidelines code (vendor/ included, unlike PCP) |
| No `wp-load.php`, `curl_*`, `file_get_contents()` on URLs, `WP_PLUGIN_DIR`/`WP_PLUGIN_URL`, `move_uploaded_file`, `sslverify => false` | ✔ | guidelines code |
| Every PHP file has an ABSPATH guard (`build/**/render.php` and vendor too) | ✔ | guidelines code |
| Every `ob_start()` is closed | ✔ | guidelines code (count per file) |
| No notices or deprecations from Requires PHP to 8.5 | ◐ | `php -l` on every version; smoke, PHPUnit and e2e clean-install on 7.4 and 8.3 |
| Capability checks, `permission_callback`, request input never picks a method or option | ✔ | guidelines code: every `wp_ajax_`/`admin_post_` handler checks a nonce and a capability (a nonce for `nopriv`); every REST route has a `permission_callback`, never `__return_true` on a writing method; option/transient keys, callbacks and properties never come from the request; no whole superglobal processed |
| No `unserialize`, `parse_blocks()[0]`, core includes (`wp-admin/includes/…` without `function_exists`, `ABSPATH . WPINC`), `WP_CONTENT_*` constants, `template_lock`/`allowedBlockTypes`; `wp_remote_*` and `nopriv` reviewed | ◐ | guidelines code (errors; `wp_remote_*`, `content_url`, `$blocks[0]`, `nopriv` and menu position warn) |
| The ABSPATH guard is the first statement and exits | ✔ | guidelines code |
| Uploads, privacy exporters | ✖ | Review |
| `uninstall.php` checks `WP_UNINSTALL_PLUGIN` | ✔ | guidelines package (warns when there is no uninstall at all) |

## Part 4: readme, headers, zip

| Item | Status | Gate |
|---|---|---|
| Required header fields; Text Domain = slug | ✔ | guidelines readme |
| Plugin URI ≠ Author URI | ✔ | guidelines readme |
| Readme name matches the header name | ◐ | guidelines readme (error if different, warning if the readme adds a tagline) |
| Requires at least / Requires PHP: plain numbers, the same in both files | ✔ | guidelines readme |
| Requires PHP is the real minimum | ✔ | lint (PHPCompatibilityWP 7.4) + tests on 7.4 |
| Tested up to = current WordPress, major.minor | ✔ | guidelines readme (asks api.wordpress.org) |
| Short description ≤ 150 characters, no markup | ✔ | guidelines readme --free |
| Contributors are real WordPress.org users | ✔ | guidelines readme (profiles.wordpress.org) |
| Description + extra sections ≤ 2,500 words (FAQ, Changelog ≤ 5,000) | ✔ | guidelines readme --free |
| Every readme link opens | ✔ | guidelines links |
| Every feature the readme describes exists | ✖ | Review |
| No `.git`, `.DS_Store`, `node_modules`, `vendor/bin`, `.env`, archives, logs, dev configs, `.map` files | ✔ | guidelines package |
| Every file the PHP loads by literal path and every `file:` in `build/**/block.json` ships; files are world-readable | ✔ | guidelines package |
| Required readme sections (External services; free: Third-Party Libraries, Source Code) | ✔ | guidelines readme |
| Composer `vendor/` is production-only | ✔ | guidelines package (`installed.json`) |
| SVN assets, screenshots, `svn status` clean, install from WordPress.org with `WP_DEBUG` | ✖ | Release sign-off |

## Beyond the checklist

| Item | Gate |
|---|---|
| ESLint, unit tests (`tests/js`) and a fresh build from `src/` on Node 22 and 24; a build that differs from the committed `build/` warns | `ci.yml` js |
| An installable zip for every pull request, linked from one comment that each push updates | `ci.yml` zip |
| Activation from wp-admin leaves other plugins active and prints nothing; every plugin screen, the editor and the front end stay free of PHP and JS errors and missing files | e2e clean-install |
| Free and Pro both active, in either load order: free stays idle, Pro registers the block; free alone works | coexistence |
| Fixed bugs stay fixed | guidelines code (`regressions.txt`) |

## Parts 5–7: people

The Code of Conduct, forum rules, review replies and warning-email process are about people, so no gate covers them. Part 7's release sign-off still applies. CI covers its first five lines (Plugin Check, `WP_DEBUG` on 7.4 and 8.3, versions, readme, zip contents), and a person signs off the rest.
