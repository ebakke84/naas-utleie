#!/usr/bin/env bash
# Nattlig sikkerhetskopi av databasen (kjøres av naasutleie-backup.timer).
# Bruker sqlite3 .backup, som er trygt mens appen kjører. Beholder KEEP_DAYS dager.
set -euo pipefail
umask 027
DB=${1:-/var/lib/naasutleie/naasutleie.sqlite}
DIR=${2:-/var/lib/naasutleie/backup}
KEEP_DAYS=${KEEP_DAYS:-14}
mkdir -p "$DIR"
out="$DIR/naasutleie-$(date +%Y%m%d-%H%M%S).sqlite"
sqlite3 "$DB" ".backup '$out'"
sqlite3 "$out" 'PRAGMA integrity_check;' | grep -qx ok || { echo "integritetssjekk feilet for $out" >&2; exit 1; }
gzip -9 "$out"
find "$DIR" -name 'naasutleie-*.sqlite.gz' -mtime +"$KEEP_DAYS" -delete
