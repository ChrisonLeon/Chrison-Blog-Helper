#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
version="${1:-1.2.1}"
root="$PWD/.test-runtime/typecho-$version"
mkdir -p .test-runtime
if [[ -e "$root" ]]; then echo "Fixture directory already exists: $root (remove manually before repeat)"; exit 1; fi
git clone --depth 1 --branch "v$version" https://github.com/typecho/typecho "$root"
mkdir -p "$root/usr/plugins"
target="${CBH_TEST_TARGET:-new}"
if [[ "$target" == old && "${CBH_TEST_COMPAT:-}" == 1 ]]; then
    cp -R /legacy-compat/typecho/BlogHelper "$root/usr/plugins/"
else
    [[ "$target" == new ]] || exit 2
    cp -R blog-connectors/typecho/BlogHelper "$root/usr/plugins/"
fi
cp tests/integration/typecho-config.php "$root/config.inc.php"
php tests/integration/typecho-setup.php "$root" "$version"
php -S 127.0.0.1:18881 -t "$root" > .test-runtime/typecho-server.log 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true' EXIT
sleep 2
url=http://127.0.0.1:18881/usr/plugins/BlogHelper/push.php
expected=1
if [[ "$target" == new ]]; then
    python3 tests/integration/connectors.py "$url" typecho "$root/fixture.sqlite"
    if [[ "${CBH_TEST_COMPAT:-}" == 1 ]]; then
        for mode in old-rejected new-v1-rejected auto-v2; do php tests/integration/central-connector-compat.php "$mode" "$url"; done
        expected=2
    fi
else
    php tests/integration/central-connector-compat.php auto-v1 "$url"
    php tests/integration/central-connector-compat.php new-v2-probe "$url"
fi
python3 - "$root/fixture.sqlite" "$expected" "$target" <<'PY'
import sqlite3,sys
db=sqlite3.connect(sys.argv[1]); expected=int(sys.argv[2])
for table in ('wechat','status'):
    assert db.execute('SELECT COUNT(*) FROM typecho_blog_helper_'+table).fetchone()[0]==expected,table
assert db.execute("SELECT COUNT(*) FROM typecho_contents WHERE type='post'").fetchone()[0]==expected
if sys.argv[3]=='new':
    assert db.execute("SELECT COUNT(*) FROM typecho_contents WHERE type='post' AND status='publish' AND authorId=1").fetchone()[0]==expected
    assert db.execute("SELECT COUNT(*) FROM typecho_relationships r JOIN typecho_metas m ON r.mid=m.mid WHERE m.type='category' AND m.mid=1").fetchone()[0]==expected
    assert db.execute("SELECT COUNT(*) FROM typecho_relationships r JOIN typecho_metas m ON r.mid=m.mid WHERE m.type='tag' AND m.name='fixture'").fetchone()[0]==expected
print('PASS Typecho database counts, duplicate protection and publication assertions')
PY
if [[ "$target" == old && "${CBH_TEST_UPGRADE:-0}" == 1 ]]; then
    snapshot="$PWD/.test-runtime/typecho-legacy-snapshot.json"
    python3 tests/integration/typecho-upgrade-check.py before "$root/fixture.sqlite" "$snapshot"
    # Replace the container copy only; no activate/deactivate or DB/config reset.
    # Restart the disposable PHP worker to eliminate stale cached file resolution/opcodes.
    kill "$pid"
    wait "$pid" 2>/dev/null || true
    mv "$root/usr/plugins/BlogHelper" "$PWD/.test-runtime/typecho-old-plugin-$version"
    cp -R blog-connectors/typecho/BlogHelper "$root/usr/plugins/"
    php -d opcache.enable_cli=0 -S 127.0.0.1:18881 -t "$root" >> .test-runtime/typecho-server.log 2>&1 &
    pid=$!
    python3 tests/integration/check-connector-version.py "$url" 2027.0.2
    php tests/integration/central-connector-compat.php auto-v2 "$url"
    python3 tests/integration/typecho-upgrade-check.py after "$root/fixture.sqlite" "$snapshot"
fi
