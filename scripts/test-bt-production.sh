#!/usr/bin/env bash
# Rehearse the two PHP 8.4 production choices on the Mac, NOT the production host.
set -euo pipefail
cd "$(dirname "$0")/.."
mode="${1:-all}"
if [[ "$mode" == all ]]; then
    bash scripts/test-bt-production.sh current-db
    bash scripts/test-bt-production.sh mysql84
    echo 'PASS both PHP 8.4 target combinations'
    exit 0
fi
case "$mode" in
    current-db)
        export CBH_BT_TARGET_MYSQL=5.7.40 CBH_BT_TARGET_PLATFORM=linux/amd64
        ;;
    mysql84)
        export CBH_BT_TARGET_MYSQL=8.4
        case "$(uname -m)" in
            arm64|aarch64) export CBH_BT_TARGET_PLATFORM=linux/arm64 ;;
            x86_64) export CBH_BT_TARGET_PLATFORM=linux/amd64 ;;
            *) echo 'Unsupported Mac architecture'; exit 2 ;;
        esac
        ;;
    *) echo 'Usage: bash scripts/test-bt-production.sh [all|current-db|mysql84]'; exit 2 ;;
esac
docker info >/dev/null || { echo '请在 Docker Desktop 已启动的 Mac 本机终端运行'; exit 1; }
export COMPOSE_FILE=compose.bt-production.yaml
export COMPOSE_PROJECT_NAME="cbh2027-bt-target-$mode-$(date +%Y%m%d%H%M%S)-$$"
CBH_TEST_HTTP_PORT="$(python3 scripts/select-fixture-port.py)"
export CBH_TEST_HTTP_PORT
mkdir -p .test-runtime/reports
report=".test-runtime/reports/bt-production-$mode-$(date +%Y%m%d-%H%M%S)-$$.log"
exec > >(tee "$report") 2>&1
echo "测试：Nginx 1.30.6 / PHP-FPM 8.4 / MySQL $CBH_BT_TARGET_MYSQL ($CBH_BT_TARGET_PLATFORM)"
echo "仅本地 127.0.0.1:${CBH_TEST_HTTP_PORT}，独立容器及数据卷；不会接触线上生产"
cleanup() {
    local result=$?
    trap - EXIT
    docker compose down -v --remove-orphans || result=1
    if [[ "$result" == 0 ]]; then
        echo "PASS BaoTa PHP 8.4 production-target rehearsal: $mode"
    else
        echo "FAIL BaoTa production-target rehearsal: $mode (exit $result); see $report"
    fi
    exit "$result"
}
trap cleanup EXIT
docker compose config --quiet
docker compose pull db
docker compose build --pull central web
bash scripts/test-docker.sh
docker compose exec -T web nginx -t
php_actual="$(docker compose exec -T central php -r 'echo PHP_VERSION;')"
mysql_actual="$(docker compose exec -T central php -r "require '/var/www/html/core.php';echo cbh_db()->getAttribute(PDO::ATTR_SERVER_VERSION);")"
nginx_actual="$(docker compose exec -T web nginx -v 2>&1)"
printf 'Verified PHP: %s\nVerified MySQL: %s\nVerified Nginx: %s\n' "$php_actual" "$mysql_actual" "$nginx_actual"
[[ "$php_actual" == 8.4.* ]]
case "$mode" in
    current-db) [[ "$mysql_actual" == 5.7.40 || "$mysql_actual" == 5.7.40-* ]] ;;
    mysql84) [[ "$mysql_actual" == 8.4.* ]] ;;
esac
[[ "$nginx_actual" == *"nginx/1.30.6" ]]
python3 tests/integration/bt-staging.py
