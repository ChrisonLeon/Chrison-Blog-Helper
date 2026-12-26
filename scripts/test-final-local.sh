#!/usr/bin/env bash
# Final supplement: run full central suite on Oracle MySQL 8.0 and bounded concurrency.
# No connection to production and no reuse of the MariaDB fixture volume.
set -euo pipefail
cd "$(dirname "$0")/.."
docker info >/dev/null || { echo '请在 Docker Desktop 已启动的 Mac 本机终端运行'; exit 1; }
run_id="$(date +%Y%m%d-%H%M%S)-$$"
dir=".test-runtime/reports/final-local-$run_id"
mkdir -p "$dir"
export COMPOSE_FILE=compose.mysql.yaml COMPOSE_PROJECT_NAME="cbh2027-final-$run_id" PHP_VERSION=8.3
CBH_TEST_HTTP_PORT="$(python3 scripts/select-fixture-port.py)"
export CBH_TEST_HTTP_PORT
exec > >(tee "$dir/run.log") 2>&1
echo "隔离测试端口：127.0.0.1:$CBH_TEST_HTTP_PORT"
cleanup() {
    local rc=$?
    trap - EXIT
    docker compose logs --tail=80 >> "$dir/containers.log" 2>&1 || true
    docker compose down -v --remove-orphans >> "$dir/containers.log" 2>&1 || rc=1
    if [[ "$rc" -eq 0 ]]; then
        echo 'PASS final local MySQL and concurrency' | tee "$dir/summary.txt"
    else
        echo "FAIL final local test (exit $rc)" | tee "$dir/summary.txt"
    fi
    echo "测试日志：$dir"
    exit "$rc"
}
trap cleanup EXIT
bash scripts/test-docker.sh
python3 tests/integration/concurrency.py
