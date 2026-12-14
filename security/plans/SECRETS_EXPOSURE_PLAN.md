# Secrets Exposure Fix Plan

## Changes

- `campus_food.sql` — section 8 creates the four roles with `LOGIN` but no password, and only if they don't exist yet.
- `scripts/setup.ps1`, `scripts/setup.sh` — generate four random passwords, `ALTER ROLE … PASSWORD` all four, write `db-accounts.local.txt`.
- `.gitignore` — ignore `web/config.php`, `web/config.php.bak` and `db-accounts.local.txt`.
- `scripts/start.ps1`, `scripts/start.sh`, `README.md` — start the built-in server with `web/router.php`.

## New files

- `web/router.php` — router for `php -S`: real 404s, no dot-files, no listings, security headers on static files.
- `web/public/.htaccess` — the same rules for Apache (the Docker image turns on `AllowOverride All`).

## Verification goals

After implementation, ALL of these must be true:

- [x] `git ls-files` lists no config.php, .env, .bak or db-accounts file
- [x] git history has no key patterns (sk_live, AKIA, ghp_, private keys)
- [x] After setup, none of the four roles accepts the old published passwords
- [x] `/config.php`, `/.git/config`, `/.env`, `/campus_food.sql`, `/../config.php`, `/config.php.bak`, `/.htaccess`, `/router.php` return 404
- [x] `/uploads/`, `/uploads/menu/`, `/assets/` return 404 (no listing)

## Manual verification (for the human)

- On the deployed site, open `/uploads/menu/` and `/.htaccess` and confirm 403/404.
- If you ever gave a role a password by hand on a shared machine, change it with `ALTER ROLE … PASSWORD` or re-run the setup script.
