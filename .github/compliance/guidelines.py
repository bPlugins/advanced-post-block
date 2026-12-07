#!/usr/bin/env python3
"""
WordPress.org guideline checks for a SHIPPING tree (the `testing` branch or a release tag).

  python3 .github/compliance/guidelines.py trialware            guideline 5
  python3 .github/compliance/guidelines.py hosts [--ignore RE]  guidelines 6, 7 and 9
  python3 .github/compliance/guidelines.py links [--main FILE]  guideline 12
  python3 .github/compliance/guidelines.py readme [--free]       guidelines 1, 12, 15 and the readme rules
  python3 .github/compliance/guidelines.py code [--free]         guidelines 8, 11 and the review team's code rules
  python3 .github/compliance/guidelines.py package [--free]      guidelines 1, 4, 13, the block rules and the zip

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
           WP_UNINSTALL_PLUGIN; free builds ship the source and build files of build/ (guideline 4).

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

# The licensing SDKs define those functions; what matters is that the plugin's own code never calls them.
SDK_DIRS = ('vendor/freemius-lite/', 'vendor/freemius/')

# Namespaces and schema ids: strings, never fetched
ALWAYS_ALLOWED = {'www.w3.org', 'w3.org', 'schemas.wp.org', 'localhost', 'example.com', 'example.org', 'www.example.com'}

HOST_IN_CODE = re.compile(r'(?:https?|wss?)://([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,})(?![a-z0-9-])', re.I)
HOST_IN_TEXT = re.compile(r'(?<![@\w.-])([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,})(?![\w-])', re.I)
URL_IN_TEXT = re.compile(r'https?://[^\s<>"\'`\])]+', re.I)


def error(msg, file=None, line=None):
	where = (f' file={file},line={line}' if line else f' file={file}') if file else ''
	print(f'::error{where}::{msg}')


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
	generic = [(re.compile(m), why) for m, why in GENERIC_MARKERS]
	own = [(re.compile(m), 'Pro-only code (pro-markers.txt)') for m in list_file('pro-markers.txt')]
	found = 0
	for rel in shipped_files(args.root, args.ignore):
		text = read(args.root, rel)
		for regex, why in (own if rel.startswith(SDK_DIRS) else generic + own):
			for m in regex.finditer(text):
				found += 1
				error(f'{why}: "{snippet(text, m.start(), m.end())}"', rel, line_of(text, m.start()))
				break  # one per marker and file is enough to act on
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
def fetch(url, method):
	req = urllib.request.Request(url, method=method, headers={
		'User-Agent': 'Mozilla/5.0 (compatible; readme-link-check)',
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
		if status is not None and status < 500 and status != 429:
			break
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
]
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


def code(args):
	failed = 0
	php_rules = [(re.compile(r, re.M), why) for r, why in PHP_RULES]
	free_rules = [(re.compile(r, re.M), why) for r, why in FREE_PHP_RULES]
	js_rules = [(re.compile(r), why) for r, why in JS_RULES]
	unguarded = []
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
					failed += 1
					error(f'{why}: "{snippet(text, m.start(), m.end())}"', rel, line_of(text, m.start()))
			# Direct file access: every PHP file with code stops when WordPress is not loaded
			body = re.sub(r'<\?php|\?>|\s', '', text)
			if body and not rel.endswith('.asset.php') and not re.search(r'defined\s*\(\s*[\'"](ABSPATH|WPINC|WP_UNINSTALL_PLUGIN)[\'"]\s*\)', text):
				unguarded.append(rel)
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
		elif rel.endswith(('.js', '.mjs')):
			for regex, why in js_rules:
				for m in regex.finditer(raw):
					failed += 1
					error(f'{why}: "{snippet(raw, m.start(), m.end())}"', rel, line_of(raw, m.start()))
	for rel in unguarded:
		failed += 1
		error("no ABSPATH guard: start the file with if ( ! defined( 'ABSPATH' ) ) { exit; }", rel, 1)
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
]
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

	# Uninstall
	if 'uninstall.php' in files and 'WP_UNINSTALL_PLUGIN' not in read(args.root, 'uninstall.php'):
		failed += 1
		error("uninstall.php must start with if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }", 'uninstall.php', 1)
	elif args.free and 'uninstall.php' not in files and not any('register_uninstall_hook' in read(args.root, f) for f in files if f.endswith('.php')):
		warning('No uninstall.php or register_uninstall_hook(): the plugin leaves its options behind when deleted.')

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


def main():
	parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
	parser.add_argument('check', choices=['trialware', 'hosts', 'links', 'readme', 'code', 'package'])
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
	return {'trialware': trialware, 'hosts': hosts, 'links': links, 'readme': readme, 'code': code, 'package': package}[args.check](args)


if __name__ == '__main__':
	sys.exit(main())
