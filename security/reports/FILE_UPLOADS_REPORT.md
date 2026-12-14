# File Uploads Security Report

## Status: LOW

## Findings

One upload: the optional GCash receipt screenshot (`order.php` → `read_receipt_upload()`).

- Size limit enforced on the server (3 MB from `config.php`), plus PHP's `upload_max_filesize`, plus a CHECK constraint on the table.
- Type checked by **content** with `getimagesize()` (JPEG, PNG or WebP only), not by the extension or the browser's MIME type. Live: a PHP file named `shell.php.jpg` with `Content-Type: image/jpeg` → refused.
- Stored **in the database** (`payment_receipts`, through `sp_submit_gcash`), never as a file. Nothing from the upload ever touches the web server's disk after PHP's temporary file, so it can never be executed or fetched directly, and the original file name is never used.
- Served only by `receipt.php` after a role + ownership check (`vw_payment_receipts`), with a fixed `Content-Type` from the stored type and `nosniff`.

Remaining (LOW): the image is stored as uploaded, not re-encoded, so a crafted "polyglot" file that is both a valid image and something else would be kept. Because it is never executed, never served from a public folder, and always sent with a fixed image type and nosniff, there is no known way to use it here. The checklist's "separate domain/bucket" item does not apply to a school project of this size.

## What's at risk

Low: database space (each receipt up to 3 MB, against Supabase's 500 MB free limit; the nightly demo reset clears them) and the polyglot case above.

## What's already secure

- Magic-byte type check, stored in the database instead of on disk, permission-checked download, size limit.

## Recommendations

Optional: re-encode receipts with GD (`imagecreatefromstring` → `imagejpeg`) to strip metadata and anything hidden. Left out because it needs the GD extension, which the setup guide doesn't require.

## Verification results

Disguised-PHP upload refused in the probe; receipt URL for another stall's order returns 404.
