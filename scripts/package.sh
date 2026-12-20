#!/bin/sh
# Builds the clean plugin zip (for upload to WordPress) in dist/
set -e
VERSION=$(sed -n 's/^ \* Version: *//p' personalized-3d-prints/personalized-3d-prints.php)
mkdir -p dist
rm -f "dist/personalized-3d-prints-$VERSION.zip"
zip -r -q -X "dist/personalized-3d-prints-$VERSION.zip" personalized-3d-prints -x '*.DS_Store'
echo "dist/personalized-3d-prints-$VERSION.zip"
