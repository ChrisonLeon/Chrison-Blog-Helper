#!/usr/bin/env bash
# Test logical export/import of synthetic APP tables across 5.7 -> 8.0 -> 8.4.
# All databases/volumes are disposable, no host ports and no real-data mounts.
set -euo pipefail
cd "$(dirname "$0")/.."
docker info >/dev/null || { echo '请在 Docker Desktop 已启动的 Mac 本机终端运行'; exit 1; }
export COMPOSE_FILE=compose.bt-data-migration.yaml
export COMPOSE_PROJECT_NAME="cbh2027-bt-chain-$(date +%Y%m%d%H%M%S)-$$"
dir=".test-runtime/reports/bt-data-migration-$(date +%Y%m%d-%H%M%S)-$$"
umask 077
mkdir -p "$dir"
exec > >(tee "$dir/run.log") 2>&1
cleanup() {
    local result=$?
    trap - EXIT
    docker compose down -v --remove-orphans || result=1
    if [[ "$result" == 0 ]]; then
        echo 'PASS synthetic application data migration 5.7 -> 8.0 -> 8.4 and repeat upgrade'
    else
        echo "FAIL data migration chain (exit $result); see $dir/run.log"
    fi
    exit "$result"
}
trap cleanup EXIT
docker compose config --quiet
docker compose up -d --build central
start_db() {
    docker compose up -d --wait "$1"
    docker compose exec -T "$1" sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u "$MYSQL_USER" -N -e "SELECT VERSION()" "$MYSQL_DATABASE"'
}
snapshot() {
    docker compose exec -T central php /opt/cbh-tests/docker/mysql-chain.php snapshot "$1" > "$dir/$1.json"
}
dump_db() {
    docker compose exec -T "$1" sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump -u "$MYSQL_USER" --no-tablespaces --single-transaction --set-gtid-purged=OFF --skip-lock-tables --hex-blob --default-character-set=utf8mb4 "$MYSQL_DATABASE"' > "$dir/$1.sql"
    test -s "$dir/$1.sql"
}
load_db() {
    docker compose exec -T "$1" sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u "$MYSQL_USER" --default-character-set=utf8mb4 "$MYSQL_DATABASE"' < "$dir/$2.sql"
}
start_db db57
docker compose exec -T central php /opt/cbh-tests/docker/mysql-chain.php seed db57
snapshot db57
dump_db db57
docker compose stop db57
start_db db80
load_db db80 db57
snapshot db80
cmp "$dir/db57.json" "$dir/db80.json"
echo 'PASS six legacy tables, row hashes, table collation and indexes after 5.7 -> 8.0'
dump_db db80
docker compose stop db80
start_db db84
load_db db84 db80
snapshot db84
cmp "$dir/db57.json" "$dir/db84.json"
echo 'PASS six legacy tables, row hashes, table collation and indexes after 8.0 -> 8.4'
docker compose exec -T central php bin/migrate.php
docker compose exec -T central php bin/migrate.php
docker compose exec -T central php /opt/cbh-tests/docker/mysql-chain.php snapshot db84 > "$dir/db84-after-plugin-upgrade.json"
cmp "$dir/db57.json" "$dir/db84-after-plugin-upgrade.json"
docker compose exec -T central php -r 'require "/var/www/html/core.php";$r=cbh_fetch("SELECT COUNT(*) n FROM ".cbh_table("schema_version")." WHERE version=?",["2027.0.0"]);if((int)$r["n"]!==1)exit(2);'
echo 'PASS legacy rows and schema-version uniqueness after repeated application migration'
