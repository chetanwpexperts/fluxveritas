#!/usr/bin/env bash
# Native logical backup. Credentials must be supplied through native client files.
set -euo pipefail
umask 077
if [[ $# != 5 ]]; then
  echo "Usage: bash scripts/backup/database.sh mysql|pgsql HOST PORT DATABASE OUTPUT_DIRECTORY" >&2
  exit 2
fi
engine=$1 host=$2 port=$3 database=$4 dest=$5
[[ "$database" =~ ^[A-Za-z0-9_]+$ && "$port" =~ ^[0-9]+$ && "$host" =~ ^[A-Za-z0-9.:-]+$ ]] || { echo "Invalid connection parameters" >&2; exit 2; }
[[ -d "$dest" && ! -L "$dest" ]] || { echo "Existing private output directory required" >&2; exit 2; }
[[ "$(stat -c %a "$dest")" == 700 && "$(stat -c %u "$dest")" == "$(id -u)" ]] || { echo "Output directory must be owned by current user with mode 700" >&2; exit 2; }
dest=$(realpath "$dest")
case "$dest/" in "$(realpath "$(dirname "$0")/../..")/"*) echo "Backup must be outside the application tree" >&2; exit 2;; esac
tmp=$(mktemp -d "$dest/.incomplete.XXXXXXXX")
trap 'rm -rf -- "$tmp"' EXIT
case "$engine" in
  mysql)
    : "${MYSQL_BACKUP_CNF:?Set MYSQL_BACKUP_CNF to a private MySQL client option file}"
    [[ -f "$MYSQL_BACKUP_CNF" && ! -L "$MYSQL_BACKUP_CNF" && "$(stat -c %a "$MYSQL_BACKUP_CNF")" == 600 ]] || exit 2
    mysqldump --defaults-extra-file="$MYSQL_BACKUP_CNF" --protocol=TCP --host="$host" --port="$port" --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF --skip-lock-tables --triggers --routines --events -- "$database" > "$tmp/database.sql"
    test -s "$tmp/database.sql"
    gzip "$tmp/database.sql"
    ;;
  pgsql)
    : "${PGPASSFILE:?Set PGPASSFILE to a private PostgreSQL password file}"
    : "${PGUSER:?Set PGUSER to the backup user}"
    [[ -f "$PGPASSFILE" && ! -L "$PGPASSFILE" && "$(stat -c %a "$PGPASSFILE")" == 600 ]] || exit 2
    pg_dump --no-password --host="$host" --port="$port" --dbname="$database" --format=custom --no-owner --no-acl --file="$tmp/database.dump"
    test -s "$tmp/database.dump"
    ;;
  *) echo "Unsupported database engine" >&2; exit 2;;
esac
printf 'engine=%s\ndatabase=%s\ncreated_utc=%s\n' "$engine" "$database" "$(date -u +%FT%TZ)" > "$tmp/manifest.txt"
(cd "$tmp"; sha256sum database.* manifest.txt > SHA256SUMS)
final="$dest/$engine-$database-$(date -u +%Y%m%dT%H%M%SZ)-${tmp##*.}"
mv -T -- "$tmp" "$final"
trap - EXIT
printf '%s\n' "$final"
