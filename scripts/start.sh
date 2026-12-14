#!/usr/bin/env bash
# Starts the Campus Food website on http://localhost:8000 (macOS / Linux).
#   ./scripts/start.sh            PORT=8080 ./scripts/start.sh
set -euo pipefail
cd "$(dirname "$0")/.."
PORT="${PORT:-8000}"

command -v php >/dev/null || { echo "php not found. Install PHP 8.1+ first (see README)."; exit 1; }
[ -f web/config.php ] || { echo "web/config.php is missing. Run ./scripts/setup.sh first."; exit 1; }
for ext in pdo_pgsql mbstring fileinfo; do
  php -m | grep -qx "$ext" || echo "Warning: the PHP extension '$ext' is not enabled (see docs/SETUP.md, Troubleshooting)."
done

echo "Campus Food is running at http://localhost:$PORT  (Ctrl+C to stop)"
php -d upload_max_filesize=4M -d post_max_size=8M -S "localhost:$PORT" -t web/public web/router.php
