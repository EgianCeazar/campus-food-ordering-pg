# Server-Side Request Forgery Security Report

## Status: N/A

## Findings

The PHP code never fetches a URL: no `file_get_contents('http…')`, `curl_*`, `fopen` on URLs or image proxies. The only outgoing connection is to PostgreSQL on a fixed host from `config.php` (or the `DB_HOST` environment variable).

## What's at risk

None. There is no user-supplied URL fetching.

## What's already secure

- No URL-fetching features.

## Recommendations

If a future feature fetches URLs (e.g. a stall logo from a link), validate the scheme and block private IP ranges first.

## Verification results

`grep -rn "curl_\|file_get_contents\|fopen" web/`: only local files (config, throttle counters, receipts).
