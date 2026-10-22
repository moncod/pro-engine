#!/bin/sh
set -eu

: "${BUILDER_ORIGIN:?set BUILDER_ORIGIN to the authorized HTTPS staging origin}"
case "$BUILDER_ORIGIN" in https://*) ;; *) echo 'BUILDER_ORIGIN must use HTTPS' >&2; exit 2 ;; esac

curl --fail --silent --show-error "$BUILDER_ORIGIN/api/health/live"
curl --fail --silent --show-error "$BUILDER_ORIGIN/api/health/ready"
printf '\nManual authenticated evidence is still required for CSRF, login, API, logout, upload-to-export, and preview isolation.\n'
