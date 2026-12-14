#!/usr/bin/env bash
# Puts the demo database back to fresh sample data, right now.
#
# You normally do not need this: on Supabase (or any server with pg_cron)
# the database resets itself every night at 3:00 AM Manila time once you run
#     CALL campus_food.sp_schedule_demo_reset(true);
# Use this script for a reset by hand, or on a server without pg_cron.
#
# It calls campus_food.sp_reset_demo_data(): a new 45-day order history,
# full stock, the sample carts and users. Sessions, rate limits and uploaded
# receipts are database tables too, so they are cleared as well. Role
# passwords are not touched, so the website keeps working.
#
#   DATABASE_URL="postgresql://postgres:<password>@<host>:5432/postgres" ./scripts/reset-demo.sh
#   ./scripts/reset-demo.sh                 # local server, asks for the password
set -euo pipefail

command -v psql >/dev/null || { echo "psql not found."; exit 1; }

echo "$(date '+%Y-%m-%d %H:%M:%S') resetting the demo database..."
if [ -n "${DATABASE_URL:-}" ]; then
  psql "$DATABASE_URL" -X -q -v ON_ERROR_STOP=1 -c "CALL campus_food.sp_reset_demo_data();"
else
  psql -h "${DB_HOST:-127.0.0.1}" -p "${PORT:-5432}" -U "${DB_USER:-postgres}" -d "${DB_NAME:-postgres}" \
       -X -q -v ON_ERROR_STOP=1 -c "CALL campus_food.sp_reset_demo_data();"
fi
echo "$(date '+%Y-%m-%d %H:%M:%S') done."
