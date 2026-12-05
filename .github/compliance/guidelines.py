#!/usr/bin/env python3
"""
WordPress.org guideline checks for a SHIPPING tree (the `testing` branch or a release tag).

  python3 .github/compliance/guidelines.py trialware            guideline 5
  python3 .github/compliance/guidelines.py hosts [--ignore RE]  guidelines 6, 7 and 9
  python3 .github/compliance/guidelines.py links [--main FILE]  guideline 12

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

Standard library only. Errors are printed as GitHub annotations.
"""
import argparse
import concurrent.futures
import http.client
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
	where = f' file={file},line={line}' if file else ''
	print(f'::error{where}::{msg}')


def warning(msg, file=None):
	where = f' file={file}' if file else ''
	print(f'::warning{where}::{msg}')


def shipped_files(root, ignore=None, skip_dirs=()):
	"""Relative paths of the files that ship, code only."""
	ignore_re = re.compile(ignore) if ignore else None
	for top in sorted(os.listdir(root)):
		if top in NOT_SHIPPED or top in skip_dirs:
			continue
		path = os.path.join(root, top)
		walk = [(root, [], [top])] if os.path.isfile(path) else os.walk(path)
		for folder, dirs, files in walk:
			dirs[:] = sorted(d for d in dirs if d != 'node_modules')
			for name in sorted(files):
				rel = os.path.relpath(os.path.join(folder, name), root)
				if not name.endswith(CODE_EXT) or (ignore_re and ignore_re.search(rel)):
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


def main():
	parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
	parser.add_argument('check', choices=['trialware', 'hosts', 'links'])
	parser.add_argument('--root', default='.', help='The plugin folder (default: .)')
	parser.add_argument('--ignore', default='', help='Regex of paths to leave out, e.g. vendor/freemius/')
	parser.add_argument('--main', default='plugin.php', help='Main plugin file, for links (default: plugin.php)')
	args = parser.parse_args()
	if args.ignore in ('', '^$'):
		args.ignore = None
	return {'trialware': trialware, 'hosts': hosts, 'links': links}[args.check](args)


if __name__ == '__main__':
	sys.exit(main())
