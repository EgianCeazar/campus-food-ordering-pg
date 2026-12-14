# Error Handling Security Report

## Status: PASS (was LOW, fixed)

## Findings

- `display_errors` follows `config.php` `'debug'`, which defaults to `false`.
- `db_error()` shows only SQLSTATE 45000 messages (written for users) and logs everything else server-side; the user sees "Something went wrong on our side."
- No phpinfo, no debug routes, no API docs endpoints.

Gap (LOW, fixed): there was **no global exception handler**. A page that called the database outside a `try` and hit an error ended with a fatal "Uncaught UserError", which with display_errors off is a blank white 500 page. Nothing leaked, but users got a blank screen.

Live tests with 19 malformed GET requests and 5 malformed POSTs (arrays where strings are expected, 10,000-character reasons, bogus methods, huge numbers): no 500s, no stack traces, no paths, no SQL in any response.

## What's at risk

Low: a confusing blank page on unexpected errors.

## What's already secure

- Debug off by default; database errors translated before they reach the page.

## Recommendations

Add `set_exception_handler` that logs the full error and shows a short generic page (details only when debug is on).

## Verification results

Forced an exception whose message contained a fake path and password: the page showed only "Something went wrong on our side." 24/24 ERRORS checks passed in the probe.
