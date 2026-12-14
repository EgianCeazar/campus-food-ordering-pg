<?php
declare(strict_types=1);

// ---------------------------------------------------------------------------
// Authentication. Passwords are hashed by PHP (bcrypt via password_hash);
// The database only stores the 60-character hash (users.password_hash CHAR(60)).
// ---------------------------------------------------------------------------

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function user_id(): int
{
    return (int) ($_SESSION['user']['user_id'] ?? 0);
}

function has_role(string ...$roles): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], $roles, true);
}

/** Stop unless the visitor is logged in with one of the given roles. */
function require_role(string ...$roles): array
{
    $u = current_user();
    if ($u === null) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? null;
        flash('info', 'Please log in first.');
        redirect('/login.php');
    }
    if ($roles && !in_array($u['role'], $roles, true)) {
        http_response_code(403);
        page_header('Not allowed');
        echo '<section class="empty"><h1>Not allowed</h1><p>Your account cannot open this page.</p>'
           . '<p><a class="btn" href="' . e(url(home_for($u['role']))) . '">Go to my home page</a></p></section>';
        page_footer();
        exit;
    }
    return $u;
}

function home_for(string $role): string
{
    return match ($role) {
        'vendor' => '/vendor/index.php',
        'admin'  => '/admin/index.php',
        default  => '/index.php',
    };
}

/**
 * Check an email + password. Returns the login row, or null.
 * A dummy hash is verified for unknown emails so timing does not reveal
 * which emails are registered.
 */
function check_credentials(string $email, string $password): ?array
{
    $row = db_call('sp_get_login', [$email],
        ['user_id', 'full_name', 'role', 'is_active', 'password_hash', 'vendor_id'])['out'];
    if (($row['user_id'] ?? null) === null) {
        $row = null;   // the procedure returns a row of NULLs for an unknown email
    }
    $hash = $row['password_hash'] ?? '$2y$10$F6BAXnRa/yPR55iJLnY.euLDrVYhZ59RV83cHq/LlhjtTGMc8m/qa';
    $ok = password_verify($password, $hash);
    return ($row && $ok) ? $row : null;
}

function login_user(array $row): void
{
    session_regenerate_id(true);           // prevent session fixation
    $_SESSION['user'] = [
        'user_id'   => (int) $row['user_id'],
        'full_name' => $row['full_name'],
        'role'      => $row['role'],
        'vendor_id' => $row['vendor_id'] !== null ? (int) $row['vendor_id'] : null,
    ];
    csrf_token();
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Brute-force brake (see throttle.php): seconds until this email or this IP
 * may try to log in again. Counted on the server, not in the session.
 */
function login_locked(string $email): int
{
    return max(throttle_wait('login_email', $email), throttle_wait('login_ip', client_ip()));
}

function login_failed(string $email): void
{
    throttle_hit('login_email', $email);
    throttle_hit('login_ip', client_ip());
}

function login_succeeded(string $email): void
{
    throttle_clear('login_email', $email);
}

/** Cart item count for the header badge (customers only). */
function cart_count(): int
{
    if (!has_role('customer')) {
        return 0;
    }
    return (int) db_value('SELECT COALESCE(SUM(quantity), 0) FROM vw_customer_cart WHERE user_id = ?', [user_id()]);
}
