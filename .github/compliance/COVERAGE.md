# WordPress.org compliance checklist: what CI checks

This file maps each item in the team's *WordPress.org Plugin Compliance Checklist* (Dec 6, 2026) to the CI gate that enforces it. Every gate runs on the `testing` branch and on release tags, which hold exactly what ships (see `.github/workflows/checks.yml`).

**Where each gate lives**
- `guidelines <check>` is `python3 .github/compliance/guidelines.py <check>`, run by the `guidelines` job. Add `--free` for a WordPress.org build, and `--offline` to skip the checks that call WordPress.org.
- `e2e outside-requests` and `e2e admin-screens` are the specs in `tests/e2e/specs/`.
- `PCP` is WordPress.org's Plugin Check (the `plugin-check` job). `phpcs` is the `lint` job (WordPress Coding Standards + PHPCompatibilityWP 7.4+). `smoke` is the `wpcli` job, which fails on any PHP notice.

**Status**
- **✔** CI fails when the rule is broken.
- **◐** CI catches the common cases, or only warns. A person still checks the rest.
- **✖** A person must check it at release sign-off.

## Part 1: The 18 guidelines

| # | Item | Status | Gate |
|---|---|---|---|
| 1 | Header and readme declare the same GPL-compatible licence | ✔ | guidelines readme |
| 1 | No known non-GPL library (GSAP, Highcharts, Fancybox 4/5, Font Awesome Pro) | ✔ | guidelines package |
| 1 | Every bundled library, font, icon and image is GPL-compatible and listed in the readme | ✖ | Review new files in the diff |
| 2 | Removed code has not come back; no hidden switches that re-enable it | ◐ | guidelines trialware (filters that unlock features); review |
| 3 | Stable tag exists in /tags; WordPress.org copy is the latest release | ◐ | guidelines readme (Stable tag = Version); `release.yml` tags SVN |
| 4 | No obfuscation | ◐ | PCP; guidelines code (eval) |
| 4 | `build/` ships with `src/` + `package.json`, or the readme links a public repo | ✔ | guidelines package --free |
| 4 | The public repo has a tag for every version | ✖ | Release process |
| 5 | No licence checks, Pro flags or Pro-only code in the free build | ✔ | guidelines trialware (+ `pro-markers.txt`) |
| 5 | No locked UI, caps, blurred cards or "locked" wording | ◐ | trialware markers; readme warns on "locked"; review the UI |
| 6 | Every outside host is described under `== External services ==` | ✔ | guidelines hosts; e2e outside-requests (hosts the browser contacts must be in the readme) |
| 6 | Terms and Privacy links open | ✔ | guidelines links (404/410/DNS fail) |
| 6 | The readme says who triggers each call and what is sent | ✖ | Review |
| 7 | Nothing goes out before opt-in: admin screens, editor, Template Library, front end | ✔ | e2e outside-requests (browser + PHP via the mu-plugin) |
| 7 | No Google Fonts, CDN assets or remote images without consent | ✔ | e2e outside-requests; guidelines code (remote enqueue) |
| 7 | No bundled library that phones home (SweetAlert2 11.4.9–11.22.3) | ✔ | guidelines package |
| 8 | No custom updater, no downloading or installing code | ✔ | guidelines code --free |
| 8 | No JS/CSS/fonts from CDNs | ✔ | guidelines code (enqueue); guidelines hosts; e2e outside-requests |
| 8 | No iframes of your own admin pages; no remote data lists | ✖ | Review |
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
| 13 | Bundled libraries are on their latest version | ✖ | Review `== Third-Party Libraries ==` each release |
| 14 | Release-only SVN commits with real messages | ◐ | `release.yml` commits once per tag |
| 15 | Version = Stable tag = version constant; changelog entry for the version | ✔ | guidelines readme; lint job |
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
| Sanitizing, escaping, nonces, `$wpdb->prepare()`, i18n | ✔ | PCP + phpcs |
| No `eval`, `create_function`, shell functions or backticks, `extract`, sessions, `ini_set`/`error_reporting`/`set_time_limit`, HEREDOC | ✔ | guidelines code (vendor/ included, unlike PCP) |
| No `wp-load.php`, `curl_*`, `file_get_contents()` on URLs, `WP_PLUGIN_DIR`/`WP_PLUGIN_URL`, `move_uploaded_file`, `sslverify => false` | ✔ | guidelines code |
| Every PHP file has an ABSPATH guard (`build/**/render.php` and vendor too) | ✔ | guidelines code |
| Every `ob_start()` is closed | ✔ | guidelines code (count per file) |
| No notices or deprecations on PHP 7.4–8.4 | ◐ | smoke + PHPUnit on 7.4 and 8.3; e2e on 8.3 |
| Capability checks, `permission_callback`, request input never picks a method or option | ◐ | PCP partly; PHPUnit REST tests; review |
| Uploads, privacy exporters, `nopriv` hardening | ✖ | Review |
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
| No `.git`, `.DS_Store`, `node_modules`, `vendor/bin`, `.env`, archives, logs, dev configs | ✔ | guidelines package |
| Composer `vendor/` is production-only | ✔ | guidelines package (`installed.json`) |
| SVN assets, screenshots, `svn status` clean, install from WordPress.org with `WP_DEBUG` | ✖ | Release sign-off |

## Parts 5–7: people

The Code of Conduct, forum rules, review replies and warning-email process are about people, so no gate covers them. Part 7's release sign-off still applies. CI covers its first five lines (Plugin Check, `WP_DEBUG` on 7.4 and 8.3, versions, readme, zip contents), and a person signs off the rest.
