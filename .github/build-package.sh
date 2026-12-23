#!/usr/bin/env bash
# Builds the release package: nicsk-VERSION.zip with a top folder nicsk/, ready to unpack into
# [WHMCS]/modules/registrars/. Packs the committed tree (git archive), without the development
# files, then runs the offline tests against the unpacked package.
# Usage: .github/build-package.sh VERSION [REF] [OUTDIR]   (REF defaults to HEAD, OUTDIR to dist)
set -euo pipefail

version=${1:?usage: build-package.sh VERSION [REF] [OUTDIR]}
ref=${2:-HEAD}
outdir=${3:-dist}
root=$(git rev-parse --show-toplevel)
cd "$root"

# Development only. vendor/metaregistrar/ is the source of vendor-scoped/ and is not autoloaded.
exclude=(
    .github .gitignore .gitattributes
    composer.json composer.lock
    tests certs
    bin/scope-vendor.php bin/ote-config.php bin/ote-smoke.php bin/ote-module-test.php
    vendor/metaregistrar
)
pathspec=(.)
for path in "${exclude[@]}"; do
    pathspec+=(":(exclude)$path")
done

mkdir -p "$outdir"
zip="$(cd "$outdir" && pwd)/nicsk-$version.zip"
rm -f "$zip"
git archive --format=zip --prefix=nicsk/ -o "$zip" "$ref" -- "${pathspec[@]}"

# The package must work on its own: unpack it where WHMCS would have it, add the tests, run them.
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
module="$work/whmcs/modules/registrars/nicsk"
mkdir -p "$work/whmcs/modules/registrars"
unzip -q "$zip" -d "$work/whmcs/modules/registrars"
git archive --format=tar "$ref" tests | tar -x -C "$module"
for test in parse-test module-test sync-test lang-test tls-test; do
    php "$module/tests/$test.php"
done

echo "Built $zip ($(unzip -Z1 "$zip" | grep -vc '/$') files)"
