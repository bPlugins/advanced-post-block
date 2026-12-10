#!/usr/bin/env python3
"""
WordPress.org guideline checks for a SHIPPING tree (the `testing` branch or a release tag).

  python3 .github/compliance/guidelines.py trialware            guideline 5
  python3 .github/compliance/guidelines.py hosts [--ignore RE]  guidelines 6, 7 and 9
  python3 .github/compliance/guidelines.py links [--main FILE]  guideline 12
  python3 .github/compliance/guidelines.py readme [--free]       guidelines 1, 12, 15 and the readme rules
  python3 .github/compliance/guidelines.py code [--free]         guidelines 8, 11 and the review team's code rules
  python3 .github/compliance/guidelines.py package [--free]      guidelines 1, 4, 13, the block rules and the zip
  python3 .github/compliance/guidelines.py i18n [--free]         text domains, .pot/.po/.json up to date
  python3 .github/compliance/guidelines.py freemius [--free]     the Freemius SDK's own rules

trialware  The free build must not hold Pro code that waits for a licence, a flag or a filter.
           Fails on licence checks (GENERIC_MARKERS below) and on the identifiers that only Pro
           code has (.github/compliance/pro-markers.txt). "Available in Pro" notices are fine.
hosts      Every outside host the shipped code mentions must be described under
           "== External services ==" in readme.txt, or be listed in .github/compliance/hosts.txt
           as a link or a string that is never requested. tests/e2e/specs/outside-requests.spec.js
           checks the "never requested" part in a browser.
links      Every URL in readme.txt and in the main file's header must resolve. 404 and 410 fail,
           and so does a host that does not exist; other answers (403, 429, 5xx, timeouts) only warn,
           since sites refuse bots for their own reasons.
readme     Plugin header and readme.txt agree (name, versions, licence, requirements), the version has a
           changelog entry and a matching constant, Tested up to is the current WordPress, the short
           description and tags fit, contributors are real WordPress.org users, length and claims.
code       PHP the review team rejects: eval/exec, sessions, ini_set, HEREDOC, wp-load.php, curl,
           move_uploaded_file, unclosed ob_start, files without an ABSPATH guard, remote or
           timestamp-versioned enqueues, 5-star-only review links; free builds also custom updaters,
           downloads of plugins and deactivate_plugins().
package    The zip holds no dev files, no copy of a library WordPress ships (jQuery, React, Lodash...),
           no non-GPL library (GSAP, Highcharts, Fancybox 4/5, Font Awesome Pro) or SweetAlert2 that
           phones home, every block.json uses apiVersion 3 and an own namespace, uninstall.php checks
           WP_UNINSTALL_PLUGIN; free builds ship the source of build/ or link its public repo (guideline 4).
           Every file the PHP loads by a literal path, and every file a block.json names, ships.
i18n       Every translation call in src/ and in the built bundles uses the plugin's text domain as a
           literal; the .pot holds every string the code has, and the .po/.json files hold no string
           the .pot lost (run npm run i18n). Free builds: no string reads as a feature being locked.
freemius   With the full Freemius SDK in the zip: no root uninstall.php (WordPress then skips the
           SDK's uninstall hook), and in a free build no Freemius pricing page or checkout script.

Code rules also cover: nonce + capability in every AJAX/admin-post handler, a real
permission_callback on every REST route, option keys or methods never chosen by the request,
unserialize(), core-file includes, block locking, iframes, and .github/compliance/regressions.txt
(one line per fixed bug, so the fix stays).

--free marks a WordPress.org build. Without it (the Pro plugin) the rules that only the directory
enforces are skipped. The files checked are the ones package.json "zip" ships, when it says.

Standard library only. Errors are printed as GitHub annotations.
"""
import argparse
import concurrent.futures
import http.client
import json
import os
import re
import socket
import sys
import time
import urllib.error
import urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))

# Never part of the zip (see "zip" in package.json and the rsync excludes in release.yml)
NOT_SHIPPED = {'.git', '.github', 'tests', 'node_modules', 'phpcs.xml.dist', '.gitignore', '.gitattributes'}
CODE_EXT = ('.php', '.js', '.mjs', '.css', '.html', '.json', '.svg')

# Licence checks in any plugin. A free build has no reason to ask whether it is paid for.
GENERIC_MARKERS = [
	(r'can_use_premium_code', 'Freemius licence check'),
	(r'__premium_only', 'Freemius premium-only code'),
	(r'\bis_paying\s*\(', 'Freemius licence check'),
	(r'\bis_plan(_or_trial)?\s*\(', 'Freemius plan check'),
	(r'\bis_trial\s*\(', 'Freemius trial check'),
	(r'->\s*is_premium\s*\(', 'Freemius premium check'),
	(r'[\'"]is_premium[\'"]\s*=>\s*true', 'premium switched on'),
	(r'[\'"]?isPremium[\'"]?\s*(=>|:|=)\s*(true|!0)\b', 'isPremium switched on'),
	(r'apply_filters\s*\(\s*[\'"][^\'"]*(premium|licen[cs]e|is_pro|_pro_)[^\'"]*[\'"]', 'a filter that could unlock a feature'),
	(r'\b(license_key|licenseKey|activate_license|check_license)\b', 'licence key handling'),
]

# Free builds only: Pro flags and the bpl-tools components that lock controls or switch on a plan
# flag (labels, modals, ad cards). Plain "available in the Premium version" notes and panels
# (bPlNotice.premium, bPlPremiumPanel) are allowed upsells: guideline 5 forbids locked or trial
# features, not mentioning Pro.
FREE_MARKERS = [
	(r'\b(isPremium|isPro)\b', 'a Pro flag'),
	(r'\b(bplProIdentifier|labelPro|bplProGroupBtn|bplProModal|bplProModalOverlay|bplAboutProModal|bPlProAds|'
		r'bPlAdvertiseCard|bPlDashboardWelcomeProAds|bPlGCPro|radioControl\w*Pro)\b',
		'a bpl-tools Pro lock or upsell component'),
	(r'\b(readonly|disabled)\s*[:=]\s*!\s*isPremium', 'a control locked until Pro'),
]
LOCKED_TEXT = re.compile(r'\b(__|_x|_e|esc_html__|esc_attr__|esc_html_e|esc_attr_e|esc_html_x|esc_attr_x)\s*\(\s*([\'"])((?:(?!\2).)*\b[Ll]ocked\b(?:(?!\2).)*)\2')

# The licensing SDKs define those functions; what matters is that the plugin's own code never calls them.
SDK_DIRS = ('vendor/freemius-lite/', 'vendor/freemius/')

# Namespaces and schema ids: strings, never fetched
ALWAYS_ALLOWED = {'www.w3.org', 'w3.org', 'schemas.wp.org', 'localhost', 'example.com', 'example.org', 'www.example.com'}

HOST_IN_CODE = re.compile(r'(?:https?|wss?)://([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,})(?![a-z0-9-])', re.I)
HOST_IN_TEXT = re.compile(r'(?<![@\w.-])([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,})(?![\w-])', re.I)
URL_IN_TEXT = re.compile(r'https?://[^\s<>"\'`\])]+', re.I)


def allowed(msg, file):
	"""The reason .github/compliance/allow.txt gives for this error, if a person signed it off."""
	for entry in list_file('allow.txt'):
		parts = [p.strip() for p in entry.split(' | ')]
		if len(parts) == 3 and parts[0] == (file or '') and parts[1].lower() in msg.lower():
			return parts[2]
	return None


ALLOWED = []


def error(msg, file=None, line=None):
	reason = allowed(msg, file)
	if reason:
		ALLOWED.append(f'{file}: {msg[:90]} (allowed: {reason})')
		print(f'  allowed by allow.txt ({reason}): {file}: {msg[:120]}')
		return
	where = (f' file={file},line={line}' if line else f' file={file}') if file else ''
	print(f'::error{where}::{msg}')
	error.count += 1


error.count = 0


def warning(msg, file=None):
	where = f' file={file}' if file else ''
	print(f'::warning{where}::{msg}')


def ship_list(root):
	"""Top-level entries of the zip, from package.json "zip" (zip -r name.zip a b c), or None."""
	try:
		with open(os.path.join(root, 'package.json'), encoding='utf-8') as f:
			script = json.load(f).get('scripts', {}).get('zip', '')
	except (OSError, ValueError):
		return None
	words = script.split('&&')[0].split()
	if len(words) < 3 or words[0] != 'zip':
		return None
	words = [w for w in words[1:] if not w.startswith('-')]
	return set(words[1:]) if words and words[0].endswith('.zip') else None


def shipped_files(root, ignore=None, skip_dirs=(), all_files=False):
	"""Relative paths of the files that ship (code only, unless all_files)."""
	ignore_re = re.compile(ignore) if ignore else None
	ship = ship_list(root)
	for top in sorted(os.listdir(root)):
		if top in NOT_SHIPPED or top in skip_dirs or (ship is not None and top not in ship):
			continue
		path = os.path.join(root, top)
		walk = [(root, [], [top])] if os.path.isfile(path) else os.walk(path)
		for folder, dirs, files in walk:
			dirs[:] = sorted(d for d in dirs if d != 'node_modules')
			for name in sorted(files):
				rel = os.path.relpath(os.path.join(folder, name), root)
				if (not all_files and not name.endswith(CODE_EXT)) or (ignore_re and ignore_re.search(rel)):
					continue
				yield rel


def read(root, rel):
	with open(os.path.join(root, rel), encoding='utf-8', errors='ignore') as f:
		return f.read()


def line_of(text, index):
	return text.count('\n', 0, index) + 1


def snippet(text, start, end):
	return re.sub(r'\s+', ' ', text[max(0, start - 50):end + 50]).strip()


def list_file(name):
	"""Lines of a .github/compliance list, without comments and blanks."""
	path = os.path.join(HERE, name)
	if not os.path.exists(path):
		return []
	with open(path, encoding='utf-8') as f:
		return [l.split('#', 1)[0].strip() for l in f if l.split('#', 1)[0].strip()]


# --------------------------------------------------------------------------------------------
def trialware(args):
	generic = [(re.compile(m), why) for m, why in GENERIC_MARKERS + FREE_MARKERS]
	own = [(re.compile(m), 'Pro-only code (pro-markers.txt)') for m in list_file('pro-markers.txt')]
	found = 0
	for rel in shipped_files(args.root, args.ignore):
		text = read(args.root, rel)
		for regex, why in (own if rel.startswith(SDK_DIRS) else generic + own):
			for m in regex.finditer(text):
				found += 1
				error(f'{why}: "{snippet(text, m.start(), m.end())}"', rel, line_of(text, m.start()))
				break  # one per marker and file is enough to act on
		if rel.endswith(('.php', '.js')) and not rel.startswith(SDK_DIRS):
			for m in LOCKED_TEXT.finditer(text):
				warning(f'"locked" in user-facing text: upsells name Pro-only features, never lock free ones: "{m.group(3)[:80]}"', rel)
	if found:
		print(f'\n✖ {found} Pro or licence marker(s) in the free build. WordPress.org closes plugins that ship '
			'locked features (guideline 5): move that code to the Pro plugin.')
		return 1
	print(f'✓ No licence checks or Pro-only code ({len(generic) + len(own)} markers).')
	return 0


# --------------------------------------------------------------------------------------------
def readme_services(root):
	text = read(root, 'readme.txt')
	m = re.search(r'^==\s*External services\s*==\s*$(.*?)(?=^==[^=]|\Z)', text, re.I | re.M | re.S)
	return m.group(1) if m else ''


def matches(host, patterns):
	for p in patterns:
		p = p.lower()
		if host == p or (p.startswith('*.') and (host == p[2:] or host.endswith(p[1:]))):
			return True
	return False


def hosts(args):
	services = readme_services(args.root)
	if not services:
		warning('readme.txt has no "== External services ==" section.', 'readme.txt')
	documented = {h.lower() for h in HOST_IN_TEXT.findall(services)}
	allowed = list(ALWAYS_ALLOWED) + list_file('hosts.txt')

	seen = {}  # host -> (file, line)
	for rel in shipped_files(args.root, args.ignore, skip_dirs=('languages',)):
		text = read(args.root, rel)
		for m in HOST_IN_CODE.finditer(text):
			host = m.group(1).lower().rstrip('.')
			if host not in seen:
				seen[host] = (rel, line_of(text, m.start()), snippet(text, m.start(), m.end()))

	missing = [h for h in sorted(seen) if h not in documented and not matches(h, allowed)]
	for host in missing:
		rel, line, near = seen[host]
		error(f'{host} is not in readme.txt "== External services ==" or .github/compliance/hosts.txt: "{near}"', rel, line)

	unused = [p for p in list_file('hosts.txt') if not any(matches(h, [p]) for h in seen)]
	for p in unused:
		print(f'  (hosts.txt lists {p}, which this build does not mention)')

	print(f'\n{len(seen)} outside host(s) in the build: {len(seen) - len(missing)} documented or listed as never requested.')
	if missing:
		print('✖ Describe each host above under "== External services ==" in readme.txt (what is sent, when, '
			'terms and privacy links). If the code only links to it or holds it as text, add it to '
			'.github/compliance/hosts.txt with the reason.')
		return 1
	print('✓ Every outside host is accounted for.')
	return 0


# --------------------------------------------------------------------------------------------
def fetch(url, method, agent='Mozilla/5.0 (compatible; readme-link-check)'):
	req = urllib.request.Request(url, method=method, headers={
		'User-Agent': agent,
		'Accept': 'text/html,application/xhtml+xml,*/*;q=0.8',
	})
	try:
		with urllib.request.urlopen(req, timeout=15) as r:
			return r.status, None
	except urllib.error.HTTPError as e:
		return e.code, None
	except urllib.error.URLError as e:
		return None, e.reason
	except (socket.timeout, TimeoutError, OSError, http.client.HTTPException) as e:
		return None, e  # timeouts, dropped connections


def check_url(url):
	"""(status, problem): HEAD, then GET when HEAD is refused, and one retry for network trouble or 5xx."""
	status, problem = None, None
	for attempt in range(2):
		status, problem = fetch(url, 'HEAD')
		if status is None or status >= 400:
			status, problem = fetch(url, 'GET')  # some servers answer HEAD wrongly
		if status is not None and status < 500 and status not in (403, 429):
			break
		# Cloudflare sites (bplugins.com, freemius.com) answer 520 or 403 to a browser-like agent from a
		# server but 200 to curl's own; a link is broken only if both agents fail.
		alt, alt_problem = fetch(url, 'GET', 'curl/8.5.0')
		if alt is not None and alt < 400:
			return alt, None
		if attempt == 0:
			time.sleep(3)
	return status, problem


def links(args):
	sources = [('readme.txt', read(args.root, 'readme.txt'))]
	main = read(args.root, args.main)
	header = main.split('*/', 1)[0]
	sources.append((args.main, header))

	urls = {}
	for rel, text in sources:
		for m in URL_IN_TEXT.finditer(text):
			url = m.group(0).rstrip('.,;:*!?')
			host = re.sub(r'^https?://', '', url).split('/')[0].lower()
			if host in ALWAYS_ALLOWED:
				continue
			urls.setdefault(url, (rel, line_of(text, m.start())))

	with concurrent.futures.ThreadPoolExecutor(max_workers=10) as pool:
		results = dict(zip(urls, pool.map(check_url, urls)))

	failed = 0
	for url, (rel, line) in urls.items():
		status, problem = results[url]
		if status in (404, 410):
			failed += 1
			error(f'{url} answers {status}', rel, line)
		elif status is None and isinstance(problem, socket.gaierror):
			failed += 1
			error(f'{url}: the host does not exist ({problem})', rel, line)
		elif status is None or status >= 400:
			warning(f'{url}: {status or problem} (not counted as broken)', rel)
			print(f'  ? {status or problem}  {url}')
		else:
			print(f'  ✓ {status}  {url}')

	print(f'\n{len(urls)} link(s) checked.')
	if failed:
		print(f'✖ {failed} broken link(s). WordPress.org link-checks the readme.')
		return 1
	print('✓ No broken links.')
	return 0

# --------------------------------------------------------------------------------------------
def plugin_header(root, main):
	text = read(root, main).split('*/', 1)[0]
	fields = {}
	for m in re.finditer(r'^[\s/*#@]*([A-Za-z][A-Za-z ]+?):[ \t]*(.+?)\s*$', text, re.M):
		fields.setdefault(m.group(1).strip().lower(), (m.group(2).strip(), line_of(text, m.start())))
	return fields


def readme_parts(root):
	"""(name, header fields, short description, {section: text}, full text)."""
	text = read(root, 'readme.txt')
	name = re.search(r'^===\s*(.+?)\s*===\s*$', text, re.M)
	head, _, rest = text.partition('\n==')
	fields = {}
	for m in re.finditer(r'^([A-Za-z][A-Za-z ]+?):[ \t]*(.*?)\s*$', head, re.M):
		fields.setdefault(m.group(1).strip().lower(), (m.group(2).strip(), line_of(text, m.start())))
	paragraphs = [p.strip() for p in re.split(r'\n\s*\n', head) if p.strip()]
	short = paragraphs[-1] if paragraphs and not re.match(r'^(===|[A-Za-z ]+:)', paragraphs[-1]) else ''
	sections = {}
	for m in re.finditer(r'^==\s*([^=].*?)\s*==\s*$(.*?)(?=^==\s*[^=]|\Z)', text, re.M | re.S):
		sections[m.group(1).strip().lower()] = m.group(2)
	return (name.group(1).strip() if name else ''), fields, short, sections, text


def licence_key(value):
	"""('gpl', '2', True) for "GPLv2 or later", "GPL-2.0+", "GPL v2.0 or later"..."""
	v = value.lower().replace('general public license', 'gpl')
	family = next((f for f in ('lgpl', 'agpl', 'gpl', 'mit', 'bsd', 'apache', 'isc', 'mpl') if f in v), v)
	version = re.search(r'(\d)(?:\.\d)?', v)
	later = bool(re.search(r'or[ -]later|\+|or any later', v))
	return family, version.group(1) if version else '', later


def latest_wordpress():
	try:
		req = urllib.request.Request('https://api.wordpress.org/core/version-check/1.7/', headers={'User-Agent': 'readme-check'})
		with urllib.request.urlopen(req, timeout=15) as r:
			current = json.load(r)['offers'][0]['current']
		return '.'.join(current.split('.')[:2])
	except Exception as e:  # noqa: BLE001 - any failure only skips the comparison
		warning(f'Could not ask api.wordpress.org for the current WordPress version: {e}')
		return None


def version_tuple(v):
	return tuple(int(x) for x in re.findall(r'\d+', v))


def readme(args):
	failed = []

	def fail(msg, file='readme.txt', line=None):
		failed.append(msg)
		error(msg, file, line)

	header = plugin_header(args.root, args.main)
	name, fields, short, sections, text = readme_parts(args.root)
	h = lambda k: header.get(k, ('', None))[0]  # noqa: E731
	r = lambda k: fields.get(k, ('', None))[0]  # noqa: E731

	for key in ('plugin name', 'description', 'version', 'requires at least', 'requires php', 'author', 'license', 'license uri', 'text domain'):
		if not h(key):
			fail(f'The plugin header has no "{key.title()}".', args.main, 1)
	for key in ('contributors', 'tags', 'requires at least', 'tested up to', 'requires php', 'stable tag', 'license'):
		if not r(key):
			fail(f'readme.txt has no "{key.title()}".', 'readme.txt', 1)

	# Name
	if not name:
		fail('readme.txt does not start with "=== Plugin Name ===".', 'readme.txt', 1)
	elif h('plugin name') and name != h('plugin name'):
		if name.lower().startswith(h('plugin name').lower()):
			warning(f'readme name "{name}" is longer than the header\'s "{h("plugin name")}"; the checklist asks for the same name.', 'readme.txt')
		else:
			fail(f'readme name "{name}" does not match the plugin header\'s "{h("plugin name")}".', 'readme.txt', 1)

	# Text domain = slug
	if h('text domain') and h('text domain') != args.slug:
		fail(f'Text Domain "{h("text domain")}" is not the plugin slug "{args.slug}".', args.main, header['text domain'][1])

	# Versions (guideline 15)
	version = h('version')
	stable = r('stable tag')
	if stable.lower() == 'trunk':
		fail('Stable tag is "trunk"; use the version number.', 'readme.txt', fields['stable tag'][1])
	elif version and stable and stable != version:
		fail(f'Stable tag {stable} is not the plugin Version {version}.', 'readme.txt', fields['stable tag'][1])
	main_text = read(args.root, args.main)
	for m in re.finditer(r'define\s*\(\s*[\'"]([A-Z0-9_]*VERSION)[\'"]\s*,([^;]*)\)\s*;', main_text):
		literals = re.findall(r'[\'"](\d[\w.-]*)[\'"]', m.group(2))
		for lit in literals:
			if version and lit != version:
				fail(f'{m.group(1)} is {lit}, the plugin Version is {version}.', args.main, line_of(main_text, m.start()))
	changelog = sections.get('changelog', '')
	if version and changelog and not re.search(r'^\s*=+\s*v?' + re.escape(version) + r'\b', changelog, re.M):
		fail(f'== Changelog == has no entry for {version}.', 'readme.txt', 1)
	elif not changelog:
		fail('readme.txt has no == Changelog == section.', 'readme.txt', 1)

	# Requirements: plain numbers, the same in both files
	for key in ('requires at least', 'requires php'):
		hv, rv = h(key), r(key)
		for value, file, where in ((hv, args.main, header.get(key, ('', 1))[1]), (rv, 'readme.txt', fields.get(key, ('', 1))[1])):
			if value and not re.fullmatch(r'\d+(\.\d+){0,2}', value):
				fail(f'"{key.title()}: {value}" must be a plain version number.', file, where)
		if hv and rv and hv != rv:
			fail(f'"{key.title()}" is {hv} in the header and {rv} in readme.txt.', 'readme.txt', fields[key][1])

	tested = r('tested up to')
	if tested:
		if not re.fullmatch(r'\d+\.\d+', tested):
			fail(f'"Tested up to: {tested}" must be major.minor only (such as 6.9).', 'readme.txt', fields['tested up to'][1])
		latest = latest_wordpress() if args.network else None
		if latest and re.fullmatch(r'\d+\.\d+(\.\d+)?', tested):
			t = version_tuple(tested)[:2]
			if t < version_tuple(latest):
				fail(f'Tested up to {tested} is behind the current WordPress {latest}. Test on {latest} and raise it.', 'readme.txt', fields['tested up to'][1])
			elif t > version_tuple(latest):
				fail(f'Tested up to {tested} is newer than the current WordPress {latest}.', 'readme.txt', fields['tested up to'][1])

	# Licence (guideline 1)
	if h('license') and r('license'):
		hk, rk = licence_key(h('license')), licence_key(r('license'))
		if hk != rk:
			fail(f'The header licence "{h("license")}" and the readme licence "{r("license")}" differ; declare the same one in both.', 'readme.txt', fields['license'][1])
	for value, file in ((h('license'), args.main), (r('license'), 'readme.txt')):
		if value and licence_key(value)[0] not in ('gpl', 'lgpl', 'mit', 'bsd', 'apache', 'isc', 'mpl'):
			fail(f'"{value}" is not a GPL-compatible licence.', file, 1)

	# Plugin URI and Author URI must be different pages
	pu, au = h('plugin uri').rstrip('/'), h('author uri').rstrip('/')
	if pu and au and pu.lower() == au.lower():
		fail('Plugin URI and Author URI are the same URL.', args.main, header['plugin uri'][1])

	# Short description: 150 characters, no markup
	if args.free:
		if not short:
			fail('readme.txt has no short description under the header.', 'readme.txt', 1)
		else:
			if len(short) > 150:
				fail(f'The short description is {len(short)} characters; the limit is 150.', 'readme.txt', line_of(text, text.find(short)))
			if re.search(r'[<>*`\[\]#]|https?://', short):
				fail('The short description has markup or a link; it must be plain text.', 'readme.txt', line_of(text, text.find(short)))

	# Tags (guideline 12)
	tags = [t.strip() for t in r('tags').split(',') if t.strip()]
	if len(tags) > 5:
		fail(f'{len(tags)} tags; WordPress.org allows 5.', 'readme.txt', fields['tags'][1])

	# Length. WordPress.org's readme parser appends sections it does not know (External services,
	# Source code, Privacy...) to the Description, then cuts each section at a word limit, from the end.
	known = {'description': 'description', 'installation': 'installation', 'faq': 'faq',
		'frequently asked questions': 'faq', 'screenshots': 'screenshots', 'changelog': 'changelog',
		'change log': 'changelog', 'upgrade notice': 'upgrade notice'}
	limits = {'description': 2500, 'installation': 2500, 'screenshots': 2500, 'faq': 5000, 'changelog': 5000}
	counted = {}
	for title, body in sections.items():
		key = known.get(title, 'description')
		counted[key] = counted.get(key, 0) + len(re.findall(r'\S+', body))
	for key, limit in (limits.items() if args.free else []):
		words = counted.get(key, 0)
		label = 'Description plus the extra sections (' + ', '.join(t.title() for t in sections if t not in known) + ')' if key == 'description' else key.title()
		if words > limit:
			fail(f'{label}: {words} words. WordPress.org shows {limit} and cuts the rest from the end.', 'readme.txt', 1)
		elif words > limit * 0.9:
			warning(f'{label}: {words} words, close to the {limit}-word cut.', 'readme.txt')

	# Sections a reviewer looks for: External services always; Source code and the library list in free builds
	required = ['external services'] + (['third-party libraries', 'source code'] if args.free else ['third-party libraries'])
	for title in required:
		if not any(t == title or t.startswith(title) for t in sections):
			fail(f'readme.txt has no == {title.title()} == section.', 'readme.txt', 1)

	# Every library the readme lists with a version and a path ships that version
	libraries = next((body for t, body in sections.items() if t.startswith('third-party libraries')), '')
	for m in re.finditer(r'(?im)^.*?\b(\d+\.\d+(?:\.\d+)?)\s*,\s*`([^`]+)`(?:\s*and\s*`([^`]+)`)?', libraries):
		listed = m.group(1)
		for path in filter(None, (m.group(2), m.group(3))):
			full = os.path.join(args.root, path)
			if not os.path.exists(full):
				fail(f'Third-Party Libraries lists {path}, which is not in the plugin.', 'readme.txt', line_of(text, text.find(path)))
				continue
			candidates = [full] if os.path.isfile(full) else [os.path.join(full, f) for f in sorted(os.listdir(full)) if f.endswith(('.php', '.js', '.json', '.css'))][:20]
			if not any(re.search(r'(?<![\d.])' + re.escape(listed) + r'(?![\d])', open(c, encoding='utf-8', errors='ignore').read(200_000)) for c in candidates):
				fail(f'Third-Party Libraries says {path} is {listed}, but the file does not carry that version. Update the readme.', 'readme.txt', line_of(text, text.find(path)))

	# A release tag the readme names must be this release's (guideline 4: the public repo has a tag per version)
	for m in re.finditer(r'github\.com/[\w.-]+/' + re.escape(args.slug) + r'/(?:tree|releases/tag|archive/refs/tags)/v?(\d+\.\d+\.\d+)', text):
		if version and m.group(1) != version:
			fail(f'readme.txt points at the source of {m.group(1)}, but this release is {version}.', 'readme.txt', line_of(text, m.start()))

	# Claims and wording the review team objects to (guidelines 5 and 9): flagged for a person to read
	for m in re.finditer(r'(?i)\b(official(ly)? (wordpress|plugin|partner)|officially endorsed|#1|number one|guarantee[sd]?|gdpr[- ]compliant|ada[- ]compliant|fully compliant|locked)\b', text):
		warning(f'"{snippet(text, m.start(), m.end())}": no claims of being official, #1, guaranteed or compliant, and nothing in the free plugin is "locked".', 'readme.txt')

	# Contributors are real WordPress.org accounts
	contributors = [c.strip() for c in r('contributors').split(',') if c.strip()]
	if args.network and contributors:
		def profile(user):
			return user, check_url(f'https://profiles.wordpress.org/{user}/')
		with concurrent.futures.ThreadPoolExecutor(max_workers=5) as pool:
			for user, (status, problem) in pool.map(profile, contributors):
				if status == 404:
					fail(f'Contributor "{user}" is not a WordPress.org username.', 'readme.txt', fields['contributors'][1])
				elif status is None or status >= 400:
					warning(f'Could not check contributor "{user}": {status or problem}', 'readme.txt')

	if failed:
		print(f'\n✖ {len(failed)} problem(s) in the plugin header and readme.txt.')
		return 1
	print(f'✓ Header and readme agree: {h("plugin name")} {version}, {r("license")}, WordPress {r("requires at least")}–{tested}, PHP {r("requires php")}+.')
	return 0


# --------------------------------------------------------------------------------------------
# (regex, why). Matched against PHP with comments removed.
PHP_RULES = [
	(r'(?<![\w>:$])eval\s*\(', 'eval() is not allowed'),
	(r'\bcreate_function\s*\(', 'create_function() is not allowed'),
	(r'(?<![\w>:$])(system|exec|shell_exec|passthru|proc_open|popen)\s*\(', 'running shell commands is not allowed'),
	(r'(?<![\w>:$])session_start\s*\(', 'PHP sessions are not allowed; use transients or user meta'),
	(r'(?<![\w>:$])(error_reporting|ini_set|set_time_limit)\s*\(', 'changes site-wide PHP settings'),
	(r'<<<\s*[\'"]?[A-Za-z_]\w*[\'"]?\s*$', 'HEREDOC/NOWDOC is not allowed; echo escaped output or use a template'),
	(r'(require|include)(_once)?[^;]*wp-(load|config|blog-header)\.php', 'never load WordPress from a plugin file; use AJAX, REST or admin-post.php'),
	(r'(?<![\w>:$])curl_(init|exec|setopt|multi_\w+)\s*\(', 'use the WordPress HTTP API (wp_remote_get) instead of curl'),
	(r'(?<![\w>:$])(file_get_contents|fopen|readfile)\s*\(\s*[\'"]https?://', 'fetch URLs with the WordPress HTTP API'),
	(r'\bWP_PLUGIN_(DIR|URL)\b', 'use plugin_dir_path( __FILE__ ) and plugins_url() instead of WP_PLUGIN_DIR/WP_PLUGIN_URL'),
	(r'(?<![\w>:$])move_uploaded_file\s*\(', 'handle uploads with wp_handle_upload() or media_handle_upload()'),
	(r'(?<![\w>:$])extract\s*\(', 'extract() is not allowed'),
	(r'[\'"]sslverify[\'"]\s*=>\s*false', 'never turn off SSL verification'),
	(r'wp_(enqueue|register)_(script|style)\s*\([^;]*?[\'"](https?:)?//[^\'"]+[\'"]', 'remote script or style: bundle it in the plugin (guideline 8)'),
	(r'wp_(enqueue|register)_(script|style)\s*\([^;]*?\b(time|rand|mt_rand|wp_rand|uniqid|microtime)\s*\(', 'asset version from time() or a random number; use the plugin version'),
	(r'define\s*\(\s*[\'"][A-Z0-9_]*VERSION[\'"][^;]*\b(time|rand|mt_rand|uniqid|microtime)\s*\(', 'a version constant built from time(); asset versions must be the plugin version (guideline 11)'),
	(r'[?&]filter=5', 'review links go to the full reviews page, never one filtered to 5 stars'),
	(r'\b(get|update|delete|add)_(site_)?(option|transient)\s*\([^;]*\$_(GET|POST|REQUEST|COOKIE)', 'an option or transient key taken from the request'),
	(r'call_user_func(_array)?\s*\([^;]*\$_(GET|POST|REQUEST)|->\{?\s*\$_(GET|POST|REQUEST)|\$\$_(GET|POST|REQUEST)', 'a method or function chosen by the request; use an allow-list'),
	(r'(wp_unslash|map_deep|stripslashes_deep|sanitize_\w+|array_map)\s*\([^;()]*\$_(POST|GET|REQUEST)\s*\)', 'a whole superglobal is processed; read the keys you need one by one'),
	(r'(?<![\w>:$])unserialize\s*\(', 'unserialize() on stored or received data; use JSON'),
	(r'parse_blocks\s*\([^;]*\)\s*\[\s*0\s*\]', 'the first parsed block used unchecked; find the plugin\'s own block by name'),
	(r'(require|include)(_once)?[\s(]*ABSPATH\s*\.\s*WPINC', 'a direct include of a WordPress core file'),
	(r'(require|include)(_once)?\b[^;]*(wp-admin/includes/(update|image|media)\.php|class-simplepie\.php|class-wp-editor\.php)', 'a core file include the review team flags; use the core API that loads it'),
	(r'[\'"]template_lock[\'"]\s*=>|->template_lock\s*=[^=]', 'a post type locked to its template: core blocks must stay available'),
	(r'\ballowed_block_types(_all)?\b', 'block types restricted: core blocks must stay available'),
	(r'\b(WP_CONTENT_DIR|WP_CONTENT_URL|WPMU_PLUGIN_DIR)\b', 'a hardcoded content directory; use plugin_dir_path(), plugins_url() or wp_upload_dir()'),
]
PHP_WARNINGS = [
	(r'(?<![\w>:$])wp_remote_(get|post|head|request)\s*\(', 'wp_remote_*() fetch: use wp_safe_remote_*() and an allow-list of hosts when the URL can vary'),
	(r'(?<![\w>:$])content_url\s*\(', 'content_url() builds plugin URLs from wp-content; use plugins_url()'),
	(r'\$blocks\s*\[\s*0\s*\]', 'the first parsed block used unchecked?'),
	(r'[\'"]wp_ajax_nopriv_\w+', 'a public AJAX handler: check its nonce, rate limit and that no key or TTL comes from the request'),
	(r'[\'"]menu_position[\'"]\s*=>\s*[\'"]?([0-7]?\d)\b', 'menu among the core menus; 3D Viewer keeps its menus at 81 or later'),
]
FREE_PHP_RULES = [
	(r'(pre_set_)?site_transient_update_plugins', 'custom updater: updates come only from WordPress.org (guideline 8)'),
	(r'\b(Plugin_Upgrader|Theme_Upgrader|WP_Upgrader)\b', 'installing code from elsewhere is not allowed (guideline 8)'),
	(r'(?<![\w>:$])download_url\s*\(', 'downloading code is not allowed (guideline 8)'),
	(r'[\'"]plugins_api[\'"]', 'custom plugin information/updates are not allowed (guideline 8)'),
	# Deactivating itself (requirements not met) is fine; any other plugin is not.
	(r'(?<![\w>:$])deactivate_plugins\s*\((?!\s*(plugin_basename\s*\(\s*(__FILE__|\$this->plugin_file)\s*\)|__FILE__)\s*\))', 'never deactivate another plugin, your own Pro included (guideline 11)'),
]
JS_RULES = [
	(r'[?&]filter=5', 'review links go to the full reviews page, never one filtered to 5 stars'),
	(r'\btemplateLock\s*:\s*["\'](all|insert|contentOnly)["\']|\ballowedBlockTypes\s*:', 'editor template or block list locked: core blocks must stay available'),
]
# Guideline 7, free builds: nothing embedded in the plugin's UI loads a third party before consent
FREE_EMBED_RULES = [
	(r'<iframe[\s>]|createElement\)?\(\s*["\']iframe["\']|jsxs?\)?\(\s*["\']iframe["\']', 'an iframe in the plugin UI; link out in a new tab instead'),
	(r'youtube(-nocookie)?\.com/embed|player\.vimeo\.com|fast\.wistia\.(net|com)|loom\.com/embed|dailymotion\.com/embed', 'a video embed that loads without consent; link to the video instead'),
	(r'FS\.Checkout|freemius-checkout-js|fs-checkout-iframe|checkout\.freemius\.com/checkout(\.min)?\.js', 'Freemius Checkout JS bundled; link to checkout.freemius.com in a new tab'),
]
NONCE_CHECK = re.compile(r'\b(check_ajax_referer|check_admin_referer|wp_verify_nonce)\s*\(')
CAP_CHECK = re.compile(r'\bcurrent_user_can(_for_blog)?\s*\(|\bis_super_admin\s*\(')
# Core menu positions, plus 14, which the compliance checklist also rules out
CORE_MENU_POSITIONS = {'2', '4', '5', '10', '14', '15', '20', '25', '59', '60', '65', '70', '75', '80', '99'}


def strip_php(text, strings=False):
	"""Blank out comments and inline HTML (and string contents too, if strings) keeping line numbers,
	so rules match PHP code only."""
	blank = lambda chunk: re.sub(r'[^\n]', ' ', chunk)  # noqa: E731
	out, i, n, in_php = [], 0, len(text), False
	while i < n:
		if not in_php:
			j = text.find('<?php', i)
			j = n if j < 0 else j
			out.append(blank(text[i:j]))
			if j < n:
				out.append('<?php')
				in_php = True
			i = j + 5
			continue
		c = text[i]
		if text.startswith('?>', i):
			out.append('?>')
			in_php = False
			i += 2
		elif c in '\'"':
			j = i + 1
			while j < n and text[j] != c:
				j += 2 if text[j] == '\\' else 1
			out.append(c + blank(text[i + 1:j]) + c if strings else text[i:j + 1])
			i = j + 1
		elif text.startswith('/*', i):
			j = text.find('*/', i + 2)
			j = n if j < 0 else j + 2
			out.append(blank(text[i:j]))
			i = j
		elif text.startswith('//', i) or (c == '#' and not text.startswith('#[', i)):
			j = text.find('\n', i)
			j = n if j < 0 else j
			k = text.find('?>', i, j)  # a line comment ends at ?>
			j = k if k >= 0 else j
			out.append(blank(text[i:j]))
			i = j
		else:
			out.append(c)
			i += 1
	return ''.join(out)


def matching(text, start, open_ch='(', close_ch=')'):
	"""Index just past the bracket that closes the one opened before `start` (text has strings blanked)."""
	depth, i = 1, start
	while i < len(text) and depth:
		depth += {open_ch: 1, close_ch: -1}.get(text[i], 0)
		i += 1
	return i


def split_args(bare, start, end):
	"""[(start, end)] of the top-level arguments between start and end (bare has strings blanked)."""
	parts, depth, cur = [], 0, start
	for i in range(start, end):
		c = bare[i]
		if c in '([{':
			depth += 1
		elif c in ')]}':
			depth -= 1
		elif c == ',' and depth == 0:
			parts.append((cur, i))
			cur = i + 1
	if bare[cur:end].strip():
		parts.append((cur, end))
	return parts


class PhpIndex:
	"""Function and method bodies of every shipped PHP file, to follow hook callbacks."""

	def __init__(self, root, files):
		self.files = {}
		self.bodies = {}  # name (lowercase) -> [(rel, body text)]
		for rel in files:
			raw = read(root, rel)
			text, bare = strip_php(raw), strip_php(raw, strings=True)
			self.files[rel] = (text, bare)
			for m in re.finditer(r'\bfunction\s+&?\s*(\w+)\s*\(', bare):
				close = matching(bare, m.end())
				brace = bare.find('{', close)
				semi = bare.find(';', close)
				if brace < 0 or (0 <= semi < brace):
					continue  # abstract or interface method
				end = matching(bare, brace + 1, '{', '}')
				self.bodies.setdefault(m.group(1).lower(), []).append((rel, text[brace:end]))

	def body(self, name, depth=1):
		"""All bodies called `name`, plus the bodies of the methods they call on $this/self/static (one level)."""
		found = [b for _, b in self.bodies.get(name.lower(), [])]
		if depth:
			for b in list(found):
				for m in re.finditer(r'(?:\$this->|self::|static::)(\w+)\s*\(', b):
					if m.group(1).lower() != name.lower():
						found += self.body(m.group(1), depth - 1)
		return found


def callback_bodies(index, text, bare, start, end):
	"""(label, [bodies]) for a hook callback argument, or (label, None) when it cannot be resolved."""
	arg = text[start:end].strip()
	m = re.match(r'(static\s+)?(function|fn)\b', arg)
	if m:
		brace = bare.find('{', start)
		if 0 <= brace < end:
			return 'a closure', [text[brace:matching(bare, brace + 1, '{', '}')]]
		return 'an arrow function', [arg]
	m = re.search(r'[\'"](\w+)[\'"]\s*[\])]\s*$', arg) or re.fullmatch(r'[\'"](?:\w+::)?(\w+)[\'"]', arg)
	if m:
		bodies = index.body(m.group(1))
		return m.group(1) + '()', bodies or None
	return arg[:60], None


def handlers(args, index):
	"""Errors for AJAX and admin-post handlers without a nonce or capability check."""
	failed = 0
	public = set()
	hooks = []
	for rel, (text, bare) in index.files.items():
		for m in re.finditer(r'add_action\s*\(', bare):
			end = matching(bare, m.end())
			parts = split_args(bare, m.end(), end - 1)
			if len(parts) < 2:
				continue
			hook = re.match(r'\s*[\'"]((wp_ajax_nopriv_|wp_ajax_|admin_post_nopriv_|admin_post_)[\w-]+)[\'"]', text[parts[0][0]:parts[0][1]])
			if not hook:
				continue
			label, bodies = callback_bodies(index, text, bare, *parts[1])
			key = re.sub(r'^(wp_ajax_nopriv_|wp_ajax_|admin_post_nopriv_|admin_post_)', '', hook.group(1))
			if 'nopriv' in hook.group(2):
				public.add(key)
			hooks.append((rel, line_of(text, m.start()), hook.group(1), key, label, bodies))
	for rel, line, hook, key, label, bodies in hooks:
		if bodies is None:
			warning(f'{hook}: cannot follow the callback {label}; check its nonce and capability by hand', rel)
			continue
		joined = '\n'.join(bodies)
		needs_cap = 'nopriv' not in hook and key not in public  # a handler visitors also use cannot ask for a capability
		missing = [what for what, ok in (('a nonce check', NONCE_CHECK.search(joined)), ('a capability check', CAP_CHECK.search(joined) or not needs_cap)) if not ok]
		if missing:
			failed += 1
			error(f'{hook} → {label} is missing {" and ".join(missing)} (check_ajax_referer/check_admin_referer + current_user_can)', rel, line)
	return failed, len(hooks)


def rest_routes(index):
	failed, count = 0, 0
	for rel, (text, bare) in index.files.items():
		for m in re.finditer(r'register_rest_route\s*\(', bare):
			count += 1
			call = text[m.start():matching(bare, m.end())]
			line = line_of(text, m.start())
			callbacks = re.findall(r'[\'"]permission_callback[\'"]\s*=>\s*([^,\]\)]+)', call)
			if not callbacks:
				if re.search(r'=>', call):
					failed += 1
					error('register_rest_route() without a permission_callback', rel, line)
				else:
					warning('register_rest_route() with its arguments built elsewhere: check its permission_callback by hand', rel)
				continue
			if any('__return_true' in c for c in callbacks):
				methods = ' '.join(re.findall(r'[\'"]methods[\'"]\s*=>\s*([^,\]]+)', call)) or 'GET'
				if re.search(r'POST|PUT|PATCH|DELETE|CREATABLE|EDITABLE|DELETABLE|ALLMETHODS', methods):
					failed += 1
					error(f'a REST route that changes data is open to everyone (permission_callback __return_true, methods {methods.strip()})', rel, line)
				else:
					warning(f'public read-only REST route (__return_true): make sure it only returns public data (published, not password-protected)', rel)
	return failed, count


def regression_guards(root):
	"""regressions.txt: path | must|never | regex | why. Fails when a fix's code is gone or a bug's code is back."""
	failed = 0
	for raw in list_file('regressions.txt'):
		parts = [p.strip() for p in raw.split(' | ')]
		if len(parts) != 4 or parts[1] not in ('must', 'never'):
			error(f'regressions.txt: cannot read "{raw[:80]}" (path | must|never | regex | why)', '.github/compliance/regressions.txt')
			failed += 1
			continue
		path, mode, pattern, why = parts
		full = os.path.join(root, path)
		if not os.path.exists(full):
			if mode == 'must':
				failed += 1
				error(f'regression: {path} is gone, so this fix cannot be checked: {why}', '.github/compliance/regressions.txt')
			continue
		found = re.search(pattern, read(root, path), re.M)
		if (mode == 'must') != bool(found):
			failed += 1
			error(f'regression: {why}', path, line_of(read(root, path), found.start()) if found else 1)
	return failed


def guard_problem(text):
	"""Why a PHP file's direct-access guard is not the plain `if ( ! defined( 'ABSPATH' ) ) { exit; }` first, or None."""
	m = re.search(r'defined\s*\(\s*[\'"](ABSPATH|WPINC|WP_UNINSTALL_PLUGIN)[\'"]\s*\)', text)
	if not m:
		return 'no ABSPATH guard'
	before = re.sub(r'<\?php|\s', '', re.sub(r'\b(namespace|use)\s[^;{]+;|declare\s*\([^)]*\)\s*;', '', text[:m.start()]))
	if not re.fullmatch(r'(if\(!\(?)?', before):
		return 'the ABSPATH guard is not the first statement'
	after = text[m.end():m.end() + 120]
	if re.match(r'\s*\)?\s*(\{\s*)?return\b', after) or re.match(r'\s*\|\|\s*return\b', after):
		return 'the ABSPATH guard returns instead of exiting (Plugin Check accepts exit or die)'
	if not re.match(r'\s*\)?\s*(\{\s*)?(exit|die)\b|\s*(\|\||or)\s*(exit|die)\b', after):
		return 'the ABSPATH guard does not exit'
	return None


def code(args):
	failed = 0
	php_rules = [(re.compile(r, re.M), why) for r, why in PHP_RULES]
	free_rules = [(re.compile(r, re.M), why) for r, why in FREE_PHP_RULES]
	js_rules = [(re.compile(r), why) for r, why in JS_RULES]
	embed_rules = [(re.compile(r), why) for r, why in FREE_EMBED_RULES] if args.free else []
	php_warnings = [(re.compile(r, re.M), why) for r, why in PHP_WARNINGS]
	unguarded = []
	php_files = [f for f in shipped_files(args.root, args.ignore) if f.endswith('.php')]
	for rel in shipped_files(args.root, args.ignore):
		raw = read(args.root, rel)
		if rel.endswith('.php'):
			text = strip_php(raw)
			bare = strip_php(raw, strings=True)
			m = re.search(r'`[^`\n]*`', bare)
			if m:
				failed += 1
				error(f'backtick shell execution is not allowed: "{snippet(bare, m.start(), m.end())}"', rel, line_of(bare, m.start()))
			rules = php_rules + (free_rules if args.free else [])
			for regex, why in rules:
				for m in regex.finditer(text):
					# The checklist allows a core admin file inside the function that needs it, when not loaded yet
					if 'core file include' in why and 'function_exists' in text[max(0, m.start() - 300):m.start()]:
						continue
					failed += 1
					error(f'{why}: "{snippet(text, m.start(), m.end())}"', rel, line_of(text, m.start()))
			for regex, why in php_warnings:
				for m in regex.finditer(text):
					warning(f'{why}: "{snippet(text, m.start(), m.end())}"', rel)
			for regex, why in embed_rules:
				for m in regex.finditer(raw):
					failed += 1
					error(f'{why}: "{snippet(raw, m.start(), m.end())}"', rel, line_of(raw, m.start()))
			# Direct file access: every PHP file with code stops when WordPress is not loaded
			body = re.sub(r'<\?php|\?>|\s', '', text)
			if body and not rel.endswith('.asset.php'):
				problem = guard_problem(text)
				if problem:
					unguarded.append((rel, problem))
			# Output buffers opened and never closed
			opened = len(re.findall(r'(?<![\w>:$])ob_start\s*\(', text))
			closed = len(re.findall(r'(?<![\w>:$])ob_(get_clean|end_clean|end_flush|get_flush)\s*\(', text))
			if opened > closed:
				failed += 1
				error(f'{opened} ob_start() but {closed} ob_get_clean()/ob_end_clean(): close every buffer in the same request', rel, line_of(text, text.find('ob_start')))
			# Admin menu position that collides with a core menu
			if args.free:
				for m in re.finditer(r'add_menu_page\s*\(', text):
					args_text, depth, j = '', 1, m.end()
					while j < len(text) and depth:
						depth += {'(': 1, ')': -1}.get(text[j], 0)
						args_text += text[j]
						j += 1
					parts, depth, cur = [], 0, ''
					for ch in args_text[:-1]:
						if ch == ',' and depth == 0:
							parts.append(cur.strip()); cur = ''
							continue
						depth += {'(': 1, '[': 1, ')': -1, ']': -1}.get(ch, 0)
						cur += ch
					parts.append(cur.strip())
					if len(parts) >= 7 and parts[6].strip('\'" ') in CORE_MENU_POSITIONS:
						failed += 1
						error(f'add_menu_page() position {parts[6]} is a core menu\'s; leave it out or pick a free value', rel, line_of(text, m.start()))
				for m in re.finditer(r'[\'"]menu_position[\'"]\s*=>\s*[\'"]?(\d+)[\'"]?', text):
					if m.group(1) in CORE_MENU_POSITIONS:
						failed += 1
						error(f'menu_position {m.group(1)} collides with a core menu; leave it out or pick a free value', rel, line_of(text, m.start()))
		elif rel.endswith(('.js', '.mjs', '.html')):
			for regex, why in js_rules + embed_rules:
				for m in regex.finditer(raw):
					failed += 1
					error(f'{why}: "{snippet(raw, m.start(), m.end())}"', rel, line_of(raw, m.start()))
	for rel, problem in unguarded:
		failed += 1
		error(f"{problem}: start the file with if ( ! defined( 'ABSPATH' ) ) {{ exit; }}", rel, 1)

	index = PhpIndex(args.root, php_files)
	bad, handler_count = handlers(args, index)
	failed += bad
	bad, route_count = rest_routes(index)
	failed += bad
	failed += regression_guards(args.root)
	print(f'  {handler_count} AJAX/admin-post handler(s) and {route_count} REST route(s) checked; {len(list_file("regressions.txt"))} regression guard(s).')
	if failed:
		print(f'\n✖ {failed} code problem(s) the WordPress.org review team rejects.')
		return 1
	print('✓ No forbidden functions, unguarded files, remote or timestamped enqueues' + (', updaters or deactivations.' if args.free else '.'))
	return 0


# --------------------------------------------------------------------------------------------
DEV_FILES = [
	(r'(^|/)\.DS_Store$', 'macOS metadata'),
	(r'(^|/)(Thumbs\.db|desktop\.ini)$', 'Windows metadata'),
	(r'\.(zip|tar|gz|tgz|rar|7z)$', 'an archive inside the plugin'),
	(r'\.log$', 'a log file'),
	(r'(^|/)\.env(\.|$)', 'an environment file'),
	(r'(^|/)composer\.phar$', 'composer.phar'),
	(r'(^|/)vendor/bin/', 'Composer dev binaries'),
	(r'(^|/)(node_modules|\.git|\.svn|\.github|\.idea|\.vscode)/', 'a development folder'),
	(r'(^|/)(phpunit\.xml(\.dist)?|phpcs\.xml(\.dist)?|\.phpcs\.xml|\.editorconfig|\.eslintrc[\w.]*|\.prettierrc[\w.]*|\.distignore|\.gitignore|\.gitattributes)$', 'a development config file'),
	(r'\.(sql|bak|swp|orig)$|~$', 'a backup or dump'),
	(r'\.map$', 'a source map'),
]
# A literal path the PHP loads or enqueues: CONST . 'path', __DIR__ . '/path', plugin_dir_path( __FILE__ ) . 'path'
LOADED_PATH = re.compile(
	r'(?:\b(?P<const>[A-Z][A-Z0-9_]*_(?:DIR|PATH|URL|DIR_PATH|DIR_URL|PLUGIN_DIR|PLUGIN_URL))|(?P<dir>__DIR__|dirname\s*\(\s*__FILE__\s*\))'
	r'|(?P<fn>plugin_dir_(?:path|url)\s*\(\s*__FILE__\s*\)))\s*\.\s*[\'"](?P<path>/?[\w./-]+\.(?:php|js|css|json|png|svg|jpg|gif|webp|woff2?|ttf|wasm|mo|po))[\'"]')
CORE_LIBRARY_FILES = re.compile(r'(^|/)(jquery|jquery-ui|jquery-migrate|react|react-dom|lodash|underscore|backbone|moment)(\.production|\.development)?(-\d[\d.]*)?(\.min)?\.js$', re.I)
CORE_LIBRARY_BANNERS = [
	(r'jQuery JavaScript Library v\d', 'jQuery'),
	(r'jQuery UI - v\d', 'jQuery UI'),
	(r'@license React\b|react-dom\.production\.min\.js', 'React'),
	(r'@license\s+Lodash|lodash\.com/license', 'Lodash'),
	(r'Underscore\.js \d', 'Underscore'),
	(r'Backbone\.js \d', 'Backbone'),
	(r'//! moment\.js', 'Moment'),
	(r'PHPMailer - PHP email', 'PHPMailer'),
	(r'class\s+SimplePie\b', 'SimplePie'),
]
NON_GPL_BANNERS = [
	(r'GreenSock|gsap\.com/standard-license|@license\s+GSAP', 'GSAP (GreenSock licence, not GPL)'),
	(r'Highcharts JS v\d|highcharts\.com/license', 'Highcharts (commercial licence)'),
	(r'@fancyapps/ui|Fancyapps UI|fancybox v?[45]\.', 'Fancybox 4/5 (not GPL)'),
	(r'Font Awesome Pro', 'Font Awesome Pro (commercial licence)'),
]


def package(args):
	failed = 0
	files = list(shipped_files(args.root, None, all_files=True))
	for rel in files:
		for pattern, why in DEV_FILES:
			if re.search(pattern, rel):
				failed += 1
				error(f'{why} in the zip: {rel}', rel)
				break
		if CORE_LIBRARY_FILES.search(rel):
			failed += 1
			error(f'{rel} looks like a copy of a library WordPress ships; enqueue the core handle instead (guideline 13)', rel)

	# Library banners in the shipped code
	for rel in shipped_files(args.root, args.ignore):
		if not rel.endswith(('.js', '.mjs', '.css', '.php')):
			continue
		text = read(args.root, rel)
		for pattern, lib in CORE_LIBRARY_BANNERS:
			m = re.search(pattern, text)
			if m:
				failed += 1
				error(f'bundles its own {lib}; WordPress ships it, so depend on the core handle (guideline 13)', rel, line_of(text, m.start()))
		for pattern, lib in NON_GPL_BANNERS:
			m = re.search(pattern, text, re.I)
			if m:
				failed += 1
				error(f'bundles {lib}; everything in the plugin must be GPL-compatible (guideline 1)', rel, line_of(text, m.start()))
		m = re.search(r'sweetalert2 v(\d+)\.(\d+)\.(\d+)', text, re.I)
		if m and (11, 4, 9) <= tuple(map(int, m.groups())) <= (11, 22, 3):
			failed += 1
			error(f'SweetAlert2 {".".join(m.groups())} makes its own remote calls; upgrade past 11.22.3 (guideline 7)', rel, line_of(text, m.start()))

	# Blocks
	for rel in files:
		if not rel.endswith('block.json'):
			continue
		try:
			block = json.loads(read(args.root, rel))
		except ValueError as e:
			failed += 1
			error(f'invalid JSON: {e}', rel, 1)
			continue
		name = block.get('name', '')
		if int(block.get('apiVersion', 1)) < 3:
			failed += 1
			error(f'{name or rel} uses apiVersion {block.get("apiVersion", 1)}; WordPress 7.0 needs 3', rel, 1)
		namespace = name.split('/')[0] if '/' in name else ''
		if not namespace or namespace in ('core', 'wordpress', 'wp'):
			failed += 1
			error(f'block name "{name}" needs the plugin\'s own namespace (my-plugin/block)', rel, 1)
		if not block.get('title'):
			failed += 1
			error(f'{name or rel} has no title', rel, 1)

	# Files the plugin loads by a literal path, and the ones each block.json names, are in the zip
	shipped = set(files)
	for rel in [f for f in files if f.endswith('.php')]:
		text = strip_php(read(args.root, rel))
		for m in LOADED_PATH.finditer(text):
			path = m.group('path').lstrip('/')
			target = os.path.normpath(os.path.join(os.path.dirname(rel), path)) if m.group('dir') else path
			if target not in shipped and not (args.ignore and re.search(args.ignore, rel)):
				failed += 1
				error(f'loads {target}, which is not in the zip (the plugin breaks on a clean install)', rel, line_of(text, m.start()))
	for rel in [f for f in files if f.endswith('block.json') and not f.startswith('src/')]:  # src/ holds the source copy
		try:
			block = json.loads(read(args.root, rel))
		except ValueError:
			continue
		for key in ('editorScript', 'script', 'viewScript', 'viewScriptModule', 'scriptModule', 'editorStyle', 'style', 'viewStyle', 'render'):
			for value in (block.get(key) if isinstance(block.get(key), list) else [block.get(key)]):
				if isinstance(value, str) and value.startswith('file:'):
					target = os.path.normpath(os.path.join(os.path.dirname(rel), value[5:]))
					if target not in shipped:
						failed += 1
						error(f'{key} names {value}, which is not in the zip', rel, 1)

	# A file the web server cannot read breaks a manual unzip
	for rel in files:
		mode = os.stat(os.path.join(args.root, rel)).st_mode
		if not mode & 0o004:
			failed += 1
			error(f'{rel} is not world-readable (chmod 644)', rel)

	# Uninstall
	if 'uninstall.php' in files and 'WP_UNINSTALL_PLUGIN' not in read(args.root, 'uninstall.php'):
		failed += 1
		error("uninstall.php must start with if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }", 'uninstall.php', 1)
	elif args.free and 'uninstall.php' not in files and not any(re.search(r'register_uninstall_hook|after_uninstall', read(args.root, f)) for f in files if f.endswith('.php')):
		warning('No uninstall.php, register_uninstall_hook() or Freemius after_uninstall action: the plugin leaves its options behind when deleted.')

	# Composer production dependencies only
	installed = next((f for f in files if f.endswith('vendor/composer/installed.json')), None)
	if installed:
		try:
			if json.loads(read(args.root, installed)).get('dev') is True:
				failed += 1
				error('vendor/ was installed with dev dependencies; run composer install --no-dev', installed, 1)
		except ValueError:
			pass

	# Guideline 4: built code comes with its source and build steps
	if args.free and any(f.startswith('build/') and f.endswith('.js') for f in files):
		has_src = any(f.startswith('src/') for f in files) and 'package.json' in files
		readme_text = read(args.root, 'readme.txt')
		has_repo = re.search(r'https?://(github\.com|gitlab\.com|bitbucket\.org)/[\w.-]+/[\w.-]+', readme_text)
		if not has_src and not has_repo:
			failed += 1
			error('build/ is compiled code: ship src/ and package.json, or link the public repository in readme.txt (guideline 4)', 'readme.txt', 1)

	if failed:
		print(f'\n✖ {failed} problem(s) in what the zip holds.')
		return 1
	print(f'✓ {len(files)} shipped files: no dev files, no bundled core or non-GPL libraries, blocks on apiVersion 3.')
	return 0


# --------------------------------------------------------------------------------------------
JS_DOMAIN_ARG = {'__': 1, '_x': 2, '_n': 3, '_nx': 4}  # index of the text domain argument
PHP_I18N = {'__': (0, 1), '_e': (0, 1), 'esc_html__': (0, 1), 'esc_html_e': (0, 1), 'esc_attr__': (0, 1), 'esc_attr_e': (0, 1),
	'_x': (0, 2), '_ex': (0, 2), 'esc_html_x': (0, 2), 'esc_attr_x': (0, 2), '_n': (0, 3), '_nx': (0, 4),
	'_n_noop': (0, 2), '_nx_noop': (0, 3)}
GATING = re.compile(r'(?i)\b(locked|unlock(s|ed)?|requires? (the )?pro\b|pro[- ]only|only (available )?in pro|upgrade to (use|unlock|enable))\b')


def js_blank(text):
	"""JS with comments blanked and string contents replaced by spaces (same length), for structure."""
	out, i, n = list(text), 0, len(text)
	while i < n:
		c = text[i]
		if c in '"\'`':
			j = i + 1
			while j < n and text[j] != c:
				j += 2 if text[j] == '\\' else 1
			for k in range(i + 1, min(j, n)):
				if out[k] != '\n':
					out[k] = ' '
			i = j + 1
		elif text.startswith('//', i) and (i == 0 or text[i - 1] not in ':\\'):
			j = text.find('\n', i)
			j = n if j < 0 else j
			for k in range(i, j):
				out[k] = ' '
			i = j
		elif text.startswith('/*', i):
			j = text.find('*/', i + 2)
			j = n if j < 0 else j + 2
			for k in range(i, j):
				if out[k] != '\n':
					out[k] = ' '
			i = j
		else:
			i += 1
	return ''.join(out)


def literal(raw):
	"""The value of a JS or PHP string literal, or None when the argument is not one."""
	raw = raw.strip()
	if len(raw) < 2 or raw[0] not in '"\'`' or raw[-1] != raw[0]:
		return None
	body = raw[1:-1]
	if raw[0] == '"':
		try:
			return json.loads(raw)
		except ValueError:
			pass
	return re.sub(r'\\(.)', r'\1', body) if raw[0] != '`' else (body if '${' not in body else None)


def translation_calls(text, blank, kind):
	"""(name, [args], index) for each translation call. kind: 'src', 'bundle' or 'php'."""
	if kind == 'php':
		pattern = re.compile(r'(?<![\w>:$])(' + '|'.join(sorted(PHP_I18N, key=len, reverse=True)) + r')\s*\(')
	elif kind == 'src':
		pattern = re.compile(r'(?<![\w$.])(__|_x|_n|_nx)\s*\(')
	else:  # minified: (0,o.__)("Text","domain"), wp.i18n.__("Text","domain")
		pattern = re.compile(r'(?<![\w$])(?:[\w$]+\.)+(__|_x|_n|_nx)\)?\s*\(')
	for m in pattern.finditer(blank):
		if kind != 'php' and re.search(r'(function|const|let|var)\s*$', blank[max(0, m.start() - 12):m.start()]):
			continue
		end = matching(blank, m.end())
		parts = split_args(blank, m.end(), end - 1)
		yield m.group(1), [text[a:b] for a, b in parts], m.start()


def pot_ids(path):
	"""msgids (with 'context\x04' prefixes) of a .pot/.po file."""
	ids, entry, key = set(), {}, None

	def flush():
		if entry.get('msgid'):
			ids.add((entry['msgctxt'] + '\x04' if 'msgctxt' in entry else '') + entry['msgid'])

	for line in open(path, encoding='utf-8', errors='ignore'):
		line = line.strip()
		m = re.match(r'^(msgctxt|msgid|msgid_plural|msgstr(?:\[\d+\])?)\s+"(.*)"$', line)
		if m:
			if m.group(1) in ('msgctxt', 'msgid') and any(k.startswith('msgstr') for k in entry):
				flush()
				entry = {}
			key = m.group(1)
			entry[key] = literal('"' + m.group(2) + '"') or ''
		elif line.startswith('"') and key:
			entry[key] += literal(line) or ''
		elif not line or line.startswith('#'):
			if any(k.startswith('msgstr') for k in entry):
				flush()
				entry, key = {}, None
	flush()
	return ids


def i18n(args):
	failed = 0

	def fail(msg, file, line=None):
		nonlocal failed
		failed += 1
		error(msg, file, line)

	files = list(shipped_files(args.root, args.ignore))
	pots = [f for f in shipped_files(args.root, None, all_files=True) if f.endswith('.pot')]
	main_pot = next((f for f in pots if os.path.basename(f) == f'{args.slug}.pot'), pots[0] if pots else None)
	known = pot_ids(os.path.join(args.root, main_pot)) if main_pot else None
	if args.free and not main_pot:
		fail(f'no languages/{args.slug}.pot in the zip', 'languages', None)
	missing = {}

	def track(text_value, ctx, rel, line):
		if known is None or text_value is None:
			return
		key = (ctx + '\x04' if ctx else '') + text_value
		if key not in known:
			missing.setdefault(rel, []).append((line, text_value))

	src_files = [f for f in files if f.startswith('src/') and f.endswith(('.js', '.jsx', '.ts', '.tsx'))]
	bundles = [f for f in files if f.startswith('build/') and f.endswith('.js')]
	calls = 0
	for rel in src_files + bundles:
		raw = read(args.root, rel)
		blank = js_blank(raw)
		kind = 'src' if rel.startswith('src/') else 'bundle'
		if kind == 'src':
			for m in re.finditer(r'(?:\bfunction\s+(__|_x|_n|_nx)\s*\(|\b(?:const|let|var)\s+(__|_x|_n|_nx)\s*=)', blank):
				fail(f'a local {m.group(1) or m.group(2)}() hides @wordpress/i18n; import it so the text is translated', rel, line_of(raw, m.start()))
		for name, parts, at in translation_calls(raw, blank, kind):
			calls += 1
			line = line_of(raw, at)
			want = JS_DOMAIN_ARG[name]
			if not parts:
				continue
			text_value = literal(parts[0])
			if text_value is None and kind == 'src':
				fail(f'{name}() text must be a string literal (gettext cannot extract a variable): {parts[0].strip()[:60]}', rel, line)
			if len(parts) <= want:
				fail(f'{name}() without a text domain: {raw[at:at + 80].strip()}', rel, line)
				continue
			domain = literal(parts[want])
			if domain is None:
				if kind == 'src':
					fail(f'{name}() text domain must be the literal \'{args.slug}\', not {parts[want].strip()[:40]}', rel, line)
				continue
			if domain != args.slug:
				fail(f'{name}() uses the text domain "{domain}"; it must be "{args.slug}"', rel, line)
				continue
			if kind == 'bundle':
				ctx = literal(parts[1]) if name == '_x' else (literal(parts[3]) if name == '_nx' and len(parts) > 3 else None)
				track(text_value, ctx, rel, line)
	for rel in [f for f in files if f.endswith('block.json')]:
		try:
			domain = json.loads(read(args.root, rel)).get('textdomain')
		except ValueError:
			continue
		if domain and domain != args.slug:
			fail(f'block.json textdomain "{domain}" must be "{args.slug}"', rel, 1)

	# PHP strings with the plugin's domain are in the .pot
	if known is not None:
		for rel in [f for f in files if f.endswith('.php') and not f.startswith(SDK_DIRS)]:
			raw = read(args.root, rel)
			text, bare = strip_php(raw), strip_php(raw, strings=True)
			for name, parts, at in translation_calls(text, bare, 'php'):
				text_i, domain_i = PHP_I18N[name]
				if len(parts) > domain_i and literal(parts[domain_i]) == args.slug:
					ctx = literal(parts[domain_i - 1]) if name in ('_x', '_ex', 'esc_html_x', 'esc_attr_x', '_nx', '_nx_noop') else None
					track(literal(parts[text_i]), ctx, rel, line_of(text, at))
	stale_pot = sum(len(v) for v in missing.values())
	for rel, items in missing.items():
		line, value = items[0]
		fail(f'{len(items)} string(s) are not in {main_pot}, e.g. "{value[:70]}". The .pot is older than the code: run npm run i18n.', rel, line)

	# Translations hold no string the code lost, and each JSON belongs to a script that ships
	if known is not None:
		shipped = set(shipped_files(args.root, None, all_files=True))
		for rel in sorted(shipped):
			if not rel.startswith('languages/'):
				continue
			if rel.endswith('.po'):
				stale = sorted(pot_ids(os.path.join(args.root, rel)) - known)
				if stale:
					fail(f'{len(stale)} string(s) the code no longer has, e.g. "{stale[0].split(chr(4))[-1][:70]}". Run npm run i18n.', rel, 1)
			elif rel.endswith('.json'):
				try:
					data = json.loads(read(args.root, rel))
				except ValueError:
					fail('invalid JSON translation file', rel, 1)
					continue
				source = data.get('source')
				if source and source not in shipped:
					fail(f'source {source} is not in the plugin; WordPress never loads this file', rel, 1)
				messages = (data.get('locale_data') or {}).get('messages') or (data.get('locale_data') or {}).get(args.slug) or {}
				stale = sorted(k for k in messages if k and k not in known)
				if stale:
					fail(f'{len(stale)} string(s) the code no longer has, e.g. "{stale[0].split(chr(4))[-1][:70]}". Run npm run i18n.', rel, 1)

		if args.free:
			for value in sorted(known):
				if GATING.search(value):
					warning(f'User-facing string reads as gating (guideline 5): "{value.split(chr(4))[-1][:90]}"', main_pot)

	if failed:
		print(f'\n✖ {failed} translation problem(s).')
		return 1
	print(f'✓ {calls} JS translation call(s) use "{args.slug}"' + (f', and {main_pot} holds every string the code has.' if known is not None else '.'))
	return 0


# --------------------------------------------------------------------------------------------
def freemius(args):
	files = set(shipped_files(args.root, None, all_files=True))
	if 'vendor/freemius/start.php' not in files:
		print('✓ The full Freemius SDK does not ship; nothing to check.')
		return 0
	failed = 0
	main = read(args.root, args.main)
	php = '\n'.join(strip_php(read(args.root, f)) for f in sorted(files) if f.endswith('.php') and not f.startswith(SDK_DIRS))
	if 'uninstall.php' in files:
		failed += 1
		error('Freemius tracks uninstalls through register_uninstall_hook(), which WordPress skips when uninstall.php exists. '
			'Move the cleanup to the SDK\'s after_uninstall action and drop uninstall.php.', 'uninstall.php', 1)
	if not re.search(r'after_uninstall', php):
		warning('No Freemius after_uninstall action: the plugin leaves its data behind when it is deleted.', args.main)
	if args.free:
		init = re.search(r'fs_dynamic_init\s*\((.*?)\)\s*;', php, re.S)
		if init and not re.search(r'[\'"]pricing[\'"]\s*=>\s*false', init.group(1)):
			failed += 1
			error("Freemius registers its own pricing page, which loads remote scripts and Google Analytics: set 'pricing' => false in the menu settings", args.main, 1)
		if not re.search(r'[\'"]pricing_url[\'"]', php):
			warning("No pricing_url filter: Freemius' own pricing page is still reachable by URL.", args.main)
		if re.search(r'[\'"]is_premium[\'"]\s*=>\s*true', php):
			failed += 1
			error("A free build must init Freemius with 'is_premium' => false.", args.main, 1)
	if failed:
		print(f'\n✖ {failed} Freemius problem(s).')
		return 1
	print('✓ Freemius SDK set up the way WordPress.org and the SDK expect.')
	return 0


def main():
	parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
	parser.add_argument('check', choices=['trialware', 'hosts', 'links', 'readme', 'code', 'package', 'i18n', 'freemius'])
	parser.add_argument('--root', default='.', help='The plugin folder (default: .)')
	parser.add_argument('--ignore', default='', help='Regex of paths to leave out, e.g. vendor/freemius/')
	parser.add_argument('--main', default='plugin.php', help='Main plugin file (default: plugin.php)')
	parser.add_argument('--slug', default='', help='Plugin slug (default: the folder name)')
	parser.add_argument('--free', action='store_true', help='A WordPress.org build: apply the directory-only rules')
	parser.add_argument('--offline', dest='network', action='store_false', help='Skip the checks that ask WordPress.org')
	args = parser.parse_args()
	args.slug = args.slug or os.path.basename(os.path.abspath(args.root))
	if args.ignore in ('', '^$'):
		args.ignore = None
	checks = {'trialware': trialware, 'hosts': hosts, 'links': links, 'readme': readme, 'code': code,
		'package': package, 'i18n': i18n, 'freemius': freemius}
	result = checks[args.check](args)
	if result and not error.count:
		print(f'✓ Every problem above is signed off in .github/compliance/allow.txt ({len(ALLOWED)}).')
		return 0
	return 1 if error.count else result


if __name__ == '__main__':
	sys.exit(main())
