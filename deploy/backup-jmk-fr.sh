#!/usr/bin/env bash
# JMK FR FOODHOUSE - consistent SQLite backup with integrity check + retention.
# Install as /usr/local/sbin/jmk-fr-backup and run as root (for example from cron):
#   15 2 * * * root /usr/local/sbin/jmk-fr-backup >/var/log/jmk-fr-backup.log 2>&1
set -euo pipefail

DB="${DB:-/var/lib/jmk-fr/database.sqlite}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/jmk-fr}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
DB_OWNER="${DB_OWNER:-www-data}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
DB_DIR="$(dirname "$DB")"
# The snapshot is written as the web-server user, so it must live in a
# directory that user can write to. The database directory qualifies.
TMP="$DB_DIR/.database-$STAMP.sqlite"
OUT="$BACKUP_DIR/database-$STAMP.sqlite.gz"

if [ "$(id -u)" -ne 0 ]; then
    echo "ERROR: run this script as root" >&2
    exit 1
fi
if [ ! -r "$DB" ]; then
    echo "ERROR: database not readable: $DB" >&2
    exit 1
fi

install -d -o root -g root -m 0700 "$BACKUP_DIR"
cleanup() { rm -f "$TMP" "$TMP.gz"; }
trap cleanup EXIT

# .backup is safe while the site is running and produces a consistent snapshot.
runuser -u "$DB_OWNER" -- sqlite3 "$DB" ".timeout 5000" ".backup '$TMP'"

if [ "$(sqlite3 "$TMP" 'PRAGMA integrity_check;')" != "ok" ]; then
    echo "ERROR: backup failed SQLite integrity_check" >&2
    exit 1
fi

gzip -9 "$TMP"
chmod 0600 "$TMP.gz"
mv "$TMP.gz" "$OUT"
chmod 0600 "$OUT"
sha256sum "$OUT" > "$OUT.sha256"
chmod 0600 "$OUT.sha256"

find "$BACKUP_DIR" -type f -name 'database-*.sqlite.gz*' -mtime +"$RETENTION_DAYS" -delete

echo "Backup created: $OUT"
echo "Checksum:       $OUT.sha256"
