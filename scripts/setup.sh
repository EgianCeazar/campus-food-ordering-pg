#!/usr/bin/env bash
# Builds the campus_food schema in a local PostgreSQL and writes web/config.php
# (macOS / Linux). For a cloud database (Supabase) see docs/DEPLOY.md instead.
# WARNING: drops and re-creates the campus_food schema.
#
#   ./scripts/setup.sh                          # asks for the postgres password
#   PORT=5433 ./scripts/setup.sh                # PostgreSQL on another port
#   sudo -u postgres DB_HOST=/var/run/postgresql ./scripts/setup.sh   # Ubuntu (peer auth, no password)
set -euo pipefail
cd "$(dirname "$0")/.."

PORT="${PORT:-5432}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_USER="${DB_USER:-postgres}"
DB_NAME="${DB_NAME:-postgres}"

command -v psql >/dev/null || { echo "psql not found. Install PostgreSQL 15+ first (see docs/SETUP.md)."; exit 1; }

# Random passwords, letters and digits only. campus_food.sql creates the
# roles without a password, so all four get one here.
newpw() { head -c 512 /dev/urandom | LC_ALL=C tr -dc 'A-HJ-NP-Za-km-z2-9' | cut -c1-24; }
PW=$(newpw); PW_REPORT=$(newpw); PW_ADMIN=$(newpw); PW_BACKUP=$(newpw)

echo "Building the campus_food schema (about 5 seconds)..."
psql -h "$DB_HOST" -p "$PORT" -U "$DB_USER" -d "$DB_NAME" -X -q -v ON_ERROR_STOP=1 \
  -f campus_food.sql \
  -c "ALTER ROLE app_web PASSWORD '$PW'; ALTER ROLE app_report PASSWORD '$PW_REPORT';
      ALTER ROLE dba_admin PASSWORD '$PW_ADMIN'; ALTER ROLE dba_backup PASSWORD '$PW_BACKUP';"

# A socket directory is fine for psql, but PHP should use TCP on localhost then.
WEB_HOST="$DB_HOST"; case "$WEB_HOST" in /*) WEB_HOST=127.0.0.1 ;; esac

[ -f web/config.php ] && cp web/config.php web/config.php.bak
sed -e "s|'host'     => '127.0.0.1'|'host'     => '$WEB_HOST'|" \
    -e "s/'port'[[:space:]]*=>[[:space:]]*[0-9]*/'port'     => $PORT/" \
    -e "s/'name'     => 'postgres'/'name'     => '$DB_NAME'/" \
    -e "s/'password' => 'CHANGE_ME'/'password' => '$PW'/" \
    web/config.sample.php > web/config.php

( umask 077
  printf "# PostgreSQL role passwords made by scripts/setup.sh. Keep this file private.\n"
  printf "app_report  %s\ndba_admin  %s\ndba_backup  %s\n" "$PW_REPORT" "$PW_ADMIN" "$PW_BACKUP"
) > db-accounts.local.txt

echo
echo "Done. The database is ready and web/config.php is written."
echo "Passwords for app_report, dba_admin and dba_backup are in db-accounts.local.txt."
echo "Start the site with:  ./scripts/start.sh"
