# CORS Security Report

## Status: PASS

## Findings

No `Access-Control-Allow-Origin` header is sent anywhere (no code sets one; the built-in server adds none). Tested with `Origin: https://evil.example` on pages, the JSON API, CSS, JS and photos: no CORS headers in any response. The browser therefore blocks other sites from reading responses, which is right for a same-origin app.

## What's at risk

None.

## What's already secure

- Same-origin only; the JSON API also requires the session cookie.

## Recommendations

Do not add CORS headers unless a separate frontend on another domain is introduced; if so, use an explicit allowlist.

## Verification results

8/8 CORS checks passed in the probe.
