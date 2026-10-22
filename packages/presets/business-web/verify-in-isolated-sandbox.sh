#!/usr/bin/env sh
set -eu

if [ "${TOR2BUILD_ISOLATED_SANDBOX:-}" != "1" ]; then
  echo "Refusing to execute generated packages outside the P10 isolated sandbox." >&2
  exit 64
fi

test -n "${DB_HOST:-}"
test -n "${DB_DATABASE:-}"
test -n "${DB_USERNAME:-}"

cd backend
composer install --no-interaction --prefer-dist
cp .env.example .env
php artisan key:generate --force
php artisan migrate:fresh --seed --force
php artisan test
cd ../web
npm ci --ignore-scripts
npm run typecheck
npm run test
npm run build
