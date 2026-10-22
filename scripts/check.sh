#!/usr/bin/env sh
set -eu

vendor/bin/pint --test
npm run check
npm run types:check
php artisan test
npm run build
