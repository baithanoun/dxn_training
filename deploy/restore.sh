#!/usr/bin/env bash
# Restore a gzip-compressed MySQL dump produced by deploy/backup.sh.
# Usage: DB_HOST=... DB_PORT=3306 DB_DATABASE=... DB_USERNAME=... DB_PASSWORD=... ./deploy/restore.sh <dump.sql.gz>
# The target database must already exist. Set RESTORE_FORCE=1 to skip the confirmation prompt.
# Restore into a scratch database first (e.g. dxn_restore_test) and verify before touching production.

set -euo pipefail

: "${DB_HOST:?DB_HOST is required}"
: "${DB_DATABASE:?DB_DATABASE is required}"
: "${DB_USERNAME:?DB_USERNAME is required}"
: "${DB_PASSWORD:?DB_PASSWORD is required}"

DUMP="${1:?Usage: restore.sh <dump.sql.gz>}"
[ -f "$DUMP" ] || { echo "Dump not found: $DUMP" >&2; exit 1; }

if [ "${RESTORE_FORCE:-0}" != "1" ]; then
  printf 'This overwrites data in %s@%s/%s. Type "yes" to continue: ' \
    "$DB_USERNAME" "$DB_HOST" "$DB_DATABASE"
  read -r CONFIRM
  [ "$CONFIRM" = "yes" ] || { echo "Aborted."; exit 1; }
fi

DB_PORT="${DB_PORT:-3306}"

gunzip -c "$DUMP" | mysql \
  --host="$DB_HOST" \
  --port="$DB_PORT" \
  --user="$DB_USERNAME" \
  --password="$DB_PASSWORD" \
  "$DB_DATABASE"

echo "Restored $DUMP into ${DB_HOST}:${DB_PORT}/${DB_DATABASE}"
