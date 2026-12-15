# File Uploads Security Report

## Status: LOW

## Findings

Two uploads:

1. The optional GCash receipt screenshot (`order.php` → `read_receipt_upload()`).
2. A stall's own menu photo (`vendor/menu.php`, action `photo`). It is turned off in the public demo (`APP_DEMO=true`); picking a picture from the library still works there.

Both are handled the same way:

- Size limit enforced on the server (receipts 3 MB from `config.php`, menu photos 2 MB), plus PHP's `upload_max_filesize`, plus a CHECK constraint on each table.
- Type checked by **content** with `getimagesize()` (JPEG, PNG or WebP only), not by the extension or the browser's MIME type. Live: a PHP file named `shell.php.jpg` with `Content-Type: image/jpeg` → refused.
- Stored **in the database** (`payment_receipts` through `sp_submit_gcash`; `menu_item_photos` through `sp_set_item_photo`), never as a file. Nothing from the upload ever touches the web server's disk after PHP's temporary file, so it can never be executed or fetched directly, and the original file name is never used.
- Receipts are served only by `receipt.php` after a role + ownership check (`vw_payment_receipts`). Menu photos are public, served by `photo.php` from `vw_menu_item_photos`. Both send a fixed `Content-Type` from the stored type and `nosniff`.
- A stall can only change the photo of its own items: the page checks it, and the procedure checks it again with the acting user id. Every change is written to `audit_log` (`PHOTO_CHANGE`, `PHOTO_REMOVED`, `PICTURE_CHANGE`).

Remaining (LOW): the image is stored as uploaded, not re-encoded, so a crafted "polyglot" file that is both a valid image and something else would be kept. Because it is never executed, never served from a public folder, and always sent with a fixed image type and nosniff, there is no known way to use it here. The checklist's "separate domain/bucket" item does not apply to a school project of this size.

## What's at risk

Low: database space (each receipt up to 3 MB and each menu photo up to 2 MB, against Supabase's 500 MB free limit; the nightly demo reset clears them) and the polyglot case above.

## What's already secure

- Magic-byte type check, stored in the database instead of on disk, permission-checked download, size limit.

## Recommendations

Optional: re-encode receipts and menu photos with GD (`imagecreatefromstring` → `imagejpeg`) to strip metadata and anything hidden. Left out because it needs the GD extension, which the setup guide doesn't require.

## Verification results

In the probe: a PHP file disguised as a JPG is refused for both receipts and menu photos; the receipt URL for another stall's order returns 404; `photo.php` returns 404 for missing or malformed ids; a menu-photo upload is refused while demo mode is on.
