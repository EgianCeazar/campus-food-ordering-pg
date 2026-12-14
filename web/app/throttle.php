<?php
declare(strict_types=1);

// ---------------------------------------------------------------------------
// Rate limiting, counted in the database (table rate_limits, procedure
// sp_rate_limit), so the counters survive a web server restart and do not
// depend on anything the browser sends back.
//
// - Keys (an email, an IP address) are sent as SHA-256 hashes only.
// - The client IP is REMOTE_ADDR. X-Forwarded-For is used only when
//   'trust_proxy' is on (behind a host's load balancer such as Render's),
//   and then only its last entry: the address that proxy itself saw.
// ---------------------------------------------------------------------------

/** Limits: [max events, window in seconds]. */
const THROTTLE_RULES = [
    'login_email' => [10, 900],    // 10 failed logins per account per 15 minutes
    'login_ip'    => [30, 900],    // 30 failed logins per IP per 15 minutes (campus Wi-Fi shares IPs)
    'register_ip' => [5, 3600],    // 5 new accounts per IP per hour
    'password'    => [5, 900],     // 5 wrong "current password" tries per user per 15 minutes
];

function client_ip(): string
{
    global $CONFIG;
    if (empty($CONFIG['app']['trust_proxy'])) {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }
    // Render's edge is Cloudflare, which always overwrites CF-Connecting-IP
    // with the real visitor address. A client-sent X-Forwarded-For is kept
    // and only appended to, so its first entry can be forged; the last one
    // is the hop just before the host's own proxy.
    $cf = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
    if (filter_var($cf, FILTER_VALIDATE_IP)) {
        return $cf;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $hops = array_map('trim', explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']));
        $last = end($hops);
        if (filter_var($last, FILTER_VALIDATE_IP)) {
            return $last;
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function throttle_key(string $rule, string $key): string
{
    return hash('sha256', $rule . ':' . strtolower(trim($key)));
}

/** Seconds until $key may try again under $rule (0 = allowed now). */
function throttle_wait(string $rule, string $key): int
{
    [$limit, $window] = THROTTLE_RULES[$rule];
    $res = db_call('sp_rate_limit', [throttle_key($rule, $key), $limit, $window, false], ['wait']);
    return (int) $res['out']['wait'];
}

/** Record one event (a failed login, a new account, ...). */
function throttle_hit(string $rule, string $key): void
{
    [$limit, $window] = THROTTLE_RULES[$rule];
    db_call('sp_rate_limit', [throttle_key($rule, $key), $limit, $window, true], ['wait']);
}

/** Forget the events for $key (after a successful login). */
function throttle_clear(string $rule, string $key): void
{
    db_call('sp_rate_limit_clear', [throttle_key($rule, $key)]);
}

/** "Try again in 3 minutes." */
function throttle_message(int $wait): string
{
    $min = (int) ceil($wait / 60);
    return 'Too many attempts. Try again in ' . $min . ' minute' . ($min === 1 ? '' : 's') . '.';
}
