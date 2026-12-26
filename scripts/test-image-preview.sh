#!/usr/bin/env bash
# Dedicated preview sandbox; leaves the existing 18080 service/database untouched.
set -euo pipefail
cd "$(dirname "$0")/.."
docker info >/dev/null || { echo '请在 Docker Desktop 已启动的 Mac 本机终端运行'; exit 1; }
unset COMPOSE_FILE
export COMPOSE_PROJECT_NAME=cbh2027-image-preview PHP_VERSION=8.3 CBH_TEST_HTTP_PORT=18081
mkdir -p .test-runtime/reports
report=".test-runtime/reports/image-preview-$(date +%Y%m%d-%H%M%S)-$$.log"
exec > >(tee "$report") 2>&1
echo "图片预览验收日志: $report"
docker compose up -d --build
docker compose exec -T central php -v
docker compose exec -T central sh -c 'find /var/www/html/admin /var/www/html/src -name "*.php" -print0 | xargs -0 -n1 php -l'
docker compose exec -T central php bin/migrate.php
printf '%s\n' 'FixturePass2027!' | docker compose exec -T central php bin/create-admin.php fixture-admin || true
python3 tests/integration/image-preview.py
echo '预览环境保留运行：http://127.0.0.1:18081/admin/?page=images'
echo '测试账号 fixture-admin；密码 FixturePass2027!（仅本地）'
echo '停止预览服务：CBH_TEST_HTTP_PORT=18081 docker compose -p cbh2027-image-preview down'
