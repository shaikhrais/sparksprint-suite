#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cp "$root/tools/tabler-build/package.json" "$root/tools/tabler-build/package-lock.json" "$tmp/"
npm ci --prefix "$tmp" --ignore-scripts --no-audit --no-fund
(cd "$tmp" && npm pack @tabler/core@1.7.5 --ignore-scripts --silent)
NODE_PATH="$tmp/node_modules" node "$root/tools/tabler-build/build.cjs" "$tmp/tabler-core-1.7.5.tgz" "$root/plugins/sparksprint-erp-master/assets/vendor/tabler-scoped.css"
