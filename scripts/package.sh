#!/bin/sh
# WordPress'e yüklenecek temiz eklenti zip'ini dist/ klasörüne üretir.
set -e
VERSION=$(sed -n 's/^ \* Version: *//p' personalized-3d-prints/personalized-3d-prints.php)
mkdir -p dist
rm -f "dist/personalized-3d-prints-$VERSION.zip"
zip -r -q -X "dist/personalized-3d-prints-$VERSION.zip" personalized-3d-prints -x '*.DS_Store'
echo "dist/personalized-3d-prints-$VERSION.zip"
