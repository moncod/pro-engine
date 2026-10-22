#!/bin/sh
set -eu

for name in APP_KEY DB_PASSWORD REDIS_PASSWORD AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY DOCUMENT_WORKER_TOKEN BUILD_WORKER_TOKEN OPENAI_API_KEY E2B_API_KEY; do
    eval "file=\${${name}_FILE:-}"
    if [ -n "$file" ]; then
        [ -r "$file" ] || { echo "Secret file for $name is not readable" >&2; exit 1; }
        value=$(sed -n '1p' "$file")
        export "$name=$value"
    fi
done

if [ "${APP_ENV:-production}" = production ]; then
    [ "${APP_DEBUG:-false}" = false ] || { echo 'APP_DEBUG must be false in production' >&2; exit 1; }
    [ -n "${APP_KEY:-}" ] || { echo 'APP_KEY is required' >&2; exit 1; }
    php artisan config:cache --no-interaction
    php artisan route:cache --no-interaction
    php artisan view:cache --no-interaction
fi

exec "$@"
