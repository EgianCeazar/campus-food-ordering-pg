# Running it on your own computer

You need **PostgreSQL 15 or newer** and **PHP 8.1 or newer**.
Setup takes about 10 minutes the first time. The steps are written for **Windows**; macOS and Linux notes are included at each step.

To put the system online instead, see [DEPLOY.md](DEPLOY.md).

## Contents

- [1. Install PostgreSQL](#1-install-postgresql)
- [2. Install PHP](#2-install-php)
- [3. Get the project](#3-get-the-project)
- [4. Create the database](#4-create-the-database)
- [5. Start the website](#5-start-the-website)
- [Setting up by hand (no scripts)](#setting-up-by-hand-no-scripts)
- [Troubleshooting](#troubleshooting)

## 1. Install PostgreSQL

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

## 2. Install PHP

**Windows**, in PowerShell:

```powershell
winget install PHP.PHP.8.4
```

Close and reopen PowerShell afterwards. That's all: the start script in step 5 turns on the extensions the site
needs (`pdo_pgsql`, `mbstring`, `fileinfo`), so you don't have to edit `php.ini`. PHP from XAMPP
(`C:\xampp\php`) or Laragon also works.

**macOS:** `brew install php`
**Ubuntu / Debian:** `sudo apt install php-cli php-pgsql php-mbstring`

## 3. Get the project

```powershell
git clone https://github.com/EgianCeazar/campus-food-ordering-pg.git
cd campus-food-ordering-pg
```

No Git? On GitHub click **Code → Download ZIP**, extract it, and open PowerShell in the extracted folder
(in File Explorer: click the address bar, type `powershell`, press Enter).

## 4. Create the database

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

## 5. Start the website

```powershell
powershell -ExecutionPolicy Bypass -File scripts\start.ps1
```

Your browser opens <http://localhost:8000>. Log in with one of the [sample accounts](../README.md#sample-accounts).
Leave the window open while you use the site, and press **Ctrl+C** to stop it.
Options: `-Port 8080`, `-NoBrowser`, `-PhpPath "C:\...\php.exe"`.

**macOS / Linux:** `./scripts/start.sh` (or `PORT=8080 ./scripts/start.sh`)

## Setting up by hand (no scripts)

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

## Troubleshooting

| Problem | Fix |
|---|---|
| **"running scripts is disabled on this system"** | Start the script with `powershell -ExecutionPolicy Bypass -File ...` as shown above. |
| **"Could not find psql.exe"** | Pass the path, e.g. `-PsqlPath "C:\Program Files\PostgreSQL\17\bin\psql.exe"`. |
| **`password authentication failed for user "postgres"`** | Wrong password for the owner account (the one you chose when installing). |
| **`connection refused` on port 5432** | PostgreSQL isn't running. Windows: open *Services* and start **postgresql-x64-17**. Check the port too (`-Port`). |
| **`could not find driver`** | `pdo_pgsql` is off. Use `scripts\start.ps1`, or enable it in `php.ini` (see [Setting up by hand](#setting-up-by-hand-no-scripts)). |
| **`permission denied for table …` / `for procedure …`** | The schema was restored without its roles and grants. Run the setup script again. |
| **Warning "pg_cron is not available here"** | Normal on a local Windows install. GCash orders then don't auto-cancel by themselves; run `CALL campus_food.sp_auto_cancel_unpaid(NULL);` to do it by hand. On Supabase, turn on pg_cron under *Database → Extensions*. |
| **Every stall shows "Closed"** | Stall hours follow Philippine time. *Night Owl 24/7 Kiosk* is always open. |
| **Port 8000 is already in use** | `scripts\start.ps1 -Port 8080` |
| **The online demo takes a minute to open** | Render's free plan sleeps after 15 idle minutes; the first visit wakes it. |
