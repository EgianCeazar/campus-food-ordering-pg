# Payment Integrity (GCash) Security Report

## Status: PASS

## Findings

There is no Stripe and no webhook, so the checklist item is N/A as written. Adapted to this app's GCash flow (customer sends money in the GCash app, types the 13-digit reference, the stall checks its GCash inbox and confirms):

- `payments.gcash_ref_no` has a UNIQUE constraint (`uq_payments_gcash_ref`), so one GCash transfer can't pay for two orders.
- `sp_submit_gcash` checks the order belongs to the caller, is still awaiting payment, and the reference/mobile formats. Live: changing the reference after sending it → refused; malformed reference/mobile → refused.
- Only the receiving stall (or admin) can confirm (`sp_confirm_gcash`); another stall trying → refused.
- An event auto-cancels unpaid GCash orders after 15 minutes and returns their stock.
- The amount is never taken from the browser: the order total is computed in the database from menu prices.

## What's at risk

The real check, "did the money actually arrive", is manual by design: the stall must look at its GCash app before pressing Confirm. That is a process risk, not a code bug, and is stated in the vendor screen.

## What's already secure

- Unique reference, ownership checks, server-side totals, automatic expiry, audit log of every confirmation.

## Recommendations

None in code. If a GCash merchant API is ever added, verify its webhook signature and store processed event IDs.

## Verification results

4/4 PAYMENT/ownership checks passed in the probe; UNIQUE constraint confirmed in `campus_food.sql` line 200.
