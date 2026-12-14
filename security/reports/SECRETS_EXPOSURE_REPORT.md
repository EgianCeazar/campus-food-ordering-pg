# Secrets Exposure Security Report

## Status: PASS (was MEDIUM, fixed)

## Findings

**Files checked:** every tracked file (`git ls-files`), the full git history (scanned for `sk_live`, `sk_test`, `AKIA…`, `ghp_`, `github_pat_`, private keys, Supabase keys and connection strings), `.gitignore`, `web/config.sample.php`, `render.yaml`, `campus_food.sql`, `scripts/setup.*`.

1. **Published database passwords (MEDIUM, fixed).** `campus_food.sql` is public on GitHub, and it used to create the four roles with fixed passwords, for example:

   ```sql
   CREATE ROLE dba_admin LOGIN PASSWORD 'Dba#CampusFood2026';   -- every table in the schema
   ```

   The setup scripts replaced only the `app_web` password, so after a normal setup `dba_admin` (all rights on every table) still had a password anyone can read. On a cloud database such as Supabase, which is reachable from the internet, that is a direct way in.

2. **Soft-404 on every unknown URL (LOW, fixed).** Docroot is correctly `web/public`, so `config.php`, `app/` and the `.sql` file were never reachable. But PHP's built-in server answered `/config.php`, `/.git/config`, `/campus_food.sql`, `/../config.php` etc. with the **home page and HTTP 200**. Nothing leaked (verified: the body was the home page each time), but it hides real mistakes and makes scanners report false positives.

3. `web/config.php` (holds the real `app_web` password) is in `.gitignore` and was never committed. `config.sample.php` contains only `CHANGE_ME`. On Render the password is a secret environment variable; `render.yaml` marks it `sync: false`, so it is never in the repository.

4. No API keys of any kind exist in the project. The site doesn't use Supabase's API keys at all, only a database role.

## What's at risk

With the published `dba_admin` password, anyone who knows the database host could read every password hash, rewrite orders and payments, and empty the menu.

## What's already secure

- Document root is `web/public`; `app/`, `config.php` and the SQL file sit outside it. The Docker image copies only `web/` and deletes any `config.php`.
- `config.php`, `config.php.bak` and `db-accounts.local.txt` are git-ignored; git history has no secrets.
- The web app's own role (`app_web`) already got a random password from the setup script.

## Recommendations

1. `campus_food.sql` creates the roles **without a password** (they cannot log in until one is set), and only once: running the script again keeps the passwords already set.
2. Setup scripts give **all four** roles random passwords and write the three non-web ones to a git-ignored `db-accounts.local.txt`. On Supabase, `docs/DEPLOY.md` has you set the `app_web` password yourself.
3. Add a router for PHP's built-in server that returns a real 404 for anything that is not a file in `public/`, refuses dot-files and folder listings; add `public/.htaccess` (Options -Indexes, deny dot-files) for Apache.

## Verification results

Probe run after the fix: all 23 sensitive paths return 404. PostgreSQL: none of the four roles accepts the old published passwords. `db-accounts.local.txt` does not appear in `git status`.
