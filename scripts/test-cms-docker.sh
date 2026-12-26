#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
command -v docker >/dev/null || { echo '请先安装并启动 Docker Desktop'; exit 1; }
docker info >/dev/null || { echo '不能访问 Docker Engine，请在 Mac 本机终端运行'; exit 1; }

# Each invocation has its own uniquely named, disposable Compose project and DB.
# The central service (cbh2027-test) and any existing CMS database are never touched.
run_id="$(date +%Y%m%d-%H%M%S)-$$"
report_dir=".test-runtime/reports/cms-${run_id}"
mkdir -p "$report_dir"
report="$(cd "$report_dir" && pwd)/summary.txt"
printf 'CBH CMS Docker test, %s\n' "$(date '+%Y-%m-%d %H:%M:%S %z')" | tee "$report"

run_case() {
    local kind="$1" version="$2" php_version="$3" target="${4:-new}"
    local project="cbh2027-cms-${run_id}-${kind}-${version//./-}-php${php_version//./-}"
    local log="$report_dir/${kind}-${version}-php${php_version}.log"
    local rc=0
    local dc=(docker compose --project-name "$project" -f compose.cms.yaml)
    if [[ "${compat:-0}" == 1 ]]; then
        project="$project-$target"
        log="$report_dir/${kind}-${version}-php${php_version}-${target}.log"
        dc=(docker compose --project-name "$project" -f compose.cms.yaml -f compose.cms-compat.yaml)
        export CBH_TEST_TARGET="$target"
    fi
    export PHP_VERSION="$php_version"
    printf '\n=== %s %s / PHP %s / plugin %s ===\n' "$kind" "$version" "$php_version" "$target" | tee -a "$report"
    (
        set -e
        "${dc[@]}" config --quiet || exit $?
        "${dc[@]}" build test || exit $?
        if [[ "$kind" == wordpress || "$kind" == typecho-mysql ]]; then
            "${dc[@]}" up -d --wait db || exit $?
        fi
        "${dc[@]}" run --rm --no-deps -T test bash -c '
            set -e
            echo "PHP runtime: $(php -r "echo PHP_VERSION;")"
            echo "PHP memory_limit: $(php -r "echo ini_get(\"memory_limit\");")"
            plugin="${1%%-*}"
            find server shared blog-connectors/"$plugin" tests -name "*.php" -print0 | xargs -0 -n1 php -l
            php tests/contract.php
            rc=0
            bash "scripts/test-$1.sh" "$2" || rc=$?
            if [ "$rc" -ne 0 ]; then
                for file in .test-runtime/*-server.log; do
                    if [ -f "$file" ]; then tail -n 120 "$file"; fi
                done
            fi
            exit "$rc"
        ' _ "$kind" "$version"
    ) 2>&1 | tee "$log" || rc=$?
    # Only the unique test project created above is removed; no global pruning.
    "${dc[@]}" logs --tail=80 >> "$log" 2>&1 || true
    if ! "${dc[@]}" down -v --remove-orphans >> "$log" 2>&1; then
        echo "WARN: 清理隔离测试项目失败：$project" | tee -a "$report"
        rc=1
    fi
    if [[ "$rc" -eq 0 ]]; then
        echo "PASS $kind $version PHP $php_version plugin $target" | tee -a "$report"
    else
        echo "FAIL $kind $version PHP $php_version plugin $target (exit $rc; $log)" | tee -a "$report"
        failures=$((failures+1))
    fi
}

failures=0
compat=0
case "${1:-smoke}" in
    smoke)
        run_case typecho 1.2.1 8.3
        run_case typecho 1.3.0 8.3
        run_case wordpress 6.8 8.3
        ;;
    matrix)
        run_case typecho 1.2.1 7.4
        run_case typecho 1.2.1 8.2
        run_case typecho 1.3.0 8.2
        run_case typecho 1.3.0 8.4
        run_case wordpress 5.9.10 7.4
        run_case wordpress 6.5.5 8.1
        run_case wordpress 6.8 8.3
        ;;
    compat)
        compat=1
        export CBH_LEGACY_FIXTURE="$(bash scripts/prepare-legacy-fixture.sh)"
        printf 'Legacy fixture: %s\n' "$CBH_LEGACY_FIXTURE" | tee -a "$report"
        cat "$CBH_LEGACY_FIXTURE/SOURCE-SHA256SUMS" | tee -a "$report"
        run_case typecho 1.3.0 8.3 new
        run_case typecho 1.3.0 8.3 old
        run_case wordpress 6.8 8.3 new
        run_case wordpress 6.8 8.3 old
        ;;
    upgrade|retest)
        if [[ "$1" == retest ]]; then
            run_case typecho 1.2.1 7.4
            run_case wordpress 5.9.10 7.4
        fi
        compat=1
        export CBH_TEST_UPGRADE=1
        export CBH_LEGACY_FIXTURE="$(bash scripts/prepare-legacy-fixture.sh)"
        printf 'Legacy fixture for in-place upgrade: %s\n' "$CBH_LEGACY_FIXTURE" | tee -a "$report"
        cat "$CBH_LEGACY_FIXTURE/SOURCE-SHA256SUMS" | tee -a "$report"
        run_case typecho 1.2.1 8.3 old
        run_case typecho 1.3.0 8.3 old
        run_case wordpress 6.8 8.3 old
        ;;
    mysql)
        run_case typecho-mysql 1.2.1 8.3
        run_case typecho-mysql 1.3.0 8.3
        ;;
    typecho|typecho-admin|typecho-mysql|wordpress)
        [[ $# -eq 3 && "$2" =~ ^[0-9]+\.[0-9]+(\.[0-9]+)?$ && "$3" =~ ^7\.4$|^8\.[1-4]$ ]] || {
            echo "用法：$0 $1 CMS版本 PHP版本"; exit 2;
        }
        run_case "$1" "$2" "$3"
        ;;
    *) echo "用法：$0 [smoke|matrix|compat|upgrade|retest|mysql|typecho VERSION PHP_VERSION|typecho-admin 1.3.0 PHP_VERSION|typecho-mysql VERSION PHP_VERSION|wordpress VERSION PHP_VERSION]"; exit 2 ;;
esac
printf '\n失败组合：%d\n测试日志：%s\n' "$failures" "$report_dir" | tee -a "$report"
[[ "$failures" -eq 0 ]]
