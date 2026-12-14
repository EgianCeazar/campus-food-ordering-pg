# Error Handling Fix Plan

## Changes

- `web/app/bootstrap.php` — global exception handler: `error_log` with class, message, file and line; a styled 500 page with a generic message (a business-rule message is shown as is; full details only when `'debug' => true`).

## New files

- None (the router's 404 page is covered under SECRETS_EXPOSURE).

## Verification goals

After implementation, ALL of these must be true:

- [x] Unhandled exceptions produce a generic page, not a blank one
- [x] The page shows no paths, SQL or stack traces when debug is off
- [x] Full details are logged server-side
- [x] No debug or docs endpoints exist

## Manual verification (for the human)

- Keep `'debug' => false` in `config.php` on any shared or public machine.
