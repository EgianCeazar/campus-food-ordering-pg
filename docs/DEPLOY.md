# Putting the demo online

How to run Campus Food as a **public demo**: anyone can open it, log in with the
sample accounts and try ordering, and the data resets every night. It is not set up
to be a real ordering service (see [Not for real orders](#not-for-real-orders)).

The demo uses two free services. Neither asks for a credit card.

| Part | Service | What it runs |
|---|---|---|
| Database | **[Supabase](https://supabase.com)** | PostgreSQL 15+ with `pg_cron` for the scheduled jobs |
| Website | **[Render](https://render.com)** | The PHP site in a Docker container built from [`Dockerfile`](../Dockerfile) |

The website keeps **nothing on its own disk**. Sessions, rate-limit counters and GCash
receipt images are all database tables, so Render can restart or move the container at any
time and nothing is lost. It takes about 20 minutes the first time.

---

## 1. Create the database (Supabase)

1. Sign up at <https://supabase.com> (signing in with GitHub is easiest) and click **New project**.
2. Name it `campus-food` and set a strong **database password**. Save that password in your
   password manager: it belongs to the `postgres` owner account. For **Region**, choose
   **Southeast Asia (Singapore)**, the closest one to the Philippines.
3. When the project is ready, open **SQL Editor** → **New query**. Paste the whole of
   [`campus_food.sql`](../campus_food.sql) and click **Run**. It takes a few seconds.
   The last result is a row count per table: about 50 users, 6 vendors, 34 menu items and 4,000 orders.

   The script builds everything inside its own schema, `campus_food`: tables, functions,
   triggers, procedures, views, the `pg_cron` jobs (GCash auto-cancel every minute, the 5 AM
   stock reset) and the four roles. Running it again rebuilds it all with fresh sample data.

4. Give the website's role a password and turn on the nightly demo reset. In a new query
   (choose your own long random password, letters and digits only):

   ```sql
   ALTER ROLE app_web PASSWORD 'choose-a-long-random-password';
   CALL campus_food.sp_schedule_demo_reset(true);

   SELECT jobname, schedule FROM cron.job;   -- three campus_food_ jobs
   ```

   The schedules are in UTC: `0 21 * * *` is 5:00 AM and `0 19 * * *` is 3:00 AM in the Philippines.

   If step 3 showed the warning *"pg_cron is not available here"*, open
   **Database → Extensions**, turn on **pg_cron**, and run `campus_food.sql` again.

5. Find the connection details: click **Connect** at the top of the project and pick
   **Session pooler** (not *Direct connection*: that one only works over IPv6, which
   Render can't use). Note the **host** (like `aws-0-ap-southeast-1.pooler.supabase.com`)
   and the **user**, which looks like `postgres.abcdefghijklmnop`. The part after the dot
   is your **project ref**.

   The website does not log in as `postgres`. It logs in as **`app_web.<project ref>`**, for
   example `app_web.abcdefghijklmnop`. That role can only call the procedures and read the views.

> [!NOTE]
> Supabase also offers a REST API for the `public` schema. It does not see `campus_food`, and
> `campus_food.sql` takes every right on it away from Supabase's `anon` and `authenticated` roles.

## 2. Put the code on GitHub

Render deploys from a GitHub repository. If this project is already in your GitHub account,
go on to step 3. If not, create a new repository and upload the project folder to it.

## 3. Create the website (Render)

1. Sign up at <https://render.com> with your GitHub account.
2. Click **New → Blueprint** and pick the repository. Render reads [`render.yaml`](../render.yaml)
   and asks for three values:

   | Variable | Value |
   |---|---|
   | `DB_HOST` | the Session pooler host from step 1.5 |
   | `DB_USER` | `app_web.<project ref>` |
   | `DB_PASSWORD` | the password from step 1.4 |

   The other settings come from `render.yaml`: port 5432, database `postgres`,
   `DB_SSLMODE=require` (encrypted connection), `APP_HTTPS=true` (secure cookies and HSTS),
   `APP_TRUST_PROXY=true` (the visitor's IP from Render's proxy, for the rate limits) and
   `APP_DEMO=true` (demo banner, one-click sample logins, no uploads or password changes).
3. Click **Apply**. The first build takes 3–5 minutes. When it says **Live**, open the
   `https://campus-food-….onrender.com` address at the top of the page.

On the free plan the site **sleeps after 15 minutes without visitors**. The next visit wakes it,
which takes about a minute. Open it a minute before a presentation.

## 4. Check it

- The home page shows the demo banner and the stalls. *Night Owl 24/7 Kiosk* is always open.
- The sample-account buttons on the log-in page work. Place an order as Ana and see it in Marco's queue.
- `https://<your site>/config.php` and `/uploads/menu/` must give **404 / 403**.
- In Supabase, **Table Editor** → schema `campus_food` → `web_sessions` gets a row for each browser.
- After 15 minutes, an unpaid GCash order cancels itself (the `pg_cron` job).
- Optional, **on the demo only** (it places test orders and locks your IP out of logging in
  for 15 minutes): run the security probe from your computer with
  `BASE=https://<your site> node security/probe.mjs`.

## Updating

Push to GitHub and Render rebuilds the site by itself (`autoDeploy: true`).
If `campus_food.sql` changed, run it again in the Supabase SQL Editor. Nothing else is needed:
the roles keep their passwords and the scheduled jobs stay on.

To reset the demo by hand at any time, run this in the SQL Editor:

```sql
CALL campus_food.sp_reset_demo_data();
```

## Backups

Supabase keeps a daily backup of the free project for 7 days (**Database → Backups**). For a
copy on your own computer, use `pg_dump` with the Session pooler details (see section V-A of
[`demo_queries.sql`](../demo_queries.sql)):

```bash
pg_dump "postgresql://postgres.<project ref>:<owner password>@<pooler host>:5432/postgres" \
        --schema=campus_food --format=custom --file=campus_food_backup.dump
```

## Limits of the free plans

- **Supabase** pauses a free project after a week with no activity. Click **Restore** in the
  dashboard to bring it back (the data is kept). The 500 MB database limit is far more than the demo needs.
- **Render** sleeps after 15 minutes idle (see above) and gives 750 free hours a month, enough for one site.

## Other ways to run it

- **On your own computer:** see the [setup guide in the README](../README.md#setup-guide).
- **Any server with Docker:** `docker build -t campus-food .` then
  `docker run -p 8080:10000 -e DB_HOST=… -e DB_USER=app_web -e DB_PASSWORD=… campus-food`.
  Without `pg_cron` in the database, run `CALL campus_food.sp_auto_cancel_unpaid(NULL)` every
  minute and `CALL campus_food.sp_daily_stock_reset(NULL)` at 5 AM from the server's cron
  (and [`scripts/reset-demo.sh`](../scripts/reset-demo.sh) at 3 AM for a public demo).

## Not for real orders

This setup is a demo. Running it as a real service for PUP students would also need permission
from the university to use its name, a privacy notice and consent under the Data Privacy Act of
2012 (RA 10173), password reset and email verification (an email-sending service), a paid plan
with regular backups, and the sample accounts and data removed.
