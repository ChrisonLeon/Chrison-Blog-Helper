#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
command -v docker >/dev/null || { echo 'Docker 未安装，请先安装 Docker Desktop 并启动'; exit 1; }
mkdir -p .test-runtime/reports
report=".test-runtime/reports/central-$(date +%Y%m%d-%H%M%S)-$$.log"
exec > >(tee "$report") 2>&1
echo "中央服务测试日志: $report"
docker compose up -d --build
docker compose exec -T central php -v
docker compose exec -T central sh -c 'find /var/www/html /opt/cbh-tests /opt/cbh-shared -name "*.php" -print0 | xargs -0 -n1 php -l'
docker compose exec -T central php bin/migrate.php
docker compose exec -T central php bin/migrate.php
docker compose exec -T central php /opt/cbh-tests/contract.php
docker compose exec -T central php /opt/cbh-tests/protocol-negotiation.php
docker compose exec -T central php /opt/cbh-tests/docker/migration-retention.php
# New test admin only; repeat execution may find existing user.
printf '%s\n' 'FixturePass2027!' | docker compose exec -T central php bin/create-admin.php fixture-admin || true
python3 tests/integration/central.py
