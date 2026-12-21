#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
tmp="$(mktemp -d)";trap 'rm -rf "$tmp"' EXIT
(cd "$tmp" && npm pack pdfjs-dist@4.10.38 --ignore-scripts --silent)
archive="$tmp/pdfjs-dist-4.10.38.tgz"
actual=$(openssl dgst -sha512 -binary "$archive" | openssl base64 -A)
test "$actual" = '/Y3fcFrXEAsMjJXeL9J8+ZG9U01LbuWaYypvDW2ycW1jL269L3js3DVBjDJ0Up9Np1uqDXsDrRihHANhZOlwdQ=='
dest="$root/plugins/sparksprint-contracts/assets/vendor"
mkdir -p "$dest"
tar -xOf "$archive" package/build/pdf.mjs > "$dest/pdf.mjs"
tar -xOf "$archive" package/build/pdf.worker.mjs > "$dest/pdf.worker.mjs"
tar -xOf "$archive" package/LICENSE > "$dest/PDFJS-LICENSE"
