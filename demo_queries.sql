-- =====================================================================
--  CAMPUS FOOD ORDERING SYSTEM  -  Demonstration Queries (PostgreSQL)
--  Run AFTER campus_food.sql, as the database owner, with psql from the
--  project folder (it uses psql's \gset and \copy):
--      psql "<connection string>" -f demo_queries.sql
--  Several statements below are SUPPOSED to fail (they demonstrate error
--  handling); psql reports the error and carries on with the next one.
--  Demos use the 24/7 kiosk (stall 6) so they work at any hour.
--  \gset stores a CALL's OUT values in psql variables (:ana_p_order_id).
-- =====================================================================
SET search_path = campus_food;
SET TIME ZONE 'Asia/Manila';
\pset pager off

-- =====================================================================
-- IV-A. MULTI-TABLE QUERIES
-- =====================================================================

-- A1. INNER JOIN (6 tables): itemized receipt of the latest completed order
SELECT o.order_id, o.created_at, u.full_name AS customer, v.stall_name,
       m.item_name, oi.quantity, oi.unit_price, oi.line_total,
       o.total_amount, p.method, p.payment_status
  FROM orders o
 INNER JOIN users       u  ON u.user_id   = o.user_id
 INNER JOIN vendors     v  ON v.vendor_id = o.vendor_id
 INNER JOIN order_items oi ON oi.order_id = o.order_id
 INNER JOIN menu_items  m  ON m.item_id   = oi.item_id
 INNER JOIN payments    p  ON p.order_id  = o.order_id
 WHERE o.order_id = (SELECT max(order_id) FROM orders WHERE order_status = 'Completed');

-- A2. LEFT JOIN: every menu item with servings sold in the last 7 days,
--     INCLUDING items that sold nothing (they show 0)
SELECT v.stall_name, m.item_name,
       COALESCE(sum(oi.quantity), 0) AS sold_last_7_days
  FROM menu_items m
  JOIN vendors v ON v.vendor_id = m.vendor_id
  LEFT JOIN (order_items oi
             INNER JOIN orders o ON o.order_id = oi.order_id
                                AND o.order_status = 'Completed'
                                AND o.created_at >= fn_now()::date - 7)
         ON oi.item_id = m.item_id
 GROUP BY v.stall_name, m.item_name
 ORDER BY sold_last_7_days ASC, v.stall_name
 LIMIT 10;
-- (the date/status filter sits inside the joined group, so a menu item
--  with no qualifying sales still appears, with 0)

-- A3. RIGHT JOIN: every customer and their number of orders this week,
--     including customers who did not order at all
SELECT u.user_id, u.full_name, count(o.order_id) AS orders_this_week
  FROM orders o
 RIGHT JOIN users u ON u.user_id = o.user_id
                   AND o.created_at >= fn_now()::date - 7
 WHERE u.role = 'customer'
 GROUP BY u.user_id, u.full_name
 ORDER BY orders_this_week ASC
 LIMIT 10;

-- =====================================================================
-- IV-B. SUBQUERIES
-- =====================================================================

-- B1. Single-row subquery: completed orders larger than the average order
SELECT order_id, total_amount
  FROM orders
 WHERE order_status = 'Completed'
   AND total_amount > (SELECT avg(total_amount) FROM orders WHERE order_status = 'Completed')
 ORDER BY total_amount DESC
 LIMIT 5;

-- B2. Correlated subquery: items priced above their own stall's average
SELECT v.stall_name, m.item_name, m.price
  FROM menu_items m
  JOIN vendors v ON v.vendor_id = m.vendor_id
 WHERE m.price > (SELECT avg(m2.price) FROM menu_items m2 WHERE m2.vendor_id = m.vendor_id)
 ORDER BY v.stall_name, m.price DESC;

-- B3. Multi-row subquery (IN): "watch list" for the admin - customers with
--     at least one unclaimed cash order in the last 30 days
SELECT u.user_id, u.full_name, fn_unclaimed_cash_count(u.user_id) AS unclaimed_30d
  FROM users u
 WHERE u.user_id IN (SELECT o.user_id
                       FROM orders o
                       JOIN payments p ON p.order_id = o.order_id
                      WHERE o.order_status = 'Unclaimed'
                        AND p.method = 'cash'
                        AND o.updated_at >= fn_now() - interval '30 days')
 ORDER BY unclaimed_30d DESC, u.full_name;

-- B3b. Multi-row subquery (> ALL): items priced higher than EVERY item at
--      the Sip & Snack Kiosk
SELECT v.stall_name, m.item_name, m.price
  FROM menu_items m
  JOIN vendors v ON v.vendor_id = m.vendor_id
 WHERE m.price > ALL (SELECT price FROM menu_items WHERE vendor_id = 4)
 ORDER BY m.price DESC
 LIMIT 8;

-- B4. Multi-row subquery in FROM (derived table): top spender per stall
SELECT t.stall_name, t.full_name, t.total_spent
  FROM (SELECT v.stall_name, u.full_name, sum(o.total_amount) AS total_spent,
               rank() OVER (PARTITION BY v.vendor_id ORDER BY sum(o.total_amount) DESC) AS rnk
          FROM orders o
          JOIN users u   ON u.user_id   = o.user_id
          JOIN vendors v ON v.vendor_id = o.vendor_id
         WHERE o.order_status = 'Completed'
         GROUP BY v.vendor_id, v.stall_name, u.user_id, u.full_name) t
 WHERE t.rnk = 1;

-- B5. Money check: payments that do not match their order total (should be empty)
SELECT p.order_id, p.amount, o.total_amount
  FROM payments p JOIN orders o ON o.order_id = p.order_id
 WHERE p.amount <> (SELECT sum(oi.line_total) FROM order_items oi WHERE oi.order_id = p.order_id);

-- =====================================================================
-- IV-C. TRANSACTIONS
-- =====================================================================

-- C1. Manual transaction ending in ROLLBACK: nothing is kept.
SELECT item_id, item_name, stock_qty FROM menu_items WHERE item_id = 29;   -- before
BEGIN;
    UPDATE menu_items SET stock_qty = stock_qty - 2 WHERE item_id = 29;
    INSERT INTO orders (user_id, vendor_id, total_amount, pickup_time)
    VALUES (11, 6, 70.00, fn_now() + interval '30 minutes');
    SELECT item_id, stock_qty FROM menu_items WHERE item_id = 29;          -- reduced inside the transaction
ROLLBACK;
SELECT item_id, item_name, stock_qty FROM menu_items WHERE item_id = 29;   -- back to the original value

-- C2. The real checkout transaction (sp_checkout): order + order lines +
--     stock deduction + payment record + cart cleanup, all or nothing.
--     Ana Reyes (user 8) orders from the 24/7 kiosk and pays with GCash.
CALL sp_add_to_cart(8, 29, 2);      -- 2x Pork Siopao
CALL sp_add_to_cart(8, 32, 1);      -- 1x Canned Coffee
SELECT * FROM vw_customer_cart WHERE user_id = 8;
CALL sp_checkout(8, 6, 'gcash', (fn_now() + interval '20 minutes')::timestamp, NULL) \gset ana_
\echo new order id: :ana_p_order_id
SELECT * FROM vw_order_receipt WHERE order_id = :ana_p_order_id;
SELECT item_id, item_name, stock_qty FROM menu_items WHERE item_id IN (29, 32);

-- C3. A failing checkout rolls back completely: Ana's cart is empty now.
CALL sp_checkout(8, 6, 'gcash', (fn_now() + interval '20 minutes')::timestamp, NULL);
-- ERROR:  Your cart has no items from this stall.   (SQLSTATE 45000)

-- =====================================================================
-- IV-D. VIEWS AND STORED PROCEDURES
-- =====================================================================

-- D1. Security view: profile without the password hash
SELECT * FROM vw_user_profile WHERE user_id IN (8, 9, 10, 13);

-- D2. Reporting views
SELECT * FROM vw_report_best_sellers WHERE rank_in_stall <= 3 ORDER BY vendor_id, rank_in_stall;
SELECT * FROM vw_report_peak_hours ORDER BY total_orders DESC LIMIT 5;
SELECT * FROM vw_report_stall_revenue WHERE sales_date = fn_now()::date - 1;
SELECT * FROM vw_report_no_show_rate;

-- D3. GCash payment flow (parameterized procedures)
CALL sp_submit_gcash(:ana_p_order_id, 8, '1029384756123', '09181000008');
SELECT * FROM vw_vendor_order_queue WHERE vendor_id = 6;
CALL sp_confirm_gcash(:ana_p_order_id, 7);                   -- Marco (vendor of stall 6) confirms
CALL sp_update_order_status(:ana_p_order_id, 7, 'Preparing');
CALL sp_update_order_status(:ana_p_order_id, 7, 'Ready');
CALL sp_update_order_status(:ana_p_order_id, 7, 'Completed');
SELECT order_id, order_status, method, payment_status, gcash_ref_no FROM vw_customer_orders WHERE order_id = :ana_p_order_id;

-- D4. Cash flow: Ben Santos (9) pays cash at pickup and gets change
CALL sp_add_to_cart(9, 31, 1);      -- Ham & Cheese Sandwich, PHP 45
CALL sp_checkout(9, 6, 'cash', (fn_now() + interval '15 minutes')::timestamp, NULL) \gset ben_
CALL sp_update_order_status(:ben_p_order_id, 7, 'Preparing');   -- cash orders can be cooked right away
CALL sp_update_order_status(:ben_p_order_id, 7, 'Ready');
CALL sp_collect_cash(:ben_p_order_id, 7, 100.00, NULL);         -- returns the change due: 55.00

-- =====================================================================
-- IV-E. TRIGGERS AND ERROR HANDLING  (every CALL below is meant to FAIL)
-- =====================================================================

-- E1. Life-cycle trigger: a completed order cannot go back to Preparing
CALL sp_update_order_status(:ana_p_order_id, 7, 'Preparing');
-- ERROR:  Invalid status change: Completed to Preparing.

-- E2. Pay-first rule: an unpaid GCash order cannot be prepared
CALL sp_add_to_cart(11, 33, 1);
CALL sp_checkout(11, 6, 'gcash', (fn_now() + interval '20 minutes')::timestamp, NULL) \gset unpaid_
CALL sp_update_order_status(:unpaid_p_order_id, 7, 'Preparing');
-- ERROR:  GCash orders must be paid before preparation can start.

-- E3. A GCash reference number can only be used once (UNIQUE + handler)
CALL sp_submit_gcash(:unpaid_p_order_id, 11, '1029384756123', '09181000011');
-- ERROR:  This GCash reference number has already been used.

-- E4. No-show penalty: Juan (10) has 3 unclaimed cash orders in 30 days
SELECT user_id, full_name, unclaimed_cash_30d, cash_allowed FROM vw_user_profile WHERE user_id = 10;
CALL sp_add_to_cart(10, 30, 1);
CALL sp_checkout(10, 6, 'cash', (fn_now() + interval '20 minutes')::timestamp, NULL);
-- ERROR:  Cash ordering suspended: 3 unclaimed orders in 30 days. Please pay via GCash.
CALL sp_checkout(10, 6, 'gcash', (fn_now() + interval '20 minutes')::timestamp, NULL);   -- GCash still works

-- E5. Admin lifts Juan's penalty (audited)
CALL sp_lift_penalty(10, 1);
SELECT user_id, unclaimed_cash_30d, cash_allowed FROM vw_user_profile WHERE user_id = 10;

-- E6. Anti-hoarding limits
CALL sp_add_to_cart(12, 30, 11);
-- ERROR:  You can order at most 10 of the same item.

-- E7. Same-day ordering only
CALL sp_add_to_cart(12, 30, 1);
CALL sp_checkout(12, 6, 'cash', (fn_now() + interval '1 day')::timestamp, NULL);
-- ERROR:  Pickup must be today (same-day ordering only).

-- E8. CHECK constraint: price must be positive (the handler turns the
--     check_violation into a message for the user)
CALL sp_update_menu_item(29, 7, -5.00, NULL);
-- ERROR:  Price must be greater than zero.

-- E9. Customer cancels a Pending order: stock is returned, payment voided
SELECT stock_qty FROM menu_items WHERE item_id = 33;
CALL sp_cancel_order(:unpaid_p_order_id, 11, 'Wrong order');
SELECT stock_qty FROM menu_items WHERE item_id = 33;
CALL sp_cancel_order(:ana_p_order_id, 8, 'Too late');
-- ERROR:  Only Pending orders can be cancelled (preparation has already started).

-- E10. The audit log is append-only (even for the database owner)
UPDATE audit_log SET new_value = 'tampered' WHERE log_id = 1;
-- ERROR:  The audit log is append-only and cannot be modified.
TRUNCATE audit_log;
-- ERROR:  The audit log is append-only and cannot be modified.

-- E11. AFTER triggers wrote the history of everything above
CALL sp_update_menu_item(29, 7, 38.00, NULL);              -- price change -> audited
SELECT changed_at, table_name, record_id, action, old_value, new_value, changed_by_name
  FROM vw_audit_trail ORDER BY log_id;

-- =====================================================================
-- V-A. BACKUP AND RECOVERY  (run in a terminal, not inside psql)
-- =====================================================================
-- Full backup of the schema: tables + data + functions/procedures +
-- triggers + views + grants, as one consistent snapshot (pg_dump reads
-- inside a single REPEATABLE READ transaction, so the website is never
-- locked out while it runs):
--   pg_dump "postgresql://dba_backup:<password>@<host>:5432/postgres"
--           --schema=campus_food --format=custom --file=campus_food_2026-12-14.dump
--
-- Restore (drops and re-creates the schema's objects, then loads the data):
--   pg_restore --dbname="postgresql://postgres:<password>@<host>:5432/postgres"
--              --clean --if-exists campus_food_2026-12-14.dump
--
-- Notes: roles (app_web, ...) belong to the whole server, not to the
-- schema; re-create them by running section 8 of campus_food.sql. The
-- pg_cron jobs live in the "cron" schema; re-create them with section 7.
-- On Supabase, the dashboard also keeps a daily backup for 7 days.

-- =====================================================================
-- V-B. CONCURRENCY CONTROL  ->  see concurrency_demo.sql (two sessions)
-- =====================================================================

-- =====================================================================
-- V-C. DATA IMPORT / EXPORT
-- psql's \copy reads and writes files on YOUR computer and sends them
-- through the connection, so it also works with a cloud database (the
-- server-side COPY ... FROM 'file' needs file access on the server).
-- =====================================================================

-- C1. IMPORT: a stall sends its new menu as a CSV at the start of term.
--     Load into a staging table first, check it, then insert valid rows.
DROP TABLE IF EXISTS pg_temp.stg_menu_import;
CREATE TEMPORARY TABLE stg_menu_import (
    stall_name      varchar(80),
    category_name   varchar(50),
    item_name       varchar(80),
    description     varchar(255),
    price           numeric(8,2),
    daily_servings  integer
);

\copy stg_menu_import (stall_name, category_name, item_name, description, price, daily_servings) FROM 'new_menu_items.csv' WITH (FORMAT csv, HEADER true, ENCODING 'UTF8')

-- Rows that would be rejected (unknown stall/category, bad price, duplicate)
SELECT s.*,
       CASE WHEN v.vendor_id IS NULL   THEN 'Unknown stall'
            WHEN c.category_id IS NULL THEN 'Unknown category'
            WHEN s.price IS NULL OR s.price <= 0 THEN 'Invalid price'
            ELSE 'Item already on the menu' END AS problem
  FROM stg_menu_import s
  LEFT JOIN vendors    v ON v.stall_name    = s.stall_name
  LEFT JOIN categories c ON c.category_name = s.category_name
 WHERE v.vendor_id IS NULL OR c.category_id IS NULL OR s.price IS NULL OR s.price <= 0
    OR EXISTS (SELECT 1 FROM menu_items m WHERE m.vendor_id = v.vendor_id AND lower(m.item_name) = lower(s.item_name) AND NOT m.is_archived);

-- Insert the valid rows and count them
WITH imported AS (
    INSERT INTO menu_items (vendor_id, category_id, item_name, description, price, daily_servings, stock_qty)
    SELECT v.vendor_id, c.category_id, s.item_name, s.description, s.price, s.daily_servings, s.daily_servings
      FROM stg_menu_import s
      JOIN vendors    v ON v.stall_name    = s.stall_name
      JOIN categories c ON c.category_name = s.category_name
     WHERE s.price > 0
       AND NOT EXISTS (SELECT 1 FROM menu_items m WHERE m.vendor_id = v.vendor_id AND lower(m.item_name) = lower(s.item_name) AND NOT m.is_archived)
    RETURNING 1)
SELECT count(*) AS items_imported FROM imported;

-- C2. EXPORT: yesterday's sales per stall for the cafeteria office
--     (written to stall_sales_report.csv in the current folder, with a header row)
\copy (SELECT sales_date, stall_name, completed_orders, gcash_sales, cash_sales, total_sales FROM vw_report_stall_revenue WHERE sales_date = fn_now()::date - 1 ORDER BY stall_name) TO 'stall_sales_report.csv' WITH (FORMAT csv, HEADER true)

-- =====================================================================
-- V-D. EXTRA DBA FEATURES
-- =====================================================================

-- D1. Indexes: one stall's completed orders this week, without and with indexes
--     ("before": the planner is told not to use any index)
SET enable_indexscan = off;  SET enable_bitmapscan = off;  SET enable_indexonlyscan = off;
EXPLAIN ANALYZE SELECT order_id, order_status, created_at
  FROM orders
 WHERE vendor_id = 2 AND order_status = 'Completed' AND created_at >= fn_now()::date - 7;
-- Seq Scan on orders ... Rows Removed by Filter: ~3,900 -> reads every order
RESET enable_indexscan;  RESET enable_bitmapscan;  RESET enable_indexonlyscan;

EXPLAIN ANALYZE SELECT order_id, order_status, created_at
  FROM orders
 WHERE vendor_id = 2 AND order_status = 'Completed' AND created_at >= fn_now()::date - 7;
-- Index Scan / Bitmap Index Scan using idx_orders_vendor_queue
-- -> reads only the matching rows through the index

SELECT indexname, indexdef FROM pg_indexes WHERE schemaname = 'campus_food' AND tablename = 'orders';

-- D2. Scheduled jobs (pg_cron; this query fails where pg_cron is not installed)
SELECT jobname, schedule, command, active FROM cron.job WHERE jobname LIKE 'campus_food_%';
CALL sp_auto_cancel_unpaid(NULL);   -- run the job by hand: returns how many orders it cancelled

-- D3. Roles and privileges
SELECT grantee, table_name, privilege_type
  FROM information_schema.role_table_grants
 WHERE table_schema = 'campus_food' AND grantee IN ('app_web', 'app_report')
 ORDER BY grantee, table_name;
SELECT grantee, routine_name, privilege_type
  FROM information_schema.role_routine_grants
 WHERE routine_schema = 'campus_food' AND grantee = 'app_web'
 ORDER BY routine_name;
-- Logged in as app_web, this is refused (no direct table access):
--   SELECT * FROM campus_food.users;
--   ERROR:  permission denied for table users
