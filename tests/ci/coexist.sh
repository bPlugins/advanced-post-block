#!/usr/bin/env bash
# Free + Pro side by side (3D Viewer's coexistence test). Runs against wp-env, started by checks.yml with:
#   free build: the plugin as <slug>/, and tests/ci/pro-stub as <slug>-pro/ (Pro is a private repo)
#   Pro build:  the plugin as <slug>-pro/, and the free plugin's latest tested build as <slug>/
# In both load orders: nothing fatal, the block is registered exactly once, and free stays idle while
# Pro is active (it loads only its main file and the Pro check). With Pro deactivated, free takes over.
#
#   SLUG=advanced-post-block MAIN_FILE=plugin.php FREE_BUILD=true BLOCK=ap-block/posts bash tests/ci/coexist.sh
set -uo pipefail
: "${SLUG:?}" "${MAIN_FILE:?}" "${FREE_BUILD:?}" "${BLOCK:?}"
WP_ENV=${WP_ENV:-npx -y @wordpress/env@10}
FREE="$SLUG/$MAIN_FILE"
PRO="$SLUG-pro/$MAIN_FILE"
if [ "$FREE_BUILD" = true ]; then SELF=$SLUG; else SELF=$SLUG-pro; fi
INSPECT="wp-content/plugins/$SELF/tests/ci/coexist-inspect.php"
FAIL=0
wp() { $WP_ENV run cli wp "$@" 2>/dev/null; }
fail() { echo "::error::coexistence ($1): $2"; FAIL=1; }

inspect() { # label -> JSON on stdout, or a failure when WordPress did not load
	local out
	out=$(wp eval-file "$INSPECT" "$SLUG" "$SLUG-pro" "$BLOCK" | grep -E '^\{' | tail -1)
	[ -n "$out" ] || { fail "$1" "WordPress did not load (fatal error?)"; echo '{}'; return; }
	echo "$out"
}

check() { # label json expect(free-idle|free-active)
	python3 - "$1" "$2" "$3" "$SLUG" <<'PY' || FAIL=1
import json, sys
label, raw, expect, slug = sys.argv[1:]
d = json.loads(raw) if raw.strip() else {}
problems = []
if not d:
    sys.exit(1)
if not d.get('block'):
    problems.append('the block is not registered')
free_files = d['loaded'].get(slug, 0)
if expect == 'free-idle' and free_files > 3:
    problems.append(f'free loaded {free_files} files while Pro is active; it must stay idle')
if expect == 'free-active' and free_files <= 3:
    problems.append(f'free loaded only {free_files} files with Pro inactive; it should take over')
print(f"  {label}: PHP {d['php']}, files loaded {d['loaded']}, block from {d.get('block_from') or '?'}")
for p in problems:
    print(f'::error::coexistence ({label}): {p}')
sys.exit(1 if problems else 0)
PY
}

front() { # the front page renders
	local code
	code=$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8888/)
	[ "$code" = 200 ] || fail "$1" "front page answers $code"
}

wp plugin list --fields=name,status
for order in free-first pro-first; do
	if [ "$order" = free-first ]; then list="[\"$FREE\",\"$PRO\"]"; else list="[\"$PRO\",\"$FREE\"]"; fi
	wp option update active_plugins "$list" --format=json >/dev/null
	echo "== both active, $order: $(wp option get active_plugins --format=json)"
	if [ "$FREE_BUILD" = true ]; then
		# The stub registers nothing, so with free idle there is no block: free must load no more than its guard.
		out=$(inspect "$order")
		python3 - "$out" "$SLUG" <<'PY' || FAIL=1
import json, sys
d = json.loads(sys.argv[1] or '{}')
if not d: sys.exit(1)
n = d['loaded'].get(sys.argv[2], 0)
print(f"  PHP {d['php']}, files loaded {d['loaded']}, block registered: {d['block']}")
if n > 3 or d['block']:
    print(f'::error::coexistence: free loaded {n} files and registered its block while Pro is active; it must stay idle')
    sys.exit(1)
PY
	else
		check "$order" "$(inspect "$order")" free-idle
	fi
	front "$order"
done

echo "== Pro deactivated"
wp option update active_plugins "[\"$FREE\"]" --format=json >/dev/null
check "free alone" "$(inspect 'free alone')" free-active
front "free alone"

$WP_ENV run cli --env-cwd=wp-content cat debug.log > coexist-debug.log 2>/dev/null || true
BAD=$(grep -iE 'PHP (Fatal|Parse|Warning|Notice|Deprecated)' coexist-debug.log | grep -E "plugins/($SLUG|$SLUG-pro)/" | grep -v '/vendor/freemius/' || true)
if [ -n "$BAD" ]; then echo "$BAD"; fail debug.log "PHP errors while both plugins were active"; fi

[ "$FAIL" = 0 ] && echo "✓ Free and Pro coexist in both load orders; free takes over alone." || exit 1
