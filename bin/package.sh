#!/bin/sh
# Build justflows-export.zip, with the plugin in a justflows-export/ folder as
# WordPress expects. Usage: bin/package.sh [output-dir] (default: build/)
set -eu
here=$(cd "$(dirname "$0")/.." && pwd)
out=${1:-$here/build}
mkdir -p "$out"
out=$(cd "$out" && pwd)
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT
mkdir "$stage/justflows-export"
cp -R "$here/justflows-export.php" "$here/uninstall.php" "$here/readme.txt" "$here/LICENSE" "$here/includes" "$here/assets" "$stage/justflows-export/"
rm -f "$out/justflows-export.zip"
(cd "$stage" && zip -qr "$out/justflows-export.zip" justflows-export)
echo "$out/justflows-export.zip"
