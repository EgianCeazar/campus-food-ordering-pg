# Access Control (IDOR) Fix Plan

## Changes

- None needed.

## New files

- None.

## Verification goals

After implementation, ALL of these must be true:

- [x] Another customer cannot read, poll, cancel or pay an order that is not theirs
- [x] Another stall cannot read, act on, reprice, change the servings, change the picture or change the GCash QR code of what is not theirs
- [x] Write operations check ownership as well as read operations
- [x] No open redirect through form "back" values

## Manual verification (for the human)

- None.
