#!/usr/bin/env bash
# GitHub CI only. No production credentials or data.
set -euo pipefail
test "$GITHUB_ACTIONS" = true
container="$MYSQL_SERVICE_CONTAINER"
case "$container" in (*[!a-f0-9]*|'') exit 1;; esac
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
mkdir -p "$work/source" "$work/restore"
mysql_root(){ docker exec -i -e MYSQL_PWD=root_test "$container" mysql -uroot "$@"; }
mysql_root <<'SQL'
CREATE DATABASE buget_backup_source CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE buget_backup_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE buget_release_smoke CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON buget_backup_source.* TO 'buget'@'%';
GRANT ALL PRIVILEGES ON buget_backup_restore.* TO 'buget'@'%';
GRANT ALL PRIVILEGES ON buget_release_smoke.* TO 'buget'@'%';
SQL
export APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=buget DB_PASSWORD=buget_test
export DB_DATABASE=buget_backup_source
php artisan migrate --force
php scripts/backup-drill.php seed "$work/source"
docker exec -e MYSQL_PWD=root_test "$container" mysqldump -uroot --single-transaction --no-tablespaces buget_backup_source > "$work/database.sql"
tar -C "$work/source" -czf "$work/documents.tar.gz" .
(cd "$work"; sha256sum database.sql documents.tar.gz > SHA256SUMS; sha256sum -c SHA256SUMS)
test -s "$work/database.sql"
mysql_root buget_backup_restore < "$work/database.sql"
tar -C "$work/restore" -xzf "$work/documents.tar.gz"
export DB_DATABASE=buget_backup_restore
php scripts/backup-drill.php verify "$work/restore"
echo "MySQL + private documents restore drill passed."
