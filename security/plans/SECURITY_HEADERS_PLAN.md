# Security Headers Fix Plan

## Changes

- `web/app/bootstrap.php` — call `send_security_headers()` instead of four inline `header()` lines.
- `web/router.php` — send the headers on every response, and serve static files itself (when a router returns `false`, the built-in server drops router headers).

## New files

- `web/app/headers.php` — the single list of headers (CSP, nosniff, XFO, Referrer-Policy, Permissions-Policy, HSTS when HTTPS).
- `web/public/.htaccess` — same headers for Apache (mod_headers).

## Verification goals

After implementation, ALL of these must be true:

- [x] CSP, X-Content-Type-Options, X-Frame-Options and Referrer-Policy on pages, the JSON API, 404s, CSS, JS and photos
- [x] CSP declares default-src, script-src, object-src none, base-uri, form-action, frame-ancestors
- [x] No unsafe-inline / unsafe-eval / * in script-src
- [x] HSTS max-age>=31536000; includeSubDomains, sent only when HTTPS is on
- [x] App works with the CSP enforced: no CSP violations in the browser console on core pages
- [x] Static files still arrive byte-identical; If-Modified-Since gets 304

## Manual verification (for the human)

- On Apache, check that `mod_headers` is enabled and `AllowOverride` allows `.htaccess`, then `curl -I http://yoursite/assets/style.css`.
- On HTTPS, set `'https' => true` and confirm `Strict-Transport-Security` appears.
