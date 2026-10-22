#!/bin/sh
set -eu

: "${BACKUP_DIR:?set BACKUP_DIR to an existing private destination}"
: "${DATABASE_URL:?set DATABASE_URL to the scoped backup identity DSN}"

umask 077
timestamp=$(date -u +%Y%m%dT%H%M%SZ)
mkdir -p "$BACKUP_DIR/$timestamp"
pg_dump --format=custom --no-owner --no-acl --file="$BACKUP_DIR/$timestamp/database.dump" "$DATABASE_URL"
sha256sum "$BACKUP_DIR/$timestamp/database.dump" > "$BACKUP_DIR/$timestamp/SHA256SUMS"

if [ -n "${PRIVATE_BUCKET_URI:-}" ]; then
    : "${OBJECT_MANIFEST_COMMAND:?set an authorized provider-specific read-only listing command}"
    sh -c "$OBJECT_MANIFEST_COMMAND" > "$BACKUP_DIR/$timestamp/object-manifest.txt"
    sha256sum "$BACKUP_DIR/$timestamp/object-manifest.txt" >> "$BACKUP_DIR/$timestamp/SHA256SUMS"
fi

printf '%s\n' "$BACKUP_DIR/$timestamp"
