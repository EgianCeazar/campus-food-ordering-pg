# Payment Integrity (GCash) Fix Plan

## Changes

- None needed.

## New files

- None.

## Verification goals

After implementation, ALL of these must be true:

- [x] A GCash reference cannot be reused across orders
- [x] Only the order's customer can submit payment details; only its stall can confirm
- [x] Order totals are computed by the database, not sent by the browser

## Manual verification (for the human)

- Remind stall staff to confirm only after the money shows in their GCash history.
