#!/usr/bin/env bash
# Run the three supported central PHP targets in independent fresh test databases.
# Use fresh dedicated loopback ports; leave all existing test/preview services untouched.
set -euo pipefail
cd "$(dirname "$0")/.."
docker info >/dev/null || { echo '请在 Docker Desktop 已启动的 Mac 本机终端运行'; exit 1; }
run_id="$(date +%Y%m%d-%H%M%S)-$$"
dir=".test-runtime/reports/central-matrix-$run_id"
mkdir -p "$dir"
report="$dir/summary.txt"
failures=0
export COMPOSE_FILE=compose.yaml
for version in 8.2 8.3 8.4; do
    project="cbh2027-matrix-$run_id-php${version//./-}"
    printf '\n=== Central PHP %s ===\n' "$version" | tee -a "$report"
    rc=0
    port="$(python3 scripts/select-fixture-port.py)"
    printf '隔离测试端口：127.0.0.1:%s\n' "$port" | tee -a "$report"
    (
        export COMPOSE_PROJECT_NAME="$project" PHP_VERSION="$version" CBH_TEST_HTTP_PORT="$port"
        bash scripts/test-docker.sh
    ) 2>&1 | tee "$dir/php$version.log" || rc=$?
    # Clean only this randomly named fixture, never the normal central project.
    COMPOSE_PROJECT_NAME="$project" PHP_VERSION="$version" CBH_TEST_HTTP_PORT="$port" docker compose logs --tail=80 >> "$dir/php$version.log" 2>&1 || true
    if ! COMPOSE_PROJECT_NAME="$project" PHP_VERSION="$version" CBH_TEST_HTTP_PORT="$port" docker compose down -v --remove-orphans >> "$dir/php$version.log" 2>&1; then
        echo "WARN: fixture cleanup failed: $project" | tee -a "$report"
        rc=1
    fi
    if [[ "$rc" -eq 0 ]]; then
        echo "PASS central PHP $version" | tee -a "$report"
    else
        echo "FAIL central PHP $version (exit $rc)" | tee -a "$report"
        failures=$((failures+1))
    fi
done
printf '\n失败组合：%d\n测试日志：%s\n' "$failures" "$dir" | tee -a "$report"
[[ "$failures" -eq 0 ]]
