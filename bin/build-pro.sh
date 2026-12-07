#!/usr/bin/env bash
# Build the KeyLion Pro zip for sale: bin/build-pro.sh
# Refuses to build while includes/config.php still holds local or placeholder values.
# For a local test zip only: bin/build-pro.sh --allow-local
set -euo pipefail
cd "$(dirname "$0")/.."
allow_local=0
[ "${1:-}" = "--allow-local" ] && allow_local=1

cfg="includes/config.php"
store="$(grep -E "'store_url'" "$cfg" | sed -E "s/.*=>[[:space:]]*'([^']*)'.*/\1/")"
pid="$(grep -E "'product_id'" "$cfg" | sed -E "s/.*=>[[:space:]]*([0-9]+).*/\1/")"
key="$(grep -E "'public_key'" "$cfg" | sed -E "s/.*=>[[:space:]]*'([^']*)'.*/\1/")"

problems=()
case "$store" in
  https://*) ;;
  *) problems+=("store_url must start with https:// (found: ${store:-empty})") ;;
esac
echo "$store" | grep -qiE 'localhost|127\.0\.0\.1|\.local|\.test|\.example|:[0-9]{4,5}' && problems+=("store_url looks like a local or test address: $store")
[ -z "$pid" ] || [ "$pid" = "0" ] && problems+=("product_id is empty")
[ -z "$key" ] && problems+=("public_key is empty")

if [ "${#problems[@]}" -gt 0 ] && [ "$allow_local" -eq 0 ]; then
  echo "Build stopped. Fix includes/config.php first:" >&2
  for p in "${problems[@]}"; do echo "  - $p" >&2; done
  echo "(Use --allow-local only for a zip you will not sell.)" >&2
  exit 1
fi

version="$(grep -m1 -E '^ \* Version:' keylion-pro.php | sed -E 's/.*Version:[[:space:]]*//')"
zipdir="${KEYLION_ZIP_DIR:-$HOME/Desktop/keylion-plugin}"
mkdir -p "$zipdir"
out="${zipdir}/keylion-pro-${version}.zip"
rm -f "$out"
tmp="$(mktemp -d)"
mkdir "$tmp/keylion-pro"
rsync -a --exclude-from=.distignore --exclude='*.zip' ./ "$tmp/keylion-pro/"
( cd "$tmp" && zip -rq "$out" keylion-pro )
rm -rf "$tmp"
echo "Built ${out}"
[ "${#problems[@]}" -gt 0 ] && echo "WARNING: local build, do not sell this zip."
exit 0
