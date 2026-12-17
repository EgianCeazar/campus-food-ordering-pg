<?php
declare(strict_types=1);

// ---------------------------------------------------------------------------
// Database access. The web app connects as app_web, which may only CALL the
// API stored procedures and SELECT the views (see campus_food.sql, section 8).
// All business rules are enforced inside PostgreSQL; PHP only shows the messages.
// ---------------------------------------------------------------------------

/** Raised for a business-rule message from the database (SQLSTATE 45000). */
final class UserError extends RuntimeException {}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    global $CONFIG;
    $c = $CONFIG['db'];
    $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
        $c['host'], $c['port'], $c['name'], $c['sslmode'] ?? 'prefer');
    try {
        $pdo = new PDO($dsn, $c['user'], $c['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // PDO fills in the parameters itself (quoted and escaped by the
            // PostgreSQL client library), so each query is one round trip to the
            // database instead of three (prepare, execute, deallocate). The
            // database is far from the web server, so this is most of a page's
            // wait. Every value is sent as quoted text and PostgreSQL converts
            // it to the parameter's type; booleans go as 'true'/'false' and
            // images as base64 text (see db_call).
            PDO::ATTR_EMULATE_PREPARES   => true,
        ]);
        // The schema, and Philippine time for anything shown to the user. (The
        // database itself always works in Manila time, see fn_now().)
        $pdo->exec("SET search_path = campus_food; SET TIME ZONE 'Asia/Manila'");
    } catch (PDOException $e) {
        error_log('DB connect failed: ' . $e->getMessage());
        http_response_code(503);
        exit(!empty($CONFIG['app']['debug'])
            ? 'Database connection failed: ' . htmlspecialchars($e->getMessage())
            : 'The ordering system is temporarily unavailable. Please try again in a minute.');
    }
    return $pdo;
}

/**
 * Turn a PDOException into something safe to show.
 * SQLSTATE 45000 = a message written for the user by RAISE in a procedure.
 */
function db_error(PDOException $e): never
{
    global $CONFIG;
    $info = $e->errorInfo ?? [];
    if (($info[0] ?? '') === '45000' && isset($info[2])) {
        // PostgreSQL sends "ERROR:  <message>\nCONTEXT: ..."; keep the message only.
        $msg = preg_replace('/^ERROR:\s+/', '', strtok((string) $info[2], "\n"));
        throw new UserError($msg, 0, $e);
    }
    error_log('DB error: ' . $e->getMessage());
    if (!empty($CONFIG['app']['debug'])) {
        throw new UserError('Database error: ' . $e->getMessage(), 0, $e);
    }
    throw new UserError('Something went wrong on our side. Please try again.', 0, $e);
}

/** SELECT many rows from a view. */
function db_rows(string $sql, array $params = []): array
{
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    } catch (PDOException $e) {
        db_error($e);
    }
}

/** SELECT one row (or null). */
function db_row(string $sql, array $params = []): ?array
{
    $rows = db_rows($sql, $params);
    return $rows[0] ?? null;
}

/** SELECT one value (or null). */
function db_value(string $sql, array $params = []): mixed
{
    $row = db_row($sql, $params);
    return $row === null ? null : array_values($row)[0];
}

/**
 * CALL a stored procedure.
 *   $in   : IN parameters, in order (booleans are sent as 'true'/'false')
 *   $outs : names of OUT parameters, in order
 * Returns ['rows' => the procedure's OUT row as a list, 'out' => [name => value]].
 * PostgreSQL returns all OUT parameters of a CALL as one row; NULL is passed
 * in their place. A deadlock (40P01) is retried once, as described in the report.
 */
function db_call(string $proc, array $in = [], array $outs = []): array
{
    if (!preg_match('/^sp_[a-z_]+$/', $proc)) {
        throw new InvalidArgumentException('Bad procedure name');
    }
    $args = array_merge(array_fill(0, count($in), '?'), array_fill(0, count($outs), 'NULL'));
    $sql = 'CALL ' . $proc . '(' . implode(', ', $args) . ')';
    $params = array_map(fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : $v, array_values($in));

    for ($attempt = 1; ; $attempt++) {
        try {
            $st = db()->prepare($sql);
            $st->execute($params);
            $row = $st->columnCount() > 0 ? ($st->fetch() ?: null) : null;
            $st->closeCursor();

            $out = [];
            foreach ($outs as $i => $name) {
                $out[$name] = $row === null ? null : array_values($row)[$i];
            }
            return ['rows' => $row === null ? [] : [$row], 'out' => $out];
        } catch (PDOException $e) {
            if (($e->errorInfo[0] ?? '') === '40P01' && $attempt === 1) {
                usleep(100000);
                continue;
            }
            db_error($e);
        }
    }
}
