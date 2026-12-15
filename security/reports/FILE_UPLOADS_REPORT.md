# File Uploads Security Report

## Status: LOW

## Findings

Three uploads:

1. The optional GCash receipt screenshot (`order.php` → `read_receipt_upload()`).
2. A stall's own menu photo (`vendor/menu.php`, action `photo`). It is turned off in the public demo (`APP_DEMO=true`); picking a picture from the library still works there.
3. A stall's GCash QR code (`vendor/settings.php`, action `qr`). Also turned off in the public demo, where every stall shows a sample QR marked SAMPLE.

All three are handled the same way:

- Size limit enforced on the server (receipts 3 MB from `config.php`, menu photos 2 MB, QR codes 1 MB), plus PHP's `upload_max_filesize`, plus a CHECK constraint on each table.
- Type checked by **content** with `getimagesize()` (JPEG, PNG or WebP only), not by the extension or the browser's MIME type. Live: a PHP file named `shell.php.jpg` with `Content-Type: image/jpeg` → refused.
- Stored **in the database** (`payment_receipts` through `sp_submit_gcash`; `menu_item_photos` through `sp_set_item_photo`; `vendor_gcash_qr` through `sp_set_gcash_qr`), never as a file. Nothing from the upload ever touches the web server's disk after PHP's temporary file, so it can never be executed or fetched directly, and the original file name is never used.
- Receipts are served only by `receipt.php` after a role + ownership check (`vw_payment_receipts`). Menu photos and QR codes are public, served by `photo.php` from `vw_menu_item_photos` and `gcash_qr.php` from `vw_gcash_qr` (a download uses a file name made from the stall name only). All three send a fixed `Content-Type` from the stored type and `nosniff`.
- A stall can only change the photo of its own items and its own QR code: the page checks it, and the procedure checks it again with the acting user id. Every change is written to `audit_log` (`PHOTO_CHANGE`, `PHOTO_REMOVED`, `PICTURE_CHANGE`, `GCASH_QR_CHANGE`, `GCASH_QR_REMOVED`).

Remaining (LOW): the image is stored as uploaded, not re-encoded, so a crafted "polyglot" file that is both a valid image and something else would be kept. Because it is never executed, never served from a public folder, and always sent with a fixed image type and nosniff, there is no known way to use it here. The checklist's "separate domain/bucket" item does not apply to a school project of this size.

## What's at risk

Low: database space (each receipt up to 3 MB, each menu photo up to 2 MB and each QR code up to 1 MB, against Supabase's 500 MB free limit; the nightly demo reset clears them) and the polyglot case above.

## What's already secure

- Magic-byte type check, stored in the database instead of on disk, permission-checked download, size limit.

## Recommendations

Optional: re-encode receipts, menu photos and QR codes with GD (`imagecreatefromstring` → `imagejpeg`) to strip metadata and anything hidden. Left out because it needs the GD extension, which the setup guide doesn't require.

## Verification results

In the probe: a PHP file disguised as an image is refused for receipts, menu photos and QR codes; a QR code over 1 MB is refused; the receipt URL for another stall's order returns 404; `photo.php` and `gcash_qr.php` return 404 for missing or malformed ids; a QR download comes with an image type, `nosniff` and a safe file name; menu-photo and QR uploads (and QR removal) are refused while demo mode is on. Run directly as `app_web`, `sp_set_gcash_qr` and `sp_remove_gcash_qr` refuse another stall's owner, a GIF and an empty image.
