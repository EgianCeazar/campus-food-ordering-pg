# Cross-Site Request Forgery Security Report

## Status: PASS

## Findings

- `bootstrap.php` calls `csrf_verify()` on **every** POST before any page code runs (a 64-hex-character random token per session, compared with `hash_equals`).
- Session cookie: `campusfood=…; path=/; HttpOnly; SameSite=Lax`. `Secure` is added when `config.php` has `'https' => true`.
- No GET request changes state. Logout is a POST with a token; a GET to `/logout.php` leaves you logged in (tested).
- The only cookie is the session cookie.

Live tests: POST without a token → 400; POST with a wrong token → 400.

## What's at risk

None found.

## What's already secure

- Token check is global, not per page.
- SameSite=Lax as a second layer.
- `form-action 'self'` in the CSP stops injected forms from posting elsewhere.

## Recommendations

When the site is served over HTTPS, set `'https' => true` in `config.php` so the cookie gets `Secure` (and HSTS is sent, see SECURITY_HEADERS).

## Verification results

4/4 CSRF checks passed in the probe.
