#!/bin/sh
set -eu
php_version="$(php -r 'echo PHP_VERSION;')"
composer_version="$(composer --version --no-ansi 2>/dev/null | head -1)"
node_version="$(node --version)"
npm_version="$(npm --version)"
postgres_version="$(psql --version)"
python_version="$(python3 --version 2>&1)"
case "$php_version" in 8.4.*) ;; *) exit 1 ;; esac
case "$node_version" in v24.*) ;; *) exit 1 ;; esac
case "$composer_version" in "Composer version 2.8.12 "*) ;; *) exit 1 ;; esac
case "$postgres_version" in *" 17."*) ;; *) exit 1 ;; esac
printf '{"php":"%s","composer":"%s","node":"%s","npm":"%s","postgres":"%s","python":"%s"}\n' \
    "$php_version" "$composer_version" "$node_version" "$npm_version" "$postgres_version" "$python_version"
