#!/usr/bin/env bash
# Package exactly the CI-tested commit and dependency resolution. Never copy a live .env or storage.
set -euo pipefail
cd "$(dirname "$0")/.."
root="$PWD"
sha="$(git rev-parse HEAD)"
test -f composer.lock && test -f package-lock.json && test -f public/build/manifest.json
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
mkdir -p "$work/app" "$root/artifacts/release"
git archive "$sha" | tar -xf - -C "$work/app"
cp composer.lock package-lock.json "$work/app/"
cp -a public/build "$work/app/public/"
cd "$work/app"
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
composer check-platform-reqs --no-dev
php artisan --version
php artisan route:list --except-vendor > /dev/null
find bootstrap/cache -type f ! -name '.gitignore' -delete
find storage -type f ! -name '.gitignore' -delete
rm -rf .github tests phpunit.xml
test ! -e .env
test ! -e database/database.sqlite
test ! -e public/hot
test ! -d node_modules
test ! -d vendor/phpunit
printf '{"commit":"%s","php":"%s","built_at_utc":"%s"}\n' "$sha" "$(php -r 'echo PHP_VERSION;')" "$(date -u +%FT%TZ)" > release-info.json
archive="$root/artifacts/release/buget-company-$sha.zip"
zip -q -r "$archive" .
cd "$root/artifacts/release"
sha256sum "$(basename "$archive")" > SHA256SUMS
cp "$work/app/release-info.json" .
cp "$root/composer.lock" "$root/package-lock.json" .
echo "Release archive: $(basename "$archive")"
