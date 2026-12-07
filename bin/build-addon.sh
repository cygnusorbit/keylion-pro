#!/usr/bin/env bash
# Zip one add-on from addons/: bin/build-addon.sh keylion-all-access
set -euo pipefail
cd "$(dirname "$0")/.."
slug="${1:?add-on folder name, for example keylion-all-access}"
version="$(grep -m1 -E '^ \* Version:' "addons/${slug}/${slug}.php" | sed -E 's/.*Version:[[:space:]]*//')"
zipdir="${KEYLION_ZIP_DIR:-$HOME/Desktop/keylion-plugin}"
mkdir -p "$zipdir"
out="${zipdir}/${slug}-${version}.zip"
rm -f "$out"
( cd addons && zip -rq "$out" "$slug" -x "*/tests/*" -x "*/.DS_Store" )
echo "Built ${out}"
