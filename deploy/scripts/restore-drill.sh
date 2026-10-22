#!/bin/sh
set -eu

: "${BACKUP_FILE:?set BACKUP_FILE to a verified custom-format pg_dump}"
: "${ADMIN_DATABASE_URL:?set ADMIN_DATABASE_URL to an authorized non-production admin DSN}"
: "${RESTORE_DATABASE:?set RESTORE_DATABASE to an isolated drill database name}"

case "$RESTORE_DATABASE" in
    tor2build_restore_drill_*) ;;
    *) echo 'RESTORE_DATABASE must start with tor2build_restore_drill_' >&2; exit 2 ;;
esac
case "$RESTORE_DATABASE" in
    *[!a-z0-9_]*) echo 'RESTORE_DATABASE may contain only lowercase letters, digits, and underscores' >&2; exit 2 ;;
esac

created_at=$(date -u +%Y-%m-%dT%H:%M:%SZ)
psql "$ADMIN_DATABASE_URL" -v ON_ERROR_STOP=1 -c "CREATE DATABASE \"$RESTORE_DATABASE\""
case "$ADMIN_DATABASE_URL" in
    *\?*)
        base_url=${ADMIN_DATABASE_URL%%\?*}
        query_string="?${ADMIN_DATABASE_URL#*\?}"
        ;;
    *)
        base_url=$ADMIN_DATABASE_URL
        query_string=''
        ;;
esac
target="${base_url%/*}/$RESTORE_DATABASE$query_string"
pg_restore --exit-on-error --no-owner --no-acl --dbname="$target" "$BACKUP_FILE"
table_count=$(psql "$target" -At -v ON_ERROR_STOP=1 -c "select count(*) from information_schema.tables where table_schema='public'")
migration_count=$(psql "$target" -At -v ON_ERROR_STOP=1 -c 'select count(*) from migrations')
printf '{"created_at":"%s","database":"%s","public_tables":%s,"migrations":%s,"result":"restored_not_promoted"}\n' \
    "$created_at" "$RESTORE_DATABASE" "$table_count" "$migration_count"
printf '%s\n' 'The isolated drill database is intentionally retained for inspection. Drop it only after review.' >&2
