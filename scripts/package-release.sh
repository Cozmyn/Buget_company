#!/usr/bin/env bash
# Package exactly the CI-tested commit and dependency resolution. Never copy a live .env or storage.
set -Eeuo pipefail
trap 'echo "Packaging failed at line $LINENO" >&2' ERR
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
# Smoke test the no-dev bundle under production configuration against an empty CI-only MySQL schema.
(
  export APP_ENV=production APP_DEBUG=false APP_URL=https://budget.example.test
  export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
  export AUTH_ALLOW_REGISTRATION=false SESSION_SECURE_COOKIE=true SESSION_ENCRYPT=true
  export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=buget_release_smoke DB_USERNAME=buget DB_PASSWORD=buget_test
  export MAIL_MAILER=smtp MAIL_HOST=mail.example.test MAIL_USERNAME=ci@example.test MAIL_PASSWORD=ci-only MAIL_FROM_ADDRESS=ci@example.test
  # Rehearse the restricted cPanel layout with an existing handler and AutoSSL directory.
  export SPLIT_WEB="$work/public_html/buget"
  mkdir -p "$SPLIT_WEB/.well-known"
  printf '%s\n' '# Existing cPanel PHP handler (synthetic fixture)' > "$SPLIT_WEB/.htaccess"
  printf '%s\n' 'do-not-overwrite' > "$SPLIT_WEB/index.html"
  if HOME="$work" php scripts/install-cpanel-public.php; then
    echo 'Installer unexpectedly overwrote an occupied web directory'; exit 1
  fi
  grep -qx 'do-not-overwrite' "$SPLIT_WEB/index.html"
  rm "$SPLIT_WEB/index.html"
  HOME="$work" php scripts/install-cpanel-public.php
  grep -q 'Existing cPanel PHP handler' "$SPLIT_WEB/.htaccess"
  test -d "$SPLIT_WEB/.well-known"
  test -f "$SPLIT_WEB/index.php"
  test -f "$SPLIT_WEB/build/manifest.json"
  test ! -e "$SPLIT_WEB/.env"
  test ! -e "$SPLIT_WEB/vendor"
  test ! -e "$SPLIT_WEB/storage"
  php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; if($app->publicPath()!==getenv("SPLIT_WEB")) throw new \RuntimeException("Wrong public path"); echo "Split CLI public_path OK\n";'
  php artisan --version
  php artisan migrate --force
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache
  php artisan app:preflight --production
  php artisan documents:audit
  php artisan finance:audit
  php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $router=$app["router"]; foreach($router->getRoutes() as $route){if($route->uri()==="register") throw new \RuntimeException("Public registration unexpectedly enabled");} foreach(["login","password.request","workspace.panou-general"] as $name){if(!$router->has($name)) throw new \RuntimeException("Missing route: ".$name);} echo "Production route smoke OK\n";'
  # Exercise the generated public front controller and real static CSS over HTTP.
  php artisan serve --host=127.0.0.1 --port=8011 > "$work/split-server.log" 2>&1 &
  server=$!
  trap 'kill "$server" 2>/dev/null || true' EXIT
  for i in $(seq 1 30); do curl -fsS http://127.0.0.1:8011/up > /dev/null && break; sleep 1; done
  curl -fsS http://127.0.0.1:8011/up > /dev/null
  curl -fsS http://127.0.0.1:8011/login > "$work/split-login.html"
  asset=$(php -r '$m=json_decode(file_get_contents(getenv("SPLIT_WEB")."/build/manifest.json"),true,512,JSON_THROW_ON_ERROR);echo $m["resources/css/app.css"]["file"];')
  curl -fsS "http://127.0.0.1:8011/build/$asset" > "$work/split-asset.css"
  cmp "$work/split-asset.css" "$SPLIT_WEB/build/$asset"
  for path in /.env /vendor/composer/installed.json /database/database.sqlite /bootstrap/public-path.php /storage/app/private/documents; do
    status=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:8011$path")
    case "$status" in 403|404) ;; *) echo "Unexpected split public path status $status: $path"; exit 1;; esac
  done
  echo 'Split cPanel HTTP, static assets and private-path smoke passed.'
  kill "$server" 2>/dev/null || true
  wait "$server" 2>/dev/null || true
  trap - EXIT

)
echo 'Production no-dev package smoke passed.'
rm -f bootstrap/public-path.php
find bootstrap/cache -type f ! -name '.gitignore' -delete
find storage -type f ! -name '.gitignore' -delete
rm -rf .github tests phpunit.xml
test ! -e .env
test ! -e bootstrap/public-path.php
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
