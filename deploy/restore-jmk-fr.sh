#!/usr/bin/env bash
# JMK FR FOODHOUSE - restore a gzip-compressed SQLite backup.
# Usage: sudo PHP_FPM_SERVICE=php8.3-fpm /usr/local/sbin/jmk-fr-restore database-YYYY...sqlite.gz
# This script is intentionally interactive and must be run as root.
set -euo pipefail

DB="${DB:-/var/lib/jmk-fr/database.sqlite}"
DB_OWNER="${DB_OWNER:-www-data}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.3-fpm}"

if [ "$(id -u)" -ne 0 ]; then
    echo "ERROR: run this script as root" >&2
    exit 1
fi
if [ "$#" -ne 1 ]; then
    echo "Usage: $0 /var/backups/jmk-fr/database-YYYYMMDDTHHMMSSZ.sqlite.gz" >&2
    exit 1
fi

BACKUP="$1"
[ -f "$BACKUP" ] || { echo "ERROR: backup not found: $BACKUP" >&2; exit 1; }

gzip -t "$BACKUP"
if [ -f "$BACKUP.sha256" ]; then
    (cd "$(dirname "$BACKUP")" && sha256sum -c "$(basename "$BACKUP").sha256")
fi

TMP="$(mktemp /tmp/jmk-fr-restore.XXXXXX.sqlite)"
cleanup() { rm -f "$TMP"; }
trap cleanup EXIT
gunzip -c "$BACKUP" > "$TMP"

if [ "$(sqlite3 "$TMP" 'PRAGMA integrity_check;')" != "ok" ]; then
    echo "ERROR: backup failed SQLite integrity_check" >&2
    exit 1
fi

echo "About to REPLACE: $DB"
echo "With backup:      $BACKUP"
echo "Take a fresh backup first if you have not already done so."
read -r -p "Type RESTORE to continue: " answer
[ "$answer" = "RESTORE" ] || { echo "Aborted."; exit 1; }

systemctl stop apache2
systemctl stop "$PHP_FPM_SERVICE" || true

install -o "$DB_OWNER" -g "$DB_OWNER" -m 0640 "$TMP" "$DB"
rm -f "$DB-wal" "$DB-shm" "$DB-journal"
chown "$DB_OWNER:$DB_OWNER" "$DB"
chmod 0640 "$DB"

systemctl start "$PHP_FPM_SERVICE"
systemctl start apache2

echo "Restore complete. Verify the site and run:"
echo "  sudo -u $DB_OWNER sqlite3 '$DB' 'PRAGMA integrity_check;'"
