#!/usr/bin/env bash
# Builds the packages for the OpenCart installer:
#   dist/turmite.ocmod.zip      OpenCart 4. OpenCart takes the extension code from this file name, so do not rename it.
#   dist/turmite-oc3.ocmod.zip  OpenCart 3.0
# Both have the shared code of src/ and language/.
set -euo pipefail
cd "$(dirname "$0")"
root=$PWD
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT

pack() { # pack FOLDER ZIP
	rm -f "$root/dist/$2"
	(cd "$1" && find . -type f ! -name .DS_Store | LC_ALL=C sort | sed 's|^\./||' | zip -qX "$root/dist/$2" -@)
	echo "dist/$2"
}

put() { # put FILE TARGET
	mkdir -p "$(dirname "$2")"
	cp "$1" "$2"
}

mkdir -p dist
cp -R oc4 oc3 "$stage/"

four=$stage/oc4
mkdir -p "$four/system/library"
cp -R src "$four/system/library/turmite"
put language/catalog.php "$four/catalog/language/en-gb/payment/turmite.php"
put language/admin.php "$four/admin/language/en-gb/payment/turmite.php"
cp LICENSE "$four/LICENSE"
pack "$four" turmite.ocmod.zip

three=$stage/oc3
mkdir -p "$three/upload/system/library"
cp -R src "$three/upload/system/library/turmite"
put language/catalog.php "$three/upload/catalog/language/en-gb/extension/payment/turmite.php"
put language/admin.php "$three/upload/admin/language/en-gb/extension/payment/turmite.php"
cp LICENSE "$three/LICENSE"
pack "$three" turmite-oc3.ocmod.zip
