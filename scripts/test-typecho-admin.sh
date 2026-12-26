#!/usr/bin/env bash
# Real official Typecho installation + authenticated backend action regression.
set -euo pipefail
cd "$(dirname "$0")/.."
[[ "${1:-1.3.0}" == 1.3.0 ]] || { echo 'This full-install regression currently supports Typecho 1.3.0'; exit 2; }
mkdir -p .test-runtime
root="$PWD/.test-runtime/typecho-admin-1.3.0"
[[ ! -e "$root" ]] || { echo 'Fixture already exists (use fresh test container)'; exit 1; }
git clone --depth 1 --branch v1.3.0 https://github.com/typecho/typecho "$root"
cp -R blog-connectors/typecho/BlogHelper "$root/usr/plugins/"
# Private synthetic site and DB, confined to the disposable container.
base=http://127.0.0.1:18883
db="$root/fixture.sqlite"
export TYPECHO_SITE_URL="$base" TYPECHO_DB_ADAPTER=Pdo_SQLite TYPECHO_DB_FILE="$db"
export TYPECHO_USER_NAME=fixtureadmin TYPECHO_USER_PASSWORD=FixtureAdminTestPassword2027 TYPECHO_USER_MAIL=fixture@example.org
(cd "$root" && php install.php)
php -d opcache.enable_cli=0 -S 127.0.0.1:18883 -t "$root" > .test-runtime/typecho-admin-server.log 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true' EXIT
sleep 2
python3 tests/integration/typecho-admin.py "$base" "$db"
