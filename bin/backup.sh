#!/usr/bin/env bash
# Nattlig sikkerhetskopi av databasen (kjøres av naasutleie-backup.timer).
# Bruker sqlite3 .backup, som er trygt mens appen kjører. Beholder KEEP_DAYS dager.
# Resultatet skrives til LOG (tid, OK/FEIL, melding – skilt med tab) og vises under Admin → Systemstatus.
#
#   backup.sh [database] [mappe] [logg]
set -euo pipefail
umask 027
DB=${1:-/var/lib/naasutleie/naasutleie.sqlite}
DIR=${2:-/var/lib/naasutleie/backup}
LOG=${3:-/var/log/naasutleie/backup.log}
KEEP_DAYS=${KEEP_DAYS:-14}
out="$DIR/naasutleie-$(date +%Y%m%d-%H%M%S).sqlite"

# En logg som ikke kan skrives skal aldri stoppe selve kopien
log() { { printf '%s\t%s\t%s\n' "$(date -Is)" "$1" "$(tr '\t\r\n' '   ' <<<"$2")" >>"$LOG"; } 2>/dev/null || true; }
fail() {
    rm -f "$out" "$out.gz" "$out-journal"     # ikke la en halvferdig kopi ligge og se gyldig ut
    log FEIL "$1"
    echo "$1" >&2
    exit 1
}
run() { local e; e=$("$@" 2>&1) || fail "$1: ${e:-ukjent feil}"; }

# sqlite3 lager en tom database hvis filen mangler – det ville blitt en «vellykket» tom kopi
[[ -s $DB ]] || fail "finner ikke databasen $DB"
run mkdir -p "$DIR"
run sqlite3 "$DB" ".backup '$out'"
check=$(sqlite3 "$out" 'PRAGMA integrity_check;' 2>&1) || true
[[ $check == ok ]] || fail "integritetssjekk feilet: ${check:0:300}"
run gzip -9 "$out"
log OK "$(basename "$out").gz"
cleanup=$(find "$DIR" -name 'naasutleie-*.sqlite.gz' -mtime +"$KEEP_DAYS" -delete 2>&1) || echo "sletting av gamle kopier feilet: $cleanup" >&2
