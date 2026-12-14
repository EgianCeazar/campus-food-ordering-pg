<?php
declare(strict_types=1);

// ---------------------------------------------------------------------------
// Security headers: one list, used by every page (bootstrap.php) and by the
// built-in server's router for static files (router.php). public/.htaccess
// repeats the same values for Apache.
//
// The site has no inline scripts or styles, so the CSP can stay strict.
// ---------------------------------------------------------------------------

const CSP_POLICY = "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; "
    . "object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

function send_security_headers(bool $https = false): void
{
    header('Content-Security-Policy: ' . CSP_POLICY);
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    if ($https) {
        // Only over HTTPS: browsers ignore HSTS on plain http anyway.
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}
