# Campus Food Ordering System: Web Application

The web front end for the `campus_food` PostgreSQL database (COMP 018 final project).
Students and staff order ahead from campus stalls and pay with GCash or cash. Vendors run
a live order queue, and the cafeteria office (admin) gets reports, penalties and the audit log.

Plain PHP 8 + PDO, with no framework and nothing to install with Composer. All business rules
live in PostgreSQL: the site connects as the restricted `app_web` role, which can only
**CALL the stored procedures** and **SELECT the views**. It never touches a table directly.

## Setup, sample accounts and demo

See the [setup guide](../docs/SETUP.md): it has a step-by-step setup guide for Windows, macOS and Linux,
setup and start scripts, the sample accounts, a five-minute demo, and troubleshooting.
To put it online, see [docs/DEPLOY.md](../docs/DEPLOY.md).

Requirements in short: **PostgreSQL 15+** (`pg_cron` for the scheduled jobs; Supabase has it built in) and
**PHP 8.1+** with `pdo_pgsql`, `mbstring` and `fileinfo`.

Settings come from `config.php` (copy `config.sample.php`) or, when that file is missing, from
environment variables (`app/config_env.php`): `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`,
`DB_SSLMODE`, `APP_HTTPS`, `APP_TRUST_PROXY`, `APP_DEMO`, `APP_DEBUG`, `APP_DEMO_RESET_AT`.

On the first login of each sample account, the site re-hashes its password with PHP's current bcrypt cost
(the seed data uses cost 10). This shows once in the audit log as `PASSWORD_CHANGE`.

## How pages use the database

| Page | Procedures (CALL) | Views (SELECT) |
|---|---|---|
| `login.php`, `register.php`, `account.php` | `sp_get_login`, `sp_register_user`, `sp_change_password` | `vw_user_profile` |
| `index.php`, `stall.php` | `sp_add_to_cart` | `vw_stalls`, `vw_public_menu`, `vw_vendor_menu` |
| `photo.php` (a stall's uploaded menu photo) | | `vw_menu_item_photos` |
| `gcash_qr.php` (a stall's GCash QR code, `&download=1` to save it) | | `vw_gcash_qr` |
| `cart.php` | `sp_add_to_cart`, `sp_remove_from_cart`, `sp_checkout` | `vw_customer_cart`, `vw_stalls`, `vw_user_profile`, `vw_pickup_slot_load` |
| `orders.php`, `order.php` | `sp_submit_gcash`, `sp_cancel_order` | `vw_customer_orders`, `vw_order_receipt` |
| `receipt.php` | | `vw_payment_receipts` |
| `vendor/index.php` | `sp_confirm_gcash`, `sp_update_order_status`, `sp_collect_cash`, `sp_cancel_order`, `sp_set_stall_open`, `sp_pause_stall` | `vw_vendor_order_queue`, `vw_report_stall_revenue` |
| `vendor/history.php` | | `vw_vendor_order_history` |
| `vendor/menu.php` | `sp_add_menu_item`, `sp_edit_menu_item`, `sp_remove_menu_item`, `sp_update_menu_item`, `sp_set_stock`, `sp_set_item_photo`, `sp_remove_item_photo`, `sp_set_item_picture` | `vw_vendor_menu`, `vw_categories` |
| `vendor/sales.php` | | `vw_report_stall_revenue`, `vw_report_item_sales_daily`, `vw_report_stall_hourly`, `vw_report_no_show_rate` |
| `vendor/settings.php` | `sp_pause_stall`, `sp_set_order_limits`, `sp_update_stall`, `sp_set_gcash_qr`, `sp_remove_gcash_qr` | `vw_stalls`, `vw_vendor_order_queue` |
| `admin/index.php` | | all four `vw_report_*` views |
| `admin/orders.php`, `admin/stalls.php` | same as the vendor queue, `sp_set_stall_open` | `vw_vendor_order_queue`, `vw_stalls` |
| `admin/customers.php` | `sp_lift_penalty` | `vw_user_profile` |
| `admin/audit.php` | | `vw_audit_trail` |
| every page (`app/session.php`, `app/throttle.php`) | `sp_session_read`, `_write`, `_touch`, `_destroy`, `_release`, `_gc`; `sp_rate_limit`, `sp_rate_limit_clear` | |

When a procedure refuses something it raises `RAISE EXCEPTION ... USING ERRCODE = '45000'` with a
message written for people, and the site shows that message as it is (`app/db.php`). OUT parameters
come back as the one row that `CALL` returns; `db_call()` passes `NULL` for each of them. Each call is
its own transaction, so a refused call changes nothing.

## Folder layout

```
web/
├── config.sample.php      copy to config.php (private, not committed), or use environment variables
├── router.php             router for `php -S` (404s, headers on static files)
├── app/                   not web-accessible
│   ├── bootstrap.php      settings, security headers, session, CSRF check
│   ├── config_env.php     settings from environment variables (Render)
│   ├── db.php             PDO connection + db_call() for stored procedures
│   ├── session.php        PHP sessions stored in the database (table web_sessions)
│   ├── auth.php           login, roles, brute-force brake
│   ├── throttle.php       rate limits in the database (login, sign-up, password change)
│   ├── headers.php        security headers (CSP etc.), shared with router.php
│   ├── helpers.php        escaping, URLs, flash messages, formatting
│   ├── ui.php             icons, food drawings, stall cards, cart lines, order tracker
│   ├── vendor.php         order actions + order ticket (vendor and admin queues)
│   ├── reports.php        CSV export, bar charts
│   └── views/             header and footer
└── public/                the only web-accessible folder
    ├── index.php, stall.php, cart.php, orders.php, order.php
    ├── login.php, register.php, logout.php, account.php, receipt.php, help.php
    ├── health.txt         static file for the host's health check
    ├── uploads/menu/      optional menu photos (they replace the drawings)
    ├── vendor/            order queue, order history, menu & servings, sales, stall settings
    ├── admin/             dashboard, live orders, stalls, customers, audit log
    ├── api/status.php     tiny JSON endpoint for live refresh
    └── assets/            style.css, app.js
```

Nothing is written to disk: sessions, rate-limit counters, GCash screenshots, the stalls' uploaded menu photos and GCash QR codes live in the
database, so the site runs on hosts that wipe their disk on every restart (Render).

The look is explained in DESIGN.md: which ideas came from foodpanda, GrabFood and campus ordering apps, plus the colours and type. Menu photos come from Unsplash; sources are listed in PHOTO_CREDITS.md.

## Security

- **Least privilege:** the site's database role cannot read or change tables directly.
- **Passwords** are bcrypt-hashed by PHP (`password_hash`). Only the 60-character hash is stored.
  Unknown emails take as long to check as real ones. Failed logins are counted in the database
  (`app/throttle.php`, table `rate_limits`): 10 per account or 30 per IP in 15 minutes give HTTP 429,
  as do more than 5 sign-ups per IP per hour. The counters don't depend on the session, so clearing
  cookies doesn't reset them.
- **Sessions:** HttpOnly, SameSite=Lax cookies, a new ID at login, strict mode, and a 2-hour idle timeout.
  The database keeps only a SHA-256 hash of each session ID. Set `'https' => true` (or `APP_HTTPS=true`)
  when serving over HTTPS.
- **CSRF token** on every form, and logging out is a POST.
- **Output escaping** with `e()` on every value, plus a strict Content-Security-Policy (no inline scripts or styles).
- **Prepared statements** everywhere. No user input is ever concatenated into SQL.
- **Uploads** are checked to be real JPG/PNG/WebP images (max 3 MB), stored in the database
  (`payment_receipts`, never as files), and served only to that stall's vendor or an admin.
- **CSV exports** neutralise cells that start with `= + - @` (formula injection).
