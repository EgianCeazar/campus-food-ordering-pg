# SQL Injection Security Report

## Status: PASS

## Findings

All queries go through `db_rows/db_row/db_value/db_call` in `app/db.php`, which use PDO prepared statements with `?` placeholders. `ATTR_EMULATE_PREPARES` is `true`, so PDO puts each value into the query itself, quoted and escaped by the PostgreSQL client library (`PQescapeStringConn`, with `standard_conforming_strings` on, the PostgreSQL default). That makes each query one round trip instead of three, and values still cannot change the query: the injection tests below were run with this setting. Procedure names are checked against `/^sp_[a-z_]+$/`.

Only two queries build SQL with PHP values, and both use integers only:

```php
// app/ui.php — every id is passed through intval first
$itemIds = array_values(array_unique(array_map('intval', $itemIds)));
db_rows('SELECT … WHERE item_id IN (' . implode(',', $itemIds) . ')');

// public/admin/audit.php — $per is the constant 50, $page = max(1, get_int('page'))
"… LIMIT $per OFFSET " . (($page - 1) * $per)
```

Live tests: `?q=' OR 1=1 -- `, `%`, `_`, `\'`, arrays (`q[]=`), 5,000-character input, huge and negative page numbers: all return normal pages, no SQL errors.

## What's at risk

None found.

## What's already secure

- Prepared statements everywhere; the database account can't touch tables directly anyway (see DATABASE_ACCESS).

## Recommendations

Optional tidy-up: turn the two integer concatenations into placeholders so a future edit can't make them unsafe.

## Verification results

Grep for SQL built with `.`/`{$`/`implode`: 2 hits, both integer-only. 19 malformed-input requests: no 500s, no SQL text in responses.
