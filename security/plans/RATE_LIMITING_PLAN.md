# Rate Limiting Fix Plan

## Changes

- `web/app/auth.php` — replace the session counter: `login_locked($email)`, `login_failed($email)`, `login_succeeded($email)`.
- `web/public/login.php` — check the lock before verifying, send 429 with "Try again in N minutes".
- `web/public/register.php` — 5 accounts per IP per hour, 429 after that.
- `web/public/account.php` — 5 wrong current-password tries per 15 min.
- `web/app/bootstrap.php` — load `throttle.php`.
- `campus_food.sql` — table `rate_limits` and procedures `sp_rate_limit`, `sp_rate_limit_clear` (granted to `app_web`).

## New files

- `web/app/throttle.php` — sliding-window counters in the database: SHA-256-hashed keys, one row per key, updated under a row lock so parallel requests can't race past the limit, old rows cleaned up.

## Verification goals

After implementation, ALL of these must be true:

- [x] 11th wrong password for one account returns 429
- [x] The lock still applies from a brand-new cookie
- [x] A spoofed X-Forwarded-For header does not reset it
- [x] 6th registration from one IP within an hour returns 429
- [x] A successful login clears that account's counter

## Manual verification (for the human)

- On Render, set `APP_TRUST_PROXY=true` (done by `render.yaml`), otherwise every visitor shares the proxy's IP bucket. Anywhere else, leave it off unless a proxy you control sits in front.
- Note the trade-off: someone can lock a known account for 15 minutes by failing on purpose. The per-account limit is 10 to keep that unlikely by accident.
