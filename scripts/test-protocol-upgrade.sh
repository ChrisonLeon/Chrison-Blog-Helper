#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ $# -eq 0 ]]; then
    resume=0
elif [[ $# -eq 3 && "$1" == --resume-after-central ]]; then
    resume=1
    matrix_report="$2"
    mysql_report="$3"
    # Resume only from explicitly chosen, local successful fixture reports.
    [[ "$matrix_report" =~ ^\.test-runtime/reports/central-matrix-[0-9]{8}-[0-9]{6}-[0-9]+$ ]] || { echo '无效的中央矩阵报告目录'; exit 2; }
    [[ "$mysql_report" =~ ^\.test-runtime/reports/final-local-[0-9]{8}-[0-9]{6}-[0-9]+$ ]] || { echo '无效的 MySQL 并发报告目录'; exit 2; }
    for version in 8.2 8.3 8.4; do
        grep -Fxq "PASS central PHP $version" "$matrix_report/summary.txt"
        grep -Fxq 'PASS protocol negotiation and anti-downgrade regression' "$matrix_report/php$version.log"
        grep -Fxq 'PASS admin cannot manually downgrade protocol' "$matrix_report/php$version.log"
        grep -Fxq 'PASS revoke session and admin logout' "$matrix_report/php$version.log"
    done
    grep -Fxq '失败组合：0' "$matrix_report/summary.txt"
    grep -Fxq 'PASS final local MySQL and concurrency' "$mysql_report/summary.txt"
    grep -Fxq 'PASS protocol negotiation and anti-downgrade regression' "$mysql_report/run.log"
    grep -Fxq 'PASS exactly 13 business rows and 13 pre-send blocked tasks with zero write attempts; no duplicate writes' "$mysql_report/run.log"
    printf '复用已通过的中央矩阵与 MySQL 并发验收：\n%s\n%s\n' "$matrix_report" "$mysql_report"
    echo '仅在被测中央源码未变化时续跑；如有源码修改请无参数重新完整验收。'
else
    echo "Usage: $0 [--resume-after-central MATRIX_REPORT_DIR MYSQL_REPORT_DIR]"
    exit 2
fi
docker info >/dev/null || { echo '请在已启动 Docker Desktop 的 Mac 本机终端执行'; exit 1; }
if [[ "$resume" == 0 ]]; then
    bash scripts/test-central-matrix.sh
    bash scripts/test-final-local.sh
fi
bash scripts/test-bt-production.sh current-db
bash scripts/test-cms-docker.sh matrix
bash scripts/test-cms-docker.sh compat
bash scripts/test-cms-docker.sh upgrade
bash scripts/test-cms-docker.sh typecho-admin 1.3.0 8.4
bash scripts/test-cms-docker.sh mysql
echo 'PASS protocol upgrade isolated regression suite'
