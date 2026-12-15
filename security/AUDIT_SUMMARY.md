# Security Audit Summary

Date: 2026-12-14

Method: the 17-category audit prompt from [benavlabs/vibe-check](https://github.com/benavlabs/vibe-check) (`AI-CHECKLIST.md`), run against this repository and the running site on `http://localhost:8080` backed by PostgreSQL 17. Supabase/RLS questions were mapped to the PostgreSQL role privileges (the site connects as its own role, not through Supabase's API), and Stripe webhooks to the GCash payment flow. Findings were confirmed with a scripted probe that logs in as each sample role and tries the attacks (two-account tests, injection strings, forged requests, disguised uploads): **184 checks, 0 failing after the fixes**.

## Results

| # | Category | Status | Report | Plan |
|---|----------|--------|--------|------|
| 1 | SECRETS_EXPOSURE | **MEDIUM** → PASS | [report](reports/SECRETS_EXPOSURE_REPORT.md) | [plan](plans/SECRETS_EXPOSURE_PLAN.md) |
| 2 | DATABASE_ACCESS | PASS | [report](reports/DATABASE_ACCESS_REPORT.md) | [plan](plans/DATABASE_ACCESS_PLAN.md) |
| 3 | AUTH_MIDDLEWARE | PASS | [report](reports/AUTH_MIDDLEWARE_REPORT.md) | [plan](plans/AUTH_MIDDLEWARE_PLAN.md) |
| 4 | ACCESS_CONTROL | PASS | [report](reports/ACCESS_CONTROL_REPORT.md) | [plan](plans/ACCESS_CONTROL_PLAN.md) |
| 5 | FRONTEND_SECRETS | PASS | [report](reports/FRONTEND_SECRETS_REPORT.md) | [plan](plans/FRONTEND_SECRETS_PLAN.md) |
| 6 | SSRF | N/A | [report](reports/SSRF_REPORT.md) | [plan](plans/SSRF_PLAN.md) |
| 7 | CSRF | PASS | [report](reports/CSRF_REPORT.md) | [plan](plans/CSRF_PLAN.md) |
| 8 | SECURITY_HEADERS | **MEDIUM** → PASS | [report](reports/SECURITY_HEADERS_REPORT.md) | [plan](plans/SECURITY_HEADERS_PLAN.md) |
| 9 | CORS | PASS | [report](reports/CORS_REPORT.md) | [plan](plans/CORS_PLAN.md) |
| 10 | RATE_LIMITING | **HIGH** → PASS | [report](reports/RATE_LIMITING_REPORT.md) | [plan](plans/RATE_LIMITING_PLAN.md) |
| 11 | SQL_INJECTION | PASS | [report](reports/SQL_INJECTION_REPORT.md) | [plan](plans/SQL_INJECTION_PLAN.md) |
| 12 | XSS | PASS | [report](reports/XSS_REPORT.md) | [plan](plans/XSS_PLAN.md) |
| 13 | PAYMENT_WEBHOOKS | PASS | [report](reports/PAYMENT_WEBHOOKS_REPORT.md) | [plan](plans/PAYMENT_WEBHOOKS_PLAN.md) |
| 14 | FILE_UPLOADS | LOW | [report](reports/FILE_UPLOADS_REPORT.md) | [plan](plans/FILE_UPLOADS_PLAN.md) |
| 15 | ERROR_HANDLING | **LOW** → PASS | [report](reports/ERROR_HANDLING_REPORT.md) | [plan](plans/ERROR_HANDLING_PLAN.md) |
| 16 | PASSWORD_HASHING | PASS | [report](reports/PASSWORD_HASHING_REPORT.md) | [plan](plans/PASSWORD_HASHING_PLAN.md) |
| 17 | DEPENDENCIES | PASS | [report](reports/DEPENDENCIES_REPORT.md) | [plan](plans/DEPENDENCIES_PLAN.md) |

Before the fixes: 1 HIGH, 2 MEDIUM, 3 LOW. After: 1 LOW left (FILE_UPLOADS, optional re-encoding), everything else PASS or N/A.

## Critical issues

None rated CRITICAL. The most serious finding was **RATE_LIMITING (HIGH)**: the login lock was stored in the session, so dropping the cookie gave unlimited password guesses. It is fixed with server-side counters in the database (`web/app/throttle.php`, table `rate_limits`).

## What changed

| File | Change |
|---|---|
| `web/app/throttle.php` (new) | Server-side rate limits for login, sign-up and password change (429), stored in the database |
| `web/app/headers.php` (new) | One list of security headers; CSP gains `object-src 'none'`, `base-uri 'none'`; HSTS on HTTPS |
| `web/router.php` (new) | Built-in server: real 404s, no dot-files or listings, headers on static files |
| `web/public/.htaccess` (new) | The same for Apache |
| `web/app/bootstrap.php` | Uses the two files above; global exception handler |
| `web/app/auth.php`, `login.php`, `register.php`, `account.php` | Use the new limits |
| `scripts/setup.ps1`, `scripts/setup.sh` | Give all four database roles random passwords, not just app_web |
| `scripts/start.*`, `README.md` | Start PHP with the router |
| `campus_food.sql` | Roles created without a password; `rate_limits` table and procedures |

## Remaining manual verification

**SECRETS_EXPOSURE**

- On the deployed site, open `/uploads/menu/` and `/.htaccess` and confirm 403/404 (Apache needs `AllowOverride All`; the Dockerfile sets it).
- If you ever loaded `campus_food.sql` by hand on a shared machine, run `ALTER ROLE … PASSWORD` for all four roles or re-run the setup script.

**DATABASE_ACCESS**

- On Supabase, keep the `campus_food` schema out of *API → Exposed schemas* (it is not exposed by default).

**CSRF**

- On an HTTPS deployment, set `'https' => true` (`APP_HTTPS=true` on Render) and confirm the cookie shows `Secure` in the browser's dev tools.

**SECURITY_HEADERS**

- On the deployed site, `curl -I https://yoursite/assets/style.css` must show the CSP (the Dockerfile enables `mod_headers` and `.htaccess`).
- On HTTPS, set `'https' => true` and confirm `Strict-Transport-Security` appears.

**CORS**

- If you put the site behind a CDN, re-check that it doesn't add `Access-Control-Allow-Origin: *`.

**RATE_LIMITING**

- On Render, keep `APP_TRUST_PROXY=true` so the visitor's IP comes from `CF-Connecting-IP`; otherwise every visitor shares the proxy's IP bucket. Anywhere else, leave it off.
- Note the trade-off: someone can lock a known account for 15 minutes by failing on purpose. The per-account limit is 10 to keep that unlikely by accident.

**PAYMENT_WEBHOOKS**

- Remind stall staff to confirm only after the money shows in their GCash history.

**FILE_UPLOADS**

- If the server has GD, consider re-encoding receipts, menu photos and QR codes.
- Menu photos get the same checks as receipts: the content must really be a JPG, PNG or WebP image (checked with `getimagesize`, not the file name), up to 2 MB, stored in the database (table `menu_item_photos`) and served by `photo.php` with `nosniff`. A stall can only change its own items, and a picked library picture must be one of the files in `uploads/menu/` (checked by the page and again by `sp_set_item_picture`). Uploads are turned off in the public demo; picking a library picture still works.
- Stall GCash QR codes get the same checks: content type by `getimagesize`, up to 1 MB, stored in the database (table `vendor_gcash_qr`) through `sp_set_gcash_qr`, which checks the stall owner again. `gcash_qr.php` serves them with `nosniff` and, for downloads, a file name built from the stall name only. Uploading and removing are turned off in the public demo, where each stall has a sample QR marked SAMPLE that pays no one.

**ERROR_HANDLING**

- Keep `'debug' => false` in `config.php` (and `APP_DEBUG` unset) on any shared or public machine.

**PASSWORD_HASHING**

- Before real use, change or delete the sample accounts.

**DEPENDENCIES**

- Update PHP and PostgreSQL now and then (on Render: redeploy to get a fresh base image).
