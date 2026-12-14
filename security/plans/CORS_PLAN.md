# CORS Fix Plan

## Changes

- None needed.

## New files

- None.

## Verification goals

After implementation, ALL of these must be true:

- [x] No wildcard or reflected Access-Control-Allow-Origin on any response

## Manual verification (for the human)

- If you put the site behind a CDN, re-check that it doesn't add `Access-Control-Allow-Origin: *`.
