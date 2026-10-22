#!/bin/sh
set -eu

: "${RELEASE_IMAGE:?set the immutable image digest, not a mutable tag}"
: "${MIGRATION_APPROVED:?set MIGRATION_APPROVED=yes after reviewing the exact migration plan}"
[ "$MIGRATION_APPROVED" = yes ] || { echo 'Migration approval is required.' >&2; exit 2; }

php artisan migrate --force --isolated
php artisan reload
printf '%s\n' "Release migration completed for $RELEASE_IMAGE; process manager must replace exited workers with the same digest."
