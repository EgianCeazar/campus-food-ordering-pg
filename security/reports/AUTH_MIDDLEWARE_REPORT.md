# Auth Middleware Security Report

## Status: PASS

## Findings

Every page starts with `require __DIR__ . '/../app/bootstrap.php'` and, if protected, calls `require_role(...)` as its **first** statement, before any database read or output. `require_role()` redirects guests to the login page and answers 403 for the wrong role.

| Route | Guard | Guest | Customer | Vendor | Admin |
|---|---|---|---|---|---|
| `/index.php`, `/stall.php`, `/help.php` | public | 200 | 200 | 200 | 200 |
| `/login.php`, `/register.php` | public (logged-in users are redirected) | 200 | 302 | 302 | 302 |
| `/logout.php` | POST + CSRF only | 302 | 302 | 302 | 302 |
| `/cart.php` | `require_role('customer')` | 302→login | 200 | 403 | 403 |
| `/orders.php` | `require_role('customer')` | 302→login | 200 | – | – |
| `/order.php?id=` | `require_role('customer','vendor','admin')` + ownership | 302→login | own only | own stall only | all |
| `/account.php` | `require_role()` (any logged-in) | 302→login | 200 | 200 | 200 |
| `/receipt.php?order=` | `require_role('vendor','admin')` + ownership | 302→login | 403 | own stall only | all |
| `/api/status.php` | `current_user()` check, JSON | **401** | scoped | scoped | scoped |
| `/photo.php?item=` | public (a missing or bad id gives 404) | 200 | 200 | 200 | 200 |
| `/gcash_qr.php?stall=` | public (a missing or bad id gives 404) | 200 | 200 | 200 | 200 |
| `/vendor/index.php`, `menu.php`, `sales.php` (+ CSV export) | `require_vendor()` | 302→login | 403 | 200 | 403 |
| `/vendor/history.php`, `settings.php` | `require_vendor()` | 302→login | 403 | 200 | 403 |
| `/admin/index.php` (+ CSV), `orders.php`, `stalls.php`, `customers.php`, `audit.php` | `require_role('admin')` | 302→login | 403 | 403 | 200 |

The probe requested 48 route × role combinations live and every one matched. It also checks that a customer gets 403 on `vendor/history.php` and `vendor/settings.php` (and when posting a pause or a QR removal), and that `photo.php` and `gcash_qr.php` give 404 for missing or malformed ids.

## What's at risk

None found.

## What's already secure

- One guard function used everywhere; it runs before the handler.
- Session ID regenerated on login (no session fixation); 2-hour idle timeout.
- The JSON endpoint answers 401 instead of an HTML redirect.

## Recommendations

None.

## Verification results

48/48 route × role checks passed in the probe.
