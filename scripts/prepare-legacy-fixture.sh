#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
old="${CBH_LEGACY_ROOT:?Set CBH_LEGACY_ROOT to the read-only legacy checkout}"
[[ -f "$old/server/core.php" ]] || { echo "Legacy checkout not found"; exit 2; }
mkdir -p .test-runtime
fixture=$(mktemp -d "$PWD/.test-runtime/legacy-source.XXXXXXXX")
mkdir -p "$fixture/central" "$fixture/typecho/BlogHelper" "$fixture/wordpress/blog-helper"
# Copy only the reviewed legacy PHP source files; never copy actual configuration,
# historical data, uploads, database exports, logs, tokens or secrets.
for name in core.php; do cp "$old/server/$name" "$fixture/central/$name"; done
for name in Plugin.php push.php Api.php; do cp "$old/blog-connectors/typecho/BlogHelper/$name" "$fixture/typecho/BlogHelper/$name"; done
cp "$old/blog-connectors/wordpress/blog-helper/blog-helper.php" "$fixture/wordpress/blog-helper/blog-helper.php"
cp -R "$old/blog-connectors/typecho/BlogHelper/assets" "$fixture/typecho/BlogHelper/"
cp -R "$old/blog-connectors/wordpress/blog-helper/assets" "$fixture/wordpress/blog-helper/"
printf '%s\n' '<?php return ["log"=>["enabled"=>false]];' > "$fixture/central/cbh-config.php"
(cd "$fixture" && shasum -a 256 central/core.php typecho/BlogHelper/*.php wordpress/blog-helper/*.php > SOURCE-SHA256SUMS)
# The container runs as a disposable non-root user; this snapshot holds no credentials.
chmod -R a+rX "$fixture"
printf '%s\n' "$fixture"
