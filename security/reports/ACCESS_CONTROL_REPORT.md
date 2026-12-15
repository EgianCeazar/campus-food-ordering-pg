# Access Control (IDOR) Security Report

## Status: PASS

## Findings

Routes that take an ID: `order.php?id`, `receipt.php?order`, `api/status.php?order`, POST `order_id` (vendor queue, admin live orders), POST `item_id` (cart, vendor menu, menu photos), POST `user_id` (admin lift penalty), `stall.php?id` (public).

Two-account tests run live (customer Juan placed a GCash order #4016 at Night Owl; other users tried to touch it):

| Attempt | Result |
|---|---|
| Customer Ana opens Juan's order page | 404 |
| Ana polls Juan's order in `/api/status.php` | 404 |
| Ana POSTs "cancel" to Juan's order | 404 (checked before the action runs) |
| Ana submits a GCash reference for Juan's order | 404 |
| Vendor Ben (another stall) opens the order / the receipt | 404 / 404 |
| Ben POSTs confirm_gcash, prepare, cancel on it | refused by the procedure |
| Ben changes the price / servings of a Night Owl item | refused by the procedure |
| Ben changes or removes the picture of a Night Owl item | refused by the procedure |
| Ben's user id passed to `sp_set_gcash_qr` / `sp_remove_gcash_qr` for Night Owl | refused by the procedure: "You cannot manage this stall." (the page itself never sends a stall id) |
| A stall picks a picture path that is not in the library (`../`, other folders, other types) | refused by the page and by `sp_set_item_picture` |
| Customer POSTs a vendor action (including removing a GCash QR) / an admin action | 403 / 403 |
| Cart `back=https://evil.example/` or `//evil.example` | redirected to `/cart.php` (no open redirect) |

Ownership is checked twice: in PHP (separate from the login check) and again inside every stored procedure with the acting user id.

## What's at risk

None found. Failing returns 404 rather than 403, which is deliberate: it does not confirm that the order exists.

## What's already secure

- Auth and ownership are separate checks.
- The procedures re-check ownership, so a missed PHP check would still be stopped.
- The post-login `after_login` redirect only follows local paths.

## Recommendations

None.

## Verification results

All 19 ACCESS checks passed in the probe.
