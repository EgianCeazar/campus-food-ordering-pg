-- =====================================================================
--  CAMPUS FOOD ORDERING SYSTEM  -  Concurrency Control Demonstration
--  (PostgreSQL)
--  Open TWO (scenarios 3 and 4: three) psql windows, each logged in as the
--  database owner. Each window is a separate connection = a separate
--  "customer". Run the blocks in the order shown by the step numbers.
--  All demos use the 24/7 kiosk. First, in EVERY window:
--      SET search_path = campus_food;
-- =====================================================================


-- #####################################################################
-- SCENARIO 1: Two students race for the LAST serving   (FOR UPDATE)
-- Ana and Ben both have the last Ham & Cheese Sandwich in their cart and
-- press Checkout at the same moment.
-- #####################################################################

-- STEP 1 - any window: setup
DELETE FROM cart_items WHERE user_id IN (8, 9);
UPDATE menu_items SET stock_qty = 1, is_available = true WHERE item_id = 31;  -- 1 sandwich left
CALL sp_add_to_cart(8, 31, 1);     -- Ana
CALL sp_add_to_cart(9, 31, 1);     -- Ben

-- STEP 2 - WINDOW A (Ana). The demo hook keeps her locks for 10 seconds so
--          the race is visible; normally the setting does not exist.
SET campus_food.demo_delay_seconds = 10;
CALL sp_checkout(8, 6, 'gcash', (fn_now() + interval '20 minutes')::timestamp, NULL);
-- succeeds after ~10 s and returns Ana's order id

-- STEP 3 - WINDOW B (Ben), start within 10 seconds of step 2
CALL sp_checkout(9, 6, 'gcash', (fn_now() + interval '20 minutes')::timestamp, NULL);
-- Ben's call WAITS until Ana's transaction commits, then reads the new
-- stock (0) and fails cleanly:
-- ERROR:  Sorry, an item in your cart is sold out or unavailable.

-- STEP 4 - any window: only one order was created, stock never went negative
SELECT item_id, item_name, stock_qty FROM menu_items WHERE item_id = 31;
SELECT order_id, user_id, order_status, total_amount
  FROM orders WHERE vendor_id = 6 AND created_at >= fn_now() - interval '5 minutes';

-- OPTIONAL - WINDOW C while Ben is waiting: see who waits for whom
SELECT pid, pg_blocking_pids(pid) AS blocked_by, wait_event_type, left(query, 60) AS query
  FROM pg_stat_activity
 WHERE cardinality(pg_blocking_pids(pid)) > 0;

-- Why it works: sp_checkout first locks this stall's items in the cart with
--     SELECT ... FROM cart_items c JOIN menu_items m ... FOR UPDATE OF m
-- An exclusive row lock means the second checkout must wait. When it gets
-- the lock, its next statement takes a fresh snapshot (READ COMMITTED), so
-- it sees the latest committed stock (0), never an old value.


-- #####################################################################
-- SCENARIO 2: The 15-minute auto-cancel fires just as the vendor confirms
--             the GCash payment                      (FOR UPDATE on orders)
-- #####################################################################

-- STEP 1 - any window: setup. Ana orders, submits her reference number,
--          and we pretend 16 minutes have passed.
DELETE FROM cart_items WHERE user_id = 8;
CALL sp_add_to_cart(8, 29, 1);
CALL sp_checkout(8, 6, 'gcash', (fn_now() + interval '30 minutes')::timestamp, NULL);
--   ^ note the order id it returns, and use it below in place of 0
CALL sp_submit_gcash(0, 8, '5550001112223', '09181000008');
UPDATE orders SET created_at = created_at - interval '16 minutes' WHERE order_id = 0;

-- STEP 2 - WINDOW A (vendor Marco, user 7) opens the order to confirm it.
--          These are the same statements sp_confirm_gcash runs, typed one
--          by one so the transaction stays open while he checks his phone.
BEGIN;
SELECT o.order_status, p.payment_status, p.gcash_ref_no
  FROM orders o JOIN payments p ON p.order_id = o.order_id
 WHERE o.order_id = 0
   FOR UPDATE OF o, p;                         -- Pending / Pending: lock taken

-- STEP 3 - WINDOW B: the scheduled job runs now (normally pg_cron does this)
CALL sp_auto_cancel_unpaid(NULL);
-- ...WAITS, because the order row is locked by the vendor

-- STEP 4 - WINDOW A: Marco confirms and commits
UPDATE payments SET payment_status = 'Paid', paid_at = fn_now(), verified_by = 7
 WHERE order_id = 0;
COMMIT;

-- STEP 5 - WINDOW B: the job continues. Its cancel re-reads the order under
--          the lock, sees it is now PAID and skips it instead of cancelling
--          a paid order: p_cancelled = 0.
SELECT order_id, order_status, payment_status FROM vw_customer_orders WHERE order_id = 0;

-- (Reverse the order of steps 2 and 3 and the job wins instead: the order
--  is cancelled, and sp_confirm_gcash then refuses with "Order was already
--  cancelled. If money was received, refund the customer.")


-- #####################################################################
-- SCENARIO 3: Admin closes a stall while checkouts are running
--             (FOR SHARE vs exclusive lock)
-- #####################################################################

-- STEP 1 - WINDOW A and WINDOW B: two checkouts hold a SHARED lock on the
--          stall. Shared locks do not block each other: both succeed at once.
BEGIN;
SELECT stall_name, is_open FROM vendors WHERE vendor_id = 6 FOR SHARE;

-- STEP 2 - WINDOW C (admin Elena, user 1): close the stall
CALL sp_set_stall_open(6, 1, false);
-- ...WAITS: changing the row needs an exclusive lock, which conflicts
-- with the shared locks still held by the running checkouts

-- STEP 3 - WINDOW A, then WINDOW B: the checkouts finish
COMMIT;
-- after the last COMMIT, Window C's update goes through immediately

-- STEP 4 - any window: new checkouts are now refused; then reopen the stall
CALL sp_add_to_cart(11, 30, 1);
CALL sp_checkout(11, 6, 'cash', (fn_now() + interval '20 minutes')::timestamp, NULL);
-- ERROR:  This stall is closed right now.
CALL sp_set_stall_open(6, 1, true);
DELETE FROM cart_items WHERE user_id = 11;


-- #####################################################################
-- SCENARIO 4: Two customers want the last place in a full pickup slot
--             (advisory lock on the stall and slot)
-- The stall takes at most 1 order per 10-minute pickup slot. Paolo and
-- Kristine both choose the same slot (two hours from now, on the hour)
-- and press Checkout at the same moment. They order different items, so
-- the only thing they can wait for is the slot.
-- Run it before 10:00 PM, so the slot is still today and before closing.
-- #####################################################################

-- STEP 1 - any window: setup
DELETE FROM cart_items WHERE user_id IN (12, 13);
UPDATE menu_items SET stock_qty = GREATEST(stock_qty, 5), is_available = true
 WHERE item_id IN (30, 32);
UPDATE vendors SET slot_capacity = 1 WHERE vendor_id = 6;   -- 1 order per slot
CALL sp_add_to_cart(12, 30, 1);    -- Paolo: Instant Noodles Cup
CALL sp_add_to_cart(13, 32, 1);    -- Kristine: Canned Coffee
-- the slot is empty: 0
SELECT count(*) AS orders_in_slot
  FROM orders
 WHERE vendor_id = 6 AND order_status <> 'Cancelled'
   AND pickup_time >= date_trunc('hour', fn_now()) + interval '2 hours'
   AND pickup_time <  date_trunc('hour', fn_now()) + interval '2 hours 10 minutes';

-- STEP 2 - WINDOW A (Paolo). The demo hook keeps his locks for 10 seconds.
SET campus_food.demo_delay_seconds = 10;
CALL sp_checkout(12, 6, 'cash', (date_trunc('hour', fn_now()) + interval '2 hours')::timestamp, NULL);
-- succeeds after ~10 s and returns Paolo's order id

-- STEP 3 - WINDOW B (Kristine), start within 10 seconds of step 2
CALL sp_checkout(13, 6, 'cash', (date_trunc('hour', fn_now()) + interval '2 hours')::timestamp, NULL);
-- Kristine's call WAITS until Paolo's transaction commits, then counts his
-- new order and fails cleanly, for example:
-- ERROR:  The 2:00 PM pickup time is full. Please choose a later time.

-- OPTIONAL - WINDOW C while Kristine is waiting: the advisory lock is held
-- by Paolo's session and requested by Kristine's (granted = false)
SELECT l.pid, l.locktype, l.classid AS stall, l.objid AS slot_minute, l.granted
  FROM pg_locks l
 WHERE l.locktype = 'advisory';

-- STEP 4 - any window: only one order was taken for the slot
SELECT order_id, user_id, pickup_time, order_status
  FROM orders
 WHERE vendor_id = 6 AND order_status <> 'Cancelled'
   AND pickup_time >= date_trunc('hour', fn_now()) + interval '2 hours'
   AND pickup_time <  date_trunc('hour', fn_now()) + interval '2 hours 10 minutes';

-- STEP 5 - WINDOW B: a different slot is not blocked. Kristine picks
--          ten minutes later and her order goes through.
CALL sp_checkout(13, 6, 'cash', (date_trunc('hour', fn_now()) + interval '2 hours 10 minutes')::timestamp, NULL);

-- STEP 6 - any window: clean up
UPDATE vendors SET slot_capacity = NULL WHERE vendor_id = 6;  -- no limit again
RESET campus_food.demo_delay_seconds;                         -- in WINDOW A

-- Why it works: checkouts only hold a SHARED lock on the stall, so without
-- something more, two of them could both count 0 orders in the slot and
-- both insert one. sp_checkout therefore calls
--     pg_advisory_xact_lock(stall_id, slot start in minutes after midnight)
-- before it counts the slot's orders. Checkouts for the same stall and
-- slot take turns; other slots and other stalls never wait. A transaction
-- lock is released by PostgreSQL itself at COMMIT or ROLLBACK, so it can
-- never be left behind.


-- #####################################################################
-- DEADLOCK PREVENTION (explanation, nothing to run)
-- Every procedure locks tables in one fixed order:
--     users -> vendors -> orders -> payments -> menu_items
-- and locks several menu items in item_id order. Two transactions that
-- lock in the same order can make each other WAIT, but can never wait for
-- each other in a circle, which is what a deadlock is. If PostgreSQL ever
-- does detect one (SQLSTATE 40P01, after deadlock_timeout = 1 s), it
-- cancels one transaction and the PHP code simply retries the call once.
-- #####################################################################
