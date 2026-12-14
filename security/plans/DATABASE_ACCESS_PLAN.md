# Database Access Fix Plan

## Changes

- None needed for this category. (Password rotation for the four accounts is covered under SECRETS_EXPOSURE.)

## New files

- None.

## Verification goals

After implementation, ALL of these must be true:

- [x] `app_web` has no direct table privileges
- [x] Reading `users.password_hash` directly as `app_web` is refused
- [x] UPDATE/DELETE/CREATE as `app_web` are refused
- [x] A procedure called with someone else's order is refused

## Manual verification (for the human)

- Decide whether `dba_admin` needs the FILE privilege for your demo; if not: `REVOKE FILE ON *.* FROM 'dba_admin'@'localhost';`
