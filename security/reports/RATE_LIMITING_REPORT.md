# Rate Limiting Security Report

## Status: PASS (was HIGH, fixed)

## Findings

**Before:**

```php
// app/auth.php
function login_failed(): void {
    $_SESSION['login_fails'] = ($_SESSION['login_fails'] ?? 0) + 1;
    if ($_SESSION['login_fails'] >= 5) { $_SESSION['login_lock_until'] = time() + 300; ... }
}
```

The counter lived in the **PHP session**. A script that simply doesn't send the session cookie back gets a fresh, unlocked session on every request. Proven live: after 6 wrong passwords the form said "locked", but the same request from a new cookie logged straight in (`302 → /index.php`), so the brake stopped nobody but honest users.

Also unthrottled:
- **Registration**: 4 accounts in a row from one client, no limit.
- **Change password** (current-password check): unlimited guesses from a stolen session.
- No 429 status anywhere.

## What's at risk

Unlimited password guessing against any account (student emails are easy to guess), and unlimited fake accounts. Fake accounts are more than spam here: each can place cash orders that reserve real stock until the stall marks them Unclaimed.

## What's already secure

- Unknown emails cost the same bcrypt time as known ones (a dummy hash is verified), so timing doesn't reveal which emails exist.
- The login error never says whether the email or the password was wrong.

## Recommendations

1. Keep counters on the server, in the database (table `rate_limits`, through `sp_rate_limit`), keyed by account and by IP. The web server's disk is no place for them: Render wipes it on every restart.
2. Take the IP from `REMOTE_ADDR`. Only behind a known proxy (`trust_proxy`, on Render) use Cloudflare's `CF-Connecting-IP`, else the last `X-Forwarded-For` entry; never the first, which the client can fake.
3. Login: 10 failures per account per 15 min; 30 per IP per 15 min (campus Wi-Fi shares IPs). Answer 429.
4. Registration: 5 per IP per hour. Password change: 5 wrong current-password tries per user per 15 min.

## Verification results

Probe: 4/4 RATE checks pass (429 on the 11th try, from a fresh cookie, and with X-Forwarded-For; 5 sign-ups then 429).
