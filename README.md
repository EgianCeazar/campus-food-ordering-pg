# Campus Food 🍳 Order ahead, skip the canteen line

**A campus food pre-ordering system for the Polytechnic University of the Philippines.**
Students order from campus stalls between classes, pick a pickup time for today, and pay with GCash or cash at the counter. Stall owners run a live order queue, and the cafeteria office watches sales, penalties and an audit trail.

COMP 018 · Database Administration · Final Project · **Group 6**

**Try it online: <https://campus-food-5qjs.onrender.com>** (sample accounts are on the login page; the first visit can take up to a minute while the free server wakes up)

![PostgreSQL 15+](https://img.shields.io/badge/PostgreSQL-15%2B-4169E1?logo=postgresql&logoColor=white)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)
![No framework](https://img.shields.io/badge/framework-none-lightgrey)
![Deploys free on Supabase + Render](https://img.shields.io/badge/deploy-Supabase%20%2B%20Render-3ECF8E?logo=supabase&logoColor=white)

![Home page](docs/screenshots/home.jpg)

---

## Contents

- [Features](#features)
- [Screenshots](#screenshots)
- [Put it online (free)](#put-it-online-free)
- [Quick start (your own computer)](#quick-start-your-own-computer)
- [Sample accounts](#sample-accounts)
- [Five-minute demo](#five-minute-demo)
- [How it works](#how-it-works)
- [Security audit](#security-audit)
- [Project files](#project-files)
- [Credits](#credits)

---

## Features

**For students (customers)**
- Browse open stalls, search dishes, and filter by category (silog, rice meals, noodles, snacks, drinks, desserts)
- Cart with one order per stall, a pickup time today, and GCash or cash payment
- Live order tracking (Placed → Preparing → Ready → Picked up) that updates by itself
- GCash flow with a 15-minute payment window, reference number and optional receipt screenshot
- Pay by scanning the stall's GCash QR code, or download the QR and upload it in the GCash app when paying on the same phone
- Cancel while the order is still pending. Repeated no-shows on cash orders suspend cash payment.
- Works on phones, with an app-style bottom tab bar

**For stall owners (vendors)**
- Order board with columns for new, preparing and ready orders that updates itself, with a sound, a notification and a tab-title count when a new order comes in
- Confirm GCash payments, record the cash handed over (change is computed), and mark no-shows
- Add, edit and remove menu items: name, category, price and servings per day; set today's servings left or mark an item sold out
- Change an item's picture: upload the stall's own photo (JPG, PNG or WebP up to 2 MB) or pick one from the picture library
- Open or close the stall, or pause new orders for 15 to 60 minutes during a rush
- Order limits: the stall's own preparation time and a cap on orders per 10-minute pickup slot
- Edit the stall's location, hours and GCash account (blocked while a customer may still be paying the old number)
- Upload or remove the stall's GCash QR code (JPG, PNG or WebP up to 1 MB), shown to customers when they pay
- Order history with search, filters and CSV export
- Sales for any date range: best sellers, busiest hours, GCash/cash split and daily totals, with CSV exports
- Works on phones, with a bottom tab bar and tables that turn into cards

**For the cafeteria office (admin)**
- Dashboard: sales per day and per stall, peak ordering hours, top items and no-show rates
- Live view of every stall's orders, closing stalls, and lifting customer penalties
- Audit log written by database triggers, which cannot be edited or deleted

**In the database (the focus of the course)**
- 10 normalized core tables with keys, CHECK constraints and indexes, in their own `campus_food` schema
- Stored procedures (PL/pgSQL) as the only way the website changes data, with readable error messages
- Triggers for business rules and auditing, and scheduled jobs with `pg_cron` (GCash auto-cancel, 5 AM stock reset)
- Views for security and reporting, and least-privilege roles (the website can only CALL procedures and SELECT views)
- Row locking so two students can never buy the last serving at the same time (see `concurrency_demo.sql`), and an advisory lock so two checkouts cannot both take the last place in a full pickup slot
- Sessions, rate limits, receipt images, uploaded menu photos and the stalls' GCash QR codes are stored in the database too, so the web server keeps no files

---

## Screenshots

| Stall page | Checkout |
|---|---|
| ![Stall page](docs/screenshots/stall.jpg) | ![Checkout](docs/screenshots/checkout.jpg) |
| **Order tracking** | **Open stalls and best sellers** |
| ![Order tracking](docs/screenshots/tracking.jpg) | ![Open stalls](docs/screenshots/home-stalls.jpg) |
| **Vendor: order queue** | **Vendor: menu, servings and photo** |
| ![Vendor order queue](docs/screenshots/vendor-queue.jpg) | ![Vendor menu](docs/screenshots/vendor-menu.jpg) |
| **Admin: dashboard** | **Log in** |
| ![Admin dashboard](docs/screenshots/admin-dashboard.jpg) | ![Log in](docs/screenshots/login.jpg) |

<p align="center">
  <img src="docs/screenshots/phone-home.jpg" width="240" alt="Home on a phone">
  &nbsp;&nbsp;
  <img src="docs/screenshots/phone-stall.jpg" width="240" alt="Stall page on a phone">
  &nbsp;&nbsp;
  <img src="docs/screenshots/phone-vendor.jpg" width="240" alt="Stall owner order queue on a phone">
</p>

---

## Put it online (free)

The system is built to run on two free services that need no credit card:
**Supabase** for the PostgreSQL database and **Render** for the website.

1. **Supabase:** create a project, paste `campus_food.sql` into the SQL Editor and run it,
   then give the `app_web` role a password.
2. **Render:** *New → Blueprint*, pick this repository, and enter the database host, user and password.

The site is live in about 20 minutes, with one-click sample logins and a nightly reset.
Step-by-step guide: **[docs/DEPLOY.md](docs/DEPLOY.md)**.

---

## Quick start (your own computer)

Needs **PostgreSQL 15+** and **PHP 8.1+**. On Windows, in PowerShell from the project folder:

```powershell
powershell -ExecutionPolicy Bypass -File scripts\setup.ps1   # builds the database, asks for your postgres password
powershell -ExecutionPolicy Bypass -File scripts\start.ps1   # opens http://localhost:8000
```

On macOS or Linux: `./scripts/setup.sh`, then `./scripts/start.sh`.
Then log in with one of the [sample accounts](#sample-accounts).

Installing PostgreSQL and PHP, setting up by hand, and fixes for common problems:
**[docs/SETUP.md](docs/SETUP.md)**.

---

## Sample accounts

Every sample account uses the password **`Campus@2026`** (test data only).

| Role | Email | What to try |
|---|---|---|
| Customer | `ana.reyes@email.com` | Order, pay with GCash, track the order |
| Customer | `juan.delacruz@email.com` | Has 3 unclaimed cash orders, so cash is suspended |
| Vendor | `marco.garcia@email.com` | Runs **Night Owl 24/7 Kiosk**, open 24 hours, so demos work at any time |
| Vendor | `ben.cruz@email.com` | Runs Kuya Ben's Silogan (7 AM – 7 PM) |
| Vendor | `nena.villanueva@email.com` | Runs Lola Nena's Lutong Bahay |
| Vendor | `tonyo.ramos@email.com` | Runs Mang Tonyo's Pancitan |
| Vendor | `carla.mendoza@email.com` | Runs Sip & Snack Kiosk |
| Vendor | `rosario.bautista@email.com` | Runs Halo-Halo Corner |
| Admin | `admin.elena@email.com` | Dashboard, live orders, stalls, customers, audit log |

New customers can sign up on the site. Vendor accounts are created by the cafeteria office.

---

## Five-minute demo

Use two browser windows (one normal, one private) so you can be the customer and the vendor at the same time.

1. **Customer (Ana):** open *Night Owl 24/7 Kiosk*, add a few items, go to the cart, choose **GCash** and a pickup time, then *Place order*. Stock is reserved at once and a 15-minute countdown starts.
2. On the order page, enter any 13-digit reference number and an `09…` mobile number, then *Send details*.
3. **Vendor (Marco):** the order appears in the queue within seconds. Click *Payment received* → *Start preparing* → *Ready for pickup* → *Picked up*. Ana's page follows along by itself.
4. Do it again with **cash**. At pickup, type the amount handed over: the change is shown, and too little is refused.
5. **Admin (Elena):** the dashboard shows today's sales. The *Audit log* lists every step above and who did it. *Customers* lets you lift Juan's cash penalty.
6. **Rules the database enforces:** try an 11th serving of one item, reusing a GCash reference, cancelling after preparation started, or ordering from a closed stall. Each is refused with the database's own message.

For the SQL side of the demo, run [`demo_queries.sql`](demo_queries.sql) (joins, subqueries, transactions,
procedures, triggers, backup, import/export, indexes, roles) and [`concurrency_demo.sql`](concurrency_demo.sql) in psql.

---

## How it works

```
Browser ──► PHP pages (web/public) ──► role app_web ──► stored procedures ──► tables (schema campus_food)
                                                    └► views (read only)
                                   triggers ─► audit_log        pg_cron jobs ─► auto-cancel, stock reset
```

- **All business rules live in PostgreSQL.** The PHP pages only display data and call procedures. When a procedure
  refuses something, it raises an error with a message written for people
  (`RAISE EXCEPTION ... USING ERRCODE = '45000'`), and the page shows it as is.
- **Least privilege:** the website's role cannot read or change any table directly. The procedures run with
  their owner's rights (`SECURITY DEFINER` with a fixed `search_path`). Reports use a separate read-only role,
  and backups use another.
- **Same-day ordering in Philippine time (UTC+8):** cloud servers run on UTC, so every time comes from
  `fn_now()`, which converts to Asia/Manila. Pickup slots are at least 10 minutes ahead and before closing.
  Unpaid GCash orders cancel themselves after 15 minutes, and servings reset at 5 AM.
- **No files on the web server:** PHP sessions, rate-limit counters, GCash receipt images, the stalls' menu photos and GCash QR codes
  are database tables. Free hosts like Render wipe their disk on every restart, and nothing is lost.

The [report](Group6_FinalProject_DBA.docx) explains the design in full: the ERD, data flow diagrams, normalization,
security, and backup and recovery. [web/README.md](web/README.md) maps every page to the procedures and views it uses.

### Security audit

The site was audited with the 17-category [vibe-check](https://github.com/benavlabs/vibe-check) web security checklist:
secrets, database access, auth, access control, CSRF, headers, rate limiting, injection, XSS, payments, uploads and more.
A scripted probe logs in as every role and tries the attacks (184 checks). Results and fixes:
[security/AUDIT_SUMMARY.md](security/AUDIT_SUMMARY.md). To re-run the probe on a local copy: `node security/probe.mjs`.

---

## Project files

```
.
├── campus_food.sql            the whole database: schema, routines, triggers, jobs, roles, sample data
├── demo_queries.sql           queries used in the report and the demo (run with psql)
├── concurrency_demo.sql       locking demos: last serving, payment vs auto-cancel, closing a stall, full pickup slot
├── new_menu_items.csv         sample file for the bulk menu import
├── diagrams/                  ERD and data flow diagrams (Graphviz .dot, .svg, .png)
├── Group6_FinalProject_DBA.docx  the written report (Word)
├── Dockerfile, render.yaml    the website's container and the Render blueprint
├── scripts/                   setup and start scripts (Windows .ps1, macOS/Linux .sh)
├── docs/                      SETUP.md (your own computer), DEPLOY.md (online) and screenshots
├── security/                  security audit: 17 reports, fix plans, summary and a re-runnable probe
└── web/                       the website (PHP 8, no framework)
    ├── app/                   code the browser can't reach: database, sessions, login, layout
    ├── public/                the only folder served to the browser
    ├── config.sample.php      copy to config.php (the setup script does this); or use environment variables
    ├── router.php             makes `php -S` send real 404s and security headers
    ├── README.md              technical reference for the web app
    ├── DESIGN.md              design notes: what was borrowed from foodpanda, GrabFood and campus apps
    └── PHOTO_CREDITS.md       sources of the menu photos
```

---

## Credits

- Built by **Group 6** for COMP 018 Database Administration, Polytechnic University of the Philippines.
- Menu photos from [Unsplash](https://unsplash.com) under the Unsplash License; sources are in [web/PHOTO_CREDITS.md](web/PHOTO_CREDITS.md).
- Design patterns studied from foodpanda, GrabFood and campus mobile-ordering apps (see [web/DESIGN.md](web/DESIGN.md)).
  This is a school project and is not affiliated with any of them.
