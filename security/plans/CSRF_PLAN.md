# Cross-Site Request Forgery Fix Plan

## Changes

- None needed.

## New files

- None.

## Verification goals

After implementation, ALL of these must be true:

- [x] Session cookie has HttpOnly and SameSite=Lax
- [x] Every POST without a valid token fails
- [x] No GET route changes state

## Manual verification (for the human)

- On an HTTPS deployment, set `'https' => true` and confirm the cookie shows `Secure` in the browser's dev tools.
