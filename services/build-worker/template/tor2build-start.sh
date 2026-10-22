#!/bin/sh
set -eu
PGDATA=/home/runner/pgdata
if [ ! -s "$PGDATA/PG_VERSION" ]; then
    /usr/lib/postgresql/17/bin/initdb -D "$PGDATA" --auth-local=trust --auth-host=scram-sha-256 >/dev/null
    printf "listen_addresses='127.0.0.1'\nport=5432\nunix_socket_directories='/tmp'\n" >> "$PGDATA/postgresql.conf"
fi
/usr/lib/postgresql/17/bin/pg_ctl -D "$PGDATA" -l /tmp/postgres.log start
until /usr/lib/postgresql/17/bin/pg_isready -h 127.0.0.1 -p 5432 >/dev/null 2>&1; do sleep 0.2; done
/usr/lib/postgresql/17/bin/psql -h /tmp -d postgres -v ON_ERROR_STOP=1 <<'SQL'
SELECT 'CREATE ROLE tor2build_run LOGIN PASSWORD ''synthetic-run-only''' WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'tor2build_run')\gexec
SELECT 'CREATE DATABASE tor2build_run OWNER tor2build_run' WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'tor2build_run')\gexec
SQL
exec sleep infinity
