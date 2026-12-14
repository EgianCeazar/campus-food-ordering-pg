# Security Headers Security Report

## Status: PASS (was MEDIUM, fixed)

## Findings

**Before:** `bootstrap.php` sent good headers on PHP pages:

```
Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: same-origin
```

Problems:
1. **Static files had no headers at all** (`/assets/style.css`, `/assets/app.js`, `/uploads/menu/*.jpg`), because PHP's built-in server serves them without running PHP. No Apache config existed either.
2. CSP lacked `object-src 'none'` and `base-uri`, which do not fall back to `default-src`.
3. No `Strict-Transport-Security` (only meaningful over HTTPS) and no `Permissions-Policy`.

CSP directive check (after the fix): `default-src 'self'` ✓, `script-src 'self'` with no unsafe-inline/eval/wildcards ✓, `object-src 'none'` ✓, `base-uri 'none'` ✓, `form-action 'self'` ✓, `frame-ancestors 'none'` ✓, `style-src 'self'` (no unsafe-inline at all) ✓.

## What's at risk

Without nosniff on uploads/static files, a browser could be tricked into treating a file as a different type. Without `base-uri`, an HTML injection could re-point relative script URLs.

## What's already secure

- No inline scripts or styles anywhere, so the CSP can be strict without nonces.
- Clickjacking already blocked by `frame-ancestors 'none'` + `X-Frame-Options: DENY`.

## Recommendations

1. One shared header function used by pages and by the static-file router.
2. Add `object-src 'none'; base-uri 'none'` and `Permissions-Policy`.
3. Send HSTS (`max-age=31536000; includeSubDomains`) when `'https' => true`. `preload` is optional; only add it if every subdomain is HTTPS-only.
4. Mirror the headers in `public/.htaccess` for Apache.

## Verification results

Probe: headers present on all 8 tested URLs, including CSS, JS, a JPEG and a 404. Browser: home, stall, cart, orders, order detail and 404 pages render with photos and styles, and the console has no CSP errors. HSTS is not sent on http://localhost, as intended.
