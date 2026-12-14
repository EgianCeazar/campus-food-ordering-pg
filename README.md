# Campus Food 🍳 Order ahead, skip the canteen line

**A campus food pre-ordering system for the Polytechnic University of the Philippines.**
Students order from campus stalls between classes, pick a pickup time for today, and pay with GCash or cash at the counter. Stall owners run a live order queue, and the cafeteria office watches sales, penalties and an audit trail.

COMP 018 · Database Administration · Final Project · **Group 6**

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
- [Setup guide (your own computer)](#setup-guide)
  - [1. Install PostgreSQL](#1-install-postgresql)
  - [2. Install PHP](#2-install-php)
  - [3. Get the project](#3-get-the-project)
  - [4. Create the database](#4-create-the-database)
  - [5. Start the website](#5-start-the-website)
  - [Setting up by hand (no scripts)](#setting-up-by-hand-no-scripts)
- [Sample accounts](#sample-accounts)
- [Five-minute demo](#five-minute-demo)
- [How it works](#how-it-works)
- [Security audit](#security-audit)
- [Project files](#project-files)
- [Troubleshooting](#troubleshooting)
- [Credits](#credits)

---

## Features

**For students (customers)**
- Browse open stalls, search dishes, and filter by category (silog, rice meals, noodles, snacks, drinks, desserts)
- Cart with one order per stall, a pickup time today, and GCash or cash payment
- Live order tracking (Placed → Preparing → Ready → Picked up) that updates by itself
- GCash flow with a 15-minute payment window, reference number and optional receipt screenshot
- Cancel while the order is still pending. Repeated no-shows on cash orders suspend cash payment.
- Works on phones, with an app-style bottom tab bar

**For stall owners (vendors)**
- Order board with columns for new, preparing and ready orders, refreshing itself every few seconds
- Confirm GCash payments, record the cash handed over (change is computed), and mark no-shows
- Manage menu prices, servings left today, and which items are shown
- Open or close the stall with one switch, see sales and best sellers, and export to CSV

**For the cafeteria office (admin)**
- Dashboard: sales per day and per stall, peak ordering hours, top items and no-show rates
- Live view of every stall's orders, closing stalls, and lifting customer penalties
- Audit log written by database triggers, which cannot be edited or deleted

**In the database (the focus of the course)**
- 9 normalized core tables with keys, CHECK constraints and indexes, in their own `campus_food` schema
- Stored procedures (PL/pgSQL) as the only way the website changes data, with readable error messages
- Triggers for business rules and auditing, and scheduled jobs with `pg_cron` (GCash auto-cancel, 5 AM stock reset)
- Views for security and reporting, and least-privilege roles (the website can only CALL procedures and SELECT views)
- Row locking so two students can never buy the last serving at the same time (see `concurrency_demo.sql`)
- Sessions, rate limits and receipt images are stored in the database too, so the web server keeps no files

---

## Screenshots

| Stall page | Checkout |
|---|---|
| ![Stall page](docs/screenshots/stall.jpg) | ![Checkout](docs/screenshots/checkout.jpg) |
| **Order tracking** | **Open stalls and best sellers** |
| ![Order tracking](docs/screenshots/tracking.jpg) | ![Open stalls](docs/screenshots/home-stalls.jpg) |
| **Vendor: order queue** | **Vendor: menu and servings** |
| ![Vendor order queue](docs/screenshots/vendor-queue.jpg) | ![Vendor menu](docs/screenshots/vendor-menu.jpg) |
| **Admin: dashboard** | **Log in** |
| ![Admin dashboard](docs/screenshots/admin-dashboard.jpg) | ![Log in](docs/screenshots/login.jpg) |

<p align="center">
  <img src="docs/screenshots/phone-home.jpg" width="260" alt="Home on a phone">
  &nbsp;&nbsp;
  <img src="docs/screenshots/phone-stall.jpg" width="260" alt="Stall page on a phone">
</p>

---

## Put it online (free)

The system is built to run on two free services that need no credit card:
**Supabase** for the PostgreSQL database and **Render** for the website.

1. **Supabase:** create a project, paste `campus_food.sql` into the SQL Editor and run it,
   then give the `app_web` role a password.
2. **Render:** *New → Blueprint*, pick this repository, and enter the database host, user and password.

The site is live in about 20 minutes, with a demo banner, one-click sample logins and a nightly reset.
Step-by-step guide: **[docs/DEPLOY.md](docs/DEPLOY.md)**.

---

## Setup guide

To run it on your own computer you need **PostgreSQL 15 or newer** and **PHP 8.1 or newer**.
Setup takes about 10 minutes the first time. The steps are written for **Windows**; macOS and Linux notes are included at each step.

### 1. Install PostgreSQL

**Windows:** download the installer from <https://www.postgresql.org/download/windows/> (version 17 is
what this project was tested on). Keep the defaults: port **5432**, and **remember the password** you choose
for the `postgres` user. You can skip Stack Builder at the end. pgAdmin, which comes with it, is handy for
running the demo queries.

**macOS:** `brew install postgresql@17 && brew services start postgresql@17`
**Ubuntu / Debian:** `sudo apt install postgresql`

> [!NOTE]
> The scheduled jobs (auto-cancel, 5 AM stock reset, nightly demo reset) use the `pg_cron` extension.
> Supabase has it built in. A local Windows install doesn't, and the setup prints a warning and carries on:
> everything else works, and you can run the jobs by hand (see [Troubleshooting](#troubleshooting)).

### 2. Install PHP

**Windows**, in PowerShell:

```powershell
winget install PHP.PHP.8.4
```

Close and reopen PowerShell afterwards. That's all: the start script in step 5 turns on the extensions the site
needs (`pdo_pgsql`, `mbstring`, `fileinfo`), so you don't have to edit `php.ini`. PHP from XAMPP
(`C:\xampp\php`) or Laragon also works.

**macOS:** `brew install php`
**Ubuntu / Debian:** `sudo apt install php-cli php-pgsql php-mbstring`

### 3. Get the project

```powershell
git clone https://github.com/EgianCeazar/campus-food-ordering-pg.git
cd campus-food-ordering-pg
```

No Git? On GitHub click **Code → Download ZIP**, extract it, and open PowerShell in the extracted folder
(in File Explorer: click the address bar, type `powershell`, press Enter).

### 4. Create the database

```powershell
powershell -ExecutionPolicy Bypass -File scripts\setup.ps1
```

Type your `postgres` password when asked. The script:
1. finds `psql`, even when it isn't on your PATH;
2. runs `campus_food.sql` (schema, tables, procedures, triggers, jobs, roles and sample data);
3. gives the four database roles new random passwords;
4. writes `web/config.php` with the website's password. This file stays on your computer and is never committed.

Options: `-Port 5433` if PostgreSQL uses another port, `-User` for another owner account,
`-PsqlPath "C:\...\psql.exe"` if PostgreSQL is installed somewhere unusual.

> [!WARNING]
> Running the setup again **drops the `campus_food` schema and starts over** with fresh sample data.
> That's handy for resetting a demo, but any orders you made are lost.

**macOS / Linux:** `./scripts/setup.sh` (or `PORT=5433 ./scripts/setup.sh`)

### 5. Start the website

```powershell
powershell -ExecutionPolicy Bypass -File scripts\start.ps1
```

Your browser opens <http://localhost:8000>. Log in with one of the [sample accounts](#sample-accounts).
Leave the window open while you use the site, and press **Ctrl+C** to stop it.
Options: `-Port 8080`, `-NoBrowser`, `-PhpPath "C:\...\php.exe"`.

**macOS / Linux:** `./scripts/start.sh` (or `PORT=8080 ./scripts/start.sh`)

### Setting up by hand (no scripts)

If you would rather do every step yourself:

1. **Load the database** with psql (in pgAdmin you can instead open `campus_food.sql` in the Query Tool and run it):

   ```powershell
   psql -U postgres -d postgres -v ON_ERROR_STOP=1 -f campus_food.sql
   ```

2. **Set your own password** for the website's role:

   ```sql
   ALTER ROLE app_web PASSWORD 'pick-a-strong-password';
   ```

3. **Configure:** copy `web/config.sample.php` to `web/config.php` and put that password (and your port) in it.
4. **Enable PHP extensions:** in `php.ini` (find it with `php --ini`; if there is none, copy `php.ini-development` to `php.ini`)
   set `extension_dir` to the full path of PHP's `ext` folder and uncomment `extension=pdo_pgsql`,
   `extension=mbstring` and `extension=fileinfo`.
5. **Run:** `php -S localhost:8000 -t web/public web/router.php`, then open <http://localhost:8000>.
   The router adds the security headers to CSS, JS and photos and returns a real 404 for unknown addresses.
   **Apache:** point the document root at `web/public` (the `Dockerfile` shows a complete setup).
   Only `public/` may be reachable from the web, never `app/` or `config.php`.

---

## Sample accounts

Every sample account uses the password **`Campus@2026`** (test data only).

| Role | Email | What to try |
|---|---|---|
| Customer | `ana.reyes@email.com` | Order, pay with GCash, track the order |
| Customer | `juan.delacruz@email.com` | Has 3 unclaimed cash orders, so cash is suspended |
| Vendor | `marco.garcia@email.com` | Runs **Night Owl 24/7 Kiosk**, open 24 hours, so demos work at any time |
| Vendor | `ben.cruz@email.com` | Runs Kuya Ben's Silogan (7 AM – 7 PM) |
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
- **No files on the web server:** PHP sessions, rate-limit counters and GCash receipt images are database
  tables. Free hosts like Render wipe their disk on every restart, and nothing is lost.

The [report](Group6_FinalProject_DBA.docx) explains the design in full: the ERD, data flow diagrams, normalization,
security, and backup and recovery. [web/README.md](web/README.md) maps every page to the procedures and views it uses.

### Security audit

The site was audited with the 17-category [vibe-check](https://github.com/benavlabs/vibe-check) web security checklist:
secrets, database access, auth, access control, CSRF, headers, rate limiting, injection, XSS, payments, uploads and more.
A scripted probe logs in as every role and tries the attacks (158 checks). Results and fixes:
[security/AUDIT_SUMMARY.md](security/AUDIT_SUMMARY.md). To re-run the probe on a local copy: `node security/probe.mjs`.

---

## Project files

```
.
├── campus_food.sql            the whole database: schema, routines, triggers, jobs, roles, sample data
├── demo_queries.sql           queries used in the report and the demo (run with psql)
├── concurrency_demo.sql       two-session demo: two students, one last serving
├── new_menu_items.csv         sample file for the bulk menu import
├── diagrams/                  ERD and data flow diagrams (Graphviz .dot, .svg, .png)
├── Group6_FinalProject_DBA.docx  the written report (Word)
├── Dockerfile, render.yaml    the website's container and the Render blueprint
├── scripts/                   setup and start scripts (Windows .ps1, macOS/Linux .sh)
├── docs/                      DEPLOY.md (putting the demo online) and README screenshots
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

## Troubleshooting

| Problem | Fix |
|---|---|
| **"running scripts is disabled on this system"** | Start the script with `powershell -ExecutionPolicy Bypass -File ...` as shown above. |
| **"Could not find psql.exe"** | Pass the path, e.g. `-PsqlPath "C:\Program Files\PostgreSQL\17\bin\psql.exe"`. |
| **`password authentication failed for user "postgres"`** | Wrong password for the owner account (the one you chose when installing). |
| **`connection refused` on port 5432** | PostgreSQL isn't running. Windows: open *Services* and start **postgresql-x64-17**. Check the port too (`-Port`). |
| **`could not find driver`** | `pdo_pgsql` is off. Use `scripts\start.ps1`, or enable it in `php.ini` (see "Setting up by hand"). |
| **`permission denied for table …` / `for procedure …`** | The schema was restored without its roles and grants. Run the setup script again. |
| **Warning "pg_cron is not available here"** | Normal on a local Windows install. GCash orders then don't auto-cancel by themselves; run `CALL campus_food.sp_auto_cancel_unpaid(NULL);` to do it by hand. On Supabase, turn on pg_cron under *Database → Extensions*. |
| **Every stall shows "Closed"** | Stall hours follow Philippine time. *Night Owl 24/7 Kiosk* is always open. |
| **Port 8000 is already in use** | `scripts\start.ps1 -Port 8080` |
| **The online demo takes a minute to open** | Render's free plan sleeps after 15 idle minutes; the first visit wakes it. |

---

## Credits

- Built by **Group 6** for COMP 018 Database Administration, Polytechnic University of the Philippines.
- Menu photos from [Unsplash](https://unsplash.com) under the Unsplash License; sources are in [web/PHOTO_CREDITS.md](web/PHOTO_CREDITS.md).
- Design patterns studied from foodpanda, GrabFood and campus mobile-ordering apps (see [web/DESIGN.md](web/DESIGN.md)).
  This is a school project and is not affiliated with any of them.
