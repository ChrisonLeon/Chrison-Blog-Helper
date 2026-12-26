#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
version="${1:-1.3.0}"
root="$PWD/.test-runtime/typecho-mysql-$version"
[[ "$PWD" == /opt/cbh-test && "${WP_TEST_DB_HOST:-}" == db:3306 ]] || { echo 'This test must run in the disposable CMS Docker image'; exit 2; }
export CBH_TYPECHO_MYSQL=1
mkdir -p .test-runtime
[[ ! -e "$root" ]] || exit 2
git clone --depth 1 --branch "v$version" https://github.com/typecho/typecho "$root"
mkdir -p "$root/usr/plugins"
cp -R blog-connectors/typecho/BlogHelper "$root/usr/plugins/"
cp tests/integration/typecho-mysql-config.php "$root/config.inc.php"
php tests/integration/typecho-mysql-setup.php "$root" "$version"
php -S 127.0.0.1:18881 -t "$root" > .test-runtime/typecho-mysql-server.log 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true' EXIT
sleep 2
python3 tests/integration/connectors.py http://127.0.0.1:18881/usr/plugins/BlogHelper/push.php typecho-mysql
php tests/integration/typecho-mysql-setup.php "$root" "$version" verify 1
