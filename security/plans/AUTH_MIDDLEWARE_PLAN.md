# Auth Middleware Fix Plan

## Changes

- None needed.

## New files

- None.

## Verification goals

After implementation, ALL of these must be true:

- [x] Guests are sent to login (or 401 for the JSON API) on every protected route
- [x] Customers and vendors get 403 on every admin route
- [x] Customers and admins get 403 on vendor routes; vendors and admins get 403 on the cart

## Manual verification (for the human)

- None.
