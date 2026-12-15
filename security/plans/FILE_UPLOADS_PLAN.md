# File Uploads Fix Plan

## Changes

- None made. Recommendation recorded.

## New files

- None.

## Verification goals

After implementation, ALL of these must be true:

- [x] File type validated by content, not extension
- [x] The original file name is never used
- [x] Files stored in the database (never on disk) and served only after a permission check
- [x] Size limit enforced server-side
- [ ] Files re-encoded (optional; not done, see above)

## Manual verification (for the human)

- If the server has GD, consider re-encoding receipts, menu photos and QR codes.
