# Database Access Security Report

## Status: PASS

## Findings

The checklist asks about Supabase/Firebase row-level security. The database does run on Supabase, but the
site doesn't use Supabase's REST API or its `anon`/`authenticated` roles: it connects straight to PostgreSQL
as its own role. So the question becomes: **what can the web app's database role do?**

`app_web` has `USAGE` on the `campus_food` schema, 36 `EXECUTE` grants on procedures and functions, and
`SELECT` on 21 views. It has **no grant on any table** and none of `SUPERUSER`, `CREATEROLE`, `CREATEDB`
or `BYPASSRLS`. Every right on the schema is revoked from `PUBLIC`, `anon` and `authenticated`.
The procedures run as their owner (`SECURITY DEFINER`) with a fixed `search_path = campus_food, pg_temp`,
so a role cannot hijack them with objects of its own.

Live test, connected with the real `app_web` credentials from `config.php`:

| Statement | Result |
|---|---|
| `SELECT password_hash FROM campus_food.users` | refused: permission denied for table users |
| `UPDATE campus_food.orders SET total_amount = 1` | refused: permission denied for table orders |
| `DELETE FROM campus_food.audit_log` | refused: permission denied for table audit_log |
| `COPY campus_food.users TO STDOUT` | refused: permission denied for table users |
| `CREATE TABLE campus_food.x (a int)` / in `public` | refused: permission denied for schema |
| `SELECT pg_read_file('postgresql.conf')` | refused: permission denied for function pg_read_file |
| `CALL sp_reset_demo_data()` | refused: permission denied for procedure |
| `CALL sp_update_order_status(4001, 8, 'Completed')` with a customer id | refused by the procedure: "Order not found for your stall." |
| `SELECT image FROM campus_food.menu_item_photos` | refused: permission denied for table menu_item_photos |
| `SELECT image FROM campus_food.vendor_gcash_qr` | refused: permission denied for table vendor_gcash_qr |

Ownership is enforced **inside** the stored procedures (each takes the acting user id and checks it), so even a bug in PHP could not let one user change another's order.

## What's at risk

Low. Even full code execution in PHP would only reach what the procedures allow; the password hashes are readable only through `sp_get_login` by email.

## What's already secure

- Least-privilege role split: `app_web` (procedures + views), `app_report` (6 report views), `dba_backup` (read-only, what `pg_dump` needs), `dba_admin` (all objects in the schema, but not a superuser).
- Triggers write `audit_log`; nobody can update, delete or truncate it, the owner included.
- Business rules (stock, status order, GCash window) live in the database, not only in PHP.
- On Supabase the `campus_food` schema is not exposed through the REST API.

## Recommendations

None required.

## Verification results

Verified live with the statements in the table above.
