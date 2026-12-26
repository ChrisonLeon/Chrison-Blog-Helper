#!/usr/bin/env bash
# Exact installed versions reported by the user; disposable and loopback-only.
# Run from Mac Docker Desktop, not from the production server.
set -euo pipefail
cd "$(dirname "$0")/.."
docker info >/dev/null || { echo '请在 Docker Desktop 已启动的 Mac 本机终端运行'; exit 1; }
export COMPOSE_FILE=compose.bt-staging.yaml
export COMPOSE_PROJECT_NAME="cbh2027-bt-$(date +%Y%m%d%H%M%S)-$$"
CBH_TEST_HTTP_PORT="$(python3 scripts/select-fixture-port.py)"
export CBH_TEST_HTTP_PORT
mkdir -p .test-runtime/reports
report=".test-runtime/reports/bt-staging-$(date +%Y%m%d-%H%M%S)-$$.log"
exec > >(tee "$report") 2>&1
echo "宝塔同版本隔离验证：$report"
echo "目标 Nginx 1.30.6 / PHP-FPM 8.2.35 / MySQL 5.7.40"
echo "仅使用独立容器及数据卷，监听本机 127.0.0.1:${CBH_TEST_HTTP_PORT}；不会连接线上数据库。"
cleanup() {
    local result=$?
    trap - EXIT
    docker compose down -v --remove-orphans || echo '独立测试环境清理未完全成功，请核对项目名：' "$COMPOSE_PROJECT_NAME"
    if [[ "$result" == 0 ]]; then
        echo 'PASS BaoTa exact-version rehearsal complete'
    else
        echo "FAIL BaoTa rehearsal (exit $result); see $report"
    fi
    exit "$result"
}
trap cleanup EXIT

# No substitution of image tags: unavailable exact versions are an explicit test blocker.
docker compose config --quiet
bash scripts/test-docker.sh
docker compose exec -T web nginx -t
php_actual="$(docker compose exec -T central php -r 'echo PHP_VERSION;')"
mysql_actual="$(docker compose exec -T central php -r "require '/var/www/html/core.php';echo cbh_db()->getAttribute(PDO::ATTR_SERVER_VERSION);")"
nginx_actual="$(docker compose exec -T web nginx -v 2>&1)"
printf 'Verified PHP: %s\nVerified MySQL: %s\nVerified Nginx: %s\n' "$php_actual" "$mysql_actual" "$nginx_actual"
[[ "$php_actual" == "8.2.35" ]]
[[ "$mysql_actual" == "5.7.40" || "$mysql_actual" == 5.7.40-* ]]
[[ "$nginx_actual" == *"nginx/1.30.6" ]]
python3 tests/integration/bt-staging.py
